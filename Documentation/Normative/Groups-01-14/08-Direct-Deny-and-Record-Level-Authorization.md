# CBMS — Group 08: Direct Deny and Record-level Authorization

**Status:** Current normative requirements. Apply with the authoritative Master and complete applicable requirement and scenario coverage before implementation.

**Authoritative reference:** [Master §8.10–8.16](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#810-restriction-governance-boundaries-0801-a) — Exact Direct Deny and Deny Exception selectors, lifecycle states/transitions, operation and restoration matrices, and Mapping, Support and Session record-binding families.


**Approved initial administrative authority cross-impact.** Apply [Master §15.13](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1513-initial-administrative-authority-default-administrative-roles-and-business-entity-provisioning-governance-approved): Direct Deny cannot restrict the sole protected Super Administrator; reject creation or mutation intended to impose it on that protected authority. The root may manage eligible restrictions through registered exact-target operations. Ordinary users retain Deny precedence, independent exception and binding rules. Exact target validation and stable business/security invariants apply even to the protected Owner.

## 1. Direct Deny

- Direct Deny is an independent restriction evaluated by the centralized authorization system. It is not a grant, a Role, a Scope expansion or a substitute for Approval.
- Each restriction has a stable independent identity and exact bounded applicability. Apply the applicable target, resource/action and authorization boundaries; do not rely on broad ambiguous matching.
- A positive Permission, Delegation, Mapping, Ownership, Provider relationship or commercial Entitlement cannot bypass an applicable Direct Deny.
- Management of restrictions must be governed by the approved authority and context boundary, not arbitrary creator possession. Preserve independent audit and history.

## 2. Deny Exception

- Deny Exception is an independently governed, narrower exception to the specific applicable parent Deny. It is not a positive authority grant.
- The exception cannot authorize an operation that would otherwise lack an eligible Permission, Scope or independent approval. It must remain within the applicable Deny and the permitted exception boundary.
- Do not apply an exception to an unrelated restriction or use it to disable wider security/data isolation constraints.
- Terminal parent Deny outcomes terminate the dependent exception as required by the approved parent/child lifecycle rule; a later restriction or restoration must not revive the old exception automatically.
- Preserve identity, reason, applicable authority and history. Evaluate current eligibility and validity at actual use.

## 3. Lifecycle inventories

Direct Deny states: Scheduled, Active, Expired, Revoked, Terminated. The approved aggregate is five states and seven non-self transitions.

Deny Exception states: Scheduled, Active, Suspended, Expired, Revoked, Terminated; exactly 14 non-self transitions. Apply the complete [Master §8.14](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#814-direct-deny-lifecycle-0803) and [§8.15](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#815-deny-exception-lifecycle-0804) state/operation and restoration matrices.

## 4. Record-level authorization (08.05)

- Distinguish Operation Authorization, universal Mandatory Target Validation and Selective Independent Record Binding (Master §8.16). Record-level binding is a development-controlled, server-owned exact-target authorization boundary for explicitly registered applicable families, not a universal extra record-specific grant mechanism. Every applicable record operation validates the authoritative target, context, relationship, jurisdiction and eligibility even when Independent Record Binding is not applicable.
- Independent record binding is restricted to **Distributor–Shop Mapping**, [Support](../Group-15/15-Support-Service-Desk-and-Ticket-Management.md) and [Session](04-Authentication-and-Security.md#8-decision-0408--central-session-and-token-management-0408-a). Apply each canonical operation/parent-child target contract, including exact account/session and full affected scope for Session. No generic independent binding, record-specific positive-grant architecture or expansion of other families by inference. Preserve all Mapping-specific rules.
- Resolve the exact participating entities, target record and applicable operation using trusted server-side context. The applicable independent role/permission, scope, delegation, deny and approval checks remain mandatory.
- Record binding must not be replaced by caller-supplied arbitrary record claims, broad tenant scope alone, or a commercial entitlement check.

### Direct Deny, Exception and target-binding acceptance

Use the canonical Master §§8.10–8.16 matrices; do not duplicate or derive a new state graph. Direct Deny has seven allowed transitions and no suspension; Exception has fourteen transitions with independently governed suspension and Resume. These checks specialize the current restriction governance and record-target contracts.

| Logical operation | Acceptance boundary |
|---|---|
| Create / manage Direct Deny | Exact Subject User, Permission, governing entity/context and target; positive grant need not exist; current Restriction Management Authority required; no provider/customer or creator-derived authority |
| Modify Direct Deny | Nonterminal and versioned; evaluate target/validity reduction as potential access expansion; Active cannot return to Scheduled; immutable governing identity changes require new Deny; preserve other matching Denies |
| Resolve entity target | Self, Selected, fixed Snapshot or separately authorized Dynamic for Deny only; registered fixed anchor and supported predicates; no implied structural children, new Permission definitions or unauthorized relationships |
| Create / modify Exception | Exactly one eligible Parent, narrower fixed/selected permitted target; no Dynamic Exception; aggregate coverage cannot fully neutralize Parent; independent Exception Management Authority and applicable impact/approval |
| Effective authorization | Every matching unwaived Deny applies to direct, Role and Operational sources; Exception affects only its Parent; require independently complete positive authority and all guards |
| Start, expiry, revoke or dependency termination | Exact applicable graph, automatic effective-time boundaries; no subject self-relinquishment of own Deny; no terminal revival or reuse |
| Exception suspend / Resume / Restoration Review | Apply Master §8.15 cause-specific conditions; no carve-out without active applicable Parent; no automatic Resume, duration expansion or stale review clearance |
| Parent terminal or changed applicability | Related nonterminal Exceptions terminate at Parent terminal; preserve existing terminal outcomes; narrower coverage and expiry remain independent; no automatic expansion or transfer |
| Account/role/scope/provider change | Entity-governed restrictions remain independent; temporary loss does not remove Deny; permanent Subject termination ends related nonterminal records; no migration rewrite of Customer-owned restrictions |
| Mandatory Target Validation | Every applicable operation resolves exact server-owned target, context and relationship; no caller-supplied substitution or assumption that absence of independent binding permits invalid target |
| Selective Independent Record Binding | Only registered Mapping, Support and Session families and their actual eligible operations; initiation without existing record uses its applicable operation/target contract; reject unrelated ID, wrong parent/child, full-affected-scope failure or foreign context |
| Read, list, report and history | Authorized safe target projection and concealed existence; no inferred access from restriction creator or protected record identifier |

Verify every canonical transition and operation cell, independent actor/context and version, exact expiry, concurrent parent/exception and grant/restriction changes, affected-only restoration, valid audit and safe output. Explicitly test two overlapping Denies where an Exception to one does not waive the other.

## 5. Cross-group boundaries and acceptance

Group 01 Mapping remains a relationship rather than an authority grant. Group 07 Delegation cannot bypass Deny; a Deny Exception does not create a positive grant. Group 09 Approval does not override restriction or record-target validation. Group 10 field protection and Group 11 entitlements remain independent. Verify exact record targeting, cross-entity isolation, parent/exception validity, no terminal revival and current effective authorization, including alternate paths. Runtime acceptance is not established here.

### Secure error disclosure — applicable common contract

A denied record operation must not disclose whether an inaccessible record exists, which Direct Deny, exception, scope, clearance or rule caused the denial, or who applied it, unless the recipient has independent authority to see the exact information. Use the approved concealed-existence response semantics in Group 14, including equivalent externally observable responses for inaccessible and nonexistent resources where required. Preserve exact record binding, Direct Deny priority and independent approval/clearance checks; do not weaken authorization to normalize errors. Apply [Group 14 — Secure Error Disclosure Contract](14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) and [Group 10 — error disclosure boundary](10-Sensitive-Data-Classification-and-Protection.md#error-disclosure-boundary). Verification is included in the applicable operation acceptance evidence; no new lifecycle, permission or business rule is created.


### Backend architecture integration

Authorization retains Direct Deny and record-level enforcement in the central decision model. Apply current authorization to every relevant entry point, query, count, report and mutation; controlled data access and applicable concurrency protection prevent stale or substituted restrictions. RLS, middleware and public module contracts are not alternative authority sources. Preserve the approved record-level binding contract under Master §8.16 and all approved deny/exception semantics. Apply [Group 14 — Approved Backend Architecture Contract](14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) (including applicable BA.R and BA.S references). This is an implementation boundary, not a new business rule, lifecycle or permission.

### Domain and White Label integration

Hostname and brand operations retain central Direct Deny and mandatory exact-target validation. This does not register Domain/Brand as an additional Independent Record Binding family. A client-supplied entity ID, host or branding reference cannot override the server-resolved context or an applicable denial. See [Domain and White Label Governance, §§5,7](../Master/CBMS-Domain-and-White-Label-Governance.md).


---
**Implementation entry requirement:** Use the Master §8.10–8.16 matrices and D1–D2; complete operation and scenario traceability. Resolve any mandatory gap not defined in the current corpus before the affected package starts. No implementation acceptance is implied.
