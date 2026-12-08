#!/bin/sh
# Připraví závislosti, které nejsou v repozitáři (vendor, nástroje).
set -e
cd "$(dirname "$0")"
ROOT=$(pwd)

python3 -m venv .venv
.venv/bin/pip install -q -r requirements.txt
npm install --silent

# Jackson pro Java variantu (check.sh)
mkdir -p lib
for a in core databind annotations; do
  curl -fsSL -o lib/jackson-$a-2.18.2.jar https://repo1.maven.org/maven2/com/fasterxml/jackson/core/jackson-$a/2.18.2/jackson-$a-2.18.2.jar
done

# Kostry frameworků a aplikace s vloženými chybami
for d in project/skeletons/* project/web/bugfix/base/* project/web/bugfix/clean/*; do
  [ -f "$d/composer.json" ] && (cd "$d" && composer install -q --no-interaction)
done

# Laravel: .env z .env.example s nově vygenerovaným klíčem (klíče z měření v repozitáři nejsou)
for d in project/skeletons/laravel project/skeletons/laravel-boost project/web/bugfix/base/laravel project/web/bugfix/clean/laravel; do
  [ -f "$d/.env" ] || (cd "$d" && cp .env.example .env && php artisan key:generate -q)
done

# Nástroje pro test 3 (PHPStan, Laravel Boost, Nette agent-plugins)
mkdir -p project/tools
curl -fsSL -o project/tools/phpstan.phar https://github.com/phpstan/phpstan/releases/download/2.3.6/phpstan.phar
[ -d project/tools/nette-agent-plugins ] || git clone -q https://github.com/nette/agent-plugins project/tools/nette-agent-plugins
(cd project/tools/nette-agent-plugins && git checkout -q f1856d9a6e300262241303034bfecb5625bcd3a9)
mkdir -p project/tools/laravel-boost-plugin/.claude-plugin
cp -R project/skeletons/laravel-boost/.claude/skills project/tools/laravel-boost-plugin/
printf '%s\n' '{"name": "laravel-boost-skills", "description": "Laravel Boost skills (copied from boost:install)", "version": "1.0.0"}' \
  > project/tools/laravel-boost-plugin/.claude-plugin/plugin.json

# Reálný kód pro real/otel_measure.py (volitelné, OTEL=1 ./setup.sh): SDK OpenTelemetry ve verzích z měření
if [ -n "$OTEL" ]; then
  while read -r name commit; do
    dir=real/otel/$name
    [ -d "$dir" ] || git clone -q "https://github.com/open-telemetry/opentelemetry-$name.git" "$dir"
    (cd "$dir" && git checkout -q "$commit")
  done <<'LIST'
go 968ea1efa1df18bc2d8bab87e59c1e756076a22a
java ddaf381198e4871ed9c35a01d87abd837c6479ee
js e560e902af83c2a240461818e241199546d14a6b
php 51f5a44e8ea017e77398fd8e83429bf1608d8ee5
python 8a417402ac2d2e638798b74c57634d8dfcacea32
rust 7385edac09f131f2f84184122944eca78e77425c
LIST
fi
echo "Hotovo."
