#!/bin/sh
# Builds the archive that the administration imports, from the last commit.
set -eu
cd "$(dirname "$0")/.."
root=$PWD
build=$(mktemp -d)
git archive --prefix=ShiplicoShopware/ HEAD | tar -x -C "$build"

cd "$build/ShiplicoShopware"
cp composer.json ../composer.json
# Shopware brings every library except the one of Shiplico.
php -r '
    $composer = json_decode(file_get_contents("composer.json"), true);
    unset($composer["require"]["shopware/core"]);
    $composer["replace"] = array_fill_keys(["php-http/discovery", "psr/http-client", "psr/http-client-implementation", "psr/http-factory", "psr/http-factory-implementation", "psr/http-message"], "*");
    file_put_contents("composer.json", json_encode($composer));
'
composer install --no-dev --no-interaction --no-progress --ignore-platform-reqs
rm composer.lock
mv ../composer.json composer.json

cd ..
rm -f "$root/ShiplicoShopware.zip"
zip -qr "$root/ShiplicoShopware.zip" ShiplicoShopware
rm -rf "$build"
