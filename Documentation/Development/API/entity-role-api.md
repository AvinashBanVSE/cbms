# CBMS API contracts — greenfield baseline

**Status:** Current source-derived API contracts are not yet established on the approved greenfield baseline. Derive endpoint names, payloads and behavior from authorized actual implementation.

The [approved Greenfield Roadmap](../Architecture/CBMS-Greenfield-Development-Roadmap.md) governs delivery. Define and verify current API contracts with each authorized package against the actual source and [Master Decisions](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md), applicable Group requirements and Group 14 validation, secure errors and authorization. Maintain this existing reference as source-derived contracts are established.

The [single status register](../Backlog/authorization-development-backlog.md) owns implementation and acceptance status. No application development is authorized.

Apply [Group 15](../../Normative/Group-15/15-Support-Service-Desk-and-Ticket-Management.md) when establishing actual support API contracts, including server-derived provider routing, exact record binding and separate customer-facing/internal projections. No upstream identity fields or unsupported endpoints are implied.

## Session management integration

Derive actual session API contracts from Group 04: own and administrative operations, exact account/session targets, bounded bulk action, fresh proof, independent lifecycle, authoritative expiry/revocation and safe response projections. Do not expose bearer credentials or invent endpoints before source exists. See [Group 04 — Central Session and Token Management](../../Normative/Groups-01-14/04-Authentication-and-Security.md#8-decision-0408--central-session-and-token-management-0408-a).

## Logical operation contract

Before exposing an operation, define stable logical name, owning domain, purpose, exact actor/context, registered resource/action, target and child binding, input types, required/optional fields, validation and permitted state, applicable independent authority/approval/entitlement/clearance, version/concurrency/idempotency requirements, actual transaction and event effects, safe output projection and error contract, affected history/audit, required acceptance scenarios and delivery package. Collection contracts filter before count, search, pagination, export and aggregation. No unregistered endpoint or generic CRUD by inference.

| Operation family | Required contract boundary |
|---|---|
| Authentication, session and recovery | Exact proof, purpose, account/context, client/host/device, expiry, concurrency, revocation and safe error; no credential disclosure |
| Business identity/ownership/mapping | Independent entity lifecycle, actual parent/endpoint and owner cardinality, recipient acceptance, no implicit permission |
| Permission, scope, restriction and approval | Exact target, current authority, effective policy/version, affected scope, independent decision/execution and durable outcome |
| Commercial | Independent entitlement, capacity and ledger, accepted terms, idempotent payment and actual external reconciliation |
| Communication | Registered event/purpose, authorized recipient, immutable intent/message/delivery/attempt, actual route and outcome, no URL |
| Support | Current provider route, exact ticket/child context, separate IAR and visibility, SLA and confidential mandate |
| Data governance | Exact record purpose, legal hold, approved retention/restore/disposal, no destructive shortcut |
| Domain and native client | Current host/brand, entitlement, verified activation/generation and no cross-context access |

Source-derived names, methods, paths, schema and observed behavior remain unestablished until authorized actual implementation; link actual tests and current evidence at delivery.

## Protected installation and communication configuration

Group 04 §11 INS is console-only, not a public API or user session; no HTTP/native bootstrap route is permitted. Group 12 §8 CPR uses registered configuration, qualification, rotation, activation and evidence operations with exact context, current generations, secret-free projections, and no dispatch by mere configuration. Derive actual operation interfaces and tests only from authorized source.

## Canonical logical contract allocation

The following references allocate already approved logical operations to the existing owner contracts. They are not endpoint names, new permission grants, a physical schema or a substitute for the complete canonical operation matrices. Apply every applicable independent guard in the logical operation contract above and the approved Roadmap; implementation-specific names, types, status codes and test identifiers must be derived and verified at authorized delivery.

| Logical operation family | Canonical operation authority and acceptance | Interface boundary |
|---|---|---|
| Installation prerequisite qualification, admission, secret issuance/verification, staging, finalization, abort, reconciliation and committed Owner User Code handover/retrieval | [Group 04 §11](../../Normative/Groups-01-14/04-Authentication-and-Security.md#11-decision-0410--protected-first-installation), INS.R001–R027 and INS.S001–S027 | Restricted authorized console only; no public application API or normal session |
| Normal session authentication, admission, own-session views/actions, refresh, logout, expiry and security invalidation | [Group 04 SES](../../Normative/Groups-01-14/04-Authentication-and-Security.md#8-decision-0408--central-session-and-token-management-0408-a), SES.R001–R009, R013–R025, R028–R033 | Server-derived exact account, purpose, session, client/device and host binding; separate restricted admission/proof flows |
| Administrative session views, single/selected/all and bulk revocation, policy and security history | Group 04 SES.R010–R012, R018, R024–R033 and corresponding SES scenarios/matrices | Separate current authority and full affected scope; no ordinary administrative protected-owner bypass; per-target bounded bulk outcomes |
| Provider configuration registration, versioning, qualification, activation/deactivation/archive and credential management | [Group 12 §8](../../Normative/Groups-01-14/12-Notification-and-Communication-Architecture.md#8-decision-1207--provider-management-routing-and-failover), CPR.R001–R020, R032–R035 and corresponding CPR scenarios | Exact authorized configuration record and generation, protected credential reference, secret-free ordinary projections; no implied serving |
| Internal delivery and external route eligibility, dispatch admission, retry/failover/fallback, callbacks and reconciliation | Group 12 CPR.R021–R035 (provider-backed operations), §§7,12–14 and §§16.6–16.9 | Exact immutable plan; registered internal In-app persistence contract or applicable current qualified external route. Authenticated external evidence distinct from user-facing content; no invented provider for internal persistence, no blind retry |
| Support ticket, assignment, reply, escalation/IAR, diagnostic request, intake, attachment, complaint, mandate, incident/problem, article and feedback | [Group 15](../../Normative/Group-15/15-Support-Service-Desk-and-Ticket-Management.md), SUP.R001–R058, SUP.S001–S064, §§21–24 | Exact registered parent/child record binding and responsible context; separate customer/internal projections, current mandate and approved lifecycle |

Use the [Foundation Requirement Map](../Architecture/CBMS-Foundation-Requirement-Map.md) and the canonical scenario allocations for package applicability. No source-derived API contract is asserted by this allocation.

Apply [Master §15.13](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1513-initial-administrative-authority-default-administrative-roles-and-business-entity-provisioning-governance-approved) to the logical protected authority source and ordinary initial administrative provisioning for all five entity types. Actual endpoints, payloads, role/permission IDs and tests must be derived only from authorized implementation; no fabricated API or alternate root endpoint. Exact target/actor, separate Main Portal-only Ownership Registry writes, complete independent provisioning under IAP.R011–R014, atomicity, proof, capacity, approval exception and audit are mandatory.

Apply [Master §15.14](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1514-main-portal-initialization-and-operational-configuration-governance-approved) for initial configuration inventory, backend-derived setup overview and operation-specific prerequisite allocation. INS.R023 is protected console only; the post-install overview uses existing qualified normal owner-domain operations. Derive actual APIs and tests from authorized source; no public bootstrap/identifier-discovery API, separate setup engine or global completion flag.

Apply [Master §15.4](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#154-authorized-user-provisioning-no-invitation-model), [Master §15.15](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1515-sub-portal-initialization-and-operational-configuration-governance-approved) and [Master §13.11](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1311-sub-portal-independent-operational-lifecycle-approved) to all registered entity/account provisioning, Provider first login/overview, configuration and lifecycle operation families. No public registration, self-provisioning, public identifier discovery or alternate creation API. Restricted existing-account proof is not creation. Derive exact interfaces only from authorized implementation; preserve current authorization, source ownership and no Customer cascade.

Apply [Master §15.16](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1516-organization-initialization-and-operational-configuration-governance-approved) to complete independent Organization/Tenant provisioning by authorized Main Portal or eligible Sub-Portal, including first Customer account/designation, eligible user/role and unit administration, source-linked overview and operation readiness. Require existing exact Parent before Distributor/Shop creation; no independent child account context, public registration, fourth network type, invented endpoint or global setup flag.

Apply [Master §15.17](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1517-business-unit-initialization-and-operational-configuration-governance-approved) to Distributor/Shop provisioning and existing Customer account/role, working-context, settings and operation contracts. Reuse eligible accounts without changing credentials or adding an account context; require exact existing Parent, authority and capacity; prove eligible Organization completes creation without separate Main Portal action or ownership prerequisite. No invented endpoint, public registration, automatic Mapping or independent unit setup engine.

Apply [Master §14.8](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#148-trial-and-initial-commercial-activation-1107), [Group 12 §8.1](../../Normative/Groups-01-14/12-Notification-and-Communication-Architecture.md#81-independent-provider-configuration-contract), [Master §13.9](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#139-closure-preconditions) and [Master §14.5-A](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#145-a-capacity-lifecycle-and-over-allocation-1106) to exact provisioning, pre-activation closure and capacity operations. Preserve atomic initial Subscription-before-User ordering and postcommit ordinary dispatch; no separate allowance, invented endpoint or new lifecycle.
