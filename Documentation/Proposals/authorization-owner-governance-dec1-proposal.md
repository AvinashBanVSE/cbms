# DEC-1 — Owner Account Governance Decision Record

## Purpose

This document preserves the historical Regular Owner Account designation and replacement options and records their final resolution. Final normative requirements are in Master Decisions §15.12; this proposal does not authorize application implementation. The existing Main Portal Owner recovery mechanism remains console-only and installation-bound.

## Existing invariants that remain approved

- Legal ownership is represented by `ownership_links` and `ownership_holders`; an account designation never changes legal ownership. Legal Ownership and designated administrative User Accounts are independent: a designated account holder need not be a legal Owner, and a legal Owner need not have a User Account.
- Current implementation evidence: `business_owner_accounts` binds an existing account to an existing ownership link. The Ownership Link prerequisite is not compliant with the final Group 02/03 architecture and must not be treated as approved account eligibility.
- `BusinessOwnerAccounts::bind` is the current interactive console implementation. It requires exact business/ownership/account identifiers, rejects ambiguous identities, rejects Main Portal Owner reuse, requires an existing recoverable account, requires explicit replacement proof, and audits the change. Its legal Ownership Link dependency is an implementation discrepancy tracked under AUTH-07/AUTH-27.
- Account ownership does not itself create a permission or scope.
- A designated Owner may be suspended when compromised.
- Irreversible termination of a designated Owner is blocked until replacement.
- Main Portal Owner recovery remains exclusively through the existing VPS/console path in `PortalOwnerRecovery`.
- Credential recovery, lifecycle restoration, emergency restriction, Direct Deny, scope, and session/token invalidation remain separate authorities and mechanisms.

## Decision matrix

| Entity level | Operation | Existing approved authority | Current implementation | Missing jurisdiction/decision | Privilege and lockout risk | Recommendation | Post-decision implementation/verification |
|---|---|---|---|---|---|---|---|
| Main Portal | Designate/replacement of installation Owner | Installation-bound console recovery/installation ownership only | Initial Owner is created by installation flow; later recovery is `PortalOwnerRecovery`; no ordinary web designation | None for recovery; ordinary replacement outside the approved console recovery rule must not be inferred | Web designation could create platform-wide authority or orphan the installation | Preserve console-only path; any broader designation requires explicit decision | If expanded, add an installation-bound console operation, transaction/lock proof, audit, session invalidation and protected tests |
| Organization | Designate first administrative Owner Account | Current `accounts:bind-business-owner` console command and `BusinessOwnerAccounts::bind` require an existing legal Ownership Link; this is legacy implementation evidence | Current exact account, association, state, identity and ownership-link checks are implemented only for that legacy behavior; not verification of approved Ownership-independent eligibility | **Resolved by Group 05:** Main Portal central authority plus exclusive local replacement by the current designated account for its own Organization | Local manager could self-promote or bypass approved governance; current Ownership Link prerequisite conflicts with Group 03 independence | Reconcile implementation to §15.12; do not treat the legacy console operation as final jurisdiction | Implement and verify central authority, exclusive local replacement, replacement proof, lockout invariant, concurrency, sessions, recovery and audit |
| Organization | Replace designated Owner Account | Existing command supports `--replace` with exact previous account code | Implemented through `BusinessOwnerAccounts::bind`; replacement is atomic and audited | Whether Organization Owner, parent, Main Portal, or independent recovery authority may initiate | Self-replacement, unauthorized takeover, or simultaneous replacement race | Require explicit governing authority; recommended default is parent/Main Portal-controlled operation, not local Owner self-service | Add approved route/permission only after decision; test concurrent replacement, old-owner loss, sessions, recovery and audit |
| Organization | Remove Owner Account without replacement | Existing lifecycle blocks termination of designated Owner; suspension remains allowed | `AccountLifecycle::restrict` rejects termination while bound; suspension permitted | Whether unbinding without replacement is ever allowed | Unbinding can destroy the last recovery path | Reject removal without replacement; permit suspension only for compromise | Verify all account, role, deny, scope and recovery paths preserve one viable replacement or parent recovery path |
| Organization | Owner credential recovery | Existing hierarchical recovery rules and configured recovery policy | `AccountRecoveryAccess::requireTarget` protects Owner targets from delegated/local authority; parent/Main Portal path remains | Exact governing jurisdiction for non-Main Portal Owner replacement/recovery is unresolved | A compromised Owner could recover itself or a local manager could recover the Owner | Preserve current parent/Main Portal and explicit owner rules; no delegated recovery of legal Owner | After decision, test every lifecycle/recovery actor and pending-recovery exclusion |
| Sub-Portal | Bind first Owner Account | Existing console maintenance operation | `BusinessOwnerAccounts::bind` verifies provider account and ownership link | Exact provider-vs-Main Portal jurisdiction for designation | Provider self-promotion could create provider-wide authority | Require explicit provider owner-governance decision; keep console-only meanwhile | Add only approved provider-scoped authority and independent verification |
| Sub-Portal | Replace designated Owner Account | Existing `--replace` command | Atomic exact replacement and audit | Whether provider Owner or Main Portal controls replacement | Provider Owner could replace itself or remove the last administrator | Recommended: Main Portal or explicitly approved provider governance, never implicit ownership permission | Test replacement race, old sessions, recovery authority, termination guard and audit |
| Sub-Portal | Remove/terminate Owner Account | Existing termination guard | Designated Owner cannot be terminated before replacement; suspension allowed | No unresolved safety rule; authority jurisdiction for replacement remains open | Unrecoverable provider administration | Keep termination guard | Runtime test with replacement and failed replacement |
| Sub-Portal | Owner credential recovery | Provider recovery authority exists for protected Owner target | `AccountRecoveryAccess` allows provider recovery only when actor has `provider.organizations.recover_owner`; delegated/local paths reject Owner | Whether this permission is sufficient for designation/replacement is not approved | Broad provider recovery can compromise legal Owner account | Keep recovery permission separate from designation/replacement; do not conflate them | Verify cross-provider and ownership-link isolation |
| Distributor / Shop | Designate a system Owner Account | No approved Owner Account designation requirement identified | No `business_owner_accounts` designation for these kinds; ownership is persisted through shared ownership links | Whether these entities require an independent Owner Account concept | Inventing one would create a new business concept and authority path | Do not add Owner Account designation without a new approved decision | If required, define legal ownership, recovery, replacement, lockout and permission semantics first |

## Options for the unresolved jurisdiction

### Option 1 — Main Portal-controlled designation and replacement (recommended)

The installed Main Portal or an explicitly authorized Main Portal console operator performs designation/replacement for Organization and Sub-Portal entities. Local Owner status remains a recovery fact, not a permission. This minimizes privilege escalation and preserves an independent parent recovery path.

### Option 2 — Parent/provider-controlled designation with independent review

The governing parent or provider may designate/replace a child Owner using a new operation-specific permission and configured independent approval. This provides delegated administration but requires a new jurisdiction contract, reviewer eligibility, lockout proof, and extensive regression coverage.

### Option 3 — Local Owner-controlled replacement

The current designated Owner may replace itself or another Owner. This is the highest-risk option: a compromised Owner could transfer recovery control, and a mistaken action could remove the last administrative path. It is not recommended without explicit safeguards and approval.

## Final Group 05 resolution

The Project Owner approved **Central Main Portal Authority + Exclusive Local Designated Owner Authority + Strict Cross-entity Isolation**. Main Portal retains central designation and replacement authority for all Sub-Portals and Organizations. The current Designated Provider Administrative Account may replace its own Sub-Portal designation; the current Designated Customer Administrative Account may replace its own Organization designation. This special local authority is entity-bound, cannot be obtained merely through an ordinary Role or Permission, and cannot be delegated. No Sub-Portal may designate a Customer Organization or another Sub-Portal; no Organization may designate another Organization or a Sub-Portal; Service Provider relationships, legal Ownership, configuration, and ordinary delegation do not create these rights. Applicable configured approval remains separate where configured, without a universal approval floor. Replacement is one-for-one, atomic, concurrency-safe, and cannot leave a required designation empty.

The options in §§4–5 are historical alternatives and are superseded as active choices by this resolution. Existing console/source behavior remains implementation evidence requiring reconciliation to the final model.

## Historical decision request (superseded)

Historical request superseded by the Final Group 05 resolution above. Distributor and Shop do not receive a new Owner Account concept or Account Context.

Until implementation is reconciled to the final Group 05 resolution, the current safe implementation remains: interactive console-only binding, exact replacement proof, no self-service designation, no Owner termination without replacement, and preserved Main Portal console recovery.

---

## Recovery reconciliation (authorized documentation update)

This proposal is retained for provenance. The architectural decision recovery pass and final Group 05 decision establish that the matrix below is historical evidence; it is not an active normative authority source:

| DEC-1 question | Authoritative answer (existing approved decision) | Classification |
|---|---|---|
| Legal Ownership vs System Owner Account vs User account | Master Decisions §3.8 "An owner… is not the same thing as a User account"; §3.8.1 "Owner ID is not a login credential or User ID"; §4.3 "Ownership is independent of authority"; §20.5 worked example | PREVIOUSLY APPROVED — EXPLICIT |
| Distributor/Shop ownership | Master Decisions §3.9, §3.10, §3.12, and §20.1–20.3: each Distributor and Shop has an independent Owner ID Set; structural membership does not determine or inherit Ownership | PREVIOUSLY APPROVED — EXPLICIT |
| Independent Owner-Account concept for Distributor/Shop | No such designation concept exists in the approved structure; ownership is via Ownership Links against the Organization Owner-ID set | RESOLVED BY EXISTING APPROVED ARCHITECTURE |
| Historical hierarchical recovery wording | Superseded by Master Decisions §15.12.5; “Organization Owner”/“Sub-Portal Owner” is retained only as historical terminology and does not establish legal-Owner or provider-to-customer recovery authority | HISTORICAL — FINAL AUTHORITY IS §15.12.5 |
| Main Portal Owner recovery mechanism | §15.9: "exclusively through an internal command executed from the authorized VPS console. No web, REST, desktop/mobile recovery route… is permitted for that account." | PREVIOUSLY APPROVED — EXPLICIT |
| Lockout protection / viable recovery path | §15.9 "Preserve a viable administrative/recovery path without requiring a compromised account to remain active."; §15.10 termination effects; D3 emergency restriction/restoration | PREVIOUSLY APPROVED — EXPLICIT |
| Identity-verification attestation | §15.9: "The application must not impose or track an identity-verification method, documents, workflow, verification status or attestation." | PREVIOUSLY APPROVED — EXPLICIT |

### Remaining implementation reconciliation (not a conceptual decision)

**Console Owner-Account designation/replacement operator.** §15.9 fixes the *recovery* authority by role-relationship and constrains Main Portal Owner recovery to the VPS console. It does **not** explicitly name the operating actor permitted to run the already-approved interactive `business_owner_accounts` bind/replace command outside maintenance, nor does it establish that console-only handling applies to designation/replacement of every other Owner Account. This is now an implementation reconciliation item against the final Group 05 jurisdiction, not an unresolved product decision.

The historical parent/provider-delegated and unrestricted local self-service options are superseded by the final Group 05 jurisdiction and are not active alternatives. Until the operator is established, the existing safe implementation is preserved unchanged. No Owner-Account concept is introduced for Distributor or Shop.
