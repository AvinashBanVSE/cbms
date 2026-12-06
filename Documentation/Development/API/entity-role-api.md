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
