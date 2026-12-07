"""Routing and endpoint handlers, independent of the HTTP transport."""

import dataclasses
import json
from collections.abc import Callable
from dataclasses import dataclass, field
from typing import Any

from . import validation as v
from .errors import ApiError, bad_request, invalid_credentials, not_found, unauthenticated
from .money import BASE_CURRENCY, convert, format_cents, format_rate
from .store import Account, Store, Transaction, User

TRANSFER_CATEGORY = "transfer"
DEFAULT_PER_PAGE = 20
MAX_PER_PAGE = 100


@dataclass
class Request:
    method: str
    path: str
    query: dict[str, str]
    headers: dict[str, str]  # keys lower-cased
    body: bytes
    params: dict[str, str] = field(default_factory=dict)
    user: User | None = None
    token: str | None = None

    def json(self) -> dict[str, Any]:
        try:
            data = json.loads(self.body)
        except (ValueError, UnicodeDecodeError):
            raise bad_request() from None
        if not isinstance(data, dict):
            raise bad_request()
        return data

    def query_param(self, name: str) -> str | None:
        value = self.query.get(name)
        return value or None


@dataclass
class Response:
    status: int
    body: Any = None


Handler = Callable[[Request], Response]


def account_json(account: Account) -> dict:
    return {"name": account.name, "currency": account.currency, "balance": format_cents(account.balance)}


def transaction_json(tx: Transaction) -> dict:
    return {"id": tx.id, "account": tx.account, "date": tx.date, "amount": format_cents(tx.cents),
            "category": tx.category, "note": tx.note, "linked_id": tx.linked_id}


def user_json(user: User) -> dict:
    return {"id": user.id, "email": user.email}


class Api:
    def __init__(self, store: Store):
        self.store = store
        # (method, path pattern, handler, requires authentication)
        self.routes: list[tuple[str, tuple[str, ...], Handler, bool]] = [
            ("GET", ("health",), self.health, False),
            ("POST", ("users",), self.create_user, False),
            ("POST", ("tokens",), self.create_token, False),
            ("DELETE", ("tokens", "current"), self.revoke_token, True),
            ("GET", ("me",), self.me, True),
            ("PUT", ("rates", "{currency}"), self.put_rate, True),
            ("GET", ("rates",), self.list_rates, True),
            ("POST", ("accounts",), self.create_account, True),
            ("GET", ("accounts",), self.list_accounts, True),
            ("GET", ("accounts", "{name}"), self.get_account, True),
            ("POST", ("accounts", "{name}", "transactions"), self.create_transaction, True),
            ("GET", ("accounts", "{name}", "transactions"), self.list_transactions, True),
            ("GET", ("transactions", "{id}"), self.get_transaction, True),
            ("DELETE", ("transactions", "{id}"), self.delete_transaction, True),
            ("POST", ("transfers",), self.create_transfer, True),
            ("GET", ("reports", "{month}"), self.report, True),
        ]

    # Dispatch

    def handle(self, request: Request) -> Response:
        try:
            handler, needs_auth = self._route(request)
            with self.store.transaction():
                if needs_auth:
                    self._authenticate(request)
                return handler(request)
        except ApiError as exc:
            return Response(exc.status, exc.body)

    def _route(self, request: Request) -> tuple[Handler, bool]:
        segments = tuple(request.path.strip("/").split("/")) if request.path.strip("/") else ()
        for method, pattern, handler, needs_auth in self.routes:
            if method != request.method or len(pattern) != len(segments):
                continue
            params = {}
            for expected, actual in zip(pattern, segments):
                if expected.startswith("{"):
                    if not actual:
                        break
                    params[expected[1:-1]] = actual
                elif expected != actual:
                    break
            else:
                request.params = params
                return handler, needs_auth
        raise not_found()

    def _authenticate(self, request: Request) -> None:
        scheme, _, token = request.headers.get("authorization", "").partition(" ")
        token = token.strip()
        if scheme.lower() != "bearer" or not token:
            raise unauthenticated()
        user = self.store.user_for_token(token)
        if user is None:
            raise unauthenticated()
        request.user, request.token = user, token

    def _account_or_404(self, request: Request) -> Account:
        account = self.store.account(request.user.id, request.params["name"])
        if account is None:
            raise not_found()
        return account

    def _transaction_or_404(self, request: Request) -> Transaction:
        raw_id = request.params["id"]
        if not (raw_id.isascii() and raw_id.isdigit()):
            raise not_found()
        tx = self.store.transaction_by_id(request.user.id, int(raw_id))
        if tx is None:
            raise not_found()
        return tx

    # Health and users

    def health(self, request: Request) -> Response:
        return Response(200, {"status": "ok"})

    def create_user(self, request: Request) -> Response:
        body = request.json()
        check = v.Validator()
        email = check.field("email", body.get("email"), v.email)
        password = check.field("password", body.get("password"), v.password)
        if email is not None and self.store.email_taken(email):
            check.fail("email", "taken")
        check.check()
        return Response(201, user_json(self.store.create_user(email, password)))

    def create_token(self, request: Request) -> Response:
        body = request.json()
        email, password = body.get("email"), body.get("password")
        check = v.Validator()
        check.field("email", email, lambda value: value)
        check.field("password", password, lambda value: value)
        check.check()
        if not (isinstance(email, str) and isinstance(password, str)):
            raise invalid_credentials()
        user = self.store.authenticate(email, password)
        if user is None:
            raise invalid_credentials()
        return Response(201, {"token": self.store.create_token(user.id)})

    def revoke_token(self, request: Request) -> Response:
        self.store.revoke_token(request.token)
        return Response(204)

    def me(self, request: Request) -> Response:
        return Response(200, user_json(request.user))

    # Rates

    def put_rate(self, request: Request) -> Response:
        body = request.json()
        check = v.Validator()
        currency = check.field("currency", request.params["currency"], v.currency)
        if currency == BASE_CURRENCY:
            check.fail("currency", "base_currency")
        micros = check.field("rate", body.get("rate"), v.rate)
        check.check()
        self.store.set_rate(request.user.id, currency, micros)
        return Response(200, {"currency": currency, "rate": format_rate(micros)})

    def list_rates(self, request: Request) -> Response:
        rates = self.store.rates(request.user.id)
        return Response(200, {"data": [{"currency": currency, "rate": format_rate(micros)}
                                       for currency, micros in rates.items()]})

    # Accounts

    def _check_rate_exists(self, check: v.Validator, field: str, currency: str | None,
                           rates: dict[str, int]) -> None:
        if currency is not None and currency != BASE_CURRENCY and currency not in rates:
            check.fail(field, "no_rate")

    def create_account(self, request: Request) -> Response:
        body = request.json()
        user_id = request.user.id
        check = v.Validator()
        name = check.field("name", body.get("name"), v.name)
        if name is not None and self.store.account(user_id, name) is not None:
            check.fail("name", "taken")
        currency = check.field("currency", body.get("currency"), v.currency)
        self._check_rate_exists(check, "currency", currency, self.store.rates(user_id))
        check.check()
        return Response(201, account_json(self.store.create_account(user_id, name, currency)))

    def list_accounts(self, request: Request) -> Response:
        rates = self.store.rates(request.user.id)
        check = v.Validator()
        target = check.field("currency", request.query_param("currency"), v.currency,
                             required=False, default=BASE_CURRENCY)
        self._check_rate_exists(check, "currency", target, rates)
        check.check()
        accounts = self.store.accounts(request.user.id)
        total = sum(convert(account.balance, account.currency, target, rates) for account in accounts)
        return Response(200, {"data": [account_json(account) for account in accounts],
                              "total": {"currency": target, "amount": format_cents(total)}})

    def get_account(self, request: Request) -> Response:
        return Response(200, account_json(self._account_or_404(request)))

    # Transactions

    def create_transaction(self, request: Request) -> Response:
        account = self._account_or_404(request)
        body = request.json()
        check = v.Validator()
        date = check.field("date", body.get("date"), v.date)
        cents = check.field("amount", body.get("amount"), v.nonzero_amount)
        category = check.field("category", body.get("category"), v.name)
        note = check.field("note", body.get("note"), v.note, required=False, default="")
        check.check()
        tx = self.store.add_transaction(request.user.id, account.name, date, cents, category, note)
        return Response(201, transaction_json(tx))

    def list_transactions(self, request: Request) -> Response:
        account = self._account_or_404(request)
        check = v.Validator()
        date_from = check.field("from", request.query_param("from"), v.date, required=False)
        date_to = check.field("to", request.query_param("to"), v.date, required=False)
        category = check.field("category", request.query_param("category"), v.name, required=False)
        page = check.field("page", request.query_param("page"), v.positive_int,
                           required=False, default=1)
        per_page = check.field("per_page", request.query_param("per_page"), v.positive_int,
                               required=False, default=DEFAULT_PER_PAGE)
        if per_page > MAX_PER_PAGE:
            check.fail("per_page", "invalid")
        check.check()
        transactions, total = self.store.list_transactions(
            request.user.id, account.name, date_from=date_from, date_to=date_to, category=category,
            limit=per_page, offset=(page - 1) * per_page)
        return Response(200, {"data": [transaction_json(tx) for tx in transactions],
                              "page": page, "per_page": per_page, "total": total})

    def get_transaction(self, request: Request) -> Response:
        return Response(200, transaction_json(self._transaction_or_404(request)))

    def delete_transaction(self, request: Request) -> Response:
        self.store.delete_transaction(request.user.id, self._transaction_or_404(request))
        return Response(204)

    # Transfers

    def create_transfer(self, request: Request) -> Response:
        body = request.json()
        user_id = request.user.id
        check = v.Validator()

        def existing_account(value: Any) -> Account:
            account = self.store.account(user_id, value) if isinstance(value, str) else None
            if account is None:
                raise v.Invalid("unknown_account")
            return account

        source = check.field("from", body.get("from"), existing_account)
        target = check.field("to", body.get("to"), existing_account)
        date = check.field("date", body.get("date"), v.date)
        cents = check.field("amount", body.get("amount"), v.positive_amount)
        if check.ok and source.name == target.name:
            check.fail("to", "same_account")
        check.check()

        converted = convert(cents, source.currency, target.currency, self.store.rates(user_id))
        out_leg = self.store.add_transaction(user_id, source.name, date, -cents, TRANSFER_CATEGORY,
                                             f"to {target.name}")
        in_leg = self.store.add_transaction(user_id, target.name, date, converted, TRANSFER_CATEGORY,
                                            f"from {source.name}", linked_id=out_leg.id)
        self.store.link(out_leg.id, in_leg.id)
        out_leg = dataclasses.replace(out_leg, linked_id=in_leg.id)
        return Response(201, {"from": transaction_json(out_leg), "to": transaction_json(in_leg)})

    # Reports

    def report(self, request: Request) -> Response:
        check = v.Validator()
        month = check.field("month", request.params["month"], v.month)
        check.check()
        rates = self.store.rates(request.user.id)
        totals: dict[str, list[int]] = {}  # category -> [income, expense]
        for category, currency, cents in self.store.month_entries(request.user.id, month):
            base = convert(cents, currency, BASE_CURRENCY, rates)
            sums = totals.setdefault(category, [0, 0])
            sums[0 if base > 0 else 1] += base

        def summary(income: int, expense: int) -> dict:
            return {"income": format_cents(income), "expense": format_cents(expense),
                    "net": format_cents(income + expense)}

        ordered = sorted(totals.items(), key=lambda item: (sum(item[1]), item[0]))
        categories = [{"category": category, **summary(income, expense)}
                      for category, (income, expense) in ordered]
        total_income = sum(income for income, _ in totals.values())
        total_expense = sum(expense for _, expense in totals.values())
        return Response(200, {"month": month, "currency": BASE_CURRENCY, "categories": categories,
                              "total": summary(total_income, total_expense)})
