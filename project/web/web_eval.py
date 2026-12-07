"""Vyhodnotí webové běhy: sestavení, testy, velikost (přidaného) kódu v tokenech.

Usage: python3 web_eval.py [--claude] <run-name ...>      např. php-1 ext-laravel-2
Výstup: runs/<name>.eval.json a souhrnná tabulka.
"""

import difflib
import json
import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
PROJECT = HERE.parent
sys.path.insert(0, str(PROJECT))
sys.path.insert(0, str(PROJECT.parent))
sys.path.insert(0, str(PROJECT.parent / "real"))
import tiktoken  # noqa: E402

from agent_run import FRAMEWORKS, FW_EXTS  # noqa: E402
from claude_count import input_tokens  # noqa: E402
from otel_measure import normalize, strip_c_like  # noqa: E402

o200k = tiktoken.get_encoding("o200k_base").encode
EXTS = {"php": [".php"], "go": [".go"], "python": [".py"], "typescript": [".ts"], "phpstan": [".php", ".neon"]}
SKELETON = {"laravel-boost": "laravel-boost", "nette-plugins": "nette"}
ALL_EXTS = set(FW_EXTS) | {".go", ".py", ".ts"}
SKIP = re.compile(
    r"(^|/)(vendor|var|temp|log|storage|node_modules|tests|data)/|^bootstrap/cache/|"
    r"(^|/)(composer|symfony)\.lock$|^run_tests\.py$|^package(-lock)?\.json$|^go\.sum$"
)


def files(root: Path, exts) -> dict[str, Path]:
    out = {}
    for f in root.rglob("*"):
        rel = f.relative_to(root).as_posix()
        if f.is_file() and not SKIP.search(rel) and (f.suffix in exts or f.name.startswith(".env")):
            out[rel] = f
    return out


def strip(text: str, suffix: str) -> str:
    if suffix == ".php":
        return strip_c_like(text, "PHP")
    if suffix == ".go":
        return strip_c_like(text, "Go")
    return "\n".join(l for l in text.splitlines() if not l.lstrip().startswith(("#", ";"))) + "\n"


def sources(workdir: Path, base: Path | None, exts) -> tuple[list[str], str, str]:
    """Bez base: všechny soubory. S base: nové soubory celé, změněné jen přidané/změněné řádky."""
    old = files(base, exts) if base else {}
    names, raw, code = [], [], []
    for rel, f in sorted(files(workdir, exts).items()):
        text = f.read_text(errors="replace")
        if rel in old:
            before = old[rel].read_text(errors="replace")
            if before == text:
                continue
            text = "".join(l[1:] for l in difflib.unified_diff(before.splitlines(True), text.splitlines(True), n=0)
                           if l.startswith("+") and not l.startswith("+++"))
        names.append(rel + (" (changed)" if rel in old else ""))
        raw.append(normalize(text))
        code.append(normalize(strip(text, f.suffix)))
    return names, "".join(raw), "".join(code)


def passed(workdir: Path, tests: Path) -> str:
    p = subprocess.run(["python3", str(HERE / "run_tests.py"), str(tests), "--", "./serve"],
                       cwd=workdir, capture_output=True, text=True, timeout=3600)
    m = re.search(r"passed (\d+/\d+)", p.stdout)
    return m.group(1) if m else "error: " + (p.stdout + p.stderr)[-200:]


def evaluate(name: str, use_claude: bool, baseline: int | None) -> dict:
    ext = name.startswith("ext-")
    variant = name.removeprefix("ext-").rsplit("-", 1)[0]
    workdir = HERE / "runs" / name
    run = json.loads((HERE / "runs" / f"{name}.json").read_text())
    build = subprocess.run(["./build.sh"], cwd=workdir, capture_output=True, text=True, timeout=1800)
    if ext:
        files_, raw, code = sources(workdir, HERE / "runs" / f"{variant}-1", ALL_EXTS)
    elif variant.startswith("fix-"):
        files_, raw, code = sources(workdir, HERE / "bugfix" / "base" / variant[4:], ALL_EXTS)
    elif variant in SKELETON:
        files_, raw, code = sources(workdir, PROJECT / "skeletons" / SKELETON[variant], FW_EXTS)
    elif variant in FRAMEWORKS:
        files_, raw, code = sources(workdir, PROJECT / "skeletons" / variant, FW_EXTS)
    else:
        files_, raw, code = sources(workdir, None, EXTS[variant])
    ok = build.returncode == 0
    suites = {"visible": HERE / "tests" / "tests.txt", "hidden": HERE / "reference" / "hidden.txt"}
    if ext:
        suites |= {"ext_visible": HERE / "tests" / "ext-tests.txt", "ext_hidden": HERE / "reference" / "ext-hidden.txt"}
    usage = run.get("usage", {})
    result = {
        "name": name, "variant": variant, "ext": ext, "build_ok": ok,
        **{k: passed(workdir, v) if ok else "build failed" for k, v in suites.items()},
        "files": len(files_), "file_list": files_, "lines": code.count("\n"),
        "raw_o200k": len(o200k(raw)), "code_o200k": len(o200k(code)),
        "turns": run.get("num_turns"), "cost_usd": run.get("total_cost_usd"),
        "out_tokens": usage.get("output_tokens"),
        "in_tokens": sum(usage.get(k, 0) for k in ("input_tokens", "cache_creation_input_tokens", "cache_read_input_tokens")),
        "wall_s": run.get("wall_seconds"),
    }
    if use_claude:
        result["raw_claude"] = input_tokens("x\n" + raw) - baseline
        result["code_claude"] = input_tokens("x\n" + code) - baseline
    (HERE / "runs" / f"{name}.eval.json").write_text(json.dumps(result, indent=2, ensure_ascii=False))
    return result


def main() -> None:
    use_claude = "--claude" in sys.argv
    names = [a for a in sys.argv[1:] if not a.startswith("--")]
    baseline = input_tokens("x") if use_claude else None
    rows = [evaluate(n, use_claude, baseline) for n in names]
    keys = [k for k in rows[0] if k not in ("name", "variant", "ext", "file_list")]
    for r in rows:
        print(f"| {r['name']} | " + " | ".join(str(r.get(k)) for k in keys) + " |")


if __name__ == "__main__":
    main()
