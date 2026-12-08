# CBMS — Group 15: Support, Service Desk and Ticket Management Architecture

**Status:** Owner-approved normative concept; strict White Label model (Option D). Implementation, runtime verification and production release are not authorized or certified by this document.

**Authority:** [Master Decisions](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md), [Domain and White Label Governance](../Master/CBMS-Domain-and-White-Label-Governance.md), Groups 01–14 and this canonical Group 15 contract. Apply the [current roadmap](../../Development/Architecture/CBMS-Greenfield-Development-Roadmap.md). This specification specializes support operations only; it does not weaken other approved Stable Core boundaries. No separate business Service Centre Management module is introduced.


**Protected Owner cross-impact.** Apply [Master §15.13](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1513-initial-administrative-authority-default-administrative-roles-and-business-entity-provisioning-governance-approved) to eligible registered support governance and management operations: the protected Super Administrator is the sole supreme authority source and not a support-specific administrator, provider agent, requester impersonation or independent support bypass. Ordinary Main Portal, Provider and Customer actors retain SUP.R030–R032 and all existing scope, purpose, provider isolation, disclosure and approval requirements. Root uses canonical trusted context and exact target; truthful brand, actual ticket lifecycle, protected credential/diagnostic boundaries and audit remain mandatory. No support-specific new super-admin identity, role or credential recovery path.

## Decision 15.01 — Common support architecture

**Delivery:** 06E,08E,11A.

**SUP.R001.** Support is a mandatory Foundation common platform capability, with one reusable logical Support domain and common engine in the approved modular monolith. Independent governed desks operate within exact contexts. This is not the excluded independent Service Centre Management business module, a new microservice mandate, a new account type or an external helpdesk dependency.

**SUP.R002.** Maintain Customer Support Ticket, Provider Support Ticket, Platform Internal Support Ticket and linked Internal Assistance Request (IAR) as distinct registered contexts or record purposes, using shared mechanisms. Customer/Provider ticket lifecycle is common; IAR has its own lifecycle. Customer support is not customer business operation execution. A ticket cannot authorize recovery, refunds, business changes, approvals, deployment or access expansion.

**SUP.R003.** Stable Core includes tenant/brand isolation, primary provider routing, exact identity, central authority, independent complaint review, terminal finality, truthful attribution, audit and data governance. Configuration only selects registered types, forms, teams, queues, assignment, priorities, SLA, calendars, escalation, reminders, articles and notification policies within authority. No runtime executable scripts, arbitrary queries or unsupported capability creation.

## Decision 15.02 — Jurisdiction, routing and strict White Label

**Delivery:** 06E,08E,09D.

**SUP.R004.** Resolve requester, exact account context, tenant and affected Business Entity server-side; Organization directly parents Distributor and Shop. Customer Users may submit for their authorized affected entity without a universal additional Organization approval floor; applicable configured approval still applies. Customer cannot select a provider. Route to the current Primary Service Provider of the Organization; Main Portal direct customers route to Main Portal direct desk; Sub-Portal's own ticket routes to Main Portal provider desk; platform internal work routes to authorized internal desk. No ordinary peer-provider routing.

**SUP.R005.** Customer-facing support identity is the current provider's truthful authorized Professional Identity and eligible brand, independent of operational handler, actual actor, application host brand, tenant, original provider and current provider relationship generation. On Organization host the Organization application presentation remains; Help & Support presents the actual current provider. Distributor/Shop get no new Account Context, custom host or subscription.

**SUP.R006.** Indirect customers interact through one provider-branded support interface; no Main Portal or other Sub-Portal identity, provider selector, upstream references, staff identity or cross-brand fallback is exposed in normal support. Preserve legally required truthful disclosures and actual actor attribution; do not fabricate agent names or claim an upstream reviewer is an employee of the provider.

**SUP.R007.** Record current desk, original provider, effective responsible provider, presentation/relationship generation, actual operation actor and internal linkage separately. Customer-facing projections expose only necessary truthful service identity and permitted historical provider attribution; never expose internal IDs, routing topology or unrelated provider identities. Server-derived host/identity context and current permission govern every operation.

**SUP.R008.** Main Portal support for indirect customers occurs via independently authorized IAR or restricted security/complaint/continuity mandate. Customer ticket handling remains within the exact current provider service context; confidential review grants only purpose-bound operational handling, not ownership or a new service relationship. This is not a transfer of ordinary customer ticket responsibility, a new service provider relationship or general tenant access. Missing eligibility or route fails closed with durable operational alert; no arbitrary fallback.

## Decision 15.03 — Ticket identity, types and data

**Delivery:** 06E,08E.

**SUP.R009.** Use immutable UUID v7 and unique human-readable reference (e.g. TKT-2026-000125); reference is not a credential. Preserve immutable original requester/account/tenant/affected entity, original provider and actual creation time; correction is explicit audited operation, not a cross-tenant edit. Current responsible provider changes only by authorized continuity/migration rules.

**SUP.R010.** Registered types: Incident, Service Request, Question, Complaint, Feature Request, Security Incident. Category/subcategory, affected service/module, impact, urgency, severity, priority and state are independent. Categories may cover login, devices, subscription, billing, performance, business operation and general assistance. Supported registered typed forms are versioned and validated. Draft form is not a submitted ticket, SLA or official reference.

**SUP.R011.** Store subject, description, classification, requester, eligible participants, entity/context/provider references, responsible desk/team/agent, actual timestamps, attachments, SLA policy/version and cycles, conversation, related records, resolution, feedback, state and responsibility history. Draft/retry must not duplicate submitted records; idempotency binds operation and exact context. All instants UTC/TIMESTAMPTZ, API ISO 8601 UTC, IST display, DATE only for date-only values.

## Decision 15.04 — Ticket lifecycle and operations

**Delivery:** 06E,08E.

**SUP.R012.** Initial Submitted; terminal Closed, Cancelled, Rejected. Only the eight states and thirteen non-self transitions in the authoritative matrix below are valid. Assignment, SLA breach, escalation, reopen count and operational dependencies are independent facts, not states. Customer-visible Awaiting External maps to In Progress; Awaiting Customer maps to Awaiting Your Response. Never expose upstream identity through a label.

**SUP.R013.** Submitted → In Progress requires triage and authorized responsibility. Rejection only at Submitted with authorized reason and safe customer explanation; duplicate may link to an eligible ticket without disclosing another tenant. Awaiting Customer requires specific necessary action; an eligible substantive customer reply resumes In Progress. Awaiting External requires registered dependency, responsible party and reason; completion resumes In Progress before resolution. Resolve from In Progress only after actual outcome, verified resolution and customer-safe summary. Feature request resolution means documented disposition, not a promise of feature delivery.

**SUP.R014.** Resolved → In Progress requires eligible objection or new evidence before closure; record new resolution cycle without erasing earlier one. Closed by eligible customer acceptance or authorized automatic closure at expiry of seven calendar days after resolution, with reminders on days 3 and 6 under applicable notification policy. Reopen/objection before deadline fences stale closure. Do not auto-close unresolved ticket, pending objection, investigation, complaint or legal restriction. No terminal revival; independent follow-up allowed with authorized linkage. Cancellation of active ticket requires valid requester withdrawal or separately authorized justified action; cannot conceal breach, evade complaint or unilaterally evade legitimate obligations.

**SUP.R015.** Use operation/state matrix, central authorization, reason, expected version, serialized concurrency and audit. An authorized triage action moves Submitted to In Progress; only the responsible authorized desk may mark a necessary customer or external wait and record its resumption. The requester may withdraw active tickets, but cannot cancel an independently required security investigation or complaint record by withdrawing ordinary support. Customer closure acceptance is separate from feedback; no closed ticket content modification. Customer reply in Resolved indicating objection reopens atomically; a simple acknowledgement need not. Terminal content immutable to ordinary writers; governed correction/redaction/disposal under Group 13 separate. History and lawful feedback remain separate from state.

## Decision 15.05 — Teams, agents and assignment

**Delivery:** 06E,08E.

**SUP.R016.** Use existing User Accounts, registered permissions and scope; Support Agent is not new account type. Each active ticket has one responsible desk, one primary eligible queue/team and at most one responsible agent; multiple explicitly eligible collaborators allowed. Queue-only assignment default. Team categories may include first-level, technical, billing, security, specialist and complaint review.

**SUP.R017.** Manual, rule-based, round-robin and workload-based selection use only eligible current actors within exact authorized desk/context, with deterministic selection and concurrency protection. No arbitrary cross-provider or customer assignment. Loss of account/permission/scope/clearance immediately fences access; requeue or authorized reassign without resetting SLA. Assignment history preserves actual responsibility and time. Membership is not an independent positive authorization grant.

## Decision 15.06 — Impact, urgency, severity and priority

**Delivery:** 06E,08E.

**SUP.R018.** Impact and urgency are independent reported/validated inputs; severity is technical/security seriousness, priority is operational ordering. P1 Critical, P2 High, P3 Normal, P4 Low; default P3 pending triage. Default matrix for High/Medium/Low impact rows and High/Medium/Low urgency columns: P1/P2/P3; P2/P3/P4; P3/P4/P4. Security routing and classification cannot be reduced by priority change.

**SUP.R019.** Customers report actual impact/urgency, not final priority authority. Eligible agent validates and changes category/priority with reason, before/after and actual actor. Policy may configure bounded priorities, without deleting previous measurements or breaching security. P1 examples outage or serious security incident; P2 critical operation blocked without workaround; P3 limited issue; P4 advice/minor enhancement.

## Decision 15.07 — SLA and upstream agreements

**Delivery:** 06E,07F,08E.

**SUP.R020.** Common versioned SLA measurement mechanism supports first meaningful response, assignment, next meaningful response after customer reply, periodic update, resolution, closure, customer waiting and total elapsed time. Automatic acknowledgement is not first response. Customer SLA and upstream inter-provider SLA/service agreement or internal OLA are separate; no upstream promise or contractual compensation is inferred.

**SUP.R021.** Illustrative initial engineering targets in hours, first response/update/resolution: P1 0.5/1/8, P2 2/4/16, P3 4/8/24, P4 8/16/40. These are approved non-contractual initial defaults for configurable service targets, not 24x7 obligations or automatically accepted paid terms. Actual plan/calendar/targets must be configured and accepted where contractual. No contractual SLA is shown as No Contractual SLA; do not represent absent target as zero. Feature requests measure review/decision rather than development deadline.

**SUP.R022.** Capture immutable policy/calendar version, event timestamps and actual countable intervals; compute with versioned business hours/holidays or explicitly agreed calendar hours; calendar timezone Asia/Kolkata. Start at successful submission; assignment/response metrics stop only on qualifying event; next-response cycle begins at eligible customer reply; update cycle at qualifying response/required interval; resolution stops at valid resolution; closure at terminal closure, preserving non-resolution outcomes separately. Total elapsed never pauses. Customer-wait pause only if the metric's policy explicitly allows it, only for actual documented necessary customer dependency; internal/upstream wait does not automatically pause.

**SUP.R023.** Reassignment, escalation, provider migration and priority change do not reset clocks or remove breach. Reopen preserves prior cycles/breaches and starts applicable new resolution cycle; retain cumulative history. Measure breach when target is exceeded under exact policy, with durable idempotent event; SLA outcome is not ticket state. Historical policy/calendar cannot be rewritten by configuration; governed changes record effective basis and preserve previous intervals. At equal deadline, serialized qualifying event versus expiry is evaluated against actual timestamps. No false success on cancellation, rejection or failure.

## Decision 15.08 — Escalation and internal assistance

**Delivery:** 06E,08E.

**SUP.R024.** Functional, hierarchical, provider and security escalation are distinct purposes. Default SLA warning/escalation thresholds 50/75/90/100 percent where applicable, configurable and qualified for actual policy; no duplicate escalation from retries. Escalation record holds source, reason, sender, eligible receiving desk, authorized payload, acceptance and outcome. Initial Pending, then Accepted/Rejected/Withdrawn, Accepted → Completed; final Rejected/Withdrawn/Completed. Rejection does not close original ticket; new independent escalation permitted.

**SUP.R025.** Provider-to-Main Portal upstream assistance uses independent IAR, not transfer or shared unrestricted conversation. UUID v7, independent internal reference, source ticket, submitting desk, receiving authorized desk, minimum purpose-bound projection and independent conversation/assignee/outcome. Multiple IAR permitted per source when independently justified. Do not copy entire customer conversation/attachments. IAR matrix below is authoritative (8 states, 12 transitions, 3 terminal). Internal resolution/completion does not resolve, close, transfer or reset customer ticket; provider validates actual fix and communicates separately.

**SUP.R026.** Escalation acceptance is not approval of business action. Source responsibility stays with current primary provider. No customer-visible upstream IDs, queue, signatures, sender or handler. Rejection/cancellation of IAR preserves required history; independent authorized replacement request possible; migration fences former authority and revalidates pending work.

## Decision 15.09 — Conversation and participation

**Delivery:** 06E,08E.

**SUP.R027.** Separate Customer Reply, Provider Internal Note, Main Portal Internal Note, Escalation Message and System Event projections. Only eligible customer participants and responsible desk see customer-visible content; internal notes visible only to explicitly eligible same-context personnel; escalation messages to authorized exact parties. Main Portal receives only explicitly authorized IAR disclosure. Do not turn private note into public reply by edit; create reviewed separate customer reply.

**SUP.R028.** Participant management requires exact eligible account, role/scope, purpose, classification and record binding. External arbitrary participants disabled. Removing participation or losing current authority fences future access and queued notifications. Do not merge identities across accounts. Messages append-only under ordinary operation; governed correction/redaction retains appropriate evidence and does not re-expose protected content. Protect search, counts, history, export, notifications and inferred existence of hidden notes.

## Decision 15.10 — Authorization and record binding

**Delivery:** 03B,03C,04D,06E,08E.

**SUP.R029.** Register Support as an explicit additional record-binding family under Group 08, independent of the existing Distributor–Shop Mapping and Session record-binding families. Exact ticket, participant, conversation, attachment, assignment, escalation/IAR, intake, diagnostic disclosure, incident/problem, feedback and article references must be server-bound to owning context and authorized parent/purpose; no broadening unrelated families.

**SUP.R030.** Every operation uses current central RBAC+ABAC, explicit permission, exact scope, account/context, record binding, Direct Deny, delegation eligibility, classification/clearance, applicable approval, entitlement and valid lifecycle; missing or ambiguous authority fails closed. Default nondelegatable until explicitly eligible. Normal/Sensitive permission category distinct from data classification; only these two categories. Register explicit operation/action bindings, not Cartesian permissions. No role-name or relationship bypass.

**SUP.R031.** Requester sees own eligible tickets; Organization manager only explicitly scoped entity/units; Distributor/Shop only authorized own-unit tickets. Provider agent only assigned/eligible exact records of currently served tenants or own provider context; manager only authorized queues. Main Portal ordinary users do not automatically see all tickets; explicit direct, provider, internal or mandate-bound IAR/review operations only. System actors limited to registered purpose. Support permission does not grant business data access, impersonation, DB access, password/MFA reset, refunds or permission change.

## Decision 15.11 — Diagnostic disclosure and attachments

**Delivery:** 04B,06E,08E.

**SUP.R032.** Use controlled diagnostic request bound to exact ticket, requester/recipient, purpose, field/record scope and expiry. Independent underlying disclosure authority, current permission/scope/clearance and applicable approval required; customer consent alone is insufficient. Prefer redacted snapshot/allowlisted projection; time-limited access only, revocation/expiry enforced before every read, job, export and download. No unrestricted impersonation, credentials, direct database or support super admin.

**SUP.R033.** Attachment lifecycle below is independent; default 10 attachments per ticket and 10 MB per file, bounded by storage entitlement and security policy. Quarantine until actual type/content, size, filename and malware checks pass; safe storage, non-executable delivery, exact authorized downloads, no public URL, no unsafe scripts/archives, metadata sanitization and least privilege. Re-quarantine unsafe Available file; Removed blocks normal read, physical disposal only under Group 13. External scanner must be qualified for privacy and transfer.

**SUP.R034.** Passwords, OTP, MFA secrets, recovery credentials, tokens, API secrets and development-defined non-disclosable materials must not be requested, logged or exposed. Detect and protect inadvertent submissions, restrict quarantine and governed redaction; no guarantee scanner detects all secrets. Sanitize diagnostic outputs and customer-facing artifacts, including filename, metadata and hidden content.

## Decision 15.12 — Restricted pre-login support and continuity

**Delivery:** 06E,08E,09D.

**SUP.R035.** Authenticated portal for ordinary tickets; restricted pre-login assistance enabled subject to actual qualification for login/recovery/access problems. No general unauthenticated ticket access, account discovery or normal session. Use valid provider host or Organization host resolved to current provider, verified existing native activation context where supported. Unknown/forged host generic rejection; no provider discovery list or cross-brand redirect. Identity verification and rate limits/abuse protection, generic observable outcomes and safe contact verification; no new OTP engine or recovery bypass.

**SUP.R036.** Unverified intake is independent record, initial Received, then Under Review/Verified/Converted/Rejected/Expired under matrix below. Only independently verified eligible identity and context can atomically convert to authorized ticket; repeat conversion idempotent. A Received record must be taken Under Review by a bounded authorized intake process before it can expire under the defined matrix; failure to contact or verify cannot create a normal ticket. Verification is not login/recovery proof; Group 04/05 remains sole credential authority, protected owner console only. Locked/suspended/terminated accounts cannot gain general access via intake.

**SUP.R037.** Preserve existing independently available canonical entry infrastructure and DWL host/session/fallback rules. Ordinary indirect-customer support must not redirect to, advertise or expose canonical platform identity. Provider onboarding establishes independently known qualified branded alternative/recovery contact; no automatic additional hostname, neutral domain, alias, native binary or new public host. If no eligible branded channel exists, record failure and trigger authorized continuity; never impersonate or silently switch brand. Canonical platform's existing public presentation is not changed by this support contract.

**SUP.R038.** Provider agent absence requeues; team absence escalates eligible supervisor; provider delay triggers confidential review; suspended provider uses restricted authorized continuity desk under mandate, closure uses approved migration/closure. Keep actual contractual responsibility and lawful attribution. No unqualified provider-facing promise or unrestricted emergency account.

## Decision 15.13 — Commercial and restricted availability

**Delivery:** 07F,08E.

**SUP.R039.** Basic Support is Foundation-level Core capability; no new base plan family, unit subscription, implicit paid grant or separate ticket fee. Premium benefits (priority, faster contractual SLA, extended hours, dedicated eligible queue, additional reports) only through registered Group 11 feature/service entitlements and accepted terms. No automatic compensation. No commercial restriction bypass for other business operations.

**SUP.R040.** Active: applicable full support; Trial: accepted trial terms; Grace Period: applicable support/renewal; Pending Activation: no ordinary business access or full support inferred; only an independently authorized existing restricted intake/activation or contract-support purpose may be used, subject to exact current eligibility. Suspended subscription: restricted billing, renewal, security, restoration; Expired: restricted renewal, billing, data/closure; Cancelled: remaining lawful obligations/complaints. Active entity: otherwise eligible support; Draft, Pending Verification or Deactivated entity: no normal ticket access inferred, and only a purpose already independently authorized by the applicable entity and restricted-access contracts may proceed; Suspended entity: authorized restoration/complaint/security; Closed entity: authorized historical/financial/data-governance requests only. Active user: otherwise eligible normal ticket access; Locked user restricted recovery; Pending Verification may use only independently authorized setup/verification and eligible restricted intake, not normal ticket access; Suspended or Deactivated account has no normal session or ticket access, and only an independently authorized restricted purpose or eligible representative may be used where the applicable account rules permit; Terminated account has no login or ticket access, eligible representative through independent authorized path. No new restricted account authority or service obligation is implied. Apply intersection of current entity, account, subscription, purpose and authority; most restrictive valid boundary. Restricted intake or authorized purpose-limited session is not normal login or permission grant. Actual supported restricted route must be qualified before serving. For every combination of seven Subscription states, six User Account states and the six Business Entity states defined by Master §13.2 (Draft, Pending Verification, Active, Suspended, Deactivated, Closed), derive the intersection of registered purpose and current authority; absent an explicitly eligible purpose, deny. Do not create an additional subscription/account lifecycle state. Group 04/05 and Group 11 independently govern eligibility.

## Decision 15.14 — Provider migration and responsibility continuity

**Delivery:** 08E,10B,11A.

**SUP.R041.** Preserve customer ticket UUID/reference, tenant/entity, original provider attribution, customer-visible conversation and SLA history. Authorized cutover changes current provider responsibility and brand only under existing migration authority; eligible active tickets hand over; former live access, old host/sender/session/queue authority fenced atomically by current relationship generation. Revalidate pending IAR, notifications, uploads, callbacks and cached data; stale work cannot act.

**SUP.R042.** New provider gets only authorized customer-facing history and necessary reviewed handover, not former provider's private notes, commercial terms or restricted diagnostics automatically. Preserve former provider lawful independent retained records without live customer access. Closed history remains immutable; historical provider attribution only as necessary and previously authorized. New provider not retroactively blamed for former provider breach; separate responsibility intervals. No silent cross-provider ticket transfer outside migration.

## Decision 15.15 — Complaints, independent review and communication mandate

**Delivery:** 04D,06E,08E.

**SUP.R043.** Provide branded Report a Service Concern and Report a Security Concern. Ordinary agent complaint may route to independent eligible supervisor; provider-wide, senior-management, serious misconduct/security complaint routes confidentially to explicitly authorized Main Portal governance/security desk behind same provider-branded interface. No customer-visible Main Portal contact, provider selection or separate login. Accused party, including provider admin, cannot view, assign, cancel, reject, resolve or close confidential complaint absent exact independent authorized disclosure for response; no self-review. Main Portal direct complaints require independent conflict-free reviewer.

**SUP.R044.** Complaint remains ticket under common lifecycle with restricted desk/visibility. Actual adjudicator recorded in internal audit. Respond through bounded truthful Service Communication Mandate: explicit registered operation, exact provider/context, allowed purpose, authorized actor, qualified sender and content, valid time and revocation, evidence of applicable lawful/contractual authorization; no ordinary impersonation, fabricated identity, broad access or override of privacy/legal disclosures. Mandate permits independently reviewed service communication, not customer account or business actions. If absent/expired, fail closed and escalate lawful continuity; no false sender.

**SUP.R045.** Security concern routes restricted independent team and does not disclose report existence to accused party; preserve incident/security response duties. Provider accountability and customer's service rights remain; review outcome does not automatically execute disciplinary, financial, credential or platform change.

## Decision 15.16 — Major incident and problem management

**Delivery:** 06E,08E.

**SUP.R046.** Major Incident is shared operational record with independent UUID v7, affected service scope, severity, coordinator, timeline and sanitized updates; Problem records root cause/known error. Each has six states and nine transitions in the matrices below. Link authorized tickets without exposing other customers/providers, counts or identifiers; each provider receives its own sanitized status. Resolve shared incident/problem only after actual evidence; individual tickets retain independent lifecycle, SLA, resolution and feedback.

**SUP.R047.** Do not silently merge or close tickets, infer all affected customers, or authorize change/deployment from incident/problem. Link separately authorized change/release/approval when required; no full independent IT change management module mandated.

## Decision 15.17 — Notifications, brand communication and knowledge base

**Delivery:** 06E,08E,09D.

**SUP.R048.** Reuse Group 12 events/conditions/recipients/templates/channels/provider/consent/timing/delivery, all eleven inventories. Review ticket submission, assignment, customer/agent reply, awaiting customer, escalation/request decision, SLA warning/breach, resolution/reopen/closure/cancellation/rejection, major incident update and feedback request. Internal events not automatically customer-notifiable. Resolve current exact context/brand, sender, registration and recipient before each delivery; no automatic cross-brand sender fallback.

**SUP.R049.** Support portal, email From/Reply-To, SMS, WhatsApp, push, exports, KB and service status use qualified authorized provider identity. Verify sender ownership/registration and applicable SPF/DKIM/DMARC alignment; no forged sender, forwarding internal thread, unsafe signature or upstream reference. If no eligible route, durable failure/continuity; no unauthorized fallback. No URLs, link buttons, bare linkable hostname or resolving QR in generated outbound support messages. English UI and permanent default/preferred messages; explicit eligible non-English variants under Group 12 only; user-authored text is not restricted by UI language; no automatic translation.

**SUP.R050.** Knowledge Base: global and provider-scoped authorized articles; Getting Started, troubleshooting, FAQ, guide, known issue, internal knowledge. Article lifecycle Draft/Published/Unpublished/Archived; immutable published versions; new draft for changes and review/approval where applicable. Use common version governance, eligible audience/brand, safe content and access; no automatic publication of customer content or override of authentication/Stable Core. Global content projected only through eligible provider-facing identity.

## Decision 15.18 — Configuration, reports and feedback

**Delivery:** 06E,07F,08E.

**SUP.R051.** Main Portal defines registered guardrails and global defaults; providers manage eligible categories, teams, queues, calendars, SLA, assignment, escalation, reminders, notification and articles within explicit authority and applicable versioning/approval. Reuse central configuration lifecycle/version contract; no additional ad hoc lifecycle for simple values. Default direct submission enabled subject to authority; anonymous full access disabled; arbitrary external participants disabled; queue-only assignment; P3; resolution confirmation 7 calendar days, reminders 3/6, resolved auto-close enabled subject to safeguards; unresolved auto-close disabled; terminal reopen prohibited; follow-up and feedback enabled; no auto business data access, impersonation, compensation or translation.

**SUP.R052.** Reports and English AdminCN/shadcn UI: Help & Support, My Tickets, New Ticket, Service Concern, Security Concern, Knowledge Base, authorized service status; provider queues, workload, SLA risk, escalation and resolution; Main Portal restricted governance/incident view. Exact authority on list/count/filter/search/export; aggregation does not grant underlying records, suppress unauthorized counts/identity. No cross-brand client metadata.

**SUP.R053.** Feedback: one authorized customer satisfaction record per Closed ticket, 1–5 rating and optional comment, no agent fabrication or duplicate. No change to ticket state/history; governed correction/privacy handling only. Metrics: first response, mean resolution (explicit resolved cohort), SLA compliance (eligible measured cycles), reopen rate (resolved cohort with reopen), first-contact resolution (defined first meaningful contact), backlog aging, escalation rate, satisfaction and complaints. Define cohort, denominators, time basis, exclusions and zero/unknown cases; retain cancelled/rejected/breached outcomes and disclose separate counts, no gaming.

## Decision 15.19 — Audit, privacy, retention and leakage prevention

**Delivery:** 04B,06E,09D,10B.

**SUP.R054.** Separate domain Ticket/Conversation/Responsibility/SLA history, Audit Trail, diagnostic logs and SLA evidence. Preserve actual actor, context, operation, reason, outcome, version and time; internal identities remain restricted. Apply Group 13 lifecycle, purpose-bound versioned retention, legal hold, archive, restoration and disposal per record class, not indefinite storage or immediate deletion on closure. Retention values qualified under applicable legal/contractual requirements, not inferred. Required privacy/security disclosures remain truthful; verify applicable Indian DPDP duties before release.

**SUP.R055.** Prevent disclosure of internal Main Portal, other provider or restricted actor through server-rendered markup, API/SSR, redirects, errors, headers, assets, browser network, cache/CDN, report/export, filenames/metadata, signatures, notifications, search/count, jobs and native clients. Use explicit customer field allowlists, current generation/context, authorized same-origin contracts and independent access checks; do not rely on UI hiding. Generic concealed-existence errors per ED. No false guarantee of hiding lawful identity, DNS infrastructure or independently known canonical host; ordinary customer support projection is the protected boundary.

**SUP.R056.** Current approved DWL.R42 legal attribution overrides any interpretation requiring false claims. No alternate sender/brand, privacy breach concealment, fake employee or suppression of legally mandatory notice. Verify actual authorized communication mandate and audit before serving.

## Decision 15.20 — Integration, roadmap and acceptance

**Delivery:** G0,03B,03C,04D,06E,07F,08E,09D,10B,11A,11B.

**SUP.R057.** Support is Foundation scope, not implementation authorization. G0 establish traceability and physical prerequisites. GF-03/04 register support operation/record/clearance/approval boundaries; GF-06E common support kernel non-serving where dependencies absent; GF-07F commercial applicability/entitlements; GF-08E actual operational routing, desks and protected intake with qualified context; GF-09D qualified host/client/sender presentation integration; GF-10B migration/continuity and GF-10A/C retention/closure; GF-11 all acceptance. No customer operation serves before all applicable prerequisites, independent current runtime evidence and stage authority.

**SUP.R058.** All applicable original 22 Foundation gates, Group 14/BA/ED/CS/DWL, 16-point lifecycle verification, actual real PostgreSQL, concurrency, browser E2E, provider/native qualification, independent backend application-wide line ≥90% and frontend lines/statements/functions/branches each ≥90% remain mandatory. Map every SUP.R to exact operations, test IDs and evidence using the current register; test all allowed and forbidden transitions, authorization variants, failed effects, replay, stale generation and actual persisted outcomes. No mock-only acceptance or premature certification.

## 21. Authoritative lifecycle transition matrices

Only listed non-self transitions are permitted; normal operations do not mutate terminal states. A lifecycle action's state applicability never establishes actor authority. Each edge requires its applicable actor, current authorization, explicit reason/evidence, version/atomicity, audit and independent business gates. Apply Master §8.9 and all sixteen lifecycle verification checks. Governed retention/redaction is independent of ordinary state transitions. Article versions, policies, teams, queues, participants, assignment, SLA cycles, diagnostic grants and mandates use existing version, association, effective-time, revocation and evidence mechanisms; do not invent additional status machines. An expired or revoked grant cannot be used; fresh authorization is independent.

### Customer/Provider/Internal support ticket

Initial: Submitted. 8 states; 13 permitted non-self transitions; terminal: Closed, Cancelled, Rejected.

| State | Allowed destinations |
|---|---|
| Submitted | In Progress, Cancelled, Rejected |
| In Progress | Awaiting Customer, Awaiting External, Resolved, Cancelled |
| Awaiting Customer | In Progress, Cancelled |
| Awaiting External | In Progress, Cancelled |
| Resolved | In Progress, Closed |
| Closed | None |
| Cancelled | None |
| Rejected | None |

### Internal Assistance Request

Initial: Submitted. 8 states; 12 permitted non-self transitions; terminal: Completed, Rejected, Cancelled.

| State | Allowed destinations |
|---|---|
| Submitted | Accepted, Rejected, Cancelled |
| Accepted | In Progress, Cancelled |
| In Progress | Awaiting Information, Resolved, Cancelled |
| Awaiting Information | In Progress, Cancelled |
| Resolved | In Progress, Completed |
| Completed | None |
| Rejected | None |
| Cancelled | None |

### Escalation

Initial: Pending. 5 states; 4 permitted non-self transitions; terminal: Rejected, Withdrawn, Completed.

| State | Allowed destinations |
|---|---|
| Pending | Accepted, Rejected, Withdrawn |
| Accepted | Completed |
| Rejected | None |
| Withdrawn | None |
| Completed | None |

### Restricted support intake

Initial: Received. 6 states; 7 permitted non-self transitions; terminal: Converted, Rejected, Expired.

| State | Allowed destinations |
|---|---|
| Received | Under Review, Rejected |
| Under Review | Verified, Rejected, Expired |
| Verified | Converted, Expired |
| Converted | None |
| Rejected | None |
| Expired | None |

### Attachment

Initial: Pending Validation. 5 states; 8 permitted non-self transitions; terminal: Removed.

| State | Allowed destinations |
|---|---|
| Pending Validation | Available, Quarantined, Rejected |
| Quarantined | Available, Rejected |
| Available | Quarantined, Removed |
| Rejected | Removed |
| Removed | None |

### Major incident

Initial: Reported. 6 states; 9 permitted non-self transitions; terminal: Closed, Cancelled.

| State | Allowed destinations |
|---|---|
| Reported | Investigating, Cancelled |
| Investigating | Mitigated, Resolved, Cancelled |
| Mitigated | Investigating, Resolved |
| Resolved | Investigating, Closed |
| Closed | None |
| Cancelled | None |

### Problem

Initial: Identified. 6 states; 9 permitted non-self transitions; terminal: Closed, Cancelled.

| State | Allowed destinations |
|---|---|
| Identified | Investigating, Cancelled |
| Investigating | Known Error, Resolved, Cancelled |
| Known Error | Investigating, Resolved |
| Resolved | Investigating, Closed |
| Closed | None |
| Cancelled | None |

### Knowledge article

Initial: Draft. 4 states; 6 permitted non-self transitions; terminal: Archived.

| State | Allowed destinations |
|---|---|
| Draft | Published, Archived |
| Published | Unpublished, Archived |
| Unpublished | Published, Archived |
| Archived | None |

## 22. Operation and authority matrix

| Operation | Eligible actor (additional central gates apply) | State applicability | Required guard |
|---|---|---|---|
| Create ticket | Eligible requester/system registered intake conversion | Initial Submitted only | Exact context, routing, idempotency |
| View/history/search/export | Explicit authorized participant/desk/reviewer | All eligible states | Current projection and concealed existence |
| Customer reply | Eligible customer participant | Submitted, In Progress, Awaiting Customer, Awaiting External, Resolved | Substantive response resumes or objection reopens as applicable |
| Agent reply/internal note | Eligible desk agent | Submitted, In Progress, Awaiting Customer, Awaiting External, Resolved | Separate visibility, no ordinary edit |
| Upload attachment | Eligible participant/agent | Submitted, In Progress, Awaiting Customer, Awaiting External, Resolved | Quarantine; separate file lifecycle |
| Assign/reassign/classify/priority | Eligible desk manager or registered actor | Submitted, In Progress, Awaiting Customer, Awaiting External | No SLA reset |
| Escalate / IAR submit | Eligible responsible desk or registered policy | Submitted, In Progress, Awaiting Customer, Awaiting External | Minimum disclosure; no responsibility transfer |
| Resolve | Eligible responsible agent | In Progress | Actual verified outcome and summary |
| Accept resolution | Eligible customer | Resolved | Explicit eligible acceptance; current authorization, no unresolved restriction; no scheduler deadline prerequisite |
| Auto-close | Registered scheduler | Resolved | Seven calendar days after resolution; current resolution cycle, no pending objection, investigation, complaint or legal restriction; fence stale execution under SUP.R014 |
| Reopen | Eligible customer/agent on actual objection/evidence | Resolved | New cycle; preserve history |
| Cancel | Eligible requester or separately authorized actor | Submitted, In Progress, Awaiting Customer, Awaiting External | Justified reason; no evasion |
| Reject | Eligible triage actor | Submitted | Reason; no hidden deletion |
| Follow-up / feedback | Eligible customer | Terminal; feedback Closed only | Independent record; one feedback |
| Manage participants | Eligible record manager | Nonterminal | Exact eligibility and disclosure |
| IAR / escalation transitions | Authorized sender/recipient under exact role and purpose | Only defined edges | Acceptance by recipient; withdrawal by originator before acceptance; cancellation justified |
| Intake review/verify/convert/expire | Eligible intake reviewer or registered process | Only defined edges | Verified exact identity/context; conversion once |
| Attachment validate/quarantine/remove | Registered scanner or authorized file actor | Only defined edges | No ordinary physical deletion |
| Incident/problem transitions | Eligible technical coordinator | Only defined edges | Actual evidence and independent ticket resolution |
| Article publish/unpublish/archive | Eligible knowledge manager/reviewer | Only defined edges | Immutable versions, current approval |
| Diagnostic/mandate grant/revoke | Explicit underlying disclosure/communication authority | Valid exact purpose/time/context only | No self-grant or broad access; revalidate each use |
| Policy/team/queue configuration | Eligible governing entity | Common configuration/version lifecycle | Registered capabilities; no Stable Core override |

For every allowed edge in §21, the named lifecycle mutation is applicable only to that edge's source state, subject to the actor and guards below. Ordinary authorized view/history may be supported for every state including terminal, except Removed attachments cannot be read/downloaded, unvalidated attachments cannot be downloaded, and unverified intake never grants customer access. Terminal IAR, escalation, intake, incident/problem and article records cannot be reactivated; any justified new action requires a new independent record or an eligible version operation. Team membership, participant removal, grant revocation, effective expiry, policy activation and SLA measurement are independently governed by their common mechanisms and do not create ticket transitions.

| Lifecycle | Edge-specific actor and guard |
|---|---|
| IAR | Originator submits; eligible receiving desk accepts/rejects; receiving desk starts, requests necessary information, resumes and resolves; originator or expressly authorized receiver cancels with reason; originator confirms completion or rejects resolution back to In Progress; preserve source responsibility. |
| Escalation | Originator creates Pending and may withdraw before acceptance; eligible receiving desk accepts/rejects and completes actual requested assistance; no acceptance through mere assignment. |
| Restricted intake | Registered process receives; authorized reviewer takes Under Review and rejects invalid claims or verifies identity; eligible conversion process converts once after verification; scheduler expires only at applicable expiry in Under Review or Verified; no login proof. |
| Attachment | Authorized upload initializes Pending Validation; qualified validation actor accepts/quarantines/rejects based on actual evidence; recheck Quarantined before Available; re-quarantine on newly detected risk; eligible governed removal only from Available or Rejected, retaining required evidence. |
| Major incident | Eligible coordinator records Reported, investigates, documents actual mitigation, resolution or justified cancellation; re-investigation requires real evidence; closure requires confirmed operational outcome, not closure of all tickets. |
| Problem | Eligible coordinator records Identified, investigates, records Known Error with documented evidence, resolves actual cause/accepted treatment, re-investigates on new evidence, closes after valid resolution or cancels for justified reason. |
| Knowledge article | Eligible author creates Draft; authorized reviewer/publisher publishes validated immutable version, unpublishes, republishes eligible version or archives with dependency/visibility review; archived final. |

For each operation register the exact Resource/Action/Permission, Normal/Sensitive category, applicable scopes, independent approval/reviewer binding, delegation eligibility and field-level access in the consuming package before serving. Logical resources: Support Ticket, Conversation, Attachment, Participant, Escalation/IAR, Intake, Team/Queue, SLA/Calendar, Catalogue/Configuration, Feedback/Report, Diagnostic Disclosure, Communication Mandate, Incident/Problem, Knowledge Article. Registration does not grant permission. No universal mandatory approval floor; current configured approval and independent authority remain binding.

## 23. Acceptance scenarios

| ID | Scenario | Expected outcome | Requirements |
|---|---|---|---|
| SUP.S001 | Exact routing: Customer on Provider A host submits for eligible Shop | A desk only; no provider selector or B metadata | SUP.R004, SUP.R005, SUP.R006, SUP.R007, SUP.R008 |
| SUP.S002 | Direct routing: Direct Organization submits and Sub-Portal submits own issue | Distinct direct customer and provider desks | SUP.R002, SUP.R004 |
| SUP.S003 | Forged route: Substitute provider/tenant/brand/queue ID or Host | Reject; no disclosure or side effect | SUP.R004, SUP.R007, SUP.R029, SUP.R030, SUP.R055 |
| SUP.S004 | Creation race: Retry and simultaneous submission with same operation key | One ticket, one logical event | SUP.R009, SUP.R011, SUP.R015 |
| SUP.S005 | Record binding: Substitute ticket, child attachment/conversation or participant ID | Denied even with generic permission | SUP.R029, SUP.R030, SUP.R031 |
| SUP.S006 | Customer scope: Shop user tries peer Shop or another Organization | Denied; no count/search leakage | SUP.R004, SUP.R028, SUP.R029, SUP.R031 |
| SUP.S007 | Provider isolation: Provider A tries B ticket or internal note | Denied on API, search, export and job | SUP.R006, SUP.R029, SUP.R030, SUP.R031, SUP.R055 |
| SUP.S008 | Main Portal authority: Ordinary Main Portal user searches indirect customer tickets | Denied absent explicit exact authority | SUP.R008, SUP.R030, SUP.R031 |
| SUP.S009 | Revocation: Remove agent permission/scope/account while job pending | Access fenced, eligible requeue; SLA preserved | SUP.R016, SUP.R017, SUP.R028, SUP.R030 |
| SUP.S010 | Direct Deny: Agent with positive support role has current Deny | Deny wins, no approval bypass | SUP.R030 |
| SUP.S011 | State matrix: Exercise all edges and each other state pair for every lifecycle | Only listed edges with authority; terminal finality | SUP.R012, SUP.R013, SUP.R014, SUP.R015, SUP.R024, SUP.R025, SUP.R033, SUP.R036, SUP.R046, SUP.R050, SUP.R058 |
| SUP.S012 | Triage: Unclassified ticket attempts resolution | Reject until In Progress and actual outcome | SUP.R010, SUP.R013 |
| SUP.S013 | Customer wait: Awaiting Customer without necessary action or with valid reply | Invalid wait rejected; eligible reply resumes | SUP.R013, SUP.R022 |
| SUP.S014 | External wait: Internal dependency and later completion | Customer sees In Progress; resume before resolve | SUP.R012, SUP.R013, SUP.R025, SUP.R026 |
| SUP.S015 | Resolve/close race: Eligible customer accepts before deadline; scheduler attempts premature closure; objection arrives before closure deadline or scheduler replays | Eligible acceptance may close; premature or stale automatic close denied; history preserved | SUP.R014, SUP.R015 |
| SUP.S016 | Cancel/reject abuse: Agent tries evading complaint or hiding breach | Reject; authorized reason and outcome preserved | SUP.R013, SUP.R014, SUP.R015, SUP.R043 |
| SUP.S017 | Follow-up: Attempt terminal reopen then authorized follow-up | Reopen denied; separate ticket | SUP.R014, SUP.R053 |
| SUP.S018 | Assignment race: Two agents claim same ticket simultaneously | One primary agent, authorized history | SUP.R016, SUP.R017 |
| SUP.S019 | Priority change: Change P1 after breach | Original breach remains; current security routing retained | SUP.R018, SUP.R019, SUP.R023 |
| SUP.S020 | SLA response: Auto acknowledgement then real reply | Only meaningful qualifying reply counts | SUP.R020, SUP.R022 |
| SUP.S021 | SLA calendar: Holiday, business-hours boundary, customer wait | Actual policy version and intervals; total elapsed not paused | SUP.R021, SUP.R022, SUP.R023 |
| SUP.S022 | SLA reassignment: Escalation, change agent/provider, reopen | No reset; separate cycles and responsibility intervals | SUP.R017, SUP.R023, SUP.R026, SUP.R041 |
| SUP.S023 | SLA no target: No contractual SLA and cancellation | Explicit no contract; no false resolution success | SUP.R020, SUP.R021, SUP.R023 |
| SUP.S024 | IAR: Provider sends minimum approved upstream request | Independent IAR and source remains responsible | SUP.R002, SUP.R008, SUP.R025, SUP.R026, SUP.R032 |
| SUP.S025 | IAR completion: Main Portal resolves request | No automatic customer resolve/close; no upstream disclosure | SUP.R025, SUP.R026 |
| SUP.S026 | Internal note: Try changing internal note to customer reply | Deny direct conversion; reviewed separate reply | SUP.R027, SUP.R028 |
| SUP.S027 | Confidential complaint: Accused provider admin tries lookup, export, close | No access or self-review; independent queue | SUP.R043, SUP.R044, SUP.R045 |
| SUP.S028 | Mandate: Expired/missing provider communication mandate | Fail closed; no fabricated sender | SUP.R044, SUP.R049, SUP.R056 |
| SUP.S029 | Diagnostic access: Ticket permission without underlying data grant | No business data; purpose-bound reviewed projection only | SUP.R030, SUP.R031, SUP.R032 |
| SUP.S030 | Diagnostic expiry: Download after revoke or expiry | Denied including stale queue/cache | SUP.R032, SUP.R055 |
| SUP.S031 | Attachment: Malicious file, wrong type, excessive size, metadata, unauthorized download | Quarantine/reject; no disclosure | SUP.R033, SUP.R034, SUP.R055 |
| SUP.S032 | Attachment disposal: Removed file under legal hold | Normal access blocked; lawful preservation | SUP.R033, SUP.R054 |
| SUP.S033 | Pre-login: Unknown host and guessed user/tenant | Generic response, rate limit, no enumeration | SUP.R035, SUP.R036, SUP.R037 |
| SUP.S034 | Intake conversion: Unverified or duplicate conversion; expired proof | No ticket until verified; at most one conversion | SUP.R036 |
| SUP.S035 | Recovery bypass: Support requests OTP/password/MFA change | No credential proof bypass; console owner unchanged | SUP.R002, SUP.R034, SUP.R035, SUP.R036 |
| SUP.S036 | Restricted support: Suspended/expired subscription with billing request then business action | Only eligible restricted purpose; normal operation denied | SUP.R039, SUP.R040 |
| SUP.S037 | Migration: Open ticket and terminal history with former provider pending job | Stable IDs/history; current routing and revoked former access | SUP.R007, SUP.R023, SUP.R026, SUP.R041, SUP.R042 |
| SUP.S038 | Migration confidentiality: Former provider private notes/diagnostics | No automatic handover; current authorized projection only | SUP.R027, SUP.R032, SUP.R042 |
| SUP.S039 | Brand projection: Organization host uses provider support identity | Organization application brand and truthful provider desk identity | SUP.R005, SUP.R006, SUP.R007 |
| SUP.S040 | Leakage: Inspect SSR/API/errors/network/cache/report/PDF/filename | No unauthorized upstream or peer-provider identity | SUP.R006, SUP.R007, SUP.R027, SUP.R049, SUP.R052, SUP.R055 |
| SUP.S041 | Sender: Invalid provider sender or delivery failure | No cross-brand fallback; durable failure | SUP.R037, SUP.R038, SUP.R048, SUP.R049 |
| SUP.S042 | No URL: Support message includes hostname/link/QR | Reject or approved safe rendering under Group 12 | SUP.R049 |
| SUP.S043 | Canonical: Provider support tries platform redirect | Blocked; independently known canonical infrastructure unchanged | SUP.R006, SUP.R035, SUP.R037 |
| SUP.S044 | Continuity: Provider unavailable, no eligible branded route | Authorized continuity alert, no impersonation | SUP.R008, SUP.R037, SUP.R038, SUP.R044 |
| SUP.S045 | Major incident: Shared incident across multiple providers | Sanitized per-provider updates; independent tickets | SUP.R046, SUP.R047 |
| SUP.S046 | Problem: Known error resolved, associated ticket still failing | No automatic ticket closure or change execution | SUP.R002, SUP.R046, SUP.R047 |
| SUP.S047 | Knowledge: Publish internal article or unauthorized provider draft | No disclosure; immutable authorized version | SUP.R050, SUP.R051 |
| SUP.S048 | Feedback: Agent impersonates customer or duplicate rating | Denied; one eligible record | SUP.R053 |
| SUP.S049 | Reports: Hide breached/cancelled cohort or cross-tenant count | Accurate denominators, isolated projection | SUP.R023, SUP.R052, SUP.R053 |
| SUP.S050 | Notification: Replay/out-of-order and revoked recipient | Idempotent actual delivery; revalidation | SUP.R028, SUP.R048, SUP.R049 |
| SUP.S051 | Legal attribution: Mandatory disclosure conflicts with branding | Truthful controlled disclosure, no fake actor | SUP.R044, SUP.R054, SUP.R056 |
| SUP.S052 | Audit: Transition, failed access, actor and redaction | Secret-free authorized evidence and separate history | SUP.R015, SUP.R034, SUP.R054 |
| SUP.S053 | Cross-client: Direct API bypass, Web/Desktop/Mobile, queue/cache | Same authoritative backend and current scope | SUP.R029, SUP.R030, SUP.R052, SUP.R055, SUP.R058 |
| SUP.S054 | Acceptance: Actual PostgreSQL concurrency, browser, coverage, lifecycle gate | All applicable gates and independent evidence; no mock-only PASS | SUP.R057, SUP.R058 |

| SUP.S055 | Shared architecture: Register two providers plus direct/internal desks and all contexts without new account type or business module | One common engine; independent registered purposes, no operation execution by ticket | SUP.R001, SUP.R002, SUP.R003, SUP.R016, SUP.R057 |
| SUP.S056 | Configuration bounds: Try runtime executable selector, unregistered type, cross-provider queue or removal of core complaint protection | Reject; authorized versioned supported config remains | SUP.R003, SUP.R010, SUP.R051 |
| SUP.S057 | Ticket identity/data: Try requester/tenant change, invalid typed form, draft submission and duplicate reference | Preserve exact identity, valid unique reference and no draft SLA | SUP.R009, SUP.R010, SUP.R011 |
| SUP.S058 | SLA thresholds: Advance time across 50/75/90/100 thresholds with retries and exact deadline | One applicable warning per threshold/cycle, no breach falsely declared at target | SUP.R020, SUP.R021, SUP.R022, SUP.R023, SUP.R024 |
| SUP.S059 | Participant governance: Add unassociated or external arbitrary user; remove currently eligible participant | Denied unauthorized add; removal fences new reads and delivery | SUP.R027, SUP.R028, SUP.R029, SUP.R030 |
| SUP.S060 | Premium eligibility: Attempt Premium queue or target without valid feature/service entitlement | No premium grant; eligible Basic Support remains restricted to valid purpose | SUP.R039, SUP.R040, SUP.R051 |
| SUP.S061 | Legal/privacy retention: Apply legal hold, expired retention and redaction to ticket, SLA evidence, diagnostics and audit separately | Hold blocks disposal; independent records and lawful truthful attribution | SUP.R033, SUP.R034, SUP.R054, SUP.R056 |
| SUP.S062 | No business action: Resolve support request for refund, credential change or feature implementation | No business execution, payment, password/MFA or deployment automatically occurs | SUP.R002, SUP.R013, SUP.R026, SUP.R031, SUP.R047 |
| SUP.S063 | Provider-branded review: Customer receives independent review outcome through exact valid mandate | Provider-branded truthful service response, actual reviewer in internal audit, no peer identity | SUP.R005, SUP.R006, SUP.R008, SUP.R043, SUP.R044, SUP.R045, SUP.R049, SUP.R056 |
| SUP.S064 | Configuration defaults: Inspect effective initial defaults, reminder/auto-close rules, attachment caps, unsupported external participation, queue-only and priority | Approved bounded defaults; no unresolved closure or hidden mandatory approval | SUP.R014, SUP.R018, SUP.R021, SUP.R024, SUP.R028, SUP.R033, SUP.R035, SUP.R051 |

## 24. Requirement-to-delivery map

Each rule has a stable locator and named package(s). Map actual operations and tests/evidence at G0 and package entry; each scenario above and every rule must be verified. The matrix is normative acceptance scope, not executed evidence.

| Rule | Decision | Primary package(s) |
|---|---|---|
| SUP.R001 | 15.01 | 06E,08E,11A |
| SUP.R002 | 15.01 | 06E,08E,11A |
| SUP.R003 | 15.01 | 06E,08E,11A |
| SUP.R004 | 15.02 | 06E,08E,09D |
| SUP.R005 | 15.02 | 06E,08E,09D |
| SUP.R006 | 15.02 | 06E,08E,09D |
| SUP.R007 | 15.02 | 06E,08E,09D |
| SUP.R008 | 15.02 | 06E,08E,09D |
| SUP.R009 | 15.03 | 06E,08E |
| SUP.R010 | 15.03 | 06E,08E |
| SUP.R011 | 15.03 | 06E,08E |
| SUP.R012 | 15.04 | 06E,08E |
| SUP.R013 | 15.04 | 06E,08E |
| SUP.R014 | 15.04 | 06E,08E |
| SUP.R015 | 15.04 | 06E,08E |
| SUP.R016 | 15.05 | 06E,08E |
| SUP.R017 | 15.05 | 06E,08E |
| SUP.R018 | 15.06 | 06E,08E |
| SUP.R019 | 15.06 | 06E,08E |
| SUP.R020 | 15.07 | 06E,07F,08E |
| SUP.R021 | 15.07 | 06E,07F,08E |
| SUP.R022 | 15.07 | 06E,07F,08E |
| SUP.R023 | 15.07 | 06E,07F,08E |
| SUP.R024 | 15.08 | 06E,08E |
| SUP.R025 | 15.08 | 06E,08E |
| SUP.R026 | 15.08 | 06E,08E |
| SUP.R027 | 15.09 | 06E,08E |
| SUP.R028 | 15.09 | 06E,08E |
| SUP.R029 | 15.10 | 03B,03C,04D,06E,08E |
| SUP.R030 | 15.10 | 03B,03C,04D,06E,08E |
| SUP.R031 | 15.10 | 03B,03C,04D,06E,08E |
| SUP.R032 | 15.11 | 04B,06E,08E |
| SUP.R033 | 15.11 | 04B,06E,08E |
| SUP.R034 | 15.11 | 04B,06E,08E |
| SUP.R035 | 15.12 | 06E,08E,09D |
| SUP.R036 | 15.12 | 06E,08E,09D |
| SUP.R037 | 15.12 | 06E,08E,09D |
| SUP.R038 | 15.12 | 06E,08E,09D |
| SUP.R039 | 15.13 | 07F,08E |
| SUP.R040 | 15.13 | 07F,08E |
| SUP.R041 | 15.14 | 08E,10B,11A |
| SUP.R042 | 15.14 | 08E,10B,11A |
| SUP.R043 | 15.15 | 04D,06E,08E |
| SUP.R044 | 15.15 | 04D,06E,08E |
| SUP.R045 | 15.15 | 04D,06E,08E |
| SUP.R046 | 15.16 | 06E,08E |
| SUP.R047 | 15.16 | 06E,08E |
| SUP.R048 | 15.17 | 06E,08E,09D |
| SUP.R049 | 15.17 | 06E,08E,09D |
| SUP.R050 | 15.17 | 06E,08E,09D |
| SUP.R051 | 15.18 | 06E,07F,08E |
| SUP.R052 | 15.18 | 06E,07F,08E |
| SUP.R053 | 15.18 | 06E,07F,08E |
| SUP.R054 | 15.19 | 04B,06E,09D,10B |
| SUP.R055 | 15.19 | 04B,06E,09D,10B |
| SUP.R056 | 15.19 | 04B,06E,09D,10B |
| SUP.R057 | 15.20 | G0,03B,03C,04D,06E,07F,08E,09D,10B,11A,11B |
| SUP.R058 | 15.20 | G0,03B,03C,04D,06E,07F,08E,09D,10B,11A,11B |

## 25. Cross-impact and reference standards

Apply Groups 01–02 (mapping/ownership not authority), 03–05 (exact account contexts/recovery), 06–09 (registered permissions, scope/delegation, explicit support record binding and approvals), 10 (classification and clearance), 11 (core/restricted support and premium entitlement), 12 (all applicable module inventories), 13 (retention/hold/history), 14 (development/verification), and DWL (host, sender, truthful attribution). Maintain sole authoritative requirement source here; other documents route to it. Actual provider qualification, actual legal obligations, physical schema/API and source-linked contracts are established at authorized package entry; no fabricated evidence.

Engineering references: [ISO/IEC 20000-1](https://www.iso.org/standard/70636.html), [Atlassian service request management](https://www.atlassian.com/itsm/service-request-management/), [Jira SLA](https://support.atlassian.com/jira-service-management-cloud/docs/what-are-slas/), [Zendesk ticket lifecycle](https://support.zendesk.com/hc/en-us/articles/8263915942938-About-the-ticket-lifecycle-and-ticket-statuses), [OWASP Multi-Tenant Security](https://cheatsheetseries.owasp.org/cheatsheets/Multi_Tenant_Security_Cheat_Sheet.html), [OWASP Authorization](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html), [OWASP File Upload](https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html). These are design references, not a claim of certification or an independent change to approved business requirements.

## Session management integration

A support ticket, IAR, complaint mandate or intake grants no session administration, credential access, impersonation or normal authentication. Support agents use the same Group 04 own-session and authorized administrative boundaries; agent revocation immediately fences subsequent access and requeues eligible work. Branded security communications use the existing Group 12 contracts. See [Group 04 — Central Session and Token Management](../Groups-01-14/04-Authentication-and-Security.md#8-decision-0408--central-session-and-token-management-0408-a).

Apply [Master §15.15 SPI.R014](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1515-sub-portal-initialization-and-operational-configuration-governance-approved) and [§13.11](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1311-sub-portal-independent-operational-lifecycle-approved) to actual Provider desk prerequisites and continuity. Restricted pre-login support does not create accounts or entities under [§15.4](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#154-authorized-user-provisioning-no-invitation-model). Preserve the existing IAR, current responsibility, truthful brand, SLA and independent Customer lifecycle.

Apply [Master §15.16 OIP.R017–R019](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1516-organization-initialization-and-operational-configuration-governance-approved) to Organization initialization and exact current Provider support readiness. Preserve actual affected entity, truthful brand, IAR, SLA, restricted intake and migration continuity; Organization-owned host does not replace current support provider.

Apply [Master §15.17](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1517-business-unit-initialization-and-operational-configuration-governance-approved) BUI.R020–R021 to actual authorized affected unit, current Primary Service Provider and truthful support identity. Preserve Group 15's existing IAR, eligibility and configured approval; no universal parent approval or new support system.
