#!/usr/bin/env python3
"""Referenční implementace SPEC.md (slouží jen ke generování očekávaných výstupů testů)."""

import json
import re
import sys
from dataclasses import asdict, dataclass, field
from datetime import date
from pathlib import Path

NAME_RE = re.compile(r"^[a-z][a-z0-9_-]{0,31}$")
CUR_RE = re.compile(r"^[A-Z]{3}$")
AMOUNT_RE = re.compile(r"^-?[0-9]+(\.[0-9]{1,2})?$")
RATE_RE = re.compile(r"^[0-9]+(\.[0-9]{1,6})?$")
DATE_RE = re.compile(r"^[0-9]{4}-[0-9]{2}-[0-9]{2}$")
MONTH_RE = re.compile(r"^[0-9]{4}-(0[1-9]|1[0-2])$")
BASE = "CZK"


class LedgerError(Exception):
    pass


class UsageError(Exception):
    pass


class ImportErrors(Exception):
    def __init__(self, lines: list[str]) -> None:
        self.lines = lines


@dataclass
class Tx:
    id: int
    account: str
    date: str
    cents: int
    category: str
    note: str
    link: int | None = None


@dataclass
class State:
    rates: dict[str, int] = field(default_factory=dict)  # mikro-CZK za jednotku
    accounts: dict[str, str] = field(default_factory=dict)  # jméno -> měna
    txs: list[Tx] = field(default_factory=list)
    budgets: dict[str, int] = field(default_factory=dict)
    next_id: int = 1


def load(path: Path) -> State:
    if not path.exists():
        return State()
    data = json.loads(path.read_text())
    data["txs"] = [Tx(**t) for t in data["txs"]]
    return State(**data)


def save(path: Path, state: State) -> None:
    path.write_text(json.dumps(asdict(state)))


def div_round(num: int, den: int) -> int:
    q, r = divmod(abs(num), den)
    if 2 * r >= den:
        q += 1
    return q if num >= 0 else -q


def parse_amount(s: str) -> int:
    if not AMOUNT_RE.match(s):
        raise LedgerError(f"invalid amount: {s}")
    neg = s.startswith("-")
    whole, _, frac = s.lstrip("-").partition(".")
    cents = int(whole) * 100 + int(frac.ljust(2, "0") or 0)
    return -cents if neg else cents


def parse_rate(s: str) -> int:
    if not RATE_RE.match(s):
        raise LedgerError(f"invalid rate: {s}")
    whole, _, frac = s.partition(".")
    micros = int(whole) * 1_000_000 + int(frac.ljust(6, "0") or 0)
    if micros == 0:
        raise LedgerError(f"invalid rate: {s}")
    return micros


def check_date(s: str) -> str:
    try:
        if not DATE_RE.match(s):
            raise ValueError
        date.fromisoformat(s)
    except ValueError:
        raise LedgerError(f"invalid date: {s}") from None
    return s


def check_month(s: str) -> str:
    if not MONTH_RE.match(s):
        raise LedgerError(f"invalid month: {s}")
    return s


def check_category(s: str) -> str:
    if not NAME_RE.match(s):
        raise LedgerError(f"invalid category: {s}")
    return s


def check_currency(s: str) -> str:
    if not CUR_RE.match(s):
        raise LedgerError(f"invalid currency: {s}")
    return s


def fmt(cents: int) -> str:
    sign = "-" if cents < 0 else ""
    return f"{sign}{abs(cents) // 100}.{abs(cents) % 100:02d}"


def fmt_rate(micros: int) -> str:
    return f"{micros // 1_000_000}.{micros % 1_000_000:06d}"


def rate_of(state: State, cur: str) -> int:
    if cur == BASE:
        return 1_000_000
    if cur not in state.rates:
        raise LedgerError(f"no rate for {cur}")
    return state.rates[cur]


def convert(state: State, cents: int, src: str, dst: str) -> int:
    if src == dst:
        return cents
    czk = cents if src == BASE else div_round(cents * rate_of(state, src), 1_000_000)
    return czk if dst == BASE else div_round(czk * 1_000_000, rate_of(state, dst))


def account(state: State, name: str) -> str:
    if name not in state.accounts:
        raise LedgerError(f"unknown account: {name}")
    return name


def split_options(args: list[str], allowed: set[str]) -> tuple[list[str], dict[str, str]]:
    positional, options = [], {}
    i = 0
    while i < len(args):
        if args[i].startswith("--"):
            if args[i] not in allowed or i + 1 >= len(args):
                raise UsageError
            options[args[i]] = args[i + 1]
            i += 2
        else:
            positional.append(args[i])
            i += 1
    return positional, options


def validated_tx(state: State, acc: str, d: str, amount: str, category: str) -> tuple[str, int, str]:
    check_date(d)
    cents = parse_amount(amount)
    if cents == 0:
        raise LedgerError("amount must not be zero")
    check_category(category)
    return d, cents, category


def add_tx(state: State, acc: str, d: str, cents: int, category: str, note: str) -> Tx:
    tx = Tx(state.next_id, acc, d, cents, category, note)
    state.next_id += 1
    state.txs.append(tx)
    return tx


def parse_csv_line(line: str) -> list[str]:
    fields, cur, i, quoted = [], [], 0, False
    while i < len(line):
        c = line[i]
        if quoted:
            if c == '"' and line[i + 1 : i + 2] == '"':
                cur.append('"')
                i += 1
            elif c == '"':
                quoted = False
            else:
                cur.append(c)
        elif c == '"':
            quoted = True
        elif c == ",":
            fields.append("".join(cur))
            cur = []
        else:
            cur.append(c)
        i += 1
    fields.append("".join(cur))
    return fields


def month_totals(state: State, month: str) -> dict[str, list[int]]:
    totals: dict[str, list[int]] = {}
    for tx in state.txs:
        if not tx.date.startswith(month + "-") or tx.category == "transfer":
            continue
        czk = convert(state, tx.cents, state.accounts[tx.account], BASE)
        t = totals.setdefault(tx.category, [0, 0])
        t[0 if czk > 0 else 1] += czk
    return totals


def run(state: State, cmd: list[str]) -> tuple[list[str], bool]:
    """Vrátí (řádky výstupu, zda se změnil stav)."""
    if not cmd:
        raise UsageError
    head, args = cmd[0], cmd[1:]
    sub = args[0] if args and head in ("rate", "account", "tx", "budget") else None
    if sub is not None:
        args = args[1:]
    key = f"{head} {sub}" if sub else head
    arity = {
        "rate set": 2, "rate list": 0, "account add": 2, "tx delete": 1, "tx import": 2,
        "transfer": 4, "report": 1, "budget set": 2, "budget check": 1,
    }
    if key in arity:
        if any(a.startswith("--") for a in args) or len(args) != arity[key]:
            raise UsageError
    elif key == "tx add":
        if len(args) < 4:
            raise UsageError
    elif key == "tx list":
        args, opts = split_options(args, {"--from", "--to", "--category"})
        if len(args) != 1:
            raise UsageError
    elif key == "balance":
        args, opts = split_options(args, {"--in"})
        if args:
            raise UsageError
    else:
        raise UsageError

    if key == "rate set":
        cur, rate = args
        check_currency(cur)
        if cur == BASE:
            raise LedgerError("cannot set rate for base currency")
        state.rates[cur] = parse_rate(rate)
        return ["ok"], True
    if key == "rate list":
        return [f"{c} {fmt_rate(r)}" for c, r in sorted(state.rates.items())], False
    if key == "account add":
        name, cur = args
        if not NAME_RE.match(name):
            raise LedgerError(f"invalid account name: {name}")
        check_currency(cur)
        if name in state.accounts:
            raise LedgerError(f"account already exists: {name}")
        rate_of(state, cur)
        state.accounts[name] = cur
        return ["ok"], True
    if key == "tx add":
        acc = account(state, args[0])
        d, cents, cat = validated_tx(state, acc, args[1], args[2], args[3])
        tx = add_tx(state, acc, d, cents, cat, " ".join(args[4:]))
        return [f"tx {tx.id}"], True
    if key == "tx delete":
        tid = args[0]
        target = next((t for t in state.txs if re.fullmatch(r"[1-9][0-9]*", tid) and t.id == int(tid)), None)
        if target is None:
            raise LedgerError(f"unknown transaction: {tid}")
        state.txs = [t for t in state.txs if t.id not in (target.id, target.link)]
        return ["ok"], True
    if key == "tx list":
        acc = account(state, args[0])
        lo = check_date(opts["--from"]) if "--from" in opts else None
        hi = check_date(opts["--to"]) if "--to" in opts else None
        cat = check_category(opts["--category"]) if "--category" in opts else None
        rows = [
            t for t in state.txs
            if t.account == acc and (lo is None or t.date >= lo) and (hi is None or t.date <= hi)
            and (cat is None or t.category == cat)
        ]
        rows.sort(key=lambda t: (t.date, t.id))
        return [" ".join(filter(None, [str(t.id), t.date, fmt(t.cents), t.category, t.note])) for t in rows], False
    if key == "tx import":
        acc = account(state, args[0])
        try:
            text = Path(args[1]).read_text()
        except OSError:
            raise LedgerError(f"cannot read file: {args[1]}") from None
        lines = [l.rstrip("\r") for l in text.split("\n")]
        if not lines or lines[0] != "date,amount,category,note":
            raise LedgerError("invalid header")
        rows, errors = [], []
        for n, line in enumerate(lines[1:], start=2):
            if line == "":
                continue
            fields = parse_csv_line(line)
            if len(fields) != 4:
                errors.append(f"line {n}: expected 4 fields")
                continue
            try:
                d, cents, cat = validated_tx(state, acc, *fields[:3])
                rows.append((d, cents, cat, fields[3]))
            except LedgerError as e:
                errors.append(f"line {n}: {e}")
        if errors:
            raise ImportErrors(errors)
        for d, cents, cat, note in rows:
            add_tx(state, acc, d, cents, cat, note)
        return [f"imported {len(rows)}"], True
    if key == "transfer":
        src, dst = account(state, args[0]), account(state, args[1])
        if src == dst:
            raise LedgerError("cannot transfer to the same account")
        d = check_date(args[2])
        cents = parse_amount(args[3])
        if cents <= 0:
            raise LedgerError("amount must be positive")
        converted = convert(state, cents, state.accounts[src], state.accounts[dst])
        a = add_tx(state, src, d, -cents, "transfer", f"to {dst}")
        b = add_tx(state, dst, d, converted, "transfer", f"from {src}")
        a.link, b.link = b.id, a.id
        return [f"tx {a.id} {b.id}"], True
    if key == "balance":
        target = check_currency(opts.get("--in", BASE))
        rate_of(state, target)
        out, total = [], 0
        for name, cur in sorted(state.accounts.items()):
            bal = sum(t.cents for t in state.txs if t.account == name)
            out.append(f"{name} {cur} {fmt(bal)}")
            total += convert(state, bal, cur, target)
        out.append(f"total {target} {fmt(total)}")
        return out, False
    if key == "report":
        totals = month_totals(state, check_month(args[0]))
        rows = sorted(totals.items(), key=lambda kv: (kv[1][0] + kv[1][1], kv[0]))
        out = [f"{c} {fmt(i)} {fmt(e)} {fmt(i + e)}" for c, (i, e) in rows]
        inc = sum(i for i, _ in totals.values())
        exp = sum(e for _, e in totals.values())
        return out + [f"total {fmt(inc)} {fmt(exp)} {fmt(inc + exp)}"], False
    if key == "budget set":
        cat = check_category(args[0])
        cents = parse_amount(args[1])
        if cents <= 0:
            raise LedgerError("amount must be positive")
        state.budgets[cat] = cents
        return ["ok"], True
    if key == "budget check":
        totals = month_totals(state, check_month(args[0]))
        out = []
        for cat, limit in sorted(state.budgets.items()):
            inc, exp = totals.get(cat, [0, 0])
            spent = max(0, -(inc + exp))
            status = "OVER" if spent > limit else "WARN" if spent * 100 >= limit * 80 else "OK"
            out.append(f"{cat} {fmt(spent)} {fmt(limit)} {fmt(limit - spent)} {status}")
        return out, False
    raise UsageError


def main(argv: list[str]) -> int:
    if len(argv) < 2 or argv[0] != "--db":
        print("error: usage", file=sys.stderr)
        return 2
    path = Path(argv[1])
    state = load(path)
    try:
        out, changed = run(state, argv[2:])
    except UsageError:
        print("error: usage", file=sys.stderr)
        return 2
    except ImportErrors as e:
        for line in e.lines:
            print(f"error: {line}", file=sys.stderr)
        return 1
    except LedgerError as e:
        print(f"error: {e}", file=sys.stderr)
        return 1
    if changed:
        save(path, state)
    for line in out:
        print(line)
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
