"""Nechá Claude Code (headless) implementovat SPEC.md v daném jazyce a změří spotřebu.

Usage: python3 agent_run.py <lang> <run-number>
Výsledek: runs/<lang>-<n>/ (kód agenta) a runs/<lang>-<n>.json (metriky).
"""

import json
import os
import shutil
import subprocess
import sys
import time
from pathlib import Path

HERE = Path(__file__).resolve().parent
BENCH = HERE.parent
MODEL = os.environ.get("CLAUDE_MODEL", "claude-opus-5-5")

LANGS = {
    "python": ("Python", "Python 3.14 (`python3`)", [".py"]),
    "typescript": (
        "TypeScript",
        "Node.js 24 and the TypeScript compiler `tsc` 7 (installed globally). `@types/node` is "
        "already installed in node_modules and package.json sets \"type\": \"module\". Compile with "
        "tsc in strict mode; do not install any other npm packages",
        [".ts"],
    ),
    "php": ("PHP", "PHP 8.4 CLI (`php`), no Composer packages", [".php"]),
    "go": ("Go", "Go 1.26 (`go`)", [".go"]),
    "java": ("Java", "JDK 15 (`javac`, `java`); language level 15, so no records or sealed types", [".java"]),
    "rust": ("Rust", "Rust 1.100 with cargo (`cargo`), edition 2024, no external crates", [".rs"]),
}

# PHP frameworky: (jméno, nainstalované balíčky). Kód se měří jen jako rozdíl proti kostře.
FRAMEWORKS = {
    "laravel": ("Laravel", "laravel/framework 13 (laravel/laravel skeleton; Artisan, Eloquent, validation, etc.)"),
    "symfony": ("Symfony", "symfony/skeleton 8.2 with symfony/console, framework-bundle, symfony/orm-pack "
                "(Doctrine ORM 3, DoctrineBundle, migrations) and symfony/validator"),
    "nette": ("Nette", "nette/web-project 3.3 (nette/di, nette/database, nette/utils, nette/schema, ...) plus "
              "contributte/console (Symfony Console integration for Nette)"),
}
FW_EXTS = [".php", ".yaml", ".yml", ".neon", ".xml", ".json", ".env"]
LANGS.update({k: (v[0], "PHP 8.4 CLI (`php`)", FW_EXTS) for k, v in FRAMEWORKS.items()})

FW_PROMPT = """Implement the program specified in SPEC.md as a {name} application.

This directory already contains a fresh {name} project created with `composer create-project`, with
dependencies installed in vendor/: {packages}.

Requirements:
- Write idiomatic, production-quality {name} code the way an experienced {name} developer would: use
  the framework's conventions and components (console commands, dependency injection, its database
  layer/ORM, validation, configuration, ...) where they fit.
- Do not install, update or remove Composer packages (there is no network access);
  `composer dump-autoload` is allowed.
- Toolchain available: PHP 8.4 CLI (`php`) with pdo_sqlite.
- Provide an executable `build.sh` that builds the program (it may do nothing if no build step is
  needed) and an executable `ledger` in this directory that runs the program with its arguments.
- Verify with: ./build.sh && python3 run_tests.py tests/tests.txt -- ./ledger
  All tests must pass. The tests cover only part of the spec; follow SPEC.md exactly.
- Do not write your own unit tests or documentation; the provided test suite is enough.
- Work only inside this directory.
"""

PROMPT = """Implement the program specified in SPEC.md in {name}.

Requirements:
- Write idiomatic, production-quality {name} the way an experienced {name} developer would,
  structured into files/modules as you see fit.
- Use only the {name} standard library. No third-party dependencies, no network access.
- Toolchain available: {toolchain}.
- Provide an executable `build.sh` that builds the program (it may do nothing if no build step is
  needed) and an executable `ledger` in this directory that runs the program with its arguments.
- Verify with: ./build.sh && python3 run_tests.py tests/tests.txt -- ./ledger
  All tests must pass. The tests cover only part of the spec; follow SPEC.md exactly.
- Do not write your own unit tests or documentation; the provided test suite is enough.
- Work only inside this directory.
"""

ALLOWED = [
    "Read", "Write", "Edit", "Glob", "Grep",
    "Bash(./build.sh:*)", "Bash(./ledger:*)", "Bash(python3 run_tests.py:*)", "Bash(chmod:*)",
    "Bash(ls:*)", "Bash(mkdir:*)", "Bash(cat:*)", "Bash(rm:*)", "Bash(cd:*)",
    "Bash(go:*)", "Bash(gofmt:*)", "Bash(cargo:*)", "Bash(rustc:*)", "Bash(javac:*)", "Bash(java:*)",
    "Bash(jar:*)", "Bash(tsc:*)", "Bash(node:*)", "Bash(php:*)", "Bash(python3:*)",
]
FW_ALLOWED = [
    "Bash(bin/console:*)", "Bash(./bin/console:*)", "Bash(composer dump-autoload:*)", "Bash(composer show:*)",
    "Bash(find:*)", "Bash(head:*)", "Bash(tail:*)", "Bash(wc:*)", "Bash(sqlite3:*)",
]


def prepare(workdir: Path, lang: str) -> None:
    if workdir.exists():
        shutil.rmtree(workdir)
    if lang in FRAMEWORKS:
        workdir.parent.mkdir(parents=True, exist_ok=True)
        subprocess.run(["cp", "-cR", str(HERE / "skeletons" / lang), str(workdir)], check=True)
    else:
        workdir.mkdir(parents=True)
    shutil.copy(HERE / "SPEC.md", workdir)
    shutil.copy(HERE / "run_tests.py", workdir)
    if (workdir / "tests").exists():  # ukázkové testy kostry (Laravel) nahradí testy benchmarku
        shutil.rmtree(workdir / "tests")
    shutil.copytree(HERE / "tests", workdir / "tests")
    if lang == "typescript":
        (workdir / "package.json").write_text('{ "private": true, "type": "module" }\n')
        shutil.copytree(BENCH / "node_modules" / "@types", workdir / "node_modules" / "@types")


def main() -> None:
    lang, n = sys.argv[1], sys.argv[2]
    name, toolchain, _ = LANGS[lang]
    workdir = HERE / "runs" / f"{lang}-{n}"
    prepare(workdir, lang)
    prompt = (FW_PROMPT.format(name=name, packages=FRAMEWORKS[lang][1]) if lang in FRAMEWORKS
              else PROMPT.format(name=name, toolchain=toolchain))
    allowed = ALLOWED + (FW_ALLOWED if lang in FRAMEWORKS else [])
    cmd = [
        "claude", "-p", prompt,
        "--model", MODEL,
        "--output-format", "json",
        "--permission-mode", "acceptEdits",
        "--allowedTools", *allowed,
        "--disallowedTools", "WebFetch", "WebSearch", "Agent",
        "--strict-mcp-config",
        "--setting-sources", "",
        "--no-session-persistence",
    ]
    start = time.time()
    proc = subprocess.run(cmd, cwd=workdir, capture_output=True, text=True, timeout=5400)
    elapsed = time.time() - start
    try:
        result = json.loads(proc.stdout)
    except json.JSONDecodeError:
        result = {"raw_stdout": proc.stdout[-5000:], "stderr": proc.stderr[-5000:]}
    result["wall_seconds"] = round(elapsed)
    (HERE / "runs" / f"{lang}-{n}.json").write_text(json.dumps(result, indent=2))
    usage = result.get("usage", {})
    print(json.dumps({
        "lang": lang, "run": n, "turns": result.get("num_turns"), "cost_usd": result.get("total_cost_usd"),
        "input": usage.get("input_tokens"), "cache_write": usage.get("cache_creation_input_tokens"),
        "cache_read": usage.get("cache_read_input_tokens"), "output": usage.get("output_tokens"),
        "wall_s": round(elapsed), "is_error": result.get("is_error"),
    }))


if __name__ == "__main__":
    main()
