"""Ověří vliv tabů na počet tokenů: stejný kód s odsazením taby vs. mezerami.

Go (gofmt = taby) se převede na 4 mezery, Python (PEP 8 = 4 mezery) na taby.
Mění se jen úvodní odsazení řádků, nic jiného.
"""

import json
import os
import re
import sys
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

import tiktoken

from claude_count import EMPTY_DIR, input_tokens
from count_tokens import TASKS

ROOT = Path(__file__).parent
o200k = tiktoken.get_encoding("o200k_base").encode


def tabs_to_spaces(text: str) -> str:
    return re.sub(r"^\t+", lambda m: "    " * len(m.group()), text, flags=re.M)


def spaces_to_tabs(text: str) -> str:
    return re.sub(r"^(?: {4})+", lambda m: "\t" * (len(m.group()) // 4), text, flags=re.M)


def main() -> None:
    os.makedirs(EMPTY_DIR, exist_ok=True)
    baselines = {input_tokens("x") for _ in range(2)}
    if len(baselines) != 1:
        sys.exit(f"nestabilní základ: {baselines}")
    baseline = baselines.pop()

    variants = []
    for task in TASKS:
        go = (ROOT / "tasks" / task / "main.go").read_text()
        py = (ROOT / "tasks" / task / "main.py").read_text()
        variants += [
            (task, "Go", "taby", go),
            (task, "Go", "mezery", tabs_to_spaces(go)),
            (task, "Python", "mezery", py),
            (task, "Python", "taby", spaces_to_tabs(py)),
        ]

    def measure(v):
        task, lang, indent, text = v
        return task, lang, indent, input_tokens("x\n" + text) - baseline, len(o200k(text))

    with ThreadPoolExecutor(max_workers=4) as pool:
        results = list(pool.map(measure, variants))
    (ROOT / "indent_results.json").write_text(json.dumps(results, indent=2))

    print("| Jazyk | Odsazení | Claude | o200k |")
    print("|---|---|---|---|")
    for lang, indent in [("Go", "taby"), ("Go", "mezery"), ("Python", "mezery"), ("Python", "taby")]:
        c = sum(r[3] for r in results if r[1] == lang and r[2] == indent)
        o = sum(r[4] for r in results if r[1] == lang and r[2] == indent)
        print(f"| {lang} | {indent} | {c} | {o} |")


if __name__ == "__main__":
    main()
