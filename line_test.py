"""Ověří, kolik tokenů stojí řádková struktura kódu (konce řádků a odsazení) v Claude vs. o200k.

Pro každý soubor se měří tři varianty:
  original – kód beze změny (hodnoty z claude_tokens.json)
  noindent – odstraněné úvodní odsazení, konce řádků zůstávají
  joined   – celý soubor na jednom řádku, každý úsek bílých znaků nahrazený jednou mezerou

original − joined = cena řádkové struktury. Pokud Claude tokenizér platí za řádky víc než o200k,
po spojení řádků se poměr Claude/o200k mezi jazyky srovná.
"""

import json
import os
import re
import sys
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

import tiktoken

from claude_count import EMPTY_DIR, input_tokens
from count_tokens import LANGS, TASKS

ROOT = Path(__file__).parent
o200k = tiktoken.get_encoding("o200k_base").encode


def noindent(text: str) -> str:
    return re.sub(r"^[ \t]+", "", text, flags=re.M)


def joined(text: str) -> str:
    return re.sub(r"\s+", " ", text).strip()


def main() -> None:
    os.makedirs(EMPTY_DIR, exist_ok=True)
    baselines = {input_tokens("x") for _ in range(2)}
    if len(baselines) != 1:
        sys.exit(f"nestabilní základ: {baselines}")
    baseline = baselines.pop()
    original = json.loads((ROOT / "claude_tokens.json").read_text())["tokens"]

    jobs = []
    for task in TASKS:
        for lang, filename in LANGS.items():
            text = (ROOT / "tasks" / task / filename).read_text()
            jobs += [(task, lang, "noindent", noindent(text)), (task, lang, "joined", joined(text))]

    def measure(job):
        task, lang, variant, text = job
        return task, lang, variant, input_tokens("x\n" + text) - baseline

    with ThreadPoolExecutor(max_workers=4) as pool:
        measured = list(pool.map(measure, jobs))

    rows = []
    for task in TASKS:
        for lang, filename in LANGS.items():
            text = (ROOT / "tasks" / task / filename).read_text()
            row = {
                "task": task,
                "lang": lang,
                "lines": len(text.splitlines()),
                "claude_original": original[f"{task}/{lang}"],
                "o200k_original": len(o200k(text)),
                "o200k_noindent": len(o200k(noindent(text))),
                "o200k_joined": len(o200k(joined(text))),
            }
            for t, l, variant, n in measured:
                if (t, l) == (task, lang):
                    row[f"claude_{variant}"] = n
            rows.append(row)
    (ROOT / "line_results.json").write_text(json.dumps(rows, indent=2))

    def s(lang: str, key: str) -> int:
        return sum(r[key] for r in rows if r["lang"] == lang)

    print("| Jazyk | řádky | Claude orig | Claude joined | o200k orig | o200k joined "
          "| poměr C/o orig | poměr C/o joined | Claude tok/řádek | o200k tok/řádek |")
    print("|" + "---|" * 10)
    for lang in LANGS:
        lines = s(lang, "lines")
        c_o, c_j = s(lang, "claude_original"), s(lang, "claude_joined")
        o_o, o_j = s(lang, "o200k_original"), s(lang, "o200k_joined")
        print(f"| {lang} | {lines} | {c_o} | {c_j} | {o_o} | {o_j} | {c_o / o_o:.2f} | {c_j / o_j:.2f} "
              f"| {(c_o - c_j) / lines:.2f} | {(o_o - o_j) / lines:.2f} |")

    print("\nnoindent (jen konce řádků, bez odsazení):")
    for lang in LANGS:
        print(f"  {lang:10} Claude {s(lang, 'claude_noindent')}  o200k {s(lang, 'o200k_noindent')}")


if __name__ == "__main__":
    main()
