"""Které konstrukce Go stojí nejvíc tokenů (Claude tokenizér, pro srovnání o200k).

1) Rozklad: každý řádek všech 6 Go souborů se zařadí do kategorie (zpracování chyb, importy,
   typy, …). Řádky jedné kategorie se spojí (s odsazením a konci řádků) a změří. Protože se
   tokeny na hranici řádků nesčítají, je součet kategorií jen přibližně roven celku.
2) Mikrotest: typické konstrukce se zopakují 20× pod sebou a změří; výsledek je cena
   jednoho výskytu včetně konce řádku.
"""

import json
import os
import re
import sys
from collections import defaultdict
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

import tiktoken

from claude_count import EMPTY_DIR, input_tokens
from count_tokens import TASKS

ROOT = Path(__file__).parent
o200k = tiktoken.get_encoding("o200k_base").encode
REPEAT = 20

SNIPPETS = {
    "if err != nil {": "\tif err != nil {",
    "return nil, err": "\t\treturn nil, err",
    "return err": "\t\treturn err",
    "log.Fatal(err)": "\t\tlog.Fatal(err)",
    "} (samotná)": "\t}",
    "x, err := f(s)": "\tn, err := strconv.Atoi(s)",
    "metoda: func (b *Bank) …": "func (b *Bank) Open(owner string, balance int) error {",
    "pole struktury s JSON tagem": '\tPrice float64 `json:"price"`',
    "for _, x := range xs {": "\tfor _, o := range orders {",
    "fmt.Printf(…)": '\tfmt.Printf("%s %d %.2f\\n", s.Customer, s.Orders, s.Total)',
    "slices.SortFunc + cmp": "\tslices.SortFunc(xs, func(a, b T) int { return cmp.Compare(b.Total, a.Total) })",
    "map literál": "\tsummaries := map[string]*Summary{}",
    "errors.New sentinel": '\tErrInvalidAmount = errors.New("invalid amount")',
    'import řádek "fmt"': '\t"fmt"',
}


def classify(text: str) -> list[tuple[str, str]]:
    """Vrátí (kategorie, řádek) pro každý neprázdný řádek gofmt kódu."""
    out = []
    block = None  # kategorie víceřádkového bloku, ve kterém jsme
    depth = 0
    for line in text.splitlines():
        s = line.strip()
        if not s:
            continue
        if block:
            out.append((block, line))
            depth += s.count("{") + s.count("(") - s.count("}") - s.count(")")
            if depth <= 0:
                block = None
            continue
        opens = s.count("{") + s.count("(") - s.count("}") - s.count(")")
        if s.startswith(("package ", "import")):
            cat = "importy a package"
        elif re.match(r"if (.*; )?err != nil \{$", s):
            cat = "zpracování chyb (if err != nil blok)"
        elif s.startswith("type "):
            cat = "deklarace typů a struktur"
        elif s.startswith("var (") or "errors.New" in s:
            cat = "deklarace chybových hodnot"
        elif s.startswith("func "):
            cat = "signatury funkcí a metod"
        elif s in ("}", "})", "},"):
            cat = "samostatné uzavírací závorky"
        elif re.match(r"(for|if|else|switch|case|default)\b", s):
            cat = "řídicí struktury (for/if/switch/case)"
        elif s.startswith("return"):
            cat = "return"
        elif re.search(r"\berr\b", s):
            cat = "příkazy vracející err (x, err := …)"
        else:
            cat = "ostatní příkazy"
        out.append((cat, line))
        if opens > 0 and cat in ("importy a package", "zpracování chyb (if err != nil blok)",
                                 "deklarace typů a struktur", "deklarace chybových hodnot"):
            block, depth = cat, opens
    return out


def main() -> None:
    os.makedirs(EMPTY_DIR, exist_ok=True)
    baselines = {input_tokens("x") for _ in range(2)}
    if len(baselines) != 1:
        sys.exit(f"nestabilní základ: {baselines}")
    baseline = baselines.pop()

    groups: dict[str, list[str]] = defaultdict(list)
    for task in TASKS:
        for cat, line in classify((ROOT / "tasks" / task / "main.go").read_text()):
            groups[cat].append(line)

    jobs = [("kategorie", cat, "\n".join(lines) + "\n") for cat, lines in groups.items()]
    jobs += [("snippet", name, (code + "\n") * REPEAT) for name, code in SNIPPETS.items()]

    def measure(job):
        kind, name, text = job
        return kind, name, input_tokens("x\n" + text) - baseline, len(o200k(text))

    with ThreadPoolExecutor(max_workers=4) as pool:
        results = list(pool.map(measure, jobs))
    (ROOT / "go_constructs.json").write_text(json.dumps(
        {"categories": {c: len(l) for c, l in groups.items()}, "results": results}, indent=2,
        ensure_ascii=False))

    cats = sorted((r for r in results if r[0] == "kategorie"), key=lambda r: -r[2])
    total = sum(r[2] for r in cats)
    print("## Rozklad Go kódu (všech 6 úloh)\n")
    print("| Kategorie | Řádky | Claude | Podíl | Claude/řádek | o200k | Claude/o200k |")
    print("|---|---|---|---|---|---|---|")
    for _, name, c, o in cats:
        n = len(groups[name])
        print(f"| {name} | {n} | {c} | {c / total:.0%} | {c / n:.1f} | {o} | {c / o:.2f} |")
    print(f"| **součet** | {sum(len(v) for v in groups.values())} | {total} | | | "
          f"{sum(r[3] for r in cats)} | {total / sum(r[3] for r in cats):.2f} |")

    print(f"\n## Mikrotest (cena 1 výskytu, průměr z {REPEAT} opakování)\n")
    print("| Konstrukce | Claude | o200k | Claude/o200k |")
    print("|---|---|---|---|")
    for _, name, c, o in sorted((r for r in results if r[0] == "snippet"), key=lambda r: -r[2]):
        print(f"| `{name}` | {c / REPEAT:.1f} | {o / REPEAT:.1f} | {c / o:.2f} |")


if __name__ == "__main__":
    main()
