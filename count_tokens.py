"""Spočítá tokeny ekvivalentních implementací v tasks/<task>/ a vypíše srovnání jazyků.

Tokenizéry:
  o200k   – tiktoken o200k_base (GPT-4o / GPT-5 rodina), offline
  cl100k  – tiktoken cl100k_base (GPT-4), offline
  claude  – Anthropic count_tokens API; jen když je nastaven ANTHROPIC_API_KEY
"""

import json
import os
import statistics
import sys
from pathlib import Path

import tiktoken

ROOT = Path(__file__).parent
TASKS = ["word_freq", "orders", "bank", "grid", "csv_stats", "shapes"]
LANGS = {
    "Python": "main.py",
    "TypeScript": "main.ts",
    "PHP": "main.php",
    "Go": "main.go",
    "Java": "Main.java",
    "Rust": "main.rs",
}
BASELINE = "Python"


def claude_counter():
    measured = ROOT / "claude_tokens.json"
    if measured.exists():
        data = json.loads(measured.read_text())
        by_text = {
            (ROOT / "tasks" / key.split("/")[0] / LANGS[key.split("/")[1]]).read_text(): n
            for key, n in data["tokens"].items()
        }
        print(f"(Claude tokeny z claude_tokens.json, model {data['model']})\n", file=sys.stderr)
        return by_text.__getitem__
    if not os.environ.get("ANTHROPIC_API_KEY"):
        return None
    import anthropic

    client = anthropic.Anthropic()
    model = os.environ.get("CLAUDE_MODEL", "claude-sonnet-5-5")

    def count(text: str) -> int:
        def n(content: str) -> int:
            return client.messages.count_tokens(
                model=model, messages=[{"role": "user", "content": content}]
            ).input_tokens

        # Odečte režii obálky zprávy, aby zůstaly jen tokeny samotného kódu.
        return n("x\n" + text) - n("x")

    return count


def strip_indent(text: str) -> str:
    return "\n".join(line.lstrip() for line in text.splitlines())


def main() -> None:
    encoders = {
        "o200k": tiktoken.get_encoding("o200k_base").encode,
        "cl100k": tiktoken.get_encoding("cl100k_base").encode,
    }
    counters = {name: (lambda t, e=enc: len(e(t))) for name, enc in encoders.items()}
    if claude := claude_counter():
        counters["claude"] = claude
    else:
        print("(ANTHROPIC_API_KEY není nastaven – Claude tokenizér přeskočen)\n", file=sys.stderr)

    rows = []
    for task in TASKS:
        for lang, filename in LANGS.items():
            text = (ROOT / "tasks" / task / filename).read_text()
            row = {
                "task": task,
                "lang": lang,
                "lines": sum(1 for line in text.splitlines() if line.strip()),
                "chars": len(text),
                "o200k_noindent": len(encoders["o200k"](strip_indent(text))),
            }
            for name, count in counters.items():
                row[name] = count(text)
            rows.append(row)

    (ROOT / "results.json").write_text(json.dumps(rows, indent=2))

    metric = "claude" if "claude" in counters else "o200k"
    lines = [f"# Tokenová náročnost jazyků (metrika: {metric})", ""]

    header = "| Úloha | " + " | ".join(LANGS) + " |"
    lines += [header, "|" + "---|" * (len(LANGS) + 1)]
    for task in TASKS:
        cells = [str(r[metric]) for r in rows if r["task"] == task]
        lines.append(f"| {task} | " + " | ".join(cells) + " |")

    def total(lang: str, key: str) -> int:
        return sum(r[key] for r in rows if r["lang"] == lang)

    lines.append("| **celkem** | " + " | ".join(f"**{total(l, metric)}**" for l in LANGS) + " |")

    lines += ["", f"## Souhrn (relativně k {BASELINE} = 1.00)", ""]
    keys = [k for k in ("claude", "o200k", "cl100k") if k in counters] + ["o200k_noindent", "lines", "chars"]
    lines += ["| Jazyk | " + " | ".join(keys) + " | medián poměru úloh |", "|" + "---|" * (len(keys) + 2)]
    ranked = sorted(LANGS, key=lambda l: total(l, metric))
    for lang in ranked:
        ratios = []
        for task in TASKS:
            mine = next(r[metric] for r in rows if r["task"] == task and r["lang"] == lang)
            base = next(r[metric] for r in rows if r["task"] == task and r["lang"] == BASELINE)
            ratios.append(mine / base)
        cells = [f"{total(lang, k)} ({total(lang, k) / total(BASELINE, k):.2f}×)" for k in keys]
        lines.append(f"| {lang} | " + " | ".join(cells) + f" | {statistics.median(ratios):.2f}× |")

    report = "\n".join(lines) + "\n"
    (ROOT / "results.md").write_text(report)
    print(report)


if __name__ == "__main__":
    main()
