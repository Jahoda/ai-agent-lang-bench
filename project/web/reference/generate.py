"""Doplní do testů (jen požadavky) očekávané odpovědi z referenční implementace.

Usage: python3 generate.py <input> <output> [--ext]
"""

import json
import os
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))
from run_tests import parse, run_test  # noqa: E402

SERVER = [sys.executable, str(Path(__file__).resolve().parent / "server.py")]


def main() -> None:
    src, dst = sys.argv[1:3]
    if "--ext" in sys.argv:
        os.environ["LEDGER_EXT"] = "1"
    out = []
    for test in parse(Path(src).read_text()):
        out.append(f"### {test.name}")
        results = {}

        def record(step, status, raw, results=results):
            results[id(step)] = (status, raw)

        problem = run_test(SERVER, test, record)
        if problem:
            sys.exit(f"{test.name}: {problem}")
        for step in test.steps:
            if step == "restart":
                out.append("! restart")
                continue
            opts = ([f"@{step.auth}"] if step.auth else []) + ([f"@@{step.literal_auth}"] if step.literal_auth is not None else []) \
                + (["raw"] if step.raw else []) + (["csv"] if step.csv else [])
            out.append(" ".join(["> " + step.method, step.path, *opts]))
            out += step.body
            status, raw = results[id(step)]
            out.append(f"< {status}")
            if raw:
                body = json.loads(raw)
                if isinstance(body, dict) and "token" in body:
                    body["token"] = "*"
                out.append(json.dumps(body, ensure_ascii=False))
            if step.capture:
                out.append(f"= {step.capture}")
        out.append("")
    Path(dst).write_text("\n".join(out))


if __name__ == "__main__":
    main()
