#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

if [[ "${APP_ENV:-}" != testing || "${CBMS_TEST_DB_MODE:-}" != migration
    || "${CBMS_TEST_DB_ROLE:-}" != cbms_test_migrator ]]; then
    echo 'Populated upgrade requires the isolated migration identity.' >&2
    exit 2
fi

# Only the independently owned GF-04B association upgrade remains applicable.
migration=database/migrations/2026_12_12_000048_preserve_association_scope_restoration.php
saved_dir=$(mktemp -d)
cp "$migration" "$saved_dir/migration.php"
export CBMS_APPROVAL_PRESERVATION_FILE="$saved_dir/approval.json"
restore() {
  cp "$saved_dir/migration.php" "$migration"
  rm -rf "$saved_dir"
}
trap restore EXIT
rm "$migration"
bash tools/prepublish.sh --migrate
php tools/verify-gf04b-upgrade.php populate
php tools/verify-gf04b-upgrade.php populate-approval
cp "$saved_dir/migration.php" "$migration"
bash tools/prepublish.sh --migrate
php tools/verify-gf04b-upgrade.php verify
