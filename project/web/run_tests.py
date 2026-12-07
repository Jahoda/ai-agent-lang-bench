#!/usr/bin/env python3
"""Black-box test runner for the ledger JSON API.

Usage: python3 run_tests.py <tests-file> [--filter SUBSTRING] [--verbose] -- <server command...>
Example: python3 run_tests.py tests/tests.txt -- ./serve

For every test the runner starts `<server command> <port> <data-path>` in the current directory
with a fresh, not yet existing data path, waits for `GET /health` to return 200, sends the
requests in order and kills the server (its whole process group) at the end of the test.

Test file format:
    ### <test name>              starts a test
    > <METHOD> <path> [options]   a request; options:
                                    @<name>   send "Authorization: Bearer <token of name>"
                                    @@<text>  send "Authorization: Bearer <text>" literally
                                    raw       send the body lines exactly as written (no JSON check)
                                    csv       send the body with Content-Type: text/csv; a literal
                                              \\r in a body line is sent as a carriage return
                                  Following lines up to "< ..." are the request body (JSON unless
                                  raw/csv). No lines means no body.
    < <status>                    expected status; following lines up to the next directive are
                                  the expected JSON body (none for 204). The string "*" matches
                                  any string.
    = <name>                      store the "token" of the last response under <name>
    ! restart                     restart the server with the same data path
"""

import http.client
import json
import os
import signal
import socket
import subprocess
import sys
import tempfile
import time
from dataclasses import dataclass, field
from pathlib import Path


@dataclass
class Request:
    method: str
    path: str
    auth: str | None = None
    literal_auth: str | None = None
    raw: bool = False
    csv: bool = False
    body: list[str] = field(default_factory=list)
    status: int = 0
    expected: list[str] = field(default_factory=list)
    capture: str | None = None


@dataclass
class Test:
    name: str
    steps: list = field(default_factory=list)  # Request or "restart"


def parse(text: str) -> list[Test]:
    tests: list[Test] = []
    target = None
    for line in text.split("\n"):
        if line.startswith("### "):
            tests.append(Test(line[4:].strip()))
            target = None
        elif line.startswith("> "):
            method, path, *opts = line[2:].split()
            r = Request(method, path)
            for o in opts:
                if o.startswith("@@"):
                    r.literal_auth = o[2:]
                elif o.startswith("@"):
                    r.auth = o[1:]
                elif o in ("raw", "csv"):
                    setattr(r, o, True)
                else:
                    raise ValueError(f"unknown option {o!r} in {line!r}")
            tests[-1].steps.append(r)
            target = r.body
        elif line.startswith("< "):
            tests[-1].steps[-1].status = int(line[2:])
            target = tests[-1].steps[-1].expected
        elif line.startswith("= "):
            tests[-1].steps[-1].capture = line[2:].strip()
            target = None
        elif line.strip() == "! restart":
            tests[-1].steps.append("restart")
            target = None
        elif target is not None and (line.strip() or target is not tests[-1].steps[-1].expected):
            target.append(line)  # request bodies keep empty lines (CSV); trailing ones are dropped below
    for test in tests:
        for step in test.steps:
            if step != "restart":
                while step.body and not step.body[-1].strip():
                    step.body.pop()
    return tests


def free_port() -> int:
    with socket.socket() as s:
        s.bind(("127.0.0.1", 0))
        return s.getsockname()[1]


class Server:
    def __init__(self, program: list[str], data: str):
        self.program, self.data, self.proc, self.port = program, data, None, 0

    def start(self) -> None:
        self.port = free_port()
        self.proc = subprocess.Popen(self.program + [str(self.port), self.data], start_new_session=True,
                                     stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        deadline = time.time() + 180
        while time.time() < deadline:
            if self.proc.poll() is not None:
                raise RuntimeError(f"server exited with code {self.proc.returncode}")
            try:
                status, _, _ = self.request("GET", "/health", {}, None)
                if status == 200:
                    return
            except OSError:
                pass
            time.sleep(0.1)
        raise RuntimeError("server did not become healthy within 180 s")

    def stop(self) -> None:
        if self.proc and self.proc.poll() is None:
            try:
                os.killpg(self.proc.pid, signal.SIGTERM)
                self.proc.wait(timeout=5)
            except (ProcessLookupError, subprocess.TimeoutExpired):
                try:
                    os.killpg(self.proc.pid, signal.SIGKILL)
                except ProcessLookupError:
                    pass
                self.proc.wait()

    def request(self, method, path, headers, body):
        conn = http.client.HTTPConnection("127.0.0.1", self.port, timeout=120)
        try:
            conn.request(method, path, body=body, headers=headers)
            resp = conn.getresponse()
            return resp.status, resp.getheader("Content-Type") or "", resp.read()
        finally:
            conn.close()


def send(server: Server, r: Request, tokens: dict[str, str]):
    headers = {}
    token = tokens.get(r.auth, "") if r.auth else r.literal_auth
    if token is not None:
        headers["Authorization"] = f"Bearer {token}"
    body = None
    if r.body:
        text = "\n".join(r.body)
        if r.csv:
            body = (text.replace("\\r", "\r") + "\n").encode()
            headers["Content-Type"] = "text/csv"
        else:
            if not r.raw:
                json.loads(text)  # the test file itself must contain valid JSON
            body = text.encode()
            headers["Content-Type"] = "application/json"
    return server.request(r.method, r.path, headers, body)


def matches(expected, actual) -> bool:
    if expected == "*":
        return isinstance(actual, str)
    if isinstance(expected, dict):
        return isinstance(actual, dict) and expected.keys() == actual.keys() and all(
            matches(expected[k], actual[k]) for k in expected)
    if isinstance(expected, list):
        return isinstance(actual, list) and len(expected) == len(actual) and all(
            matches(e, a) for e, a in zip(expected, actual))
    return type(expected) is type(actual) and expected == actual


def check(r: Request, status: int, ctype: str, raw: bytes) -> str | None:
    if status != r.status:
        return f"status {status}, expected {r.status}; body: {raw[:300]!r}"
    if not r.expected:
        return None if raw.strip() == b"" else f"expected empty body, got {raw[:300]!r}"
    if not ctype.lower().startswith("application/json"):
        return f"Content-Type {ctype!r}, expected application/json"
    try:
        actual = json.loads(raw)
    except ValueError:
        return f"body is not JSON: {raw[:300]!r}"
    expected = json.loads("\n".join(r.expected))
    if not matches(expected, actual):
        return f"body {json.dumps(actual)}\n      expected {json.dumps(expected)}"
    return None


def run_test(program: list[str], test: Test, record=None) -> str | None:
    with tempfile.TemporaryDirectory() as tmp:
        server = Server(program, str(Path(tmp) / "data"))
        tokens: dict[str, str] = {}
        try:
            server.start()
            for step in test.steps:
                if step == "restart":
                    server.stop()
                    server.start()
                    continue
                status, ctype, raw = send(server, step, tokens)
                if record is not None:
                    record(step, status, raw)
                elif problem := check(step, status, ctype, raw):
                    return f"{step.method} {step.path}: {problem}"
                if step.capture:
                    tokens[step.capture] = json.loads(raw)["token"]
        except (RuntimeError, OSError, ValueError, KeyError) as e:
            return f"error: {e}"
        finally:
            server.stop()
    return None


def main() -> None:
    args = sys.argv[1:]
    if "--" not in args:
        sys.exit(__doc__)
    sep = args.index("--")
    opts, program = args[:sep], args[sep + 1:]
    tests = parse(Path(opts[0]).read_text())
    if "--filter" in opts:
        needle = opts[opts.index("--filter") + 1]
        tests = [t for t in tests if needle in t.name]
    program = [str(Path(a).resolve()) if Path(a).exists() else a for a in program]
    failed = 0
    for test in tests:
        problem = run_test(program, test)
        if problem:
            failed += 1
            print(f"FAIL {test.name}\n    {problem}")
        elif "--verbose" in opts:
            print(f"ok   {test.name}")
    print(f"passed {len(tests) - failed}/{len(tests)}")
    sys.exit(1 if failed else 0)


if __name__ == "__main__":
    main()
