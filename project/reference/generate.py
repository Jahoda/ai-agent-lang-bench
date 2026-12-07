"""Doplní do souboru s testy (jen příkazy a soubory) očekávané výstupy z referenční implementace.

Usage: python3 generate.py <input.txt> <output.txt>
"""

import shlex
import sys
import tempfile
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))
from run_tests import execute, parse  # noqa: E402

REFERENCE = [sys.executable, str(Path(__file__).resolve().parent / "ledger.py")]


def main() -> None:
    src, dst = sys.argv[1:3]
    out = []
    for test in parse(Path(src).read_text()):
        out.append(f"### {test.name}")
        for name, body in test.files.items():
            out += [f"@ file {name}", body.rstrip("\n"), "@ end"]
        with tempfile.TemporaryDirectory() as tmp:
            for name, body in test.files.items():
                (Path(tmp) / name).write_bytes(body.replace("\\r", "\r").encode())
            for step in test.steps:
                stdout, stderr, code = execute(REFERENCE, step, tmp)
                out.append(("$ " if step.add_db else "$$ ") + shlex.join(step.args))
                out += stdout + [f"! {l}" for l in stderr]
                if code:
                    out.append(f"? {code}")
        out.append("")
    Path(dst).write_text("\n".join(out))


if __name__ == "__main__":
    main()
