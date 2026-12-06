# CBMS — Group 08: Direct Deny and Record-level Authorization

**Status:** Partial reconstructed approved semantic baseline; complete original approved rule inventory not certified.  
**Scope:** Formal Group-wise Concept Review beginning 2 December 2026.  
**Authority:** Recovered decision memory.

**Handoff status (5 December 2026):** Approved concepts are represented to the extent supported by the source-coverage statement in this file. For the status and limits of this 15-document review package, see [Group 14 — Documentary handoff boundary](14-Development-Standards-and-Final-Acceptance.md#documentary-handoff-boundary). This reference does not replace the existing repository SSOT or authorize new concepts or application development.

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

Recovered Direct Deny states: Scheduled, Active, Expired, Revoked, Terminated. The approved aggregate is five states and seven non-self transitions.

Recovered Deny Exception aggregate: six states and fourteen non-self transitions. The complete exact state names and transition sets could not be independently recovered from the original discussions. Do not infer them from the Direct Deny or Delegation model; those lifecycles are independently defined.

## 4. Record-level authorization — AUTH-11

- Record-level binding is a server-owned exact-target authorization boundary, independent of generic entity/resource authorization.
- The recovered formal decision approved **Distributor–Shop Mapping** as the applicable record-binding family among the 22 reviewed resource families. Do not expand the approved record-binding list by inference from similar operations or present arbitrary resource families as approved.
- Resolve the exact participating entities, target record and applicable operation using trusted server-side context. The applicable independent role/permission, scope, delegation, deny and approval checks remain mandatory.
- Record binding must not be replaced by caller-supplied arbitrary record claims, broad tenant scope alone, or a commercial entitlement check.

## 5. Cross-group boundaries and acceptance

Group 01 Mapping remains a relationship rather than an authority grant. Group 07 Delegation cannot bypass Deny; a Deny Exception does not create a positive grant. Group 09 Approval does not override restriction or record-target validation. Group 10 field protection and Group 11 entitlements remain independent. Verify exact record targeting, cross-entity isolation, parent/exception validity, no terminal revival and current effective authorization, including alternate paths. Runtime acceptance is not established here.

### Secure error disclosure — applicable common contract

A denied record operation must not disclose whether an inaccessible record exists, which Direct Deny, exception, scope, clearance or rule caused the denial, or who applied it, unless the recipient has independent authority to see the exact information. Use the approved concealed-existence response semantics in Group 14, including equivalent externally observable responses for inaccessible and nonexistent resources where required. Preserve exact record binding, Direct Deny priority and independent approval/clearance checks; do not weaken authorization to normalize errors. Apply [Group 14 — Secure Error Disclosure Contract](14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) and [Group 10 — error disclosure boundary](10-Sensitive-Data-Classification-and-Protection.md#error-disclosure-boundary). Verification is included in the applicable operation acceptance evidence; no new lifecycle, permission or business rule is created.


### Backend architecture integration

Authorization retains Direct Deny and record-level enforcement in the central decision model. Apply current authorization to every relevant entry point, query, count, report and mutation; controlled data access and applicable concurrency protection prevent stale or substituted restrictions. RLS, middleware and public module contracts are not alternative authority sources. Preserve AUTH-11 and all approved deny/exception semantics. Apply [Group 14 — Approved Backend Architecture Contract](14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) (including applicable BA.R and BA.S references). This is an implementation boundary, not a new business rule, lifecycle or permission.

### Domain and White Label integration

Hostname and brand operations retain central Direct Deny and exact record-level target binding. A client-supplied entity ID, host or branding reference cannot override the server-resolved context or an applicable denial. See [Domain and White Label Governance, §§5,7](../Master/CBMS-Domain-and-White-Label-Governance.md).


---
**Source coverage note:** The recovered memory supplies the Direct Deny state inventory, aggregate transition counts, exception narrowness and parent terminal behavior, and the AUTH-11 Mapping-only decision. The complete Direct Deny and Exception operation/transition matrices, selectors, authority hierarchy, exact exception restoration rules and original numbered approvals were not recovered. This is a partial baseline, not a certified complete decision register.
