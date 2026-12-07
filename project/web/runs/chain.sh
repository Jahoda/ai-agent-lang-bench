#!/bin/sh
cd "$(dirname "$0")/.."
while [ ! -f runs/driver.done ]; do sleep 15; done
printf '%s\n' fix-php-1 fix-php-2 fix-php-3 fix-go-1 fix-go-2 fix-go-3 fix-laravel-1 fix-laravel-2 fix-laravel-3 fix-symfony-1 fix-symfony-2 fix-symfony-3 fix-nette-1 fix-nette-2 fix-nette-3 > runs/rerun.txt
rm -f runs/driver.done
runs/driver.sh
echo DONE > runs/chain.done
