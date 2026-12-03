#!/bin/sh
# The package an integrator receives, installed on its own and used: `sh tests/package/run.sh`.
# Builds the archive (tests/package/stage.php), installs it in a blank project through a `path` repository,
# analyses tests/package/consumer.php against it with phpstan, then runs tests/package/smoke.php against the
# documentation server. No network: packagist is turned off, the archive carries no dependency.
set -e

ROOT=$(cd "$(dirname "$0")/../.." && pwd)
PKG=${PKG:-/tmp/bitgen-package}
PROJECT=${PROJECT:-/tmp/bitgen-consumer}

rm -rf "$PKG" "$PROJECT"
mkdir -p "$PKG" "$PROJECT"

php "$ROOT/tests/package/stage.php" "$PKG"

cat > "$PROJECT/composer.json" <<JSON
{
    "require": { "bitgen/sdk": "*" },
    "repositories": [{ "type": "path", "url": "$PKG", "options": { "symlink": false } }],
    "config": { "secure-http": false },
    "minimum-stability": "dev"
}
JSON
printf '{"packagist.org": false}' > "$PROJECT/packagist-off.json"
(cd "$PROJECT" && composer config repo.packagist false >/dev/null 2>&1 || true)
(cd "$PROJECT" && composer install --no-interaction --no-progress --quiet)

test -f "$PROJECT/vendor/bitgen/sdk/src/BitgenClient.php" || { echo "the archive installed carries no src/BitgenClient.php"; exit 1; }
test ! -d "$PROJECT/vendor/bitgen/sdk/tests" || { echo "the archive installed carries tests/, which Packagist excludes"; exit 1; }

cp "$ROOT/tests/package/consumer.php" "$ROOT/tests/package/smoke.php" "$PROJECT/"

# phpstan of the repository, pointed at the installed package only
cat > "$PROJECT/phpstan.neon" <<NEON
parameters:
    level: max
    paths:
        - $PROJECT/consumer.php
    scanDirectories:
        - $PROJECT/vendor/bitgen/sdk/src
NEON
"$ROOT/vendor/bin/phpstan" analyse -c "$PROJECT/phpstan.neon" --no-progress

# the documentation server answers the journey
php -S 127.0.0.1:8111 "$ROOT/tests/server/docs.php" >/dev/null 2>&1 &
SERVER=$!
trap 'kill $SERVER 2>/dev/null || true' EXIT
i=0
while [ $i -lt 50 ]; do
    php -r 'exit(@fsockopen("127.0.0.1", 8111) ? 0 : 1);' && break
    i=$((i + 1))
    sleep 0.1
done

php "$PROJECT/smoke.php" 8111
