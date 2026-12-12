#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

if [[ "${APP_ENV:-}" != testing || "${CBMS_TEST_DB_MODE:-}" != migration
    || "${CBMS_TEST_DB_ROLE:-}" != cbms_test_migrator ]]; then
    echo 'Populated upgrade requires the isolated migration identity.' >&2
    exit 2
fi

legacy_migrations=(
  database/migrations/2026_12_12_000048_preserve_association_scope_restoration.php
  database/migrations/2026_12_12_000051_close_approval_integrity_gaps.php
  database/migrations/2026_12_12_000052_persist_policy_reviewer_constraints.php
  database/migrations/2026_12_12_000053_protect_frozen_approval_projections.php
  database/migrations/2026_12_12_000054_anchor_policy_children_to_revisions.php
  database/migrations/2026_12_12_000055_preserve_legacy_approval_uncertainty.php
  database/migrations/2026_12_12_000056_recover_corroborated_approval_stage_evidence.php
)
saved_dir=$(mktemp -d)
restore() {
  for migration in "${legacy_migrations[@]}"; do
    cp "$saved_dir/$(basename "$migration")" "$migration"
  done
  rm -rf "$saved_dir"
}
for migration in "${legacy_migrations[@]}"; do
  cp "$migration" "$saved_dir/$(basename "$migration")"
  rm "$migration"
done
trap restore EXIT
bash tools/prepublish.sh --migrate
php tools/verify-gf04b-upgrade.php populate
cp "$saved_dir/2026_12_12_000048_preserve_association_scope_restoration.php" database/migrations/2026_12_12_000048_preserve_association_scope_restoration.php
bash tools/prepublish.sh --migrate
php tools/verify-gf04b-upgrade.php populate-approval
for migration in "${legacy_migrations[@]:1:4}"; do
  cp "$saved_dir/$(basename "$migration")" "$migration"
done
bash tools/prepublish.sh --migrate
git show 5962ba251223284436f200c6c6e6f516f4df265b:backend/database/migrations/2026_12_12_000055_preserve_legacy_approval_uncertainty.php \
  > database/migrations/2026_12_12_000055_preserve_legacy_approval_uncertainty.php
bash tools/prepublish.sh --migrate
cp "$saved_dir/2026_12_12_000055_preserve_legacy_approval_uncertainty.php" database/migrations/2026_12_12_000055_preserve_legacy_approval_uncertainty.php
cp "$saved_dir/2026_12_12_000056_recover_corroborated_approval_stage_evidence.php" database/migrations/2026_12_12_000056_recover_corroborated_approval_stage_evidence.php
bash tools/prepublish.sh --migrate
php tools/verify-gf04b-upgrade.php verify
