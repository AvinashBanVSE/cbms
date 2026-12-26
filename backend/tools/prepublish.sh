#!/usr/bin/env bash
set -euo pipefail

# Run from any directory; never install dependencies or create a database here.
cd "$(dirname "${BASH_SOURCE[0]}")/.."

if [[ "${1:-}" != "--static" && "${1:-}" != "--migrate" && "${1:-}" != "--fixture"
    && "${1:-}" != "--runtime" && "${1:-}" != "--verify-db" ]]; then
    echo 'Usage: tools/prepublish.sh --static|--migrate|--fixture|--runtime|--verify-db' >&2
    exit 2
fi

if [[ "$1" == "--verify-db" ]]; then
    if [[ "${APP_ENV:-}" != "testing" || "${DB_CONNECTION:-}" != "pgsql" ]]; then
        echo 'Database verification requires an explicit testing environment and PostgreSQL connection.' >&2
        exit 2
    fi
    php tools/verify-test-database.php
    exit $?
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

if [[ "$1" == "--verify-db" ]]; then
    php tools/verify-test-database.php
    exit 0
fi

php -v
composer --version
composer check-platform-reqs
composer validate --no-check-publish
composer audit --locked --no-interaction
php tools/validate-requirement-matrix.php

# Pint's fix mode is deliberately separate from the immutable CI check.
php vendor/bin/pint
composer pint
composer phpstan

if [[ "$1" == "--migrate" || "$1" == "--fixture" || "$1" == "--runtime" ]]; then
    if [[ "${APP_ENV:-}" != "testing" || "${DB_CONNECTION:-}" != "pgsql" ]]; then
        echo 'Database checks require an explicit testing environment and PostgreSQL connection.' >&2
        exit 2
    fi
    if [[ "$1" == "--migrate" ]]; then
        if [[ "${CBMS_TEST_DB_MODE:-}" != "migration" ]]; then
            echo 'Migrations require the separate qualified migration identity.' >&2
            exit 2
        fi
        php tools/verify-test-database.php
        php artisan migrate --force
    elif [[ "$1" == "--fixture" ]]; then
        if [[ "${CBMS_TEST_DB_MODE:-}" != "fixture" ]]; then
            echo 'Owner-authorized tests require the designated isolated fixture identity.' >&2
            exit 2
        fi
        php tools/verify-test-database.php
        composer test
        composer test:coverage
    elif [[ "$1" == "--runtime" ]]; then
        if [[ "${CBMS_TEST_DB_MODE:-}" != "runtime" ]]; then
            echo 'Runtime security tests require the attested non-owner runtime identity.' >&2
            exit 2
        fi
        for extension in pcov pdo_pgsql; do
            if ! php -m | grep -iq "^${extension}$"; then
                echo "Missing PHP extension: $extension" >&2
                exit 2
            fi
        done
        php tools/verify-test-database.php
        composer test:runtime
    fi
fi
