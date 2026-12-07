#!/bin/sh
cd "$(dirname "$0")/.."
for v in php go laravel symfony nette; do
  (cd bugfix/base/$v && ./build.sh >/dev/null 2>&1; for t in tests/tests.txt reference/hidden.txt; do echo "$v $t: $(python3 ../../../run_tests.py ../../../$t -- ./serve | grep -E '^FAIL|^passed' | tr '\n' ';')"; done)
done > bugfix/verify.log 2>&1
echo DONE > bugfix/verify.done
