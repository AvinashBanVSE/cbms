#!/usr/bin/env bash
set -euo pipefail

# Run from any directory; never install dependencies or create a database here.
cd "$(dirname "${BASH_SOURCE[0]}")/.."

if [[ "${1:-}" != "--static" && "${1:-}" != "--runtime" ]]; then
    echo 'Usage: tools/prepublish.sh --static|--runtime' >&2
    exit 2
fi

for executable in php composer; do
    if ! command -v "$executable" >/dev/null 2>&1; then
        echo "Missing $executable; validate on an isolated candidate branch CI before development-branch publication." >&2
        exit 2
    fi
done
for binary in vendor/bin/pint vendor/bin/phpstan vendor/bin/phpunit; do
    if [[ ! -f "$binary" ]]; then
        echo "Missing $binary; install the existing composer.lock in a qualified isolated environment." >&2
        exit 2
    fi
done

php -v
composer --version
composer check-platform-reqs
composer validate --no-check-publish

# Pint's fix mode is deliberately separate from the immutable CI check.
php vendor/bin/pint
composer pint
composer phpstan

if [[ "$1" == "--runtime" ]]; then
    if [[ "${APP_ENV:-}" != "testing" || "${DB_CONNECTION:-}" != "pgsql" || "${CBMS_ISOLATED_TEST_DB:-}" != "1" ]]; then
        echo 'Runtime checks require APP_ENV=testing, DB_CONNECTION=pgsql and CBMS_ISOLATED_TEST_DB=1 for a qualified isolated test database.' >&2
        exit 2
    fi
    for extension in pcov pdo_pgsql; do
        if ! php -m | grep -iq "^${extension}$"; then
            echo "Missing PHP extension: $extension" >&2
            exit 2
        fi
    done
    php artisan migrate --force
    composer test
    composer test:coverage
fi
