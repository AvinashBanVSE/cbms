# CBMS — Group 01: Distributor–Shop Mapping and Lifecycle

**Document status:** Reconstructed approved semantic baseline; completeness against the original approval transcript is not certified.  
**Scope:** Formal Group-wise Concept Review beginning 2 December 2026, 16:33:35 IST, including the subsequently approved Decision 01.02-A.  
**Authority:** Project Owner approvals and recovered conversation memory. This is an independent review reference, not a replacement repository SSOT.

**Handoff status (5 December 2026):** Approved concepts are represented to the extent supported by the source-coverage statement in this file. For the status and limits of this 15-document review package, see [Group 14 — Documentary handoff boundary](14-Development-Standards-and-Final-Acceptance.md#documentary-handoff-boundary). This reference does not replace the existing repository SSOT or authorize new concepts or application development.

## 1. Relationship model

Distributor–Shop Mapping is an independent business relationship, not a change of structural hierarchy, ownership, account context, data boundary or authorization. Either eligible party can initiate a request. The intended recipient alone may accept it, subject to independent authorization, eligibility and applicable approval. Valid recipient acceptance directly establishes the Active Mapping. No additional initiator confirmation or Mapping-specific code exchange is required. Multiple independent relationships are possible; duplicate live relationships for the same pair are prohibited.

## 2. Decision 01.01 — Rejected requests

- Rejected is final; a rejected request must never reopen, return to Pending, or become Active.
- Preserve its independent identity, decision and historical record.
- Either eligible party may submit a new independent request for the same pair. It has a fresh identity and lifecycle and requires fresh recipient acceptance.
- Rejection does not permanently prohibit a future eligible relationship or cause automatic activation. Independent eligibility and security controls still apply.

## 3. Decision 01.02 — Deactivation and reactivation

1. Deactivated is the non-terminal inactive Mapping state; no separate Mapping Suspended state exists.
2. When either endpoint becomes Suspended, Deactivated or Closed, its existing Active Mapping automatically becomes Deactivated.
3. The other endpoint's entity state is not changed. Unrelated entities and mappings are unaffected.
4. No new Mapping-dependent transaction exchange is allowed via a Deactivated Mapping.
5. No new request for the same pair is allowed while the Deactivated Mapping exists.
6. When both endpoints become Active and satisfy current eligibility, the same Mapping automatically becomes Active.
7. Reactivation cannot bypass independent operational and authorization restrictions, revive a terminal record or overwrite a later independent decision. Apply current eligibility and causation/version integrity; an entity restoration snapshot does not independently authorize Mapping reactivation.
8. Preserve deactivation/reactivation events and relevant history.

## 4. Decision 01.02-A — Business Closure and Mapping Independence

The following twelve rules record the expressly approved supplementary Decision 01.02-A. They are binding together with the other Group 01 decisions.

1. Business Entity Closure and Mapping Termination are independent operations.
2. The mere existence of an Active Mapping, Deactivated Mapping or Pending Mapping Request does not prevent otherwise eligible Business Entity Closure.
3. Closure requires all independently applicable approved business, authorization, approval, validation and integrity requirements.
4. When a Distributor or Shop validly becomes Closed, its Active Mappings automatically become Deactivated.
5. Existing Deactivated Mappings remain Deactivated.
6. Pending Requests retain original validity and remain Pending until independently authorized decision or expiry. Closure does not automatically accept, reject, withdraw, terminate or extend them.
7. Rejected, Withdrawn, Expired and Terminated records remain final and unchanged.
8. Any required or desired Mapping Termination takes place through the independent authorized termination operation; Closure does not automatically terminate a Mapping.
9. An Organization cannot close while any direct Distributor or Shop child is non-Closed. Each child must satisfy its independent Closure requirements.
10. Existing transactions, pending documents, financial obligations and business records are governed independently; Closure or Mapping Deactivation does not automatically cancel, delete or extinguish them.
11. The counterparty's entity state, its Parent Organization and unrelated mappings remain unaffected.
12. History, Audit Trail, authorization, atomicity, concurrency safety, transactional integrity and data integrity remain mandatory.

Organization closure does not itself operate on a Distributor–Shop Mapping as an endpoint. Mapping effects follow the relevant Distributor or Shop lifecycle event. Mapping independence does not authorize bypass of other Closure requirements or ordinary reopening of a Closed entity.

| Mapping before valid endpoint Closure | Result |
|---|---|
| Pending | Pending until authorized decision or actual expiry |
| Active | Deactivated automatically |
| Deactivated | Deactivated |
| Rejected | Unchanged |
| Withdrawn | Unchanged |
| Expired | Unchanged |
| Terminated | Unchanged |

## 5. Decision 01.03 — Pending request during inactivity

- Inactivity of either endpoint does not change a Pending request by itself; it remains Pending until authorized decision or actual expiry.
- Validity continues without interruption, pause or extension.
- Acceptance requires both endpoints Active, currently eligible and the request unexpired.
- At the deadline the request is Expired; backend acceptance is rejected at or after that instant regardless of a background status update.
- Pending requests prevent duplicate same-pair requests, including the opposite initiation direction.
- Restoring an endpoint does not automatically accept a request.
- Preserve request history.

## 6. Decision 01.04 — Independent termination

- Either eligible related Distributor or Shop may independently terminate an Active or Deactivated Mapping, subject to Permission, Scope, central Authorization and applicable Approval. Counterparty consent is not required.
- Terminated is final and cannot reactivate. A later relationship requires a new independent eligible request and fresh recipient acceptance.
- Termination does not change either endpoint's entity state, ownership, structural hierarchy or unrelated mappings. It does not automatically cancel existing transactions or obligations.
- Record reason, actor, time and relevant history.

## 7. Decision 01.05 — Validity and expiry

- Default request validity: **7 days**. Authorized Main Portal configuration sets the uniform applicable validity; it is not a hardcoded permanent value.
- Fix the absolute expiry instant at request creation. Configuration changes apply prospectively to new requests only and neither extend nor shorten existing deadlines. Inactivity does not pause expiry.
- Backend-authoritative validation rejects acceptance at or after expiry, even if the status worker has not run.
- Expired is final; it cannot reopen or automatically activate. New independent eligible requests are allowed.
- Audit configuration changes and expiry events. Apply approved time conventions.

## 8. Decision 01.06 — Authorization and document exchange

- Mapping is neither a Permission nor a User Scope and confers no independent operational authority. Independent entitlement, authorization, security, approval and document eligibility continue to apply.
- Receiver acceptance is required before receiver-side operational posting.
- Deactivated or Terminated Mappings prohibit new Mapping-dependent document exchange and acceptance of applicable previously received Pending Documents.
- After valid reactivation of the same Mapping, a pending document may be accepted only if all current eligibility and independent controls remain satisfied.
- Terminated Mappings cannot reactivate; a new Mapping does not automatically authorize old pending documents.
- Preserve pending documents, prior transactions, obligations and Mapping history; no automatic deletion.

## 9. Integrated lifecycle

| State | Meaning | Same-pair new request |
|---|---|---|
| Pending | Awaiting recipient decision | Not allowed |
| Active | Accepted relationship | Not allowed |
| Rejected | Final rejection | Eligible new request allowed |
| Withdrawn | Final withdrawal | Eligible new request allowed |
| Expired | Final expiry | Eligible new request allowed |
| Deactivated | Temporarily inactive relationship | Not allowed |
| Terminated | Final ended relationship | Eligible new request allowed |

Initial request state: Pending. Recovered transition semantics: Pending → Active (authorized recipient acceptance), Rejected (recipient rejection), Withdrawn (initiator withdrawal), Expired (deadline); Active → Deactivated (endpoint lifecycle), Terminated (independent authorized termination); Deactivated → Active (automatic current eligibility), Terminated (independent authorized termination). Final states are not revived. Pair integrity is enforced on the server, transactionally and concurrency-safely. Domain history, entity history and system audit remain distinct.

## 10. Verification and cross-group boundaries

Verify each actor, state, permitted transition, deadline, duplicate check, receiver posting restriction, restoration and closure effect on all applicable paths. A Mapping must not grant ownership, account binding, roles, scope, delegation, clearance or cross-Organization commercial entitlements. Direct Deny, record-level binding and applicable approval remain independent. Application/runtime acceptance is separate.

### Secure error disclosure — applicable common contract

Mapping create, accept, withdraw, terminate, expiry, reactivation and exchange failures shall not reveal an inaccessible counterparty, mapping, pending request, document, state, relationship or validity. An authorized participant may receive a practical reason only when that particular fact may lawfully be disclosed. Do not change duplicate-request, acceptance, expiry or terminal-state rules. Apply [Group 14 — Secure Error Disclosure Contract](14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) and [Group 10 — error disclosure boundary](10-Sensitive-Data-Classification-and-Protection.md#error-disclosure-boundary). Verification is included in the applicable operation acceptance evidence; no new lifecycle, permission or business rule is created.


### Backend architecture integration

Business Relationships owns mapping operations and their data mutations; other domains use authorized mapping contracts. Preserve the independent relationship lifecycle and current endpoint eligibility under the applicable transaction/concurrency contract; no direct cross-domain mutation, implicit authority or changed mapping transition is introduced. Apply [Group 14 — Approved Backend Architecture Contract](14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) (including applicable BA.R and BA.S references). This is an implementation boundary, not a new business rule, lifecycle or permission.


---
**Source coverage note (not a business rule):** Decisions 01.01–01.06 are reconstructed from the formal-review decision memory; 01.02-A is supported by the recovered explicit approval record. The complete original numbered wording of 01.06, and complete transcript for every original rule, could not be retrieved. The eight-transition representation is the recovered integrated lifecycle, not a claim of literal original-rule traceability. No repository/ZIP text was used to supply missing approvals.
