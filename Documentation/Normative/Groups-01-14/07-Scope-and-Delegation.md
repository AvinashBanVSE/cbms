# CBMS — Group 07: Scope and Delegation

**Status:** Current normative requirements. Apply with the authoritative Master and complete applicable requirement and scenario coverage before implementation.

**Authoritative reference:** [Master §8](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#8-delegated-authority) — Delegation eligibility, authority, duration, exact state/transition and operation conditions (§8.8); see §9.3 for assigned scope.


**Approved initial administrative authority cross-impact.** Apply [Master §15.13](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1513-initial-administrative-authority-default-administrative-roles-and-business-entity-provisioning-governance-approved): protected Super Administrator's ecosystem scope and grant authority are intrinsic to its protected identity/role, independent of ordinary assignment/delegation. Ordinary initial Provider and Customer/child assignments require explicit scope and grant authority, including expressly authorized future structural children for the initial Organization Administrator. No other automatic expansion, upward/peer authority or delegation of supreme status.

## 1. Independent Scope model

- Scope determines the applicable authorized boundary, not which executable operations are granted. Separate structural/entity hierarchy from the User's assigned authority scope and independently applicable business available authority scope.
- A Permission alone does not provide authority over every record, entity or business context. Scope alone does not grant a Permission.
- Scope is not inherited from Legal Ownership, Distributor–Shop Mapping, the Provider relationship or a commercial subscription. Those concepts cannot be used to expand scope by implication.
- Supported selector modes include Self, Selected, Snapshot and Dynamic. Self is restricted to its defined self boundary; Selected covers explicitly selected eligible targets; Snapshot represents the captured eligible set; Dynamic follows its expressly governed current eligibility. A fixed/snapshot set must not automatically expand through later eligible objects. Dynamic must be explicitly authorized and bounded.
- All effective authorization must be re-evaluated against applicable current authority, context, target integrity and independent restrictions.

## 2. Delegation

- Delegation is an independently governed, bounded authority source, not a transfer of ownership, structural membership, account context or ordinary Role/direct grant. Under Master §8.4, Operational Delegation may supply a bounded positive grant for an eligible Permission without the recipient independently holding that identical Permission; Administrative Delegation supplies only the explicitly eligible management capability, not personal use of the managed Permissions. Issuers must hold the applicable independent operation or management source, delegation and grant authority; management authority does not require personal use authority for every managed Permission. Record Who, What, Where, Limits, Duration and independent Source Authority provenance.
- The independent development-controlled Delegation Eligibility Catalogue defines separate Operational and Administrative eligibility; default nondelegatable. Normal/Sensitive Category, Active status and Assignability do not determine delegation eligibility. Apply the exact eligible capability, managed-Permission boundaries and current restrictions; runtime cannot introduce eligibility. Removal fences affected delegated authority without rewriting ordinary grants; restoration requires the applicable review (Master §8.5).
- Delegated authority must stay within the source authority ceiling, applicable scope, supported permissions, validity and duration. It cannot exceed current eligible authority or create an authority that the delegator does not possess.
- No re-delegation or multi-level chain. Eligible same-Entity User-to-User and explicitly authorized Parent–Child management jurisdiction are supported, without crossing approved Account/Tenant Context boundaries. A recipient may issue a new Delegation only from genuinely independent eligible authority and valid delegation/grant authority; no combination of independent and delegated sources to amplify the ceiling or indirect grant laundering (Master §8.6).
- Apply the approved freeze/assignment governance of Group 06 independently. Direct Deny, record-level restrictions, Approval and data protection continue to apply.
- Every Delegation requires an explicit Start and End Time; no unlimited grant, automatic pause or automatic extension. Suspension, temporary ineffectiveness and Resume do not extend validity. An explicitly authorized nonterminal End Time extension is a separate versioned access expansion under Master §8.7, subject to current authority, applicable configured approval, finite duration bounds and all other independent controls; it cannot revive an effectively expired or otherwise terminal Delegation. Main Portal may establish central defaults and maxima, with explicitly eligible stricter local limits. No numeric default is assumed; an absent optional default does not waive explicit dates, and an absent mandatory bound blocks the affected operation. Scope/delegation operations are server-authoritative, auditable, time-bound where applicable and subject to current eligibility and concurrency/integrity controls.

## 3. Delegation lifecycle

The approved inventory contains six states:

| State | Semantic boundary |
|---|---|
| Scheduled | Future-effective Delegation, not yet effective |
| Active | May be effective only within applicable current constraints |
| Suspended | Delegation is temporarily ineffective |
| Expired | Validity ended |
| Revoked | Revocation outcome |
| Terminated | Termination outcome |

The six states have exactly 14 permitted non-self transitions. Apply the exact transition, operation and restoration conditions in [Master §8.8](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#88-delegation-lifecycle-states-and-transitions); do not derive transitions from state names.

## 4. Effective authority and restoration

- Evaluate the precise eligible delegation and applicable source ceiling at the time of use; delegation does not substitute for current authorization.
- Fixed target selectors do not silently become Dynamic. Changes in eligibility do not automatically extend a fixed grant.
- Restoration must not overwrite a subsequent independent state or broaden the original grant. Preserve applicable history and audit. Any independent account restriction remains effective. Active Delegation state is distinct from effective authority: a lost source/target/limit combination is fenced immediately while unrelated eligible combinations can remain effective. Apply Master §8.7 restoration matrix: temporary target or ordinary contextual restrictions may resolve upon current eligibility; global Permission freeze follows its independent reactivation rules; issuer/recipient lock or suspension, lost source Permission/Grant Authority, reduced Scope or removed eligibility require explicit Restoration Review for affected authority. Explicit Delegation suspension requires authorized Resume; Expired/Revoked/Terminated never restore. A reviewed alternative source must be independently held and eligible, with original provenance preserved.
- Business relationships, subscription changes and restoration of an unrelated object do not automatically restore delegated authority.

### Delegation operation and lifecycle acceptance

Master §§8.4–8.8 remain the sole exact transition/restoration matrices. At creation, future Start Time yields Scheduled and a currently valid interval yields Active after required authority/approval; approval pending is not a Delegation state. For each of the fourteen permitted edges and all omitted edges, verify the exact automatic/manual cause, current authority, effective time and atomicity.

| Operation or event | Required result and acceptance |
|---|---|
| Create eligible Operational or Administrative Delegation | Explicit source/eligibility, actor, recipient, account/context, Permission or eligible management capability, target, limits and finite interval; reject unregistered capability, authority amplification and exhausted interval |
| Start Time reached | Scheduled → Active independent of temporary effectiveness; no manual early start; explicit suspension not undone |
| Use delegated authority | Active only with complete current source and target combination; Administrative capability not personal use; partial source loss fences only affected combinations |
| Modify nonterminal Delegation | Scheduled/Active/Suspended only; versioned restriction or access expansion with exact current authority/approval; no change of immutable type, issuer or recipient; duration remains within authorized finite bounds |
| Suspend and Resume | Authorized issuer/governing authority; Suspend Scheduled/Active, Resume Suspended before start to Scheduled or during interval to Active; no automatic resume, early use or automatic extension |
| Expire | Effective End Time irrespective of delayed worker; no revival |
| Revoke or recipient relinquish | Nonterminal only, exact authorized actor/reason; Revoked final; recipient relinquishment does not grant administrative revoke authority |
| Terminate | Essential Account or underlying authorized relationship permanently ends; terminal; unrelated combinations or independent grants remain governed separately |
| Restoration Review | Apply §8.7 cause-specific matrix; affected source/target scope, current eligibility and remaining duration; no silently substituted source, no clearing durable review by login/refresh |
| Ordinary grant issued through eligible Administrative Delegation | Independent completed grant retains own lifecycle; pending delegated operation revalidates its source and cannot transfer silently |
| Details/history | All states only with independently authorized projection; no ordinary hard delete or terminal modification |

Use the authoritative 16-point lifecycle standard; compare concurrent revoke/expiry/resume and source-restriction/operation races in both relevant orders. No invented precedence when authoritative event order is uncertain.

## 5. Acceptance focus

Check selector semantics, no automatic authority expansion, source ceiling, independent duration, no re-delegation, freeze restrictions, exact context, current authorization, terminal behavior and applicable denial/clearance rules on every access path. Implementation and runtime verification remain separate.

### Secure error disclosure — applicable common contract

Scope and Delegation selector, assignment, expiry, restoration and revocation errors shall not expose inaccessible targets, parent/child relationships, delegated permissions, source grants, limits or restriction causes. Provide necessary safe guidance only to a properly authorized actor; keep effective authority, delegation ceilings and no-redelegation intact. Apply [Group 14 — Secure Error Disclosure Contract](14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) and [Group 10 — error disclosure boundary](10-Sensitive-Data-Classification-and-Protection.md#error-disclosure-boundary). Verification is included in the applicable operation acceptance evidence; no new lifecycle, permission or business rule is created.


### Backend architecture integration

Scope and Delegation retain independent logical boundaries within Authorization. Resolve applicable scope and delegation facts from authoritative current sources; do not treat caller-provided targets, grants or cached facts as independent authority. Use approved consistency ordering, public contracts and actual concurrency verification for grant changes and protected mutations. No change to delegation eligibility, lifecycle or redelegation rules. Apply [Group 14 — Approved Backend Architecture Contract](14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) (including applicable BA.R and BA.S references). This is an implementation boundary, not a new business rule, lifecycle or permission.

### Domain and White Label integration

Hostname entry boundaries may narrow but cannot enlarge current Authority Scope. A Service Provider relationship or verified hostname does not confer customer-domain write or delegation authority. Register exact eligible operations; no automatic delegation or redelegation. See [Domain and White Label Governance, §§5,7](../Master/CBMS-Domain-and-White-Label-Governance.md).


---
**Implementation entry requirement:** Use the exact Master §8.8 lifecycle; complete selector/authority and scenario traceability, including explicit eligible finite duration bounds before delegation is enabled; Master §8.7 does not mandate a numeric default. Resolve any mandatory gap not defined in the current corpus before the affected package starts. No implementation acceptance is implied.

## Support integration

Group 15 support scope is purpose-bound and current to the exact customer/provider/desk/record. Assignment, participation, IAR and communication mandate are not independent positive grants, delegation or customer business authority. No peer-provider or redelegation bypass; default nondelegatable unless explicitly registered eligible. Apply the canonical [Group 15 Support contract](../Group-15/15-Support-Service-Desk-and-Ticket-Management.md).

## Session management integration

Session administration must cover the entire possible effect of the exact session/account, including all applicable Business Unit scope. Distributor or Shop association alone cannot authorize account-wide revocation; actual independently enforced restriction is required for unit-limited action. No new unit session mode or cross-context delegation. Default nondelegatable until explicit eligible registration. Apply [Group 04 — Central Session and Token Management](04-Authentication-and-Security.md#8-decision-0408--central-session-and-token-management-0408-a).

Apply [Master §15.16](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1516-organization-initialization-and-operational-configuration-governance-approved) OIP.R004,R013–R014 to approved initial Organization full scope covering eligible current/future direct children, unit-specific association and grant authority. No automatic future-child authority for other Users, Provider-derived Customer access or mapping-derived cross-tenant scope.

Apply [Master §15.17](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1517-business-unit-initialization-and-operational-configuration-governance-approved) BUI.R011–R012 to exact eligible working context, separately authorized unit assignments and full affected-scope administrative checks. Preserve existing delegation eligibility and no scope from Mapping or ownership.
