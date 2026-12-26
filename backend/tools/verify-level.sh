#!/usr/bin/env bash
set -Eeuo pipefail

# Repository-owned Level 1/2 feedback path. Level 3 remains the trusted
# external qualification/publication path and is intentionally not reproduced.
cd "$(dirname "${BASH_SOURCE[0]}")/.."

usage() {
    printf '%s\n' 'Usage: tools/verify-level.sh --level1 <phpunit-filter>' '       tools/verify-level.sh --level2 <phpunit-filter>'
}

if [[ $# -ne 2 || ("$1" != "--level1" && "$1" != "--level2") || -z "$2" ]]; then
    usage >&2
    exit 2
fi

filter=$2
php tools/validate-requirement-matrix.php
vendor/bin/pint --test
vendor/bin/phpstan analyse --no-progress

if [[ "$1" == "--level2" ]]; then
    [[ "${APP_ENV:-}" == testing && "${DB_CONNECTION:-}" == pgsql ]] || {
        printf '%s\n' 'Level 2 requires APP_ENV=testing and DB_CONNECTION=pgsql.' >&2
        exit 2
    }
    php tools/verify-test-database.php
fi

vendor/bin/phpunit --configuration=phpunit.xml --filter "$filter" \
    --fail-on-empty-test-suite --fail-on-skipped --fail-on-incomplete \
    --fail-on-warning --fail-on-risky
