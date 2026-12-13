#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

if [[ "${APP_ENV:-}" != testing || "${CBMS_TEST_DB_MODE:-}" != migration
    || "${CBMS_TEST_DB_ROLE:-}" != cbms_test_migrator ]]; then
    echo 'Populated upgrade requires the isolated migration identity.' >&2
    exit 2
fi

# Qualify canonical installation over populated Foundation data, then preservation
# of canonical Approval records during the independent association migration.
held_migrations=(
  database/migrations/2026_12_12_000048_preserve_association_scope_restoration.php
  database/migrations/2026_12_12_000049_create_approval_architecture.php
)
saved_dir=$(mktemp -d)
for migration in "${held_migrations[@]}"; do
  cp "$migration" "$saved_dir/$(basename "$migration")"
done
export CBMS_APPROVAL_PRESERVATION_FILE="$saved_dir/approval.json"
restore() {
  for migration in "${held_migrations[@]}"; do
    cp "$saved_dir/$(basename "$migration")" "$migration"
  done
  rm -rf "$saved_dir"
}
trap restore EXIT
for migration in "${held_migrations[@]}"; do
  rm "$migration"
done
bash tools/prepublish.sh --migrate
php tools/verify-gf04b-upgrade.php populate
cp "$saved_dir/$(basename "${held_migrations[1]}")" "${held_migrations[1]}"
bash tools/prepublish.sh --migrate
php tools/verify-gf04b-upgrade.php verify-foundation
php tools/verify-gf04b-upgrade.php populate-approval
cp "$saved_dir/$(basename "${held_migrations[0]}")" "${held_migrations[0]}"
bash tools/prepublish.sh --migrate
php tools/verify-gf04b-upgrade.php verify
