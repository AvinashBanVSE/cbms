# CBMS Agent Contracts — greenfield baseline

Apply the execution passes in [Roadmap §3](../Architecture/CBMS-Greenfield-Development-Roadmap.md#3-dependency-and-exposure-contract). Bind actual Backend contracts during Backend delivery; defer only genuine Client implementation and actual Client evidence to the Client pass after Backend acceptance. No template adoption or Frontend/native-client code before that boundary. All source-derived and integrated acceptance obligations remain binding.

**Status:** Actual greenfield source-derived contracts and their integrity manifest have not yet been established or verified. At G0 and during each authorized delivery, maintain this reference from actual source under Group 14. Verify exact physical paths, migrations, symbols, APIs and behavior; generate and verify the applicable current checksum manifest.

Use the [approved Greenfield Roadmap](../Architecture/CBMS-Greenfield-Development-Roadmap.md), [Master Decisions](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md), [Group 14](../../Normative/Groups-01-14/14-Development-Standards-and-Final-Acceptance.md), and [current status register](../Backlog/authorization-development-backlog.md). Approved normative requirements, including D1–D4 where applicable, remain binding; source-linked facts do not create authority.

No implementation or contract freshness is certified here; no application development is authorized.

For Support, derive and verify actual [Group 15](../../Normative/Group-15/15-Support-Service-Desk-and-Ticket-Management.md) operation, lifecycle, authorization, sender/brand, queue, SLA, diagnostic, migration and field projection contracts from qualified greenfield source. No source-derived claim before implementation.

## GF-01A verified source-derived contracts

The following entries are limited to the qualified GF-01A scaffold and do not create business authority:

| Contract | Verified source | Caller/target | Inputs and output | Failure/evidence | Package |
|---|---|---|---|---|---|
| Versioned health probe | `backend/routes/api.php` | Public API caller → `/api/v1/health` | No input; JSON `{status: ok}` | Unknown API versions/routes are not exposed; JSON exception rendering is configured in `backend/bootstrap/app.php`; `Tests/Feature/HealthCheckTest.php` | GF-01A |
| PostgreSQL application connection | `backend/config/database.php` | Laravel database layer → configured `pgsql` connection | Environment-backed connection settings; no credential values in source | PostgreSQL is the sole configured default; migration status and platform checks were executed without printing secrets | GF-01A |
| Migration baseline | `backend/database/migrations/` | Authorized Laravel migration runner → PostgreSQL schema | Existing framework session/cache/jobs migrations | Testing migration status reported all three migrations `Ran`; no destructive reset performed in this execution | GF-01A |

No account, authorization, lifecycle, commercial, provider, support, client, or other domain contract is source-derived or claimed implemented by GF-01A. The applicable logical families remain pending under their owning packages.

## GF-01B source and test definitions (bounded CI execution; acceptance pending)

These definitions are not independent acceptance or a registered production capability. The owner-domain registrations and persistent authorized values arrive at their owning later packages; no public configuration writer or business handler is exposed here.

| Requirement / boundary | Source definition | Test definition | Deferred evidence |
|---|---|---|---|
| Master §§4,6A; Group 14 canonical ID and UTC/IST | `backend/app/Shared/Identity/CanonicalIdentifier.php`; `backend/app/Shared/Time/CanonicalTime.php` | `EngineeringKernelTest::test_only_canonical_uuid_v7_is_accepted`, `test_utc_round_trip_and_kolkata_display_do_not_change_instant` | PHP execution, boundary cases and cumulative coverage |
| Master §§6A,10; MPI.R004, SPI.R006, OIP.R007, BUI.R013 | `backend/app/Shared/Configuration/{SettingDefinition,EffectiveSetting,TypedConfiguration}.php` | `EngineeringKernelTest::test_typed_configuration_resolves_precedence_without_coercion`, `test_invalid_overrides_and_stale_inheritance_fail_closed` | Actual owner registration, authorized persistence and real version/concurrency verification in GF-04A |
| BA operation/event identity; Master §15.13 IAP authority source; MPI.R007 | `backend/app/Application/Execution/{RegisteredOperation,OperationRegistry,EventRegistry}.php` | `EngineeringKernelTest::test_registration_and_inventory_are_contextual_metadata_only`, `test_unregistered_prerequisite_and_event_are_rejected` | Owning operation registration/evaluator at GF-03/04; durable capture at GF-01C |
| MPI.R004,R007; SPI.R006; OIP.R007; BUI.R014 | `backend/app/Application/Execution/InitializationInventory.php` | `EngineeringKernelTest::test_registration_and_inventory_are_contextual_metadata_only` | Source-linked actual registered entries and context-specific readiness at owning packages |
| BA.R21; DWL.R31; Group 04 INS canonical ingress; Group 14 trusted context and ED.R01–R23 | `backend/app/Application/Execution/{CanonicalIngress,TrustedIngressProvider,TrustedContext}.php`; `backend/app/Http/SafeApiError.php`; `backend/bootstrap/app.php` | `EngineeringKernelTest::test_canonical_ingress_requires_exact_registered_host_and_generation`, `test_verified_context_carries_independent_account_and_context_ids`, `test_safe_errors_conceal_existence_and_diagnostics`, `test_unknown_api_route_has_safe_json_even_without_accept_header` | Qualified edge/TLS/proxy/registry adapter, actual authenticated account/context binding, security/HTTP runtime and complete ED matrix at owning packages |

No GF-01B database table or migration is justified by these in-memory metadata definitions. GF-01C owns common durable event/audit and database integrity; GF-04A owns configuration persistence and writers. Source revision `fc322ffd8628320db82c240207879d7d010495ec` passed CI run `48490373077` (16 tests / 71 assertions; application line coverage 129/133 = 96.99%; PostgreSQL migrations, Pint and PHPStan). These are bounded CI results; full integration, deferred runtime scenarios and independent acceptance remain open in the sole Status Register.


## GF-01C common execution contracts (implementation-first)

| Allocated requirement | Owning source | Automated verification | Deferred integration |
|---|---|---|---|
| GF-01C, IAP.R013–R016, SPI.R005, OIP.R005, BUI.R009, MPI.R008: atomic creation, scoped replay and mandatory audit | `backend/app/Application/Execution/ExecutionTransaction.php`; `backend/database/migrations/2026_12_10_000001_create_execution_integrity_tables.php` | `ExecutionIntegrityTest::test_replay_is_stable_and_audit_and_registered_outbox_are_atomic`, `test_callback_failure_rolls_back_attempt_audit_and_event` | Exact domain record graph, version revalidation, provisioning eligibility and first-installation singleton at GF-02/03/05/08; cross-process races and uncertain commit recovery |
| GF-01C registered events and append-only audit | `ExecutionTransaction::recordEvent`; `mandatory_audit` and `durable_outbox` schema | Replay/rollback and audit mutation assertions | Qualified worker delivery, sensitive payload classification, retention and operational reconciliation at owning packages |
| AR-04 reserved/consumed/released allocation | `backend/app/Application/Execution/CapacityReservation.php`; capacity schema | `ExecutionIntegrityTest::test_capacity_reservation_is_bounded_and_converted_once`, `test_unknown_pool_and_unregistered_event_fail_closed` | Owner-domain pool creation, current limit/version and noncommit proofs, real competing processes, expiry and uncertain-outcome reconciliation before allocation serving |

Physical table-wise isolation review: `execution_attempts`, `mandatory_audit`, `durable_outbox`, `capacity_pools` and `capacity_allocations` are common platform-owned execution infrastructure. None contains a customer-owned business record or tenant-selected authorization context; `context_key` is an opaque exact operation boundary, never an SQL session authorization claim. Runtime access is internal and must be constrained to owning services. There is no tenant RLS policy on these infrastructure tables; central authorization remains mandatory. Customer/Provider business tables and their SELECT/INSERT/UPDATE/DELETE RLS applicability must be reviewed at their actual owning migrations. Foreign keys point only from execution children to common parents; business-domain tables must not be implicitly synthesized here. No boot-time synchronization or live business operation is registered by this package.

## Session management integration

Derive actual session, restricted admission, token rotation, host/device/account generation, authorization, activity, policy and revocation contracts from qualified greenfield source and verify Group 04 SES rules. No source-derived claim before implementation. See [Group 04 — Central Session and Token Management](../../Normative/Groups-01-14/04-Authentication-and-Security.md#8-decision-0408--central-session-and-token-management-0408-a).

## Required logical contract inventory

Maintain one entry per authoritative non-obvious contract, including stable reference, normative source, owner, allowed callers/dependencies, trusted context and target binding, preconditions and independent guards, typed inputs/outputs, failure semantics, state/transaction boundaries, idempotency/concurrency, event/audit/retention effects, affected tests and package. At actual delivery add verified symbols, paths, schema, exact source revision and integrity checks. Do not describe hypothetical source as verified.

Required contract families: canonical ingress/context; account binding and designated identity; credential/setup/recovery/session/device; central evaluator/record binding; configuration/approval; classification/clearance; commercial entitlement/capacity/ledger; event/outbox/notification/communication; audit/history; retention/hold/archive/restore; domain/brand; support/IAR/SLA. Reconcile affected contracts and tests in the same authorized change. Unavailable prerequisite is non-serving; unknown outcome is not success. No new physical file or endpoint is mandated by this logical inventory.

## Installation and provider contract inventory

Register the Group 04 §11 INS console-only target, operator, secret verifier/attempt, prospective identity/proof, atomic commit, permanent closure and reconciliation boundaries. Register Group 12 §8 CPR five independent configuration lifecycles, current qualification, secret generations, route selection, dispatch admission and evidence reconciliation. Exact actor, current authority, version/generation, data protection, dependency and runtime evidence required; no fabricated source symbols or reusable bootstrap.

## Cross-contract dependency and verification references

Use the [canonical logical contract allocation in the API reference](../API/entity-role-api.md#canonical-logical-contract-allocation) as a shared index rather than copying its operation inventory here. Maintain the actual source-derived facts under the existing contract inventory only after authorized delivery. In addition to each canonical owner contract, verify the following existing dependencies where applicable:

| Contract family | Independent dependencies to reconcile |
|---|---|
| INS | Group 02 legal Ownership versus Group 03 account binding and Group 05 designation; Group 04 proofs and protected recovery; CPR protected-purpose qualification; D3 configured approval boundary; Group 13 preservation and Group 14 acceptance |
| SES | Groups 03–05 account/proof/lifecycle; Groups 06–10 exact record binding, full affected scope and independent administrative guards; Group 12 event/purpose/brand delivery; Group 13 history/retention and DWL current host/provider generation |
| CPR | Group 12 policy/consent/template/timing/delivery and evidence contracts; Groups 06–10 exact operation authority and disclosure; Group 11 reservations/actual charges; Group 13 retention; DWL and SUP sender/mandate boundaries |
| SUP | Groups 03–10 exact account, authorization and record context; Group 11 core/restricted/commercial availability; Group 12 registered communication; Group 13 history and retention; DWL routing and truthful attribution |

This is a dependency index, not independent normative authority. Keep source integrity checks, actual tests, evidence and reviewer results distinct from documentary references. Missing mandatory normative definitions or qualification must not be replaced by guessed behavior.

Apply [Master §15.13](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1513-initial-administrative-authority-default-administrative-roles-and-business-entity-provisioning-governance-approved) (IAP.R001–R016 / IAP.S001–S014). At delivery verify the sole protected authority source, registered operation boundaries, ordinary initial profile and independent scope/grant assignment, atomic provisioning, separate non-blocking Ownership Registry and independent complete provisioning and all affected source-linked contracts. No implementation facts or physical schema are asserted.

Apply [Master §15.14](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1514-main-portal-initialization-and-operational-configuration-governance-approved) to initialization and operational configuration. At owning packages derive actual registered definitions, canonical effective defaults and prerequisites, prove committed User Code handover under INS.R023, protected security, idempotent synchronization, partial setup and operation-specific readiness. No invented source contracts or extra authorization gate.

Apply [Master §15.15](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1515-sub-portal-initialization-and-operational-configuration-governance-approved) SPI.R001–R018 / SPI.S001–S028, [Master §15.4](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#154-authorized-user-provisioning-no-invitation-model) and [Master §13.11](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1311-sub-portal-independent-operational-lifecycle-approved). At owning packages prove Main Portal first Provider provisioning, authenticated-only entity/account creation across all entry paths, normal first login, shared source-linked overview, actual capacity/qualification and independent Provider lifecycle/continuity without Customer cascade. No invented endpoint, public registration, setup engine or additional acceptance authority.

Apply [Master §15.16](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1516-organization-initialization-and-operational-configuration-governance-approved) OIP.R001–R020 / OIP.S001–S032 at owning packages. Prove authorized independent Main Portal or eligible Sub-Portal Organization provisioning, exact Tenant/account, ordinary first login, source-linked configuration, existing Parent before child creation, independent capacity and module eligibility, existing lifecycle/cascade/migration and prior regression. No additional engine, network type, gate or execution authority.

Apply [Master §15.17](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1517-business-unit-initialization-and-operational-configuration-governance-approved) BUI.R001–R022 / BUI.S001–S036 at owning packages, including exact Parent and terminal structure, independent identity/ownership, existing/new Customer account and unit-owned role, whole affected-scope guards, canonical settings, capacity, mapping, lifecycle and support/client isolation. Preserve all previous normative contracts and acceptance gates; no development or deployment authority.

Apply approved AR-01 revised, AR-02–AR-04 at owning packages using [Master §14.8](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#148-trial-and-initial-commercial-activation-1107), [Group 12 §8.1](../../Normative/Groups-01-14/12-Notification-and-Communication-Architecture.md#81-independent-provider-configuration-contract), [Master §13.9](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#139-closure-preconditions) and [Master §14.5-A](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#145-a-capacity-lifecycle-and-over-allocation-1106). Prove actual selection, first User capacity, postcommit credential dispatch, pre-activation closure, reservation/commit/reconciliation and prior safeguards. No new plan values, authority or execution gate.
