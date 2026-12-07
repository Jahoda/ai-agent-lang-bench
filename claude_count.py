"""Změří tokeny Claude tokenizéru přes Claude Code CLI (`claude -p`), tedy v rámci předplatného.

Každý soubor se pošle jako prompt "x\n<kód>" a od celkového počtu vstupních tokenů se odečte
základ (prompt "x"). Výsledek se uloží do claude_tokens.json, odkud ho čte count_tokens.py.
"""

import json
import os
import subprocess
import sys
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

from count_tokens import LANGS, TASKS

ROOT = Path(__file__).parent
MODEL = os.environ.get("CLAUDE_MODEL", "claude-opus-5-5")
EMPTY_DIR = os.environ.get("EMPTY_DIR", "/tmp/token-bench-empty")


def input_tokens(prompt: str) -> int:
    cmd = [
        "claude", "-p", prompt,
        "--model", MODEL,
        "--output-format", "json",
        "--tools", "",
        "--strict-mcp-config",
        "--disable-slash-commands",
        "--no-session-persistence",
        "--setting-sources", "",
        "--system-prompt", "Reply with exactly: OK",
    ]
    # Pevný prázdný adresář: nic z projektu se nedostane do kontextu a cesta (která v kontextu je)
    # je u všech volání stejná, takže se v základu přesně odečte.
    out = subprocess.run(cmd, capture_output=True, text=True, cwd=EMPTY_DIR, check=True).stdout
    usage = json.loads(out)["usage"]
    return (
        usage["input_tokens"]
        + usage.get("cache_creation_input_tokens", 0)
        + usage.get("cache_read_input_tokens", 0)
    )


def main() -> None:
    os.makedirs(EMPTY_DIR, exist_ok=True)
    baselines = {input_tokens("x") for _ in range(2)}
    if len(baselines) != 1:
        sys.exit(f"nestabilní základ: {baselines}")
    baseline = baselines.pop()
    print(f"model {MODEL}, základ {baseline} tokenů", file=sys.stderr)

    jobs = [(t, l, (ROOT / "tasks" / t / f).read_text()) for t in TASKS for l, f in LANGS.items()]

    def measure(job: tuple[str, str, str]) -> tuple[str, int]:
        task, lang, text = job
        n = input_tokens("x\n" + text) - baseline
        print(f"  {task:10} {lang:10} {n}", file=sys.stderr)
        return f"{task}/{lang}", n

    with ThreadPoolExecutor(max_workers=4) as pool:
        results = dict(pool.map(measure, jobs))

    (ROOT / "claude_tokens.json").write_text(
        json.dumps({"model": MODEL, "baseline": baseline, "tokens": results}, indent=2)
    )


if __name__ == "__main__":
    main()
