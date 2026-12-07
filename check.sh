#!/usr/bin/env bash
# Zkompiluje a spustí všechny implementace a porovná jejich výstup s tasks/<task>/expected.txt.
set -uo pipefail
cd "$(dirname "$0")"

TASKS=(word_freq orders bank grid csv_stats shapes)
CP="lib/*"
fail=0

echo "== format & static checks"
.venv/bin/ruff format --check tasks/*/main.py >/dev/null || { echo "ruff format: needs formatting"; fail=1; }
npx prettier --check "tasks/*/main.ts" >/dev/null || { echo "prettier: needs formatting"; fail=1; }
[ -z "$(gofmt -l tasks/*/main.go)" ] || { echo "gofmt: needs formatting"; fail=1; }
rustfmt --edition 2024 --check tasks/*/main.rs >/dev/null || { echo "rustfmt: needs formatting"; fail=1; }
for f in tasks/*/main.php; do php -l "$f" >/dev/null || fail=1; done
tsc -p tsconfig.json || { echo "tsc failed"; fail=1; }
(cd rust && cargo build -q --release 2>/dev/null) || { echo "cargo build failed"; fail=1; }

run() {
  local task=$1 lang=$2 input
  input=$(ls tasks/$task/input.*)
  case $lang in
    python) python3 tasks/$task/main.py ;;
    typescript) node build/ts/$task/main.js ;;
    php) php tasks/$task/main.php ;;
    go) go run tasks/$task/main.go ;;
    java) java -Duser.language=en -Duser.country=US -cp "$CP" tasks/$task/Main.java ;;
    rust) rust/target/release/$task ;;
  esac < "$input"
}

echo "== outputs"
for task in "${TASKS[@]}"; do
  for lang in python typescript php go java rust; do
    if diff <(run "$task" "$lang" 2>&1) "tasks/$task/expected.txt" >/dev/null; then
      printf "ok    %-10s %s\n" "$task" "$lang"
    else
      printf "FAIL  %-10s %s\n" "$task" "$lang"
      diff <(run "$task" "$lang" 2>&1) "tasks/$task/expected.txt" | head -5
      fail=1
    fi
  done
done
exit $fail
