#!/usr/bin/env python3
"""Black-box test runner for the ledger CLI.

Usage: python3 run_tests.py <tests-file> [--filter SUBSTRING] -- <program command...>
Example: python3 run_tests.py tests.txt -- ./ledger

Test file format:
    ### <test name>              starts a test; each test runs in a fresh empty directory
    @ file <name>                 following lines (up to "@ end") are written to <name>
    @ end
    $ <args>                      runs: <program> --db ledger.db <args>   (shell-like quoting)
    $$ <args>                     runs: <program> <args>                  (no --db added)
    <line>                        expected stdout line
    ! <line>                      expected stderr line
    ? <code>                      expected exit code (default 0)
"""

import os
import shlex
import subprocess
import sys
import tempfile
from dataclasses import dataclass, field
from pathlib import Path


@dataclass
class Step:
    args: list[str]
    add_db: bool
    stdout: list[str] = field(default_factory=list)
    stderr: list[str] = field(default_factory=list)
    code: int = 0


@dataclass
class Test:
    name: str
    files: dict[str, str] = field(default_factory=dict)
    steps: list[Step] = field(default_factory=list)


def parse(text: str) -> list[Test]:
    tests: list[Test] = []
    lines = text.split("\n")
    i = 0
    while i < len(lines):
        line = lines[i]
        if line.startswith("### "):
            tests.append(Test(line[4:].strip()))
        elif line.startswith("@ file "):
            name, body = line[7:].strip(), []
            i += 1
            while lines[i] != "@ end":
                body.append(lines[i])
                i += 1
            tests[-1].files[name] = "\n".join(body) + "\n"
        elif line.startswith("$$ ") or line == "$$":
            tests[-1].steps.append(Step(shlex.split(line[2:]), add_db=False))
        elif line.startswith("$ ") or line == "$":
            tests[-1].steps.append(Step(shlex.split(line[1:]), add_db=True))
        elif line.startswith("! "):
            tests[-1].steps[-1].stderr.append(line[2:])
        elif line.startswith("? "):
            tests[-1].steps[-1].code = int(line[2:])
        elif line and tests and tests[-1].steps:
            tests[-1].steps[-1].stdout.append(line)
        i += 1
    return tests


def resolve(program: list[str]) -> list[str]:
    return [str(Path(a).resolve()) if Path(a).exists() else a for a in program]


def execute(program: list[str], step: Step, cwd: str) -> tuple[list[str], list[str], int]:
    argv = program + (["--db", "ledger.db"] if step.add_db else []) + step.args
    p = subprocess.run(argv, cwd=cwd, capture_output=True, text=True, timeout=60)
    return p.stdout.splitlines(), p.stderr.splitlines(), p.returncode


def run_test(program: list[str], test: Test) -> str | None:
    with tempfile.TemporaryDirectory() as tmp:
        for name, body in test.files.items():
            (Path(tmp) / name).write_bytes(body.replace("\\r", "\r").encode())
        for step in test.steps:
            out, err, code = execute(program, step, tmp)
            if (out, err, code) != (step.stdout, step.stderr, step.code):
                return (
                    f"  $ {shlex.join(step.args)}\n"
                    f"  expected stdout {step.stdout}\n  actual   stdout {out}\n"
                    f"  expected stderr {step.stderr}\n  actual   stderr {err}\n"
                    f"  expected exit {step.code}, actual exit {code}"
                )
    return None


def main() -> int:
    if "--" not in sys.argv:
        print(__doc__)
        return 2
    sep = sys.argv.index("--")
    opts, program = sys.argv[1:sep], resolve(sys.argv[sep + 1 :])
    tests = parse(Path(opts[0]).read_text())
    if "--filter" in opts:
        needle = opts[opts.index("--filter") + 1]
        tests = [t for t in tests if needle in t.name]
    failed = 0
    for test in tests:
        try:
            problem = run_test(program, test)
        except (subprocess.TimeoutExpired, OSError) as e:
            problem = f"  {e}"
        if problem:
            failed += 1
            print(f"FAIL {test.name}\n{problem}")
    print(f"passed {len(tests) - failed}/{len(tests)}")
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main())
