#!/bin/sh
# No build step is needed; just byte-compile to catch syntax errors early.
set -e
cd "$(dirname "$0")"
python3 -m compileall -q ledger
