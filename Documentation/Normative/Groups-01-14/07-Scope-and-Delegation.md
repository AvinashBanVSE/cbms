# CBMS — Group 07: Scope and Delegation

**Status:** Partial reconstructed approved semantic baseline; original decision texts and complete matrices not certified.  
**Scope:** Formal Group-wise Concept Review beginning 2 December 2026.  
**Authority:** Recovered formal-review decision memory.

**Handoff status (5 December 2026):** Approved concepts are represented to the extent supported by the source-coverage statement in this file. For the status and limits of this 15-document review package, see [Group 14 — Documentary handoff boundary](14-Development-Standards-and-Final-Acceptance.md#documentary-handoff-boundary). This reference does not replace the existing repository SSOT or authorize new concepts or application development.

## 1. Independent Scope model

- Scope determines the applicable authorized boundary, not which executable operations are granted. Separate structural/entity hierarchy from the User's assigned authority scope and independently applicable business available authority scope.
- A Permission alone does not provide authority over every record, entity or business context. Scope alone does not grant a Permission.
- Scope is not inherited from Legal Ownership, Distributor–Shop Mapping, the Provider relationship or a commercial subscription. Those concepts cannot be used to expand scope by implication.
- Recovered selector modes include Self, Selected, Snapshot and Dynamic. Self is restricted to its defined self boundary; Selected covers explicitly selected eligible targets; Snapshot represents the captured eligible set; Dynamic follows its expressly governed current eligibility. A fixed/snapshot set must not automatically expand through later eligible objects. Dynamic must be explicitly authorized and bounded.
- All effective authorization must be re-evaluated against applicable current authority, context, target integrity and independent restrictions.

## 2. Delegation

- Delegation is an independently governed transfer of limited exercisable authority, not ownership, structural membership, a new account context or a new role grant.
- The development-controlled definition determines which authority can be delegated; default is not delegable unless explicitly eligible.
- Delegated authority must stay within the source authority ceiling, applicable scope, supported permissions, validity and duration. It cannot exceed current eligible authority or create an authority that the delegator does not possess.
- No re-delegation. A recipient cannot use delegated authority as a new source for onward delegation.
- Apply the approved freeze/assignment governance of Group 06 independently. Direct Deny, record-level restrictions, Approval and data protection continue to apply.
- Scope/delegation operations are server-authoritative, auditable, time-bound where applicable and subject to current eligibility and concurrency/integrity controls.

## 3. Delegation lifecycle

The recovered approved inventory contains six states:

| State | Semantic boundary |
|---|---|
| Scheduled | Future-effective Delegation, not yet effective |
| Active | May be effective only within applicable current constraints |
| Suspended | Delegation is temporarily ineffective |
| Expired | Validity ended |
| Revoked | Revocation outcome |
| Terminated | Termination outcome |

Recovered approval memory records **14 non-self transitions**. Do not derive a transition solely from a state label or assume that a terminal grant may revive. The exact transition/operation matrix is not reproduced because the original approved transition set has not been independently recovered.

## 4. Effective authority and restoration

- Evaluate the precise eligible delegation and applicable source ceiling at the time of use; delegation does not substitute for current authorization.
- Fixed target selectors do not silently become Dynamic. Changes in eligibility do not automatically extend a fixed grant.
- Restoration must not overwrite a subsequent independent state or broaden the original grant. Preserve applicable history and audit. Any independent account restriction remains effective.
- Business relationships, subscription changes and restoration of an unrelated object do not automatically restore delegated authority.

## 5. Acceptance focus

Check selector semantics, no automatic authority expansion, source ceiling, independent duration, no re-delegation, freeze restrictions, exact context, current authorization, terminal behavior and applicable denial/clearance rules on every access path. Implementation and runtime verification remain separate.

### Secure error disclosure — applicable common contract

Scope and Delegation selector, assignment, expiry, restoration and revocation errors shall not expose inaccessible targets, parent/child relationships, delegated permissions, source grants, limits or restriction causes. Provide necessary safe guidance only to a properly authorized actor; keep effective authority, delegation ceilings and no-redelegation intact. Apply [Group 14 — Secure Error Disclosure Contract](14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) and [Group 10 — error disclosure boundary](10-Sensitive-Data-Classification-and-Protection.md#error-disclosure-boundary). Verification is included in the applicable operation acceptance evidence; no new lifecycle, permission or business rule is created.


### Backend architecture integration

Scope and Delegation retain independent logical boundaries within Authorization. Resolve applicable scope and delegation facts from authoritative current sources; do not treat caller-provided targets, grants or cached facts as independent authority. Use approved consistency ordering, public contracts and actual concurrency verification for grant changes and protected mutations. No change to delegation eligibility, lifecycle or redelegation rules. Apply [Group 14 — Approved Backend Architecture Contract](14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) (including applicable BA.R and BA.S references). This is an implementation boundary, not a new business rule, lifecycle or permission.

### Domain and White Label integration

Hostname entry boundaries may narrow but cannot enlarge current Authority Scope. A Service Provider relationship or verified hostname does not confer customer-domain write or delegation authority. Register exact eligible operations; no automatic delegation or redelegation. See [Domain and White Label Governance, §§5,7](../Master/CBMS-Domain-and-White-Label-Governance.md).


---
**Source coverage note:** Six Delegation states, 14 transitions as an aggregate, the selector families, explicit delegation eligibility, authority ceiling and no re-delegation are recovered. The exact original decision inventory, selector eligibility/authority matrices, time defaults, all lifecycle transitions, operation and restoration preconditions and acceptance cases are not established from the original approval sources. This document intentionally does not invent the missing transition matrix or claim complete Group 07 coverage.
