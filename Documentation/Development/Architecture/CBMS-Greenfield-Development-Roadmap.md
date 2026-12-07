# CBMS — Greenfield Foundation Development Roadmap

**Status:** Current approved development sequencing authority under Project Owner authorization.  
**Scope:** Foundation-first development, dependencies, staged exposure, acceptance and traceability. G0 readiness remains open. No application development, synchronization, infrastructure change or deployment is authorized by this document.

## 1. Authority and operating principles

Use the current [Documentation Index](../../README.md), [Master Decisions](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md), [Groups 01–14](../../Normative/Groups-01-14), [Group 15 — Support](../../Normative/Group-15/15-Support-Service-Desk-and-Ticket-Management.md), [Coding Standards](../../Normative/Development-Standards/CBMS-Coding-Standards-and-Inline-Documentation.md) and [Domain and White Label Governance](../../Normative/Master/CBMS-Domain-and-White-Label-Governance.md). All applicable approved requirements, original 22 Foundation gates, BA/ED/CS/DWL contracts and independently required acceptance obligations, including SES.R001–R033, SES.S001–S042, SUP.R001–R058 and SUP.S001–S064, remain binding. The roadmap is the sole sequencing authority, not a replacement for business requirements. The number of stages/packages follows real dependencies, not a predetermined quota.

The Foundation is a domain-oriented Laravel 13 API-only backend with Next.js/TypeScript web UI, approved AdminCN/shadcn conventions and real PostgreSQL. English-only UI; India-only, INR, UTC instants, Asia/Kolkata business display/scheduling; UUID v7. Separate hierarchy, ownership, provider relationship, account binding, role/scope/delegation/deny, approval, classification/clearance, entitlement and relationship semantics. Preserve mandatory audit, domain-owned history, independent evidence and protected secrets. Use one authoritative owner for each domain fact and one common mechanism per shared responsibility.

Only current normative documentation and actual qualified greenfield source/configuration govern implementation. Use the [single status register](../Backlog/authorization-development-backlog.md) for actual progress. Do not use archived source, test outcomes, schema assumptions or alternate roadmaps as development inputs. No independent business module, unapproved dependency/topology, paid effect, production data or deployment may be introduced by inference.

## 2. G0 — pre-development readiness (not a development stage)

- Confirm the current authoritative requirements, roadmap and actual repository state (remote/local HEAD, ancestry, worktree and authorized synchronization strategy); preserve accepted local scaffold/configuration. No blind reset, pull, overwrite or force push.
- Establish actual backend/web source and package manifests, toolchain/skills, PostgreSQL identities/isolation, credential SSOT, coverage and CI capabilities. Qualify the exact frontend template, license, features, dependencies and compatibility before adoption. Do not repeat already valid environment verification without a material reason.
- Enumerate every applicable approved rule, operation, lifecycle transition/operation matrix, scenario, module/service inventory and original mandatory acceptance gate. Assign each to an exact package and logical acceptance scenario/verification obligation before documentary acceptance; bind actual source, test identifiers and executed evidence at authorized delivery. Resolve all conflicting/incomplete mandatory normative definitions needed by a package before that package starts. Missing mandatory requirements, lifecycle matrices or acceptance gates are blockers until the current normative corpus contains sufficient explicitly approved rules; do not guess. If original approval text cannot be recovered, apply the independently verified current canonical replacement and explicit Owner acceptance procedure in Group 14 Decision 14.02. Historical rule counts alone neither prove substantive gaps nor establish completeness. Record unresolved applicable requirements, not fictional tests or approvals.
- Establish logical data owners, allowed dependency directions, schema/constraints and table-wise RLS applicability, actual dependency allowlist, error/validation/security contracts and protected core from actual source and approved requirements. Qualify native platforms, external providers and required test infrastructure as applicable; distinguish real provider evidence from simulation.
- Apply and trace Group 04 §11 exact protected Main Portal installation flow, including initial owner identity, required ownership, binding/designation, initial authority, credentials and any required protected communication configuration. Confirm how initial configuration is lawfully established without an already authenticated owner. If normative authority or secure bootstrap preconditions are missing, stop and obtain explicit clarification; never invent an installation bypass. Establish actual test prerequisites and execution authority for the Management/Development Servers.
- Confirm G0 evidence and obtain explicit Stage 01 execution authorization. No application development begins before the gate passes.

**G0 exit:** controlled actual baseline, sufficient current normative coverage for authorized work, requirement-to-package traceability, verified necessary tools/runtime, defined package prerequisites and acceptance scope, explicit authorization. Remaining future-stage normative/provider issues must have owners and be blocking entry conditions for affected work, not hidden under PASS.

## 3. Dependency and exposure contract

The stage sequence is serial. Every package implicitly depends on acceptance of all preceding stages, plus the explicit intra-stage and cross-stage package dependencies in §4. Within a stage, independent bounded packages may run only after their prerequisites and write boundaries are verified. The dependency graph must be acyclic. No operation becomes publicly executable until all applicable independent prerequisites are implemented and verified.

Distinguish **data model/contract qualification**, **operation exposure**, and **end-to-end acceptance**. Definition of a Resource/Action/Permission can precede an entity; an entity-owned Role requires its actual owner; an assignment requires an eligible User Account/binding, role and scope. A protected installation must precede real subordinate provisioning. Schema preparation and synthetic PostgreSQL tests may precede operational installation, but do not establish live entities or authority. Required ownership and designated accounts are preserved atomically at the applicable creation boundary. Do not infer privileges from designation, ownership or hierarchy.

Build a single shared security/operation kernel before enabling protected writers. Complete protected delivery before a real workflow requiring it; establish protected field visibility before reviewing approval requests; resolve config and current authority before any privileged mutation. Commercial and capacity contracts precede eligible onboarding and any metered use; account and commercial activation remain independent. Implement applicable business lifecycle effects before dependent features serve. Retention and mandatory preservation constraints apply from the first record; do not postpone them to the final data governance stage.

Where a later prerequisite is genuinely needed, the current package may be accepted only for its explicitly bounded contract, with the dependent operation non-serving and the named later package obligated to complete real integration. No fake entitlement, approval, OTP, provider receipt, allow-all grant, temporary broad owner authority (the explicitly approved permanent protected Super Administrator is not a temporary grant), duplicate evaluator or dummy production path. Each stage gate verifies both its own boundary and all previously accepted applicable behavior. Any confirmed dependency/requirement gap inside that boundary blocks closure. No independent next stage without acceptance.

| Stage | Scope | Prior stage gate | Acceptance outcome |
|---|---|---|---|
| GF-01 | Engineering kernel and common integrity | G0 | Qualified stack, common contracts, safe infrastructure; no application account or management endpoint is enabled. |
| GF-02 | Canonical business and account data model | GF-01 | Authoritative root identity, structural and ownership invariants, exclusive account bindings; no subordinate operational provisioning. |
| GF-03 | Identity security and central authorization | GF-02 | Reusable security and authority engine ready for governed operations; no production login or account writer yet. |
| GF-04 | Configuration authority, data protection and approvals | GF-03 | Governed policy and independent execution controls before privileged management is enabled. |
| GF-05 | Protected communication and operational Main Portal | GF-04 | First valid installed Main Portal with protected account and real canonical web access. |
| GF-06 | Common platform services and communications | GF-05 | Complete reusable shared services used by later commercial and business workflows. |
| GF-07 | Commercial catalogue, eligibility and financial governance | GF-06 | Real commercial rules and capacity/financial contracts before operational onboarding. |
| GF-08 | Governed business lifecycle, onboarding and relationships | GF-07 | Actual eligible provider/customer/Distributor/Shop and account workflows, with applicable lifecycle effects before exposure. |
| GF-09 | Domain, White Label and application clients | GF-08 | Verified custom hostname and supported clients with integrated security and lifecycle consequences. |
| GF-10 | Preservation, migration, closure and operational resilience | GF-09 | Complete cross-domain data governance and service continuity before final acceptance. |
| GF-11 | Foundation final acceptance and release readiness | GF-10 | Independent evidence against every applicable mandatory requirement; no automatic production deployment. |

## 4. Work packages and acceptance

### GF-01 — Engineering kernel and common integrity

**Entry:** G0 accepted; all applicable explicit package prerequisites and authorization established.

| Package | Deliverable | Explicit dependencies |
|---|---|---|
| 01A | Greenfield Laravel API, Next.js/TypeScript and approved AdminCN/shadcn baseline; actual package/template qualification; API/versioning conventions, real PostgreSQL, migrations, independent cumulative coverage, lint/build/static checks and CI. Apply Group 14 TPL.R01–R12 and verified template qualification; no speculative source inventory. | G0 |
| 01B | Canonical identifiers, UTC/IST, bounded typed configuration resolution (default/inheritance/override/effective version), registered operation/event interfaces, trusted canonical ingress and context contract, validation and ED-safe error boundary; no public configuration writer yet. Use the current Stable Core/configuration/extension and SSOT engineering matrices. Register the IAP authority-source and operation contracts under Master §15.13; no pre-registered executable behavior by configuration. Define source-linked initialization inventory metadata, effective value/source and required-before dependency contract under MPI.R004,R007; reuse the typed resolver and existing operation registry. Reuse SPI.R006 registered inventory metadata and exact Provider applicability; no second resolver. Reuse OIP.R007 canonical inventory metadata and exact Organization applicability. | 01A |
| 01C | Database transactions, constraints, data ownership, permitted dependencies and table-wise RLS review; common idempotency, concurrency/fencing, durable event and mandatory audit capture, domain-specific history contracts, safe background execution and observability. Apply the logical domain owner/relationship map and Group 14 database integrity matrix; qualify actual dependency directions. Define atomic IAP creation/ownership/role/grant/capacity transaction and integrity, protected singleton authority and audit boundaries. Qualify MPI.R008 initialization idempotency, preserved authorized values and safe synchronization/restore boundaries; no uncontrolled startup writes. Apply SPI.R005,R009 atomicity, idempotency and controlled synchronization. Apply OIP.R005,R010 atomic provisioning, idempotency and controlled synchronization. | 01A,01B |
| 01D | Record-purpose inventory, protected/non-disclosable data classification definitions, retention/preservation eligibility and safe credential cleanup contracts, fail-closed disposal guards; threat model, representative test infrastructure and common integration boundaries. Apply the Foundation record-purpose applicability map in Group 13; actual legal/contract values require qualification. | 01B,01C |

**Authority:** Master §§4,6A,10,17A; G10,12–14; BA/ED/CS.

**Exit:** Fresh real PostgreSQL and web scaffold; common contracts, negative validation, atomic capture and failure/concurrency behavior; no unsafe endpoints, no unapproved provider or dependency; all applicable cumulative gates.

### GF-02 — Canonical business and account data model

**Entry:** GF-01 accepted; all applicable explicit package prerequisites and authorization established.

| Package | Deliverable | Explicit dependencies |
|---|---|---|
| 02A | Main Portal installation singleton identity/schema and protected installation context; independent Owner Master and ownership links including minimum valid owner where applicable. Define atomic installation transaction boundary and console recovery entry contract; actual installation occurs only at 05C. Apply Group 04 §11 INS singleton, installation control and deployment-secret lifecycle; actual installation remains non-serving until 05C. Define immutable protected Super Administrator identity/assignment and its atomic installation boundary (IAP.R001–R006); no live authority before 05C. Apply MPI.R001–R003 required installation identity/ownership/input and protected account constraints, no fictional legal/profile facts. | 01D |
| 02B | Canonical typed Business Identity models for Sub-Portal, Organization, Tenant context, Distributor/Distribution Unit and Shop; independent service-provider relationship; direct Organization parent constraints from creation; independent ownership/history and eligible business lifecycle states and transitions. Apply IAP.R013 ownership coordination and exact parent/provider creation invariants; no subordinate ownership writes. Apply Master §13.11 six common Sub-Portal states independently; no Customer cascade. Apply OIP.R001,R011,R013: exact Organization/Tenant and already-existing Parent before unit creation; no new network type or state. | 02A |
| 02C | Single User Master, exclusive Main Portal/Provider/Customer binding tables, User Code/identifier integrity, independent User–Business associations, credential identity and three account-related lifecycle boundaries; protected root and exact designated administrator cardinality constraints. Establish exact Session account identity and protected record/credential separation under Group 04. Define required first account/designation and eligible Organization-unit holder associations under IAP; no fourth/fifth binding. Apply SPI.R003 exact first Provider account and existing context, no public provisioning. Apply OIP.R004,R013 exact Customer binding and unit account reuse; no additional context. | 02A,02B |
| 02D | Atomic record-creation contracts, referential integrity, exact context/record validators and causal lifecycle snapshot contracts. Test valid root and subordinate fixtures in isolation, not public or commercial activation. No ownership-derived account/authority; no incomplete records violating required ownership or designation invariants. Define IAP atomic creation contracts and isolated acceptance fixtures; defer actual registered catalogue/profile/evaluator to 03B–D, controls to 04 and operational provisioning to 05C/08B/08C. No partial entity serving or circular requirement to create roles before those contracts exist. Validate MPI.R001–R005 input applicability, minimum required records and independent conditional prerequisites in isolated contracts. Validate SPI.R002–R005 mandatory coordinated records and independent entity/account states. Validate OIP.R002–R005,R011,R013 mandatory coordinated records and exact Parent before creation. | 02B,02C |

**Authority:** Master §§3–7,13,15–16; G02,03,05,10,14.

**Exit:** Real DB tests prove typed parent/tenant integrity, independent ownership, exclusive binding, required designation and no contradictory records; cross-tenant substitutions, duplicate allocation, concurrent creation and rollback tested. Only synthetic test fixtures may instantiate unexposed subordinate data.

### GF-03 — Identity security and central authorization

**Entry:** GF-02 accepted; all applicable explicit package prerequisites and authorization established.

| Package | Deliverable | Explicit dependencies |
|---|---|---|
| 03A | Shared credentials, identifiers, password policy/history/breach checks, OTP counters and setup persistence, TOTP MFA, session/token/revocation and account lifecycle/recovery mechanics; exact binding and safe proof cleanup. External delivery via a registered protected-purpose contract, not simulated success. Implement SES central normal-session lifecycle, restricted admission, idle/absolute deadlines, token rotation, replay, limits and immediate revocation with real concurrency evidence. Enforce Master §§15.11.2,15.11.4–15.11.5 effective ordinary setup default and locked protected Owner security; qualify immutable code allocation and exact INS.R023 handover/retrieval contract, serving only after 05C. Apply SPI.R004 ordinary setup and committed User Code handover; no registration via restricted proof. Apply OIP.R006 ordinary proof and committed code handover; restricted proof cannot provision. | 01D,02C |
| 03B | Development-registered Resource/Action/Permission catalogue, Normal/Sensitive, operation applicability, versioned templates, entity-owned roles and role lifecycle; account/role assignment contracts with explicit target/context. Register SES own-account security operations and explicit Normal/Sensitive administrative operation catalogue. Establish protected Super Administrator role/assignment invariants and four versioned Global Default Administrative Template profiles from eligible registered administrative Permissions; actual assignments only at authorized provisioning. Apply IAP.R001–R012. Allocate MPI.R004–R005 actual registered catalogue/profile definitions and avoid premature ordinary Roles/Users or fabricated default records. Apply SPI.R003,R015 ordinary Provider template and exact authority; no protected root copy. Apply OIP.R004,R013–R014 existing Organization/unit profiles, scope and grant bindings. | 02D |
| 03C | Single RBAC+ABAC central evaluator, Business Available Authority Scope and User Assigned Scope, association/record validation, direct/role grants and ceilings; fail closed on unavailable or unknown condition. Bind trusted actor and exact target; selective record binding only for registered applicable family. Integrate exact Session Record-binding Family and full affected-scope checks; no partial unit scope grants account-wide revocation. Resolve the sole protected authority source from trusted installation/account/assignment identity for all current/future registered eligible operations and targets, independent of ordinary grants/scope; ordinary Users retain exact scope and grant controls. Verify explicit initial Organization current/future child assignment and ordinary provider/child limits. Apply OIP.R014 existing exact internal authority and initial eligible current/future child scope. | 03A,03B |
| 03D | Direct Deny and Deny Exception exact-parent precedence, lifecycle and restriction-governance contracts; Operational/Administrative Delegation, eligibility and no redelegation; current authority and affected-scope restoration. Verify effective authority composition and no privilege amplification. Apply current restrictions and registered delegation eligibility to administrative Session operations. Enforce no Direct Deny or delegation limitation of protected supreme authority, no copying/delegating supreme status; retain ordinary restriction semantics and safety cutoffs. | 03C |
| 03E | Complete shared account/association/credential lifecycle and designated-account replacement, administrative and self-service recovery/lockout protections; effective authorization, session invalidation and concurrent revocation. No approval or delivery bypass; actual root and customer runtime activation in 05/08. Verify exact account, credential/MFA, device and session invalidation/lock effects under SES. | 03A,03D |

**Authority:** Master §§7–9,15; G03–08,10,12–14.

**Exit:** Applicable engine and credential contract tests with real PostgreSQL; all registered predicates and negative paths, scope/denial/redelegation, exact context, lifecycle, recovery and lockout, race/replay and safe errors. External delivery or complete live login is not yet accepted.

### GF-04 — Configuration authority, data protection and approvals

**Entry:** GF-03 accepted; all applicable explicit package prerequisites and authorization established.

| Package | Deliverable | Explicit dependencies |
|---|---|---|
| 04A | Complete authorized configuration governance over 01B resolver; scoped applicability, locked bounds, effective version, history, safe mutation and no unauthorized override. Connect effective authentication/security policy and operation applicability. Resolve SES effective stricter policies, explicit setting override eligibility, defaults and non-overridable bounds. Resolve source-approved initialization values, explicit installation mode and settings applicability; preserve overrides, validate current dependencies and reject unsafe or ambiguous effective policies under MPI. Apply SPI.R006–R007 effective Provider settings and approved applicability/overrides. Apply OIP.R007–R008 canonical Organization settings and explicit inheritance/overrides. | 03C,03D |
| 04B | Independent data/field/record classification, clearance lifecycle/selector/governance, exact read/write, projections, counts/export/search and ED protections; preserve non-disclosable material. Install preservation/legal-hold checks before any eligible cleanup; no new authority or blanket classification. Classify and protect session/history/token fields, safe projections and retention. Protected Super Administrator requires no separate Sensitive Clearance grant; exact field/target applicability and non-disclosable security material remain enforced. | 03D,04A |
| 04C | Central Approval policy/request lifecycle, configured-only decision/precedence, conditional parameters, reviewer authority and protected reviewer views, quorum/stages, stale/replay/expiry, execution cutoff and uncertain outcome reconciliation. Consume current authority/clearance, not grant either. Protected Owner's eligible own operation requires no configured human approval under IAP.R003; audit direct authority, no fictitious vote, stale/uncertain execution or history rewrite. | 04A,04B |
| 04D | Common Operation Integration Contract, exact writer/reviewer bindings, applicable reauthentication, risk confirmation, approval, entitlement and audit gates. Connect clearance/config/role/recovery writers to the same operation contract. Required unavailable prerequisites deny/keep operation non-serving; no mandatory approval floor or automatic approval. Complete SES fresh-proof, administrative and bounded bulk operation/reviewer bindings with per-target checks and no bypass of protected-owner safety, proof or target-validation rules. Apply IAP protected authority and ordinary provisioning participant checks through the same registered operation contract; preserve proof, safety, integrity and audit, and independent lockout protection. Apply MPI.R007 backend operation-specific readiness on existing operation contracts; no new global setup gate, optional dependency or alternate authority. Apply Master §15.4 authenticated creation only, SPI.R015–R016 exact operation checks; reject public provisioning on all clients/hosts. Apply OIP.R002,R014,R019 registered authenticated creation and operation-specific eligibility. | 04A,04B,04C |

**Authority:** Master §§10–11.23; G06–10,13–14/BA/ED.

**Exit:** Actual authorized direct and configured approval paths, exact reviewer eligibility, sensitive disclosure, stale/replay/uncertain outcomes and all implemented writer paths tested. No privileged management until all operation-specific requirements including entitlement and delivery are present.

### GF-05 — Protected communication and operational Main Portal

**Entry:** GF-04 accepted; all applicable explicit package prerequisites and authorization established.

| Package | Deliverable | Explicit dependencies |
|---|---|---|
| 05A | Registered protected-purpose event, template, sender, channel/provider and dispatch contracts used by root authentication/credential/recovery flow where applicable; real required provider qualification, secure content/rendering, No-URL, protected proofs, bounded retry and uncertain-outcome controls. Use same common communication architecture expanded in 06; no fake OTP or automatic successful delivery. Register applicable session security events and required qualified protected communication; other notification delivery follows 06C/D. Apply Group 12 §§16.4–16.7 where relevant; apply CPR.R001–R035 and five independent configuration lifecycles to the bounded initial protected-purpose route and actual qualification. Apply MPI.R002,R004 actual protected route prerequisite inventory for selected mode; qualify before live secret, no unrelated channel or provider requirement. | 03A,04D |
| 05B | Qualify Group 04 §11 INS initial installation and configuration authority, secure bootstrap inputs, canonical ingress and required policy/provider readiness without inventing bootstrap exceptions. Implement protected console-only existing Owner recovery, applicable shared credential/MFA/session and mandatory audit contracts; test forbidden routes and no reusable bootstrap. Qualify separately authorized protected Owner console emergency session revocation without altering recovery or bootstrap authority. Qualify protected Super Administrator role/assignment, exact protected identity, registered root governance and no ordinary bootstrap bypass; verify IAP.S001–S004 prerequisites. Qualify MPI.R001–R003 exact installation inputs and effective policy/route before live secret, mandatory protected password/MFA and INS.R023 committed code handover/retrieval after verified Installed. | 02D,03E,04D,05A |
| 05C | Execute and qualify atomic singleton Main Portal installation including required identity, ownership links, protected User binding/designation and explicitly authorized initial authority. Actual canonical login/logout and English UI shell, owner access and console recovery; enable only registered fully governed root operations. Prove duplicate/concurrent install and unauthorized recovery denied. Expose eligible Main Portal own-session/security activity and administrative management; prove protected owner and limit-admission behavior. Commit and qualify sole protected Super Administrator automatically with Owner during installation; prove IAP.S001–S004 and future registered authority (IAP.S014). Expose only already implemented and qualified operations; all future creation/configuration operations remain non-serving until owning packages qualify. Execute MPI.R003,R006,R008 and applicable MPI.S001–S008: atomic required records, verified code handover, normal first login and English initial setup overview with available registered settings/operations only. No reset, fake completion or mandatory wizard; later capabilities appear as their owning packages qualify. Preserve INS as sole console installation; no public registration or Sub-Portal installation path. Preserve sole INS installation and prerequisites for authorized Organization provisioning at 08B. | 05B |

**Authority:** Master §§4–6,9–10,15,17A; G02–06,09–10,12–14.

**Exit:** Real installed root, actual PostgreSQL and browser, exact installation/credential proof and recovery, provider evidence where applicable, one valid root, protected authority, independent applicable policy, audit and security. No real Sub-Portal/Organization created before this gate; no owner label/ownership bypass.

### GF-06 — Common platform services and communications

**Entry:** GF-05 accepted; all applicable explicit package prerequisites and authorization established.

| Package | Deliverable | Explicit dependencies |
|---|---|---|
| 06A | All applicable Main Portal service-category/capability and Global Business Settings; approved India reference data, date/time/calendar/financial year/display/units, applicability and overrides; safe admin UI under 04D. No module-owned setting takeover. Complete the source-approved §6B presentation/business defaults and applicable reference data; extend the existing setup overview with current effective configuration, actual calendar choices, dependencies and authorized remediation (MPI.R004,R006–R007). Reuse MPI overview/resolver for Provider settings under SPI.R006–R009 when 08B qualifies; no premature serving. Apply OIP.R007–R010 common overview/resolver for Organization at qualified 08B; preserve domain ownership. | 05C |
| 06B | Provider-neutral file/document/storage infrastructure, metadata/versioning, upload validation/malware controls, protected access/retrieval, safe storage accounting interfaces; shared search/report/export/analytics infrastructure with authorized projections. Enforce holds/retention constraints; metered operations not exposed until 07 eligibility. Apply MPI.R004,R007 actual file/storage/scanner and capacity prerequisites only to dependent operations; reflect qualified availability in existing overview. Allocate SPI.R006,R016 actual storage and dependent operation prerequisites. Apply OIP.R007,R012,R019 actual applicable storage/usage dependencies. | 04B,05C |
| 06C | Expand 05A into Group 12 common event/notification architecture: event registration, policy/conditions, recipients, preferences/consent, protected purpose, all approved channels/provider/sender/templates/language/branding controls. Implement applicable eleven inventories; no future-module events or second OTP engine. Register SES security events, eligible recipient/brand/sender and all applicable inventories. Apply Group 12 condition/recipient/channel operation contracts, stable derived check IDs and exact registered capability inventory; resolve any specifically identified mandatory unenumerated behavior before affected work. Bind actual applicable registered communication purposes, initial template/policy definitions and required routes to MPI inventory; preserve protected defaults and activation independence. Apply SPI.R012 qualified protected/ordinary communication and sender isolation. Apply OIP.R016 qualified Organization communication purposes and route isolation. | 05A,06A,06B |
| 06D | Immediate/scheduled/reminder/digest and message/delivery lifecycles, callbacks, bounded retry/failover/fallback, queue/scheduler, out-of-order/uncertain outcomes, history/audit/retention and monitoring. Real provider evidence for required routes; require effective entitlement before commercial dependent dispatch. Verify SES committed-outcome security notifications, retries, deduplication and failure independent of revocation. Apply Group 12 route/attempt selection, retry, reconciliation and no-fallback invariants; apply five CPR lifecycles and all applicable CPR scenarios; no additional lifecycle by inference. Apply MPI.R007 current qualified notification dependencies and safe failure handling; no unrelated optional integration blocks eligible operations. Apply SPI.R012 existing delivery lifecycle and failure boundaries. | 06C |
| 06E | Common Group 15 Support domain: independent customer/provider/internal contexts, tickets and eight lifecycles, routing contract, assignment, SLA/OLA, IAR/escalation, conversation, protected attachments/diagnostics, complaint/mandate, incident/problem, knowledge, feedback and registered events. Integrate exact Support binding, approval/clearance, current projection, security and data owners; keep operations requiring actual customer/provider/commercial/host/client context non-serving until 07F/08E/09D. Use only synthetic isolated fixtures for unavailable business context. Apply MPI.R004–R007 actual support desk, eligible queue/calendar and related prerequisites; no fabricated staffing, service hours or contractual SLA. Apply SPI.R014 common Support definitions, no invented staff or desk activation. Apply OIP.R017 existing Support definitions and current Provider routing prerequisites. | 04D,06B,06D |

**Authority:** Master §§4.11,6.7,6A,6B,10,15,17A; G04,05,10,12–15.

**Exit:** All applicable shared services, registered operations and communication scenarios proven; no wrong recipient/tenant, protected proof cannot be disabled, no URL/secret disclosure, authorized files/search, retry and external outcome evidence. Support kernel and applicable actual operations must meet Group 15 acceptance; commercial-dependent or unqualified customer routes stay closed until 07F/08E/09D.

### GF-07 — Commercial catalogue, eligibility and financial governance

**Entry:** GF-06 accepted; all applicable explicit package prerequisites and authorization established.

| Package | Deliverable | Explicit dependencies |
|---|---|---|
| 07A | Exactly two Base Plan Families, versioned Product/Price Book/Policy, Module and entitlement catalogue, four add-on types, typed composition and explicit restrictions/overrides; register domain.custom, branding.custom, client and unified storage capacity without automatic grants. Include approved initial administrative capability/entitlement applicability without new subscription or capacity exemptions. Apply MPI.R005 commercial initialization policy: register approved families/types and actual eligible definitions, no auto-created production plans/prices/trials or entitlement. Apply SPI.R010 existing Provider/Customer plan and agreement governance only. Apply OIP.R012,R015 existing Customer plan, module and independent eligibility. | 04D,06A |
| 07B | Commercial Account, agreements/revenue models, terms, trial, subscription/add-on lifecycle, renewal/upgrade/downgrade/amendment/cancellation; eligible capacity reservations, atomic usage/counting and overallocation; entitlement restriction and restoration interface; no invented trial or default allow. Apply applicable initial User and Business Unit capacity contracts; reuse existing eligible Organization accounts without duplicate account allocation. Link applicable accepted commercial policy, capacity and current terms to MPI.R007; no new free allocation or universal paid-active creation requirement. Apply SPI.R010–R011 independent capacity and subscription constraints. Apply OIP.R012 actual combined unit and independent User/Provider capacities. | 07A |
| 07C | Independent immutable balanced double-entry commercial ledger, accounting contexts, financial periods, financial account catalogue, registered event/posting and source identity contracts; source events and postings remain distinct. Establish atomic posting, idempotency, period and reconciliation invariants before authoritative financial effects. Bind actual eligible financial account/period and posting prerequisites to MPI.R004,R007, no invented financial records. | 07B |
| 07D | Order/invoice/payment/refund/allocation/reconciliation, provider revenue, settlement/payout/negative balance recovery, immutable snapshots and uncertain external outcomes; integrate all required 07C posting/period contracts before executing financial effects. No real charges or payouts without separate authority. Bind actual qualified payment/provider, legal/invoicing and evidence prerequisites to MPI.R007; no fabricated payment or production terms. | 07C |
| 07E | Compose all commercial and security/approval/notification/usage contracts; configure eligible Main Portal catalogue operations, prove concurrent last-slot and eligibility enforcement with real DB fixtures; connect storage and communications; operational customer purchase/onboarding only at 08. Verify IAP applicable capacity, allocation rollback and independent activation semantics before 08B/C. Verify actual eligible Main Portal commercial configuration and applicable onboarding dependencies under MPI.R004–R007; do not treat optional integrations as universal gate. Qualify SPI.R010–R011 commercial prerequisites and independent provisioning/activation before 08B. Qualify OIP.R012,R015,R019 commercial prerequisites and independent creation/activation. | 07A,07B,07C,07D,06D |
| 07F | Register and integrate Basic Support core applicability, restricted lifecycle/account purposes and Premium Support feature/service entitlements, accepted SLA terms and calendar selection under Group 11/15. Prove no normal business access or implicit premium/paid grant; preserve actual contracts, no third plan family, independent unit subscription or automatic compensation. Operational customer support at 08E. Apply all seven subscription and six account states through the exact independent restricted-purpose eligibility intersection; no implicit new support obligation. Allocate actual eligible support/contract calendar and entitlement prerequisites under MPI.R007; do not infer SLA from engineering defaults. Apply SPI.R014 actual eligible support terms; no implicit contract. | 06E,07E |

**Authority:** Master §§14,6A,16; G09–15, DWL.

**Exit:** Catalogue and two-family semantics, capacity races, plan snapshots, ledger/period/payment/settlement correctness and real applicable sandbox qualification. Verify Group 15 core/restricted support and premium eligibility independently. No fixture subscription or payment authorizes live business access.

### GF-08 — Governed business lifecycle, onboarding and relationships

**Entry:** GF-07 accepted; all applicable explicit package prerequisites and authorization established.

| Package | Deliverable | Explicit dependencies |
|---|---|---|
| 08A | Integrate business lifecycle state transitions, parent-caused cascade, exact restoration/snapshots, account/authority/entitlement/approval/communication consequences and operation-specific exposure gates. Build closure preconditions but keep closure/export/disposal non-serving until 10 if preservation prerequisites missing; future domain/device consequences explicitly assigned to 09. Integrate administrative readiness and independent account/entity/commercial activation and lockout under IAP.R014–R015. Apply MPI.R007 independent lifecycle/operation readiness and dynamic dependency revalidation; no global setup flag. Apply SPI.R017 and Master §13.11 exact Provider transitions and current access fencing; no Customer cascade or automatic restoration. Apply OIP.R018 existing Organization cascade, exact restoration and no Provider/foreign cascade. | 02D,03E,04D,06D,07E |
| 08B | Complete authorized Main Portal/Provider onboarding: Sub-Portal and required designated Provider Account, Organization/Tenant direct or eligible provider relationship, required designated Customer Account. Required records/ownership/binding atomically valid, creation distinct from commercial activation, proper credential delivery, grants and role/scope assignment. Pending identities follow approved lifecycle; no access until each independent gate passes. Qualify Provider and Organization own-session and eligible administrative management; no Provider relationship-derived customer access. Perform IAP.R007–R009/R011–R016: authorized coordinated Main Portal ownership and designation, new Provider/Customer account, independent initial Role, explicit scope/grant, atomic creation; verify IAP.S005–S006 and S009–S013. Initial Organization Administrator includes eligible current/future structural children; no Provider designation of Customer. Verify MPI.S008–S009 against existing IAP requirements, current exact profile/ownership/credential route and applicable capacity; preserve separate creation/activation and Provider/Customer isolation. Deliver SPI.R001–R011,R015–R016: authenticated Main Portal creates Sub-Portal and first designated Provider account; ordinary setup/handover and first login, shared Provider overview and later authorized user/setting operations; no public registration, verify capacity and exact Customer onboarding coordination. Deliver OIP.R001–R012,R014–R015,R019: authenticated direct/coordinated provisioning, exact Customer designation/Tenant, ordinary first login and shared overview; no automatically created unit, new network type or unrelated global gate. | 05C,08A |
| 08C | Eligible Distributor and Shop as direct Organization children, combined capacity, ordinary account creation/association, local role/scope assignment, authorized account management and exact context web workflows. No independent child account tier or subscription; exercise real multi-tenant browser/API and adverse state/capacity changes. Qualify Distributor/Shop user self-service, full affected-scope administrative control, unit overlap, bulk and limit tests. Perform IAP.R010/R012–R016: independent Distributor/Shop initial Role and eligible existing/new Organization account (parent Administrator permitted), exact association/scope, expressly authorized local management, Main Portal ownership coordination and combined capacity; verify IAP.S007–S013. Apply MPI.R007 applicable initial unit provisioning dependencies, without a new unit setup concept or independent subscription. Reject unauthenticated Distributor/Shop and associated account creation under Master §15.4; preserve Organization context. Deliver OIP.R011–R014,R019: validate existing exact Parent before unit creation, combined capacity, ownership coordination, independent unit role and eligible existing/new Customer account. | 08B |
| 08D | Distributor–Shop mapping, recipient-only acceptance, all seven states, expiry/withdrawal/rejection, duplicate pair prevention, deactivation/restoration/termination, selective record binding, exchange and receiver-acceptance contracts. Integrate endpoint lifecycle effects before mapping is enabled; no fictional business-document module. Apply OIP.R018–R019 current mapping eligibility and independent receiver acceptance. | 08A,08C |
| 08E | Operational Group 15 customer/provider/internal support: current primary-provider routing, eligible requester/desk/agent, independent complaint/security review, qualified communication mandate, restricted pre-login/continuity and customer/agent portals, current entitlement and lifecycle effects. Verify actual multi-tenant records, SLA and provider accountability, no peer/upstream disclosure. Expose only qualified existing entry/brand/sender contexts; custom-host/native-dependent operations withheld until 09D and migration/closure until 10B/C. Deliver SPI.R014 actual Provider desk readiness, current routing and IAR/continuity. Deliver OIP.R017 current Provider support, truthful brand and exact requester/affected entity. | 06E,07F,08B,08C,08D |

**Authority:** Master §§5–7,12–16; G01–13,15.

**Exit:** Actual governed end-to-end onboarding, root/provider/customer isolation, identity/ownership and role boundaries, independent activation, capacity, account/session effects, mapping expiry/terminality and race tests. No live route with unimplemented required lifecycle/eligibility. Verify operational Support routing, complaints and actual restricted intake with eligible current context. Closure, migration, DNS and client capabilities remain separately unavailable until their packages.

### GF-09 — Domain, White Label and application clients

**Entry:** GF-08 accepted; all applicable explicit package prerequisites and authorization established.

| Package | Deliverable | Explicit dependencies |
|---|---|---|
| 09A | Central exact-host registry, entitlement/uniqueness/reservation, one non-serving replacement candidate, DNS control/routing/TLS, all ten domain states, renewal/reverification/release and revocation fences; no registrar, wildcard customer domain or managed subdomain. Reflect actual domain configuration/qualification and entitlement in MPI inventory; custom host not required for initial canonical installation or unrelated operations. Apply SPI.R013 optional domain eligibility and no registration on any host. Apply OIP.R016 optional Organization hostname and independent feature eligibility. | 07E,08B,06B |
| 09B | Canonical and host-bound authentication/session, trusted edge, same-origin API, independent brand resolution, safe logo/favicon/colors and eligible Shop presentation; protected storage, legal/security disclosures, fallback, no host authority. Verify all applicable domain lifecycle and commercial/account changes before enabling serving. Verify exact host/session generation, secure cookies and same-origin session projections. Apply OIP.R016 exact Organization host/brand and account context; no public registration. | 09A,08A,06B |
| 09C | Desktop tenant activation, expiring single-use secret and success-only capacity; one active Mobile instance per User; supported native clients, shared API, device/session/revocation and entitlement/lifecycle consequences. No separate branded binaries or new platform by inference. Verify native OS-protected rotating tokens, separate activation/session capacities and old instance fencing. Apply OIP.R017 independent tenant Desktop and User Mobile activation/session/capacity. | 08C,07E,03E |
| 09D | Actual controlled staging DNS/TLS and browser/client/device verification: replacement, old-host denial, replay, expiry/suspension, cache/worker races, domain/brand independence, canonical recovery and migration interface; qualify Group 15 provider-branded support, intake, sender/notification, no canonical support redirect, same-origin and cross-client leakage protection; no serving until each qualifying route passes. Qualify SES across supported clients, host contexts, remote revocation, security UI and brand isolation. Verify Master §15.4 and SPI.R013 on canonical/custom hosts and applicable clients; no public provisioning. Qualify OIP.R016–R017 actual host/client/communication/support isolation. | 09A,09B,09C,08E |

**Authority:** DWL.R01–R64/S01–S66/C01–C23 and matrices; Master §§6.6,14–16; G03–15.

**Exit:** Real controlled DNS/TLS and approved target clients, single serving hostname, no cross-host/tenant replay, valid fallback subject to independent controls, correct revocation and lifecycle consequences. Live production changes not authorized.

### GF-10 — Preservation, migration, closure and operational resilience

**Entry:** GF-09 accepted; all applicable explicit package prerequisites and authorization established.

| Package | Deliverable | Explicit dependencies |
|---|---|---|
| 10A | Complete Group 13 record categories/retention/legal hold, provider-neutral archive and object storage, retrieval/restoration, offboarding/export and eligibility gates using earlier data-owner/history/audit/preservation contracts; no deletion until verified prerequisites. Apply separate SES history/security activity/audit record retention, hold and disposal contracts. | 06B,08A,09D |
| 10B | Service Provider migration preserves Organization/Tenant identity, ownership, users, structure, mappings/data/history, commercial/financial continuity and hostname/branding; current authority cutover/fencing, recovery and independently eligible routing. Apply Group 15 ticket continuity, separate provider responsibility/SLA history, minimal handover, former-provider and stale-job/sender fencing. Verify SES migration cutover and former-provider session/host/token/worker fencing. Apply SPI.R017 independent Provider continuity and current customer/provider access cutover. Apply OIP.R018 migration preservation and current authority/terms/routing revalidation. | 08D,08E,09D,10A |
| 10C | Complete governed closure/offboarding and integrated cascades, exact restoration, preservation, authorized disposal and verification, pending work, domain/device release and history/ledger protection. Preserve Group 15 Support ticket, communication, complaint, SLA and audit obligations. Qualify all withheld lifecycle/exposure paths before enabling; no destructive shortcut. Verify SES closure and preservation without terminal revival. Apply Master §13.11 and SPI.R017 closure prerequisites, no Customer cascade or unauthorized transfer. Apply OIP.R018 existing cascade/restoration and individually Closed children before Organization closure. | 10A,10B |
| 10D | Application backup/restore, observability, load/stress, capacity, queue/database/storage/outage failure and recovery, incident/reconciliation and operational readiness under approved isolated test scope. No Development Server backup or infrastructure change by inference. Qualify MPI.R008 startup, restore, preserved settings, proof/installation fences and actual monitoring/recovery at existing readiness gates. Qualify SPI.R009 restore/restart preservation and operation-specific readiness. Verify OIP.R010,R019 restart/restore and source-linked operation readiness. | 10A,10B,10C |

**Authority:** Master §§13–17A,18; G01,03–05,07–14, DWL.

**Exit:** Actual migration/closure/restoration, independent preservation, legal hold prevents disposal, archive integrity, no former provider access, history/ledger continuity, real authorized recovery and workload evidence. All earlier assigned deferred integration gates closed.

### GF-11 — Foundation final acceptance and release readiness

**Entry:** GF-10 accepted; all applicable explicit package prerequisites and authorization established.

| Package | Deliverable | Explicit dependencies |
|---|---|---|
| 11A | Full requirement, operation, lifecycle, scenario and dependency traceability; current source/schema/API/UI/Agent Contracts and all applicable original Foundation gates plus BA/ED/CS/DWL/SUP/SES; no duplicate authority or unresolved normative ambiguity. Trace INS.R001–R027, INS.S001–S027, CPR.R001–R035, CPR.S001–S035, SES.R001–R033, SES.S001–S042 and applicable ASVS 5.0 Level 2/risk-selected Level 3 controls to exact operations/tests/evidence. Use the Foundation Requirement Map as allocation input, not exhaustive individual coverage; complete exact clause/operation/scenario/test/evidence and all independent ASVS and Foundation gates. Trace IAP.R001–R016 and IAP.S001–S014 against actual operation/test/evidence and all applicable source contracts. Trace MPI.R001–R009 / MPI.S001–S010 to canonical source clauses, applicable registered settings/records/operations and actual tests/evidence. Trace SPI.R001–R018, SPI.S001–S028 and Master §§13.11,15.4 to exact operations, settings, tests and evidence. Trace OIP.R001–R020 and OIP.S001–S032 to exact registered operations/settings and evidence. | 10D |
| 11B | Execute full cumulative backend/frontend suites, real fresh/populated upgrade and deterministic concurrency, actual browser E2E, native/provider qualification, security/tenant isolation, dependency and accessibility gates; verify independent coverage and protected core. Execute SES lifecycle, concurrency, cross-client, scope, immediate revocation and ASVS verification; enforce all stronger CBMS controls. Execute cumulative IAP acceptance across all five levels and every affected entry path, including protected-root current/future authority, ordinary isolation, atomic creation, capacity races, proof gates and lockout. Execute cumulative MPI acceptance, protected policy and first-login handover, initialization/default preservation, partial configuration, failure and operation-specific readiness without global blocking; preserve all existing gates. Execute cumulative SPI scenarios including all-host/client public registration denial, Provider lifecycle without Customer cascade, isolation and existing MPI/IAP/INS regression. Execute cumulative OIP scenarios including Organization-first creation, capacity, first login, module readiness, cascade/migration and prior MPI/SPI/IAP/INS regression. | 11A |
| 11C | Approved load/recovery/backup-restore and release/CI/CD integrity, environment, migration and rollback boundaries, final evidence bound to exact revision. Verify actual applicable configuration qualification and recovery/restore preservation at the existing release boundary; no new gate. Verify SPI actual applicable configuration, continuity and recovery at existing release gates. Verify OIP actual applicable configuration, continuity and recovery within existing gates. | 11B |
| 11D | Independent reviewer and owner acceptance against all mandatory requirements; fix verified defects and rerun affected cumulative tests. Record Foundation final acceptance separately from production authorization; no new independent module before acceptance. | 11A,11B,11C |

**Authority:** G14.05–14.12, BA/ED/CS, G01–15 and DWL.

**Exit:** All applicable mandatory scenarios pass, 100% traceability, backend line and four independent frontend metrics ≥90%, no unresolved mandatory failure/flakiness or missing evidence, independent final approval; no zero-future-defect claim.

## 5. Cross-cutting acceptance contract — applies to every package and stage

| Gate | Required evidence |
|---|---|
| A — authority and scope | Actual commit/worktree, approved stage, affected normative clauses, operation inventory, explicit allowed/prohibited changes; no implicit approvals. |
| B — design and dependencies | Canonical data owners, constraints, operation bindings, independent context/security/entitlement/approval/clearance gates, lifecycle matrix and SSOT references; assess all earlier stages. |
| C — implementation quality | Applicable CS coding standards, formatter/static analysis, lint/typecheck/build, dependency checks, no duplicate writers/engines, reliable migrations, no unsupported hardcoded configuration. |
| D — requirement tests | Every applicable mandatory positive/negative/boundary/invalid-input/transition/authorization scenario executed with meaningful assertions; test direct API not only UI. Map requirement IDs to tests/evidence. |
| E — PostgreSQL | Real fresh and applicable populated upgrades, DB constraints and authorized rollback/recovery boundaries, dev/test isolation, representative multi-tenant fixtures, atomicity and deterministic races on the same dataset using independent connections. No destructive development DB tests. |
| F — security & resilience | Cross-tenant/peer/host/context denial, missing permission/scope/eligibility, direct deny/clearance/approval bypass, secret-free errors/audit, replay/idempotency, stale context, failure and restoration. Applicable RLS and other BA/ED gates; no weakening Stable Core. |
| G — web/client/runtime | Actual frontend/backend E2E with persisted effects, English friendly UI, template preservation, responsive and applicable WCAG 2.2 AA, Chromium/Gecko/WebKit and supported actual browsers; client/provider/worker runtime evidence as applicable. |
| H — coverage | Backend application-wide line ≥90%; frontend lines ≥90%, statements ≥90%, functions ≥90%, branches ≥90% independently. Cumulative executable source including untested files. No combined score, arbitrary exclusions, lowered gates or fixture-only claim. If a component genuinely does not exist or is not in the accepted stage, record N/A/blocked with reason and later mandatory gate; never report 100% without measured source. |
| I — regression and cross-impact | Re-execute applicable earlier accepted critical flows and cumulative test suites on the same relevant revision; independently recheck affected past evidence after change; preserve all approved prior invariants. |
| J — acceptance | Actual executed commands, pass/fail/blocked/not-run/flaky, environment/schema/dataset, coverage denominators, defect/remediation evidence, Git scope and review. Independent acceptance; no self-report or screenshot alone. |

The above ten review categories organize existing gates; they are not replacements for the original 22 Foundation gates, and do not reduce BA/ED/CS, security, performance, release or independent final acceptance obligations. Use only authorized justified exclusions. A coverage percentage is not proof of behavioral correctness. Require 100% traceability and successful mandatory scenarios, not an unsupported promise of mathematically error-free software.

### 5.1 Regression impact inventory

For each change evaluate applicability of all of: entity structure, ownership, provider relationship, account binding, authentication/recovery/MFA/session/device, catalogue/roles/grants, scope/delegation/deny, approval/pending effects, data protection/errors, configuration/defaults/overrides, subscriptions/capacity/billing, mapping/exchange, DNS/branding/host cache, events/communication, support/brand identity/SLA/complaint/continuity, audit/history/retention, database/schema/migrations, API/clients/UI, jobs/integrations, operational performance, security and documentation. Record affected earlier package, invariant, test, result and evidence; for N/A record reason. Do not rerun unrelated expensive audits merely to fill a report, but cumulative tests and protected security gates remain mandatory.

### 5.2 Stage status and stop conditions

Use the existing single development-status register with distinct implementation, verification and acceptance states. For each package record scope and exact evidence. A package may be implementation-complete but verification-blocked; no next independent stage begins until required current stage acceptance. An unavailable required test provider/runner is not a verification PASS; unresolved original normative coverage is not documentary acceptance unless closed through the Group 14 Decision 14.02 procedure. Fix defects in the current authorized boundary, rerun impacted tests and regression; if an actual required dependency is missing, stop that operation and escalate for approval rather than bypassing or redesigning the roadmap. Within the current stage finish safe authorized work where feasible. Do not create new concepts or silently change roadmap order.

### 5.3 Stage handover template (single concise report)

- Roadmap stage/package; exact normative references and accepted scope.
- Baseline and final revision, branch, worktree, changed files, actual schema/runtime/configuration (no secrets).
- Deliverables and operation/requirement/scenario traceability; test evidence and previous-stage cross-impact.
- Independent coverage results/denominators and applicable N/A justification.
- Failures, skipped/blocked cases, defects fixed, outstanding mandatory work, independent reviewer verdict.
- Exact local commit/push status and authority; owner acceptance and next authorized scope only. No new backup or redundant permanent report by default; maintain only the necessary current evidence/status governance.

## 6. Normative and common service delivery map

The following map is a planning index, not a substitute for requirement-level traceability at G0.

| Normative area | Primary packages | Integrated completion |
|---|---|---|
| G01 Mapping | 08D | 10C,11 |
| G02 Ownership | 02A–D | 05C,08B,10B/C,11 |
| G03 Account Binding | 02C/D | 03,05C,08,09,10,11 |
| G04 Authentication | 03A/E | 05,06,08,09,11 |
| G05 Account Governance | 02C,03E | 05,08,10,11 |
| G06 Resource/Action/Permission/Role | 03B/C | 04D,05C,08,11 |
| G07 Scope/Delegation | 03C/D | 04,08,09,10,11 |
| G08 Deny/Record Binding | 03C/D | 04D,08D,11 |
| G09 Approval | 04C/D | 05–11 |
| G10 Data Protection | 01D,04B | 04D–11 |
| G11 Commercial | 07A–E | 08–11 |
| G12 Notification/Communication | 01C,05A,06C/D | 07–11 |
| G13 Retention/History/Audit | 01C/D,04B,06B | Every record-owning package; 10A–D,11 |
| G14, BA, ED, CS | G0, every package | 11 |
| G15 Support & White Label service desk | G0,03B/C,04D,06E,07F,08E | 09D,10B/C,11 |
| DWL supplement | 07A,09A–D | 10B/C,11 |
| Master §6B Global Settings | 01B,04A,06A | 07–11 |
| Master §§13,16 Lifecycle/Migration | 02B/D,08A/D | 09,10B/C,11 |

### 6.1 Master §6A — fifteen Platform-wide Service Categories

All applicable Foundation capabilities in each category must be mapped to actual requirement-level deliverables. Domain report calculations and future-module business operations remain outside Foundation.

| Category | Initial/primary delivery | Integration/acceptance |
|---|---|---|
| A1 Identity & Authentication | 02C,03A/E | 05,08,09,11 |
| A2 Authorization & Policy Evaluation | 03B–D,04D | Every exposed writer,11 |
| A3 Security & Trust | 01B/D,03A/E,04B | 05,06,09,10,11 |
| A4 Configuration & Policy Management | 01B,04A | 06A and domain settings,11 |
| B1 Communication & Notification | 05A,06C/D | 07–11 |
| B2 File, Document & Storage | 06B | 07E,09B,10A/C,11 |
| B3 Workflow & Approval | 04C/D | 05–11 |
| B4 Integration & API | 01A/B,04D | 05–11 |
| B5 Event & Messaging | 01C,06C/D | 07–11 |
| B6 Localization & Reference Data | 01B,06A | 08–11 |
| B7 Search, Reporting & Analytics Infrastructure | 04B,06B | 07–11 (shared infrastructure only) |
| C1 Audit & History Infrastructure | 01C/D | Every record-owning operation,10,11 |
| C2 Observability & Monitoring | 01C | 06D,07,09,10D,11 |
| C3 Background Processing & Scheduling | 01C,06D | 07,09,10,11 |
| C4 Platform Administration & Operational Management | 05C,06A,06E,07E | 07F,08E,09D,10B/C,11 |

The fourteen BA logical responsibilities are covered by: Platform & Business Structure (02,05,08,10); Identity & Account Governance (02,03,05,08); Authentication & Security (01,03,05,09); Business Ownership (02,05,08); Business Relationships (08); Authorization (03,04); Approvals (04); Data Protection (01,04); Commercial (07); Notification & Communication (05,06); Audit & Accountability (01 and every applicable operation); Data Governance (01,04,06,10); Configuration (01,04,06 and domain-owned settings); Support & Service Desk (06E,07F,08E,09D,10B/C,11). These are logical responsibilities, not a mandate for separate physical services/packages/databases.

### 6.2 Deferred integration closure register (mandatory dependency links)

| Qualified earlier contract | Withheld dependent operation | Mandatory delivery before exposure |
|---|---|---|
| 02 structural/binding model, 03 security | Actual Main Portal installation/login | 05A–C |
| 02–04 subordinate structural/account/authorization contracts | Actual subordinate/account activation and management | 06D,07E,08A–C |
| 04 operation/approval/clearance | Writers requiring missing commercial/delivery prerequisites | 05,06,07,08 as applicable |
| 06 shared storage/communication | Metered or commercial-dependent public operations | 07E and eligible actual entity in 08 |
| 07 commercial and entitlement contracts | Live customer onboarding, account activation and capacity-consuming operations | 08A–C |
| 08 business/account/mapping lifecycle | Hostname and client dependent operations | 09A–D |
| 06E Support kernel, 07F applicability | Actual customer/provider operations | 08E |
| 08E Support workflows | Custom host/native-dependent support, sender and brand qualification | 09D |
| 08E/09D Support workflows | Provider migration/closure/retention effects | 10A–C |
| 08/09 lifecycle interfaces | Full provider migration, closure, archive/offboarding/disposal | 10A–C |
| All accepted stages | Foundation final acceptance and release readiness | 11A–D |

A later gate does not waive an earlier applicable requirement. Add exact requirement/operation-level links to the single status register at G0 and during delivery; no unnamed deferred mandatory work.

## 7. Beyond Foundation — separate concept review and development authorization

The approved product vision includes Accounting, Product/Item, Inventory, Warehouse, HR, POS and Reports/Analytics, with independent/shared responsibilities under Master §§6C–6H and GST registration under §12A. Their business semantics are not to be designed or developed prematurely. The following is a dependency-oriented **candidate planning horizon**, not an approved business-module implementation sequence:

- Shared reference contracts, Product/Item identity, attributes/variants/units/packaging and approved GST registration/classification/rate capabilities are prerequisites for their consuming price, stock and transaction flows. Independent accounting context/ledger/posting/period foundations may be prepared at a separately approved Accounting stage; Foundation commercial ledger is not the customer accounting ledger.
- Pricing and tax determination consume authoritative product/registration/rate and context records; immutable transaction snapshots are required where applicable. Inventory owns stock movements and balances; Warehouse owns physical custody/tasks/location and may depend on shared Product/Inventory contracts, not duplicate them.
- POS and later approved transaction flows depend on appropriate pricing, tax, stock, payment and accounting integration contracts; exact order and operations require separate module decisions. HR may be independently sequenced subject to identity/authority and approved module dependencies. Reports/Analytics infrastructure is shared; each domain owns the meaning of its reports and calculations.
- Each module needs its own approved concepts, operation/permission/event/communication inventories, data-governance inventory, lifecycle, UI, acceptance and cross-impact, reusing common Foundation services. E-commerce, Service Centre Management and Warranty Management are current exclusions (Master §2.4).

No additional roadmap stages or business-module scope are approved by this horizon.

## 8. Execution authority

G0 readiness and each independent stage's execution authorization and acceptance are separate from roadmap approval. This document establishes the current sequence only. No application development, Git synchronization on the Development Server, production deployment or new business concept is authorized. Maintain one current roadmap, one status register and the current authoritative normative references. Change sequencing only with explicit owner authorization; correct verified dependency defects before affected work begins. Do not preserve superseded alternatives as active instructions or require historical source for implementation.

