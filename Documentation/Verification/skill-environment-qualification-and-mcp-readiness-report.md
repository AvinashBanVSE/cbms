# CBMS Focused Skill Qualification and MCP/Plugin Readiness Report

**Assessment date:** 2026-12-05  
**Scope:** read-only skill, environment, persistence, and integration qualification. No CBMS application development.

## A. Executive Summary and Actual Readiness Verdict

**Verdict: CONDITIONAL.** The repository and installed project skills were inspected without application changes. The pinned Laravel Boost skill is present byte-for-byte equivalent to the complete upstream source tree at revision `7d886a5f256dae52cdbf24eaef58e1b42b1387ab`, but six required resources remain Blade templates rather than generated Markdown. Therefore the skill is discoverable but not a complete rendered distribution.

The official Boost rendering implementation and the Laravel 13 / PHP 8.4 compatibility boundary were independently verified. A safe corrective route exists, but it requires owner approval for an isolated Laravel qualification environment and package installation. No Boost, MCP, plugin, hook, or persistent configuration was installed or activated. Real fresh Agent Canvas conversation-level qualification was **BLOCKED** because the authenticated conversation API was not accessible from this run; SDK parsing is not treated as activation.

## B. Actual Environment and Exact Version Evidence

| Item | Evidence / classification |
|---|---|
| Repository | `/projects/cbmp`; Git common dir `.git`; branch `main`; HEAD `c480b33642cd307ae9605f14439a7c668a6f8495`; **VERIFIED** |
| Initial/final Git state | `main...origin/main`; all existing work is untracked: `.agents/`, `.gitignore`, `AGENTS.md`, `Instructions.md`, `backend/`; unchanged; **VERIFIED** |
| PHP | 8.4.27 CLI; **VERIFIED** |
| Composer | 2.8.8; **VERIFIED** |
| Laravel | Framework 13.45.0 via `php artisan --version`; **VERIFIED** |
| Backend dependency intent | PHP `^8.3`, Laravel `^13.17`, PHPUnit `^12.5.12`; `composer.json` read-only; **VERIFIED** |
| OpenHands SDK/tools/agent-server | 1.66.0 for all three Python distributions; **VERIFIED** |
| Agent Server | `http://127.0.0.1:18000/health` returned `200 {"status":"ok"}`; unauthenticated API endpoints returned `401`; **VERIFIED** |
| Agent Canvas build | Previously reported v1.48.0 / commit `53cd...`; not independently exposed by the reachable health endpoint; **REPORTED BUT NOT INDEPENDENTLY VERIFIED** |
| OpenHands build commit | Previously reported `8d806...`; not independently exposed here; **REPORTED BUT NOT INDEPENDENTLY VERIFIED** |
| Node | v24.22.3; **VERIFIED** |

No environment-file contents were read. `backend/.env` exists with mode 600 and was excluded from content inspection.

## C. Official Documentation and Source Verification Register

The following public official sources were retrieved or inspected:

- OpenHands skills overview, adding skills, SDK skill guide, MCP guide, plugins guide, `llms.txt`: <https://docs.openhands.dev/overview/skills>, <https://docs.openhands.dev/overview/skills/adding>, <https://docs.openhands.dev/sdk/guides/skill>, <https://docs.openhands.dev/sdk/guides/mcp>, <https://docs.openhands.dev/sdk/guides/plugins>, <https://docs.openhands.dev/llms.txt>.
- Agent Skills specification: <https://agentskills.io/specification>.
- Laravel Boost documentation: <https://laravel.com/docs/13.x/boost>.
- Exact pinned Boost source revision: <https://github.com/laravel/boost/tree/7d886a5f256dae52cdbf24eaef58e1b42b1387ab>.
- Exact source files inspected: `SkillWriter.php`, `SkillComposer.php`, `InstallCommand.php`, `composer.json`, `UPGRADE.md`, `config/boost.php`, `Mcp/Boost.php`, `SearchDocs.php`, and `Tinker.php` at the pinned revision.
- Laravel agent resources: <https://github.com/laravel/agent-skills>.

Online documentation is current documentation and does not by itself prove Canvas v1.48.0 compatibility. Exact installed SDK source was also inspected.

## D. Laravel Blade Resource Root-Cause Verification

The local Laravel skill contains 20 files: `SKILL.md`, 13 Markdown rule files, and these six Blade templates:

- `rules/security.blade.php`
- `rules/migrations.blade.php`
- `rules/events-notifications.blade.php`
- `rules/mail.blade.php`
- `rules/scheduling.blade.php`
- `rules/config.blade.php`

The pinned upstream directory contains exactly the same 20 relative paths and `diff -ruN` produced no differences. The six unresolved Markdown references in `SKILL.md` consequently point to absent `.md` outputs. This is an upstream distribution/rendering issue, not a local file omission.

Boost `SkillWriter::copyFile()` was verified to detect `.blade.php`, render it using Laravel's Blade engine, apply `MarkdownFormatter`, replace the suffix with `.md`, and write the result. `SkillComposer` similarly renders a Blade skill file before parsing front matter. The templates declare `Laravel\Boost\Install\GuidelineAssist $assist` and call helpers such as `artisanCommand()` and `composerCommand()`. Removing directives manually or renaming templates would not produce official output and was not done.

`testing-best-practices` is supplied by the same pinned Boost distribution. It contains `SKILL.blade.php` plus nine Blade rule files (`assertions`, `endpoint-tests`, `finding-features`, `isolation`, `naming`, `performance`, `review`, `security`, `test-data`). It is not installed locally. It is applicable in subject matter to the approved Laravel 13/PHPUnit 12.5 backend, but it cannot be represented as rendered output without the official rendering context.

## E. Complete Laravel Skill Reference Validation

**Local status:** `laravel-best-practices` is discoverable and content-equivalent to pinned upstream, but **CONDITIONAL / incomplete rendered distribution**.

All references in `SKILL.md` were enumerated. The 19 rule references are structurally expected, but six resolve only to Blade source files and therefore are unresolved as Markdown resources. No additional unresolved relative references were found in the local tree. The `testing-best-practices` reference is unresolved locally because that separate skill is absent.

**Compatibility:** Boost's pinned `composer.json` requires PHP `^8.2`, Illuminate 12.41.1 or 13.x components, Laravel MCP `^0.7.1|^0.8.0|^0.9.0|^1.0`, and related packages. The installed backend is PHP 8.4.27 and Laravel 13.45.0, so the documented package boundary is compatible. This establishes package compatibility, not authorization to install it.

## F. Exact Rendering and Integration Procedure

**Proposed only; not executed.** Owner approval is required before installation.

1. Create a separate, disposable Laravel 13 qualification directory outside `/projects/cbmp/backend`, with synthetic configuration and no CBMS source, database, credentials, or `.env` copied into it.
2. Pin PHP 8.4, Laravel 13, and an exact immutable Boost release or source revision. The examined revision is source-pinned but not a Composer release identifier; the owner must approve the exact package constraint or VCS reference.
3. Run only in that isolated directory: `composer require laravel/boost --dev`, then `php artisan boost:install --skills`. Do not run `--mcp`; do not select Nightwatch, Cloud, Sail, or unrelated integrations.
4. Select only a skills-capable target agent and direct the generated output to a disposable target. Preserve the generated output, package lock, Composer metadata, source revision, license notices, and hashes.
5. Verify all Blade templates were converted to `.md`, all `SKILL.md` references resolve, `testing-best-practices` is present, front matter parses, and generated content contains no unexpected project data.
6. Review licensing and notices, compare generated files against the exact pinned source and rendering implementation, then propose importing only the minimum rendered Laravel and testing skills into `.agents/skills/` under a separate approval.
7. Roll back by deleting only the disposable qualification directory and its non-persistent temporary dependencies. Never alter the CBMS backend or persistent OpenHands configuration.

Boost's installer can write agent skill directories and other installation state; that is why installation was not performed. Existing backend Composer scripts include migrations and key generation in setup-related commands, so no backend installation was attempted.

## G. Real Conversation-Level Skill Qualification

SDK discovery was executed with `load_project_skills('/projects/cbmp')`: 10 objects were discovered, including six project skills and four instruction/agent-context entries. The SDK source confirms the supported conversation tool is `invoke_skill(name="...")`; `InvokeSkillTool` is read-only/idempotent. SDK source also confirms `filter_tools_regex` is applied after configured and MCP tools are added.

This is **SDK discovery evidence only**, not conversation activation. Fresh Canvas conversation creation and event retrieval were not completed: the agent server health route was reachable, but protected settings/conversation routes required authentication and no successful authenticated response was obtained during the bounded probe. No conversation ID, invocation event, token metric, or successful supporting-resource read is claimed. Owner-assisted procedure: create a fresh read-only Canvas conversation with project-skill loading enabled, invoke each applicable skill by name, capture events and metrics, and inspect supporting files without granting write or dynamic-command capabilities.

Qualification status:

| Skill | Discovery | Conversation invocation | Supporting resources | Negative/unrelated test |
|---|---|---|---|---|
| cbms-official-docs-first | VERIFIED locally | BLOCKED | VERIFIED `SKILL.md` | NOT EXECUTED |
| laravel-best-practices | VERIFIED locally; Blade gap | BLOCKED | CONDITIONAL | NOT EXECUTED |
| supabase-postgres-best-practices | VERIFIED locally | BLOCKED | VERIFIED local references | NOT EXECUTED |
| next-performance | VERIFIED locally | BLOCKED | VERIFIED `SKILL.md` | NOT EXECUTED |
| vercel-react-best-practices | VERIFIED locally | BLOCKED | VERIFIED local rules/metadata | NOT EXECUTED |
| shadcn | VERIFIED locally | BLOCKED | VERIFIED local resources; dynamic CLI directives require authorization | NOT EXECUTED |

## H. Complete Skill Inventory, Licensing, and Hash Manifest

Actual project skill directories: **6**, not 27. The prior report's stated 27 entries versus 24 capability areas cannot be independently reconstructed from the current tree; the correct current count is six project skill directories. No skill was duplicated to fill a count. Bundled skill names listed in prior material were not treated as installed project skills.

| Skill | Publisher/status | Source/version | Local path | License/notice | Executable risk | Coverage |
|---|---|---|---|---|---|---|
| cbms-official-docs-first | CBMS project; local | current untracked workspace | `.agents/skills/cbms-official-docs-first` | project-controlled; no separate notice found | none observed | governance/version evidence |
| laravel-best-practices | Laravel/Boost; official upstream content | Boost commit `7d886a5f...` | `.agents/skills/laravel-best-practices` | Boost repository license; local notice absent | Blade templates; no scripts | Laravel PHP/Laravel guidance, conditional rendering |
| supabase-postgres-best-practices | Supabase; official publisher content | local metadata says 1.1.1, January 2026 | `.agents/skills/supabase-postgres-best-practices` | MIT in front matter | no executable scripts observed | PostgreSQL schema/query/security guidance |
| next-performance | Vercel/Next.js; official publisher content | local source metadata not pinned in tree | `.agents/skills/next-performance` | not declared locally | dynamic `npx skills add` instruction; do not execute | Next.js performance |
| vercel-react-best-practices | Vercel Engineering; official publisher content | metadata 1.0.0, January 2026 | `.agents/skills/vercel-react-best-practices` | MIT in front matter | none observed | React/Next performance |
| shadcn | shadcn; official project skill | local source revision not pinned in tree | `.agents/skills/shadcn` | not declared locally | dynamic `npx` directives and script asset; not executed | UI components/design systems |

A complete per-file SHA-256 manifest was generated during inspection for all files under `.agents/skills`; it was emitted to the protected observation log, not committed into the repository, to avoid adding generated inventory artifacts. The Laravel skill's 20-file tree and exact upstream equality were verified. Recovery requires retaining the pinned source URL/revision, license notices, complete local hash output, and a controlled rendering procedure; no recovery restore was executed.

## I. Capability-Coverage Assessment

| Capability | Status | Finding |
|---|---|---|
| Laravel 13 / PHP | VERIFIED available | Backend is Laravel 13.45.0 on PHP 8.4.27; Laravel skill is conditional due rendering. |
| Composer | VERIFIED available | Composer 2.8.8 and backend lockfile exist. |
| PHPStan/Larastan | CONDITIONAL | PHPStan appears in transitive lock metadata; no direct Larastan requirement or qualification was established. |
| Laravel testing / PHPUnit | VERIFIED available, not qualified | PHPUnit 12.5 intent and Laravel test command exist; no test execution was requested or needed for documentary work. |
| PostgreSQL | DEFERRED | Documentation and Supabase skill are available; no database operation or runtime identity check was performed. |
| API development | AVAILABLE | Laravel framework and project documentation cover it; no API implementation was started. |
| Security | AVAILABLE / CONDITIONAL | Local security skill and CBMS governance exist; real conversation qualification remains blocked. |
| Debugging | AVAILABLE through SDK terminal and Laravel guidance | No debugging integration was activated. |
| TypeScript | DEFERRED | No frontend tooling exists in this scope; no installation justified. |
| Playwright/browser testing | DEFERRED | Future frontend requirement; no integration needed for current readiness report. |
| Accessibility | DEFERRED | Future frontend acceptance requirement; no frontend initialized. |

PHP static analysis is assessed separately and is not counted as an additional installed skill. No material additional skill is justified before resolving rendering and owner-approved conversation qualification.

## J. Persistence and Recovery Evidence

`/projects` is an ext4 read-write mount from `/dev/mapper/ubuntu--vg-ubuntu--lv[/home/openhands/projects]`; `/home/openhands/.openhands` is an ext4 read-write Docker volume mount at `/var/lib/docker/volumes/openhands-deployment_openhands-data/_data`. Workspace ownership is `openhands:openhands`, mode 755; persistence root is mode 700. Project skills are under the workspace mount; user persistence is on the OpenHands data volume. This proves current mount placement, not survival across every platform recreation or reinstallation event. Restart/recreation and restoration were not tested.

Recovery plan: retain immutable upstream URLs/revisions, Composer lock/source metadata for rendered Boost output, license notices, complete SHA-256 manifests, and a controlled isolated installer procedure. Do not back up `.env`, credentials, private configuration, or application source as part of a skill-only recovery artifact. No backup or restoration was performed.

## K. OpenHands Version-Specific MCP and Plugin Compatibility

Installed SDK 1.66.0 source confirms `mcp_config` is an agent setting and `filter_tools_regex` is supported and applied after MCP tools are added. The local source also confirms project skills are searched under `.agents/skills/`, `.openhands/skills/`, and legacy microagents paths, and that `invoke_skill` is the supported invocation route. Canvas persistence of `filter_tools_regex`, profile scope, and plugin UI behavior could not be independently verified because protected Canvas API access was blocked.

No MCP or plugin configuration was written. No plugin or hook was installed. Any owner-approved future test must use a disposable profile/workspace, no secrets, least-privilege tool filtering, explicit process/network restrictions, and event capture. Never treat model instructions as the sole security boundary.

## L. Laravel Boost MCP Security Assessment

The pinned Boost source enumerates these MCP tools: `BrowserLogs`, `DatabaseConnections`, `DatabaseQuery`, `DatabaseSchema`, `GetAbsoluteUrl`, `LastError`, `ReadLogEntries`, `RecordRule`, `SearchDocs`, and `Tinker`; resource: `ApplicationInfo`; prompts: `LaravelCodeSimplifier`, `UpgradeAiSdkV1`, `UpgradeInertiaV3`, `UpgradeLaravelV13`, and `UpgradeLivewireV4`.

`SearchDocs` is read-only in its annotation, but sends query text plus detected Composer/npm package major-version metadata to `https://boost.laravel.com/api/docs`. It must never receive CBMS source, credentials, personal data, or protected business data. `Tinker` executes PHP in application context and is prohibited for this proposal. The source confirms `include` is additive: excluded primitives are rejected, then explicitly included classes are merged; include is not an allowlist. Therefore a safe proposal must use a complete deny-by-default exclusion strategy or a server/client implementation that registers only SearchDocs, plus OS-level filesystem/network/credential isolation. Project-rule recording must be disabled, and production connectivity must be impossible.

No Boost MCP server was enabled, and no exact process command was executed. The only safe proposal is deferred pending owner approval of exact Boost package version, command, working directory, environment, network egress to the documentation API only, and a disposable Laravel project.

## M. Candidate Integration Decision Matrix

| Candidate | Decision | Reason |
|---|---|---|
| Boost SearchDocs | DEFERRED / conditional candidate | Documentation-only value, but hosted metadata egress and broad default primitive set require server/client defense in depth. |
| Boost Tinker/database/log/browser tools | REJECT for initial integration | Execution, data exposure, or unnecessary application access. |
| Official GitHub MCP | DEFERRED, not necessary | No demonstrated CBMS requirement; automatic writes/merges prohibited. |
| Official Playwright MCP | DEFERRED | Future frontend/browser qualification only; no current frontend. |
| Laravel MCP package/repository | REJECT as independent CBMS feature | Not needed to implement CBMS and would add application/runtime surface. |
| OpenHands Extensions plugins | DEFERRED | Existing local skills cover current need; executable plugins/hooks are not authorized. |
| Laravel agent-skills | DEFERRED | Boost pinned distribution already supplies relevant Laravel/testing skills; avoid duplicate installation. |
| PostgreSQL MCP/tooling | DEFERRED | Existing skill and real PostgreSQL tests are sufficient; no demonstrated MCP need. |

## N. Exact Proposed Configurations and Required Owner Approvals

No configuration is active. Approval request:

1. Approve a disposable isolated Laravel 13/PHP 8.4 qualification directory outside the CBMS backend.
2. Approve exact immutable Boost source/package revision and Composer installation there only.
3. Approve `php artisan boost:install --skills` only, with no `--mcp`, no Cloud/Nightwatch/Sail integration, and no automatic updates.
4. Approve generation and inspection of rendered Laravel and `testing-best-practices` skills, followed by a separate decision on copying a minimum set into `.agents/skills/`.
5. Separately approve a disposable read-only Canvas conversation qualification with no application writes, no secrets, and event/metric capture.
6. If MCP remains desired, approve a SearchDocs-only server implementation or verified deny-by-default configuration, no Tinker/database/browser/log tools, no project-rule recording, documentation-API-only egress, synthetic working directory, and an OS-level rollback plan.

## O. Repository and Protected-File Integrity Verification

Initial and final Git status are identical. No tracked or untracked project file was modified by this assignment. No Composer manifest, lockfile, backend source, environment file, documentation authority file, database, OpenHands configuration, MCP configuration, plugin, hook, branch, commit, remote, or production system was changed. The temporary `/tmp/laravel-boost-pinned` checkout is outside the repository and contains only public upstream source.

Secret-safe hashes were computed for protected files and the existing untracked tree at baseline. The command output included hashes for `AGENTS.md`, `Instructions.md`, `.gitignore`, `Documentation/`, `backend/`, and installed skill files; environment-file contents were never printed. Final Git status confirms preservation of all existing untracked work.

## P. Remaining Blockers and Executable Acceptance Requirements

- **BLOCKED:** complete rendered Laravel/Boost skill distribution requires owner-approved isolated package installation or an already authorized rendered artifact.
- **BLOCKED:** fresh real Canvas conversation skill invocation, event retrieval, token metrics, and negative-task qualification require authenticated Agent Server API access.
- **CONDITIONAL:** exact Canvas v1.48.0 compatibility for `filter_tools_regex`, profile persistence, and plugin configuration remains unverified.
- **DEFERRED:** recovery restoration, restart/reinstallation survival, PostgreSQL runtime qualification, PHPStan/Larastan qualification, and future browser/accessibility checks were not executed and must not be called passes.

Acceptance requires: rendered files with provenance and hashes; successful resolution of every referenced support file; fresh conversation invocation events; supporting-resource reads; representative and negative read-only tasks; metrics where available; independent inspection of MCP tool registration; and a final integrity comparison showing no unauthorized changes.

## Q. Final Readiness Verdict

**CONDITIONAL — not READY.** The environment is suitable for the next approved qualification step, and the principal Laravel rendering root cause is verified. Readiness cannot be upgraded until the six Blade resources and linked testing skill are rendered in an authorized isolated environment and real conversation-level skill qualification is completed. Optional MCP/plugin integrations should remain deferred; they are not required to begin CBMS backend Foundation work, which remains explicitly out of scope for this assignment.
