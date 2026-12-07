# CBMS — Group 09: Approval Architecture

**Status:** Current normative requirements. Apply with the authoritative Master and complete applicable requirement and scenario coverage before implementation.

**Authoritative reference:** [Master §11.6–11.15](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#116-final-approval-architecture-and-customer-autonomy-0901) — Policy precedence, reviewer authority, request/policy lifecycle, operation binding and uncertainty reconciliation.


**Approved initial administrative authority cross-impact.** Apply [Master §15.13](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1513-initial-administrative-authority-default-administrative-roles-and-business-entity-provisioning-governance-approved): protected Super Administrator executes its own eligible operations without configured human approval, using audited explicit authority; never manufacture a vote, impersonate reviewer, rewrite request history or bypass uncertainty. Ordinary actors and provisioning participants retain configured approval. No new compulsory approval floor.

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

The supplementary approval concerns execution uncertainty and reconciliation, not a new lifecycle State.

- Any uncertain Business Mutation or execution outcome, internal or external, must remain distinguished from definitive success or definitive failure (Master §11.13-A). Do not invent a new state or record false success/failure merely because confirmation is delayed.
- Do not retry blindly, submit a duplicate execution, or create a new equivalent request while the original execution remains uncertain.
- At an applicable cutoff, unresolved outcomes remain in reconciliation-only handling; expiry, invalidation/authority loss and authorized withdrawal block further execution immediately. Do not authorize a new business execution merely because the deadline passed.
- Where authoritative evidence proves eligible success occurred before cutoff, reconcile the actual completion with its correct event timing, even if the confirmation arrives later.
- Where authoritative evidence proves no success, follow the first applicable valid terminal outcome; do not fabricate prior completion.
- A controlled retry bound to the original Request, Frozen Payload, Operation Identity and Idempotency Contract is permissible only after authoritative evidence establishes no successful Business Mutation, no applicable terminal event exists, the original Request remains fully valid, and all independent safety and eligibility conditions pass. It is not permitted while the outcome remains uncertain.
- An unauthorized mutation is an incident requiring the appropriate governed response, not permission to falsify state or perform an unapproved compensating rollback.
- Preserve actual evidence, event times, audit, reconciliation and idempotency; protect against duplicate effects and concurrent execution.

### Detailed policy and request acceptance

Apply the existing Master §§11.7–11.15 contracts; the following cases clarify the current acceptance boundaries and do not register new review models.

| Operation or decision | Required result |
|---|---|
| Resolve policy | User-specific → composed Role policies → Local Business Default → Authorized Inherited Default; explicit No Approval differs from absence; source precedence before target specificity; invalid/ambiguous fails closed |
| Compose Role requirements | All independent applicable requirements pass; a No Approval Role cannot cancel another Role's requirement; no merged reviewer pools or reduced quorum |
| Register approval-capable operation | Common Operation Integration Contract and operation-specific Reviewer Authority Binding; no generic writer or separate resolver; no approval automatically imposed by registration |
| Configure conditions and policy | Registered typed parameters and server-owned values; missing/ambiguous required values fail closed; no arbitrary executable condition; proposed policy cannot authorize its own mutation |
| Create request | Applicable approval required, exact operation/target/payload, current authority, frozen applicable requirements and feasible stages/candidates; no request for an eligible No Approval operation |
| Review | Exact current eligible individual, one decision per stage, current stage only, no requester or affected beneficiary self-review; duplicate votes, premature stage and unregistered reviewer denied |
| Recorded reviewer loses eligibility | Preserve historical decision, invalidate affected request; do not replace or recalculate recorded approval merely to reach numerical quorum |
| Unvoted candidate loses eligibility | Exclude from existing frozen pool; continue only if all remaining requirements and quorum feasible, otherwise invalidate; no automatic restoration or new Role member substitution |
| Reject or reach quorum | Rejection ends pending request; no response is no vote; quorum completion yields Approved, not Completed; every independent policy stage passes |
| Withdraw, expire or invalidate | Apply exact nonterminal graph, effective time, evidence and §11.13-A cutoff; uncertainty blocks new execution, not fabricated terminal result |
| Execute or reconcile | Approved only for new execution after final revalidation; exact idempotent operation; authoritative completion evidence; no blind retry, new equivalent request or unapproved compensation |
| Policy/request history and retirement | Apply every Master §11.12–11.13 operation and transition cell; terminal Request never revived; archived Policy may be copied to a new eligible identity under the canonical contract; no ordinary hard delete |
| Emergency restriction / Post-event Review | Authorized immediate restriction remains independent; configured review records outcome, never repeats or reverses committed effect automatically |

Verify legitimate unrelated changes do not invalidate otherwise eligible requests; relevant frozen requirements and live authority changes do. Cover both current eligibility and actor substitution, concurrent review/quorum/rejection, execution/cutoff races, rollback and uncertainty, authorized safe history and independent security controls.

## 4. Cross-group integration

Group 01 Mapping operations still require applicable approval but do not acquire universal approval merely by being Mappings. Group 06 Permission Category is separate from applicable approval. Group 07 Scope/Delegation and Group 08 Deny/record binding remain independent. Group 10 Clearance is not supplied by approval. Group 11 commercial operations apply the same exact-target authorization, frozen applicable approval and uncertain-outcome safeguards; payment confirmation is not a substitute for approval or current authorization.

## 5. Acceptance focus

Apply the canonical Master §11.7–11.15 operation/lifecycle matrices and the following required cross-checks; these are derived from existing approved clauses rather than a new policy or numbered scenario sequence.

| Source | Acceptance boundary |
|---|---|
| §11.7–11.8 | Exact policy identity/context and four-source precedence; distinguish explicit No Approval from absence; compose independent Role requirements; reject ambiguous same-source overlap; source precedence before target specificity. |
| §11.9–11.11 | Registered typed conditions, current server-side facts, exact Common Operation Integration Contract and Reviewer Authority Binding; feasible thresholds, distinct users per stage, no self/beneficiary approval or automatic fallback. |
| §11.12 | Three Policy states, four non-self transitions, creation Active/Inactive; every operation cell and archived finality; versioned modifications retain independent current authority. |
| §11.13–11.13-A | Eight Request states and ten non-self transitions; preserve frozen payload and applicable requirements, authority at actual decision and execution, effective event order and uncertain-outcome reconciliation. |
| §11.14 | Every applicable writer and alternate path binds exact operation, target, affected assignments, reviewer context and final authoritative mutation; no unregistered generic writer or protected-core bypass. |
| §11.15 | Verify configurable approval, no universal floor, independent emergency restriction and configured Post-event Review, complete applicable integrated acceptance and evidence. |

Use GF-04A–D, affected owner packages and GF-11A–B as applicable. Actual operation, source and executed evidence bindings remain delivery obligations.


Verify correct determination of whether approval is needed, valid frozen requirements and reviewer eligibility, independent authorization at execution, no unrelated invalidation, rejection of obsolete or ineligible execution, segregation, uncertain-outcome reconciliation and duplicate prevention. Documentary approval does not establish runtime acceptance.

### Secure error disclosure — applicable common contract

Approval submission, review, withdrawal and execution failures shall not disclose inaccessible request existence, reviewer identities, policy conditions, decision history or protected source records. Authorized reviewers may receive permitted information within their current authority. Do not present an uncertain execution result as a definitive failure, success or safe retry; preserve approved reconciliation controls. Apply [Group 14 — Secure Error Disclosure Contract](14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) and [Group 10 — error disclosure boundary](10-Sensitive-Data-Classification-and-Protection.md#error-disclosure-boundary). Verification is included in the applicable operation acceptance evidence; no new lifecycle, permission or business rule is created.


### Backend architecture integration

Approvals owns approval policy, request, decision and execution governance, not the source domain mutation. Execute via the authoritative operation contract with current independent authority, eligibility and operation-specific consistency checks. Do not directly update another domain’s records or infer a successful/failed outcome from an uncertain response. Preserve approved reviewer and approval rules. Apply [Group 14 — Approved Backend Architecture Contract](14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) (including applicable BA.R and BA.S references). This is an implementation boundary, not a new business rule, lifecycle or permission.

### Domain and White Label integration

Eligible Domain and White Label operations use the existing Common Operation Integration Contract, reviewer authority binding and configured approval policies. An approval cannot override ownership proof, routing/TLS, current entitlement, security fence, unique reservation or central authorization. See [Domain and White Label Governance, §§4,6,7](../Master/CBMS-Domain-and-White-Label-Governance.md).


---
**Implementation entry requirement:** Use the Master §11.6–11.15 and D3; complete operation/timeout and scenario traceability. Resolve any mandatory gap not defined in the current corpus before the affected package starts. No implementation acceptance is implied.

## Support integration

Group 15 ticket resolution, escalation/IAR acceptance and complaint review are distinct from approval of a business operation. Apply exact registered operation/reviewer binding and currently applicable configured approval; no universal approval floor or self-review of a complaint. Diagnostic or communication mandate cannot bypass underlying authority. Apply the canonical [Group 15 Support contract](../Group-15/15-Support-Service-Desk-and-Ticket-Management.md).

## Session management integration

Session administrative revocation and policy writers use current exact operation/reviewer authority, applicable configured approval, fresh proof and affected-scope checks under Group 04. Intrinsic current logout and own-account security reduction cannot be blocked by ordinary business-role configuration. Approval cannot revive revoked sessions, expand scope or bypass security. Bulk action revalidates each target at execution. Apply [Group 04 — Central Session and Token Management](04-Authentication-and-Security.md#8-decision-0408--central-session-and-token-management-0408-a).
