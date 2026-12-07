# CBMS — Group 01: Distributor–Shop Mapping and Lifecycle

**Status:** Current normative requirements. Apply with the authoritative Master and complete applicable requirement and scenario coverage before implementation.

**Authoritative reference:** [Master §12](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#12-distributorshop-business-relationships-and-mapping) — Exact mapping states, transitions, expiry, uniqueness, recipient-only acceptance and exchange restrictions.


**Initial administrator cross-impact.** Apply [Master §15.13](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1513-initial-administrative-authority-default-administrative-roles-and-business-entity-provisioning-governance-approved) to Distributor/Shop initial roles and eligible Organization holders. Mapping remains independent of structural scope and grants; even the protected Super Administrator must invoke an eligible registered exact-target operation without fabricating recipient consent, bypassing recipient-only acceptance semantics, changing terminal history or impersonating another party. No new Mapping authority follows from an administrative role label.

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

Initial request state: Pending. Authorized transition semantics: Pending → Active (authorized recipient acceptance), Rejected (recipient rejection), Withdrawn (initiator withdrawal), Expired (deadline); Active → Deactivated (endpoint lifecycle), Terminated (independent authorized termination); Deactivated → Active (automatic current eligibility), Terminated (independent authorized termination). Final states are not revived. Pair integrity is enforced on the server, transactionally and concurrency-safely. Domain history, entity history and system audit remain distinct.

### State-operation applicability matrix

The following matrix expresses the existing §9 lifecycle and Master §§12.2–12.12, not a new lifecycle or grant. "Eligible" means the exact registered operation satisfies all independent actor, record, state, approval, endpoint and effective-time checks. Pending means effectively unexpired Pending; at the expiry instant the Expired boundary controls even if stored status lags. The initial operation has no existing mapping record. All omitted state-changing operations are prohibited.

| Operation | Pending | Active | Deactivated | Rejected / Withdrawn / Expired / Terminated |
|---|---|---|---|---|
| Initiate another request for same pair | No | No | No | Eligible, new identity |
| Accept (Recipient only) | Eligible; both endpoints Active | No | No | No |
| Reject (Recipient only) | Eligible | No | No | No |
| Withdraw (Initiator only) | Eligible | No | No | No |
| Materialize effective expiry (System) | At deadline | No | No | No |
| Automatic deactivate (System) | No | Affected endpoint lifecycle | No | No |
| Automatic reactivate (System) | No | No | Both endpoints Active and currently eligible | No |
| Terminate (Either authorized related party) | No | Eligible | Eligible | No |
| New mapping-dependent exchange | No | Eligible | No | No |
| Accept mapping-dependent pending document | No | Eligible under same mapping and independent document rules | No | No |
| View existing record/history | Independently authorized | Independently authorized | Independently authorized | Independently authorized |
| Reopen final record or reuse identity | No | No | No | No |

A newly initiated request does not use a terminal mapping ID as its own identity or bypass any other live same-pair record. Materialized expiry is not an optional human decision. System deactivation/reactivation does not act as a human permission grant. No other state or postcondition is implied by a successful operation. For every cell verify the allowed effect or rejection, no unauthorized state/identity change, and applicable audit; exercise conflicting actor actions and actual effective-time boundary in both orders.

## 10. Verification and cross-group boundaries

The following operation checks specialize the existing Master §12.1–12.13 and Group 01 lifecycle. Apply current independent authorization, exact target/pair validation, configured approval, history, atomicity and concurrency to each. Independent Record Binding applies only to registered existing-record operations under Master §8.16; initiation has no existing Mapping ID and no Independent Record Binding. They do not add states or approval requirements.

| Operation / source | Required acceptance |
|---|---|
| Initiate (§12.1–12.2, 12.10–12.11) | Either eligible existing Distributor or Shop; reject external-only identity, wrong entity type, and duplicate same-pair Pending/Active/Deactivated, including opposite-direction concurrent initiation. No requirement to select/disclose counterparty Parent Organization. |
| Accept / reject (§12.2–12.4, 12.7, 12.9, 12.11) | Authorized Recipient only; acceptance requires both Active, current eligibility and pre-expiry request; no additional initiator confirmation or code exchange. Rejected final; distinct new request allowed. |
| Withdraw (§12.5, 12.11) | Authorized Initiator only while Pending; Withdrawn final, independent eligible new request permitted. |
| Expire / configure (§12.7, 12.9, 12.11) | Main Portal-only uniform policy; no business override; prospective configuration only. System expiry at exact deadline, even if worker delayed; no acceptance at or after cutoff. |
| Automatic deactivate/reactivate (§12.6, 12.11) | Verify both endpoints independently, affected mappings only; system restoration requires current eligibility and no later independent termination; preserve historical causation. |
| Closure (Decision 01.02-A; §12.6) | Apply seven-state closure matrix, independent child closure, pending validity and obligation preservation; no automatic termination or counterparty state change. |
| Terminate (§12.8, 12.11) | Either authorized related party; Active/Deactivated only; no counterparty consent; final; new request cannot revive previous documents or relationship. |
| Document exchange (§12.12) | Receiver acceptance and independent posting eligibility; blocked through Deactivated/Terminated; reactivation of same mapping subject to all current gates. |
| History and concurrency (§12.13; §8.16) | Verify all eight allowed transitions, all forbidden transitions and actor/state combinations; duplicate, acceptance/expiry, withdrawal/acceptance, closure/termination and restoration races preserve actual outcome and independent history. Mapping History View requires existing exact record binding and authorized participation; list/search/count cannot disclose unrelated records. |

Allocation: GF-02A–B, GF-03C–D, GF-04D, GF-08A, GF-08C–D and GF-10A–C as applicable under the Roadmap; no future business document module is authorized by Mapping acceptance. Actual test/source bindings remain separate.


Verify each actor, state, permitted transition, deadline, duplicate check, receiver posting restriction, restoration and closure effect on all applicable paths. A Mapping must not grant ownership, account binding, roles, scope, delegation, clearance or cross-Organization commercial entitlements. Direct Deny, record-level binding and applicable approval remain independent. Application/runtime acceptance is separate.

### Secure error disclosure — applicable common contract

Mapping create, accept, withdraw, terminate, expiry, reactivation and exchange failures shall not reveal an inaccessible counterparty, mapping, pending request, document, state, relationship or validity. An authorized participant may receive a practical reason only when that particular fact may lawfully be disclosed. Do not change duplicate-request, acceptance, expiry or terminal-state rules. Apply [Group 14 — Secure Error Disclosure Contract](14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) and [Group 10 — error disclosure boundary](10-Sensitive-Data-Classification-and-Protection.md#error-disclosure-boundary). Verification is included in the applicable operation acceptance evidence; no new lifecycle, permission or business rule is created.


### Backend architecture integration

Business Relationships owns mapping operations and their data mutations; other domains use authorized mapping contracts. Preserve the independent relationship lifecycle and current endpoint eligibility under the applicable transaction/concurrency contract; no direct cross-domain mutation, implicit authority or changed mapping transition is introduced. Apply [Group 14 — Approved Backend Architecture Contract](14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) (including applicable BA.R and BA.S references). This is an implementation boundary, not a new business rule, lifecycle or permission.


---
**Implementation entry requirement:** Complete requirement/scenario traceability remains to be established; the Master defines the lifecycle and operating rules. Resolve any mandatory gap not defined in the current corpus before the affected package starts. No implementation acceptance is implied.

## Support integration

Mapping does not grant counterparty support ticket, conversation, attachment or diagnostic access. Distributor and Shop may submit only within their authorized Organization Account Context and affected Business Entity; route to the Organization's current Primary Service Provider. Apply the canonical [Group 15 Support contract](../Group-15/15-Support-Service-Desk-and-Ticket-Management.md).

Apply [Master §15.16](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1516-organization-initialization-and-operational-configuration-governance-approved) OIP.R011,R013,R018 and [Master §5.4](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#54-organization-network-configurations) to Organization-first provisioning and existing structural/mapping lifecycle integration. An exact valid Parent Organization already exists before child creation; no automatic child or mapping creation, new network type or foreign endpoint state cascade. Existing mapping transitions, expiry, acceptance, termination and restoration remain unchanged.

Apply [Master §15.17](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1517-business-unit-initialization-and-operational-configuration-governance-approved) BUI.R018–R019,R021 to independent unit provisioning and readiness. Existing Group 01 Mapping rules, states, expiry, recipient acceptance, termination and restoration remain authoritative; no automatic Mapping or unrelated global setup gate.

Apply [Master §13.9](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#139-closure-preconditions) pre-activation closure (AR-03) without altering Group 01 Mapping transitions or expiry. No automatic acceptance, termination or foreign entity-state cascade; apply existing exact endpoint effects and preserve history.
