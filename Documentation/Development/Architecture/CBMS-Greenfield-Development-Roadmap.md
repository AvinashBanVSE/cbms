# CBMS — Greenfield Foundation Development Roadmap

**Status:** APPROVED — Project Owner, 6 December 2026  
**Version:** 1.0 | **Date:** 2026-12-06  
**Normative review baseline:** GitHub `AvinashBanVSE/cbms`, `main` at `2dc704b6910ae0108f28c9ab1ec553a6da1e20da`.  
**Scope:** Foundation-first development, sequencing, acceptance and traceability. Not a new business specification or permission to implement, commit, push or deploy.  
**Approved replacement:** GF-01–GF-09 and G0 supersede the prior development sequence as of 6 December 2026. The prior nine-stage wording was not fully recovered; this is a new approved roadmap, not a reconstruction. [Owner approval record](../../Historical/Decision-Records/greenfield-roadmap-approval-20261206.md).

## 1. Authority and execution boundary

Use the current [Documentation Index](../../README.md), [Master Decisions](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md), [Groups 01–14](../../Normative/Groups-01-14), [Coding Standards](../../Normative/Development-Standards/CBMS-Coding-Standards-and-Inline-Documentation.md) and [Domain and White Label Governance](../../Normative/Master/CBMS-Domain-and-White-Label-Governance.md). Group 14 includes the BA (50 rules/40 scenarios) and ED (23 rules/24 scenarios) contracts. The original 22 Foundation gates, all applicable numbered requirements and scenarios and source-coverage limitations remain binding. This roadmap does not claim that missing original text is recovered or that the summary below exhausts all requirements.

The greenfield decision means no reuse of historical application source, migration history, completion counts, historical test results or archived roadmap as an implementation baseline. The qualified environment and current approved concepts are preserved. The current remote contains documentation; local development state is separate. Existing Development Server configuration commits must not be lost or overwritten. Existing AUTH workstream and technical-reference descriptions must not be mistaken for greenfield implementation evidence. Use the existing [single development-status register](../Backlog/authorization-development-backlog.md) for greenfield status. Source-derived technical references must be reconciled to the actual greenfield baseline at G0 and as work is delivered; preserve historical evidence separately without inventing status. This publication is authorized documentation only, not application development.

The Foundation is a domain-oriented Laravel 13 API-only backend with Next.js/TypeScript web UI, approved AdminCN/shadcn conventions and PostgreSQL. English-only UI; India-only, INR, UTC instants, Asia/Kolkata business display/scheduling; UUID v7; stable core, independent entity/account/ownership/provider/mapping/scope/permission/approval/clearance/entitlement semantics. No automatic rights from hierarchy, ownership, relationship, hostname, subscription or role name. No unapproved libraries, infrastructure topology, business modules, APIs, credentials, deployment or production data.

## 2. Gate G0 — baseline readiness (before Stage 1; not a tenth development stage)

1. Explicit owner approval of this roadmap and separately authorized Stage 1 scope. Record approval and reconcile Group 14 roadmap references, Master/index and the single development-status register as appropriate. Preserve fourteen concept groups and both supplementary specifications; do not introduce a fifteenth concept group.
2. Establish remote `main`, local branch, HEAD, dirty status and ancestry. Last reported local commit `83248dad98c4fc7a43089752148b54569f926667` was four commits ahead of its then remote-tracking reference; the remote has since advanced. No blind pull/reset/force-push. Obtain authorization for a non-destructive synchronization strategy, verify the resulting actual tree and preserve the accepted local configuration corrections. Do not infer current HEAD from reports.
3. Verify actual source, package manifests, scaffold, test/coverage tooling, PostgreSQL identities and isolation, relevant installed skills, protected-core controls, runtime and available CI configuration. Reuse valid environment qualification evidence only while the same relevant configuration remains unchanged. Verify current protected credential sources `backend/.env` and `backend/.env.testing` without restoring the removed project `.openhands/` copies. Do not repeat completed infrastructure audits without a reason. Resolve any actual blocker before use.
4. Establish the approved frontend template source/version, licensed assets/dependencies, compatibility, actual feature inventory and template acceptance boundary before adopting it. No assumed legacy frontend. Establish logical domain responsibilities, data ownership, allowed dependency directions, schema and RLS applicability review per BA contract from the actual baseline. Decide physical implementation only with evidence; no mandatory microservices or separate tenant DB.
5. Create the requirement-to-work-package traceability view in the existing SSOT/status architecture. Enumerate all current approved requirements, scenarios, operations, lifecycle matrices, registered inventories and acceptance gates from their authoritative sources. Map each to an implementation package, tests and verification owner; distinguish future-module-only requirements, unresolved source coverage and true N/A. Require explicit resolution of any conflicting authority or missing information that affects a package. Do not manufacture missing rules or relax gates.

**G0 exit:** authorized baseline and integration strategy, actual clean/controlled worktree, known runtime, documented scoped blockers and an executable Stage 1 plan. No application work starts if a mandatory entry condition fails.

## 3. Sequence and dependency strategy

| Stage | Scope | Required prior stages | Main acceptance outcome |
|---|---|---|---|
| 01 | Platform kernel and protected Main Portal | G0 | Secure installed root and shared security/technical foundation |
| 02 | Business structure, ownership and account-context integrity | 01 | Valid independent entity identities and structural/service relationships |
| 03 | Central authorization, roles, scope and account governance | 01–02 | Complete core authority and account contracts, independently verified |
| 04 | Approval, configuration, sensitive data and governed administration | 01–03 | No privileged writer or protected disclosure bypasses central controls |
| 05 | Common platform services and notification/communication | 01–04 | Reusable, controlled platform settings, event and communication services |
| 06 | Commercial foundation, operational onboarding and mapping | 01–05 | Eligible provider/customer operations and safe relationship flows |
| 07 | Custom domain, White Label and application clients | 01–06 | Qualified hostname/client access with independent security and entitlement |
| 08 | Integrated lifecycle, provider migration, data governance and resilience | 01–07 | Closure, migration, preservation, recovery and operational continuity |
| 09 | Integrated Foundation final acceptance and release readiness | 01–08 | Independent final evidence and owner acceptance; no automatic production deployment |

The sequence is serial at stage level. Within a stage independent bounded work packages can be coordinated by the Management Server only when dependencies and write boundaries are known. A package is a cohesive acceptance unit, not a microtask or a new concept group. The approved labels `GF-01`–`GF-09` are roadmap locators, not old CBMS/AUTH workstream IDs. The packages below are cohesive work units, not separate policy engines.

### 3.1 Resolve bootstrap and cyclic dependencies without bypass

Main Portal must exist before subordinate business identities; a protected installation owner and registered root authority are needed to create it and access its governed operations. The Resource/Action/Permission catalogue definition is independent of a particular entity and can be registered early. A concrete entity-owned Role requires its owning entity; assignments require a valid account/context, applicable role and authority/scope. Account creation and role assignment are distinct operations, not a single mandatory order for every flow. The installation-bound protected account is the approved special bootstrap path, not a generic admin bypass. Never derive permission from the label Owner/Admin or legal ownership.

Use one real shared kernel from Stage 1: context enforcement, audit/history capture, registered operations, configuration bounds, error disclosure, DB transaction integrity, basic authentication and only those protected delivery paths required by the installed root flow. Expand the same mechanisms in later stages. No temporary allow-all evaluator, placeholder entitlement success, fake approval decision, fake OTP, mock provider acceptance, second database or shadow business authority in a live path. An operation may be delivered as a tested internal contract before its public writer is enabled. If a necessary approval, entitlement, notification/protected proof, lifecycle, clearance or audit prerequisite is not implemented/verified, the dependent public operation must not be exposed or execute. Record that restriction explicitly; it is not full workflow acceptance. Use actual PostgreSQL synthetic fixtures and purpose-scoped test harnesses for contract tests, never production authorization bypass. Every stage may be closed only against its explicitly defined acceptance boundary; deferred end-to-end gates are assigned to a later named package, not forgotten. Any unmet requirement inside the current boundary blocks closure.

## 4. Detailed work packages and acceptance

### GF-01 — Platform kernel and protected Main Portal

**Entry:** G0 passed; approved technical baseline and installation authority. No Sub-Portal or Customer operation required to install the root.

| Package | Work and concrete deliverable | Prior dependencies |
|---|---|---|
| 01A | Actual greenfield backend/web scaffold, domain responsibility boundaries, versioned API/error/validation conventions, database migrations, UTC/UUID conventions, repeatable testing and coverage/CI gates; review template before integration. | G0 |
| 01B | Common bounded configuration primitives, registered operation/catalogue kernel, server-owned account/context checks, mandatory audit/event capture and safe failure behavior; DB constraints, transaction/idempotency primitives and required data-owner/RLS review. | 01A |
| 01C | Main Portal identity and installation singleton; protected installation-bound administrative account, approved bootstrap/credential establishment, secure console-only recovery; no public owner re-creation. Implement the minimal real authentication/session/protected communication and mandatory security functions used by this flow, following Groups 03–05/12. | 01B |
| 01D | Canonical Main Portal web entry, sign-in/sign-out and protected owner access, appropriate English-only shell/navigation and direct API enforcement. Register only actual supported operations; other management screens remain unavailable until their contracts are ready. | 01C |

**Authority:** Master §§2–4, 5–6, 9, 10, 15, 17A, 18; G03–05, G06, G10, G12–14, CS/BA/ED. **Exit:** clean real PostgreSQL installation, repeatable setup behavior, concurrent installation cannot establish two protected roots, unauthorized/replayed bootstrap denied, root session and recovery controls proven, no route/label bypass, mandatory audit and errors safe, baseline web/browser tests and cumulative quality gates pass. An installed Main Portal is not yet a complete customer onboarding product. Validate fresh and populated upgrade as applicable; retain prior accepted security tests.

### GF-02 — Business structure, ownership and account-context integrity

**Entry:** GF-01 accepted; Main Portal trusted identity and context kernel available.

| Package | Work and concrete deliverable | Prior dependencies |
|---|---|---|
| 02A | Canonical Business Identity, Sub-Portal provider, Organization business and Tenant relationship, Distributor/Distribution Unit and Shop types; distinguish structural parent from service provider. Enforce valid parent/type/cardinality, global stable identity and exact tenant boundaries at DB and service level. | 01 |
| 02B | Independent Owner Master and Ownership Links, corrections versus ownership change, minimum valid owner, authorized Main Portal write/read boundaries, immutable history and integrity. | 02A |
| 02C | Authoritative exclusive Main Portal, Provider and Customer account binding model; Organization associations for Distributor/Shop, no independent account tier. Define business state and exact lifecycle invariants required by these records. | 02A–B |
| 02D | Governed structural/ownership service contracts, authorized discovery/read and internal create/transition validators; representative multi-provider and multi-Organization synthetic fixtures; tie mutation exposure to completed central authorization, approval, commercial and account setup dependencies. | 02A–C |

**Authority:** Master §§3–7, 13, 15–16; G02, G03, G05, G10, G14. **Exit:** valid five business types, invalid parents rejected, Organization service provider never becomes structural parent, sibling/tenant isolation enforced, independent owners legal and non-authorizing, exclusive binding constraints, invalid lifecycle transitions rejected, no incomplete record violates mandatory invariants. Test cross-tenant foreign-key/record substitution, duplicate IDs, concurrency and lifecycle impact. Public production onboarding is not accepted here; full governed writers are completed and exercised in GF-04/GF-06. Fixtures are not evidence of commercial eligibility or live account activation.

### GF-03 — Central authorization, roles, scope and account governance

**Entry:** GF-02 accepted; real entity/context identities available, shared security and operation kernel established.

| Package | Work and concrete deliverable | Prior dependencies |
|---|---|---|
| 03A | Development-registered Resource, Action, Permission and exactly Normal/Sensitive categories; applicability and supported operation bindings, global status/assignability, versioned Global/Local Role Templates and entity-owned Role lifecycle. | 01–02 |
| 03B | Central RBAC+ABAC effective authority: independent available scope, assigned scope, associations, user/role grants, grant ceilings, operational/administrative delegation and no redelegation; exact scope/lifecycle restoration. | 03A |
| 03C | Central Direct Deny and narrower exceptions; Mandatory Target Validation on all operations, selective record binding as approved; no implicit grants or broadened eligibility. Preserve deny precedence and exact context. | 03B |
| 03D | Complete shared User identity, exclusive account lifecycle, designation, credential setup, password/OTP/MFA, login identifiers, throttling, sessions/token/recovery and lockout protection for applicable web account contexts; extend Stage 1 mechanisms, not replace them. Local account-management and assignment contracts use actual authority; protected external delivery must be complete before real account activation. | 03A–C, 02C |

**Authority:** Master §§7–9, 15; G03–08, G10, G12, G14/ED. **Exit:** central evaluator is authoritative, all registered implemented contracts covered, identical role names across businesses do not share grants, scopes/denies/expiry/delegation prevent amplification, invalid cross-context login/assignment rejected, removal/revocation invalidates applicable authority and sessions, lockout protection works, no caller can nominate a context or bypass evaluator. Test API/worker/console/indirect routes where implemented, race conditions and protected account cases. Writers that require configured approval, sensitive clearance or as-yet-unavailable protected delivery remain non-serving until GF-04/GF-05 and operational onboarding at GF-06. Do not claim those integrated scenarios passed merely from unit tests.

### GF-04 — Approval, configuration, sensitive data and governed administration

**Entry:** GF-03 accepted; exact eligible actors, roles, scope, targets and permission semantics exist.

| Package | Work and concrete deliverable | Prior dependencies |
|---|---|---|
| 04A | Common default/inheritance/override/version and authority resolution; register applicable operation and policy configuration definitions, bounds, ownership, effectivity, audit and precedence. | 01B, 03 |
| 04B | Central approval policy/request engine, reviewer authority, optional policies, conditional parameters, composition, stage/quorum, stale/expired/invalid requests, execution cutoff and uncertain outcome reconciliation. No universal floor or arbitrary caller-selected reviewer. | 04A, 03 |
| 04C | Independent field/data classification and clearance, exact resource/field/record protection, read/write/export/indirect disclosure, error safety, restoration and approved approval integration. | 03, 04B |
| 04D | Complete existing supported privileged writers from GF-01–03 through central Common Operation Integration Contract, operation-specific reviewer binding, reauthentication/risk confirmation where applicable and real web administration UI. Enable only those independently eligible operations whose complete prerequisites exist. | 04A–C |

**Authority:** Master §§10–11.23; G06–10, G13–14/BA/ED. **Exit:** configurable no-approval paths and configured approval paths verified, reviewers cannot execute unauthorized operations, stale requests/replays and uncertain outcomes fail safely, explicit deny/scope/clearance still enforced, mutation and audit atomic or equivalent durable contract, no hidden UI/API/bulk/worker bypass. Apply the same contract to all earlier writers and future registered writers. Recheck protected owner access and lifecycle/role/recovery safety after policy changes. No unregistered generic approval or sensitive-data workaround.

### GF-05 — Common platform services and notification/communication

**Entry:** GF-04 accepted; policy/configuration authority and safe operation execution available.

| Package | Work and concrete deliverable | Prior dependencies |
|---|---|---|
| 05A | Main Portal service-category/capability catalogue and Global Business Settings, Indian reference data, date/time/calendar/financial year/display/unit preferences within approved bounds, setting inheritance and overrides; separate module-owned semantics. | 04 |
| 05B | Common event definitions, durable capture, applicability, recipient resolution, independent notification policies, language and consent/preferences/security-purpose governance. Implement all applicable Group 12 inventories as registered contracts, not future module events. | 04, 01B |
| 05C | Channel and provider registry, sender and template/version governance, protected authentication purpose delivery, validated attachments/branding, no-URL/no-link enforcement and secure diagnostics. Real provider qualification where required, using authorized test provider accounts and no unauthorized sends or fees. | 05B |
| 05D | Scheduling, reminders, digests, message/delivery lifecycles, bounded retry/failover/fallback, callbacks, uncertainty, idempotent worker processing, audit and safe retention. Integrate previous account/security paths without duplicate delivery. | 05B–C |

**Authority:** Master §§4.11, 6A, 6B, 10, 15, 17A; G04, G05, G10, G12, G13–14. **Exit:** applicable channel/purpose/provider eligibility and all eleven approved Group 12 inventories traceable; ordinary notification settings cannot disable protected mandatory authentication or audit; real workflow delivery and recovery tested on authorized channels; exact recipient isolation and safe content; no outbound human-facing URL/link, including transformed provider output; scheduling/replay/crash/failure outcomes correctly verified; current approved default values and language applied. Where a production provider choice is not authorized, block that provider's production qualification and report the scope honestly; do not label it tested from fakes. Reverify root and account credential flows.

### GF-06 — Commercial foundation, operational onboarding and mapping

**Entry:** GF-05 accepted; secure accounts, governed writers, communications, configuration, audit and structure complete for use.

| Package | Work and concrete deliverable | Prior dependencies |
|---|---|---|
| 06A | Two Base Plan Families; one versioned Product/Price Book/Policy catalogue, typed entitlements, Modules, four Add-on types, supported composition, explicit overrides, limits and atomic usage/capacity; independent Provider and Organization coverage. Register actual `domain.custom`/`branding.custom` keys and client-capacity definitions without automatic grants/pricing. | 04–05, 02 |
| 06B | Commercial Account, agreements, accepted terms, trial/subscription/add-on/renewal/upgrade/downgrade/amendment/cancellation lifecycles, invoices/orders/payments/refunds/reconciliation, immutable double-entry commercial ledger, period governance, revenue models, settlement/payout/recovery. Explicitly govern real external payment effects; sandbox tests do not certify live credentials/settlement. | 06A |
| 06C | Complete real onboarding in dependency order: Main Portal/provider authority and eligible commercial conditions → Sub-Portal identity and designated Provider account → Organization/Tenant, direct or valid provider relationship and designated Customer account → eligible Distributor and Shop as structural children of Organization → ordinary accounts/associations and authorized role/scope assignment. Entity creation and subscription activation remain distinct approved operations; create mandatory related records atomically where required; no unentitled activation, invented free trial, or extra per-unit subscription. Integrate required approval, clearance, protected delivery, lifecycle and audit. | 06A–B, GF-02–05 |
| 06D | Distributor–Shop Mapping, request validity/reservation/duplicate prevention, recipient-only acceptance, direct activation, expiry/withdrawal/rejection, deactivation/restoration/termination, exact record-binding and exchange/receiver-acceptance gate contracts. Implement only Foundation relationship and registered exchange capabilities; do not fabricate sales/inventory transactions. | 06C |

**Authority:** Master §§5–7, 12, 13, 14, 15–16; G01–05, G06–13, DWL entitlement contract. **Exit:** two independent provider/customer commercial families, tenant/business-unit capacity cannot be bypassed even concurrently, provider cannot administer customer internal data solely through relationship, all required onboarding workflows actually execute in real PostgreSQL/browser, subscription and financial lifecycles/immutable snapshots/balanced ledger correct, mapping states and terminality enforced. Test stale approval, duplicate payment/callback, concurrent last-slot allocation, downgrade/overallocation, cancellation/suspension/grace, inactive endpoint request expiry, recipient impersonation and unauthorized exchange. Validate previous stage operations under effective entitlement and independent security; no real payment without separate authorization.

### GF-07 — Custom domains, White Label and application clients

**Entry:** GF-06 accepted; valid providers, organizations, accounts, entitlements, communication and central policies exist. Web canonical access already qualified.

| Package | Work and concrete deliverable | Prior dependencies |
|---|---|---|
| 07A | Implement central exact-hostname Registry, eligibility, uniqueness, reservation and replacement candidate, DNS control/routing, TLS lifecycle and all ten states, revocation/fencing, release/reclaim and periodic verification; no wildcard, registrar service or managed subdomain in initial scope. | 06A–C |
| 07B | Server-side hostname context, host-bound browser sessions, same-origin browser API, trusted edge, canonical recovery, automatic White Label and independently governed logo/favicon/colors and eligible Shop presentation. Apply current Account Context/Provider relationship/clearance; no host authority. | 07A, 03–05 |
| 07C | Approved Desktop activation and Mobile one-active-instance architecture, client-specific sessions, activation/secret/revocation/recovery, shared API and entitlement/capacity checks. No separate branded binaries or arbitrary endpoints. Implement/qualify applicable native clients under approved platform scope and toolchain; no inferred new platform or framework. | 06, 03–05 |
| 07D | Actual staging DNS/routing/TLS and representative browser/client integration, entitlement expiry/fallback, controlled replacement and old-host denial, DNS/TLS outages, cache/worker race, session replay, client limits and provider migration interface qualification. | 07A–C |

**Authority:** DWL.R01–R64, DWL.S01–S66, DWL.C01–C23 and matrices; Master §§6.6, 14–16; G03–05, G06–13, G14. **Exit:** exact verified eligible hostname only, at most one active Custom Hostname per Sub-Portal/Organization, one non-serving candidate, no Distributor/Shop domain, independent branding entitlement and fallback, no cross-host replay or tenant leak, canonical access remains subject to independent restrictions. Test DNS/TLS with authorized real controlled domains; no live production DNS mutation or claim from simulations. Native devices/session tests cover actual authorized target clients; absent platform/provider evidence is a blocker for affected acceptance, not automatic N/A. Full integrated provider migration is GF-08.

### GF-08 — Integrated lifecycle, migration, data governance and resilience

**Entry:** GF-07 accepted; all independent earlier lifecycles and mandatory audit/record safeguards implemented where used.

| Package | Work and concrete deliverable | Prior dependencies |
|---|---|---|
| 08A | Integrated business suspension/deactivation/closure, parent-caused cascades, exact restoration snapshots, pending requests and account/device/domain/entitlement/relationship consequences. No accidental reactivation or deletion. | 02–07 |
| 08B | Service Provider migration including immutable Organization/Tenant identity, accounts/ownership/mapping/history, commercial continuity and approved domain continuity; atomic/authoritative cutover, audit and recovery. | 06–07, 08A |
| 08C | Complete central Data Governance: record categorization, retention, legal hold, archive/object storage abstraction, retrieval/restoration, offboarding/export, eligible disposal and verification; preserve domain history, audit, commercial ledger and required evidence separately. | 01B, 04–08B |
| 08D | Approved application backup/restore and recovery qualification, observability, queue/DB/storage failure handling, incident/reconciliation, load/stress/capacity and recovery evidence. Respect the separate owner instruction against unnecessary Development Server backups: use only explicitly authorized isolated recovery-test/production-policy scope; no retained copies or host changes by inference. | 08A–C |

**Authority:** Master §§13–17A, 18; G01, G03–05, G07–13, G14 and DWL. **Exit:** cascade/restore causation correct with independently suspended entities, migration preserves ownership/identity/data and denies former provider access, history and ledger intact, legal hold beats disposal, export and archive respect authorization, deletion verified only under approved policy, actual recovery and failure behavior proven within authorized scope. Mandatory capture and preservation are not postponed to this stage; prior stages implement them when records are created. Performance and recovery objectives use approved settings/workload and evidence, not invented targets.

### GF-09 — Integrated Foundation final acceptance and release readiness

**Entry:** GF-01–08 independently accepted; all assigned prior-stage dependencies closed; no unresolved mandatory blocker.

| Package | Work and concrete deliverable | Prior dependencies |
|---|---|---|
| 09A | Full traceability reconciliation against all current normative documents, original 22 Foundation gates, BA/ED/CS and DWL; independent source/document/schema/API/UI review, verify operation and module inventories, protected core, dependency allowlist and no duplicate authority. | 01–08 |
| 09B | Execute full backend and frontend suites and exact independent coverage metrics, real PostgreSQL fresh/upgrade/populated/concurrent tests, actual browser E2E and native/provider qualification as applicable, cross-context attack/negative tests, security/dependency/secret-free evidence and applicable accessibility. | 09A |
| 09C | Operational acceptance: real approved load profiles, reliability/outage/recovery, backup/restore qualification within approved scope, migration/rollback boundaries, CI/CD/release integrity, environment configuration and final revision evidence. | 09A–B |
| 09D | Independently review every gate and actual results. Record implementation, verification, owner acceptance and production readiness independently. Obtain explicit Foundation Final Acceptance. | 09B–C |

**Authority:** Group 14.05–14.12, BA/ED and CS, all applicable Groups 01–14 and DWL. **Exit:** all applicable mandatory scenarios pass, 100% applicable requirement traceability, approved coverage thresholds pass independently, no unresolved mandatory failure/flakiness or missing mandatory runtime evidence, owner or authorized independent reviewer accepts final revision. No automatic production deployment, compliance certificate, SLA, or zero-future-defects claim. Production deployment requires separate authorization and qualification. No business-module implementation before Foundation Final Acceptance.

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

For each change evaluate applicability of all of: entity structure, ownership, provider relationship, account binding, authentication/recovery/MFA/session/device, catalogue/roles/grants, scope/delegation/deny, approval/pending effects, data protection/errors, configuration/defaults/overrides, subscriptions/capacity/billing, mapping/exchange, DNS/branding/host cache, events/communication, audit/history/retention, database/schema/migrations, API/clients/UI, jobs/integrations, operational performance, security and documentation. Record affected earlier package, invariant, test, result and evidence; for N/A record reason. Do not rerun unrelated expensive audits merely to fill a report, but cumulative tests and protected security gates remain mandatory.

### 5.2 Stage status and stop conditions

Use the existing single development-status register with distinct implementation, verification and acceptance states. For each package record scope and exact evidence. A package may be implementation-complete but verification-blocked; no next independent stage begins until required current stage acceptance. An unavailable test provider/runner or missing original normative evidence is not a PASS. Fix defects in the current authorized boundary, rerun impacted tests and regression; if an actual required dependency is missing, stop that operation and escalate for approval rather than bypassing or redesigning the roadmap. Within the current stage finish safe authorized work where feasible. Do not create new concepts or silently change roadmap order.

### 5.3 Stage handover template (single concise report)

- Roadmap stage/package; exact normative references and accepted scope.
- Baseline and final revision, branch, worktree, changed files, actual schema/runtime/configuration (no secrets).
- Deliverables and operation/requirement/scenario traceability; test evidence and previous-stage cross-impact.
- Independent coverage results/denominators and applicable N/A justification.
- Failures, skipped/blocked cases, defects fixed, outstanding mandatory work, independent reviewer verdict.
- Exact local commit/push status and authority; owner acceptance and next authorized scope only. No new backup or redundant permanent report by default; use existing evidence/status governance.

## 6. Coverage of approved concept areas and logical responsibilities

The mapping is a planning index, not a rule-by-rule certification. All requirements in the cited documents must be enumerated at G0 and mapped to actual packages/tests before implementing them.

| Normative area | Initial contract / primary delivery | Integrated acceptance |
|---|---|---|
| G01 Mapping | GF-06D | GF-08/09 |
| G02 Ownership | GF-02B | GF-04,06,08/09 |
| G03 Account Binding | GF-01C,02C | GF-03,06,07,08/09 |
| G04 Authentication | GF-01C,03D | GF-05 protected delivery, GF-06,07,08/09 |
| G05 Account governance | GF-01C,03D | GF-04,06,08/09 |
| G06 Resource/Action/Permission/Role | GF-01B,03A | Every registered writer GF-04–08, GF-09 |
| G07 Scope/Delegation | GF-03B | GF-04–08/09 |
| G08 Deny/Record binding | GF-03C | GF-04,06D,08/09 |
| G09 Approval | GF-04B/D | GF-05–08/09 |
| G10 Data protection | GF-01B error boundary, GF-04C | All applicable GF-05–09 |
| G11 Commercial | GF-06A/B/C | GF-07/08/09 |
| G12 Communication | GF-01C protected slice, GF-05B/C/D | GF-06–08/09 |
| G13 Retention/History/Audit | GF-01B mandatory capture, every originating domain | GF-08C/D, GF-09 |
| G14, BA, ED, CS | G0 and every stage | GF-09 |
| DWL supplement | GF-06A typed entitlements; GF-07 | GF-08B, GF-09 |
| Master §§6A/6B/10 | GF-01B, GF-04A, GF-05A | GF-06–09 |
| Master §§13/16 | GF-02C required state constraints, every domain | GF-08A/B, GF-09 |

The thirteen BA logical responsibilities are covered: Platform & Business Structure (01/02/06/08); Identity & Account Governance (01/02/03/06); Authentication & Security (01/03/05/07); Business Ownership (02); Business Relationships (06); Authorization (01/03/04); Approvals (04); Data Protection (01/04); Commercial (06); Notification & Communication (01/05); Audit & Accountability (01 and every stage); Data Governance (every stage, integrated 08); Configuration (01/04/05 and domain-owned later settings). This mapping is not a mandate for thirteen physical packages, services, databases or code trees.

## 7. Beyond Foundation — separate concept review and development authorization

The approved product vision includes Accounting, Product/Item, Inventory, Warehouse, HR, POS and Reports/Analytics, with independent/shared responsibilities under Master §§6C–6H and GST registration under §12A. Their business semantics are not to be designed or developed prematurely. The following is a dependency-oriented **candidate planning horizon**, not an approved business-module implementation sequence:

- Shared reference contracts, Product/Item identity, attributes/variants/units/packaging and approved GST registration/classification/rate capabilities are prerequisites for their consuming price, stock and transaction flows. Independent accounting context/ledger/posting/period foundations may be prepared at a separately approved Accounting stage; Foundation commercial ledger is not the customer accounting ledger.
- Pricing and tax determination consume authoritative product/registration/rate and context records; immutable transaction snapshots are required where applicable. Inventory owns stock movements and balances; Warehouse owns physical custody/tasks/location and may depend on shared Product/Inventory contracts, not duplicate them.
- POS and later approved transaction flows depend on appropriate pricing, tax, stock, payment and accounting integration contracts; exact order and operations require separate module decisions. HR may be independently sequenced subject to identity/authority and approved module dependencies. Reports/Analytics infrastructure is shared; each domain owns the meaning of its reports and calculations.
- Each module needs its own approved concepts, operation/permission/event/communication inventories, data-governance inventory, lifecycle, UI, acceptance and cross-impact, reusing common Foundation services. E-commerce, Service Centre Management and Warranty Management are current exclusions (Master §2.4).

No additional roadmap stages or business-module scope are approved by this horizon.

## 8. Approval, publication and execution boundary

The Project Owner approved all nine stages, 36 work packages, dependencies, acceptance gates and Foundation-first scope on 6 December 2026 and expressly authorized replacement of the old roadmap and documentation publication in Git. See the [approval record](../../Historical/Decision-Records/greenfield-roadmap-approval-20261206.md). This roadmap is the sole current sequencing authority. G0 readiness and Stage 1 execution authorization remain pending. No application development, local synchronization, infrastructure, DNS, deployment or unrelated concept change is authorized by this publication. Maintain the single status register and the current normative corpus; historical source and test evidence are not greenfield implementation dependencies.
