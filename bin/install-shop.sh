#!/bin/sh
# Creates a Shopware project that uses this plugin, for the tests: bin/install-shop.sh <folder> <version>
set -eu
plugin=$(cd "$(dirname "$0")/.." && pwd)
composer create-project shopware/production "$1" "$2" --no-interaction --no-install --no-scripts
cd "$1"
composer config allow-plugins.php-http/discovery false
# SDK_BRANCH installs a branch of the SDK in place of its last version.
# Shopware refuses to install the plugin with a "dev-" version of the SDK.
if [ -n "${SDK_BRANCH:-}" ]; then
    git clone --quiet --depth 1 --branch "$SDK_BRANCH" https://github.com/Shiplico/shiplico-sdk-php sdk
    composer config repositories.sdk '{"type": "path", "url": "sdk", "options": {"versions": {"shiplico/shiplico-sdk-php": "0.1.0"}}}'
fi
composer require --no-interaction --no-progress shiplico/shiplico-sdk-php
composer require --no-interaction --no-progress --dev phpstan/phpstan 'phpunit/phpunit:^11.5' 'symfony/browser-kit:^7.0'
mkdir -p custom/plugins
ln -s "$plugin" custom/plugins/ShiplicoShopware
