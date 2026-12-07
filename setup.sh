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

# Nástroje pro test 3 (PHPStan, Laravel Boost, Nette agent-plugins)
mkdir -p project/tools
curl -fsSL -o project/tools/phpstan.phar https://github.com/phpstan/phpstan/releases/download/2.3.6/phpstan.phar
[ -d project/tools/nette-agent-plugins ] || git clone -q https://github.com/nette/agent-plugins project/tools/nette-agent-plugins
(cd project/tools/nette-agent-plugins && git checkout -q f1856d9a6e300262241303034bfecb5625bcd3a9)
mkdir -p project/tools/laravel-boost-plugin/.claude-plugin
cp -R project/skeletons/laravel-boost/.claude/skills project/tools/laravel-boost-plugin/
printf '%s\n' '{"name": "laravel-boost-skills", "description": "Laravel Boost skills (copied from boost:install)", "version": "1.0.0"}' \
  > project/tools/laravel-boost-plugin/.claude-plugin/plugin.json

# Reálný kód pro měření (volitelné): OpenTelemetry SDK, viz real/otel_measure.py
echo "Hotovo. Pro real/otel_measure.py naklonuj SDK OpenTelemetry do real/otel (viz README)."
