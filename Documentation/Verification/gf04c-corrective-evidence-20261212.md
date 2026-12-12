# GF-04C corrective evidence — 2026-12-12

This document records candidate-only corrective evidence for Master §§11.6–11.15, Group 09 and Decision 09.08-A. Final implementation revision: `216e366e050d8929a1c1d161f447e40afbc1b501`. It is not independent acceptance and does not authorize promotion or GF-04D.

## Finding matrix

| Finding | Correction and exact references | Evidence | Result |
|---|---|---|---|
| Forward migration integrity | Published 000051–000054 restored to the official backend baseline; 000055 preserves explicit `unknown` legacy stage facts and only recovers corroborated policy identity. `backend/database/migrations/2026_12_12_000055_preserve_legacy_approval_uncertainty.php` | SHA-256 comparison against official `a2d8b581e447dd4d8dcf992cc13ca8d68ce44376`; fresh migration; populated pre-000051 upgrade; upgrade with 000051–000054 already recorded | Passed locally; exact revision CI required |
| Historical evidence | 000055 distinguishes corroborated frozen policy identity from unavailable fingerprint, mode and reviewer constraint; no migration default is treated as history. `verify-gf04b-upgrade.php` | Populated verification preserved association history and reported unknown approval fingerprint/stage facts | Passed |
| Terminal ordering | `ApprovalService::reconcile`, `recordTerminalEvidence`, `firstTerminalEvent`, and `transitionById` arbitrate by effective time; proven earlier commit is not invalidated by later policy/reviewer loss | `ApprovalArchitectureTest`: terminal evidence order, late success incident, expiry boundary, execution cutoff | Passed |
| Concurrency and uncertainty | `ApprovalService::execute` fences uncertainty while holding the request row lock used by lifecycle writers; applicability/request locks remain shared | `ApprovalArchitectureTest::test_execution_fence_serializes_against_a_second_postgresql_connection`; full PostgreSQL fixture run | Passed for covered approval path; broader process matrix remains CI/independent evidence |
| Lifecycle authority | `ApprovalOperationContract::authorizeLifecycle` is required for withdrawal, expiry, invalidation and reconciliation after exact binding | `ApprovalArchitectureTest::test_lifecycle_requires_operation_specific_trusted_authorization_after_binding` | Passed |
| Reviewer feasibility | `validateStageFeasibility` and `requestReviewerConstraintsRemainFeasible` enforce same-across-stage counts, mixed constraints, candidate loss and remaining quorum without lowering configured thresholds | `ApprovalArchitectureTest::test_same_stage_and_mixed_reviewer_constraints_fail_closed_when_infeasible`, reviewer-loss and quorum tests | Passed |

## Local verification

- PHP 8.4.28 / PostgreSQL 17 container toolchain.
- Full fixture suite: 243 tests, 2,087 assertions, passed.
- Coverage: 5,590 / 6,207 lines = 90.06%, 180 files.
- Pint: passed. PHPStan: passed with no errors.
- Fresh migration through 000055: passed.
- Populated upgrade sequence: passed, including known evidence preservation and explicit unknown legacy evidence.
- Exact-revision GitHub Actions Backend run `49030225967` / run number `235`: green for `216e366e050d8929a1c1d161f447e40afbc1b501`.

The wrapper's Composer audit could not run in the local container because its certificate chain rejected `repo.packagist.org`; the migration sequence itself was executed directly and passed. CI run 235 completed the authoritative publication checks successfully.

## Scope boundary

No development branch was advanced, history was rewritten, or GF-04D serving integration was added. Independent acceptance remains open.
