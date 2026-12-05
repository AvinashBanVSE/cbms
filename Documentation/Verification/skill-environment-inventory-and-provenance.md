# CBMS Skill Environment Inventory and Provenance

**Assessment:** 2026-12-05  
**Scope:** project skills, relevant bundled skills, provenance, licensing, integrity, and qualification evidence.

## Project skill inventory

The final live project inventory contains exactly seven names and 166 files:

1. `cbms-official-docs-first` — CBMS project skill; `.agents/skills/cbms-official-docs-first/`; 1 file; no executable component observed.
2. `laravel-best-practices` — Laravel/Boost official skill; `.agents/skills/laravel-best-practices/`; 20 rendered Markdown files; source is Laravel Boost commit `7d886a5f256dae52cdbf24eaef58e1b42b1387ab`, `.ai/laravel/skill/laravel-best-practices`; MIT license.
3. `next-performance` — Vercel/Next.js skill; `.agents/skills/next-performance/`; 1 file; contains a documented `npx skills add` example, not executed.
4. `shadcn` — shadcn project skill; `.agents/skills/shadcn/`; 22 files including assets, evaluation metadata, a script asset, and dynamic `npx` directives; not executed.
5. `supabase-postgres-best-practices` — Supabase skill, local metadata 1.1.1; `.agents/skills/supabase-postgres-best-practices/`; 36 files including references; MIT front matter.
6. `testing-best-practices` — Laravel/Boost official skill; `.agents/skills/testing-best-practices/`; 10 rendered Markdown files; same pinned Boost source and MIT license.
7. `vercel-react-best-practices` — Vercel Engineering skill, metadata 1.0.0 January 2026; `.agents/skills/vercel-react-best-practices/`; 76 files including metadata, rules, README, and agent guidance; MIT front matter.

The complete per-file live manifest is `/tmp/cbmp-final-skills.sha256` for this run and is also represented in the persistent recovery archive at `/home/openhands/.openhands/cbms-skill-recovery-20261205-121613/payload/skills.sha256`. The recovery archive checksum is `9f7ac60366f2d47843d7a67d873c05ae0fa6bd5182ba1c5a5c3dde7b06bb6e46`.

## Rendered Laravel skills

The official command executed in the disposable application was:

```text
php artisan boost:install --skills --no-interaction --no-ansi
```

Exit status: 0. It generated Claude Code-compatible standard Agent Skills under `.claude/skills/`. Only the two approved directories were staged for CBMS integration. `laravel-best-practices` contains all original 20 logical resources with the six Blade files rendered as `.md`; `testing-best-practices` contains `SKILL.md` and nine rendered rules. No `.blade.php`, unresolved `@php`, or unresolved Boost helper expression remains in either integrated skill. Markdown examples containing ordinary Blade syntax are documentation examples, not rendering leftovers.

Front matter was validated, every referenced `rules/*.md` path resolved, and no CBMS/private data or credential patterns were found. The Testing skill explicitly identifies PHPUnit 12.5.47 in the synthetic qualification lock and does not install or modify CBMS testing dependencies.

## Exact source and dependency provenance

- Boost repository: `https://github.com/laravel/boost`
- Boost source revision: `7d886a5f256dae52cdbf24eaef58e1b42b1387ab`
- Source checkout: `/tmp/laravel-boost-pinned` and isolated copy under the qualification directory
- Boost license: MIT, copied into the recovery bundle as `payload/licenses/laravel-boost-LICENSE.md`
- Qualification application: externally quarantined at `/home/openhands/.openhands/cbms-quarantine-20261205-qualification/qualification` (the original `/tmp` path was removed after recovery and provenance verification).
- Laravel skeleton: `laravel/laravel` `v13.11.0`
- Installed Laravel Framework: `v13.45.0`
- PHP: `8.4.27`
- PHPUnit: `12.5.47` in qualification lock
- Composer: `2.8.8`
- Boost package metadata: `dev-7d886a5f256dae52cdbf24eaef58e1b42b1387ab`, reference equal to the authorized commit, installed through a local path repository copied from the detached source checkout.
- Transitive `laravel/mcp`: `v1.3.0`, present only in the disposable qualification application.
- Composer security audit: exit status 0, `No security vulnerability advisories found.`
- Qualification Composer lock SHA-256: `b822d10034d6afd1974dd235db62639f4a58c4e1d2056d453eb11af7b7cca588`.

Composer scripts were inspected before installation. The skeleton's setup script can migrate and build frontend assets, so it was not run. Composer dependency installation used `--no-scripts`; package discovery was enabled only later through `composer dump-autoload` in the synthetic local/debug application. No CBMS environment, database, or persistent OpenHands configuration was used.

## Relevant bundled skills

The following bundled extension files were present under `/opt/agent-canvas/node_modules/@openhands/extensions/skills/`:

| Skill | Availability | SHA-256 of `SKILL.md` | Disposition |
|---|---|---|---|
| `code-review` | present | `f4a3bf947db5390460467598c7bfed0ef25164278b5a22ad760eff5f78057dee` | inspected by path; not copied |
| `code-simplifier` | present | `ba5cfc2908e5d7e4a896a88c87294a348f356222e5f7118753ed443c0c3a1116` | inspected by path; not copied |
| `security` | present | `887a8c46466e388665d4b6679a6d1fe02c6a79b527c38aed6a5a6291b6831fa3` | inspected by path; not copied |
| `github` | present | `1b08642ed550fa2f0c19410431b0e403dad2dfd54262596dbbf5f4b552c56c58` | inspected by path; not copied |
| `github-actions` | present | `3bc931615299740031ec21eef92a3c1cc1acd91d88d6579c67e8e6021a0c83f0` | inspected by path; not copied |
| `docker` | present | `d4c69e41982982cf1b71e265fbcaec478030bee0bf627285a48bea3a84373a3a` | inspected by path; not copied |
| `evidence-based-citations` | present | `ebd2645e8e3651218d356c534ebcc453fafbd8b0ca36d9d9e7e7d60790ee7021` | inspected by path; not copied |

The extension package did not expose immutable source revisions or individual license notices in the inspected skill files; bundled build provenance is therefore the installed Agent Canvas extension path, not an independently claimed upstream commit.

## Qualification status

SDK discovery of the live project returned all seven exact names with no duplicate names. Root instructions and backend `AGENTS.md`/`CLAUDE.md` entries were distinguished from project skills. The restored archive also discovered all seven names through a proper project root. SE-10 and SE-11 were subsequently verified through fresh authenticated Agent Canvas conversations: positive conversations produced actual `invoke_skill` events and read-only supporting-resource reads, while the negative conversation finished with no invoked skills. Token metrics were not exposed by the conversation API and are not claimed.

## Update and recovery

Updates require a new owner-approved immutable upstream revision, isolated rendering, dependency audit, license review, complete hash manifest, backup, atomic integration, and isolated restore verification. Recovery uses the persistent archive and the procedure in `Documentation/Verification/skill-environment-recovery-procedure.md`. Rollback uses the separately retained pre-integration backup `/home/openhands/.openhands/cbms-skill-backup-20261205-121508`, whose archive SHA-256 is `12d4d69bf09c8cbfe024febad13dff20cfa440da438556480ddeb3197d5be892`.
