#!/bin/sh
# spustí běhy ze seznamu, nejvýš 5 najednou
cd "$(dirname "$0")/.."
xargs -P 5 -I{} sh -c 'r={}; python3 web_run.py ${r%-*} ${r##*-} > runs/$r.out 2>&1' < runs/rerun.txt
echo DONE > runs/driver.done
