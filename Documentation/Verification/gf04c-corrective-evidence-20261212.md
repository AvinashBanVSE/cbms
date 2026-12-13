# GF-04C controlled greenfield consolidation evidence

Developer qualification passed for source revision `5fb51eb6118f9740ce07dd54956739e5359c8a04` at [CI 49174699933](https://github.com/AvinashBanVSE/cbms/actions/runs/49174699933), quality job `151273391229`. Independent acceptance remains pending. The sole delivery status is the Status Register; approved Group 14 §14.04 and the Owner's bounded consolidation authorization govern this change. No normative requirement is changed.

## Preserved checkpoint and review correction

Checkpoint `02b1f336465c55fb2f951cbc1b41375f81497d2b` and successful CI `49169030598` are retained in Git and Actions. That execution passed 260 tests / 2,398 assertions, 90.38% line coverage, and restricted runtime 2 tests / 40 assertions. These are historical test results, not proof that the subsequently identified direct-path recovery defect was absent. F-01–F-05 review withdrew the complete R-04 acceptance recommendation. The consolidated source has now passed new exact-revision qualification; the old green run is not substituted for that evidence.

## Preservation inventory

| Material inspected | Evidence and treatment |
| --- | --- |
| Git source and verification history | Original candidate, migrations and evidence remain reachable through the preserved checkpoint and normal commit ancestry; no history rewriting or branch deletion. |
| Current workspace | Clean checkpoint before work; only `.env.example`, no configured local database, SQL/dump/SQLite/backup files, PHP, Composer or PostgreSQL executable. No local legitimate database records requiring conversion were found. |
| Existing CI fixtures | Explicit synthetic association and Approval records in the test utilities; their old pre-51/defective-55 formats are development artifacts, not production history. Mandatory business, audit and uncertainty behavior remains covered by the complete regression suite. |
| Other Cloud runtime/database | Outside this workspace and unchanged. Its contents were not inventoried and are not declared disposable. No reset, deletion, automatic upgrade or conversion is performed. A database previously initialized under a superseded migration layout must not be treated as a fresh canonical installation. |
| Owner production/consumer declaration | Project is pre-production with no production deployment or legacy consumer compatibility requirement. No conversion requirement for legitimate external records has been demonstrated within this assignment. |

## Canonical implementation

Migration 000049 directly creates immutable policy revisions, exact request fingerprints, policy/version-qualified stages, frozen candidate/decision structures, terminal events and execution evidence. Required identities are non-null; historical defaults and unknown-mode enum expansions are absent. Obsolete development migrations 000051–000056, their reconstruction SQL and synthetic 000055 damage simulation are removed. The ordinal lookup fallback and reconstruction of missing policy revisions are removed; missing authoritative revisions fail closed.

Before introducing canonical migration 000049, the populated-data harness captures every existing public-table record except migration bookkeeping and verifies exact Foundation preservation after installing Approval. The independent GF-04B association preservation scenario remains intact. Its populated-data utility and Feature tests share the existing non-serving operation and reviewer fixtures through Composer test autoloading in `tests/Support`; fixture bodies and existing assertions are preserved. The utility uses that operation fixture with `ApprovalPolicyStore` and `ApprovalService` to create, approve and execute a synthetic request before the outstanding association migration. Exact row snapshots across all 13 Approval tables and the shared execution-attempt, mandatory-audit and durable-outbox tables must match afterward. No handcrafted frozen contract or damaged historical snapshot is used. No historical conversion is required for these canonical records. Full R-01–R-08 PostgreSQL contention, rollback, uncertainty, lifecycle and security regressions passed, along with repeated whole-application coverage, restricted runtime and static/dependency checks.

## F-01–F-05 closure

| Finding | Canonical resolution and evidence |
| --- | --- |
| F-01 conflicting direct recovery | Recovery SQL is removed rather than maintained as an upgrade path. Migration 000049 creates exact policy/version-bound stage identities directly; strict schema rejection and independent-policy composition tests qualify the resulting model. |
| F-02 simulation masked direct path | No damage simulation or repair-before-assertion remains. The populated-data check uses the sole application writer and an exact before/after snapshot including audit and execution records. |
| F-03 ambiguous identity selection | There is no historical `UPDATE ... FROM` identity recovery. Canonical identities are explicit, non-null, revision-bound and protected by qualified-key checks and uniqueness. |
| F-04 obsolete schema/runtime exceptions | Nullable fingerprint/policy/stage identities, unknown stage modes, ordinal lookup and revision reconstruction are removed. Missing stored condition configuration is rejected instead of silently defaulted; unresolved Role candidates cannot become frozen individual reviewers. |
| F-05 duplicate corrective layers | Seven GF-04C migration files are consolidated into one 000049 definition. Required immutability, history, terminal and outcome protections remain; obsolete recovery layers and an unreferenced current-policy composite index are removed. Independent execution retry migration 000050 remains unchanged. |

## Exact source verification

| Check | Result at 5fb51eb6118f9740ce07dd54956739e5359c8a04 |
| --- | --- |
| Fresh PostgreSQL 17 installation | Passed canonical schema creation |
| Populated preservation | Passed exact populated Foundation snapshots across canonical Approval installation, then exact snapshots of service-created canonical Approval and execution/audit records; independent GF-04B association preservation retained |
| Backend suite | 262 tests / 2,423 assertions passed |
| Repeated coverage suite | 262 tests / 2,423 assertions passed again on the same test database |
| Whole-application line coverage | 5,679/6,255 = 90.79%, 180 application files |
| Restricted runtime and guards | Non-owner identity and positive/negative guards passed; 2 tests / 40 assertions passed |
| Composer platform/validation/locked audit | Passed; no security advisories |
| Pint, PHPStan/Larastan, exact committed source | Passed |

The existing R-01–R-08 Agent Contracts matrix remains the source/test navigation map. Real independent PostgreSQL workers still qualify both relevant orders for submission/review/execution against policy changes and terminal events, final quorum/rejection, rollback, uncertainty fencing, no blind retry and unrelated-policy isolation. Lifecycle substitution/stale-authority denials preserve state and evidence. The new canonical tests additionally reject missing request and stage identities, unknown modes, malformed stage bindings/counts/order, unresolved Role candidates, invalid stored condition configuration and missing authoritative revisions without reconstruction.

No workflow, dependency lockfile, normative document, official branch, Cloud configuration or unrelated package is changed by this consolidation. No external or non-disposable database was reset and no legitimate record was deleted; the existing CI workflow still uses disposable attested synthetic test databases. Obsolete development databases are not automatically converted; external databases remain outside this qualification and untouched. The final delivery commit must pass its own complete exact-revision CI. This evidence is developer verification, not independent acceptance, promotion or production readiness.
