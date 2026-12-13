# GF-04C corrective verification evidence

Updated 14 December 2026 (Asia/Kolkata). This is developer execution evidence for the non-serving R-01–R-08 correction, not independent acceptance, Backend promotion or GF-04D authorization. The [Status Register](../Development/Backlog/authorization-development-backlog.md) is the sole current delivery status; the [Agent Contracts source map](../Development/Agent-Contracts/agent-contracts.md) binds each correction to source and tests.

## Qualified source checkpoint

- Repository: `AvinashBanVSE/cbms`.
- Candidate: `candidate/gf04c-r01-r08-20261214-a`.
- Source revision: `edc19bafaa6dc627d5dc788fceff0c8f354e6d32`.
- Exact successful push CI: [49168377627](https://github.com/AvinashBanVSE/cbms/actions/runs/49168377627), quality job `151253137951`.
- Official Backend remains `a2d8b581e447dd4d8dcf992cc13ca8d68ce44376`.
- Runtime: GitHub-hosted Ubuntu, PHP 8.4.28, PostgreSQL 17.12, PCOV 1.0.12; dependencies installed from the unchanged Composer lockfile.

## Executed checks

| Command or CI stage | Exact source result |
| --- | --- |
| Composer platform requirements, manifest validation and locked audit | Passed; no security vulnerability advisories |
| `bash -n tools/prepublish.sh`, Pint and PHPStan/Larastan | Passed; no static errors; committed-source check passed |
| `tools/verify-gf04b-populated-upgrade.sh` | Passed pre-51 populated evidence, post-54 migration boundary, historical 000055 persisted loss simulation and 000056 recovery; retained corroborated facts, conflicting unknowns, original candidates, decisions, events and revisions |
| `tools/prepublish.sh --migrate` | Fresh PostgreSQL migration sequence passed |
| `tools/prepublish.sh --fixture` / `composer test` | 260 tests, 2,398 assertions passed |
| `composer test:coverage` | The complete 260 tests and 2,398 assertions passed again on the same database; 5,675/6,279 application lines = 90.38%, 180 files |
| Fixture-to-runtime identity handoff and `tools/check-test-database-guard.php` | Passed isolation and positive/negative guard checks |
| `tools/prepublish.sh --runtime` / `composer test:runtime` | Restricted non-owner identity: 2 tests, 40 assertions passed |

Published migrations 000051–000054 were compared byte-for-byte through Git against official Backend `a2d8b581e447dd4d8dcf992cc13ca8d68ce44376`; the diff was empty. Normative requirements, Composer manifests/lockfile and the final workflow match the pre-diagnostic candidate. The temporary workflow timeout and PGOPTIONS changes have been removed.

## PostgreSQL contention evidence

The approval feature suite launches independent PHP processes, records real PostgreSQL backend PIDs, synchronizes at held mutation/review/submission/lifecycle fences, observes actual ungranted database locks and checks both applicable writer orders. Assertions cover final request states, immutable reviewer decisions/events, execution attempts, audit and synthetic business rows.

Covered conflicts include execution against withdrawal, expiry, invalidation and relevant policy change; submission and review against policy changes; final quorum against rejection; rollback and durable uncertainty against withdrawal; and an unrelated policy change completing while execution holds its fence. Unknown authority-loss timing preserves known proof and terminal causes while blocking classification through the existing integrity-incident control. No timestamp is invented to choose a terminal outcome.

Worker lock waits, statements and file barriers have test-local bounds. Test teardown terminates remaining workers before rollback and removes barrier directories. Committed synthetic evidence is preserved; isolated scenario payloads prevent accidental equivalent-request collisions when the complete suite runs again for coverage. Existing negative equivalent-request and duplicate-execution checks remain enforced. Global-count regressions assert exact changes relative to the pre-test database rather than assuming previously committed evidence disappeared.

## Review and preservation

The original cancelled run `49160536571` and diagnostic/failing runs remain in Actions. Their results were used to correct nested transactions, fixture visibility, policy collisions, lock acquisition order, repeated-run fixtures and reviewer test false positives. They are not substituted for final successful evidence.

No local PHP/PostgreSQL execution is claimed for this session. Runtime results above were read from the exact successful GitHub job. Any documentation-only successor still requires its own complete exact-revision CI before delivery. Independent review, acceptance and any later publication remain separate gates.
