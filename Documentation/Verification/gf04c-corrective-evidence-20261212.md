# GF-04C controlled greenfield consolidation evidence

Current qualification is pending. The sole delivery status is the Status Register; approved Group 14 §14.04 and the Owner's bounded consolidation authorization govern this change. No normative requirement is changed.

## Preserved checkpoint and review correction

Checkpoint `02b1f336465c55fb2f951cbc1b41375f81497d2b` and successful CI `49169030598` are retained in Git and Actions. That execution passed 260 tests / 2,398 assertions, 90.38% line coverage, and restricted runtime 2 tests / 40 assertions. These are historical test results, not proof that the subsequently identified direct-path recovery defect was absent. F-01–F-05 review withdrew the complete R-04 acceptance recommendation. The new candidate must pass exact-revision qualification independently.

## Preservation inventory

| Material inspected | Evidence and treatment |
| --- | --- |
| Git source and verification history | Original candidate, migrations and evidence remain reachable through the preserved checkpoint and normal commit ancestry; no history rewriting or branch deletion. |
| Current workspace | Clean checkpoint before work; only `.env.example`, no configured local database, SQL/dump/SQLite/backup files, PHP, Composer or PostgreSQL executable. No local legitimate database records requiring conversion were found. |
| Existing CI fixtures | Explicit synthetic association and Approval records in the test utilities; their old pre-51/defective-55 formats are development artifacts, not production history. Mandatory business, audit and uncertainty behavior remains covered by the complete regression suite. |
| Other Cloud runtime/database | Outside this workspace and unchanged. Its contents were not inventoried and are not declared disposable. No reset, deletion, automatic upgrade or conversion is performed. A database previously initialized under a superseded migration layout must not be treated as a fresh canonical installation. |
| Owner production/consumer declaration | Project is pre-production with no production deployment or legacy consumer compatibility requirement. No conversion requirement for legitimate external records has been demonstrated within this assignment. |

## Canonical changes pending verification

Migration 000049 directly creates immutable policy revisions, exact request fingerprints, policy/version-qualified stages, frozen candidate/decision structures, terminal events and execution evidence. Required identities are non-null; historical defaults and unknown-mode enum expansions are absent. Obsolete development migrations 000051–000056, their reconstruction SQL and synthetic 000055 damage simulation are removed. The ordinal lookup fallback and reconstruction of missing policy revisions are removed; missing authoritative revisions fail closed.

The independent GF-04B association preservation scenario remains intact. Its populated-data utility now inserts canonical Approval records before the outstanding association migration and verifies retained identities, revisions, candidates, decisions and events afterward. No historical conversion is required for these canonical records. Full R-01–R-08 PostgreSQL contention, rollback, uncertainty, lifecycle and security regressions remain mandatory, as do repeated whole-application coverage, restricted runtime and static/dependency checks.
