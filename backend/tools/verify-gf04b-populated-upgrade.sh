#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

if [[ "${APP_ENV:-}" != testing || "${CBMS_TEST_DB_MODE:-}" != migration
    || "${CBMS_TEST_DB_ROLE:-}" != cbms_test_migrator ]]; then
    echo 'Populated upgrade requires the isolated migration identity.' >&2
    exit 2
fi

migration=database/migrations/2026_12_12_000048_preserve_association_scope_restoration.php
saved=$(mktemp)
cp "$migration" "$saved"
trap 'cp "$saved" "$migration"; rm -f "$saved"' EXIT
rm "$migration"
bash tools/prepublish.sh --migrate
php tools/verify-gf04b-upgrade.php populate
cp "$saved" "$migration"
bash tools/prepublish.sh --migrate
php tools/verify-gf04b-upgrade.php verify
