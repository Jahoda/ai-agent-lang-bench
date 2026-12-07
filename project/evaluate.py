"""Vyhodnotí běhy agentů: sestavení, viditelné a skryté testy, velikost kódu v tokenech.

Usage: python3 evaluate.py [--claude] [run-name ...]   (bez jmen: všechny runs/*.json)
Výstup: runs/<name>.eval.json a souhrnná tabulka.
"""

import difflib
import json
import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
sys.path.insert(0, str(HERE.parent / "real"))
import tiktoken  # noqa: E402

from agent_run import FRAMEWORKS, LANGS  # noqa: E402
from claude_count import input_tokens  # noqa: E402
from otel_measure import normalize, strip_c_like, strip_python  # noqa: E402

o200k = tiktoken.get_encoding("o200k_base").encode
SKIP = re.compile(r"(^|/)(node_modules|target|build|dist|out|bin|tests)/|^run_tests\.py$")
LANG_NAME = {k: v[0] for k, v in LANGS.items()}


def sources(workdir: Path, exts: list[str]) -> list[Path]:
    return sorted(
        f for f in workdir.rglob("*")
        if f.is_file() and f.suffix in exts and not SKIP.search(f.relative_to(workdir).as_posix())
    )


FW_SKIP = re.compile(
    r"(^|/)(vendor|var|temp|log|storage|node_modules|tests)/|^bootstrap/cache/|"
    r"(^|/)(composer|symfony)\.lock$|^run_tests\.py$|^package(-lock)?\.json$"
)


def fw_files(root: Path) -> dict[str, Path]:
    out = {}
    for f in root.rglob("*"):
        rel = f.relative_to(root).as_posix()
        if f.is_file() and not FW_SKIP.search(rel) and (
            f.suffix in LANGS["laravel"][2] or f.name.startswith(".env")
        ):
            out[rel] = f
    return out


def strip_config(text: str) -> str:
    return "\n".join(l for l in text.splitlines() if not l.lstrip().startswith(("#", ";"))) + "\n"


def fw_sources(workdir: Path, lang: str) -> tuple[list[str], str, str]:
    """Nové soubory celé, změněné soubory jen přidané řádky (proti kostře)."""
    base = fw_files(HERE / "skeletons" / lang)
    names, raw, code = [], [], []
    for rel, f in sorted(fw_files(workdir).items()):
        text = f.read_text()
        if rel in base:
            old = base[rel].read_text()
            if old == text:
                continue
            text = "".join(
                l[1:] for l in difflib.unified_diff(old.splitlines(True), text.splitlines(True), n=0)
                if l.startswith("+") and not l.startswith("+++")
            )
        names.append(rel + (" (changed)" if rel in base else ""))
        raw.append(normalize(text))
        code.append(normalize(strip_c_like(text, "PHP") if f.suffix == ".php" else strip_config(text)))
    return names, "".join(raw), "".join(code)


def passed(workdir: Path, tests: Path) -> str:
    p = subprocess.run(["python3", "run_tests.py", str(tests), "--", "./ledger"],
                       cwd=workdir, capture_output=True, text=True, timeout=1800)
    m = re.search(r"passed (\d+/\d+)", p.stdout)
    return m.group(1) if m else "error"


def evaluate(name: str, use_claude: bool, baseline: int | None) -> dict:
    lang = name.rsplit("-", 1)[0]
    workdir = HERE / "runs" / name
    run = json.loads((HERE / "runs" / f"{name}.json").read_text())
    build = subprocess.run(["./build.sh"], cwd=workdir, capture_output=True, text=True, timeout=1800)
    if lang in FRAMEWORKS:
        files, raw, code = fw_sources(workdir, lang)
    else:
        files = sources(workdir, LANGS[lang][2])
        raw = "".join(normalize(f.read_text()) for f in files)
        code = "".join(
            normalize(strip_python(f.read_text()) if lang == "python" else strip_c_like(f.read_text(), LANG_NAME[lang]))
            for f in files
        )
    usage = run.get("usage", {})
    result = {
        "name": name, "lang": lang,
        "build_ok": build.returncode == 0,
        "visible": passed(workdir, HERE / "tests" / "tests.txt") if build.returncode == 0 else "build failed",
        "hidden": passed(workdir, HERE / "reference" / "hidden.txt") if build.returncode == 0 else "build failed",
        "files": len(files),
        **({"file_list": files} if lang in FRAMEWORKS else {}),
        "lines": code.count("\n"),
        "raw_o200k": len(o200k(raw)), "code_o200k": len(o200k(code)),
        "turns": run.get("num_turns"), "cost_usd": run.get("total_cost_usd"),
        "out_tokens": usage.get("output_tokens"),
        "in_tokens": sum(usage.get(k, 0) for k in
                         ("input_tokens", "cache_creation_input_tokens", "cache_read_input_tokens")),
        "wall_s": run.get("wall_seconds"),
    }
    if use_claude:
        result["raw_claude"] = input_tokens("x\n" + raw) - baseline
        result["code_claude"] = input_tokens("x\n" + code) - baseline
    (HERE / "runs" / f"{name}.eval.json").write_text(json.dumps(result, indent=2))
    return result


def main() -> None:
    use_claude = "--claude" in sys.argv
    names = [a for a in sys.argv[1:] if not a.startswith("--")] or sorted(
        p.stem for p in (HERE / "runs").glob("*.json") if not p.name.endswith(".eval.json")
    )
    baseline = input_tokens("x") if use_claude else None
    rows = [evaluate(n, use_claude, baseline) for n in names]
    keys = [k for k in rows[0] if k not in ("name", "lang", "file_list")]
    print("| běh | " + " | ".join(keys) + " |")
    print("|" + "---|" * (len(keys) + 1))
    for r in rows:
        print(f"| {r['name']} | " + " | ".join(str(r[k]) for k in keys) + " |")


if __name__ == "__main__":
    main()
