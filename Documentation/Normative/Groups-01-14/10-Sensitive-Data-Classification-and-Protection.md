# CBMS — Group 10: Sensitive Data Classification and Protection

**Status:** Current normative requirements. Apply with the authoritative Master and complete applicable requirement and scenario coverage before implementation.

**Authoritative reference:** [Master §11.16–11.23](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1116-data-and-field-classification-architecture-1001) — Classification, clearance selectors, write/disclosure rules, exact lifecycle and restoration matrix.


**Approved initial administrative authority cross-impact.** Apply [Master §15.13](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1513-initial-administrative-authority-default-administrative-roles-and-business-entity-provisioning-governance-approved): the sole protected Super Administrator has applicable Sensitive Data authority without a separate Clearance grant; exact target, valid operation and protected security-material non-disclosure remain mandatory. Ordinary users retain all classification/clearance rules; no authority inferred from title, ownership or sensitive Permission.

## 1. Classification and Permission Category

- Normal/Sensitive data classification and Normal/Sensitive Permission Category are independent dimensions. A Permission Category does not alone determine classification of all fields or grant access to protected data.
- The development-controlled classification establishes the minimum applicable protection. Authorized customer configuration may strengthen protection, not reduce a required minimum.
- Classification and protection apply to the actual resource, record, field, operation and context. Do not derive protection solely from a UI label or Permission name.
- A user cannot obtain clearance automatically through Ownership, Mapping, role designation, commercial entitlement, or the mere grant of a Sensitive Permission.

## 2. Clearance and effective protection

- Clearance is an independent governed authorization boundary for protected data. It must be valid for the actual applicable access, target and operation; it is not a grant of the underlying operation Permission.
- Evaluate applicable grants as their approved complete bounded combinations. Do not construct an unauthorized grant by combining individual dimensions from separate incomplete grants. An eligible complete grant may contribute its approved coverage; no Cartesian privilege expansion.
- Respect development-defined non-disclosable security material; ordinary clearance or configuration cannot make it available where disclosure is prohibited. Distinguish Data Use, Clearance Management, Clearance Review and Classification Management Authority (Master §11.19). Management requires dedicated Permission, current context/Scope, exact target and Grant Ceiling, not personal clearance to every managed field; any actual protected read still requires independent Data Access Eligibility. Ordinary User/Role management, Operational Delegation and approval do not supply Clearance Management Authority. Prohibit direct and indirect self-amplification, including Role grants/assignments, Scope expansion, split operations and affected beneficiaries; only explicitly eligible Administrative Delegation within current source boundaries may manage clearance.
- Apply current eligibility and applicable authorization, validity, scope and independent restrictions on every relevant path. Do not assume an approval, delegation or entitlement independently establishes clearance.

## 3. Fixed and dynamic scope

Fixed and Dynamic selectors are independently governed. A fixed selection does not silently expand; Dynamic is explicitly authorized and bounded. Apply [Master §11.18](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1118-user-and-role-clearance-scope-and-composition-1003) for exact scope and composition.

## 4. Read and write protection

- Protect both reads and writes independently; access to read a field is not authority to modify it and vice versa.
- For a read response with optional inaccessible information, omit the inaccessible field under the applicable protection rule rather than disclose it. If protected information is required for the authorized operation and cannot lawfully be supplied, fail closed rather than silently produce an invalid or unauthorized result.
- Apply protections before serialization and through backend-authoritative enforcement. UI hiding alone is not a security boundary.
- Enforce protected writes through every applicable mutation path. Explicit write-only operations cannot disclose previous/new protected values without Read Authority; inherently necessary reads must be declared by the Operation Contract. Classify every response element; unknown/unclassified fields are not disclosed. Ordinary atomic mutation rejects unknown or unauthorized writable fields, rather than silently dropping changes and claiming full success; item-level partial success requires an explicit authoritative operation contract (Master §11.21). Do not allow indirect or alternate paths to defeat required authorization/clearance.

## 5. Indirect disclosure and alternate paths

- Protection applies across applicable clients, APIs, background jobs, exports/downloads, logs, caches, queries and other alternate access paths.
- Prevent disclosure through derived values, inference and other indirect access when that would reveal protected information outside approved boundaries.
- Do not treat a cached result, generated export or delayed job as permanent authority to disclose information. Revalidate authorization at report/export initiation, generation, disclosure and subsequent download; current User or approved bounded System Authority governs background work. Review Authority and frozen approval payload do not confer Clearance: use only independently eligible sufficient safe summary/masked projection; where insufficient, the Review Decision cannot be accepted. Previously lawfully delivered external copies are not assumed recallable (Master §11.21).
- Preserve appropriate security audit without turning logs or error output into unauthorized data disclosures.

### Error disclosure boundary

Errors, rejected requests and validation responses are data disclosures and are subject to the same current account, context, record, field, purpose, clearance and non-disclosable-material protections as successful responses. This applies to Normal and Sensitive data; neither category implies public access. Backend and other server-side boundaries must remove prohibited content before serialization. UI redaction is additional protection only. Unknown or unclassified error metadata is not automatically Normal or publishable.

Protect the fact of existence, identity, state, relationship, count, policy condition and any derived or indirect signal where the recipient cannot receive that fact. Compare observable status, body, headers, redirects, sizes, timing and other externally visible behavior for protected-equivalent cases; mitigate practical inference paths without changing approved business outcomes, authorization, rate limits, expiry or required accountability. Independently authorized users may receive only necessary, safe, actionable information within their existing disclosure rights. A support reference or error code cannot grant access to protected diagnostics.

The single detailed engineering and verification contract is [Group 14 — Secure Error Disclosure Contract](14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract). Apply it to every relevant Foundation operation and future authorized module. No third classification, new clearance grant, lifecycle, or business operation is introduced.

## 6. Clearance lifecycle and restoration

Clearance has five states: Active, Suspended, Expired, Revoked, Terminated; exactly eight non-self transitions. Apply [Master §11.20](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1120-clearance-lifecycle-and-restoration-1005) and its restoration matrix.

Restoration must satisfy the cause-specific Restoration Review requirements in Master §11.20.1, independent of whether a human approval workflow is configured. Ordinary temporary Business Entity ineligibility may resolve when all current conditions permit, provided any separate durable Restoration Review is satisfied. A review is not automatically a universal mandatory human approval. Evaluate only affected boundaries, current eligible authority and applicable safeguards; do not restore unrelated or terminal grants by implication.

### Classification and clearance acceptance contract

Apply Master §§11.16–11.23 and the approved Common Resource and Field Integration Contract. This verification allocation supplements, but does not claim to reconstruct, the reported historical 50-scenario sequence. It does not add classification categories, clearance grant types or new lifecycles.

| Operation or boundary | Required acceptance |
|---|---|
| Register Data Element | Stable semantic Resource/Field identity, exactly Normal/Sensitive, explicit baseline, source/use and customization applicability; unknown/invalid not a third category or eligible disclosure |
| Change baseline or Customer protection | Baseline development-controlled; eligible Customer may strengthen Normal to Sensitive or remove only own authorized additional protection; strongest applicable boundary remains; no runtime baseline weakening |
| Resolve effective classification | Resource/Record/Field and authorized configuration compose by strongest applicable protection; missing/invalid configuration cannot create lower inferred protection; technical rename preserves semantic identity |
| Resolve effective Clearance | Normal for eligible context without a Normal Grant; Sensitive union of complete applicable direct User or Role positive Grants; no negative Normal override, no partial-dimension joins; no authority for ineligible context |
| Grant or modify Clearance | Exact governing entity, target User/Role, context, Grant Ceiling, purpose and validity; independent management authority; no self-amplification, affected beneficiaries reviewed; configured approval applies without universal floor |
| Assign/copy Role or refresh Template | Role with Clearance requires actual expansion/management checks; copy/Template derivation does not automatically transfer Clearance; removal suppresses only affected source; disclose remaining sources only to authorized administrator |
| Select target boundaries | Explicit Selected, fixed Current Eligible Snapshot, or expressly authorized bounded Dynamic; no arbitrary filters or new fields automatically included in fixed scope; revalidate current eligibility |
| Manage lifecycle | Initial Active; Active/Suspended only nonterminal; verify all eight permitted edges and forbidden transitions under §11.20; time-limited or open-ended allowed under approved governance; no mandatory invented duration |
| Restore affected access | Exact §11.20.1 cause-specific durable review where required; no automatic revival of previously restricted Role/account/scope; temporary ordinary ineligibility may resolve subject to current guards; terminal state never restores |
| Read or write | Independent base operation/target, permission, scope, classification and applicable Clearance; optional unauthorized read fields omitted, required fail closed; reject unknown/unauthorized atomic writes; write-only does not reveal values; partial success only explicit contract |
| Query/aggregate/related/historical data | Explicit classified safe projections; no unauthorized search/filter/sort/count or inference; lower derived classification only with approved safe semantics |
| Export, cache, job and download | Revalidate initiation, generation, disclosure and subsequent access; current authority and classification, no cache bypass or guaranteed recall of external copies |
| Approval review and execution | Review authority not Clearance; only sufficient lawful restricted summary, masked evidence or authorized data; otherwise decision denied; final current checks and 09.08-A |
| Security material and secondary output | Non-disclosable boundary remains independent; no ordinary Clearance override; approved protected proof protocol separate; enforce safe logs/errors/notification and all channels |
| Future Resource/Field change | Common registered integration, affected grants/configuration and pending requests impact reviewed; no unregistered disclosure or inherited access through semantic ID reuse |

Verify current and negative actor/target combinations, actual strongest classification, independent valid positive sources, lifecycle and restoration matrix, all affected alternate paths, concurrency and protected audit. Use GF-03/04/09/10/11 applicable allocations and independent Group 14 acceptance requirements.

## 7. Cross-group acceptance focus

Check protection independently of Permission Category, accurate classification, non-disclosable material, complete grant matching without partial-dimension composition, read omission/fail-closed behavior, protected writes, exports, caches/jobs, indirect disclosure, and applicable restoration. Authorization, Scope, Delegation, Direct Deny, Approval and Entitlement do not supersede field protection. The original integrated acceptance inventory contains **50 scenarios**; runtime acceptance is not established.

### Backend architecture integration

Data Protection remains an independent logical responsibility. Authoritative query scope, field disclosure, counts, reports, exports and safe error translation apply across all entry paths. Public contracts, database roles or RLS do not confer clearance or replace current disclosure checks. Apply the existing ED contract without reduction; no change to classification, clearance or non-disclosable material rules. Apply [Group 14 — Approved Backend Architecture Contract](14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) (including applicable BA.R and BA.S references). This is an implementation boundary, not a new business rule, lifecycle or permission.

### Domain and White Label integration

Public brand rendering exposes only registered safe presentation fields. Domain proof material, protected credentials, provider secrets and security diagnostics remain independently classified and purpose-limited under current field/data contracts; a verified hostname or branding entitlement does not grant Clearance. See [Domain and White Label Governance, §§4,5,7](../Master/CBMS-Domain-and-White-Label-Governance.md).


---
**Implementation entry requirement:** Use Master §11.16–11.23 for exact clearance lifecycle and protection; complete detailed selector/write and scenario traceability. Resolve any mandatory gap not defined in the current corpus before the affected package starts. No implementation acceptance is implied.

## Support integration

Apply Group 15 conversation visibility, protected attachment, minimum diagnostic projection, mandate-bound access, restricted complaint and White Label identity leakage rules. A ticket ID, customer consent or assignment is not clearance or independent data authority. Customer-facing API, search, reports, logs and notifications must not expose internal platform/peer-provider or protected metadata. Apply the canonical [Group 15 Support contract](../Group-15/15-Support-Service-Desk-and-Ticket-Management.md).

## Session management integration

Session and token secrets are non-disclosable; separate logical record ID from bearer credential. Own and administrative session/history projections are explicit allowlists with current authority, clearance, concealed-existence and privacy-safe metadata; no cross-brand, other-account, hidden-actor or raw-secret disclosure through counts, logs, errors, UI or exports. Apply [Group 04 — Central Session and Token Management](04-Authentication-and-Security.md#8-decision-0408--central-session-and-token-management-0408-a).
