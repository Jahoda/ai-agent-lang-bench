#!/bin/sh
set -eu
cd "$(dirname "$0")"
rm -rf dist
tsc -p tsconfig.json
