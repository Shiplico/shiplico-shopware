#!/bin/sh
# Creates a Shopware project that uses this plugin, for the tests: bin/install-shop.sh <folder> <version>
set -eu
plugin=$(cd "$(dirname "$0")/.." && pwd)
composer create-project shopware/production "$1" "$2" --no-interaction --no-install --no-scripts
cd "$1"
composer config repositories.shiplico vcs https://github.com/Shiplico/shiplico-sdk-php
composer config allow-plugins.php-http/discovery false
composer require --no-interaction --no-progress shiplico/shiplico-sdk-php
composer require --no-interaction --no-progress --dev phpstan/phpstan 'phpunit/phpunit:^11.5' 'symfony/browser-kit:^7.0'
mkdir -p custom/plugins
ln -s "$plugin" custom/plugins/ShiplicoShopware
