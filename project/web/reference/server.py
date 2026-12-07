"""Referenční implementace web/SPEC.md (+ volitelně web/SPEC-EXT.md). Usage: [LEDGER_EXT=1] server.py <port> <data-path>"""

import calendar
import json
import os
import re
import secrets
import sys
from http.server import BaseHTTPRequestHandler, HTTPServer
from urllib.parse import parse_qsl, urlsplit

EXT = os.environ.get("LEDGER_EXT") == "1"
BUGS = set(filter(None, os.environ.get("LEDGER_BUGS", "").split(",")))  # pro generování očekávaných selhání
NAME = re.compile(r"[a-z][a-z0-9_-]{0,31}")
CUR = re.compile(r"[A-Z]{3}")
AMOUNT = re.compile(r"-?[0-9]+(\.[0-9]{1,2})?")
RATE = re.compile(r"[0-9]+(\.[0-9]{1,6})?")
EMAIL = re.compile(r"[^@\s]+@[^@\s]+\.[^@\s]+")
DATE = re.compile(r"([0-9]{4})-([0-9]{2})-([0-9]{2})")
MONTH = re.compile(r"([0-9]{4})-([0-9]{2})")
POSINT = re.compile(r"[1-9][0-9]*")


class HttpError(Exception):
    def __init__(self, status, body):
        self.status, self.body = status, body


def validation(fields):
    if fields:
        raise HttpError(422, {"error": "validation", "fields": fields})


def not_found():
    raise HttpError(404, {"error": "not_found"})


# ---------- values ----------

def is_date(s):
    m = DATE.fullmatch(s) if isinstance(s, str) else None
    if not m:
        return False
    y, mo, d = map(int, m.groups())
    return 1 <= mo <= 12 and 1 <= d <= calendar.monthrange(y, mo)[1]


def is_month(s):
    m = MONTH.fullmatch(s) if isinstance(s, str) else None
    return bool(m) and 1 <= int(m.group(2)) <= 12


def cents(s):
    neg = s.startswith("-")
    whole, _, frac = s.lstrip("-").partition(".")
    v = int(whole) * 100 + int((frac + "00")[:2])
    return -v if neg else v


def micro(s):
    whole, _, frac = s.partition(".")
    return int(whole) * 1_000_000 + int((frac + "000000")[:6])


def fmt_amount(c):
    sign = "-" if c < 0 else ""
    c = abs(c)
    return f"{sign}{c // 100}.{c % 100:02d}"


def fmt_rate(m):
    return f"{m // 1_000_000}.{m % 1_000_000:06d}"


def div_round(n, d):
    if "round" in BUGS:  # zaokrouhluje polovinu nahoru (−0,5 → 0)
        return (2 * n + d) // (2 * d)
    q, r = divmod(abs(n), d)
    if 2 * r >= d:
        q += 1
    return q if n >= 0 else -q


def to_czk(c, rate):
    return div_round(c * rate, 1_000_000)


def from_czk(c, rate):
    return div_round(c * 1_000_000, rate)


def missing(v):
    return v is None or v == ""


# ---------- state ----------

class Store:
    def __init__(self, path):
        self.path = path
        if os.path.exists(path):
            with open(path) as f:
                self.s = json.load(f)
        else:
            self.s = {"next_user": 1, "next_tx": 1, "users": [], "tokens": {}, "rates": {},
                      "accounts": {}, "txs": [], "budgets": {}}

    def save(self):
        tmp = self.path + ".tmp"
        with open(tmp, "w") as f:
            json.dump(self.s, f)
        os.replace(tmp, self.path)


class App:
    def __init__(self, store):
        self.st = store
        self.s = store.s

    # helpers
    def user_by_token(self, headers):
        h = headers.get("Authorization") or ""
        if not h.startswith("Bearer "):
            raise HttpError(401, {"error": "unauthenticated"})
        uid = self.s["tokens"].get(h[7:])
        if uid is None:
            raise HttpError(401, {"error": "unauthenticated"})
        return uid, h[7:]

    def rates(self, uid):
        return self.s["rates"].setdefault(str(uid), {})

    def accounts(self, uid):
        return self.s["accounts"].setdefault(str(uid), {})

    def rate(self, uid, cur):
        return 1_000_000 if cur == "CZK" else self.rates(uid).get(cur)

    def convert(self, uid, c, src, dst):
        if src == dst:
            return c
        if src != "CZK":
            c = to_czk(c, self.rate(uid, src))
        if dst != "CZK":
            c = from_czk(c, self.rate(uid, dst))
        return c

    def user_txs(self, uid):
        return [t for t in self.s["txs"] if t["user"] == uid]

    def account(self, uid, name):
        a = self.accounts(uid).get(name)
        if a is None:
            not_found()
        return a

    def balance(self, uid, name):
        return sum(t["cents"] for t in self.user_txs(uid) if t["account"] == name)

    def acc_json(self, uid, name):
        a = self.accounts(uid)[name]
        return {"name": name, "currency": a["currency"], "balance": fmt_amount(self.balance(uid, name))}

    def tx_json(self, t):
        return {"id": t["id"], "account": t["account"], "date": t["date"], "amount": fmt_amount(t["cents"]),
                "category": t["category"], "note": t["note"], "linked_id": t["linked"]}

    def new_tx(self, uid, account, date, c, category, note, linked=None):
        t = {"id": self.s["next_tx"], "user": uid, "account": account, "date": date, "cents": c,
             "category": category, "note": note, "linked": linked}
        self.s["next_tx"] += 1
        self.s["txs"].append(t)
        return t

    def find_tx(self, uid, raw):
        if not POSINT.fullmatch(raw):
            not_found()
        for t in self.s["txs"]:
            if t["id"] == int(raw) and (t["user"] == uid or "owner" in BUGS):
                return t
        not_found()

    def month_sums(self, uid, month):
        cats = {}
        for t in self.user_txs(uid):
            if t["date"][:7] != month or (t["category"] == "transfer" and "transfer" not in BUGS):
                continue
            cur = self.accounts(uid)[t["account"]]["currency"]
            c = self.convert(uid, t["cents"], cur, "CZK")
            inc, exp = cats.get(t["category"], (0, 0))
            cats[t["category"]] = (inc + c, exp) if c > 0 else (inc, exp + c)
        return cats

    @staticmethod
    def amount_field(fields, key, v, extra):
        if missing(v):
            fields[key] = "required"
        elif not isinstance(v, str) or not AMOUNT.fullmatch(v):
            fields[key] = "invalid"
        else:
            code = extra(cents(v))
            if code:
                fields[key] = code

    # ---------- dispatch ----------
    def handle(self, method, path, query, headers, raw_body):
        segs = [s for s in path.split("/")][1:]
        routes = [
            ("GET", ["health"], self.health, False, False),
            ("POST", ["users"], self.register, False, True),
            ("POST", ["tokens"], self.login, False, True),
            ("DELETE", ["tokens", "current"], self.logout, True, False),
            ("GET", ["me"], self.me, True, False),
            ("PUT", ["rates", None], self.set_rate, True, True),
            ("GET", ["rates"], self.list_rates, True, False),
            ("POST", ["accounts"], self.add_account, True, True),
            ("GET", ["accounts"], self.list_accounts, True, False),
            ("GET", ["accounts", None], self.get_account, True, False),
            ("POST", ["accounts", None, "transactions"], self.add_tx, True, True),
            ("GET", ["accounts", None, "transactions"], self.list_txs, True, False),
            ("GET", ["transactions", None], self.get_tx, True, False),
            ("DELETE", ["transactions", None], self.delete_tx, True, False),
            ("POST", ["transfers"], self.transfer, True, True),
            ("GET", ["reports", None], self.report, True, False),
        ]
        if EXT:
            routes += [
                ("PUT", ["budgets", None], self.set_budget, True, True),
                ("DELETE", ["budgets", None], self.delete_budget, True, False),
                ("GET", ["budgets", None, "status"], self.budget_status, True, False),
                ("POST", ["accounts", None, "imports"], self.import_csv, True, None),
            ]
        for m, pattern, fn, auth, body in routes:
            if m != method or len(pattern) != len(segs):
                continue
            if any(p is not None and p != s for p, s in zip(pattern, segs)):
                continue
            if any(p is None and s == "" for p, s in zip(pattern, segs)):
                continue
            params = [s for p, s in zip(pattern, segs) if p is None]
            ctx = {"query": query, "headers": headers, "raw": raw_body, "body_needed": body}
            if auth:
                ctx["user"], ctx["token"] = self.user_by_token(headers)
            return fn(ctx, *params)
        not_found()

    @staticmethod
    def body(ctx):
        try:
            data = json.loads(ctx["raw"].decode("utf-8"))
        except (ValueError, UnicodeDecodeError):
            raise HttpError(400, {"error": "bad_request"})
        if not isinstance(data, dict):
            raise HttpError(400, {"error": "bad_request"})
        return data

    # ---------- endpoints ----------
    def health(self, ctx):
        return 200, {"status": "ok"}

    def register(self, ctx):
        b = self.body(ctx)
        email, pw, f = b.get("email"), b.get("password"), {}
        if missing(email):
            f["email"] = "required"
        elif not isinstance(email, str) or len(email) > 254 or not EMAIL.fullmatch(email):
            f["email"] = "invalid"
        elif any(u["email"] == email.lower() for u in self.s["users"]):
            f["email"] = "taken"
        if missing(pw):
            f["password"] = "required"
        elif not isinstance(pw, str) or not 8 <= len(pw) <= 72:
            f["password"] = "invalid"
        validation(f)
        u = {"id": self.s["next_user"], "email": email.lower(), "password": pw}
        self.s["next_user"] += 1
        self.s["users"].append(u)
        self.st.save()
        return 201, {"id": u["id"], "email": u["email"]}

    def login(self, ctx):
        b = self.body(ctx)
        email, pw, f = b.get("email"), b.get("password"), {}
        if missing(email):
            f["email"] = "required"
        if missing(pw):
            f["password"] = "required"
        validation(f)
        for u in self.s["users"]:
            if isinstance(email, str) and u["email"] == email.lower() and u["password"] == pw:
                tok = secrets.token_hex(24)
                self.s["tokens"][tok] = u["id"]
                self.st.save()
                return 201, {"token": tok}
        raise HttpError(401, {"error": "invalid_credentials"})

    def logout(self, ctx):
        del self.s["tokens"][ctx["token"]]
        self.st.save()
        return 204, None

    def me(self, ctx):
        u = next(u for u in self.s["users"] if u["id"] == ctx["user"])
        return 200, {"id": u["id"], "email": u["email"]}

    def set_rate(self, ctx, cur):
        b = self.body(ctx)
        f = {}
        if not CUR.fullmatch(cur):
            f["currency"] = "invalid"
        elif cur == "CZK":
            f["currency"] = "base_currency"
        r = b.get("rate")
        if missing(r):
            f["rate"] = "required"
        elif not isinstance(r, str) or not RATE.fullmatch(r) or micro(r) == 0:
            f["rate"] = "invalid"
        validation(f)
        self.rates(ctx["user"])[cur] = micro(r)
        self.st.save()
        return 200, {"currency": cur, "rate": fmt_rate(micro(r))}

    def list_rates(self, ctx):
        rs = self.rates(ctx["user"])
        return 200, {"data": [{"currency": c, "rate": fmt_rate(rs[c])} for c in sorted(rs)]}

    def add_account(self, ctx):
        uid, b, f = ctx["user"], self.body(ctx), {}
        name, cur = b.get("name"), b.get("currency")
        if missing(name):
            f["name"] = "required"
        elif not isinstance(name, str) or not NAME.fullmatch(name):
            f["name"] = "invalid"
        elif name in self.accounts(uid):
            f["name"] = "taken"
        if missing(cur):
            f["currency"] = "required"
        elif not isinstance(cur, str) or not CUR.fullmatch(cur):
            f["currency"] = "invalid"
        elif self.rate(uid, cur) is None:
            f["currency"] = "no_rate"
        validation(f)
        self.accounts(uid)[name] = {"currency": cur}
        self.st.save()
        return 201, self.acc_json(uid, name)

    def list_accounts(self, ctx):
        uid = ctx["user"]
        cur = ctx["query"].get("currency") or "CZK"
        if not CUR.fullmatch(cur):
            validation({"currency": "invalid"})
        if self.rate(uid, cur) is None:
            validation({"currency": "no_rate"})
        accs = self.accounts(uid)
        total = sum(self.convert(uid, self.balance(uid, n), accs[n]["currency"], cur) for n in accs)
        return 200, {"data": [self.acc_json(uid, n) for n in sorted(accs)],
                     "total": {"currency": cur, "amount": fmt_amount(total)}}

    def get_account(self, ctx, name):
        self.account(ctx["user"], name)
        return 200, self.acc_json(ctx["user"], name)

    def add_tx(self, ctx, name):
        uid = ctx["user"]
        self.account(uid, name)
        b, f = self.body(ctx), {}
        d = b.get("date")
        if missing(d):
            f["date"] = "required"
        elif not is_date(d):
            f["date"] = "invalid"
        self.amount_field(f, "amount", b.get("amount"), lambda c: "zero" if c == 0 else None)
        cat = b.get("category")
        if missing(cat):
            f["category"] = "required"
        elif not isinstance(cat, str) or not NAME.fullmatch(cat):
            f["category"] = "invalid"
        note = b.get("note")
        if note is not None and (not isinstance(note, str) or len(note) > 200):
            f["note"] = "invalid"
        validation(f)
        t = self.new_tx(uid, name, d, cents(b["amount"]), cat, note or "")
        self.st.save()
        return 201, self.tx_json(t)

    def list_txs(self, ctx, name):
        uid, q = ctx["user"], ctx["query"]
        self.account(uid, name)
        f = {}
        for k in ("from", "to"):
            if q.get(k) and not is_date(q[k]):
                f[k] = "invalid"
        if q.get("category") and not NAME.fullmatch(q["category"]):
            f["category"] = "invalid"
        if q.get("page") and not POSINT.fullmatch(q["page"]):
            f["page"] = "invalid"
        if q.get("per_page") and not (POSINT.fullmatch(q["per_page"]) and int(q["per_page"]) <= 100):
            f["per_page"] = "invalid"
        validation(f)
        page, per = int(q.get("page") or 1), int(q.get("per_page") or 20)
        txs = sorted((t for t in self.user_txs(uid) if t["account"] == name
                      and (not q.get("from") or t["date"] >= q["from"])
                      and (not q.get("to") or t["date"] <= q["to"])
                      and (not q.get("category") or t["category"] == q["category"])),
                     key=lambda t: (t["date"], t["id"]))
        off = page * per if "page" in BUGS else (page - 1) * per
        return 200, {"data": [self.tx_json(t) for t in txs[off:off + per]],
                     "page": page, "per_page": per, "total": len(txs)}

    def get_tx(self, ctx, raw):
        return 200, self.tx_json(self.find_tx(ctx["user"], raw))

    def delete_tx(self, ctx, raw):
        t = self.find_tx(ctx["user"], raw)
        ids = {t["id"]} if "leg" in BUGS else {t["id"], t["linked"]}
        self.s["txs"] = [x for x in self.s["txs"] if x["id"] not in ids]
        self.st.save()
        return 204, None

    def transfer(self, ctx):
        uid, b, f = ctx["user"], self.body(ctx), {}
        accs = self.accounts(uid)
        for k in ("from", "to"):
            v = b.get(k)
            if missing(v):
                f[k] = "required"
            elif not isinstance(v, str) or v not in accs:
                f[k] = "unknown_account"
        d = b.get("date")
        if missing(d):
            f["date"] = "required"
        elif not is_date(d):
            f["date"] = "invalid"
        self.amount_field(f, "amount", b.get("amount"), lambda c: "not_positive" if c <= 0 else None)
        validation(f)
        src, dst = b["from"], b["to"]
        if src == dst:
            validation({"to": "same_account"})
        c = cents(b["amount"])
        conv = self.convert(uid, c, accs[src]["currency"], accs[dst]["currency"])
        t1 = self.new_tx(uid, src, d, -c, "transfer", f"to {dst}")
        t2 = self.new_tx(uid, dst, d, conv, "transfer", f"from {src}", linked=t1["id"])
        t1["linked"] = t2["id"]
        self.st.save()
        return 201, {"from": self.tx_json(t1), "to": self.tx_json(t2)}

    def report(self, ctx, month):
        if not is_month(month):
            validation({"month": "invalid"})
        cats = self.month_sums(ctx["user"], month)
        rows = sorted(((c, i, e) for c, (i, e) in cats.items()), key=lambda r: (r[1] + r[2], r[0]))
        ti, te = sum(r[1] for r in rows), sum(r[2] for r in rows)
        return 200, {"month": month, "currency": "CZK",
                     "categories": [{"category": c, "income": fmt_amount(i), "expense": fmt_amount(e),
                                     "net": fmt_amount(i + e)} for c, i, e in rows],
                     "total": {"income": fmt_amount(ti), "expense": fmt_amount(te), "net": fmt_amount(ti + te)}}

    # ---------- extension ----------
    def budgets(self, uid):
        return self.s["budgets"].setdefault(str(uid), {})

    def set_budget(self, ctx, cat):
        b, f = self.body(ctx), {}
        if not NAME.fullmatch(cat):
            f["category"] = "invalid"
        self.amount_field(f, "limit", b.get("limit"), lambda c: "not_positive" if c <= 0 else None)
        validation(f)
        self.budgets(ctx["user"])[cat] = cents(b["limit"])
        self.st.save()
        return 200, {"category": cat, "limit": fmt_amount(cents(b["limit"]))}

    def delete_budget(self, ctx, cat):
        if cat not in self.budgets(ctx["user"]):
            not_found()
        del self.budgets(ctx["user"])[cat]
        self.st.save()
        return 204, None

    def budget_status(self, ctx, month):
        if not is_month(month):
            validation({"month": "invalid"})
        uid = ctx["user"]
        cats, bs, data = self.month_sums(uid, month), self.budgets(uid), []
        for cat in sorted(bs):
            inc, exp = cats.get(cat, (0, 0))
            spent, limit = max(0, -(inc + exp)), bs[cat]
            status = "over" if spent > limit else "warn" if spent * 100 >= limit * 80 else "ok"
            data.append({"category": cat, "spent": fmt_amount(spent), "limit": fmt_amount(limit),
                         "remaining": fmt_amount(limit - spent), "status": status})
        return 200, {"month": month, "data": data}

    def import_csv(self, ctx, name):
        uid = ctx["user"]
        self.account(uid, name)
        ctype = (ctx["headers"].get("Content-Type") or "").split(";")[0].strip().lower()
        if ctype != "text/csv":
            raise HttpError(415, {"error": "unsupported_media_type"})
        try:
            text = ctx["raw"].decode("utf-8")
        except UnicodeDecodeError:
            raise HttpError(400, {"error": "bad_request"})
        lines = text.split("\n")
        if lines and lines[-1] == "":
            lines.pop()
        lines = [l[:-1] if l.endswith("\r") else l for l in lines]
        if not lines or lines[0] != "date,amount,category,note":
            raise HttpError(422, {"error": "invalid_header"})
        errors, rows = [], []
        for n, line in enumerate(lines[1:], start=2):
            if line == "":
                continue
            fields = parse_csv_line(line)
            if fields is None or len(fields) != 4:
                errors.append({"line": n, "field": None, "code": "field_count"})
                continue
            d, a, cat, note = fields
            err = None
            if not is_date(d):
                err = ("date", "invalid")
            elif not AMOUNT.fullmatch(a):
                err = ("amount", "invalid")
            elif cents(a) == 0:
                err = ("amount", "zero")
            elif not NAME.fullmatch(cat):
                err = ("category", "invalid")
            elif len(note) > 200:
                err = ("note", "invalid")
            if err:
                errors.append({"line": n, "field": err[0], "code": err[1]})
            else:
                rows.append((d, cents(a), cat, note))
        if errors:
            raise HttpError(422, {"error": "import", "rows": errors})
        ids = [self.new_tx(uid, name, d, c, cat, note)["id"] for d, c, cat, note in rows]
        self.st.save()
        return 201, {"imported": len(ids), "ids": ids}


def parse_csv_line(line):
    fields, i, n = [], 0, len(line)
    while True:
        if i < n and line[i] == '"':
            i += 1
            buf = []
            while True:
                if i >= n:
                    return None
                if line[i] == '"':
                    if i + 1 < n and line[i + 1] == '"':
                        buf.append('"')
                        i += 2
                        continue
                    i += 1
                    break
                buf.append(line[i])
                i += 1
            fields.append("".join(buf))
            if i < n and line[i] != ",":
                return None
        else:
            j = line.find(",", i)
            j = n if j < 0 else j
            if '"' in line[i:j]:
                return None
            fields.append(line[i:j])
            i = j
        if i >= n:
            return fields
        i += 1  # skip comma


class Handler(BaseHTTPRequestHandler):
    app: App

    def log_message(self, *a):
        pass

    def _go(self, method):
        parts = urlsplit(self.path)
        query = dict(parse_qsl(parts.query, keep_blank_values=True))
        raw = self.rfile.read(int(self.headers.get("Content-Length") or 0))
        try:
            status, body = self.app.handle(method, parts.path, query, self.headers, raw)
        except HttpError as e:
            status, body = e.status, e.body
        self.send_response(status)
        if body is None:
            self.send_header("Content-Length", "0")
            self.end_headers()
            return
        data = json.dumps(body).encode()
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def do_GET(self):
        self._go("GET")

    def do_POST(self):
        self._go("POST")

    def do_PUT(self):
        self._go("PUT")

    def do_DELETE(self):
        self._go("DELETE")

    def do_PATCH(self):
        self._go("PATCH")


def main():
    port, path = int(sys.argv[1]), sys.argv[2]
    Handler.app = App(Store(path))
    HTTPServer(("127.0.0.1", port), Handler).serve_forever()


if __name__ == "__main__":
    main()
