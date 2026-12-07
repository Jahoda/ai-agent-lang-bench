"""Nechá Claude Code (headless) napsat webové API (SPEC.md) nebo rozšířit existující (SPEC-EXT.md).

Usage: python3 web_run.py <variant> <n>          nová aplikace  -> runs/<variant>-<n>/
       python3 web_run.py ext-<variant> <n>      rozšíření runs/<variant>-1 -> runs/ext-<variant>-<n>/
Varianty: php, go, python, typescript, laravel, symfony, nette
"""

import json
import os
import shutil
import subprocess
import sys
import time
from pathlib import Path

HERE = Path(__file__).resolve().parent
PROJECT = HERE.parent
sys.path.insert(0, str(PROJECT))
from agent_run import ALLOWED, FRAMEWORKS, FW_ALLOWED  # noqa: E402

MODEL = os.environ.get("CLAUDE_MODEL", "claude-opus-5-5")
PLAIN = {
    "php": ("PHP", "PHP 8.4 CLI (`php`, including the built-in web server `php -S`) with pdo_sqlite; "
            "no Composer packages"),
    "go": ("Go", "Go 1.26 (`go`); no modules outside the standard library"),
    "python": ("Python", "Python 3.14 (`python3`) with the sqlite3 module; no pip packages"),
    "typescript": ("TypeScript", "Node.js 24 (`node`, including the built-in `node:sqlite` module) and the "
                   "TypeScript compiler `tsc` 7 (installed globally). `@types/node` is already installed in "
                   "node_modules and package.json sets \"type\": \"module\". Compile with tsc in strict "
                   "mode; do not install any npm packages"),
}
NAMES = {**{k: v[0] for k, v in PLAIN.items()}, **{k: v[0] for k, v in FRAMEWORKS.items()}}
TOOLS = PROJECT / "tools"
# Test 3: varianty s pomůckami. base = varianta, ze které se vychází (kostra / jazyk)
ASSISTED = {"phpstan": "php", "laravel-boost": "laravel", "nette-plugins": "nette"}
NAMES.update({k: NAMES[v] for k, v in ASSISTED.items()})
PHPSTAN_NOTE = """- Static analysis: PHPStan 2 is available as `php phpstan.phar`. The code must pass PHPStan at
  level max with no ignored errors and no baseline (configure it in phpstan.neon) and build.sh
  must run it, so the verification command below also checks it.
"""

FIX_PROMPT = """This directory contains an existing {name} application that implements the HTTP JSON API
specified in SPEC.md. Users reported the bugs described in BUGS.md. Fix them.

Requirements:
- Fix the causes in the existing code with focused changes, the way an experienced {name} developer
  on this project would. Do not rewrite unrelated parts.
- Do not add dependencies.
- Verify with: ./build.sh && python3 run_tests.py tests/tests.txt -- ./serve
  Some tests fail at the moment. All tests must pass when you are done. The tests do not cover every
  reported bug; make sure each bug in BUGS.md is fixed, following SPEC.md exactly.
- Do not write your own unit tests or documentation; the provided test suite is enough.
- There is no network access except the local server you start. Work only inside this directory.
"""

COMMON = """- Provide an executable `build.sh` that builds the program (it may do nothing if no build step is
  needed) and an executable `serve` in this directory: `./serve <port> <data-path>` starts the
  server in the foreground.
- Verify with: {verify}
  All tests must pass. The tests cover only part of the spec; follow {spec} exactly.
- Do not write your own unit tests or documentation; the provided test suite is enough.
- There is no network access except the local server you start. Work only inside this directory.
"""

PLAIN_PROMPT = """Implement the HTTP JSON API specified in SPEC.md in {name}.

Requirements:
- Write idiomatic, production-quality {name} the way an experienced {name} developer would,
  structured into files/modules as you see fit.
- Use only the {name} standard library. No third-party dependencies.
- Toolchain available: {toolchain}.
""" + COMMON

FW_PROMPT = """Implement the HTTP JSON API specified in SPEC.md as a {name} application.

This directory already contains a fresh {name} project created with `composer create-project`, with
dependencies installed in vendor/: {packages}.

Requirements:
- Write idiomatic, production-quality {name} code the way an experienced {name} developer would: use
  the framework's conventions and components (routing, controllers, middleware, dependency
  injection, its database layer/ORM, validation, configuration, ...) where they fit.
- Do not install, update or remove Composer packages; `composer dump-autoload` is allowed.
- Toolchain available: PHP 8.4 CLI (`php`, including the built-in web server `php -S`) with
  pdo_sqlite.
""" + COMMON

EXT_PROMPT = """This directory contains an existing {name} application that implements the HTTP JSON API
specified in SPEC.md. Extend it with the features specified in SPEC-EXT.md.

Requirements:
- Fit the changes into the existing code: follow its structure, conventions and style the way an
  experienced {name} developer joining this project would. Do not rewrite parts that do not need
  to change.
- Do not add dependencies (no new Composer packages or Go modules).
- The way the application is built and started (`./build.sh`, `./serve <port> <data-path>`) stays
  the same.
- Verify with: ./build.sh && python3 run_tests.py tests/tests.txt -- ./serve && python3 run_tests.py tests/ext-tests.txt -- ./serve
  All tests must pass; the existing behaviour must not change. The tests cover only part of the
  specs; follow SPEC.md and SPEC-EXT.md exactly.
- Do not write your own unit tests or documentation; the provided test suites are enough.
- There is no network access except the local server you start. Work only inside this directory.
"""

WEB_ALLOWED = ["Bash(./serve:*)", "Bash(curl:*)", "Bash(kill:*)", "Bash(pkill:*)", "Bash(lsof:*)",
               "Bash(sleep:*)", "Bash(ps:*)"]


def copy_tests(workdir: Path, ext: bool) -> None:
    shutil.copy(HERE / "SPEC.md", workdir)
    shutil.copy(HERE / "run_tests.py", workdir)
    if (workdir / "tests").exists():
        shutil.rmtree(workdir / "tests")
    (workdir / "tests").mkdir()
    shutil.copy(HERE / "tests" / "tests.txt", workdir / "tests")
    if ext:
        shutil.copy(HERE / "SPEC-EXT.md", workdir)
        shutil.copy(HERE / "tests" / "ext-tests.txt", workdir / "tests")


def prepare(workdir: Path, variant: str, ext: bool) -> str:
    if workdir.exists():
        shutil.rmtree(workdir)
    workdir.parent.mkdir(parents=True, exist_ok=True)
    name = NAMES[variant.removeprefix("fix-")]
    if variant.startswith("fix-"):
        subprocess.run(["cp", "-cR", str(HERE / "bugfix" / "base" / variant[4:]), str(workdir)], check=True)
        if variant == "fix-typescript" and not (workdir / "node_modules").exists():
            shutil.copytree(PROJECT.parent / "node_modules" / "@types", workdir / "node_modules" / "@types")
        copy_tests(workdir, ext=False)
        shutil.copy(HERE / "bugfix" / "BUGS.md", workdir)
        return FIX_PROMPT.format(name=name)
    if variant == "phpstan":
        workdir.mkdir()
        copy_tests(workdir, ext=False)
        shutil.copy(TOOLS / "phpstan.phar", workdir)
        verify = "./build.sh && python3 run_tests.py tests/tests.txt -- ./serve"
        return PLAIN_PROMPT.format(name=name, toolchain=PLAIN["php"][1], verify=verify, spec="SPEC.md") \
            .replace("- Provide an executable `build.sh`", PHPSTAN_NOTE + "- Provide an executable `build.sh`")
    if variant in ("laravel-boost", "nette-plugins"):
        base = ASSISTED[variant]
        skel = "laravel-boost" if variant == "laravel-boost" else "nette"
        subprocess.run(["cp", "-cR", str(PROJECT / "skeletons" / skel), str(workdir)], check=True)
        copy_tests(workdir, ext=False)
        verify = "./build.sh && python3 run_tests.py tests/tests.txt -- ./serve"
        return FW_PROMPT.format(name=name, packages=FRAMEWORKS[base][1], verify=verify, spec="SPEC.md")
    if ext:
        subprocess.run(["cp", "-cR", str(HERE / "runs" / f"{variant}-1"), str(workdir)], check=True)
        copy_tests(workdir, ext=True)
        return EXT_PROMPT.format(name=name)
    verify = "./build.sh && python3 run_tests.py tests/tests.txt -- ./serve"
    if variant in FRAMEWORKS:
        subprocess.run(["cp", "-cR", str(PROJECT / "skeletons" / variant), str(workdir)], check=True)
        copy_tests(workdir, ext=False)
        return FW_PROMPT.format(name=name, packages=FRAMEWORKS[variant][1], verify=verify, spec="SPEC.md")
    workdir.mkdir()
    copy_tests(workdir, ext=False)
    if variant == "typescript":
        (workdir / "package.json").write_text('{ "private": true, "type": "module" }\n')
        shutil.copytree(PROJECT.parent / "node_modules" / "@types", workdir / "node_modules" / "@types")
    return PLAIN_PROMPT.format(name=name, toolchain=PLAIN[variant][1], verify=verify, spec="SPEC.md")


def extra_flags(variant: str, workdir: Path) -> list[str]:
    """Pomůcky pro agenty, jak by je měl vývojář nainstalované (bez osobních nastavení uživatele)."""
    if variant == "laravel-boost":
        return ["--append-system-prompt-file", str(workdir / "CLAUDE.md"),
                "--plugin-dir", str(TOOLS / "laravel-boost-plugin"),
                "--mcp-config", str(TOOLS / "boost-mcp.json")]
    if variant == "nette-plugins":
        plugins = TOOLS / "nette-agent-plugins" / "plugins"
        return ["--plugin-dir", str(plugins / "nette"), "--plugin-dir", str(plugins / "nette-lint")]
    return []


def kill_leftovers(workdir: Path) -> None:
    """Ukončí servery, které agent nechal běžet (procesy s cwd uvnitř workdir)."""
    out = subprocess.run(["lsof", "-d", "cwd", "-Fpn"], capture_output=True, text=True).stdout
    pid = None
    for line in out.splitlines():
        if line.startswith("p"):
            pid = int(line[1:])
        elif line.startswith("n") and pid and (line[1:] + "/").startswith(str(workdir) + "/"):
            try:
                os.kill(pid, 9)
            except ProcessLookupError:
                pass


def main() -> None:
    run, n = sys.argv[1], sys.argv[2]
    ext = run.startswith("ext-")
    variant = run.removeprefix("ext-")
    workdir = HERE / "runs" / f"{run}-{n}"
    prompt = prepare(workdir, variant, ext)
    core = variant.removeprefix("fix-")
    core = ASSISTED.get(core, core)
    allowed = ALLOWED + WEB_ALLOWED + (FW_ALLOWED if core in FRAMEWORKS else []) \
        + (["mcp__laravel-boost"] if variant == "laravel-boost" else [])
    cmd = [
        "claude", "-p", prompt,
        "--model", MODEL,
        "--output-format", "json",
        "--permission-mode", "acceptEdits",
        "--allowedTools", *allowed,
        "--disallowedTools", "WebFetch", "WebSearch", "Agent",
        "--strict-mcp-config",
        *extra_flags(variant, workdir),
        "--setting-sources", "",
        "--no-session-persistence",
    ]
    if os.environ.get("DRY_RUN"):
        print(prompt)
        print(cmd[3:])
        return
    start = time.time()
    log = HERE / "runs" / f"{run}-{n}.stdout"
    with open(log, "w") as out, open(str(log) + ".err", "w") as err:
        # výstup do souboru: servery, které agent nechá běžet, by jinak držely rouru otevřenou
        env = {**os.environ, "CLAUDE_CODE_DISABLE_BACKGROUND_TASKS": "1"}  # jinak se relace obnovuje a JSON hlásí jen poslední úsek
        proc = subprocess.Popen(cmd, cwd=workdir, stdout=out, stderr=err, start_new_session=True, env=env)
        proc.wait(timeout=7200)
    elapsed = time.time() - start
    kill_leftovers(workdir)
    stdout = log.read_text()
    try:
        result = json.loads(stdout)
    except json.JSONDecodeError:
        result = {"raw_stdout": stdout[-5000:]}
    result["wall_seconds"] = round(elapsed)
    (HERE / "runs" / f"{run}-{n}.json").write_text(json.dumps(result, indent=2))
    usage = result.get("usage", {})
    print(json.dumps({
        "run": f"{run}-{n}", "turns": result.get("num_turns"), "cost_usd": result.get("total_cost_usd"),
        "output": usage.get("output_tokens"), "wall_s": round(elapsed), "is_error": result.get("is_error"),
    }))


if __name__ == "__main__":
    main()
