# CBMS — Group 12: Notification and Communication Architecture

**Status:** Current approved communication architecture and current-specification documentary acceptance baseline. Apply §16.3 and the single Status Register for the documentary acceptance decision; historical count differences alone are not a substantive gap. Resolve any specifically identified missing mandatory requirement before affected implementation. Implementation, execution evidence, provider qualification and production readiness are separate gates.

**Authority:** [Master §§4.11,6A,15](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md) and the current Group 12 contract. English is the permanent default and preferred language.


**Initial authority cross-impact.** Apply [Master §15.13](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1513-initial-administrative-authority-default-administrative-roles-and-business-entity-provisioning-governance-approved) to eligible registered configuration, provider and communication management operations through the central evaluator. The protected Super Administrator's ordinary grant/scope/Deny/clearance/approval exception does not authorize arbitrary notification recipients, unqualified provider dispatch, secret disclosure, no-URL violation, forged consent, false evidence, or unrestricted background principals. Include applicable IAP creation, role/assignment, scope/grant and administrative-readiness events in existing registered operation/event inventories; preserve actual committed outcomes and all eleven inventories. No new mandatory notification purpose or delivery engine.

## 1. Decision inventory and verification requirements

Apply all fourteen approved decision areas (12.01–12.14). Use the current conditional-policy, recipient-selector and channel contracts in §§5–7 and their individually addressable verification rows in §§16.4–16.6; provider configuration and routing are governed by §§8.1–8.3 and 16.7. The current specification contains 330 individually enumerated scenarios in 12.08–12.14; the current documentary and delivery acceptance allocations are listed in §16. Do not invent missing identifiers or matrices. All eleven mandatory module inventories remain binding.

| Decision | Subject |
|---|---|
| 12.01 | Independent Notification and Communication Architecture |
| 12.02 | Common Event Catalogue and Module Integration Contract |
| 12.03 | Notification Policy, Configuration Authority and Inheritance |
| 12.04 | Conditional and Unconditional Notification Architecture |
| 12.05 | Recipient Types, Selectors and Dynamic Resolution |
| 12.06 | Channel Catalogue and Extensibility |
| 12.07 | Provider Management, Routing and Failover |
| 12.08 | Universal Message Template, Language and Content Architecture |
| 12.09 | Preferences, Consent and Security Notifications |
| 12.10 | Immediate, Scheduled, Reminder and Digest Notifications |
| 12.11 | Notification, Message and Delivery Lifecycles |
| 12.12 | Delivery Reliability, Retry, Recovery and Failure Handling |
| 12.13 | Notification Security, Authorization, Data Protection and Audit Integration |
| 12.14 | Integrated Architecture, Cross-impact and Final Acceptance |

## 2. Decision 12.01 — Independent architecture (Option B)

- Establish common independent, reusable and extensible Notification and Communication platform services. Separate internal Event and Messaging and external Integration/API responsibilities from both. Logical separation does not require separate microservices, databases, servers or deployments.
- Business Modules own their business validation, operations, transactions, records and lifecycles. A notification cannot approve, mutate, cancel or execute a business transaction; an event or communication request is not proof of business success or authority. Optional delivery failure does not reverse a completed valid transaction; independently required communications retain their own requirements.
- Notification Service determines purpose, effective policy, conditions, recipient eligibility, preferences/consent, timing, template and intent. Communication Service manages authorized channel, sender, provider, route, delivery attempts, retries and evidence. Communication Service cannot change recipient eligibility, policy or authority. Notification Service is provider-neutral.
- All current and future Modules use common registered integration contracts. Do not create separate engines for individual Modules or hardcode unnecessary recipients, channels, providers or templates. Supported configuration is metadata-/database-driven and versioned. Credentials are securely managed separately. New executable capabilities require development-controlled registration/adapters; ordinary configuration cannot execute arbitrary PHP, JavaScript, SQL, scripts or unregistered behavior. Registration does not activate a capability globally.
- Authentication proofs, credentials, verification and recovery are independent from optional notifications. A message cannot grant permission, scope, delegation, clearance or approval authority. Apply separate business/tenant/account/service context boundaries, central authorization, entitlement, consent and data protection. No human-facing URL/link Stable Core applies to all channels.
- Event records, business records, intents, messages, deliveries, attempts, audit and commercial records have distinct semantics. Use reliable asynchronous processing, durable persistence, idempotency and transactional integrity. Do not infer unknown external outcomes. No module bypass of common integration rules.

### Service scope and responsibility boundary

Apply Master §§6A.2–6A.6 to both shared services. The following supported Service Scopes express the already approved §4.1 configuration jurisdiction and §§8, 14 operational boundaries; a scope is not an authorization grant.

| Service Scope | Notification and Communication applicability |
|---|---|
| Ecosystem-wide | Main Portal governs registered common capabilities and Stable Core restrictions, eligible platform purposes, and its own authorized configuration and operation. No unrestricted access to tenant data or authority by shared infrastructure. |
| Service Provider-scoped | Exact Main Portal or Sub-Portal provider context for its eligible events, policies, sender/connection configuration and delivery; customer-internal access and peer-provider access require their own independent authority. |
| Tenant-scoped | Exact Organization tenant context, eligible account/recipient, applicable configuration and lawful disclosure; independently authorized shared provider connections do not merge tenant data or grant customer authority. |
| Business-context-scoped | Exact authorized business entity/unit, record, relationship or operating context registered for the event and purpose. No implied rights from ownership, Mapping, hierarchy or provider association. |

Register the actual supported scopes and dependencies of each capability; do not assume that every capability supports every scope. Use A1–A4 for identity/authentication, authorization, security and configuration; B4–B5 for external interface and internal event contracts; applicable B2/B6 and C1–C3 capabilities for protected content/storage, regionalization, audit, observability and scheduled work. The domain owns business data and mutation; the common services consume only authorized purpose-bound fields. Preserve the independent entitlement, consent, approval, history, retention and reliability requirements below. No new physical service or authority is created by this allocation.

## 3. Decision 12.02 — Common Event Catalogue (Option B)

### 3.1 Catalogue and registration

- One logical database-backed catalogue across all Modules; separate from Module, Resource, Action and Permission catalogues. An operation may emit multiple events; authorized system/time events need not correspond to a user action. An event does not require a notification. Multiple eligible consumers may process the same event independently; external exposure requires separate authority.
- Event definition, occurrence, policy, notification intent and delivery are independently identifiable. Stable UUID v7 Event ID and unique machine code; no repurposing of identity or code. English friendly name, description, source and explicit supported business/tenant/account/service contexts.
- Development defines and registers executable source/producer, schema, condition fields, recipient capabilities, template fields, classification and purpose metadata. Runtime administrators cannot fabricate unsupported executable definitions. Registration is idempotent, rejects conflicts and does not automatically activate policies or messages. Metadata correction preserving semantics retains identity; material semantic change requires a new event identity. Data contracts are versioned, compatible changes governed, and historical/pending work not silently rewritten.
- Each field has typed contract, classification, allowed source and authorized purposes/usages. Existence in payload does not permit condition evaluation, recipient selection, rendering or external disclosure. Minimal allowed payload; no ordinary event secrets. Producer must be authorized for the event and context; validate schema, source, version and context server-side.
- Event occurrence has UUID v7, contract version, context, source, actual occurrence time, related record and correlation/causation/operation references. Publish successful business outcomes only after reliable commit, using transactional outbox or equivalent. Failed operation events, where supported, explicitly describe actual failure, not fictitious success. Replay retains the same occurrence identity and is idempotent.

### 3.2 Event Definition lifecycle

Initial Draft; terminal Archived. Four states, six approved non-self transitions. Draft is unpublished, Active eligible for new live use, Inactive temporarily unavailable for new use, Archived permanently retired.

| From | Allowed destinations |
|---|---|
| Draft | Active, Archived |
| Active | Inactive, Archived |
| Inactive | Active, Archived |
| Archived | None |

| Operation | Draft | Active | Inactive | Archived |
|---|---|---|---|---|
| Authorized view/history | Yes | Yes | Yes | Yes |
| Edit draft definition | Yes | No | No | No |
| Activate/reactivate | Yes | No | Yes | No |
| New policy/live event processing | No | Yes | No | No |
| Deactivate | No | Yes | No | No |
| Archive | Yes | Yes | Yes | No |
| Ordinary hard delete | No | No | No | No |

Authorized activation/deactivation/archive requires impact review of dependencies and pending work. Inactivation/archive does not shut down a Module, silently delete policies or erase history. Pending work revalidates current availability, compatibility, policy and authorization. Reactivation does not auto-activate old policies or send messages. Apply authorization, approval where applicable, data protection, audit, atomicity and concurrency.

### 3.3 Mandatory Module Event Inventory

At development time identify all known applicable potential operations and events, including success, failure, lifecycle, system and workflow events where relevant; define actual trigger and semantics, source/producer/consumer, context and applicability, Resource/Action/Permission references, schema, field security, recipient/template/condition capabilities and verification. Unknown future requirements need not be predicted. This inventory is mandatory in the Module Development Standards, common contracts and acceptance; not a mandate to send a message for every event.

### 3.4 Foundation event-inventory review scope

For the Foundation, explicitly assess applicable event occurrences for account provisioning and recovery initiation; role assignment, revocation and change; restriction, scope and clearance changes; account state and effective access changes; delegation issuance and revocation; designated-account replacement and protected owner recovery; approval-policy and permission-catalogue changes; business lifecycle and provider changes; module availability and overrides; notification configuration; and other applicable operations, including the protected proof, domain, commercial and data-governance contracts. For each applicable operation define the actual registered event and producer contract, source, context, outcome, classification, permitted purposes and consumers, required authorization and acceptance evidence. These are operation review families, not prescribed machine event codes, mandatory optional notifications or permission grants. An inapplicable event requires a justified determination under the common Module Event Inventory. No event may be invented solely to reproduce another implementation.

## 4. Decision 12.03 — Notification Policy, Configuration Authority and Inheritance (Option C)

### 4.1 Authority and applicability

- Common database-backed policies with stable UUID v7 identity and explicit Event/Purpose, applicable context, configuration authority, recipient, condition, channel, template, timing and other compatible registered references. Policies are independent of the event catalogue; an active event does not automatically enable a policy.
- Main Portal governs platform capabilities and guardrails. Sub-Portal governs only authorized Provider context; service-provider relationship does not confer internal Customer rights. Organization governs own and explicitly eligible structural child contexts within permission/scope; Distributor and Shop govern own authorized contexts. Mapping is not hierarchy; ownership is informational and confers no authority.
- Four applicability choices: Self (normal default), Selected Entities, Current Snapshot, Current + Future Dynamic. No implicit inheritance solely from hierarchy. Snapshot and future-inclusive coverage have distinct membership semantics and explicit authority. Sibling and parent settings remain independent.
- Three governance modes: Independent (default); Inherited Default (authorized local overrides); Centrally Managed (only explicitly permitted local changes; not mandatory delivery). Explicit local overrides remain within higher-level guardrails. Parent changes preserve valid overrides and require impact review; reset uses current eligible parent. Provider migration or other context changes do not transfer/restore configurations without authority.
- Multiple independent policies for a single event are allowed; evaluate all eligible policies. Resolve a logical base policy and its applicable override to one effective configuration; do not use a specific override to suppress another independent policy. Missing/ambiguous conflicting configuration fails safely rather than guessing. Preferences/consent and entitlement remain independent. Deduplication must not erase legitimate separate purposes.

### 4.2 Versioning and lifecycles

Logical Policy: Draft, Active, Inactive, Archived; initial Draft, terminal Archived. Six transitions: Draft→Active/Archived; Active→Inactive/Archived; Inactive→Active/Archived. Policy Version: Draft, Published, Discarded; initial Draft, both Published and Discarded terminal; two transitions Draft→Published/Discarded. UUID v7 Policy and Version IDs. One effective published base version and governed context overrides. Published content immutable; effective selection separate from publication. Publication does not activate parent. Activation requires valid eligible configuration; change/deactivation/archive requires impact review and pending-work revalidation; history retained. Reactivation is not automatic resend.

| Policy operation | Draft | Active | Inactive | Archived |
|---|---|---|---|---|
| View/history | Yes | Yes | Yes | Yes |
| Create/edit draft version; publish eligible version | Yes | Yes | Yes | No |
| Activate | Yes | No | Yes | No |
| New live evaluation | No | Yes | No | No |
| Deactivate | No | Yes | No | No |
| Archive | Yes | Yes | Yes | No |
| Ordinary hard delete | No | No | No | No |

| Version operation | Draft | Published | Discarded |
|---|---|---|---|
| View/history | Yes | Yes | Yes |
| Edit | Only under eligible non-Archived Logical Policy | No | No |
| Validate | Only under eligible non-Archived Logical Policy | Read-only historical verification; no live selection | No |
| Publish/discard | Publication only under eligible non-Archived Logical Policy; authorized discard of unused draft remains separate | No | No |
| Select effective | No | Eligible only under non-Archived Logical Policy | No |
| Ordinary hard delete | No | No | No |

All operations are subject to independent authorization, applicability, approval where applicable, integrity and audit. Neither inheritance nor an override grants authority, consent, module access or entitlement.

## 5. Decision 12.04 — Conditional and Unconditional Notification Architecture (Option B)

**Final owner requirement:** Both Conditional and Unconditional notifications must be configurable. A notification may be required for a valid event even when no additional business condition is configured. During module development identify all known applicable operations, potential events, possible conditions and rules. Do not impose a mandatory extra condition for every notification. Unconditional is the approved default, without automatic policy activation. There is no independent condition lifecycle. The historical approval recorded 60 rules and 35 scenarios; verify substantive coverage of the current configuration/operation contract under §§16.2–16.4 without reconstructing unavailable numbering.

- Common metadata-driven typed condition builder and evaluation service. No hardcoded customer-specific conditions or arbitrary executable PHP/JS/SQL/shell/runtime queries. Development registers authorized field references, types, supported operators, classification, permitted sources and applicability. Existence of a field is not usage authority. Extend only via controlled registration.
- Explicit Unconditional mode: no additional business predicate; independent event, policy, purpose, business eligibility, authorization, consent, preference, validity and entitlement requirements remain. Conditional mode: nonempty valid registered expression; invalid/missing expression never silently becomes unconditional.
- Controlled nested AND/OR/NOT groups; deterministic, bounded evaluation, no side effects. Types/operators include supported Boolean, integer/decimal, monetary, text, enum, date/datetime, duration, UUID/reference, collection and nullable checks; exact per-field compatibility rather than universal operator availability. Distinguish null, missing, false, zero and empty. Apply the mandatory India-only and INR-only monetary boundary in Master §6B. Reject non-INR monetary operands and unsupported conversion or unsafe type coercion; preserve exact monetary semantics and approved UTC/IST regionalization.
- Event-time data is the ordinary default under registered contract; explicitly supported current data may be retrieved only within authorized scope. No arbitrary fallback between sources. Current permission, clearance, tenant, consent and other restrictions still apply. Historical authority never authorizes current disclosure.
- Evaluation outcomes Matched, Not Matched and Indeterminate are not lifecycle states. Missing/invalid/unauthorized data is not guessed. NOT must not convert unknown to authorized match; use deterministic logical semantics while security/contract validation failure fails safely. Separate policies remain independent unless a shared invalid/security condition affects them.
- Condition is part of immutable Policy Version; validate before publishing/activation; impact-review removed/incompatible fields. Preserve actual evaluation version/source/context/outcome; technical retry does not silently reevaluate original business predicate or alter historical semantics. New authorized occurrence/re-evaluation separate. Conditions do not self-schedule, repeat or create business effects. Preview is authorized sample-data only or appropriately protected data; no real delivery, charges or unauthorized inference from evaluation/diagnostics.

Mandatory semantic acceptance coverage includes unconditional with independent gates, empty conditional rejection, AND/OR/NOT/nested evaluation, null/missing/zero/false distinctions, exact decimal and currency handling, operator validation, denied sensitive/cross-tenant fields, source basis, current revocation, immutable versions, removed field impact, safe preview, arbitrary code rejection, complexity limits, retry history, inactive policy, independent policies and no repeated send merely because a condition remains true. **Complete the exact required rule and scenario mapping under §16; semantic coverage is not proof of exhaustive acceptance.**

## 6. Decision 12.05 — Recipient Types, Selectors and Dynamic Resolution (Option C)

- The approved recipient selector families are Specific/Selected User, Role, Designated Administrator, Actor/Subject, Record, Assignment, Context, Workflow and External. Resolve static or dynamic selectors only through the registered capabilities applicable to the exact event, purpose and context. A registered selector family does not make every operation, relation, field or endpoint eligible. Apply the declared event-time or current-data basis and current eligibility revalidation; no arbitrary endpoint or automatic recipient fallback. Exact per-family supported operations, authority, precedence and matrices remain subject to §16.
- Common, configurable, extensible recipient resolution for internal and eligible external recipients. Support static and dynamic registered selectors; no module-specific recipient engines or hardcoded customer selections. Module Recipient Capability Inventory is mandatory; development defines known supported selector families, context, purpose, required eligibility and data access. Runtime configures registered capabilities, not arbitrary executable queries.
- Candidate identification, recipient authorization, consent/preference, channel selection and endpoint eligibility are independent. A role, ownership, mapping, hierarchy or provider relationship is not itself disclosure authority. Preserve account context and tenant boundaries; external recipient need not have a CBMS login but must satisfy the authorized purpose and applicable identity/destination verification and consent governance.
- Resolve eligible recipients under current rules; selection must not bypass central authorization, Direct Deny, delegation, clearance, scope, data protection or entitlement. Supported references may include specifically selected eligible identities, eligible role-based or record-context recipients and dynamic registered relationships; do not assume a selector exists simply because it is technically possible.
- Apply deterministic deduplication for the same legitimate delivery purpose; preserve distinct policies, purposes and expressly selected channels. Recipient identity and channel destination are separate; do not merge separate accounts merely because they represent the same person. Missing or ambiguous identity/destination does not authorize arbitrary replacement.
- New independent occurrences may resolve a new eligible recipient set; technical retry or same-purpose fallback cannot silently add recipients to the finalized plan. Current recipient and endpoint authority must be revalidated before delivery. Preview, candidate lists, diagnostics and counts must not leak unauthorized data.

**Required completeness:** Apply the Option C contract, mandatory Recipient Capability Inventory and the current selector families and operation/authority contract in §16.5. The historical approval recorded 65 rules and 40 scenarios; resolve any substantive missing mandatory behavior under §16.3. Register the actual supported event-specific selector capabilities during authorized delivery. Do not infer executable selector capability or recipient authority from a similar model.

## 7. Decision 12.06 — Channel Catalogue and Extensibility (Option B)

- One common database-driven, extensible Channel Catalogue independent of Provider definitions, sender identities, provider connections and business modules. Each channel has registered capabilities, supported content formats, destination types, evidence, compatibility and security restrictions. New executable channel support requires controlled extension; catalogue registration is not activation or provider qualification.
- Common architecture covers Email, SMS, WhatsApp, In-app, Mobile Push and Desktop Push. Web Push, RCS, Truecaller and other future technologies may be added through appropriate contracts and qualification; no automatic activation. Internal In-app delivery need not use an external provider. Push delivery and authenticated In-app content access are distinct.
- Channel choice must satisfy purpose, recipient, applicable preferences/consent, endpoint, content and commercial eligibility; provider eligibility applies where the channel uses an external provider, as specified in §§12.6–12.8 and 16.6–16.7. Availability is not permission. Stable Core No-URL/No-Link and protected authentication delivery restrictions apply regardless of channel; future channel features cannot override them.
- Channel-specific templates, content types, encoding, formatting, length, media, applicable provider external registration, actual delivery evidence and device exposure must be validated independently. Provider-independent business code and common channel integration contracts are mandatory. New channel capability must not require rewriting unrelated modules.
- Distinguish Channel Catalogue and Channel Contract Version lifecycles. Immutable versioned contracts, independent activation, current compatibility and retained history remain mandatory.

### 7.1 Channel Catalogue lifecycle

Initial Draft; terminal Archived. Four states and six non-self transitions. Catalogue registration is not live activation.

| From | Allowed destinations |
|---|---|
| Draft | Active, Archived |
| Active | Inactive, Archived |
| Inactive | Active, Archived |
| Archived | None |

### 7.2 Channel Contract Version lifecycle

Initial Draft; Published and Discarded are terminal. Three states and two non-self transitions. Published contracts are immutable; publication does not independently authorize live delivery or activate the Channel.

| From | Allowed destinations |
|---|---|
| Draft | Published, Discarded |
| Published | None |
| Discarded | None |

All transitions remain subject to current registered capability, governing authority, applicability, required impact review, compatibility, independent qualification, security and audit. Only an eligible Active Channel and compatible applicable published contract may serve; historical contract references remain intact. Inactive or Archived does not authorize automatic replacement, historical rewriting or deletion. Verify all sixteen lifecycle checks for each definition. Together these definitions comprise seven states and eight non-self transitions.

**Required completeness:** Apply both lifecycle transition matrices and the current operation/authority contract in §16.6. The historical approval recorded 60 rules and 40 scenarios; resolve any substantive missing mandatory behavior under §16.3, and bind the exact applicable registered operations and qualification evidence before affected channel operations are exposed.

## 8. Decision 12.07 — Provider Management, Routing and Failover

The following invariants and §§8.1–8.3 govern provider management, routing and failover. Apply §16.7 engineering checks before affected operations are exposed.

- Separate Channel, Provider Definition, Provider Connection, Sender Identity, External Registration, Route and their configuration/contracts. One Provider may offer multiple channels and multiple independently authorized connections/senders. Shared connection requires explicit authorized applicability, commercial eligibility, sender isolation and multi-tenant usage rights; no cross-tenant data or credential sharing.
- Use registered provider adapters with verified capability, current connection/route eligibility, provider-specific templates and external registration compatibility, secure credentials, actual evidence capabilities and independent qualification. A provider approval is not CBMS authorization or consent. No mandatory stable-core provider dependency. Supported account/sender/route configuration should not require business-code changes; new technical capability requires an adapter or registered extension.
- Keep independently configured multi-channel delivery, same-provider retry, same-channel provider failover and channel fallback distinct. Automatic failover and automatic channel fallback are Disabled by default. No blind retry, failover or fallback when prior dispatch outcome is uncertain. Require trustworthy evidence the prior attempt cannot subsequently deliver, plus current authority, validity, recipient/endpoint/consent, provider compatibility and budgets before a new attempt. Same-channel failover uses another Attempt under the same logical Delivery; fallback uses independently related Delivery and channel-compatible Message, never a different recipient.
- Resolve eligible routes deterministically from registered configuration: filter by exact purpose, channel, provider, connection, sender, route, current authority, consent, entitlement and all independent eligibility conditions; use explicit configured priority followed by a stable deterministic tie-break among otherwise equally eligible candidates where the registered selection contract permits it. Do not use tie-breaking to resolve contradictory configuration, unknown eligibility, invalid sender rights or an uncertain prior attempt. Missing or conflicting applicable authority fails closed. The same selection mechanism does not authorize automatic failover or channel fallback. Independent sender, provider/connection and purpose eligibility; provider-specific error normalization and delivery evidence. Provider accepted is not delivered. External callback authenticity/context binding, deduplication, reconciliation and actual commercial evidence are independent. Provider outage/health is an operational condition, not automatic catalogue lifecycle mutation.
- Distinguish provider attempt, actual usage and charges, entitlement reservation and customer billable usage. Do not automatically charge the customer per attempt or assume failed/unknown attempt has no cost. Preserve authorized financial history, current commercial rules and controlled reconciliation. No unapproved pricing units or plan changes.
- Route/connection/provider changes and historical evidence must be independently governed; protect credentials, apply current restrictions and preserve immutable historical references. Do not automatically use a replacement provider or route after reactivation, restore revoked credentials, or bypass actual sender/registration restrictions. Validate fallback cycle prevention, cumulative recovery budget and already-selected destination/channel duplication per 12.12.

Apply CPR.R001–R035, CPR.S001–S035, five independent lifecycle definitions and §16.7. Actual provider qualification and exact source/test binding remain required.

### 8.1 Independent provider configuration contract

**Approved initial credential route (AR-02).** Before ordinary first-account provisioning, validate the exact required protected-purpose route using CPR.R003–R010, R014 and applicable Group 04 proof/credential rules. The governing authorized onboarding operation establishes the required exact route applicability without requiring the new Administrator to log in. Main Portal governs protected INS and Main Portal regular User delivery, initial Sub-Portal Administrator delivery and direct Customer initial delivery; the eligible current Primary Service Provider governs initial indirect Customer delivery under explicit approved purpose-bound authority, without Customer-internal administrative authority or credential access. For subsequent Provider/Customer accounts use the applicable authorized Provider/Organization route; Distributor/Shop-associated Users use the Organization Customer context. Connection ownership, sender/brand mandate, route applicability and cost attribution remain independent: use only actually qualified shared or owned connection, sender, required registration, template, recipient/purpose, external usage rights, applicable entitlement and current authority. No guessed sender, automatic upstream brand fallback, exposure of shared secrets, unapproved charge or separate engine. The initial onboarding Trial/selected Plan under [Master §14.8](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#148-trial-and-initial-commercial-activation-1107) supplies applicable actual entitlement; ensure qualified protected-purpose route before commit, commit any required applicability references atomically with provisioning under IAP; no new unrelated provider prerequisite. Dispatch ordinary credential proof only after verified commit; existing INS staged protected proof is unchanged. Missing required qualification denies affected creation, external failure after commit leaves the same account Pending Verification; reconcile uncertainty, revalidate current route/proof and use only authorized existing retry/resend with same committed User Code. Preserve OTP limits, No-URL, actual attempt/usage/cost and independent accepted commercial attribution; no charge merely from delivery attempt. No changes to ordinary or protected purpose rules beyond this scoped coordination.

**CPR.R001.** Maintain five independent configuration definitions: Provider Definition, Provider Connection, Sender Identity, External Registration and Route. Each has UUID v7, exact owner/context, immutable semantic identity, current version/generation and separate state. Provider Definition describes registered adapter capability; it does not hold tenant credentials.

**CPR.R002.** Development registers executable adapters and capability contracts. Explicitly authorized Main Portal catalogue administration governs Provider Definition metadata and lifecycle; runtime configuration cannot create arbitrary executable adapter, endpoint or code. Registration starts Draft, never grants live use.

**CPR.R003.** Connection binds one registered Provider Definition and external account/project/region/environment as required by adapter, exact credential references and authorized owner. Provider/Organization/local configuration only within explicit existing Group 12 applicability and guardrails; provider relationship alone is not customer internal authority.

**CPR.R004.** Sharing requires explicit eligible applicability, connection owner authorization, actual external usage rights, independent sender/purpose, commercial limits and isolated data/credentials. Shared connection is not a public connection; credentials never disclosed to consuming contexts.

**CPR.R005.** Sender binds exact channel, external identity, authorized owner/brand and eligible connection compatibility, actual usage rights and permitted purpose. Sender identity and brand are independent of connection ownership; no guessed identity, platform fallback or impersonation.

**CPR.R006.** Register exact external registration/verification identity, provider/connection/channel/sender or template relation as adapter requires, owner, permitted purpose, environment and evidence reference. Required registrations must be individually current and valid; nonapplicability must be justified by registered capability.

**CPR.R007.** Route binds exact channel, purpose, applicable context, connection, sender and required registrations/compatible contract; identify priority and permitted recovery policy. Changing semantic identity creates distinct record; permitted configuration edits produce immutable version under existing common configuration governance.

**CPR.R008.** Each of five definitions has four states Draft, Active, Inactive, Archived and six non-self transitions as matrix below. Only Draft is initial; Archived terminal. Independent state, no cascading state mutation or automatic activation from dependency; effective serving requires all relevant states and qualification.

**CPR.R009.** Authorized owner edits Draft through registered typed contract; validation does not activate. Active/Inactive configuration changes use separately governed immutable effective versions with impact review, not in-place mutation of used versions. No added independent version lifecycle; reuse common configuration contracts.

**CPR.R010.** Draft or Inactive to Active requires current governing authority, applicable configured approval, valid dependencies, exact qualified version and actual external rights. Require effective bounded parameters and independent purpose/consent/entitlement prerequisites when serving. State activation is not delivery, consent or authority.

**CPR.R011.** Active to Inactive blocks new serving through that exact record immediately at committed effective cutoff, including cached routes and queued dispatch. Impact review and existing restriction authority apply; no automatic alternate dispatch or cancellation of already externally committed effects.

**CPR.R012.** Draft/Active/Inactive to Archived is terminal. Require exact governing authority, dependency/pending-work review and preserved audit/attempt evidence. Archive blocks new selection, cannot resurrect credentials, destroy history or automatically substitute a replacement.

**CPR.R013.** Parent or related record state/qualification loss makes dependent serving ineffective without rewriting independent states. Restoration requires current full revalidation and any applicable restoration restrictions; no automatic record activation, resend or silent route rebinding.

**CPR.R014.** Maintain independent evidence keyed to exact record/version/generation, channel, external environment, adapter and purpose: method, actual result, checked time, required validity/recheck deadline, evidence reference. Operational qualification is not a configuration lifecycle. Absent, expired, contradictory or unverifiable evidence denies affected serving.

**CPR.R015.** Treat outage, circuit state, quotas, rate limit, registration verification and credential validity as independent current operational facts, not lifecycle states. Observe actual health without modifying configuration. Unknown eligibility is not eligible; health recovery alone does not trigger resend.

**CPR.R016.** Use qualified protected secret management, least-privilege access, encryption where appropriate, no raw credential in API/UI/log/export or plain configuration. Separate credential reference and generation from public metadata; runtime consumers only retrieve exact necessary material.

**CPR.R017.** Authorized exact connection secret rotation validates replacement and atomically fences old generation for new dispatch. Any overlap for provider compatibility is bounded, explicitly qualified and never extends revoked dispatch authority. Failed replacement preserves eligible old credential only if not compromised/revoked.

**CPR.R018.** Compromised credential or revoked sender/registration immediately fences new sends independent of lifecycle state; revoke externally where authorized and verify outcome. Preserve authenticated receipt reconciliation via independently eligible evidence mechanism, not revoked sending authority.

**CPR.R019.** Connection/identity/registration tests must be purpose-bound, exact environment, authorized and auditable. No implicit real customer send or billing; if external effect or cost unavoidable require independent authorized test scope, recipient and budget before execution.

**CPR.R020.** Only registered adapter endpoints and compatible transport; reject arbitrary URL, redirects to unapproved destination and unsafe network targets. Verify TLS, bounded timeout/payload and safe errors. Human-facing No-URL remains independent of machine webhook endpoints.

**CPR.R021.** Derive event/purpose/context and recipient from authorized immutable plan, exact channel/template and current independent consent/entitlement/identity. Never accept caller-provided provider or sender as authority.

**CPR.R022.** Filter all eligibility conditions before configured priority; use stable registered tie-break only among otherwise equivalent eligible candidates. Contradictory configuration or unknown eligibility cannot be cured by priority or tie-break. No route results in safe non-serving outcome.

**CPR.R023.** Persist exact Delivery, Message, Attempt, route version, credential generation and idempotency reference before external dispatch. Serialize claim and revalidate authority/current cutoff immediately before dispatch admission. An external call already admitted before cutoff may be in flight; do not falsely assert cancellation or exactly-once effect.

**CPR.R024.** Same-provider retry is independently configured under 12.12 with bounded budget/backoff and actual provider contract. Ordinary automatic external retry, failover and fallback remain Disabled by default; independently approved protected-purpose rules remain applicable; no retry merely because transient error or missing receipt.

**CPR.R025.** Only separately authorized eligible recovery after trustworthy proof earlier attempt cannot subsequently deliver; another Attempt under same Delivery, same finalized recipient/channel, compatible authorized sender and remaining budget. No automatic cross-brand fallback.

**CPR.R026.** Separate related Delivery and compatible Message for same finalized recipient, independently eligible channel/template/consent/route; prevent cycles, duplicate destination and budget excess. No arbitrary recipient or automatic identity change.

**CPR.R027.** Awaiting Evidence and uncertain outcomes use existing 12.11/12.12 rules; no new lifecycle for retry or health. No blind retry/failover/fallback, replacement, inferred success/failure or zero cost. Authorized reconciliation uses actual provider evidence and bounded inquiry.

**CPR.R028.** Authenticate registered provider callback with actual contract, verify exact external account/connection/attempt correlation, schema and bounded payload, replay protection and idempotent processing. Callback endpoint or external ID alone is insufficient.

**CPR.R029.** Provider accepted/queued/sent is not delivered; map actual authoritative evidence to existing 12.11 transitions. Contradictory or out-of-order evidence does not regress terminal state; retain discrepancy and reconcile without duplicate send.

**CPR.R030.** Provider attempt, external usage/charge, reservation and customer billable usage remain independent. Group 11 governs allocation, settlement and ledger; no automatic charge per attempt or inferred zero cost; deduplicate actual financial effects.

**CPR.R031.** Initial setup/OTP/recovery/security communications use existing independent purpose-specific eligibility, approved channels and no-link requirements; never ordinary preference, failover or provider rule as authentication proof. A qualified route is not proof delivery or verification.

**CPR.R032.** Current eligible provider/organization brand and truthful lawful sender mandate required at each send; no peer/upstream identity disclosure, fallback or unauthorized redirect. Provider migration fences old generation and pending send; preserve actual delivery evidence.

**CPR.R033.** Register exact logical resource/action for each applicable configuration, qualification, secret, route, recovery and evidence operation; Normal/Sensitive per Group 06, classification independent. Require current authority/affected scope, applicable configured approval, clearance and audit; no universal approval floor or relationship-derived grant.

**CPR.R034.** Record actual actor/source, target/context, version/generation, operation, reason, result and non-secret evidence, including security rejection as required. Group 13 controls retention and disposal; ordinary hard delete prohibited, legal hold preserved.

**CPR.R035.** Verify all five lifecycle definitions and all sixteen lifecycle checks per definition, exact operation matrix, actual provider-specific capability/rights, callback, secure secret storage, concurrency and fault injection. Apply ASVS and independent coverage; no provider purchase, implementation or runtime certification by documentation.

### 8.2 Lifecycle and operation matrices

Apply the following identical state graph independently to each of Provider Definition, Provider Connection, Sender Identity, External Registration and Route. State transitions do not grant actor authority. Initial Draft; terminal Archived; four states and six non-self transitions per definition.

| Definition | Initial | States | Allowed non-self transitions | Terminal |
|---|---|---|---|---|
| Provider Definition | Draft | Draft, Active, Inactive, Archived | Draft→Active/Archived; Active→Inactive/Archived; Inactive→Active/Archived | Archived |
| Provider Connection | Draft | Draft, Active, Inactive, Archived | Draft→Active/Archived; Active→Inactive/Archived; Inactive→Active/Archived | Archived |
| Sender Identity | Draft | Draft, Active, Inactive, Archived | Draft→Active/Archived; Active→Inactive/Archived; Inactive→Active/Archived | Archived |
| External Registration | Draft | Draft, Active, Inactive, Archived | Draft→Active/Archived; Active→Inactive/Archived; Inactive→Active/Archived | Archived |
| Route | Draft | Draft, Active, Inactive, Archived | Draft→Active/Archived; Active→Inactive/Archived; Inactive→Active/Archived | Archived |

| Operation | Applicable source | Result | Mandatory guard |
|---|---|---|---|
| Register definition / create configuration | None | Draft | Registered definition; exact owner and typed contract; no live use |
| Edit metadata / configure draft | Draft | Draft | Exact owner, current permission; no executable change or used-version rewrite |
| Validate / qualify / test | Draft, Active, Inactive | Unchanged | Independent qualified evidence, explicit authorized test effect/cost; no activation |
| Select compatible effective version | Draft, Active, Inactive | Unchanged | Version immutable, current authority/approval, impact review and fencing |
| Activate / reactivate | Draft, Inactive | Active | All relevant prerequisites and qualification; no automatic dependency activation |
| Deactivate | Active | Inactive | Exact authority, reason, pending-work fencing; no alternate dispatch |
| Archive | Draft, Active, Inactive | Archived | Terminal, impact review, preserve evidence |
| Rotate / revoke secret or registration | Draft, Active, Inactive | Unchanged | Protected authority, current generation; security revocation independent of record state |
| View / history / export | All eligible states | Unchanged | Exact scope, clearance, protected projection; no credential disclosure |
| Resolve / dispatch | All applicable records Active | Unchanged | Full current route eligibility; durable attempt and cutoff |
| Retry / failover / fallback | All new selected dependencies Active | Unchanged | Existing delivery/attempt lifecycle, proof of non-delivery, independent recovery authority |
| Receive evidence / reconcile | Any state of referenced configuration | Unchanged | Independently authenticated evidence for existing attempt only; no new serving |
| Ordinary delete / revive terminal | Any | Forbidden | Group 13 governed disposal only; no terminal reactivation |

Exact actor matrix: Main Portal authorized catalogue authority governs Provider Definition; development registers executable capabilities. The explicitly eligible configuration owner and governing authority under §4 govern the other four definitions; the narrowly bounded pre-installation console authority in [Group 04 §11](04-Authentication-and-Security.md#11-decision-0410--protected-first-installation) may establish only the eligible initial Main Portal configurations and proof/qualification routes required for that exact installation, with no ordinary dispatch before Installed. No provider, ownership, hierarchy or sharing relationship creates implied grant. Registered security/system operations may fence eligibility or process authenticated existing-attempt evidence, never activate configuration or grant new dispatch. Actual provider ownership/verification is independent of CBMS permission. Use configured approval where applicable and the common operation contract. Every actor/record/state combination not authorized by these independent conditions is denied.

#### Configuration-specific operation applicability

This matrix refines the common operation and authority matrix above; it does not introduce additional states, permissions, approval floors or an alternative selection mechanism. Apply the common lifecycle, exact scope, version, current qualification, audit and existing approval conditions to every applicable cell. Any operation not applicable to the definition or not expressly authorized is denied.

| Definition | Create/configure and qualify | Activate/reactivate gate | Dependency loss / security action |
|---|---|---|---|
| Provider Definition | Registered executable adapter and capability contract; authorized Main Portal metadata only (CPR.R002, R009, R014) | Exact registered compatible adapter and capability evidence | Block dependent serving without rewriting related record states; no runtime adapter registration (CPR.R013, R015) |
| Provider Connection | Exact external account/environment, owner, usage rights, credential references and sharing constraints (CPR.R003–R004, R016–R019) | Qualified exact generation and current external rights | Fence revoked/compromised credentials or ineligible versions; independently reconcile existing attempts (CPR.R017–R018, R028) |
| Sender Identity | Exact channel, owner/brand, compatible connection and sender mandate (CPR.R005, R032) | Current sender rights and qualification | Fence affected use; no sender substitution, impersonation or upstream-brand fallback |
| External Registration | Exact external identity, relation, purpose, environment and validity evidence (CPR.R006, R014) | Current required registration and applicable external constraints | Fence invalid/expired/revoked registration; preserve external evidence and do not infer restoration |
| Route | Exact channel, purpose, context, connection, sender, required registrations, compatible contract and priority (CPR.R007, R021–R022) | All relevant dependencies independently Active and qualified; valid registered selection and recovery configuration | Fence new dispatch; no automatic alternate selection or resend on loss or restoration (CPR.R011–R013, R023–R027) |

For applicable Indian bulk SMS, qualification under CPR.R005–R006, R014, R019 and R031–R032 must verify actual Principal Entity, registered header, registered content template, required identifiers and applicable consent/usage rights under current TRAI/TCCCPR and access-provider rules. Validate the exact channel, purpose and sender/brand against the registered evidence, including OTP where applicable. Missing, expired or inconsistent required registration denies affected dispatch; this is not a new CBMS lifecycle or consent rule. See [TRAI Advice to Senders](https://www.trai.gov.in/advice-to-senders). Provider-specific delivery evidence must distinguish acceptance, sending, delivery and failure according to the qualified adapter contract (for example, [Twilio message status](https://www.twilio.com/docs/messaging/api/message-resource)); this reference is illustrative, not provider selection or procurement.

### 8.3 Acceptance scenarios and delivery mapping

| Scenario | Verification | Expected result | Requirement | Package |
|---|---|---|---|---|
| CPR.S001 | Independent identities | Register five records; substitute any parent/context or reuse conflicting identity; reject and preserve separation. | CPR.R001 | 05A,06C,06D |
| CPR.S002 | Provider catalogue authority | Register unsupported adapter or runtime executable endpoint; deny; supported registered Draft is non-serving. | CPR.R002 | 05A,06C,06D |
| CPR.S003 | Connection ownership | Create own eligible connection; try peer tenant, foreign account or unregistered region; deny. | CPR.R003 | 05A,06C,06D |
| CPR.S004 | Shared connection | Two eligible contexts use separately qualified senders; unlisted third denied; no secret exposure. | CPR.R004 | 05A,06C,06D |
| CPR.S005 | Sender identity | Attempt sender substitution or cross-brand use; deny even with active connection. | CPR.R005 | 05A,06C,06D |
| CPR.S006 | External registration | Expired/wrong template registration denied; supported channel with documented N/A can qualify. | CPR.R006 | 05A,06C,06D |
| CPR.S007 | Route identity | Change priority through eligible version; replace sender/context by distinct eligible route; reject silent rewrite. | CPR.R007 | 05A,06C,06D |
| CPR.S008 | Lifecycle shared contract | Execute all 30 edges with appropriate actor; verify all forbidden edges, initial states and terminal finality. | CPR.R008 | 05A,06C,06D |
| CPR.S009 | Draft configuration | Edit draft; attempt destructive edit of used version; reject; validate eligible new version. | CPR.R009 | 05A,06C,06D |
| CPR.S010 | Activation | Activate without evidence or inactive prerequisite; reject; valid exact record only becomes Active. | CPR.R010 | 05A,06C,06D |
| CPR.S011 | Deactivation | Deactivate connection while queued dispatch; new send blocked; in-flight evidence still reconciled. | CPR.R011 | 05A,06C,06D |
| CPR.S012 | Archival | Archive active route with in-flight attempt; retain reconciliation only; reject reactivation. | CPR.R012 | 05A,06C,06D |
| CPR.S013 | Dependency changes | Reactivate provider; inactive connection stays inactive; stale qualification still denies. | CPR.R013 | 05A,06C,06D |
| CPR.S014 | Qualification record | Replay stale sandbox evidence for live route or change credential generation; deny. | CPR.R014 | 05A,06C,06D |
| CPR.S015 | Health and limits | Simulate outage and recovery; configuration unchanged and no unsolicited resend. | CPR.R015 | 05A,06C,06D |
| CPR.S016 | Secret protection | Inspect projections, logs, exports, exceptions and cross-context secret access; no disclosure. | CPR.R016 | 05A,06C,06D |
| CPR.S017 | Credential rotation | Rotate with concurrent worker; old generation cannot initiate new send; failure does not revive revoked secret. | CPR.R017 | 05A,06C,06D |
| CPR.S018 | Revocation and reconciliation | Revoke during unknown attempt; prohibit resend; accept only verified eligible evidence. | CPR.R018 | 05A,06C,06D |
| CPR.S019 | Provider test | Test button on unqualified route cannot send arbitrary customer message or incur unapproved charge. | CPR.R019 | 05A,06C,06D |
| CPR.S020 | Registered egress | Try unregistered endpoint, redirect or invalid TLS; fail safely. | CPR.R020 | 05A,06C,06D |
| CPR.S021 | Selection inputs | Tamper route ID or context in queued job; reject. | CPR.R021 | 06D |
| CPR.S022 | Deterministic routing | Two equal valid routes deterministic; conflicting configuration or missing priority denied. | CPR.R022 | 06D |
| CPR.S023 | Dispatch fence | Race route revoke vs dispatch admission in both orders; inspect actual evidence. | CPR.R023 | 06D |
| CPR.S024 | Retry policy | Default failure does not resend; authorized retry with proven non-delivery and current eligibility only. | CPR.R024 | 06D |
| CPR.S025 | Same-channel failover | Confirmed non-delivery vs timeout; former eligible only if policy enabled; wrong brand rejected. | CPR.R025 | 06D |
| CPR.S026 | Channel fallback | Fallback loop, consent withdrawn, new recipient and duplicate endpoint all rejected. | CPR.R026 | 06D |
| CPR.S027 | Uncertain outcome | Timeout, crash after external call, lost response and exhausted inquiry preserve unknown. | CPR.R027 | 06D |
| CPR.S028 | Callback verification | Forged, valid wrong account, duplicated and late callback tests; no foreign effect. | CPR.R028 | 06D |
| CPR.S029 | Outcome truth | Accepted receipt does not mark Delivered; late conflicting receipt retained for review. | CPR.R029 | 06D |
| CPR.S030 | Commercial accounting | Unknown delivery with actual provider charge; no duplicate charge or unsupported refund. | CPR.R030 | 06D,07D |
| CPR.S031 | Protected purpose | Try email link, unauthorized OTP channel or consent override; deny. | CPR.R031 | 06D |
| CPR.S032 | White Label | Migrate provider during queue; deny old sender and preserve history; no automatic rebrand/send. | CPR.R032 | 06D,09D,10B |
| CPR.S033 | Permission and approval | Role label, provider relationship, stale approval, missing clearance and cross-context target denied. | CPR.R033 | 06D |
| CPR.S034 | Audit and history | Archive, export, legal hold and credential cleanup preserve necessary independent evidence. | CPR.R034 | 06D |
| CPR.S035 | Exposure and acceptance | Verify each registered capability against actual isolated qualified route, all state combinations and required evidence before serving. | CPR.R035 | 11A,11B |

Every scenario includes applicable positive, negative, exact authority/context, race/replay, safe error, durable outcome and audit checks. Apply all sixteen lifecycle verification checks to each of the five definitions (80 checks); exhaustively test each permitted and forbidden transition and actor boundary. CPR is the current normative provider-specific rule set. Exact actual adapter, configuration limits, qualified endpoints and source-linked verification evidence are established at the applicable package.

Engineering references: [OWASP Secrets Management](https://cheatsheetseries.owasp.org/cheatsheets/Secrets_Management_Cheat_Sheet.html), [ASVS 5.0 Configuration](https://github.com/OWASP/ASVS/blob/master/5.0/en/0x22-V13-Configuration.md), [Amazon SES verified identities](https://docs.aws.amazon.com/ses/latest/dg/verify-addresses-and-domains.html), [Twilio secure webhooks](https://www.twilio.com/docs/usage/webhooks/webhooks-security), [Twilio outbound status](https://www.twilio.com/docs/messaging/guides/outbound-message-status-in-status-callbacks), [Microsoft Retry pattern](https://learn.microsoft.com/azure/architecture/patterns/retry). Provider examples are not vendor selection or procurement authorization.

## 9. Decision 12.08 — Universal Message Template, Language and Content Architecture (Option C)

### 9.1 Common architecture, applicability and development contract

- One universal database-driven, versioned, reusable, secure, channel-neutral template catalogue and rendering engine. Separate Module, Resource, Action, Operation, Event, Purpose, Policy, Template, Variant, Message, Channel and Delivery identities. A template is not a trigger, condition, recipient selector, provider router, authorization decision or business operation.
- Configure actual customer message content, branding and supported formats without source-code changes; no hardcoded customer templates. Development-defined content/security contracts and registration remain authoritative. All Modules integrate through common contracts; new fields/channels/formatting capabilities require controlled extensions, not rewriting existing modules.
- Mandatory Template and Content Capability Inventory for each applicable Module, Resource, Action/Operation, Event and Purpose: registered field identity, data type/source/classification, recipient and channel applicability, required/optional/prohibited content, formatting, missing-value handling, protected fields and acceptance. Condition/payload availability does not imply external disclosure. Do not require a template for every channel/customer/value combination, but establish all known required capabilities and explain non-applicability.
- Stable UUID v7 Logical Template ID, unique code in authorized namespace, English friendly name/description, never repurpose identity. Applicability may be platform-, module-, resource-, operation-, event- or purpose-specific, or explicitly compatible common template; not all references mandatory for every purpose. Multiple templates per module/resource/event/recipient/purpose supported. Reuse only with verified compatibility; copying creates independent Draft and does not track later source edits. Catalogue registration/applicability does not imply automatic selection or activation.
- Apply 12.03 governance: Independent, Inherited Default and Centrally Managed, governed versioned local overrides and exact authorization/context. Explicit per-channel eligible template and language configuration in ordinary policies. Deterministic resolution; no arbitrary fallback based on name/module similarity. Missing or conflicting configuration fails safely. Distinct policies can choose distinct templates.

### 9.2 Channel-specific variants and final language governance

| Channel | Registered components and constraints |
|---|---|
| Email | Subject, body, permitted formatting/branding and attachments |
| SMS | Text, parameters, encoding, length, applicable sender/registration references |
| WhatsApp | Supported structured header/body/footer, parameters, language, permitted media and external registration |
| In-app | Supported title/body and authenticated content access |
| Mobile/Desktop Push | Supported title/body and device-/lock-screen-/shared-device exposure controls |
| Future channels (including RCS, Truecaller, Web Push) | Explicit registered content/format/security capability; no automatic activation |

Variants are independent; a channel's template cannot be transformed arbitrarily for another channel. Use explicitly eligible compatible variants. Required content may not be silently truncated to meet format limits. Media and attachments are default-denied unless explicit purpose, contract, channel and disclosure authority permit them. External registration and internal template validity are independent.

**Final language rule (12.08 rules 41–45 and 12.09 cross-impact):** English-only application UI. English permanently remains the Default AND Preferred Communication Language. No user/entity-configurable alternative default or preferred language, and no recipient Marathi/Hindi/other-language preference. Explicitly configured non-English channel/language variants for specific purposes remain supported; selecting such a variant is not changing the default/preference. Automatic translation and unapproved fallback prohibited; automatic language fallback default Disabled. Any expressly governed alternative variant must comply with the fixed English default/preference and approved purpose selection, not automatically infer recipient language. Each variant independently validated and published; translation cannot change business values, purpose or required meaning. This final rule governs all relevant examples, acceptance criteria and configuration UI.

### 9.3 Secure rendering, protected purpose and branding

- Use only registered eligible variables under Event/Purpose/Recipient/Channel contracts; authorized event-time or explicitly supported current data, no unauthorized source fallback. Apply current central authorization, scope, deny, clearance, tenant and data protection. No arbitrary code, SQL, external data retrieval or uncontrolled expressions; controlled formatting/optional content only, no independent business mutation/condition execution.
- Missing/invalid/unauthorized required field blocks live delivery; governed optional omission only, not to conceal security violations. Distinguish null/zero/false/empty/missing/invalid/unauthorized. Regionalization and exact formatting. Validate channel encoding, escaping, sanitization, injection protection, size, required content and final rendered output.
- Configurable ordinary templates versus Protected Purpose Templates. Authentication proof, OTP, credential setup and recovery maintain approved purpose-specific security, including Email-only initial temporary password. Mandatory protected content/fields/semantics and allowed channels cannot be changed by unauthorized customization. Secret values limited to authorized purpose-specific rendering/delivery; never ordinary preview/history/logs/reports/exports.
- Absolute No-URL/No-Link Stable Core on all human-facing template source, substituted output, actions, encoded/shortened/deep links, QR codes resolving to URL, media, branding and attachments; provider transformations and tracking links must also comply. System-to-system endpoint URLs are separate. A noncompliant route is ineligible. Prevent indirect normal/sensitive disclosure from existence, selection, content, outcomes, diagnostics or inference. No executable content/uncontrolled HTML/scripts.
- Authorized context-specific branding (business name/logo/greeting/signature/footer/layout); no impersonation or misleading sender. Branding, sender identity and purpose independent. Where external registration is required by the registered channel/provider contract, its reference must bind exact template variant version, applicable connection/provider, channel, sender, language and purpose; parameter mapping and compatibility verified. Internal In-app does not require external registration. External approval does not grant CBMS permission. Retry/failover/fallback independently verify external registration and content compatibility.

### 9.4 Lifecycles and matrices

Logical Message Template: initial Draft; terminal Archived. States Draft, Active, Inactive, Archived. Six transitions: Draft→Active/Archived; Active→Inactive/Archived; Inactive→Active/Archived. Active permits eligible live selection/rendering/dispatch; Inactive prohibits new live rendering/dispatch; Archived final, no reactivation. Already-dispatched evidence can be reconciled separately.

Variant Version: initial Draft; terminal Published and Discarded. Three states, two transitions: Draft→Published/Discarded. Independent stable variant identity per authorized context/channel/language; UUID v7 version ID; one effective Published version per variant. Publishing does not activate parent. Published immutable; content/variables/format/language change requires new Draft. Other variants unaffected. Activation/reactivation/publication/effective selection subject to current authority, applicability, validation and compatibility.

| Logical Template operation | Draft | Active | Inactive | Archived |
|---|---|---|---|---|
| Authorized view/history | Yes | Yes | Yes | Yes |
| Create/edit draft variant; add channel/language variant | Yes | Yes | Yes | No |
| Publish/select eligible effective version | Yes | Yes | Yes | No |
| Sample preview | Yes | Yes | Yes | No |
| Activate | Yes | No | Yes | No |
| New live selection/rendering/dispatch | No | Yes | No | No |
| Deactivate | No | Yes | No | No |
| Archive | Yes | Yes | Yes | No |
| Ordinary hard delete | No | No | No | No |

| Variant Version operation | Draft | Published | Discarded |
|---|---|---|---|
| Authorized view/history | Yes | Yes | Yes |
| Edit content/variables/format | Only under eligible non-Archived Logical Template | No | No |
| Validate/sample preview | Yes, non-Archived Logical Template only | Read-only, non-Archived Logical Template only | No |
| Publish/discard | Yes; publication only under non-Archived Logical Template | No | No |
| Select effective | No | Eligible only under non-Archived Logical Template | No |
| New live rendering | No | Effective and eligible, Active Logical Template only | No |
| Ordinary hard delete | No | No | No |

Rendering record retains template/variant/version, channel, language, branding, policy and content contract references without needless sensitive values. Existing messages and delivery records not rewritten on version change. Pending retries revalidate current eligibility, no silent replacement or auto-resend. Review dependencies, overrides, provider registrations and pending work before changes. Rendering outcomes (not states): Rendered, No Eligible Template, No Eligible Language Variant, Missing Required Data, Invalid Configuration, Content Rejected, Access Rejected, Indeterminate. Safe sample preview/validation does not cause delivery, charges, business mutation or unauthorized disclosure. Apply authorization, approvals, audit, tenant isolation, entitlement, atomicity, idempotency, concurrency and resource controls. Both lifecycles require 16-point verification; seven states/eight transitions/32 checks.

### 9.5 Approved acceptance scenarios (50; final language semantics applied)

| ID | Scenario | Expected result | Canonical requirement locator(s) |
|---|---|---|---|
| 01 | New template | Independent stable identity | §9.1 |
| 02 | Conflicting code | Reject | §9.1 |
| 03 | Multiple module templates | Supported | §9.1 |
| 04 | Multiple resources in module | Separate applicability | §9.1 |
| 05 | Resource operations/events | Explicit references | §9.1 |
| 06 | Multiple templates per event | Independent eligible use | §9.1 |
| 07 | Compatible reuse | Authorized reuse | §9.1 |
| 08 | Incompatible resource/event | Reject use | §9.1 |
| 09 | Copy template | Independent Draft, original unchanged | §9.1 |
| 10 | Email | Eligible subject/body | §9.2; §7 |
| 11 | SMS | Eligible text/encoding/parameters | §9.2; §7 |
| 12 | WhatsApp | Eligible structured content/parameters | §9.2; §7 |
| 13 | In-app | Eligible independent format | §9.2; §7 |
| 14 | Mobile/Desktop Push | Independent exposure restrictions | §9.2; §7 |
| 15 | New channel extension | No unrelated module rewrite | §9.2; §7 |
| 16 | Unapproved cross-channel use | Reject | §9.2; §7 |
| 17 | English default/fixed purpose selection | Eligible variant | §9.2 final language rule |
| 18 | Non-English recipient preference requested | Reject; English permanently preferred | §9.2 final language rule |
| 19 | No recipient preference configured | English remains default/preferred | §9.2 final language rule |
| 20 | Required variant unavailable | No unapproved fallback | §9.2 final language rule |
| 21 | Explicitly authorized alternative language variant | Use only within final fixed language governance | §9.2 final language rule |
| 22 | Translation changes required semantics | Validation fails | §9.2 final language rule |
| 23 | Unregistered variable | Validation fails | §9.3 bullets 1–2 |
| 24 | Required field missing | Block rendering | §9.3 bullets 1–2 |
| 25 | Authorized optional field missing | Safe omission | §9.3 bullets 1–2 |
| 26 | Zero vs missing | Distinct semantics | §9.3 bullets 1–2 |
| 27 | Unauthorized sensitive field | Block | §9.3 bullets 1–2 |
| 28 | Condition field lacks template authority | No disclosure | §9.3 bullets 1–2 |
| 29 | Cross-tenant variable | Block | §9.3 bullets 1–2 |
| 30 | PHP/SQL/script execution | Block | §9.3 bullets 1–2 |
| 31 | URL in template source | Validation fails | §9.3 bullet 4; CPR.R020 |
| 32 | URL in substituted value | Final content rejected | §9.3 bullet 4; CPR.R020 |
| 33 | Provider adds tracking link | Route ineligible | §9.3 bullet 4; CPR.R020 |
| 34 | Required OTP field removed | Reject | §9.3 bullet 3; Group 04 |
| 35 | Real OTP in ordinary preview | No disclosure | §9.3 bullet 3; Group 04 |
| 36 | Unapproved attachment/media | Block | §9.2; §9.3 bullet 2 |
| 37 | Unauthorized branding | Block | §9.3 bullet 5; CPR.R032 |
| 38 | SMS encoding/length incompatible | Safe failure or eligible variant | §9.2; §9.3 bullets 2, 5; CPR.R006, R025–R026 |
| 39 | Provider registration incompatible/missing | Route ineligible | §9.2; §9.3 bullets 2, 5; CPR.R006, R025–R026 |
| 40 | No compatible failover template | No unauthorized failover | §9.2; §9.3 bullets 2, 5; CPR.R006, R025–R026 |
| 41 | Template selection missing | Safe configuration failure | §9.1 bullet 5 |
| 42 | Draft live rendering | Block | §9.4 |
| 43 | Published version directly edited | Block | §9.4 |
| 44 | SMS Marathi purpose variant changed | Other variants unchanged; English default/preferred unchanged | §9.4 |
| 45 | Inactive template new dispatch | Block | §9.4 |
| 46 | Archived reactivation | Block | §9.4 |
| 47 | New version; old pending message | No silent replacement | §9.4 |
| 48 | Preview | No actual delivery/charges | §9.4; §9.3 bullet 3 |
| 49 | Module inventory incomplete | Acceptance incomplete | §9.1 bullet 3; §15.3 inventory 6 |
| 50 | Sensitive inference from content/existence | Prevent | §9.3 bullet 4; §14.3 |

## 10. Decision 12.09 — Preferences, Consent and Security Notifications (Option C)

### 10.1 Independent preferences and purpose governance

- Common database-driven preference and consent architecture for all current/future modules/channels. Policy, preference, consent, recipient eligibility, disclosure and communication basis separate; none grants permission, scope, clearance, approval or entitlement. Mandatory Preference, Consent and Communication Governance Inventory defines registered purpose classification (optional/required), eligible preferences, recipient/endpoint/channel, consent and independent basis, warning requirements, withdrawal/pending/failure handling and verification.
- Purpose categories include ordinary business, administrative, workflow, commercial and security notifications, protected authentication proofs, credential setup, recovery and explicitly required communications; extensible registered purposes, not a closed list. Administrator cannot turn an optional message into a protected mandatory communication by labeling it Security/Mandatory; requires approved requirement and registered contract.
- Eligible internal recipients manage own independent account-context preferences; eligible external recipients may manage supported preferences without login using secure identity verification. Global, Module, Resource, Event, Purpose, Channel and Event+Channel levels subject to registered capability. Inherit/Not Configured (default), Allow, Disable are configuration values, not lifecycle states. Broad applicable Disable cannot be bypassed by specific Allow; explicit change to broad restriction required. User preference cannot enable unselected/unavailable channels; business policy cannot bypass optional Disable or fabricate preferences. Accounts of same person remain independent.
- English remains permanent default and preferred language; no configurable non-English recipient preference. Specific purpose variants in other languages remain supported under 12.08; no automatic translation/unapproved fallback. No language preference control that changes English priority.

### 10.2 Consent

- Consent independent of Allow/inherit, relationship, contact availability, silence, account creation or ambiguous checkbox. Require current valid consent for consent-required purpose; registered purpose and applicable external requirements determine consent versus independent authorized basis. Protected proof/credential/required communication has its approved independent basis; do not fabricate consent.
- Scope: recipient identity, business and sender context, purpose, channel and applicable endpoint, statement version, source, effective time, validity, evidence and withdrawal references. No automatic transfer across purpose/channel/business/sender/endpoint/provider changes, and no scope enlargement by new capability. Valid representation/evidence mandatory before recording on behalf of another.
- Recipient may inspect and withdraw applicable consent securely. Grant and withdrawal are distinct authorized facts; broad withdrawal cannot be bypassed by older narrow grant. Expiry effective at actual deadline regardless of worker delay. New consent after withdrawal is independent grant, not rewriting old evidence. Endpoint change does not transfer prior endpoint-specific consent. Retain necessary evidence with access protection/minimization and Group 13 retention/disposal.
- Consent evaluation outcomes: Valid Consent, No Consent, Withdrawn, Expired, Scope Mismatch, Indeterminate, Not Required (not lifecycle states). Not Required comes from approved purpose contract, never arbitrary administrator bypass. Missing/conflicting/indeterminate evidence cannot satisfy consent requirement. Opt-out/preferences/confirmation cannot violate No-URL rule; use secure approved non-link mechanisms or route is ineligible if external mandatory requirements conflict.

### 10.3 Security and authentication

- Security event, audit, ordinary security notification and protected mandatory communication separate. Ordinary Security Notifications configurable; disabling does not stop security recording, authentication controls or audit. Important configurable security purposes require authorized Warning + Confirmation + Audit before disabling. Recommendation to keep enabled does not publish/activate policy.
- OTP, credential setup, verification and recovery proof independent of optional preferences. Initial temporary password Email-only; administrative recovery follows separate approved credential process. **Successful Administrative Recovery and Designated Administrator Recovery require actual security event, audit and a separate required Security Communication Intent for affected Account.** Attempt delivery if otherwise eligible authorized destination exists; cannot be disabled by ordinary optional preference. No consent/channel/endpoint/security bypass. Notice contains no OTP, temporary password or recovery secrets. No eligible destination or failure → controlled handling and audit; completed valid recovery not automatically reversed. Required attempt is not guaranteed receipt.
- Account state, purpose, contact eligibility and current authority independently evaluated; no blanket assumption all purposes allowed/denied because account locked/suspended/etc. Device notification permission, registration, account binding, preference and consent independent. Shared desktop cross-account disclosure prohibited.
- Dispatch, retry, failover and fallback revalidate current eligibility/consent/preferences; no historical authority. Withdrawal or Disable blocks new applicable work. Already accepted external dispatch is reconciled, cancellation only if supported/authorized, no guarantee of recall. New grant/restoration does not auto-send past work. Secure concurrent withdrawal/dispatch with current boundary check, atomicity and fencing, preserve actual evidence.
- Revision/source/actor/effective time/audit for configuration and consent; no policy version rewrite. Safe sample previews no real delivery/charge/mutation/disclosure. Validate Indian and provider-specific requirements at actual use; do not infer unverified legal requirements.

### 10.4 Operation matrix (no new lifecycle)

| Operation | Governance |
|---|---|
| View own preferences | Authorized context |
| Change own optional preferences | Applicable capability/authority |
| Reset preference | Explicit default/Inherit |
| Grant on behalf of another | Only verified representation/evidence |
| Record new grant | Authorized process and evidence |
| Withdraw consent | Eligible recipient or authorized process |
| Destructive rewrite of evidence | Prohibited |
| Regrant | New independent record |
| Evaluate effective consent | Authorized purpose and context |
| View historical evidence | Independent access authority |
| Retain/dispose personal data | Applicable retention/protection |

### 10.5 Approved acceptance scenarios (40)

| ID | Scenario | Expected result | Canonical requirement locator(s) |
|---|---|---|---|
| 01 | New account | Inherit preferences | §10.1 bullet 3; §10.4 |
| 02 | Disable all optional | Applicable optional blocked | §10.1 bullet 3; §10.4 |
| 03 | Disable one module | Other independent modules unaffected | §10.1 bullet 3; §10.4 |
| 04 | Resource/event preference | Applicable scope only | §10.1 bullet 3; §10.4 |
| 05 | SMS off, In-app on | SMS blocked, eligible In-app allowed | §10.1 bullet 3; §10.4 |
| 06 | Broad Disable, specific Allow | Broad restriction applies | §10.1 bullet 3; §10.4 |
| 07 | Channel not selected by policy | No activation | §10.1 bullet 3; §10.4 |
| 08 | Policy enabled, preference disabled | Optional blocked | §10.1 bullet 3; §10.4 |
| 09 | Two Organization accounts | Independent preferences | §10.1 bullet 3; §10.4 |
| 10 | Allow, no required consent | Block | §10.2 bullets 1–2, 4 |
| 11 | Valid matching consent | Continue checks | §10.2 bullets 1–2, 4 |
| 12 | SMS consent for WhatsApp | Block absent independent eligibility | §10.2 bullets 1–2, 4 |
| 13 | Wrong purpose | Scope mismatch | §10.2 bullets 1–2, 4 |
| 14 | Wrong Organization | Block | §10.2 bullets 1–2, 4 |
| 15 | Administrator grants without evidence | Reject | §10.2 bullets 1–2, 4 |
| 16 | New channel | No auto-consent | §10.2 bullets 1–2, 4 |
| 17 | Withdrawal | Block applicable new dispatch | §10.2 bullets 3–4 |
| 18 | Regrant | Independent grant | §10.2 bullets 3–4 |
| 19 | Consent expired | Ineligible despite worker delay | §10.2 bullets 3–4 |
| 20 | Mobile number changed | No automatic transfer | §10.2 bullets 3–4 |
| 21 | Ambiguous evidence | Safe failure | §10.2 bullets 3–4 |
| 22 | Optional off; security event | Event and audit preserved | §10.3 bullet 1 |
| 23 | Important security notification disabled | Warning, confirmation, audit | §10.3 bullet 1 |
| 24 | Ordinary security disabled | No applicable optional notification | §10.3 bullet 1 |
| 25 | Optional off; login OTP | Independent OTP available | §10.3 bullet 2; Group 04/05 |
| 26 | Initial temporary password via WhatsApp | Email-only rule enforced | §10.3 bullet 2; Group 04/05 |
| 27 | Administrative Recovery success | Required intent | §10.3 bullet 2; Group 04/05 |
| 28 | Designated Administrator Recovery success | Required intent | §10.3 bullet 2; Group 04/05 |
| 29 | No eligible recovery destination | Controlled failure; no arbitrary destination | §10.3 bullet 2; Group 04/05 |
| 30 | Recovery notice contains OTP | Reject | §10.3 bullet 2; Group 04/05 |
| 31 | Withdrawal before pending dispatch | Block new dispatch | §10.3 bullet 4; CPR.R023–R027 |
| 32 | Disable before retry | Block applicable optional retry | §10.3 bullet 4; CPR.R023–R027 |
| 33 | Fallback missing required consent | Block | §10.3 bullet 4; CPR.R023–R027 |
| 34 | Provider accepted before withdrawal | Record real outcome | §10.3 bullet 4; CPR.R023–R027 |
| 35 | Consent restored | No auto-resend | §10.3 bullet 4; CPR.R023–R027 |
| 36 | OS permission off | Device delivery ineligible | §10.3 bullet 3 |
| 37 | URL-based opt-out | Block under Stable Core | §10.2 bullet 4 |
| 38 | Preview | No real delivery/charges | §10.3 bullet 5 |
| 39 | Inventory incomplete | Module acceptance incomplete | §10.1 bullet 1; §15.3 inventory 7 |
| 40 | Withdrawal/dispatch race | Current eligibility and safe concurrency | §10.3 bullet 4; CPR.R023 |

## 11. Decision 12.10 — Immediate, Scheduled, Reminder and Digest Notifications (Option B)

### 11.1 Timing types and registered contracts

- One common independent database-driven Timing/Scheduling/Reminder/Digest engine. No arbitrary code/SQL/cron or business mutation, approval or renewal. New capability development-controlled; supported configuration without source changes. Every applicable module registers its known timing, source, reference fields/type, data basis, recurrence, continuation/stop, aggregation, validity, frequency, misfire, pending work, limits and acceptance in the mandatory eighth Inventory.
- Six main Timing Types: Immediate, Delayed, Scheduled, Recurring, Reminder, Digest. Each effective policy has one main type; separate policies for multiple timing requirements per event. Reminder offsets/repeat parameters and Digest window/dispatch parameters independent. Ordinary default Immediate (no configured delay, not synchronous or guaranteed immediate delivery; no auto-activation).
- Delayed uses authorized reference instant/duration, default actual Event Time, not worker processing time. Scheduled fixed date/time or registered Business Date/Date-time, Before/On/After offset; absent/invalid reference fails, never guess current date. Time-based evaluation requires authorized registered read-only retrieval or genuine supported system event; no fictitious business success event.
- Recurrence: daily, weekly, monthly, yearly, selected weekdays/month days, fixed intervals and registered extensions. Explicit start/end or authorized continuing recurrence and safe frequency limits. Calendar days vs fixed durations distinct. Invalid calendar date default Skip; explicit last-day or registered alternative. Use original calendar/interval anchor; no worker drift. Business date change requires pending impact review/revalidation, no duplicate old/new schedule.
- UTC infrastructure, ISO 8601 UTC API, TIMESTAMPTZ instants, DATE date-only, Asia/Kolkata business scheduling/display. English UI/default/preferred permanent. Distinguish actual event time, record time, scheduled-for, eligible-from, expiry, evaluated-at, dispatched-at and outcome-recorded-at. Due time is not authority.

### 11.2 Reminder

- Explicit reference to eligible record/workflow/event/purpose. Initial schedule, offsets, repeat interval, max count, max duration, continuation and stop conditions; finite controlled series and frequency. Current business eligibility for each occurrence; full/partial payment, cancellation, reopening etc use Module's actual Business Semantics, never engine-invented. Unconditional mode does not override mandatory continuation/stop/validity. Stop when no longer eligible; preserve history.
- Reminder, recurring evaluation and retry independent. New eligible occurrence can resolve new recipients/templates according to approved contracts. Technical retry is not a new reminder and does not reset/increase Reminder Count. Policy reactivation, config or worker restart cannot reset series count. New series requires independently authorized new business need. No use of reminders to blind retry unknown dispatch.

### 11.3 Digest

- Common collection of eligible events/items. Explicit collection window, closing/dispatch time, event applicability, grouping, aggregation, recipient, template and bounds. Event-, resource-, module-, context-, recipient-specific and compatible multi-module summaries. Count, sum, min, max, average, grouped/itemized or registered aggregations only per field/purpose compatibility; enforce Master §6B INR-only monetary values. No foreign-currency or mixed-currency monetary totals, implicit conversion or mixed-unit totals without approved unit semantics.
- Each item's authorization, classification, context and recipient eligibility before aggregation; derived result independently protected. No leakage of excluded counts/amounts or inference. Window start inclusive/end exclusive, deterministic membership basis; same event deduped within same logical window/recipient, independent purposes preserved. Closed collection/history not rewritten for late events; explicit authorized late summary/next processing or diagnostic. Empty digest default Skip; No Activity only explicit eligible configuration, no leakage.
- Size/item/segment limits; segments linked to logical digest; no unsafe truncation/duplication. Current disclosure revalidation before dispatch; unsafe previously rendered digest blocked, authorized replacement only through independent reprocessing.

### 11.4 Delivery windows, expiry, misfire and pending work

- Optional allowed hours, quiet hours, weekdays, channel/purpose-specific restrictions, registered holiday calendar, recipient timing preferences. Default no additional optional restriction; independent platform/purpose/provider/legal limits remain. Explicit Skip or Defer outside window; stricter valid restrictions apply; defer only to next eligible window within validity. Protected OTP/verification/credential/recovery proofs and mandatory recovery notices cannot be delayed/suppressed/digested by ordinary timing preferences.
- Per-purpose validity, expiry and maximum processing age; existing protected validity unaltered. At expiry no new dispatch; worker delay never extends deadline. Reconcile earlier attempts independently.
- Recurring misfire modes Skip Missed Occurrence (default), Execute Latest Eligible, Bounded Catch-up with explicit count, max age, selection order, eligibility, capacity. Durable already-recorded immediate/delayed/reminder/digest work not discarded as missing recurring occurrence. No flood on restart.
- Timing config subject to 12.03 authority/inheritance/overrides, no hierarchy/mapping/ownership/provider-derived rights. Part of immutable Policy Version. Validate contracts, dates, calendars, frequency, validity and compatibility before publication/activation. Pending Retain, Cancel or Reschedule with impact review, references to old and replacement occurrence, original history immutable. New effective policy governs new occurrences; retain only where currently eligible; reactivation/restoration not auto-execute old work. Current consent/authority/business/module/entitlement restrictions enforced.
- Stable UUID v7 occurrence/digest identities and logical idempotency, durable event/commit, atomic claims and fencing; preserve source/version, original due/evaluation times, outcome/reason/audit without unnecessary secrets. Retry does not add recipients. Revalidate current independent eligibility and the continued applicability of the registered condition contract. Technical retry preserves the original predicate evaluation/version and does not recalculate it from changed business data; separately authorized new occurrence or reevaluation uses its own evaluation. Current mandatory continuation, stop, expiry and security restrictions still apply. Unknown outcome no blind recovery. Internal scheduler limits not customer CPU/RAM/I/O subscriptions. Safe schedule/digest/reminder preview no delivery/charges/mutation/disclosure. No independent timing configuration lifecycle: use Policy Version; operational lifecycle in 12.11.

### 11.5 Timing operation matrix

| Operation | Draft | Published | Discarded |
|---|---|---|---|
| Authorized view/history | Yes | Yes | Yes |
| Select timing, schedule, recurrence, reminder, digest | Only under eligible non-Archived Logical Policy | No | No |
| Configure window, misfire, validity | Only under eligible non-Archived Logical Policy | No | No |
| Validate/preview | Only under eligible non-Archived Logical Policy | Read-only historical verification; no live scheduling | No |
| Publish/discard | Publication only under eligible non-Archived Logical Policy; authorized discard of unused draft remains separate | No | No |
| Live scheduling | No | Current eligible version of Active Logical Policy only | No |
| Ordinary hard delete | No | No | No |

### 11.6 Approved acceptance scenarios (60)

| ID | Scenario | Expected result | Canonical requirement locator(s) |
|---|---|---|---|
| 01 | New normal policy | Immediate; no activation | §11.1 bullet 2 |
| 02 | Immediate provider failure | Business transaction preserved | §2 bullet 2; §13.1 bullet 2 |
| 03 | Business rollback | No success event/notification | §2 bullet 2; §13.1 bullet 2 |
| 04 | Event +30 minutes | Correct reference | §11.1 bullet 3 |
| 05 | Delayed worker | Original schedule unchanged | §11.1 bullet 3 |
| 06 | Fixed time | Eligible processing at due time | §11.1 bullet 3 |
| 07 | Due date minus 7 days | Correct calculation | §11.1 bullet 3 |
| 08 | Changed due date | Revalidate pending | §11.1 bullet 3 |
| 09 | Missing required reference | Safe failure | §11.1 bullet 3 |
| 10 | Unsupported timing | Reject configuration | §11.1 bullet 3 |
| 11 | Daily recurrence | Independent eligible occurrences | §11.1 bullet 4; §11.4 bullet 3 |
| 12 | Selected weekdays | Only selected eligible days | §11.1 bullet 4; §11.4 bullet 3 |
| 13 | 31st in 30-day month | Skip default | §11.1 bullet 4; §11.4 bullet 3 |
| 14 | Last day rule | Actual month end | §11.1 bullet 4; §11.4 bullet 3 |
| 15 | Leap year | Correct calendar | §11.1 bullet 4; §11.4 bullet 3 |
| 16 | Late recurring worker | No drift | §11.1 bullet 4; §11.4 bullet 3 |
| 17 | IST to UTC | Accurate instant | §11.1 bullets 4–5 |
| 18 | End boundary | No new ineligible occurrence | §11.1 bullets 4–5 |
| 19 | Arbitrary script/SQL | Reject | §11.1 bullet 1 |
| 20 | Time trigger mutates business | Block | §11.1 bullet 1 |
| 21 | Reminder before/after due date | Approved offsets | §11.2 |
| 22 | Payment complete | Stop ineligible reminders | §11.2 |
| 23 | Partial payment | Registered business contract | §11.2 |
| 24 | Max count | No extra reminder | §11.2 |
| 25 | Reminder expiry | Block new processing | §11.2 |
| 26 | Unconditional but stop met | Block dispatch | §11.2 |
| 27 | Record cancelled | Stop ineligible reminder | §11.2 |
| 28 | Policy reactivated | No auto-reset count | §11.2 |
| 29 | Retry | No reminder count increment | §11.2 |
| 30 | New eligible reminder | New authorized evaluation | §11.2 |
| 31 | Multiple daily items | Authorized digest | §11.3 |
| 32 | Duplicate event | No duplicate membership | §11.3 |
| 33 | Event at window end | Correct single window | §11.3 |
| 34 | Compatible multi-module | Allowed | §11.3 |
| 35 | Only 10 of 25 authorized | Only 10 disclosed | §11.3 |
| 36 | Sensitive aggregate inference | Block | §11.3 |
| 37 | Incompatible units/currency | No unauthorized aggregation | §11.3 |
| 38 | Empty digest | Skip default | §11.3 |
| 39 | Late event | Approved handling; no rewrite | §11.3 |
| 40 | Size limit exceeded | Safe segmentation/failure | §11.3 |
| 41 | Optional during quiet hours | Configured skip/defer | §11.4 bullets 1–2 |
| 42 | Window crosses midnight | Correct evaluation | §11.4 bullets 1–2 |
| 43 | Deferred work expired | No dispatch | §11.4 bullets 1–2 |
| 44 | OTP in quiet hours | Protected timing | §11.4 bullets 1–2 |
| 45 | Required recovery notice | No optional block | §11.4 bullets 1–2 |
| 46 | Recurrence missed in outage | Skip default | §11.4 bullet 3 |
| 47 | Latest eligible mode | Only latest eligible | §11.4 bullet 3 |
| 48 | Bounded catch-up | Within limits | §11.4 bullet 3 |
| 49 | Existing immediate work late | No misfire deletion | §11.4 bullet 3 |
| 50 | Worker after expiry | Block new dispatch | §11.4 bullet 2 |
| 51 | Consent withdrawn | Block applicable dispatch | §11.4 bullet 4; §10.3 bullet 4 |
| 52 | Recipient access revoked | No disclosure | §11.4 bullet 4; §10.3 bullet 4 |
| 53 | Cross-tenant config | Block | §11.4 bullet 4; §10.3 bullet 4 |
| 54 | Provider/mapping/owner claims authority | No automatic grant | §11.4 bullet 4; §10.3 bullet 4 |
| 55 | Published timing directly edited | Block | §11.4 bullet 4; §4.2 |
| 56 | Reschedule | Old history and replacement reference | §11.4 bullet 4; §4.2 |
| 57 | Concurrent workers | No duplicate occurrence | §11.4 bullet 5; §12 |
| 58 | Unknown provider outcome | No blind retry/failover | §11.4 bullet 5; §12 |
| 59 | Preview | No delivery/charge/mutation | §11.4 bullet 5; §12 |
| 60 | Timing inventory incomplete | Module acceptance incomplete | §11.1 bullet 1; §15.3 inventory 8 |

## 12. Decision 12.11 — Notification, Message and Delivery Lifecycles (Option C)

### 12.1 Independent records and state ownership

Five common Operational Lifecycles are approved. A business event is an immutable actual occurrence; schedule definition uses policy version lifecycle; Reminder Series has identity/count/eligibility, its occurrences use common Schedule Occurrence lifecycle; Digest Execution reuses Schedule Occurrence and Intent; Rendered Message is immutable content, not a second delivery state machine; Evidence is append-only facts; Read/Unread is interaction state/preference, not Delivery Lifecycle; aggregate status is derived. These are logical records, not a mandate for separate physical tables. Registered lifecycle metadata may be DB-backed, but executable semantics/state transitions cannot be invented by runtime administrators. All modules reuse them and register Lifecycle and Outcome Capability Inventory (ninth inventory), including actual commit semantics, identities, completion/suppression/cancellation/expiry, evidence capability, current eligibility, recovery, audit and verification. No state grants authorization or changes a business lifecycle.

| Lifecycle | States | Non-self transitions | Initial | Terminal |
|---|---:|---:|---|---|
| Schedule Occurrence | 7 | 10 | Pending | Completed, Skipped, Cancelled, Expired, Failed |
| Digest Collection | 3 | 2 | Open | Closed, Cancelled |
| Notification Intent | 7 | 10 | Pending | Completed, Suppressed, Cancelled, Expired, Failed |
| Delivery | 8 | 17 | Pending | Completed, Suppressed, Cancelled, Expired, Failed |
| Delivery Attempt | 5 | 5 | Prepared | Closed, Cancelled |
| Total | 30 | 44 | | |

The following matrices specify all 44 approved non-self transitions. Every omitted destination is prohibited. Terminal states cannot reopen. All transitions require authorized actor/service, applicable current context, integrity, evidence and audit. Historical evidence review is not state reopening.

### 12.2 Schedule Occurrence

| State | Meaning |
|---|---|
| Pending | Evaluation due or awaiting due time |
| Processing | Authorized evaluation claimed |
| Completed | Evaluation and necessary next work durably committed |
| Skipped | Authorized skip or evaluation yields no eligible work |
| Cancelled | Authorized cancellation permanently ends occurrence |
| Expired | Evaluation validity elapsed |
| Failed | Definite failure, permitted recovery exhausted/unavailable |

| From | To | Preconditions |
|---|---|---|
| Pending | Processing | Due time reached, eligible claim, current validity |
| Pending | Skipped | Approved skip/misfire decision |
| Pending | Cancelled | Valid cancellation before evaluation |
| Pending | Expired | Validity elapsed |
| Processing | Pending | Safe reevaluation, no duplicate work risk |
| Processing | Completed | Durable commit of evaluation and necessary work |
| Processing | Skipped | Determinate no eligible next work |
| Processing | Cancelled | Effective cancellation, no successful materialization |
| Processing | Expired | Validity elapsed, no successful materialization |
| Processing | Failed | Definite failure, permitted recovery unavailable |

Uncertain internal commit must be reconciled, not guessed failed; it is not an added lifecycle state. Completed does not mean delivered. Reminder Count consumed once per authorized materialized intent, not per technical retry; skipped evaluations without intent do not count as sent reminders; evaluation opportunities/frequency/validity independently bounded. No unauthorized reset.

| Operation | Pending | Processing | Terminal |
|---|---|---|---|
| Authorized view | Yes | Yes | Yes |
| Claim | Yes | No | No |
| Execute evaluation | No | Yes | No |
| Controlled safe retry | No | Eligible | No |
| Cancel/expire | Yes | Eligible | No |
| Reconcile internal outcome | If needed | Yes | Evidence review only |
| Rewrite original schedule/reopen/hard delete | No | No | No |

### 12.3 Digest Collection

Open = collect eligible items within authorized membership boundary. Closed = membership fixed; no further item admission. Cancelled = permanently invalidated for new digest execution. Initial Open; terminal Closed and Cancelled. Open→Closed at authorized closing boundary; Open→Cancelled on authorized cancellation/permanent invalidation. Worker delay does not extend collection. Closed is not delivered; retain original membership references while filtering actual authorized disclosure before aggregation/dispatch. No closed history rewriting, reopening or arbitrary hard deletion.

| Operation | Open | Closed | Cancelled |
|---|---|---|---|
| View | Yes | Yes | Yes |
| Add eligible item | Yes | No | No |
| Validate membership | Yes | Read-only | Read-only |
| Close/cancel | Yes | No | No |
| Use for eligible digest execution | No | Yes | No |
| Modify closed collection/reopen/hard delete | No | No | No |

### 12.4 Notification Intent

Pending = planning/materialization due; Processing = resolve recipients and delivery requirements; Completed = full authorized delivery plan and work durably materialized; Suppressed = determinate policy/eligibility prohibition; Cancelled = authorized planning stopped; Expired = materialization validity elapsed; Failed = definite failure with recovery exhausted.

| From | To | Preconditions |
|---|---|---|
| Pending | Processing | Current eligibility, authorized claim |
| Pending | Suppressed | Determinate applicable prohibition |
| Pending | Cancelled | Valid cancellation |
| Pending | Expired | Validity elapsed |
| Processing | Pending | Safe recovery, no successful materialization established by evidence |
| Processing | Completed | Complete plan and required work durably committed |
| Processing | Suppressed | No communication eligible after valid evaluation |
| Processing | Cancelled | Effective cancellation, no successful materialization |
| Processing | Expired | Effective expiry, no successful materialization |
| Processing | Failed | Definite failure, recovery unavailable |

An intent references authorized source event/occurrence, policy version or protected purpose. Provisional/batch materialization cannot dispatch before plan finalization; incomplete work safely disabled upon terminal failure/cancellation. Completed requires full plan, not partial batches, and does not mean all deliveries succeeded. Finalized recipient set immutable; only linked authorized fallback to same recipient allowed, not adding recipients. Independent existing delivery work remains governed by its own lifecycle after Intent completion.

| Operation | Pending | Processing | Terminal |
|---|---|---|---|
| Authorized view | Yes | Yes | Yes |
| Claim planning | Yes | No | No |
| Resolve recipients/materialize plan | No | Yes | No |
| Controlled safe retry | No | Eligible | No |
| Cancel/expire | Yes | Eligible | No |
| Modify finalized recipient set/reopen/hard delete | No | No | No |

### 12.5 Immutable rendered Message

Independent content identity with exact template, variant, version, channel, language, purpose, recipient and content contract references. No duplicated Draft/Sent/Read/Failed state machine. Technical retry preserves actual original semantics; provider-specific encoding via registered adapter only. New reminder or fallback uses eligible new message; correction/replacement uses independent authorized reprocessing and original linkage, never silent rewrite/resend. Current disclosure revocation blocks old message. Protected authentication material not permanently retained in ordinary immutable content/history; approved independent retention and secret boundaries remain.

### 12.6 Delivery

| State | Meaning |
|---|---|
| Pending | Eligible processing or dispatch due |
| Processing | Rendering/routing/dispatch work claimed |
| Awaiting Evidence | Final required evidence incomplete; accepted awaiting receipt and uncertain dispatch have distinct evidence/reason |
| Completed | Authorized channel/provider completion contract fulfilled |
| Suppressed | Determinate applicable policy/preference/consent/eligibility restriction |
| Cancelled | Authorized cancellation ends future delivery |
| Expired | New delivery validity elapsed |
| Failed | Definite failure; eligible recovery exhausted |

| From | To | Preconditions |
|---|---|---|
| Pending | Processing | Due, eligible, authorized claim |
| Pending | Suppressed | Determinate restriction; no outstanding dispatch |
| Pending | Cancelled | Valid cancellation; no outstanding dispatch |
| Pending | Expired | Expiry; no outstanding dispatch |
| Processing | Pending | Safe retry/deferral; no duplicate risk |
| Processing | Awaiting Evidence | Insufficient final evidence |
| Processing | Completed | Completion criteria fulfilled |
| Processing | Suppressed | Current restriction; no success/outstanding dispatch established |
| Processing | Cancelled | Valid cancellation; no success/outstanding dispatch established |
| Processing | Expired | Validity elapsed; no success/outstanding dispatch established |
| Processing | Failed | Definite failure, recovery unavailable |
| Awaiting Evidence | Pending | Reconciled safe recovery; original attempt cannot subsequently deliver |
| Awaiting Evidence | Completed | Reliable completion evidence |
| Awaiting Evidence | Suppressed | Reconciled, applicable restriction; no success/outstanding delivery |
| Awaiting Evidence | Cancelled | Reconciled, valid cancellation; no success/outstanding delivery |
| Awaiting Evidence | Expired | Reconciled, expired; no success/outstanding delivery |
| Awaiting Evidence | Failed | Definite failure, recovery unavailable |

Independent logical Recipient–Channel delivery; one failure does not affect unrelated deliveries. Current recipient, endpoint, permission, clearance, scope, consent, preferences, template and entitlement are checked at processing and final dispatch, together with all applicable sender, provider and route guards for provider-backed dispatch; internal In-app uses its own registered channel/persistence contract. Terminal delivery never reopened. Independent authorized reprocessing linked to original; see 12.12. Same-channel retry/failover uses another eligible Attempt under same Delivery; fallback creates a linked independent Delivery and compatible Message for same recipient; multi-channel originally selected deliveries independent.

| Operation | Pending | Processing | Awaiting Evidence | Terminal |
|---|---|---|---|---|
| Authorized view | Yes | Yes | Yes | Yes |
| Claim processing | Yes | No | No | No |
| Render/prepare attempt | No | Yes | No | No |
| New dispatch | No | Eligible | No | No |
| Controlled retry eligibility | No | Eligible | After reconciliation | No |
| Request cancellation | Yes | Yes | Yes | No |
| Finalize cancellation | Yes | Eligible | Evidence-dependent | No |
| Record authentic evidence | If relevant | Yes | Yes | Yes |
| Reconcile earlier attempt | If needed | Yes | Yes | Evidence only |
| Reopen/hard delete | No | No | No | No |

### 12.7 Delivery Attempt

Prepared = durably recorded, dispatch not begun; Dispatching = authorized external/internal boundary in progress; Awaiting Evidence = final evidence required; Closed = authorized completion outcome recorded; Cancelled = safely cancelled before dispatch. Attempt persisted before dispatch; initial Prepared is not evidence of sending. Each Attempt has stable identity, logical Delivery, the applicable execution contract and an idempotency reference. For external provider-backed dispatch, bind the exact route version, connection and credential generation as required by CPR.R023. For internal In-app persistence, bind the registered internal channel contract and exact recipient/context; no external Provider, Connection, Sender, Registration, Route or credential-generation record is required merely to represent that internal operation.

| From | To | Preconditions |
|---|---|---|
| Prepared | Dispatching | Current eligibility, eligible registered internal execution contract or applicable qualified external route, controlled claim |
| Prepared | Cancelled | Definitively no dispatch started/accepted |
| Dispatching | Awaiting Evidence | Insufficient final evidence |
| Dispatching | Closed | Definite outcome or approved acceptance completion criteria |
| Awaiting Evidence | Closed | Reliable reconciliation evidence or approved acceptance completion criteria |

| Operation | Prepared | Dispatching | Awaiting Evidence | Closed | Cancelled |
|---|---|---|---|---|---|
| View | Yes | Yes | Yes | Yes | Yes |
| Begin dispatch | Yes | No | No | No | No |
| Initial authorized request | No | Yes | No | No | No |
| Cancel before dispatch | Yes | No | No | No | No |
| Record authentic evidence | If relevant | Yes | Yes | Yes | Yes |
| Query/reconcile | No | Yes | Yes | Eligible evidence review | If needed |
| Finalize | No | Yes | Yes | No | No |
| Blind resubmission/reopen/hard delete | No | No | No | No | No |

Attempt Outcomes: Not Dispatched, Confirmed Rejected, Confirmed Non-delivery, Confirmed Delivered, Accepted Without Confirmation, Internally Persisted. Closed does not imply success. An unknown outcome is not definite failure and cannot close on that basis. A rejection does not automatically authorize retry/failover. Dispatching alone does not permit another worker to send; control execution identity and supported idempotency.

### 12.8 Evidence, completion, expiry and concurrent events

- Distinguish Dispatch Submitted, Provider Accepted, Provider Rejected, Delivery Confirmed, Final Non-delivery Confirmed, Internal Persistence Confirmed, Read Confirmed and Outcome Unknown. Delivery Completion Outcomes: Confirmed Delivered, Accepted Without Delivery Confirmation, Internally Persisted. Acceptance without confirmation requires proven acceptance plus registered lack of final receipts or approved observation completion rule; timeout alone never qualifies. UI/report cannot label accepted as delivered.
- Cancellation, expiry, consent withdrawal, authority loss, policy/route restrictions block new affected processing/dispatch at effective boundary. Outstanding uncertain/accepted dispatch remains reconciled; do not assign false terminal outcome. Already-successful dispatch remains actual history. Reconciliation cannot reactivate revoked credentials or create new dispatch. Inquiry limit/deadline ending does not prove success/failure; controlled operational escalation, Group 13 retention. If multiple terminal events apply, use authoritative effective event order and first valid terminal event; ambiguous order not guessed.
- Authentic callbacks bound to connection/context/record, replay-protected and idempotent. Late/duplicate/out-of-order evidence cannot regress lifecycle or double usage. Conflicting evidence reconciled, not last-write-wins. Terminal transition immutable; new authentic evidence may update current evidence summary, not reopen/resend or rewrite historical outcome. If accepted-only completed later receives delivery confirmation, record actual evidence separately.
- In-app persistence distinct from read/unread and business acknowledgment. Mark as Read/Unread does not establish approval, payment or record access; marking unread cannot erase earlier read evidence. Current authenticated access to In-app content revalidated; previously delivered external content not guaranteed retractable.
- Derived aggregate summary accurately distinguishes pending, confirmed, accepted/unconfirmed, internally persisted, failed, suppressed, cancelled, expired and unknown; no independently writable aggregate Delivered state. Count actual logical deliveries separately from attempts; do not count acceptance as confirmed delivery. Protect aggregate inference.
- Each logical record has stable UUID v7 and meaningful idempotency boundaries (schedule series + occurrence, collection + item, source/purpose/policy/occurrence, intent/recipient/delivery purpose/channel, delivery + attempt, connection + receipt identity, billable operation). Atomic durable claims, uniqueness, fencing, supported provider idempotency, controlled concurrency. Expired lease is not proof prior dispatch failed. External API and DB cannot universally share atomic transaction; no unsupported exactly-once external guarantee. No blind recovery under uncertain commit/dispatch. Provider charges and customer billable usage independently evidenced; failed/unknown attempt may cost money.
- Authorized actor/service only for each operation: scheduler, notification worker, rendering, delivery worker, authenticated callback, reconciliation service, scoped operations administrator, recipient own interaction, auditor read-only. No generic manual state edit or force-send. Apply all central authorization, approval, entitlement, tenant, no-URL, English and audit requirements. Ordinary hard delete prohibited; Group 13 authorized retention/disposal independent. Preview/verification no unauthorized external send/charge/mutation.

### 12.9 Mandatory 16-point lifecycle standard (each definition)

1. State inventory.
2. State definitions.
3. Initial state/creation preconditions.
4. Allowed operations by state.
5. Prohibited operations by state.
6. Exact non-self transition matrix.
7. Transition preconditions.
8. Authorized actors/system principals.
9. Manual versus automatic governance.
10. Authorization effects (no implied new authority).
11. Cross-impact/dependent records.
12. Restoration/reopening behavior.
13. Terminal behavior.
14. Pending operations, expiry, cancellation and uncertain outcomes.
15. History and audit.
16. Atomicity, concurrency, idempotency and integrity.

Five definitions × 16 = 80 checks; all 44 valid transitions and prohibited state-changing operations independently tested. The 50 supplemental acceptance scenarios are in §15.4 below under 12.14, not substitutes for these checks.

## 13. Decision 12.12 — Delivery Reliability, Retry, Recovery and Failure Handling (Option C)

### 13.1 Durable work and failure classification

- Common independent database-driven Reliability and Recovery engine for all Modules/Channels/Providers; no duplicate engines or business mutations. Retry, reminder, failover, fallback, reprocessing, reconciliation and escalation distinct. Registered strategies and normalized errors only; runtime cannot invent executable logic. Mandatory tenth Reliability/Recovery/Failure Handling Inventory and verification.
- Required event and business record reliably committed atomically (transactional outbox or equivalent). Rollback produces no fictitious success. Queue or worker memory not sole source of work; recover durable pending work after publication failure, redelivery, crash or restart. Verify internal uncertain commit before retry; acknowledgements consistent with durable completion. External failure after successful business commit does not undo business transaction. Preserve 12.10 validity/misfire governance.
- Normalize provider-specific errors via registered adapter. Distinguish temporary internal/provider failure, rate limit, invalid configuration/credentials, permanent content error, recipient/authorization/consent/commercial restriction, expiry, integrity violation, confirmed non-delivery, uncertain outcome and conflicting evidence. Unknown error not presumed retryable. Reason/outcome not new lifecycle.

### 13.2 Retry and evidence governance

- Separate retry categories for event, schedule evaluation, intent materialization, rendering, delivery, inquiry, callback processing and commercial reconciliation; independent counts and limits. Ordinary External Automatic Retry Disabled, additional retries 0. Protected purpose-specific requirements independent. Safe internal recovery supported with bounded limits. Automatic retry only explicit eligible configuration, failure class, purpose and budget.
- Supported fixed interval, linear, exponential, registered provider-directed delay and controlled extensions. When external automatic retry enabled, ordinary default Exponential Backoff with Bounded Jitter; valid initial/max delay, max attempts/age and deadline must be defined. Persist next retry time; no restart/reload/redelivery resampling; obey verified provider delay without extending original validity. Example delay values not approved universal limits.
- Persist attempt/route/logical identity/idempotency before dispatch. Retry only if trustworthy evidence prior attempt cannot subsequently deliver; timeout, missing response, expired claim or receipt absence not proof. Awaiting Evidence allows reconciliation only, not new dispatch. No blind retry/failover/fallback/replacement. Use authenticated receipts/status inquiry/request or idempotency lookup, commit verification and authorized evidence review. Verify actual provider idempotency scope, validity and behavior; cannot override lifecycle. Inquiry exhaustion not success/failure; escalate and preserve late/conflicting evidence. No terminal history rewrite.
- Counts: internal processing, route evaluation, actual dispatch, same-provider retry, failover, fallback, inquiries, reminder independent. Initial attempt + additional retry count defines potential attempts subject to all gates. Cumulative chain budget across provider/channel/config version/worker/restoration; no reset or circular fallback. Same-channel retry/failover under same Delivery, fallback linked new Delivery+Message. Automatic failover/fallback default Disabled. If originally selected alternative channel already succeeded, do not send duplicate fallback; pending/processing coordinate, unknown reconcile, failed independently qualify. Separate legitimate policy purposes and multi-channel deliveries not deduped away.

### 13.3 Operational protection and administrative recovery

- Common circuit breaker technical modes Closed (normal eligible requests), Open (temporarily block affected requests), Half-open (controlled recovery probes); not added business/notification lifecycle states. Scope outage/rate limit/credential error to affected connection/channel/provider/shared capacity; one invalid recipient or tenant does not disable unrelated contexts. No unauthorized actual customer probe/charge. Provider health is operational fact, not catalogue state mutation.
- Bound internal recovery, route evaluation, external attempts, failover/fallback, inquiry, maximum age and cumulative recovery budget. Safe batch/backpressure, fair context scheduling, controlled restart rate and protected communication priority subject to all independent restrictions. CPU/RAM/I/O/worker/DB limits internal, not unapproved customer subscription limits.
- Operational Review Queue, Dead Letter and Quarantine operational hold (not new lifecycle). Review definite failures, invalid config, unknown/conflicting evidence, integrity or commercial issues; removing hold does not authorize send. Scoped authorized diagnostic/repair/status inquiry/safe recovery/cancellation/reprocessing; no manual force-send, blind retry, historical count reset, evidence-free Delivered mark, terminal reopening. Terminal reprocessing independent linked work, current eligibility and no bypass. Secrets not in diagnostics, dead letters, payloads, UI or reports.
- OTP technical recovery is independent of approved issuance and resend governance. Apply [Group 04 and Master §15.11.1](04-Authentication-and-Security.md) as the controlling OTP contract: default five-minute validity, minimum 60-second resend interval, maximum three resends after initial issuance and five incorrect attempts per issued OTP. The final permitted resend remains usable within its validity and attempt limits; the one-hour block applies when the resend allowance is exhausted and another OTP is required. Technical recovery cannot generate new proof, extend expiry, bypass counters, reactivate revoked proof or bypass security. Initial temporary password remains Email-only.

### 13.4 Commercial integrity and versioning

- Separate entitlement reservation, logical delivery, actual external attempts, provider usage, actual provider charges, customer billable usage and financial reconciliation. Each new attempt checks applicable entitlement/budget. Unknown/failed attempt not assumed zero cost; reservation consume/release only authorized evidence; duplicate callbacks cannot double count. Apply Group 11 ledger/financial correction rules; no new price/refund/billing unit. Provider attempt count not automatic customer charge count.
- Apply 12.03 authority, scope, context, applicability, inheritance, override. Notification-specific retry config part of Policy Version; provider error mapping, connection restrictions, routing and channel recovery their respective approved versioned contracts. Protected purpose contract separate. Published immutable; version changes do not rewrite outcomes/counts or reset budget. Current eligibility revalidated before every new attempt; original semantics preserved.
- Five operational lifecycles of 12.11 unchanged. Retry Scheduled, Retry Exhausted, circuit mode, quarantine, dead letter, provider unavailable, rate limited, reconciliation required are separate operational outcomes/conditions. No new notification lifecycle. Fault injection, crash, redelivery, duplicate callbacks, concurrency and uncertain recovery verification mandatory; no unsupported exactly-once promise. Apply all stable core, central security, audit, tenant and retention constraints.

### 13.5 Reliability operation matrix

| Operation | Eligible internal work | Confirmed safe failure | Unknown dispatch | Completed | Expired |
|---|---|---|---|---|---|
| View | Yes | Yes | Yes | Yes | Yes |
| Internal recovery | Eligible | If applicable | Verify original commit | No | Not for new delivery |
| New external attempt | Eligible | Eligible | No | No | No |
| Failover | Eligible | Eligible | No | No | No |
| Fallback | Authorized | Eligible | No | No fallback for completed delivery; independently authorized originally selected channels or distinct policy purposes are not fallback | No |
| Status inquiry | If needed | Authorized | Yes | Evidence review | Prior attempt only |
| Record evidence/review | Yes | Yes | Yes | Eligible | Eligible |
| Force dispatch/reset history/rewrite outcome/reopen | No | No | No | No | No |

A confirmed failure is not sufficient to override a terminal lifecycle; same record cannot reopen. Independent authorized reprocessing is required where applicable.

### 13.6 Approved acceptance scenarios (50)

| ID | Scenario | Expected result | Canonical requirement locator(s) |
|---|---|---|---|
| 01 | Business + required event commit | Both durable | §13.1 bullet 2; §12.8; CPR.R023 |
| 02 | Rollback | No false success event | §13.1 bullet 2; §12.8; CPR.R023 |
| 03 | Queue publish fails post-commit | Recover durable event | §13.1 bullet 2; §12.8; CPR.R023 |
| 04 | Duplicate queue message | No duplicate processing | §13.1 bullet 2; §12.8; CPR.R023 |
| 05 | Intent materialization crash | Verify commit; recover safely | §13.1 bullet 2; §12.8; CPR.R023 |
| 06 | Crash before acknowledgement | No duplicate materialization | §13.1 bullet 2; §12.8; CPR.R023 |
| 07 | Restart | Pending work preserved | §13.1 bullet 2; §12.8; CPR.R023 |
| 08 | Internal commit uncertain | Reconcile first | §13.1 bullet 2; §12.8; CPR.R023 |
| 09 | Provider unavailable | Completed business safe | §13.1 bullet 2; §12.8; CPR.R023 |
| 10 | Concurrent delivery workers | One authorized dispatch right | §13.1 bullet 2; §12.8; CPR.R023 |
| 11 | New normal external config | Retry Disabled | §13.2 bullet 1 |
| 12 | Definite temporary failure | Authorized recovery only | §13.1 bullet 3; §13.2 bullets 1, 3 |
| 13 | Invalid credentials | No uncontrolled retry | §13.1 bullet 3; §13.2 bullets 1, 3 |
| 14 | Permanent content error | No automatic retry | §13.1 bullet 3; §13.2 bullets 1, 3 |
| 15 | Unknown provider error | No guessed retryability | §13.1 bullet 3; §13.2 bullets 1, 3 |
| 16 | Fixed interval | Configured delay | §13.2 bullets 1–2 |
| 17 | Exponential backoff | Bounded increase | §13.2 bullets 1–2 |
| 18 | Provider retry-after | Respect verified delay; no expiry extension | §13.2 bullets 1–2 |
| 19 | Retry budget exhausted | No extra retry | §13.2 bullets 1–2 |
| 20 | Restart after retry schedule | Persisted time unchanged | §13.2 bullets 1–2 |
| 21 | Timeout after request | Unknown; no blind retry | §13.2 bullet 3; §12.8; CPR.R027–R029 |
| 22 | Acceptance proven | Not falsely delivered | §13.2 bullet 3; §12.8; CPR.R027–R029 |
| 23 | Confirmed success | No duplicate recovery | §13.2 bullet 3; §12.8; CPR.R027–R029 |
| 24 | Final non-delivery | Safe recovery if eligible | §13.2 bullet 3; §12.8; CPR.R027–R029 |
| 25 | Lease expired, outcome unknown | No automatic second dispatch | §13.2 bullet 3; §12.8; CPR.R027–R029 |
| 26 | Duplicate callback | Idempotent | §13.2 bullet 3; §12.8; CPR.R027–R029 |
| 27 | Out-of-order receipt | No lifecycle regression | §13.2 bullet 3; §12.8; CPR.R027–R029 |
| 28 | Conflicting evidence | Reconcile | §13.2 bullet 3; §12.8; CPR.R027–R029 |
| 29 | Inquiry limit, unknown | No invented outcome | §13.2 bullet 3; §12.8; CPR.R027–R029 |
| 30 | Terminal late evidence | Append; transition unchanged | §13.2 bullet 3; §12.8; CPR.R027–R029 |
| 31 | Same-channel failover | Independent attempt, same delivery | §13.2 bullet 4; CPR.R024–R026 |
| 32 | Channel fallback | Linked independent delivery/message | §13.2 bullet 4; CPR.R024–R026 |
| 33 | Alternative already succeeded | No duplicate fallback | §13.2 bullet 4; CPR.R024–R026 |
| 34 | Circular fallback | Publication rejected | §13.2 bullet 4; CPR.R024–R026 |
| 35 | Provider change resets count | Reject | §13.2 bullet 4; CPR.R024–R026 |
| 36 | Tenant connection error | Unrelated tenant safe | §13.3 bullet 1 |
| 37 | Provider outage | Controlled circuit/backpressure | §13.3 bullet 1 |
| 38 | Recovery probe | No unauthorized message/charge | §13.3 bullet 1 |
| 39 | Large restart backlog | Bounded fair processing | §13.3 bullet 2 |
| 40 | Force-send from review queue | Block | §13.3 bullet 3; §10.3 bullet 4 |
| 41 | Consent withdrawn before retry | Block | §13.3 bullet 3; §10.3 bullet 4 |
| 42 | Recipient authority revoked | No disclosure | §13.3 bullet 3; §10.3 bullet 4 |
| 43 | Expired work manual retry | Block | §13.3 bullet 3; §10.3 bullet 4 |
| 44 | Technical retry bypasses OTP limits | Block | §13.3 bullet 4; Group 04 |
| 45 | Revoked/expired proof resend | Block | §13.3 bullet 4; Group 04 |
| 46 | Secret in dead letter/log | Prevent | §13.3 bullet 3; §14.5 bullet 3 |
| 47 | Failed attempt charged | Actual commercial reconciliation | §13.4 bullet 1; Group 11 |
| 48 | Duplicate callback usage | No duplicate | §13.4 bullet 1; Group 11 |
| 49 | Configuration bypasses budget | Block | §13.2 bullet 4; §13.4 bullet 2 |
| 50 | Inventory/verification incomplete | Module acceptance incomplete | §13.1 bullet 1; §13.4 bullet 3; §15.3 inventory 10 |

Controlled verification must inject transaction rollback, queue failure, worker termination, network timeout, concurrent workers, duplicate/out-of-order callbacks, credential revocation, consent-withdrawal race, provider outage, commercial reservation concurrency, restart, cross-tenant failure and expiry boundaries. Use authorized test accounts/destinations and cost controls for actual provider tests; no unauthorized production customer data or messages. Numerical retry limits, circuit thresholds, reconciliation frequency, queue/locking technology and infrastructure sizing remain technical design work, not invented here. Apply Group 14.10: application-wide backend line coverage ≥90% and frontend line, statement, function and branch coverage each independently ≥90%, separate from passing functional tests.

## 14. Decision 12.13 — Notification Security, Authorization, Data Protection and Audit Integration (Option C)

### 14.1 Central authority and tenant isolation

- Reuse the common central RBAC + ABAC authorization, Scope, Direct Deny, delegation, clearance, approval and central audit architecture; no separate module-specific authorization or audit engines. Every configuration, operation, report/export, diagnostic, recovery and history access requires its own applicable permission/scope. Business access, notification configuration and external disclosure are independent. Notification policy, event, template, schedule, delivery or provider connection grants no authority. Ownership, hierarchy, mapping and service-provider relationship do not create automatic access. No bypass of business operations or approval. All business/account/tenant contexts independently isolated.
- Controlled purpose-bound System Execution Principal for background work with authorized event, context, policy version, purpose, data scope and recipient references; never unrestricted access to tenant data. Published business policy independent of original author's personal account; author departure does not automatically deactivate valid business policy, but current authority/applicability must hold. Current recipient authority and data disclosure revalidated.
- Supported security configuration database-driven within Stable Core and development-defined restrictions. Mandatory eleventh Notification Security, Data Protection and Audit Capability Inventory: operations/permissions, classifications, field and recipient disclosure boundaries, sender, channel/provider restrictions, protected content, credentials, diagnostic redaction, audit and verification.

### 14.2 Provider, credential and integration security

- Separate Channel, Provider Definition, Connection, Sender Identity, external registration and route. Multiple authorized connections/senders per provider. Shared connection requires explicit context, applicability, entitlement and sender rights; never shared tenant access. Actual sender/brand/account/agent/registration verified per outbound communication; no cross-context use or impersonation. External provider/network approval not equivalent to internal authority/consent. No named provider is a Stable Core dependency.
- API keys/passwords/access and refresh tokens/service account credentials/webhook secrets independently protected with encryption, controlled key management and least privilege. Existing actual secrets not exposed through ordinary UI/API/configuration response, history, logs, reports, exports or audit. Authorized create, replace, rotate, revoke and connection validation. Revoked/ineligible credentials cannot dispatch; secure transport/authentication mandatory. Exact vault/key technology deferred. Development-defined endpoint validation, SSRF protection, restricted network access; no arbitrary external/internal URL invocation from runtime configuration. Connection test must not disclose secrets, create unauthorized customer messages or incur unauthorized charges.
- Verify external API authentication, encryption, sender registration, tenant isolation, processing/storage/retention/subprocessors, consent and opt-out, webhook authenticity, evidence/reliability, incident response, contract/partner/reselling and multi-tenant SaaS rights, external applicable Indian requirements and commercial terms before live use. No route qualification through marketing claims alone. Health and compliance evidence not new Notification Lifecycle states.

### 14.3 Field, channel and final dispatch protection

- Group 10 Normal/Sensitive Data Classification and clearance independent of Permission Category. Data present in event/condition/record does not authorize content/external disclosure. Explicit field/purpose/recipient/channel contracts; minimum necessary external data. Sensitive clearance does not by itself grant external channel disclosure. Independent normal/sensitive protection against content, timing, counts, digest, notification existence, diagnostics and derived inference. In-app uses current authenticated access; external messages cannot universally be recalled. Push/web/mobile/desktop device-visible content minimized, shared devices and lock-screen exposure controlled. Each new channel requires registered security capability, not universal approval.
- All human-facing content prohibited from containing URL/link (including hyperlinks, shortened/encoded URLs, deep links, URL buttons, URL-resolving QR, provider tracking links, media/attachments). Validate source and rendered content, actions and provider transformations. System-to-system API/webhook endpoints separate. Agent/brand registration URL is not automatically human-facing content authority. If mandatory external human-facing link requirement conflicts with Stable Core, route is ineligible; no automatic waiver. English-only UI and permanent English default/preferred; authorized specific non-English template variants only under final 12.08–12.09 rules.
- Final dispatch checks current recipient authority, context, scope, classification, consent, preference, entitlement, template, endpoint, purpose and validity, and the applicable sender, route and provider controls for external dispatch. Internal In-app persistence uses the registered internal channel contract, exact current recipient/context and authorized content; no invented external dependency or waiver of other guards. Retry, fallback, failover, reschedule, digest, reminder and reprocessing cannot bypass restrictions. Revocation/withdrawal or account ineligibility blocks new disclosure while reconciling prior actual evidence. Protected authentication proof/credential/verification/recovery requirements unchanged.

### 14.4 Webhooks and inbound evidence

- Untrusted inbound requests: supported authenticity verification, signature/token or registered proof, payload schema and size, replay protection and event identity, connection/provider/tenant/logical record binding, idempotent evidence processing and valid lifecycle transitions. A valid URL or external identifier alone is insufficient. Duplicate/late/conflicting receipts cannot regress state or double delivery/usage/billing. Apply authorized reconciliation. Opt-out requests use approved independent consent-withdrawal governance.
- Inbound content or button response cannot automatically authorize business approval/payment/credential change or mutation. Chatbots, conversational business commands and other inbound business operations require separate approved integration architecture; not enabled by this group.

### 14.5 Audit and diagnostics

- Central auditable operations cover policy create/edit/publish/activate/deactivate, configuration/override, condition/recipient configuration, channel/provider registration and lifecycle, connection/routes/credentials, template/variant/version, grant/withdraw/preferences, schedule/cancel/reschedule, delivery/attempt evidence, recovery/reprocessing/reconciliation, security/integrity events, history/report/export and commercial reconciliation.
- Distinguish Audit Trail (actor/action), Notification History (purpose), Delivery History and external Evidence (real outcome), Commercial Ledger, Security Events, technical Logs and Operational Metrics. Necessary audit UUID identity, actor/system principal, context, Resource/Action, record, actual effective time, result/reason, correlation and version references, safe change summary. UTC infrastructure, ISO 8601 UTC API, IST display. No destructive rewrite; controlled correction/new evidence separate. Retention/legal preservation/disposal under Group 13; no indefinite unnecessary retention.
- No OTP, temporary password, password hash, authentication token, API secret, refresh token, signing secret or unnecessary sensitive message content in ordinary logs/audit/reports/exports/retry/dead letter/diagnostics. Mask contact data and sanitize raw provider response as required; backend redaction and access control mandatory (UI masking alone insufficient). Actual credential rotation audit does not reveal old/new values.
- All provider/module integration must pass authorization, isolation, disclosure, secret, webhook, revocation, concurrency/failure and coverage checks. Indian law/telecom/network/provider-specific requirements verified at time of live use; no particular legal interpretation or provider contract is approved without evidence. No new lifecycle under 12.13.

### 14.6 Security operation matrix (roles illustrative, not grants)

| Operation | Authorized configuration administrator | Operations administrator | Recipient | Auditor |
|---|---|---|---|---|
| Configure policy/provider | Authorized | Separate authority only | No | No |
| Replace credential | Separate authority only | Separate authority only | No | No |
| Reveal existing secret through ordinary UI/API, diagnostics or configuration | No | No | No | No |
| View own notification | If applicable | If applicable | Authorized own | Separate authority |
| View delivery diagnostics | Separate authority | Authorized scope | Limited | Separate authority |
| Request safe recovery | Separate authority | Authorized | Registered capability only | No |
| Force-send | No | No | No | No |
| View audit | Separate authority | Separate authority | If applicable | Authorized read-only |
| Rewrite audit | No | No | No | No |

### 14.7 Approved acceptance scenarios (50)

| ID | Scenario | Expected result | Canonical requirement locator(s) |
|---|---|---|---|
| 01 | Business access, no policy permission | Block configuration | §14.1 bullets 1–2 |
| 02 | Policy permission, no disclosure authority | Block disclosure | §14.1 bullets 1–2 |
| 03 | Direct Deny | Block applicable operation | §14.1 bullets 1–2 |
| 04 | Delegation expired | No stale authority | §14.1 bullets 1–2 |
| 05 | Ownership exists | No automatic authority | §14.1 bullets 1–2 |
| 06 | Mapping exists | Independent authorization | §14.1 bullets 1–2 |
| 07 | Cross-tenant configuration | Block | §14.1 bullets 1–2 |
| 08 | Worker accesses arbitrary tenant data | Block | §14.1 bullets 1–2 |
| 09 | Policy author's account deactivated | Independent current policy eligibility | §14.1 bullet 2 |
| 10 | Clearance revoked before dispatch | Block | §14.3 bullet 3 |
| 11 | Multiple provider connections | Governed support | §14.2 bullet 1; CPR.R003–R006 |
| 12 | Shared connection cross-tenant data access | Block | §14.2 bullet 1; CPR.R003–R006 |
| 13 | Another Organization's sender | Block | §14.2 bullet 1; CPR.R003–R006 |
| 14 | RCS agent not verified | Route ineligible | §14.2 bullet 1; CPR.R003–R006 |
| 15 | Truecaller sender not approved | Route ineligible | §14.2 bullet 1; CPR.R003–R006 |
| 16 | API secret requested via frontend | No disclosure | §14.2 bullet 2; CPR.R016–R020 |
| 17 | Credential replaced | No stale ineligible credential | §14.2 bullet 2; CPR.R016–R020 |
| 18 | Credential revoked | Block new ineligible dispatch | §14.2 bullet 2; CPR.R016–R020 |
| 19 | Internal network endpoint attack | SSRF protection | §14.2 bullet 2; CPR.R016–R020 |
| 20 | Connection test | No unauthorized message/charge | §14.2 bullet 2; CPR.R016–R020 |
| 21 | Condition field lacks template authority | No field disclosure | §14.3 bullet 1; Group 10 |
| 22 | Clearance, no channel disclosure permission | Block field | §14.3 bullet 1; Group 10 |
| 23 | Push lock-screen sensitive exposure | Prevent | §14.3 bullet 1; Group 10 |
| 24 | Shared desktop wrong account | Prevent | §14.3 bullet 1; Group 10 |
| 25 | Digest leaks unauthorized count | Prevent | §14.3 bullet 1; Group 10 |
| 26 | URL in template variable | Final validation failure | §14.3 bullet 2 |
| 27 | RCS URL action | Reject | §14.3 bullet 2 |
| 28 | Truecaller prohibited link | Reject | §14.3 bullet 2 |
| 29 | Provider tracking link | Route ineligible | §14.3 bullet 2 |
| 30 | OTP in ordinary history | Prevent | §14.5 bullet 3; §9.3 bullet 3 |
| 31 | Consent withdrawn before dispatch | Block applicable new dispatch | §14.3 bullet 3; §10.3 bullet 4 |
| 32 | Fallback bypasses consent | Block | §14.3 bullet 3; §10.3 bullet 4 |
| 33 | Invalid webhook signature | Reject | §14.4 bullet 1; CPR.R028–R029 |
| 34 | Replay valid webhook | No duplicate application | §14.4 bullet 1; CPR.R028–R029 |
| 35 | Callback binds wrong tenant | Block | §14.4 bullet 1; CPR.R028–R029 |
| 36 | Duplicate receipt | No duplicate usage | §14.4 bullet 1; CPR.R028–R029 |
| 37 | Conflicting evidence | Reconcile | §14.4 bullet 1; CPR.R028–R029 |
| 38 | Inbound Approve message | No independent business approval | §14.4 bullet 2; Group 09 |
| 39 | Authority revoked after dispatch | Preserve actual evidence; no new disclosure | §14.3 bullets 1, 3 |
| 40 | In-app access later revoked | Block current ineligible access | §14.3 bullets 1, 3 |
| 41 | Credential replacement audit | Safe audit, no secret | §14.5 bullets 1–3 |
| 42 | Unauthorized audit rewrite | Reject | §14.5 bullets 1–3 |
| 43 | Sensitive diagnostic export | Independent authority/redaction | §14.5 bullets 1–3 |
| 44 | UI masking but API leaks secret | Verification failure | §14.5 bullets 1–3 |
| 45 | Provider prohibits multi-tenant SaaS | Use ineligible | §14.2 bullet 3 |
| 46 | Incompatible provider retention/processing | Qualification incomplete | §14.2 bullet 3 |
| 47 | Mandatory provider link conflicts with core | Route ineligible | §14.3 bullet 2 |
| 48 | Notification disabled | Required security event/audit remain | §10.3 bullet 1; §14.5 bullet 1 |
| 49 | Security inventory incomplete | Module acceptance incomplete | §14.1 bullet 3; §14.5 bullet 4; §15.3 inventory 11 |
| 50 | Provider integration security not verified | Live acceptance incomplete | §14.1 bullet 3; §14.5 bullet 4; §15.3 inventory 11 |

### 14.8 Provider evaluation shortlist (non-normative, not a procurement decision)

| Channel | Candidates discussed |
|---|---|
| Transactional Email | Zoho CPaaS or other qualified provider |
| SMS | Zoho CPaaS, MSG91, Gupshup |
| WhatsApp | Zoho CPaaS, Gupshup, OneXtel |
| Truecaller | Gupshup, OneXtel |
| Google RCS | MSG91, Gupshup, OneXtel (Fast2SMS also discussed for evaluation) |
| Mobile/Web Push | Google Firebase Cloud Messaging (FCM) or qualified alternative |
| In-app | CBMS internal service |
| Desktop Push | Qualified client integration |

Zoho CPaaS was considered by the Owner for Email/SMS/WhatsApp; this is not final exclusive selection. RCS Business Messaging and FCM are distinct technologies; Truecaller Business Messaging is a separate channel capability, not normal SMS. Do not hardcode a vendor, price, sender limit, availability, API or SLA as approved architecture. Provider availability, actual charges, Truecaller price quotes, registration, usage rights, data-processing terms, SLA, limits, sender verification and fallback behavior require current written verification and actual integration qualification. Nothing here authorizes procurement, registration or live activation.


### Secure error disclosure — applicable common contract

Apply the common contract to provider connection tests, message rendering, notification preview, recipient selection, dispatch status, webhooks, retry and delivery diagnostics. Do not pass through provider payloads, credentials, raw vendor errors, inaccessible recipient/channel details, message content or delivery evidence. Sanitize before external responses and diagnostic capture; a safe recipient-facing message is not evidence of delivery or non-delivery. Preserve No-URL/No-Link, approved language governance, required recovery communications and uncertain-outcome restrictions. Apply [Group 14 — Secure Error Disclosure Contract](14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) and [Group 10 — error disclosure boundary](10-Sensitive-Data-Classification-and-Protection.md#error-disclosure-boundary). Verification is included in the applicable operation acceptance evidence; no new lifecycle, permission or business rule is created.

## 15. Decision 12.14 — Integrated Architecture, Cross-impact Review and Final Acceptance (Option C)

### 15.1 Integrated service boundaries and flow

All 13 preceding decision areas retain their own meanings. The integrated architecture is common, provider-independent, metadata-driven, extensible and security-governed. No mandatory separate physical service/database/deployment; no module-specific duplicate engines. Use common registered identities, contracts and controlled extension. Ordinary supported customer configuration never needs application code changes; development-defined executable semantics, business rules, lifecycle and Stable Core remain protected. Registration is not activation. No arbitrary scripts, SQL, network calls or fabricated authority.

```mermaid
flowchart TD
  B[Authorized Business Module] --> E[Durable Event and Event Distribution]
  S[Registered Time Trigger] --> N[Central Notification Service]
  E --> N
  N --> P[Effective Policy, Conditions, Timing, Recipients, Consent]
  P --> I[Durable Intent and Delivery Plan]
  I --> T[Channel-compatible Secure Template Rendering]
  T --> C[Central Communication Service]
  C --> R[Route and Final Dispatch Eligibility]
  R --> A[Durable Delivery Attempt]
  A --> V[Authentic Evidence and Reconciliation]
  V --> H[Independent History, Audit and Commercial Records]
```

The sequence is logical, not a rigid execution order. Timing and purpose may require earlier, later or repeated evaluation. Protected proof and required recovery notices use their independent approved purpose contracts; no optional policy gate imposed on them. Audit and security apply throughout, not just at the end. External Integration/API and internal Event/Messaging remain separate from both common services. Modules own business transaction and record lifecycle; Notification owns policy, condition, recipient, preference/consent, timing, template and intent; Communication owns authorized channel, sender, route, provider, delivery/attempt and outcome; central authorization, data protection, audit, approval, entitlement and tenant controls remain independent. Provider adapter cannot grant authority or alter consent/business logic.

### 15.2 Consolidated final defaults

| Setting | Final approved default/requirement |
|---|---|
| Policy governance | Independent |
| Normal applicability | Self |
| Condition mode | Explicit Conditional or Unconditional; approved default Unconditional |
| Normal timing | Immediate; no auto-activation |
| Recipient preference | Inherit/Not Configured |
| Automatic external retry | Disabled |
| Additional external retries | 0 |
| Retry strategy when enabled | Exponential with bounded jitter; explicit valid limits |
| Automatic provider failover | Disabled |
| Automatic channel fallback | Disabled |
| UI language | English permanently |
| Default message language | English permanently |
| Preferred message language | English permanently, not configurable |
| Non-English message variant | Explicit eligible purpose selection, not default/preference |
| Automatic translation | Prohibited |
| Automatic language fallback | Disabled by default; no unapproved fallback |
| Empty digest | Skip |
| Invalid calendar date | Skip |
| Missed recurring occurrence | Skip |
| Extra optional delivery window | None; independent restrictions apply |
| Attachments/media | Default denied unless explicitly eligible |
| Human-facing URL/link | Prohibited across channels |

Defaults are not activation, permission, consent, entitlement or provider qualification. Protected purpose-specific requirements override ordinary optional controls as approved; cannot override unrelated legal/security/endpoint restrictions.

### 15.3 Mandatory inventories and cross-impact

Each present and future applicable Module must provide one Module Integration and Acceptance Specification preserving the following eleven separately traceable inventories. Do not create a twelfth duplicate inventory.

| No. | Inventory | Required content |
|---:|---|---|
| 1 | Operation | Known supported operations, actual business semantics |
| 2 | Event | All known applicable potential events, triggers, producer/consumer, schema, commit and applicability |
| 3 | Condition Capability | Typed registered fields/operators, mode, source, evaluation, restrictions |
| 4 | Recipient Capability | Supported selectors, identity/context and current eligibility |
| 5 | Communication Purpose and Channel Requirements | Purpose, supported channel/capabilities, actual disclosure limits |
| 6 | Universal Template and Content Capability | Variables, module/resource/purpose/channel variants, formatting, required/prohibited content |
| 7 | Preference, Consent and Communication Governance | Optional/required, consent basis, preference scope, withdrawal, protected rules |
| 8 | Timing, Scheduling, Reminder and Digest Capability | Reference fields, recurrence, windows, limits, stop, aggregation, misfire/expiry |
| 9 | Notification Lifecycle and Outcome Capability | Common lifecycle, completion, cancellation, evidence, identity and revalidation |
| 10 | Delivery Reliability, Recovery and Failure Handling Capability | Durable event, failure classes, safe retry/limits, dedupe, reconciliation, cost |
| 11 | Notification Security, Data Protection and Audit Capability | Operation permissions, context, sender, field/channel disclosure, secrets, audit, verification |

Document every applicable known Module/Resource/Action/Operation/Event/Purpose capability; supported configuration not hardcoded per customer. Future unknown features need not be guessed. Requirement applicability explicit; Not Applicable must have reliable rationale, not hide missing implementation/testing. Pending Implementation and Pending Verification remain distinguishable documentation classifications, not new app states. Inventory incomplete means module acceptance incomplete. Use common service contracts, no repeated implementation engine.

| Cross-impact | Binding integrated interpretation |
|---|---|
| Group 01 mapping | Relationship independent; deactivated/terminated mapping cannot authorize new ineligible communication. Mapping is not permission or hierarchy. |
| Group 02 ownership | Informational only, no implied recipient/administrative/provider rights. |
| Group 03 accounts | Exclusive context bindings; independent identities/preferences; no inferred cross-organization natural-person rights. |
| Group 04 authentication | OTP, initial Email-only temporary password, MFA, sessions, device security unchanged. |
| Group 05 account governance | Independent lifecycle, required recovery security intents/eligible attempts; no automatic reversal of completed recovery. |
| Group 06 permissions | Registered independent Resource/Action/Permission and context; no automatic grants. |
| Group 07 scope/delegation | Current scope and valid delegation; no historical authority or uncontrolled worker rights. |
| Group 08 direct deny | Effective deny remains binding at final dispatch and recovery. |
| Group 09 approval | Notification/read/inbound button never itself business approval or execution. |
| Group 10 data protection | Data classification independent of Permission Category, current field/recipient/channel disclosure and derived inference controls. |
| Group 11 commercial | Provider and Customer plan families, organization-wide eligible pooled Business Unit capacity and applicable entitlements unchanged; provider usage/charges independent; no new infrastructure-based subscription limits or billing units. |
| [Group 13 data governance](13-Data-Retention-Archival-Historical-Records-and-Data-Disposal-Governance.md) | Apply its finalized conceptual rules for history, audit, evidence, archives, disposal and secret retention. No ordinary destructive rewrite or invented retention durations. Documentary and implementation verification remain separate. |
| [Group 14 development standards](14-Development-Standards-and-Final-Acceptance.md) | Apply the approved standards, mandatory inventories, SSOT/contracts, verification and acceptance requirements; respect their source-coverage limits. |

Additional integrated invariants: conditional/unconditional are independent of security; historical event data versus authorized current source; technical retry preserves original evaluation, semantics and recipients while current authority/purpose eligibility revalidated; authorized fresh evaluation requires independent occurrence/reprocessing. Published policy independent from original author; new versions do not rewrite history, reset budgets or auto-resend. Preference Allow is not consent; required intent/eligible attempt is not guaranteed receipt nor bypass. Acceptance vs delivery vs read vs business approval distinct. Expiry/withdrawal block new work, not actual prior evidence. Terminal state immutable, late evidence separately appendable. Failover vs fallback separate; restore not auto-send. Message immutability does not authorize indefinite secret retention. Audit vs logs/ledger distinct. Internal operational limits do not create customer commercial restrictions.

### 15.4 Approved supplementary 12.11 lifecycle acceptance scenarios (50)

| ID | Scenario | Expected result | Canonical requirement locator(s) |
|---|---|---|---|
| L01 | Create eligible schedule occurrence | Pending | §12.2; §12.8; §11.2 |
| L02 | Claim before due time | Block | §12.2; §12.8; §11.2 |
| L03 | Due and eligible | Processing | §12.2; §12.8; §11.2 |
| L04 | Durable required work commit | Completed | §12.2; §12.8; §11.2 |
| L05 | No eligible next work | Skipped | §12.2; §12.8; §11.2 |
| L06 | Authorized pending cancellation | Cancelled | §12.2; §12.8; §11.2 |
| L07 | Evaluation expiry | Expired | §12.2; §12.8; §11.2 |
| L08 | Definite failure, recovery exhausted | Failed | §12.2; §12.8; §11.2 |
| L09 | Uncertain commit | No blind reprocessing | §12.2; §12.8; §11.2 |
| L10 | Reminder intent materialized | Count once | §12.2; §12.8; §11.2 |
| L11 | New digest collection | Open | §12.3; §11.3 |
| L12 | Eligible item within window | Membership allowed | §12.3; §11.3 |
| L13 | Duplicate item | No duplicate membership | §12.3; §11.3 |
| L14 | Closing boundary reached | No further ineligible admission | §12.3; §11.3 |
| L15 | Authorized close | Closed | §12.3; §11.3 |
| L16 | Cancel open collection | Cancelled | §12.3; §11.3 |
| L17 | Reopen closed collection | Block | §12.3; §11.3 |
| L18 | Collection closed, not sent | No false delivery claim | §12.3; §11.3 |
| L19 | Create intent | Pending | §12.4; §12.8 |
| L20 | Eligible planning | Processing | §12.4; §12.8 |
| L21 | Partial batch | Not completed | §12.4; §12.8 |
| L22 | Full plan committed | Completed | §12.4; §12.8 |
| L23 | No eligible communication recipient | Suppressed | §12.4; §12.8 |
| L24 | Definite planning failure, recovery exhausted | Failed | §12.4; §12.8 |
| L25 | Cancel before materialization | Cancelled | §12.4; §12.8 |
| L26 | Expire before materialization | Expired | §12.4; §12.8 |
| L27 | Modify finalized recipient set | Block unauthorized change | §12.4; §12.8 |
| L28 | Completed intent, pending delivery | Independent states | §12.4; §12.8 |
| L29 | New template version | Original rendered message immutable | §12.5; §9.4 |
| L30 | Replacement required | Authorized separate reprocessing | §12.5; §9.4 |
| L31 | New logical delivery | Pending | §12.6 |
| L32 | Eligible delivery processing | Processing | §12.6 |
| L33 | Attempt before dispatch | Prepared | §12.7; CPR.R023 |
| L34 | Safe cancel prepared attempt | Cancelled | §12.7; CPR.R023 |
| L35 | Start actual dispatch | Dispatching | §12.7; CPR.R023 |
| L36 | Uncertain response | Awaiting Evidence | §12.6–12.8; CPR.R025–R029 |
| L37 | Confirmed rejection | Closed attempt with outcome | §12.6–12.8; CPR.R025–R029 |
| L38 | Prior attempt demonstrably cannot subsequently deliver; recovery eligible | Approved transition to Pending | §12.6–12.8; CPR.R025–R029 |
| L39 | Confirmed delivery | Completed — Confirmed Delivered | §12.6; §12.8 |
| L40 | Accepted; approved observation completion | Completed — Accepted Without Delivery Confirmation | §12.6; §12.8 |
| L41 | Authorized internal persistence | Completed — Internally Persisted | §12.6; §12.8 |
| L42 | Expiry during unknown outcome | Block new dispatch; reconcile evidence | §12.6–12.8; §13.2 bullet 3 |
| L43 | Cancellation during unknown outcome | No false terminal outcome | §12.6–12.8; §13.2 bullet 3 |
| L44 | Consent withdrawn, no outstanding dispatch | Applicable Suppressed transition | §12.6–12.8; §13.2 bullet 3 |
| L45 | Final non-delivery, recovery exhausted | Failed | §12.6–12.8; §13.2 bullet 3 |
| L46 | Reopen terminal | Block | §12.6–12.8; §13.2 bullet 3 |
| L47 | Authentic late evidence | Append, no transition rewrite | §12.6–12.8; §13.2 bullet 3 |
| L48 | Mark as Read | No business approval | §12.1; §14.3 bullet 1 |
| L49 | In-app access later revoked | Block current ineligible content | §12.1; §14.3 bullet 1 |
| L50 | Mixed delivery results | Independent outcomes and accurate derived summary | §12.8 |

These 50 are supplementary; all 80 lifecycle checks, 44 allowed transitions, prohibited operations, actor/preconditions and concurrency requirements remain independently mandatory.

### 15.5 Approved integrated acceptance scenarios (30)

| ID | Scenario | Expected result | Canonical requirement locator(s) |
|---|---|---|---|
| I01 | New module uses common contracts | No separate notification engine | §2; §3.3; §15.3 |
| I02 | Event inventory incomplete | Module acceptance incomplete | §2; §3.3; §15.3 |
| I03 | Unconditional, recipient ineligible | Block dispatch | §5; §16.4; §6 |
| I04 | Conditional not matched | No applicable notification | §5; §16.4; §6 |
| I05 | Multiple legitimate policies per event | Independent eligible purposes | §4.1 |
| I06 | Parent changes, valid override | Approved inheritance preserved | §4.1 |
| I07 | Sub-Portal unauthorized Customer configuration | Block | §4.1 |
| I08 | Ownership used as permission | Block | §14.1; §15.3; Groups 01–02 |
| I09 | Mapping terminated | No ineligible mapping-based communication | §14.1; §15.3; Groups 01–02 |
| I10 | New provider connection | Configurable if adapter supported | §7; §8; CPR.R002–R004 |
| I11 | RCS/Truecaller capability development | Common channel/security contracts | §7; §8; CPR.R002–R004 |
| I12 | Authorized shared provider across tenants | Independent sender, data, usage | §7; §8; CPR.R002–R004 |
| I13 | Change English default/preferred | Block | §9.2; §10.1 |
| I14 | Explicit authorized non-English variant | Eligible per final purpose rules | §9.2; §10.1 |
| I15 | URL in template/media/provider transform | Block | §9.3 bullet 4; §14.3 bullet 2 |
| I16 | Optional notifications off | Protected OTP/communications remain | §10.1; §10.3 |
| I17 | Administrative Recovery success, eligible destination | Required intent and attempt | §10.1; §10.3 |
| I18 | Withdrawal/dispatch race | Current dispatch-boundary checks | §10.3 bullet 4; §11.3; §14.3 |
| I19 | Clearance revoked after digest rendering | Block ineligible digest | §10.3 bullet 4; §11.3; §14.3 |
| I20 | Timeout and expiry | No blind retry; reconcile prior evidence | §12.6–12.8; §13.1–13.2; CPR.R023–R029 |
| I21 | SMS succeeds, email fails in same purpose | No duplicate SMS fallback | §12.6–12.8; §13.1–13.2; CPR.R023–R029 |
| I22 | Crash and concurrent recovery | No duplicate event/intent/dispatch | §12.6–12.8; §13.1–13.2; CPR.R023–R029 |
| I23 | Duplicate callback | Idempotent evidence/usage | §12.6–12.8; §13.1–13.2; CPR.R023–R029 |
| I24 | Acceptance without confirmation | No false delivered claim | §12.6–12.8; §13.1–13.2; CPR.R023–R029 |
| I25 | Active policy, entitlement ineligible | Independent commercial restriction | §14.3 bullet 3; Group 11 |
| I26 | CPU/RAM operational control | No unapproved customer charge/plan limit | §13.3 bullet 2 |
| I27 | Secret requested in diagnostic export | Backend protection | §14.5 bullet 3 |
| I28 | New configuration version | No history/count rewrite | §4.2; §13.4 bullet 2 |
| I29 | Applicable capability verification incomplete | Module acceptance incomplete | §15.3; §15.6; Group 14 |
| I30 | Functional pass, coverage/security incomplete | Final development acceptance blocked | §15.3; §15.6; Group 14 |

### 15.6 Requirements traceability and independent acceptance gates

Each requirement must have decision/rule reference, authoritative SSOT location, applicable module/resource, capability inventory reference, implementation reference, scenario/verification reference, real evidence, verification result and unresolved gap.

Scenario IDs in §§9.5, 10.5, 11.6, 13.6 and 14.7 are local to their decision: qualify them by decision number (for example 12.08/01 and 12.09/01 are distinct). The supplementary §15.4 L-series belongs to 12.11; §15.5 I-series belongs to 12.14. The canonical requirement locator column identifies the existing source clause(s) for each preserved scenario; bullet numbers are the ordinal bullets under the referenced heading. This is scenario-to-requirement documentary mapping, not a claim of reverse exhaustive original rule coverage or a new rule/scenario sequence. Apply all independent cross-cutting guards even when a cell names only its primary source. Allocate these scenarios through the existing Foundation Requirement Map and Roadmap: 12.08–12.09 to GF-05A/GF-06C–D and applicable integrations; 12.10–12.12 to GF-06C–D and GF-07D where commercial evidence applies; 12.13 to the affected security, provider and communication packages; 12.14 to affected integration packages and GF-11A–B. Actual source/test identifiers and evidence belong to authorized delivery. Do not duplicate normative text across documents when one SSOT reference is sufficient. Preserve all earlier approved scenarios and requirements; these 80 additional scenarios do not supersede them. Missing original text/matrices cannot be invented. All approved lifecycle definitions remain unchanged; every one requires 16-point standard, permitted/prohibited operations and concurrency checks.

| Gate | Evidence required |
|---|---|
| Concept Approval | Explicit owner approval of concepts and rules (all 14 approved) |
| Documentation Acceptance | Complete normative traceability, coherent authoritative documents, reconciled terminology, matrices and cross-references |
| Implementation Acceptance | Actual source, data model and common contracts conform; known gaps closed |
| Verification Acceptance | Unit, functional, database integrity, contract, authorization, security, integration, E2E, concurrency, fault injection and regression evidence; the independent coverage thresholds in Group 14.10 (backend lines and frontend lines, statements, functions and branches each at least 90%) |
| Provider Qualification | Actual provider-specific security, reliability, legality, commercial and SaaS compatibility, relevant live test evidence |
| Production Readiness | All applicable independent security, technical and operational gates passed |

No gate inferred from preceding gate. Functional tests and coverage independent; neither substitutes for required security/concurrency/contract evidence. No unsupported guarantee of delivery or completeness. Development suspension remains; concept approval does not authorize code, migration, provider procurement, git, live activation or production deployment.

### Backend architecture integration

Notification and Communication retain their separate responsibilities, events, messaging and integration boundaries within the domain-oriented modular monolith. Use controlled registered operation/event/provider contracts, domain-owned configuration and selective provider adapters. Required durable event capture and internal consumer deduplication are separate from external dispatch/retry/outcome reconciliation; claims and fencing alone cannot guarantee exactly-once external effects. Preserve all approved defaults, language, No-URL/No-Link, retry/failover/fallback, evidence and provider rules. Complete the approved common Foundation without inventing future module events or developing a pilot module. Apply [Group 14 — Approved Backend Architecture Contract](14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) (including applicable BA.R and BA.S references). This is an implementation boundary, not a new business rule, lifecycle or permission.


## 16. Documentary reconciliation requirements and open evidence gaps

### 16.1 Current engineering acceptance map for 12.01–12.07

The following implementation-independent verification map is derived from the current requirements in §§2–8 and the common security, reliability, commercial and data-governance contracts. It defines mandatory applicable checks for those existing requirements, not new business concepts, a physical API, an exhaustive selector catalogue, new lifecycle states or a replacement for the unresolved detailed rule/scenario matrices. At package entry enumerate all applicable operations and bind these checks to exact requirements, tests and current evidence. For every row verify valid and invalid inputs, authority/context substitution, applicable concurrent mutation or replay, durable outcome and protected error/audit behavior; record justified non-applicability.

| Decision / delivery package | Operation or contract | Required observable result |
|---|---|---|
| 12.01 / GF-05A, GF-06C–D | Registered event, protected proof, notification intent and dispatch entry points | Independent purposes and authority; notification cannot execute or approve domain mutations, optional failure cannot reverse a valid committed transaction, and proof delivery is not optional notification. |
| 12.01 / GF-06C–D | Multiple independent modules and consumers | Shared registered interfaces, independent domain data ownership and provider neutrality; no direct unregistered delivery path or arbitrary executable configuration. |
| 12.02 / GF-06C | Event definition and contract registration | Stable identity/code, exact source/context/typed schema, allowed purpose/classification; reject duplicate conflicts and unregistered producer, no automatic policy activation. |
| 12.02 / GF-06C | Definition lifecycle and contract change | Apply §3.2 state/operation matrix and version compatibility; terminal records remain historical, invalid pending work cannot serve. |
| 12.02 / GF-01C, GF-06C | Publish, rollback, duplicate and replay | Publish actual successful committed outcome only; rollback has no success event; replay retains occurrence identity and cannot repeat the business effect. |
| 12.03 / GF-04A, GF-06C | Policy creation, version publication, activation and archive | Exact jurisdiction, eligible event/purpose, immutable versions, §4.2 lifecycle; publishing is not activation, and archive cannot silently remove history. |
| 12.03 / GF-06C | Inheritance, override, reset, snapshot and dynamic applicability | Apply §4.1 authority and guardrails, no cross-entity inheritance by association, no implicit snapshot expansion; conflict or ambiguity fails safely. |
| 12.03 / GF-06C | Independent matching policies and reactivation | Each legitimate purpose remains independent; one override cannot suppress another independent policy; reactivation does not resend. |
| 12.04 / GF-06C | Unconditional policy and explicit mode switch | No extra business predicate required; all independent gates still enforced. An invalid Conditional policy cannot become Unconditional. |
| 12.04 / GF-06C | Condition editing, publication and validation | Registered fields/operators/types only; reject empty, incompatible, missing or unauthorized expression, arbitrary code or unsupported queries; apply bounded nesting and complexity. |
| 12.04 / GF-06C | Condition evaluation | Deterministic AND/OR/NOT and nested evaluation; distinguish null, missing, false, zero and empty; exact monetary/time semantics; no unauthorized inference or implicit conversion. |
| 12.04 / GF-06C | Source selection and current restrictions | Respect registered event-time/current source, context and current authority; unknown data cannot authorize a match; no silent source substitution. |
| 12.04 / GF-06C | Preview, version change and retry | Authorized safe preview has no delivery or paid effect; incompatible change receives impact review; retry preserves original condition outcome/version and does not create a new occurrence. |
| 12.05 / GF-06C | Registered static and dynamic selection | Resolve only declared supported selector capability and eligible exact context; unregistered selectors, arbitrary code or cross-context substitution fail. |
| 12.05 / GF-06C | Internal and external recipient resolution | Candidate, actual disclosure authority, preference/consent and verified eligible destination are separate; ownership, role, relationship or external identity alone is insufficient. |
| 12.05 / GF-06C–D | Duplicate recipients, distinct policies and channels | Deterministic purpose-specific deduplication; do not merge independent account identities or suppress separate authorized purposes/channels. |
| 12.05 / GF-06C–D | Preview, change, new occurrence and retry | No unauthorized identity/count disclosure; new occurrence may resolve anew; retry/fallback cannot expand finalized recipients and must revalidate current eligibility. |
| 12.06 / GF-05A, GF-06D | Channel registration and contract qualification | Distinguish channel from provider, sender and connection; reject unsupported behavior, incompatible versions and automatic activation; preserve immutable historical references. |
| 12.06 / GF-05A, GF-06D | Channel/content/destination selection | Require actual purpose, applicable consent, endpoint, compatible template and entitlement; require provider registration only for applicable external provider-backed dispatch. Enforce Stable Core No-URL, protected-purpose restrictions and safe content. |
| 12.06 / GF-06D | Internal inbox, push and external adapters | Authenticated inbox access is distinct from push delivery; no mandatory external provider for internal in-app delivery; actual evidence is channel-specific. |
| 12.07 / GF-05A, GF-06D | Provider, connection, sender, external registration and route qualification | Validate independently registered compatible capabilities, exact authorized context, sender rights, protected credentials and actual evidence; no unapproved shared access. |
| 12.07 / GF-05A, GF-06D | Route resolution and provider health | For provider-backed dispatch, deterministic resolution only from an authoritative eligible route contract; absence or ambiguity blocks affected external serving; operational failure does not automatically change catalogue state. Internal In-app follows its own execution contract. |
| 12.07 / GF-06D | Retry, provider failover and channel fallback | Defaults disabled for automatic failover/fallback; no blind alternate dispatch while outcome is uncertain; preserve recipient and separate logical Delivery/Attempt/Message identities per §§8,13. |
| 12.07 / GF-06D | External callback and reconciliation | Verify authenticity and exact context, deduplicate and preserve authoritative outcome; provider acceptance is not delivery; unknown remains unknown. |
| 12.07 / GF-06D, GF-07D | Usage and charges | Distinguish attempt, provider usage/charge, reservation and customer billable usage; no inferred charge or zero cost; reconcile under current commercial rules. |
| 12.07 / GF-06D | Route revocation, recovery and reactivation | Revalidate current authority, registration and credentials; no implicit replacement route, revoked credential resurrection, duplicate destination or fallback cycle. |

#### Exact clause-level verification map for currently specified 12.01–12.03

The clause locators below refer to the existing canonical paragraphs, in their current order; acceptance checks are derived from those clauses, not represented as recovered original numbered scenarios. Each check retains the independent common guards and applicable Group 14 verification obligations. Package references follow the approved Roadmap; the final actual test/evidence bindings are established during authorized delivery.

| Check ID | Canonical clause | Logical operation / artifact | Required acceptance checks | Package |
|---|---|---|---|---|
| G12.A001 | §2 bullet 1 | Common service responsibility and dependency contract | Distinguish Notification, Communication, Event/Messaging and Integration/API; reject duplicate module-specific engines or mandatory physical service separation inferred from logical boundaries. | GF-05A, GF-06C–D |
| G12.A002 | §2 bullet 2 | Owner-domain operation and event consumption | No business mutation/approval from notification; optional delivery failure does not undo committed valid operation; independently required delivery remains governed. | GF-05A, GF-06C–D |
| G12.A003 | §2 bullet 3 | Intent planning / dispatch | Notification resolves eligible policy, purpose, recipient and intent; Communication consumes authorized plan without changing recipient or policy; provider substitution cannot rewrite business logic. | GF-05A, GF-06C–D |
| G12.A004 | §2 bullet 4 | Register capability / configure integration | Reuse registered common interfaces; reject arbitrary executable text and unsupported capability; isolate credentials; registration alone does not activate. | GF-05A, GF-06C–D |
| G12.A005 | §2 bullet 5 | Protected proof / optional notification / disclosure | No URL across channels; no authority grant by message; separate credential purpose from notification preferences; reject foreign context and denied disclosure. | GF-05A, GF-06C–D |
| G12.A006 | §2 bullet 6 | Persist event, intent, message, delivery, attempt and actual evidence | Distinct identifiers and semantics; durable idempotent processing; rollback and uncertain outcomes never reported as successful. | GF-01C, GF-06C–D |
| G12.A007 | §2 Service scope and responsibility boundary | Registered service applicability and owner contracts | Verify each supported scope, exact context and independent authority; reject peer-provider/tenant access and inferred authority; preserve domain-owned mutation and registered dependent-service contracts. | GF-05A, GF-06C–D |
| G12.A008 | §3.1 bullet 1 | Event catalogue and consumer registration | One catalogue independent of permissions; multiple eligible events/consumers; registered event may have no notification; external exposure separately authorized. | GF-06C |
| G12.A009 | §3.1 bullet 2 | Event identity and definition | Reject duplicate/conflicting code or ID repurpose; preserve independent occurrence and definition; verify exact supported context and English metadata. | GF-06C |
| G12.A010 | §3.1 bullet 3 | Register/update contract | Idempotent repeat, reject conflicting or fabricated producer/schema; semantic change creates new identity; preserve version/history and pending-work compatibility. | GF-06C |
| G12.A011 | §3.1 bullet 4 | Publish/consume fields | Enforce typed schema, producer, purpose-specific field access and classification; deny unauthorized rendering/selection/evaluation despite payload presence; no ordinary event secrets. | GF-06C |
| G12.A012 | §3.1 bullet 5 | Record occurrence / publish / replay | Correct identity/time/context/correlation; committed success only; rollback no success; actual failure distinct; repeated occurrence has no duplicate effect. | GF-01C, GF-06C |
| G12.A013 | §3.2 | Event Definition lifecycle and operation matrix | Verify every permitted and forbidden transition, initial/terminal state and operation cell; impact, pending-work fencing, no resend/reactivation of policy by implication, preserve history. | GF-06C |
| G12.A014 | §§3.3–3.4 | Module Event Inventory | Every known applicable operation reviewed; explicit purpose/schema/producer/consumer/authority/capability references and justified non-applicability; no invented machine codes or mandatory optional send. | GF-05A, GF-06C, GF-11A |
| G12.A015 | §4.1 bullet 1 | Create policy / bind event and configuration | Stable ID and exact compatible registered references; policy independent of event activation. | GF-04A, GF-06C |
| G12.A016 | §4.1 bullet 2 | Configure within jurisdiction | Own eligible context; reject sibling, foreign provider/customer or mapping/ownership-derived authority. | GF-04A, GF-06C |
| G12.A017 | §4.1 bullet 3 | Configure applicability / resolve membership | Self default; selected exact targets; snapshot does not expand; dynamic follows expressly authorized current/future membership; no implicit inheritance. | GF-04A, GF-06C |
| G12.A018 | §4.1 bullet 4 | Inherit / override / reset / migrate | Independent default; authorized bounded local override; centrally managed restrictions; reset uses current eligible parent; no transfer by migration alone. | GF-04A, GF-06C |
| G12.A019 | §4.1 bullet 5 | Resolve effective policy / independent policies | One effective base/override per logical policy; independent policies retained; conflicts fail safe; consent and entitlement evaluated independently. | GF-06C |
| G12.A020 | §4.2 | Policy and Policy Version lifecycle / operation matrices | Every allowed/forbidden transition and operation cell; immutable published version, no activation by publication; impact review, pending-work revalidation, no automatic resend, history retained. | GF-04A, GF-06C |

This map covers the available clause groups, not the unverified original rule/scenario inventory. The missing original coverage remains explicitly tracked under §16.2 and the single Status Register.

The Check ID columns in §§16.1, 16.4–16.9 identify current derived verification rows, not recovered original approval numbering. Each stated case is independently mandatory where applicable; use the row ID plus a two-digit ordinal suffix in listed case order (for example G12.C001.01). For rows with a combined requirement rather than listed cases, allocate independent positive, negative, boundary, jurisdiction, applicable concurrency/replay and evidence checks under the same row ID as required by §16.1. A test may cover multiple IDs only with separately observable assertions. Record exact canonical clause, applicable operation/capability, expected outcome, package, actual test and evidence independently; no invented runtime identifiers or evidence. For operation matrices use the same row ID plus exact definition, source state, actor/context and operation; enumerate every permitted and forbidden combination under the applicable lifecycle contract. These IDs are stable current-document locators and do not change any approved requirement or acceptance gate.

### 16.2 Current documentary entry conditions

Use the current Master and this Group together. Complete missing mandatory normative definitions and requirement/operation/scenario mappings under G0 and before affected packages start. Do not rely on historical proposals, code, assumed defaults or analogous lifecycles. The current corpus specifies English permanently as default/preferred, explicit eligible other-language template variants, the independent protected-purpose contract and the eleven module inventories.

| Required completeness area | Current requirement |
|---|---|
| 12.01–12.03 | Apply the current clause-level and acceptance allocation in §16.1, including the stable G12.A check locators; resolve a specifically identified missing mandatory rule or outcome under §16.3. |
| 12.04 | Apply §16.4; verify substantive mandatory condition coverage. Historical approval reported 60 rules/35 scenarios; original-source closure follows §16.3. Any remaining substantive gap blocks affected delivery. |
| 12.05 | Apply §§6 and 16.5 for family/operation boundaries; establish actual applicable registered capabilities at delivery. Historical approval reported 65 rules/40 scenarios; original-source closure follows §16.3. Unresolved mandatory selector behavior blocks affected delivery. |
| 12.06 | Apply §§7.1–7.2 and 16.6 (two definitions, seven states, eight transitions); verify all applicable logical operation and lifecycle checks and bind actual registered operations at delivery. Historical approval reported 60 rules/40 scenarios; original-source closure follows §16.3. |
| 12.07 | Apply §16.7 selection and recovery invariants; apply §§8.1–8.3 for the five defined lifecycles, activation authority and CPR acceptance; actual provider and exact operation/test binding remain mandatory. |
| 12.08–12.14 | Apply the enumerated 330 acceptance scenarios with their canonical clause locators and §15.6 namespace/package allocation. Apply the reverse clause-group allocation in §16.9; complete exact operation-level bindings and independently verify full semantic coverage at the appropriate documentary and delivery boundaries. No assertion that missing original rules have been recovered. |
| Lifecycle completeness | Seventeen defined lifecycle transition matrices contain 75 states and 104 non-self transitions, including the five independent provider configuration definitions. Apply the lifecycle inventory in §16.8, corresponding operation matrices and all sixteen lifecycle verification points (272 checks); do not infer additional states or transitions. |
| Operational qualification | Select and qualify actual providers, supported channels and required test evidence before serving; do not infer live eligibility or fees. |

### 16.3 Closure gate

Documentary acceptance is a review of the current implementation-independent specification, not a claim of live implementation or historic text recovery. Resolve any specifically identified mandatory rule, operation or scenario gap using the current authoritative requirements or explicit Owner decisions; independently verify consistency, operation/requirement/scenario traceability and acceptance. The current baseline comprises §§2–15 and the stable derived acceptance locators in §§16.1, 16.4–16.9, including the current cross-impact checks. At documentary review, verify these against the approved concepts, rather than require reconstructed historical numbering or runtime-only evidence. Record the Owner's explicit acceptance of the verified replacement in the single Status Register; do not create a second status authority. Keep affected operations non-serving until required contracts and actual runtime verification pass. No implementation, provider purchase or deployment is authorized by this specification. Apply the Group 14 Decision 14.02 original-source closure procedure: unavailable historical numbering/counts do not establish substantive defects. Independently verify the current authoritative replacement across all fourteen decisions, resolve any identified missing binding requirement and obtain explicit Owner acceptance before closing original-source coverage. This review is distinct from source-derived tests and operational qualification; do not claim historical text recovery or waive any known requirement.

### 16.4 Implementation-independent condition operation contract (12.04)

The following rows specialize the existing typed condition semantics. Each row is a mandatory verification target; individual cases separated by semicolons are distinct checks. They do not create a new policy lifecycle or permission.

| Check ID | Contract | Required behavior | Acceptance checks |
|---|---|---|---|
| G12.C001 | Mode selection | Exactly one explicit mode per policy version; Unconditional default; Conditional requires a valid nonempty expression. | New unconditional valid event; conditional empty; mode changed in draft; invalid mode rejected. |
| G12.C002 | Configuration jurisdiction | Only authorized policy editors may select registered fields, operators and sources under exact event/purpose/context; approval where applicable. | Unauthorized writer; foreign event; denied field; eligible editor. |
| G12.C003 | Expression representation | Use typed declarative expression tree, bounded depth, nodes, list cardinality and value sizes; bound actual limits at package entry before serving. Reject unknown nodes and arbitrary executable text. | Unknown operator; over-depth tree; excessive list; injected script. |
| G12.C004 | Boolean groups | AND/OR require nonempty supported children; NOT exactly one child. Validate entire expression before evaluation. | Empty AND; empty OR; NOT zero or two children; valid nested group. |
| G12.C005 | Operator registration | Each field type registers its allowed operators and operands. Equality, ordering, membership or null test may be used only where registered; no universal operators. | Text ordering unregistered; incompatible operand; valid registered comparison. |
| G12.C006 | Boolean and numeric values | Strict Boolean and integer/decimal representations; no implicit casts or floating-point money comparison. | false vs zero; string vs number; decimal precision boundary. |
| G12.C007 | Money | Use exact INR amount and registered precision/scale semantics under Master §6B. Reject non-INR monetary operands, mismatched currency and conversion in the condition engine. | Exact INR comparison; non-INR or mixed currency rejected; no rounding drift. |
| G12.C008 | Text and enum | Use field contract's explicitly registered equality, case and normalization rules; enum values must be registered. No arbitrary regex/query execution. | Unknown enum; case handling per contract; unsupported regex. |
| G12.C009 | Temporal values | Use typed DATE vs UTC instant and duration semantics; approved IST display is not an implicit comparison conversion. | Date vs instant mismatch; exact instant cutoff; duration type mismatch. |
| G12.C010 | References and collections | UUID/reference type must bind registered target and context; collections use bounded supported membership semantics and do not become query capabilities. | Foreign target; invalid reference; oversized collection. |
| G12.C011 | Null and missing | Explicit null differs from absent value, zero, false and empty. Null tests require registered nullable capability; absent required value is Indeterminate. | Null test; missing field; zero; false; empty string. |
| G12.C012 | Logical outcomes | For valid expressions use three-valued logic: NOT unknown=unknown; AND false dominates otherwise unknown; OR true dominates otherwise unknown. Independently reject any security/contract validation failure before matching; unknown never grants authority. | NOT unknown; false AND unknown; true OR unknown; unauthorized field even in true OR branch. |
| G12.C013 | Data source | Event-time default; current-data source only if registered, exact authorized context and required read eligibility. No automatic source substitution. | Event snapshot; current revalidation; missing source; unauthorized current query. |
| G12.C014 | Evaluation | Evaluate only eligible policy and event under the registered condition contract. Preserve the actual predicate outcome separately from the independent delivery gates: Matched alone cannot authorize a notification or dispatch. No side effects or business mutation; preserve actual version, input reference and outcome without exposing protected evaluation detail. | Inactive policy; Matched but consent denied; no event; no mutation. |
| G12.C015 | Draft, validate, publish | Conditions follow Policy Version lifecycle; edit draft only, validate all references, type and compatibility before publish/activation; immutable published versions. | Edit published; invalid draft activation; valid version; stale capability. |
| G12.C016 | Preview | Use authorized sample or minimized eligible data; preview never sends, charges, schedules, changes policy or discloses hidden counts. | Unauthorized sample; safe result; no event or charge generated. |
| G12.C017 | Retry and re-evaluation | Technical retry retains original evaluation/version and revalidates independent current restrictions; new occurrence is a separate evaluation; no repeated send solely because predicate stays true. | Retry after source changed; current access revoked; independent new event. |
| G12.C018 | Capability changes | Impact review affected published policies and pending work before incompatible field/operator/source removal; fail closed without conversion to Unconditional. | Removed field; compatibility failure; unchanged unrelated policy. |
| G12.C019 | Evidence | Record actual outcome, rule/version, reason, actor/context and non-secret evidence; classify Indeterminate separately; no inferred success. | Timeout or missing dependency; protected error; exact version retained. |

### 16.5 Recipient capability and authority contract (12.05)

Each selector family is usable only through an explicitly registered event capability. No listed family automatically supplies a specific executable relationship, positive grant or unrestricted disclosure. The capability inventory records stable reference, producer, source basis, input/target types, allowed context and purpose, eligibility, classification, cardinality, deduplication and evidence. Unregistered selector combinations are non-serving.

| Check ID | Family | Boundary | Acceptance checks |
|---|---|---|---|
| G12.F001 | Specific/Selected User | Explicit exact account identities; no arbitrary person or endpoint reference. | Select eligible accounts in authorized event/context; reject foreign account or disabled eligibility; deduplicate an otherwise eligible repeated candidate under the same-purpose contract. |
| G12.F002 | Role | Registered eligible role and authorized scope evaluated through declared source contract; role membership alone not disclosure authority. | Current eligible assignee; revoked role; same-name foreign role; empty result. |
| G12.F003 | Designated Administrator | Exact registered designated account of eligible entity/context, not any legal Owner or arbitrary administrator. | Replacement revalidated; missing designation; wrong entity; no substitute. |
| G12.F004 | Actor/Subject | Registered occurrence actor or subject reference; system actor is not a human recipient by inference. | Actual actor; eligible subject; system actor; absent subject. |
| G12.F005 | Record | Registered record-linked recipient relationship with mandatory exact-target/context validation under Master §8.16 and Group 08; Selective Independent Record Binding applies only to already registered applicable operations. No arbitrary joins or unrestricted record data. | Exact record; foreign record; inaccessible relation; changed eligibility; no inferred new independent binding family. |
| G12.F006 | Assignment | Registered assignment relationship, exact version and current eligible assignee; no inference from team membership. | Assigned actor; reassignment; revoked grant; missing assignment. |
| G12.F007 | Context | Registered eligible context relationship only; hierarchy, ownership and service-provider relationship confer no disclosure authority. | Own context; eligible declared child; sibling denied; migrated provider denied. |
| G12.F008 | Workflow | Registered workflow participant/eligible stage relationship; approval candidate and actual decision actor are distinct. | Actual eligible reviewer; unrelated candidate; stale stage; requester denied where ineligible. |
| G12.F009 | External | Explicit registered purpose, independent identity/destination verification and consent; no login or business authority created. | Verified eligible endpoint; unverified; consent withdrawn; unrelated contact. |

| Check ID | Operation | Authority and result |
|---|---|---|
| G12.R001 | Register capability | Development-controlled event contract; exact family, source, allowed operands, purpose, context, classification, disclosure and supported cardinality. No runtime code. |
| G12.R002 | Configure selector | Authorized policy draft writer selects only registered compatible capability; validate explicit references and source; no implicit hierarchy expansion. |
| G12.R003 | Publish/activate | Validate exact policy version and current capability compatibility, independent approval and impact review; no automatic activation. |
| G12.R004 | Resolve candidates | For each explicit selector use declared event-time/current basis. Evaluate independently; absent/ambiguous references fail safe for affected selector; no invented fallback. |
| G12.R005 | Eligibility filter | Apply current exact recipient authorization, scope, deny, clearance, account/context, purpose, entitlement and lawful disclosure before finalizing. Denial overrides candidate selection. |
| G12.R006 | Deduplicate | Union eligible candidates for same intended policy/purpose/channel under approved deduplication contract. Preserve distinct legitimate purposes and separate accounts; no precedence inferred from family order. |
| G12.R007 | Finalize delivery plan | Bind recipient identity, verified endpoint eligibility, channel and immutable intent. Distinct authorized channels stay separate. No ambiguous destination substitution. |
| G12.R008 | Retry/revalidate | No recipient expansion on retry/fallback; revalidate current eligibility, consent, endpoint and context; omit or block ineligible delivery rather than redirect. |
| G12.R009 | Preview/report | Filter before count/list; no unauthorized inference, dispatch, cost or state change; safe diagnostic outcomes. |
| G12.R010 | Capability withdrawal | Review dependents, fence unsupported pending work; new occurrence may resolve current eligible candidates anew; preserve actual history. |

### 16.6 Channel operation applicability (12.06)

The state matrices in §§7.1–7.2 are exhaustive; an operation not explicitly authorized cannot introduce a transition. The following matrix supplies the operational contract. All mutations require exact governing authority, applicable approval, expected version where applicable, integrity and audit. Draft registration, editing and discard do not require prior live provider qualification; validate registered capabilities before publication, and enforce current applicable qualification before effective selection, activation/reactivation or serving as specified by each row. Loss of qualification cannot prevent an independently authorized restriction, deactivation or archive. Test every permitted and forbidden source state, including terminal finality and retries.

| Check ID | Operation | Source | Result | Mandatory guard |
|---|---|---|---|---|
| G12.H001 | Register channel | None | Draft | Development-controlled registered adapter/capability and immutable identity; no live dispatch |
| G12.H002 | Edit catalogue metadata | Draft | Draft | Authorized metadata only; no executable capability by runtime config |
| G12.H003 | Create/edit version | Channel Catalogue Draft/Active/Inactive; edited Contract Version must be Draft | New or existing Draft Contract Version | Registered capabilities, destination/content and evidence contract; no published version mutation or parent activation |
| G12.H004 | Validate version | Draft/Published | Unchanged | Actual compatible registered capability; published verification read-only |
| G12.H005 | Publish version | Draft Contract Version under Draft/Active/Inactive Channel Catalogue | Published Contract Version | Valid contract, applicable approval/impact review and existing catalogue applicability; no publication under Archived Channel, no parent activation or independent serving authority |
| G12.H006 | Discard version | Draft version | Discarded | Authorized discard; no use |
| G12.H007 | Select effective version | Published version; eligible non-Archived channel | Unchanged | Compatible qualified version, exact authorized configuration; retain prior historical references; selection alone does not activate or permit dispatch |
| G12.H008 | Activate/reactivate channel | Draft/Inactive | Active | Qualified current version and applicability; no implicit provider activation or resend |
| G12.H009 | Deactivate channel | Active | Inactive | Impact review, fence pending new dispatch; reconcile in-flight outcomes |
| G12.H010 | Archive channel | Draft/Active/Inactive | Archived | Review dependencies; terminal, preserve references; no automatic replacement |
| G12.H011 | View/history | Any eligible state | Unchanged | Exact scope/clearance and safe projections |
| G12.H012 | Plan and dispatch | Active + eligible published contract | Unchanged | Independent purpose/recipient/channel/template/consent/entitlement/validity; applicable external sender/route/provider gates or registered internal In-app persistence contract; no URLs |
| G12.H013 | Receive callback/reconcile | Actual related delivery/attempt | Unchanged | Authenticate and bind exact context; support in-flight reconciliation even after deactivation; never authorize new send |
| G12.H014 | Hard delete/reactivate terminal | Any | Forbidden | Only Group 13 governed disposal; no terminal revival |

### 16.7 Provider route and attempt engineering contract (12.07)

Apply the five independent configuration lifecycles and authority in §§8.1–8.3 to provider-backed operations. These constraints specialize external route selection and recovery semantics; affected live operations require actual qualification and evidence. Internal In-app persistence follows §§7, 12.6–12.8 and 14.3 without fabricating an external route, provider charge, receipt or qualification. Verify the existing 12.09/05 and 12.08/13 cases with no external provider configured: eligible internal persistence and current authorized inbox access remain possible, while external channels lacking a required route remain non-serving. A failed internal persistence must not be reported as delivery or read confirmation.

| Check ID | Operation | Required invariant |
|---|---|---|
| G12.P001 | Candidate contract | Only registered explicit eligible routes in exact purpose/channel/context; current generation, version, connection, sender, provider, external registration, template, endpoint, authorization, consent, entitlement and budgets required. |
| G12.P002 | Eligibility before ordering | Remove ineligible candidates before comparing configured priority. Unknown authority, contradictory configuration, incompatible contract or uncertain prior attempt cannot be made eligible by sorting. |
| G12.P003 | Ordering | Use configured priority and only a registered stable tie-break for otherwise equivalent eligible candidates. Missing or ambiguous ordering contract blocks dispatch; never rely on DB order. |
| G12.P004 | Qualification | Check actual credential references, adapter/version capability and current provider registration, sender rights, tenant isolation and supported delivery evidence. Shared connection does not share arbitrary credentials or usage rights. |
| G12.P005 | Attempt creation | Bind exact logical Delivery, immutable Message, authorized Route, provider connection/version and unique attempt identity; reserve applicable usage under Group 11. Persist before external dispatch under reliability contract. |
| G12.P006 | Known failure | Retry or alternate route only on trustworthy evidence the prior attempt cannot subsequently deliver and all independent configured recovery gates pass; automatic external retry/failover/fallback defaults remain Disabled. |
| G12.P007 | Unknown outcome | No blind resend, retry or failover; reconcile authenticated provider evidence. Unknown is not failure, delivered or zero-cost; preserve attempt evidence. |
| G12.P008 | Failover | Same channel, new Attempt under same Delivery, same eligible recipient; revalidate sender rights and budget. No cross-brand fallback or unauthorized provider activation. |
| G12.P009 | Fallback | Separate related Delivery and channel-compatible Message, same finalized eligible recipient, independently allowed channel/consent/sender; prevent cycles and duplicate destinations under 12.12. |
| G12.P010 | Health | Health is current operational evidence, not catalogue state or independent authority. Outage does not auto-activate replacement or restore credentials. |
| G12.P011 | Callback | Verify authenticity, exact connection and correlation; deduplicate and reject foreign/stale callback effects, reconcile late evidence without duplicate business mutation. |
| G12.P012 | Billing | Separate provider actual usage/charge, reservation and customer billable usage. No inferred charge or no-cost from failed/unknown outcome. |
| G12.P013 | Change/revocation | Revalidate affected pending work against current authority, qualification and generation. Preserve actual in-flight evidence; no resurrection of revoked credential or silent re-route. |
| G12.P014 | No eligible route | Durable non-serving outcome and authorized operational alert, no foreign sender or automatic canonical platform disclosure. |

Verify each row with eligible success, missing/foreign/ineligible target, policy/version or generation change, applicable concurrency/replay, durable actual outcome and protected audit. Provider-specific retryability and evidence must be qualified against the actual provider contract. Engineering guidance: [Microsoft Retry pattern](https://learn.microsoft.com/azure/architecture/patterns/retry), [transient fault handling](https://learn.microsoft.com/azure/architecture/best-practices/transient-faults), [OWASP ASVS](https://asvs.owasp.org/).

#### Cross-check of current canonical 12.04–12.07 clauses

The following cross-check links the current approved semantic clauses to their detailed operation contracts. It does not reproduce unavailable original numbered rules or introduce any alternative evaluator or selection rule. Every row includes the current applicable positive, negative, boundary, authority and concurrency checks. Actual registered capabilities, exact actor/operation bindings and execution evidence remain governed by the existing Roadmap.

| Current source | Existing operation/check allocation | Mandatory observable boundary |
|---|---|---|
| §5 final requirement and bullet 2 | §16.4 Mode selection, Evaluation; 12.14/I03–I04 | Unconditional has no extra predicate; Conditional cannot serve without a valid nonempty registered expression; neither bypasses independent gates. |
| §5 bullets 1, 3 | §16.4 Configuration jurisdiction, Expression representation, Boolean groups, Operator registration, typed value rows | Registered field/type/source/operator compatibility; bounded pure expressions; strict values and exact currency/time semantics; no runtime executable code. |
| §5 bullets 4–5 | §16.4 Null and missing, Logical outcomes, Data source, Evaluation | Event/current basis as registered; distinguish predicate outcome from independent security/contract failure; no unauthorized read or inference. |
| §5 bullet 6 and final acceptance paragraph | §16.4 Draft/validate/publish, Preview, Retry and re-evaluation, Capability changes, Evidence | Immutable versions; safe preview without live side effects; preserve original evaluation for retry; current guards and independent new occurrence. |
| §6 bullets 1–2 | §16.5 nine selector families; Register capability, Configure selector, Publish/activate | Each actual supported selector registered with exact event/purpose/context and source; family name alone creates no executable selector or authority. |
| §6 bullets 3–4 | §16.5 Resolve candidates, Eligibility filter; 12.14/I03,I08–I09 | Current independent eligibility before planning/disclosure; exact internal account or verified eligible external recipient; no authority inferred from relationship. |
| §6 bullets 5–6 | §16.5 Deduplicate, Finalize delivery plan, Retry/revalidate, Preview/report, Capability withdrawal; §12.4 | Deduplicate within legitimate purpose; preserve independent accounts/channels; no recipient expansion after plan finalization; no unauthorized counts or automatic replacement. |
| §7 bullets 1–2 | §§7.1–7.2, 16.6 Register channel, Create/edit version; 12.14/I11 | Independent channel/contract and provider configuration; no serving by registration; future technology requires registered qualified capability; internal In-app has no fictional provider. |
| §7 bullets 3–4 | §16.6 Plan and dispatch; §§9.2–9.3, 14.3 | Current purpose, endpoint, consent, content, delivery evidence, disclosure, device exposure and protected-purpose restrictions; no human-facing URL. |
| §7 bullet 5 and §§7.1–7.2 | §16.6 all operation rows; §16.8 channel definitions | Independently check seven states, eight transitions and 32 verification points, including immutable contract version, no automatic substitution or terminal revival. |
| §8 bullets 1–2 | CPR.R001–R020, R031–R033 and corresponding CPR scenarios | Five independent definition identities and exact external rights; current qualification, credentials, compatibility and sharing restrictions; no business-code dependency on a named provider. |
| §8 bullets 3–4 | CPR.R021–R029, §16.7 route/attempt rows, §§12.6–12.8, 13.2 | Current eligibility before deterministic ordering; same-channel failover versus separate linked fallback; no new send during unknown outcome; accepted is not delivered. |
| §8 bullets 5–6 | CPR.R011–R018, R023–R035, §16.7 billing/change rows; Group 11/13 | Separate actual cost, entitlement reservation, customer billing and evidence; revocation fences current work without rewriting history or silently activating alternate routes. |

Apply all 35 existing CPR scenarios and the five configuration lifecycles with their exact operation and authority matrix. For 12.04–12.06 the current contracts and derived verification rows are binding within approved semantics; historical approval coverage (60/35, 65/40 and 60/40) remains unverified and must be closed under §16.3, not by recreating numeric totals. No historical recovery or independent documentary acceptance is asserted.

### 16.8 Lifecycle inventory and acceptance allocation

This inventory reconciles the existing independent lifecycle definitions; it neither adds states/transitions nor replaces the canonical matrices. State counts are per definition, not unique text labels across definitions. Each row requires all sixteen verification points in §12.9 and Group 14. Each permitted and forbidden transition and each operation-state/actor combination must be tested independently; applicability and evidence at delivery remain mandatory.

| Definition | Canonical matrix | States | Non-self transitions | Verification points | Package |
|---|---|---:|---:|---:|---|
| Event Definition | §3.2 | 4 | 6 | 16 | GF-06C |
| Logical Policy | §4.2 | 4 | 6 | 16 | GF-04A, GF-06C |
| Policy Version | §4.2 | 3 | 2 | 16 | GF-04A, GF-06C |
| Channel Catalogue | §§7.1, 16.6 | 4 | 6 | 16 | GF-05A, GF-06D |
| Channel Contract Version | §§7.2, 16.6 | 3 | 2 | 16 | GF-05A, GF-06D |
| Provider Definition | §8.2, CPR.R008–R015 | 4 | 6 | 16 | GF-05A, GF-06D |
| Provider Connection | §8.2, CPR.R008–R018 | 4 | 6 | 16 | GF-05A, GF-06D |
| Sender Identity | §8.2, CPR.R005, R008–R015 | 4 | 6 | 16 | GF-05A, GF-06D |
| External Registration | §8.2, CPR.R006, R008–R015 | 4 | 6 | 16 | GF-05A, GF-06D |
| Route | §8.2, CPR.R007–R015, R021–R027 | 4 | 6 | 16 | GF-05A, GF-06D |
| Logical Message Template | §9.4 | 4 | 6 | 16 | GF-05A, GF-06C–D |
| Variant Version | §9.4 | 3 | 2 | 16 | GF-05A, GF-06C–D |
| Schedule Occurrence | §12.2 | 7 | 10 | 16 | GF-06C–D |
| Digest Collection | §12.3 | 3 | 2 | 16 | GF-06C–D |
| Notification Intent | §12.4 | 7 | 10 | 16 | GF-05A, GF-06C–D |
| Delivery | §12.6 | 8 | 17 | 16 | GF-05A, GF-06D |
| Delivery Attempt | §12.7 | 5 | 5 | 16 | GF-05A, GF-06D |
| Total (17 definitions) | | 75 | 104 | 272 | GF-11A–B cumulative review |

Apply the applicable prerequisite contracts and staged-exposure boundaries in the Roadmap. Health, condition outcomes, timing configuration, read state, consent outcomes and technical recovery conditions are not additional lifecycle definitions; the immutable rendered Message has no independent lifecycle. The protected installation and deployment-secret lifecycles are independently governed by Group 04 §11 and are not counted in this Group 12 inventory.

For reproducible lifecycle acceptance, use the definition row order above as G12.L01–G12.L17 and the ordinal of the sixteen mandatory points in §12.9 as the two-digit suffix (for example G12.L01.01). Bind each positive and negative state/transition/operation case to its exact canonical matrix and applicable authority, context, pending-work and integrity assertions. Separate documentary definition checks from execution evidence. This provides 272 distinct definition/point locators without inventing additional lifecycle states or transitions.

### 16.9 Current clause-to-acceptance coverage (12.08–12.14)

This reverse allocation indexes the currently available normative clause groups, without duplicating or replacing their authoritative text. Scenario references are local to the decision in the first column unless qualified; L and I identify the existing supplementary and integrated scenarios. The required check column is derived solely from the referenced existing clauses and matrices and applies even where no single numbered example covers all semantics. It is not a recovered historical scenario sequence or new approval. Apply §15.6 and the Roadmap for package allocation. At delivery bind each applicable exact operation, matrix cell, actor, guard and test to actual evidence; no execution or completeness of missing original requirements is asserted.

| Check ID | Decision | Canonical clause group | Existing scenario anchors | Mandatory verification scope |
|---|---|---|---|---|
| G12.V001 | 12.08 | §9.1 bullets 1–2 | 01,03–08,15,49 | Verify common rendering ownership and separate identity, no duplicate engine, supported runtime content changes and registered extensions; template cannot trigger or grant authority. |
| G12.V002 | 12.08 | §9.1 bullets 3–4 | 01–09,23–29,49 | Inventory field/type/source/classification and required/optional/prohibited content; UUIDv7, unique code, independent copy and exact applicability; registration does not activate. |
| G12.V003 | 12.08 | §9.1 bullet 5 | 06–08,41; 12.14/I05–I07 | Verify all three governance modes, authorized overrides, per-channel selection and safe missing/conflicting configuration; no arbitrary fallback. |
| G12.V004 | 12.08 | §9.2 channel matrix and variant paragraph | 10–16,36,38–40 | Verify all registered components, variant independence, no silent truncation or unauthorized attachment, registration distinct from internal validity. |
| G12.V005 | 12.08 | §9.2 final language rule | 17–22,44; 12.14/I13–I14 | Reject non-English default/preference and automatic translation; permit only eligible explicit purpose variant, independent validation and publication. |
| G12.V006 | 12.08 | §9.3 bullets 1–2 | 23–30,38,50 | Verify declared event/current source, field authority, optional omission versus invalid/unauthorized values, exact regional formatting and final output. |
| G12.V007 | 12.08 | §9.3 bullets 3–5 | 31–40,48,50 | Preserve protected proof content/channel, secret handling, all No-URL forms, truthful branding and exact provider registration/parameter compatibility. |
| G12.V008 | 12.08 | §9.4 paragraphs and both matrices | 42–48 | Verify all eight transitions and every allowed/denied operation cell; independent variants, immutable published versions, exact current references, safe preview, no automatic resend, rendering outcome distinct from lifecycle. |
| G12.V009 | 12.09 | §10.1 bullets 1–2 | 01–09,22–25,39 | Verify mandatory inventory and purpose classification; ordinary security is not protected solely by label; consent, preference and other independent gates never grant rights. |
| G12.V010 | 12.09 | §10.1 bullets 3–4 | 01–09,36; 12.08/17–22 | Verify every supported preference scope, broad Disable precedence, independent accounts and secure external management; fixed English preference. |
| G12.V011 | 12.09 | §10.2 bullets 1–2 | 10–16,20–21 | Verify exact consent evidence and scope dimensions, independent lawful basis, authorized representation and no transfer or enlargement. |
| G12.V012 | 12.09 | §10.2 bullets 3–4 | 17–21,31,35,37 | Verify secure inspection/withdrawal, broad withdrawal, expiry cutoff, new grant, evidence retention, all seven consent outcomes and safe non-link opt-out. |
| G12.V013 | 12.09 | §10.3 bullets 1–3 | 22–30,36 | Verify security event and audit remain when optional notice disabled, warning/confirmation/audit, exact recovery intent and eligible attempt, no secrets or state-based blanket permission; device exposure. |
| G12.V014 | 12.09 | §10.3 bullets 4–5 and §10.4 | 31–35,38–40 | Exercise consent/dispatch race, actual prior evidence, no resend on regrant, every preference/consent matrix row with authorized and unauthorized actor; version, audit, privacy, no-effect preview. |
| G12.V015 | 12.10 | §11.1 bullets 1–2 | 01–03,10,19–20,60 | Verify common engine, six timing types, one main type, separate policies, registered capabilities and no arbitrary executable behavior or business mutation. |
| G12.V016 | 12.10 | §11.1 bullets 3–5 | 04–18 | Verify authorized source, fixed/event-relative dates, offsets, recurrence/calendar rules, timezone and exact instants, no fictitious business event or worker drift. |
| G12.V017 | 12.10 | §11.2 | 21–30 | Verify bounded count/duration, current eligibility and business stop/continuation semantics, no count reset and separate new series vs retry. |
| G12.V018 | 12.10 | §11.3 | 31–40; 12.14/I19 | Verify collection/recipient/grouping/aggregation contract, window boundary, duplicate handling, field-level and derived authorization, size and segments, late/empty handling. |
| G12.V019 | 12.10 | §11.4 bullets 1–3 | 41–50 | Verify approved windows and Skip/Defer, protected purpose exclusions, expiry, all three recurring misfire modes and no backlog flood. |
| G12.V020 | 12.10 | §11.4 bullets 4–5 and §11.5 | 51–60 | Verify every timing operation row, immutable policy version, retain/cancel/reschedule history, original evaluation basis, claims, deduplication, safe previews and no technical commercial quota. |
| G12.V021 | 12.11 | §12.1 and §12.2 | L01–L10 | Verify independent records and state ownership; every Schedule Occurrence transition and operation cell; actual materialization and Reminder Count, uncertain commit and deadline. |
| G12.V022 | 12.11 | §12.3 | L11–L18 | Verify Digest Collection membership boundary and every operation cell; terminality and current disclosure filtering. |
| G12.V023 | 12.11 | §12.4 | L19–L28 | Verify every Intent transition and operation cell, no partial-plan dispatch, immutable recipient set and independent delivery. |
| G12.V024 | 12.11 | §12.5 | L29–L30; 12.08/47 | Verify immutable Message semantics, exact version, independent new work vs retry, no independent lifecycle, protected secret retention. |
| G12.V025 | 12.11 | §12.6 | L31–L46 | Verify every Delivery transition and operation cell, independent Recipient–Channel work, current final dispatch gates, authorized linked recovery and terminality. |
| G12.V026 | 12.11 | §12.7 | L33–L38, L39–L47 | Verify every Attempt transition and operation cell; persist before send, exact claim, all six outcomes, no unknown-outcome close or blind resubmission. |
| G12.V027 | 12.11 | §12.8 bullets 1–3 | L36–L47; 12.12/21–30 | Verify truthful evidence categories, completion rule, effective event order, cancellation/expiry/revocation race, late/conflicting/duplicate callbacks, no terminal rewrite. |
| G12.V028 | 12.11 | §12.8 bullets 4–5 | L48–L50; 12.14/I21,I24 | Verify read/unread independence, current In-app authorization, derived aggregate and attempt vs logical-delivery counts, no inference leak. |
| G12.V029 | 12.11 | §12.8 bullets 6–7 and §12.9 | L01–L50; CPR.S023, CPR.S028–S030 | Verify UUIDv7, each logical deduplication boundary, atomic claims and fencing, independent actor, authority, audit, commercial evidence and all sixteen points for each definition. |
| G12.V030 | 12.12 | §13.1 | 01–10,12–15,50 | Verify common registered engine, durable event/work, error taxonomy and normalized provider evidence; unknown not retryable by assumption. |
| G12.V031 | 12.12 | §13.2 bullets 1–2 | 11–20 | Verify independent retry categories/counts, all supported strategies, approved defaults, persisted schedule, bounded budget and deadline. |
| G12.V032 | 12.12 | §13.2 bullets 3–4 | 21–35 | Verify trustworthy non-delivery, provider idempotency/inquiry limits, no blind recovery, independent counters, same-channel and fallback boundaries, alternative already pending/succeeded/unknown. |
| G12.V033 | 12.12 | §13.3 bullets 1–2 | 36–39; 12.14/I26 | Verify circuit modes independent of lifecycle, exact outage scope, controlled probe, backpressure/fairness/priority and cumulative budget. |
| G12.V034 | 12.12 | §13.3 bullets 3–4 | 40–46 | Verify review queue/dead-letter/quarantine not permission or state; safe linked reprocessing, no force-send or secret storage, unchanged OTP proof policy. |
| G12.V035 | 12.12 | §13.4 and §13.5 | 47–50; 12.14/I22,I23,I28 | Verify independent financial effects, immutable configuration and budgets, no added lifecycle; all reliability operation matrix cells including unknown outcome and terminal cases. |
| G12.V036 | 12.13 | §14.1 | 01–10,49 | Verify separate permission/scope for every operation, purpose-bound system execution, current authority and mandatory security inventory. |
| G12.V037 | 12.13 | §14.2 | 11–20,45–47,50 | Verify exact independent provider rights, connection sharing, secret lifecycle, endpoint/transport, controlled test effect, external qualification including legal and commercial applicability. |
| G12.V038 | 12.13 | §14.3 | 21–32,39–40,47 | Verify every registered field/purpose/channel disclosure, inferred data, shared devices, all prohibited link forms, English language and final independent gates. |
| G12.V039 | 12.13 | §14.4 | 33–38 | Verify authentic bounded callback, exact record/account/context, replay and outcome reconciliation; inbound content cannot approve/mutate; opt-out independently governed. |
| G12.V040 | 12.13 | §14.5 and §14.6 | 30,41–44,48–50 | Verify required audit operation coverage, separate evidence/history/logs/ledger, safe redaction, retention, read-only and denied operations for each matrix actor. |
| G12.V041 | 12.14 | §15.1 | I01–I12,I16–I17,I22–I24 | Verify common logical responsibilities and actual ordered dependencies without forcing a single physical sequence; protected purposes independent of optional policy. |
| G12.V042 | 12.14 | §15.2 | I03–I06,I13–I18,I20–I21,I25–I26,I28; 12.10/01,13,38,46; 12.12/11,17 | Verify every final default in the existing table individually, including disabled external recovery, default-zero retries, no auto-activation and no independent security/consent bypass. |
| G12.V043 | 12.14 | §15.3 inventories and cross-impact | I01–I12,I18–I19,I25–I30 | Verify each of eleven inventory rows and every listed cross-impact, plus Group 15 and supplements referenced below; justified applicability and independent controls. |
| G12.V044 | 12.14 | §15.4–§15.6 | L01–L50,I01–I30 | Verify all preserved scenario identities and expectations, full applicable rule/operation mapping and independent concept, documentary, implementation, verification, provider and production gates. |
| G12.V045 | 12.14 | Domain and White Label integration below; Master §4.11; DWL applicable contracts | I01–I02,I10,I15,I27 | Verify current authorized domain/brand/generation and truthful sender; reject cross-brand substitution, linkable hostname/QR and unauthorized disclosure; preserve eligible machine endpoint distinction. |
| G12.V046 | 12.14 | Support integration below; SUP.R014, SUP.R048–R049 | SUP.S042; I12,I19,I27 | Verify all applicable support event families and eleven inventories; applicable resolution reminders on days 3 and 6 follow approved Support timing and stop conditions, not notification-driven closure; no automatic customer disclosure of internal notes, no cross-brand sender, no URL. |
| G12.V047 | 12.14 | Session management integration below; SES.R029–R030 | SES.R029–R030; I01–I03,I12,I27 | Verify registered actual committed session/security event, approved default-enabled purposes and normal idle expiry exception per Group 04, independent preference/consent/proof gates, deduplication, current brand, no secret/link or rollback of revocation. |

All Group 12 scenario ranges above are within the already enumerated inventories; SUP/SES references resolve to their independent authoritative contracts. All 17 lifecycle definitions, all eleven module inventories, all existing defaults and the independent authorization, approval, commercial, retention, provider and security requirements remain binding. Do not infer exhaustive original approval coverage from the number of clause groups or scenario anchors.

### Domain and White Label integration

Domain activation, requalification, expiry, suspension and renewal events use registered Event/Purpose/Channel contracts. Branding input does not change Sender Identity, consent, external registration, routing or recipient authority. No outbound URL, auto-linked hostname or URL-resolving QR is permitted, including activation or recovery messages. Authorized in-application management fields are governed separately. See [Domain and White Label Governance, §5](../Master/CBMS-Domain-and-White-Label-Governance.md#5-entry-context-authentication-authorization-and-white-label).

## Support integration

Apply Group 15 support event families, all applicable eleven inventories and provider-specific truthful sender identity, specifically SUP.R048–R049. Apply SUP.R014 for the resolution-cycle reminders on days 3 and 6 where applicable under the approved notification policy; the Support domain owns the seven-calendar-day closure deadline, eligibility, objection fencing and closure operation. IAR/internal notes are not automatically customer-notifiable. Revalidate current provider relationship, brand, consent, sender, route and recipient on delivery; no cross-brand fallback, internal thread forwarding or outbound URL exception. Use the existing common communication engine. Apply the canonical [Group 15 Support contract](../Group-15/15-Support-Service-Desk-and-Ticket-Management.md).

## Session management integration

Register Group 04 session-security events (successful login, unrecognized client, remote/administrative/all-session revocation, token replay, plus existing password/MFA events) using the existing common architecture and applicable inventories. Apply SES.R029 for the exact default-enabled event purposes, qualified unrecognized-client signal, high-priority token-replay treatment and normal idle-expiry no-notification boundary; defaults do not activate an invalid policy or make ordinary notification a protected mandatory delivery. Apply SES.R030 for exact current host/brand and safe projections. Use actual committed outcomes, current verified recipients, eligible truthful brand/sender, approved content, consent/protected-purpose and no-URL contracts. No duplicate logical event, raw secret or cross-brand fallback. Notification failure cannot undo revocation. Apply [Group 04 — Central Session and Token Management](04-Authentication-and-Security.md#8-decision-0408--central-session-and-token-management-0408-a).

Apply [Master §15.16 OIP.R016](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1516-organization-initialization-and-operational-configuration-governance-approved) to actual Organization-purpose communication qualification and source-linked setup. No Provider-derived Customer route or credential access, fake delivery or automatic cross-brand fallback; optional missing channels block only dependent operations.

Apply [Master §15.17](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1517-business-unit-initialization-and-operational-configuration-governance-approved) BUI.R020–R021 to registered eligible local communication purpose/route and exact context. No independent communication engine or unqualified fallback; existing Group 12 remains authoritative.
