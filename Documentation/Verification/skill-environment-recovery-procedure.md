# CBMS Skill Environment Recovery Procedure

## Recovery artifacts

Persistent recovery root:

```text
/home/openhands/.openhands/cbms-skill-recovery-20261205-121613/
```

Archive:

```text
/home/openhands/.openhands/cbms-skill-recovery-20261205-121613/cbms-project-skills.tar.gz
```

Archive size: `236856` bytes  
Archive SHA-256: `9f7ac60366f2d47843d7a67d873c05ae0fa6bd5182ba1c5a5c3dde7b06bb6e46`

The archive contains the seven final project skill trees, a complete file manifest, provenance Composer files and lockfile, Boost source revision, Boost MIT license, render log, and this recovery guidance. It contains no CBMS source, `.env`, credentials, tokens, cookies, private OpenHands configuration, or unrelated user data.

Pre-integration rollback backup:

```text
/home/openhands/.openhands/cbms-skill-backup-20261205-121508/
```

Backup archive SHA-256: `12d4d69bf09c8cbfe024febad13dff20cfa440da438556480ddeb3197d5be892`.

## Safe restore procedure

Use a newly created isolated directory, never the live repository:

```bash
ROOT=/home/openhands/.openhands/cbms-skill-recovery-20261205-121613
RESTORE=/tmp/cbms-skill-restore-$(date +%s)
mkdir -p "$RESTORE"

tar -tzf "$ROOT/cbms-project-skills.tar.gz" \
  | awk 'BEGIN{bad=0} /^\// || /(^|\/)\.\.($|\/)/ {print; bad=1} END{exit bad}'
# Continue only when the command exits 0.
tar -xzf "$ROOT/cbms-project-skills.tar.gz" -C "$RESTORE"
(cd "$RESTORE/payload" && sha256sum -c skills.sha256)
mkdir -p "$RESTORE/project/.agents"
cp -a "$RESTORE/payload/skills" "$RESTORE/project/.agents/skills"
OPENHANDS_SUPPRESS_BANNER=1 python - "$RESTORE/project" <<'PY'
import sys
from openhands.sdk.skills import load_project_skills
excluded = {'agents', 'agents:.agents/skills/vercel-react-best-practices'}
names = sorted(
    s.name for s in load_project_skills(sys.argv[1])
    if s.name not in excluded and not s.name.startswith(('agents:', 'claude:'))
)
expected = sorted([
    'cbms-official-docs-first', 'laravel-best-practices', 'next-performance',
    'shadcn', 'supabase-postgres-best-practices', 'testing-best-practices',
    'vercel-react-best-practices',
])
assert names == expected, (names, expected)
print(names)
PY
```

## Actual restore evidence

The procedure was executed on 2026-12-05 into `/tmp/cbms-skill-restore-1796472990`.

- Archive traversal/absolute-path inspection: passed; no unsafe entries.
- Secret scan: passed; no credential/token/private-key patterns found.
- `sha256sum -c payload/skills.sha256`: exit status 0.
- Restored skill files: 166.
- Restored project-root SDK discovery: exit status 0.
- Restored exact skill names: all seven expected names.
- Restore target was separate from `/projects/cbmp`; live skills were not overwritten.

The first direct discovery against the extracted `payload/skills` directory found only a parent-level agent context entry, so the test was corrected to create a proper restored project root containing `.agents/skills`. The corrected test passed and is the accepted restore evidence.

## Live rollback procedure

1. Stop any process using the project skill tree.
2. Verify the backup archive hash against `skills.tar.gz.sha256`.
3. Extract the backup only into a separate temporary directory and compare its manifest.
4. Move the live `.agents/skills` directory to a uniquely named temporary rollback location.
5. Move the verified backup `skills` directory into `.agents/skills` atomically within the same filesystem.
6. Run SDK discovery and verify the six pre-integration names.
7. Preserve the failed integration tree and evidence; do not delete it until owner review.

No rollback was needed because integration and post-integration discovery passed.

## Re-render/update procedure

Use a new disposable Laravel 13 application with PHP 8.4, no CBMS files, and no CBMS credentials. Pin the approved Boost source or a newly owner-approved immutable revision through a Composer path/VCS repository. Inspect Composer scripts first, install with scripts disabled where safe, enable only synthetic local package discovery, and run:

```text
php artisan boost:install --skills --no-interaction --no-ansi
```

Do not use `--mcp`; do not enable Cloud, Nightwatch, Sail, plugins, hooks, automatic updates, or global configuration. Validate rendered Markdown, references, front matter, license, dependency audit, provenance, and hashes before integration.

## Persistence limitations

Current mount placement was verified: `/projects` is an ext4 read-write mount backed by `/home/openhands/projects`; `/home/openhands/.openhands` is an ext4 read-write OpenHands Docker data volume. Ownership is `openhands:openhands`; the workspace is mode 755 and the persistence root mode 700. Restart, container recreation, and OpenHands reinstallation survival were not executed and are not claimed.
