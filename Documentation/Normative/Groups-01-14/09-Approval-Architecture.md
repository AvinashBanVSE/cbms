# CBMS — Group 09: Approval Architecture

**Status:** Partial reconstructed approved semantic baseline; full original numbered corpus and lifecycle matrix not certified.  
**Scope:** Formal Group-wise Concept Review beginning 2 December 2026.  
**Authority:** Recovered decision memory, including supplemental Decision 09.08-A.

**Handoff status (5 December 2026):** Approved concepts are represented to the extent supported by the source-coverage statement in this file. For the status and limits of this 15-document review package, see [Group 14 — Documentary handoff boundary](14-Development-Standards-and-Final-Acceptance.md#documentary-handoff-boundary). This reference does not replace the existing repository SSOT or authorize new concepts or application development.

## 1. Independent configurable Approval

- Approval is an independent workflow, not a Permission, Scope, role, identity, entitlement, clearance or override of the central authorization decision.
- Approval policy is configurable within approved governance. Do not impose a universal mandatory approval floor merely because a permission is Sensitive or an operation belongs to a category.
- If no applicable approval requirement exists, no artificial Approval Request is created. The operation must still satisfy all applicable authorization, integrity and business rules.
- Apply only the actually applicable approval requirements and the independently approved reviewer model. An approved request does not guarantee that execution remains authorized.

## 2. Reviewer authority and frozen requirements

- Bind the approval request to its exact operation, target, context, applicable requirements and eligible reviewer set as required by the approved frozen-requirement model.
- Reviewer candidates are frozen according to the approved policy; current authority must still be checked when acting. Do not expand the eligible set through an unrelated role or scope change or create self/beneficiary escalation.
- Do not substitute the initiator's or beneficiary's authority for independent reviewer authority. Preserve approved reviewer segregation constraints.
- A relevant change that invalidates the frozen applicable requirements or authority prevents execution under obsolete authorization. An unrelated change must not automatically invalidate an otherwise eligible request.
- At actual execution revalidate exact target, eligibility, current actor/reviewer authority as applicable, Permission, Scope, Deny, record binding, applicable policy and business/transaction constraints. Approval alone cannot bypass any of these.

## 3. Decision 09.08-A — Uncertain execution outcome

The recovered supplementary approval concerns execution uncertainty and reconciliation, not a new lifecycle State.

- An uncertain external outcome must remain distinguished from a definitive success or definitive failure. Do not invent a new state or record false success/failure merely because confirmation is delayed.
- Do not retry blindly, submit a duplicate execution, or create a new equivalent request while the original execution remains uncertain.
- At an applicable cutoff, unresolved external outcomes enter reconciliation-only handling. Do not authorize a new business execution merely because the deadline passed.
- Where authoritative evidence proves eligible success occurred before cutoff, reconcile the actual completion with its correct event timing, even if the confirmation arrives later.
- Where authoritative evidence proves no success, follow the first applicable valid terminal outcome; do not fabricate prior completion.
- A same-idempotency retry is permissible only under the independently approved eligibility and safety conditions, never as an unrestricted new execution.
- An unauthorized mutation is an incident requiring the appropriate governed response, not permission to falsify state or perform an unapproved compensating rollback.
- Preserve actual evidence, event times, audit, reconciliation and idempotency; protect against duplicate effects and concurrent execution.

## 4. Cross-group integration

Group 01 Mapping operations still require applicable approval but do not acquire universal approval merely by being Mappings. Group 06 Permission Category is separate from applicable approval. Group 07 Scope/Delegation and Group 08 Deny/record binding remain independent. Group 10 Clearance is not supplied by approval. Group 11 commercial operations apply the same exact-target authorization, frozen applicable approval and uncertain-outcome safeguards; payment confirmation is not a substitute for approval or current authorization.

## 5. Acceptance focus

Verify correct determination of whether approval is needed, valid frozen requirements and reviewer eligibility, independent authorization at execution, no unrelated invalidation, rejection of obsolete or ineligible execution, segregation, uncertain-outcome reconciliation and duplicate prevention. Documentary approval does not establish runtime acceptance.

### Secure error disclosure — applicable common contract

Approval submission, review, withdrawal and execution failures shall not disclose inaccessible request existence, reviewer identities, policy conditions, decision history or protected source records. Authorized reviewers may receive permitted information within their current authority. Do not present an uncertain execution result as a definitive failure, success or safe retry; preserve approved reconciliation controls. Apply [Group 14 — Secure Error Disclosure Contract](14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) and [Group 10 — error disclosure boundary](10-Sensitive-Data-Classification-and-Protection.md#error-disclosure-boundary). Verification is included in the applicable operation acceptance evidence; no new lifecycle, permission or business rule is created.


### Backend architecture integration

Approvals owns approval policy, request, decision and execution governance, not the source domain mutation. Execute via the authoritative operation contract with current independent authority, eligibility and operation-specific consistency checks. Do not directly update another domain’s records or infer a successful/failed outcome from an uncertain response. Preserve approved reviewer and approval rules. Apply [Group 14 — Approved Backend Architecture Contract](14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) (including applicable BA.R and BA.S references). This is an implementation boundary, not a new business rule, lifecycle or permission.

### Domain and White Label integration

Eligible Domain and White Label operations use the existing Common Operation Integration Contract, reviewer authority binding and configured approval policies. An approval cannot override ownership proof, routing/TLS, current entitlement, security fence, unique reservation or central authorization. See [Domain and White Label Governance, §§4,6,7](../Master/CBMS-Domain-and-White-Label-Governance.md).


---
**Source coverage note:** The recovered decision memory establishes independent configurable approval, frozen reviewer candidates/current authority, no self/beneficiary escalation, execution revalidation and the detailed semantics of 09.08-A. The full original decision list, exact lifecycle states and transitions, reviewer configuration/combination rules, timeout and replacement policies, and all acceptance cases are not independently retrieved. No earlier discussion or repository rule is used to fill those gaps.
