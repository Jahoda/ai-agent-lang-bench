#!/bin/sh
# No compilation step is needed; just lint the sources.
set -eu
cd "$(dirname "$0")"
for f in $(find src public bin -name '*.php'); do
    php -l "$f" >/dev/null
done
chmod +x serve
