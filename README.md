# Který programovací jazyk je nejlepší pro AI agenty

Měření, kolik stojí práce AI agenta (Claude Code s modelem Claude Opus 5.5) v různých jazycích a PHP
frameworcích. Agent podle stejné specifikace staví, rozšiřuje a opravuje stejnou aplikaci a měří se
cena, počet kroků a spotřeba tokenů. Správnost hlídají testy černé skříňky, včetně skryté sady.

Článek s výsledky: <https://jecas.cz/jazyk-pro-ai-agenty>

## Hlavní výsledky

| Úloha | Python | TypeScript | Go | PHP | Laravel | Symfony | Nette |
|---|---|---|---|---|---|---|---|
| CLI aplikace od nuly | $0,61 | $0,67 | $0,74 | $0,70 | $1,24 | $2,65 | $1,73 |
| Webové API od nuly | $1,33 | $1,27 | $1,33 | $1,87 (medián $1,36) | $2,18 | $2,70 | $3,14 |
| Rozšíření webového API | $0,67 | $0,94 | $0,80 | $0,80 | $1,21 | $1,18 | $0,99 |
| Oprava 5 chyb | $0,25 | $0,23 | $0,27 | $0,25 | $0,23 | $0,32 | $0,23 |
| Tokeny na webové API od nuly | 1,0 mil. | 0,9 mil. | 0,9 mil. | 1,9 mil. | 2,4 mil. | 4,0 mil. | 4,8 mil. |

Průměry ze 3 běhů na variantu. Ceny jsou ekvivalent ceny API, jak je počítá Claude Code. Všechny
varianty prošly viditelnými i skrytými testy.

Další varianty webového API od nuly: PHP + PHPStan level max $1,70, Laravel + Laravel Boost $2,73,
Nette + oficiální agent-plugins $2,52. CLI aplikace navíc v Rustu ($0,80) a Javě ($0,85).

## Obsah

| Cesta | Co obsahuje |
|---|---|
| `tasks/`, `count_tokens.py`, `check.sh`, `results.md` | Délka kódu: 6 malých úloh v Pythonu, TypeScriptu, PHP, Go, Javě a Rustu |
| `real/otel_measure.py` | Délka reálného kódu (tracing v oficiálních SDK OpenTelemetry) |
| `claude_count.py` | Počítání tokenů tokenizérem Claude přes `claude -p` |
| `project/SPEC.md`, `project/tests/`, `project/reference/` | CLI aplikace: specifikace, testy, referenční implementace |
| `project/agent_run.py`, `project/evaluate.py` | Spuštění agenta a vyhodnocení CLI běhů |
| `project/skeletons/` | Kostry Laravelu, Symfony, Nette a Laravelu s Boostem (bez `vendor`) |
| `project/web/SPEC.md`, `project/web/SPEC-EXT.md` | Webové JSON API a jeho rozšíření (rozpočty, import CSV) |
| `project/web/tests/`, `project/web/reference/` | Viditelné testy, referenční server a generátor očekávaných výstupů (skryté testy v `reference/`) |
| `project/web/bugfix/` | Aplikace s 5 vloženými chybami (`base/`), čisté verse (`clean/`), popis chyb (`BUGS.md`, `INJECT.md`), patche a skript `inject/inject.py` pro Python a TypeScript |
| `project/web/web_run.py`, `project/web/web_eval.py` | Spuštění agenta a vyhodnocení webových běhů |
| `project/runs/`, `project/web/runs/` | Naměřená data: `<běh>.json` (cena, kroky, tokeny) a `<běh>.eval.json` (testy, velikost kódu) |

Pracovní kopie aplikací, které agenti napsali, v repozitáři nejsou (stovky MB).

## Spuštění

Potřeba: Python 3.12+, PHP 8.4 s Composerem, Go, Node.js, Java, Rust a přihlášený
[Claude Code](https://claude.com/claude-code).

```bash
./setup.sh          # s OTEL=1 navíc stáhne SDK OpenTelemetry pro real/otel_measure.py
```

Délka kódu:

```bash
./check.sh
.venv/bin/python count_tokens.py
```

Webové API (varianty `python`, `typescript`, `php`, `go`, `laravel`, `symfony`, `nette`, `phpstan`, `laravel-boost`,
`nette-plugins`; rozšíření `ext-<varianta>`, opravy `fix-<varianta>`):

```bash
cd project/web
python3 web_run.py laravel 1          # běh runs/laravel-1
EMPTY_DIR=/tmp/empty ../../.venv/bin/python web_eval.py --claude laravel-1
```

Rozšíření `ext-<varianta>-N` vychází z hotového běhu `<varianta>-1`. CLI úloha se spouští obdobně
přes `project/agent_run.py` a `project/evaluate.py`.

## Podmínky běhů

- `claude -p --model claude-opus-5-5 --setting-sources ""`: bez uživatelských a projektových
  nastavení a bez `CLAUDE.md`, bez přístupu na web, bez subagentů, s povolenými jen potřebnými
  příkazy (viz `web_run.py`).
- `CLAUDE_CODE_DISABLE_BACKGROUND_TASKS=1`, jinak agent pouštěl testy na pozadí a výsledný JSON
  hlásil jen poslední úsek práce.
- Laravel Boost dostává své pokyny přes `--append-system-prompt-file`, skills jako plugin a MCP server
  `boost:mcp`. Nette agent-plugins se načítají přes `--plugin-dir`.
- Oficiální kostra Laravelu obsahuje krátké `CLAUDE.md`/`AGENTS.md` (1,4 KB). Automaticky se
  nenačítá, ale agent si ho může přečíst jako běžný soubor.

## Poznámky k datům

- Spolehlivý zdroj tokenů je `modelUsage` v `<běh>.json`. Jeho cena přesně odpovídá `total_cost_usd`.
  Pole `usage` u několika běhů neuvádí všechny výstupní tokeny, proto `out_tokens` v `eval.json`
  může být nižší.
- Ceny za milion tokenů, se kterými Claude Code počítá: vstup $4, zápis do cache $8, čtení z cache
  $0,20, výstup $20.
- Tři běhy na variantu stačí na velké rozdíly, ne na jemné.
