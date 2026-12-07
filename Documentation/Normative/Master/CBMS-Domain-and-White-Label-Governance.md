# CBMS — Domain Name and White Label Governance

**Document status:** APPROVED — Project Owner, 6 December 2026  
**Decision package:** DWL-P01 (P01–P15) | **Version:** 1.0  
**Scope:** Domain names, hostname routing, custom-domain lifecycle, White Label presentation and directly necessary integration contracts only.  
**Authority:** [Master Decisions §6.6](CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#66-domain-name-and-entity-specific-white-label-governance).  

This is a self-contained approved greenfield specification. Implementation must use the current normative corpus. Approval does not certify implementation, live DNS/TLS, pricing or deployment, or authorize application development. Apply all fifteen concept groups, including the support-specific integration defined by Group 15; the canonical-entry and truthful-attribution rules remain binding. Follow the [approved Greenfield Roadmap](../../Development/Architecture/CBMS-Greenfield-Development-Roadmap.md) for sequencing. Unenabled future capabilities and technical candidates are not approved live services.


**Protected Owner cross-impact.** Apply [Master §15.13](CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1513-initial-administrative-authority-default-administrative-roles-and-business-entity-provisioning-governance-approved) for supreme administrative authority over all registered Domain and White Label operations. The protected Owner exercises governance through the authorized canonical Main Portal context; supreme authority does not transform a Provider/Customer host into a Main Portal account context, impersonate a tenant or permit cross-host credential/session replay, false branding, invalid DNS/TLS or unqualified serving. Ordinary account/host/scope and approval requirements remain applicable.

## 1. Approved decisions

All P01–P15, DWL.R01–R64, DWL.S01–S66, DWL.C01–C23 and the accompanying lifecycle, authority and operation matrices were explicitly accepted as a complete package. The initial operating defaults in §9 are approved, subject to their stated qualification constraints.

| ID | Approved decision |
|---|---|
| P01 | Retain `cbmsys.in` as the official product domain and one centrally governed canonical entry point, independent of custom-domain availability. |
| P02 | Custom Hostname is optional for Sub-Portal and Organization only; Distributor (Distribution Unit) and Shop cannot claim one. One active hostname per eligible entity. |
| P03 | Support an externally controlled apex hostname OR an exact subdomain. No wildcard, aliases, separate `www` alias, path-based tenant routing, IP literal or domain purchase/transfer/registrar renewal. |
| P04 | Do not issue CBMS-managed or Provider-managed customer subdomains in the initial scope. Reserve a distinct extensible hostname type/namespace contract; activation of such a service requires separate owner approval. No automatic per-entity subdomain. |
| P05 | `domain.custom` and `branding.custom` are separate Boolean Feature entitlements through Group 11. Use Service Provider and Customer families only. No automatic plan inclusion, price, extra seat, business unit subscription or entitlement inheritance. |
| P06 | Organization remains one customer Account Context; Provider relationship is not structural parenthood. Domain mapping is a presentation and entry restriction, never authority. |
| P07 | Central, vendor-neutral ownership proof, DNS routing, managed publicly trusted TLS, exact-host activation and health/reverification. |
| P08 | One active mapping plus at most one non-serving replacement candidate (same entity) during a controlled replacement; no second login hostname. Atomic cutover, old host fenced and subsequently released. |
| P09 | Ten-state lifecycle, explicit READY and RELEASING states for safe activation/release; complete transitions and operations in §6. |
| P10 | Server-side brand resolution by entry point, not by arbitrary client ID. Default business display name and standard theme when advanced branding is absent; preserve lawful identity and required disclosures. |
| P11 | Organization-owned advanced branding may apply to Organization and eligible Shop presentation only through explicit development-registered applicability and Organization-level entitlement. Distributor retains ordinary Professional Identity; no automatic advanced Distributor branding. Neither Shop nor Distributor gets a custom login domain or independent subscription. |
| P12 | Web custom-domain entry points use the shared Laravel API with same-origin first-party browser requests, central session rules and host-bound sessions. Native clients retain current activation/authentication; no separate branded binaries or arbitrary API endpoints. |
| P13 | Domain mapping and branding failures do not destroy business data or independently valid canonical access; Provider migration retains the Organization-owned mapping subject to current eligibility and DNS control. |
| P14 | Central versioned operational settings, bounded workers, cache fencing, provider adapters, audit and retention governance; approved initial engineering defaults in §9. |
| P15 | Maintain one normative supplement plus Master decision and narrow cross-references; integrate without copying old physical models, duplicate registries or new concept-group numbering. |

## 2. Purpose, terminology and applicability

### 2.1 Definitions

- **Platform hostname:** an exact Main Portal-controlled entry point of CBMS; `cbmsys.in` is the approved product domain. Actual production DNS, routing and certificate readiness must be verified separately.
- **Custom Hostname (Custom Domain in UI):** an exact DNS hostname, including an apex or subdomain, externally controlled by an eligible entity and registered with CBMS for web entry. Registration in CBMS is not registration with a domain registrar.
- **Domain Control Proof:** evidence that the authorized applicant can publish a designated DNS record for the exact hostname. It does not establish legal title, trademark rights, business identity or authentication authority.
- **Hostname Mapping:** stable association of one normalized hostname and one eligible owning entity, with purpose, reservation, lifecycle, control evidence, routing/TLS evidence and governance version. Distinct from business relationships, user accounts, ownership records and subscriptions.
- **Canonical Entry Point:** CBMS-controlled access/recovery entry, resolving the authorized account and context using the established authentication mechanism; not an unrestricted bypass or an automatic redirect target for unrecognized hosts.
- **White Label:** authorized contextual presentation of the service provider or Organization on its eligible entry point, with optional registered advanced branding. It does not create an independent application, tenancy, service provider, commercial identity or legal merchant.
- **Brand Profile:** versioned presentation-only attributes and validated asset references owned by the eligible Business Identity context. It consumes, not duplicates, the authoritative Professional Identity.
- **Replacement Candidate:** reserved new exact hostname for an entity with an existing active or formerly active Suspended primary mapping, which cannot serve application login until controlled cutover. This exception is not a second active domain entitlement.

### 2.2 Applicability matrix (DWL.R01–R08)

| Entity/context | May own custom hostname | Web entry boundary | Branding applicability |
|---|---|---|---|
| Main Portal | Official platform host governance, not purchased `domain.custom` | Platform login subject to actual Account Context and authority | Platform brand |
| Sub-Portal | Yes, optional; max 1 active | Its Provider Account Context plus Customer Accounts of Organizations currently served by it, only on allowed customer entry operations | Provider brand on its hostname |
| Organization | Yes, optional; max 1 active | Its own Customer Account Context; eligible Distributor/Shop operations via assigned associations and Scope | Organization brand on its hostname |
| Distributor / Distribution Unit | No | Eligible canonical, current Provider or owning Organization entry; no independent Account Context | Existing Professional Identity only; advanced presentation not automatically enabled |
| Shop | No | Same Customer Context as owning Organization; no independent Account Context | Professional Identity; optional supported Shop-specific presentation under Organization's eligible `branding.custom`, if explicitly applicable |

**DWL.R01.** Domain capability is an internal Platform-wide Service, not an independently licensed business module or new Entity Type. One common hostname registry, resolver and branding resolution mechanism serves all supported contexts.

**DWL.R02.** Main Portal retains platform namespace, eligibility, provider/adapter, central policy and protective-operation governance. No lower actor acquires control of other entities, reserved platform hosts or security boundaries by owning a domain.

**DWL.R03.** Sub-Portal and Organization may independently request their own eligible hostname. The Organization remains an Organization and is never converted to a service provider. Sub-Portal does not acquire ownership or unrestricted administration of customers.

**DWL.R04.** Distributor and Shop may not request, own, activate, inherit or purchase Custom Hostname capability independently or through a Customer-wide coverage rule. Their authorized users use the Organization Customer Account Context and existing entity associations.

**DWL.R05.** One canonical platform login must remain available, including to entities without custom hostnames. The authorized account identity selects its valid context, not a user-supplied entity identifier. No catch-all routing of unknown hosts to the canonical login.

**DWL.R06.** Customer-controlled apex and exact subdomain are alternative forms of the same capability. The platform namespace, reserved names, aliases and wildcards are not claimable through it. Managed subdomain issuance and registrar services remain disabled/out of scope until explicitly approved.

**DWL.R07.** Professional Identity, legal identity, legal ownership, DNS control and White Label presentation remain separate. Domain/brand management is not a grant of Business Ownership, scope, permission, subscription or legal identity.

**DWL.R08.** Current business identity, owner links, Account Context, service-provider relationship and subscription are authoritative from their respective domains. No separate Dealer tier, independent Distributor/Shop Account Context or additional Base Plan Family shall be introduced; use the current authoritative Entity and Account Binding architecture.

## 3. Registry, configuration and entitlement governance

**DWL.R09.** Each mapping has immutable UUID v7 identity, exact owner entity identity and type, normalized hostname, supported hostname type and purpose. A separate deployment/configuration registry governs platform hosts. Runtime does not create new executable hostname types or applicable Entity Types.

**DWL.R10.** Normalize before validation and uniqueness: trim permitted surrounding input whitespace, lowercase canonical DNS ASCII form, remove one terminal dot, perform standards-compatible IDNA conversion/validation, reject malformed labels, invalid length, public-suffix-only and reserved/internal/platform-owned names. Treat alternate case/Unicode spelling of the same canonical hostname as the same claim. Display normalized form for confirmation; mitigate visually confusable names by review/warnings without treating a domain proof as trademark approval.

**DWL.R11.** Accept an exact hostname only, not a URL. Reject schemes, credentials/userinfo, ports, IP literals, wildcards, paths, query, fragment, multiple hosts or embedded control characters. `www.example.in` may itself be the single chosen exact hostname but does not implicitly activate `example.in` or another alias.

**DWL.R12.** Global uniqueness is enforced at the authoritative registry/database, including Pending, Verified, Pending Routing, Pending TLS, Ready, Active, Suspended, Failed and Releasing. Released rows preserve history but do not reserve the hostname. Concurrent claims must have exactly one winner. No cache-only uniqueness or check-then-insert race.

**DWL.R13.** A single eligible entity may have at most one primary non-released mapping and one explicitly related non-serving secondary slot. Before cutover the secondary slot is the replacement candidate; after cutover it is the retiring former primary until release completes. Candidates require an Active or formerly Active Suspended primary mapping, cannot serve application traffic, and cannot be stacked. During release of the former primary, block further replacement until cleanup completes. All changes are serialized per owner and hostname; one active mapping maximum is invariant. An expired first-time or candidate reservation is retired through the release workflow. Suspended previously active mappings remain reserved until authorized release or approved entity disposal; no silent reclaim.

**DWL.R14.** `domain.custom` is a typed Boolean Feature available only to the owning Sub-Portal (Service Provider Subscription) or owning Organization (Customer Subscription). `branding.custom` is a separate Boolean Feature under the same existing commercial architecture. Main Portal defines platform guardrails and Service Provider products; eligible Providers configure Customer products only within their authorized Group 11 terms. No independent domain pricing, implicit free grant, default plan inclusion, extra hostname quantity or automatic customer grant is established.

**DWL.R15.** Effective entitlement resolution uses Group 11, including applicable Trial, Grace, commercial override, global restrictions, accepted versioned terms, restoration and current eligibility. Do not hardcode commercial timing or bypass actual entitlement state. Removing `branding.custom` alone does not remove an eligible custom domain; removing `domain.custom` alone does not erase brand configuration.

**DWL.R16.** Provider entitlement never transfers to its customers. Customer-wide entitlement coverage cannot expand domain eligibility to Distribution Units/Shops. Organization-owned Shop presentation is eligible only through explicit registered applicability and authorization; no per-Shop license, separate Dealer Add-on or additional charge is created.

**DWL.R17.** Central policies distinguish immutable development-defined security bounds, Main Portal configurable operational values, entity-owned domain requests, and permitted presentation customization. No inheritance of domain ownership, verified hostname, certificate, provider credentials or Brand Profile across entities. No local override of verification, routing, TLS, isolation, count or reserved namespace safeguards.

**DWL.R18.** A configuration change is versioned and audited under Master §10. Show effective value, authority, source and applicability. Validate cross-field dependencies before publication. Ordinary changes apply prospectively to new work; mandatory security restrictions revalidate current mappings and pending jobs promptly. Never reinterpret historical ownership proof or accepted commercial terms.

## 4. Ownership proof, DNS, routing and certificates

**DWL.R19.** A request requires current actor/account eligibility, explicit Permission and Scope, applicable delegation restrictions, configured approval where applicable, exact owner and effective entitlement. Legal Owner title or designated admin title alone is insufficient. Claim is an atomic reservation, not activation.

**DWL.R20.** Use a cryptographically random, expiring, single-purpose challenge bound to mapping, owner, normalized hostname and issuance version. Show the DNS TXT name and value inside the authorized configuration UI. Persist only a suitable verifier/hash and expiry, never plaintext challenge in logs or long-term storage. Reissue explicitly invalidates the prior token; successful proof consumes it. Do not reuse CBMS authentication OTP logic for DNS challenges.

**DWL.R21.** Verify exact expected TXT proof via trusted public DNS resolution, considering authoritative DNS and propagation. Require current proof for that mapping; a hostname pointing to CBMS, a screenshot, registrar receipt, unrelated TXT or valid TLS certificate alone is not sufficient. A resolver error is not proof of ownership loss or success.

**DWL.R22.** Publish only registered edge targets. For a subdomain, provide an exact supported CNAME target; for apex, supported A/AAAA or DNS-provider-supported ALIAS/ANAME/flattening. Do not require customer DNS API credentials initially. Validate all relevant record chains and advertised address families against authorized edge capability. Unsupported conflicting records, dangling targets and invalid/private/link-local/reserved routes fail safely. Never make arbitrary user-provided URL fetches or connections to internal services to validate a hostname.

**DWL.R23.** DNS proof and routing are independent. Before activation, check both plus TLS coverage, chain validity, current certificate validity, current entity/entitlement eligibility, mapping reservation and edge readiness. Treat certificate authority acceptance and CBMS ownership proof as independent. Never accept client-selected state or a certificate uploaded with private key as a shortcut.

**DWL.R24.** Use a registered certificate-manager/edge adapter supporting automated publicly trusted ACME or equivalent verified mechanism. Initial provider-neutral design may use HTTP-01 or TLS-ALPN-01 where supported; DNS-01 requires separately supported secure integration. Expose only narrowly scoped challenge handling on pending hosts; no login, tenant data or public brand profile before activation. No wildcard customer certificates are authorized.

**DWL.R25.** Certificate secrets and infrastructure credentials belong to protected platform security services. Registry retains provider/reference, exact covered hostname, validity and status only. Never expose keys, DNS credentials or private challenge material in public UI, audit, API results or reports. Infrastructure vendor selection is a separate qualified operational choice.

**DWL.R26.** Activate only after a controlled publication barrier: correct route/certificate ready at edge; backend exact registry state and authorization checks agree. Use versioned mapping generation/fencing; any stale or partially published route must deny business traffic. Do not claim distributed edge changes are a single database transaction; durable orchestration and reconciliation preserve fail-closed behavior.

**DWL.R27.** Recheck DNS/TLS and effective eligibility periodically and on relevant events. Confirmed loss of control, unauthorized mapping, expired/invalid TLS, unavailable owner or ineffective entitlement immediately blocks normal custom-host traffic; use bounded repeated checks for ambiguous transient DNS failure, not for confirmed unsafe conditions. Apply backend restrictions on relevant requests even if lifecycle housekeeping is delayed.

**DWL.R28.** Fresh DNS control proof is required on initial activation, reassignment, suspected transfer/loss, security suspension recovery, and the periodic revalidation deadline. An unchanged historical TXT record is not a substitute for fresh proof. Retained proof evidence is purpose-limited. Revalidation notice uses approved no-link communications; deadline expiry blocks the custom hostname until requalified. Do not require domain registrar credentials or infer registrar expiry from certificate expiry.

**DWL.R29.** Renew TLS before expiry using supported issuer/adapter schedules and retry budgets. A renewal failure does not itself mark a currently safe certificate expired; alert and retry while valid within policy. Expired or untrusted certificate must not serve authenticated traffic. An uncertain provider operation is reconciled rather than blindly duplicated.

**DWL.R30.** DNS and certificate jobs are durable, idempotent and bounded. Each action carries mapping ID and generation, current policy version and operation ID; stale work cannot publish or reactivate a replaced/released mapping. Provider callbacks are authenticated, correlated and deduplicated. No external response alone overrides current authoritative registry state.

## 5. Entry context, authentication, authorization and White Label

**DWL.R31.** Resolve incoming hostname from the trusted edge and HTTP authority into an exact registered active mapping. Validate Host/:authority, trusted proxy and TLS context; overwrite untrusted forwarding headers at the edge and accept only known proxy sources. Reject ambiguous, spoofed, unknown, inactive or stale mappings before business-context resolution. No arbitrary host, Origin, query, route parameter or frontend-supplied ID may select the tenant.

**DWL.R32.** The mapped owner determines an entry boundary, not a grant. On Provider host, validate current Provider Account Context or the currently served Organization's Customer Account Context and applicable entry permissions. On Organization host, validate that Organization's Customer Account Context only. Main Portal accounts do not automatically acquire customer-domain access; platform governance uses its canonical authorized context. Same person in multiple Organizations uses separate accounts and correct User Code. No ownership/mapping/hierarchy inference can replace central evaluation.

**DWL.R33.** Preserve current central User Code + enabled identifier + password, setup, recovery, OTP, MFA, account state and device/session contracts. Domain selection may narrow eligible entry context, never expand authority. Every protected request independently enforces current Permission, Scope, Direct Deny, Delegation, Clearance, Entitlement, operation applicability and configured Approval under the current Master and Groups 03–11. A successful domain login is not approval, clearance or extra data access.

**DWL.R34.** For web, use same-origin first-party API routing via the exact active hostname (e.g. `/api/v1/` and required authentication/CSRF paths) to the shared Laravel backend; preserve approved session and token architecture. A Laravel Sanctum-compatible browser session design is a technical candidate, not a new authentication family or authorization to change Group 04. Qualify actual Laravel 13/Next.js implementation. Do not expose arbitrary cross-origin credentialed APIs or globally trust every request Origin.

**DWL.R35.** Use host-only, Secure, HttpOnly session cookies, CSRF protection and an appropriate SameSite policy (initial Lax subject to security qualification). Session identifier rotates on authentication/privilege changes. Bind server-side session/setup context to exact host, mapping generation and current Account Context. Reject cross-host replay, stale generation, invalid context and forged forwarding headers. CSRF token handling follows the qualified framework mechanism; do not require HttpOnly on a deliberately client-readable CSRF cookie. No cross-domain SSO or shared parent-domain session cookie is implied.

**DWL.R36.** Every route, SSR render, asset response containing branding, API, background job and cached result must use the authoritative mapping/brand/context and protect isolation. Cache keys include normalized host and version/generation; protected personalized responses must not enter public/shared caches. Validate lifecycle and security fencing before serving any stale cached response. Unknown host error is generic and must not disclose another entity's existence or brand.

**DWL.R37.** When mapping becomes unavailable, invalidate/fence host-bound sessions and restricted setup sessions for that mapping; other independently valid sessions remain governed by Group 04. Canonical recovery means a fresh normal authorized authentication using the independently known canonical entry, not automatic credential forwarding, session transfer, redirect to unknown hosts or privileged access.

**DWL.R38.** Desktop/Mobile clients retain central backend API, tenant-bound Desktop Activation and user-bound Mobile Activation. No extra device capacity, app binary, alternate app-store listing, external deep-link or customer-controlled API base URL follows from a hostname. This contract enables web hostname access only; native presentation may use existing authorized post-auth identity, with any advanced native White Label capability requiring separate explicit approval.

**DWL.R39.** White Label resolution uses validated entry boundary: Main Portal host = Main Portal public brand; Sub-Portal custom host = owning Provider brand; Organization custom host = owning Organization brand. An Organization's own host wins for that host even if it uses a Provider. A Customer logging in on a Provider host does not automatically replace that host's Provider brand; authenticated business records and relevant professional identity remain accurately labeled. Canonical host retains platform presentation; authorized context-specific post-login identity/branding is separately resolved under its scope. No cross-host/session preference silently changes public identity.

**DWL.R40.** The baseline business name resolves from authoritative eligible Professional Identity; do not create a second authoritative legal/trade name. Advanced profile permits only registered presentation fields such as logo, favicon, approved color/design tokens and supported title/labels under current `branding.custom` eligibility. No arbitrary JavaScript, HTML, executable CSS, external asset URL, login field modification, new menu permission or unvalidated content. Missing/invalid/expired advanced profile safely falls back to baseline business name and standard theme; no fallback to another entity's brand.

**DWL.R41.** Validate asset format, size, dimensions, actual content and accessibility/contrast; sanitize or reject active SVG; store through existing File/Object Storage services with authorized versioned asset references. A public branding response exposes only safe intended presentation data, never private business records, credentials or personal data. A profile can be previewed safely without publishing or granting access.

**DWL.R42.** Brand display does not change legal name, tax particulars, actual service provider, seller, invoice issuer, collector, merchant of record, contractual responsibility, support responsibility or required privacy/security disclosures. Preserve mandatory truthful attribution and legally applicable disclosure. The exact approved template copy is separately governed by legitimate legal/business context, not a blanket “hide CBMS everywhere” toggle.

**DWL.R43.** English-only application UI and English permanent default/preferred communications remain unchanged. Email/SMS/WhatsApp/Push sender identities, external registrations and templates remain Group 12-owned; brand profiles may provide explicitly permitted presentation inputs only, not automatically modify Sender Identity, routing or disclosure authority.

**DWL.R44.** No CBMS-generated outbound human communication may contain URLs, clickable links, URL-bearing buttons or URL-resolving QR codes, including welcome, activation, verification, reset, notification, branding and support content. Do not send a bare hostname where it could be treated as a URL/link. DNS instructions and hostname copy fields may be displayed as management data inside the authorized application, not as outbound user-action links. The canonical address must be known independently of CBMS outbound messages; authorized onboarding/support and in-application status can explain where to manage the domain without sending links. System-to-system endpoints and normal first-party web/API navigation remain distinct under Group 12; no new exception to Stable Core is created.

## 6. Domain lifecycle and complete contract

### 6.1 State definitions and allowed operations

Every authoritative lifecycle uses Master §8.9. The table defines the ten-state Domain Mapping lifecycle. `FAILED` is non-serving and recoverable only through controlled requalification; `RELEASED` is terminal. Operational facts (DNS health, TLS renewal status, pending approval, job retry, reason, replacement readiness evidence) are not independent lifecycle states. Read status/history is subject to authorization in every state. For all states, direct client status edits, unauthorized operation, implicit cross-entity reassignment and bypass of validation are prohibited. Pending external actions do not prove completion.

| State | Definition | Permitted mutations, subject to authority | Explicit prohibited behavior |
|---|---|---|---|
| PENDING_VERIFICATION | Initial reserved mapping, no current accepted proof | Issue/reissue challenge, verify, retry, cancel/release, protective suspend | Serve application traffic, publish brand, activate directly |
| VERIFIED | Current control proof accepted; not serving | Begin routing checks, restart verification if proof invalid, release, suspend | Serve login or issue activation without routing |
| PENDING_ROUTING | Routing qualification in progress | Recheck route, advance, reverify on proof expiry, fail, release, suspend | Activate from DNS alone |
| PENDING_TLS | Routing verified; certificate qualification in progress | Recheck route/proof, obtain/reconcile TLS, fail, release, suspend | Serve login/tenant data, bypass TLS |
| READY | Current control/routing/TLS/edge checks complete; not serving | Initial activation or authorized replacement cutover, requalify, fail, release, suspend | Serve login before activation, activate with stale checks |
| ACTIVE | Only exact eligible primary mapping can serve | Health/reverification/renewal, request one replacement, suspend, release/cutover | Direct owner transfer, second active mapping, skip safety fence |
| SUSPENDED | Retained but non-serving because of protective or eligibility restriction | Authorized resume through verification, request eligible replacement under same rules, release | Direct resume to Active, serve data/login, automatic unsafe reclaim |
| FAILED | Qualification failed, bounded retry/review needed; non-serving | Retry from proof/route/TLS as current evidence permits, suspend, release | Direct activation, claim another owner's host |
| RELEASING | Serving fenced; durable route/certificate/session/cache cleanup not fully reconciled | Idempotent cleanup/reconciliation, finalize release | Restore serving, new claimant, abort release into active, direct delete |
| RELEASED | Cleanup complete, claim reservation removed; immutable history | Authorized read/history; fresh new mapping may be requested separately | Reopen, reuse old verification/generation, rewrite history |

### 6.2 Exhaustive directed transition matrix

`—` = no lifecycle transition. In-state checks or retries update permitted operational metadata only. All unlisted transitions are invalid. Each transition is concurrency-safe, reasoned and auditable; jobs act only on current version and eligibility.

| From | To | Preconditions / trigger | Authority and mode |
|---|---|---|---|
| None | PENDING_VERIFICATION | Eligible request; exact owner, unique host, quantity, permissions, current entitlement, applicable approval; reservation succeeds | Authorized owner-context actor; manual request, backend atomic |
| PENDING_VERIFICATION | VERIFIED | Current unconsumed TXT proof matches and is valid | Verification service; automatic after authorized request/retry |
| VERIFIED | PENDING_ROUTING | Current proof valid; registered routing instructions available | Qualification service; automatic |
| PENDING_ROUTING | PENDING_TLS | Current proof and valid exact routing; eligible certificate adapter | Qualification service; automatic |
| PENDING_TLS | READY | Current proof, DNS routing, valid exact TLS, edge preparation and current eligible mapping | Qualification service; automatic |
| READY | ACTIVE | Recheck all prerequisites; initial activation with no other active mapping OR authorized fenced replacement cutover | Activation service; controlled automatic initial activation under accepted request, explicit confirmed replacement |
| VERIFIED / PENDING_ROUTING / PENDING_TLS / READY | PENDING_VERIFICATION | Proof expired/invalidated, new challenge required | Qualification service or authorized retry; automatic/manual trigger |
| PENDING_TLS / READY | PENDING_ROUTING | Routing qualification no longer valid; proof remains current | Qualification service; automatic |
| READY | PENDING_TLS | Certificate/edge TLS readiness invalid; proof/routing still valid | Qualification service; automatic |
| PENDING_VERIFICATION / VERIFIED / PENDING_ROUTING / PENDING_TLS / READY | FAILED | Definitive qualification failure or bounded retry exhaustion; no protective suspension required | Qualification service; automatic |
| FAILED | PENDING_VERIFICATION | Authorized retry, new proof required; eligible reservation remains | Authorized actor or bounded registered retry; backend |
| FAILED | PENDING_ROUTING | Current proof valid, routing failure can be retried | Authorized actor or bounded registered retry; backend |
| FAILED | PENDING_TLS | Current proof/routing valid; certificate failure can be retried | Authorized actor or bounded registered retry; backend |
| PENDING_VERIFICATION / VERIFIED / PENDING_ROUTING / PENDING_TLS / READY / ACTIVE / FAILED | SUSPENDED | Confirmed security/control loss, unavailable owner, invalid entitlement, platform protective restriction; fence any serving immediately | Security/lifecycle service automatic, or authorized Main Portal protective action |
| SUSPENDED | PENDING_VERIFICATION | All independent suspension causes resolved, current owner/permission/entitlement, fresh proof required; authorize resume | Authorized actor under Main Portal governance; backend requalification, never direct Active |
| PENDING_VERIFICATION / VERIFIED / PENDING_ROUTING / PENDING_TLS / READY / ACTIVE / SUSPENDED / FAILED | RELEASING | Authorized confirmed release, eligible expired never-active reservation, approved closed-entity disposal, or former primary retired by successful cutover; fence traffic first | Authorized entity/Main Portal actor; expiry/disposal/cutover service under explicit policy |
| RELEASING | RELEASED | Serving fence confirmed; active route/cache/session references removed; certificate retirement/revocation reconciled as applicable; reservation safely releasable | Release service; automatic after confirmed completion |

### 6.3 Cross-impact, finality and concurrency (DWL.R45–R55)

**DWL.R45.** The table is the only allowed domain lifecycle. New mappings start Pending Verification. Every transition records previous/new state, actor or service authority, timestamp, generation, reason, governing policy and correlation ID. Fail-safe denial is immediate at effective eligibility boundary even if state materialization is delayed. Releasing and Released never serve; Released is terminal.

**DWL.R46.** Suspension is independent of account/organization/subscription lifecycle; it does not mutate them. Record simultaneous independent suspension causes; clearing one does not clear others. Resume requires all applicable causes resolved and fresh proof/routing/TLS checks. Account security actions remain independently enforceable. Prior configuration is retained unless lawful disposal applies.

**DWL.R47.** On normal release, block new operations, fence edge/backend serving, revoke mapping-bound sessions and restricted setup, cancel/fence pending verification/activation/retry jobs, retire routing/cache and certificate reference, then release reservation. Reconcile uncertain external actions durably. Certificate revocation when required by compromise/CA policy is distinct from retiring a no-longer-served certificate; no blanket revocation of unrelated/shared platform certificates. A release failure stays Releasing with reason and review; no forced release until safe. Release does not revoke legal DNS registration, alter customer's DNS zone automatically, terminate subscription or delete business data.

**DWL.R48.** After release, the same hostname may be independently claimed only through a new mapping ID, fresh control proof, route and TLS checks and full eligibility. Stale DNS pointing to the edge is not sufficient. Do not expose the previous owner's identity/brand or session. Never silently transfer a mapping to a new owner. Record history independently from active reservation.

**DWL.R49.** Replacement candidate is related to the existing primary, holds a unique reservation, and follows the same lifecycle through Ready; it serves no application traffic. First-time/resumed primary activation cannot coexist with another active owner mapping. Retrying a candidate does not affect a still eligible old primary. Candidate cancellation/expiry/failure leaves that old primary unchanged.

**DWL.R50.** At confirmed cutover, revalidate current entitlement, both mapping IDs/versions, candidate proof/routing/TLS, actor authority and approval where applicable. In one authoritative serialized transaction, fence former primary and mark it Releasing, promote candidate to Active primary, update owner slot/generation. Edge publication is reconciled durably with fail-closed barriers; old host cannot serve after cutover even if a cache lags. Failed pre-cutover checks leave the old primary unchanged; do not promise uninterrupted internet access during independent DNS/TLS faults. Do not redirect old domain to new domain automatically or share cookies. If post-cutover problem occurs, use canonical login and controlled requalification; never reopen Released or reverse a release into active by shortcut.

**DWL.R51.** Initial/candidate reservations have configured bounded lifetime; expiry does not pause indefinitely due to retries. Expire never-active reservations through release; notify authorized context without links. A retained formerly active Suspended mapping is not silently dropped by generic pending-reservation expiry. Cleanup deadline/budget is operational review, never permission to release unsafe resources.

**DWL.R52.** Organization Provider migration preserves mapping ID, owning Organization, brand profile, DNS registration and history; re-evaluate current service context, contract entitlement and control. Do not attach Organization's mapping to former/new Provider or change its business identity. Former Provider hostname no longer admits migrated Customer Account; new Provider hostname admits only currently eligible customers. Revalidate/fence affected sessions and context cache at the migration boundary; preserve independent valid sessions according to central security rules. Organization's own domain can remain active if all current checks pass. If Provider closure changes availability, canonical access remains subject to independent eligible account/commercial rules.

**DWL.R53.** A legal ownership or Professional Identity change alone does not transfer hostname mapping or prove new DNS control. Revalidate where control or authorized management changes; new entity needs release/new claim. Closure/disposal requires authorized lifecycle/retention governance, not automatic hard delete.

**DWL.R54.** All operations require current state and optimistic version or equivalent transactional protection, atomic uniqueness and exact authorization. Concurrent claim, activation, cutover, suspend, revoke, expiry, release and delayed callback races must fail closed; stale work cannot reactivate mapping. Duplicate jobs yield identical safe outcome, no double certificate charge or reservation. Preserve historical attempts without rewriting final outcomes.

**DWL.R55.** Related data: control proof evidence, certificate reference, edge generation, Brand Profile, active sessions, configuration versions, accepted entitlement evidence, operational attempts and Audit Trail remain separate authoritative records/references. Domain lifecycle does not replace their lifecycles. Proof/route/cert status and retry attempts are facts, not additional hidden states. Audit and Domain History remain separate under Group 13.

## 7. Operations and authority matrix

All operations use development-registered Resource–Action–Permission, explicit supported applicability, central authorization and the applicable Group 09 approval contract. No Cartesian-product permission generation, mandatory approval inferred from sensitivity, new category or unrestricted role. Logical resource candidates are Hostname Mapping, Domain Operational Policy, Platform Host Configuration and Brand Profile; names are conceptual, not final API/DB identifiers. Permission category, precise reviewer binding, delegation eligibility, record-level target and field disclosure are registered by Development under Groups 06–10. Default no delegation unless explicitly eligible; protective automation is a registered system actor, not a role escalation.

| Operation | Authorized Main Portal governance | Sub-Portal | Organization | Distributor/Shop |
|---|---|---|---|---|
| Platform hosts/reserved namespace/central policy | Explicit platform authority | No | No | No |
| View own mapping/status/diagnostics | Scoped platform inspection | Own only | Own only | No custom mapping |
| Request/issue challenge/verify/retry | No ordinary cross-entity request or proof issuance; inspect or perform explicitly registered protective operations only | Own only | Own only | No |
| Activate initial domain | System checks only; no force activation | Request only | Request only | No |
| Request/confirm replacement | No ordinary cross-entity replacement; protective suspension/release remains separately governed | Own only | Own only | No |
| Protective suspend | Explicit Main Portal authority with reason; system safety | Own authorized protective request, if registered | Own authorized protective request, if registered | No |
| Resume | Governed and requalified | Own request | Own request | No |
| Release | Explicit authorized governance with reason, applicable approval and confirmation | Own only | Own only | No |
| Manage brand profile | Own platform or expressly authorized governance; not arbitrary customer write | Own only | Own and eligible Shop presentation under explicit local authority | Only separately authorized identity/presentation operations in Organization context, no independent entitlement |
| View audit/history | Scoped authorized read | Own applicable records | Own applicable records | Eligible scoped identity history only |
| Register adapter/executable capability | Development registers; Main Portal configures supported connections/policies | No | No | No |

No provider customer-service relationship automatically grants access to Customer Domain management, credential evidence or brand-profile write. System requalification acts only under recorded policy, never as an impersonating user. Any emergency protective block preserves audit and existing central recovery, without a force-activate operation.

## 8. Logical data and implementation contracts (not physical schema)

**DWL.R56.** Use one authoritative exact-host registry with separate Platform Host and Customer-controlled Mapping types; globally check conflicts against both. Required logical fields: UUID v7 identity, owning Entity reference/type, canonical hostname, purpose/type, lifecycle, owner slot/candidate lineage, version/generation, proof verifier/expiry/evidence time, routing evidence/version, certificate reference/validity, effective-policy reference, independent suspension reasons, last/next checks, creation/activation/release times and structured non-secret reason. Physical representation follows current Backend Architecture Contract and actual canonical keys; use current canonical Entity references and do not assume table names.

**DWL.R57.** Define DB-enforced unique active and non-released hostname constraints plus owner-slot/cardinality invariants; race-safe application enforcement complements database constraints. Use one canonical identifier form, indexed lookup, transactional outbox or equivalent durable publication, deterministic context resolution and bounded reconciliation. No parallel tenant database, per-domain application deployment or separate auth engine required.

**DWL.R58.** Brand Profile has stable identity, exact authorized owner/applicability, versioned eligible presentation fields, asset references, and effective selection. Reuse central configuration version/publication mechanisms where applicable; draft/preview does not alter the public brand; published content immutable per version; deactivation/default fallback preserves history. Do not create a second authoritative identity or independent lifecycle without explicit contract. Brand publication uses registered central configuration version states and transitions (draft, valid published selection, withdrawal/fallback as supported); no separate ad hoc brand lifecycle. If the current central mechanism cannot meet those semantics, require its explicit lifecycle contract and Master §8.9 review before implementation. Cache version ties to actual effective profile and entitlement. Use central audit, storage, authorization and event services.

**DWL.R59.** Common operations expose safe status, instructions, request, reverify/retry, replace/confirm cutover, suspend/resume, release, brand draft/preview/publish/fallback and governance views. Use existing versioned API conventions and error disclosure contract. Do not define exact paths, database tables, permission IDs or new packages until current implementation contract design is approved. Sensitive fields are never returned to public branding/read APIs.

**DWL.R60.** Register separate capabilities for DNS verification, edge routing, certificate lifecycle and managed storage; qualified provider adapters may be replaced without changing business state semantics. No raw executable scripts, arbitrary outbound URLs, runtime creation of unsupported behavior or assumption that provider A supports provider B's DNS record types. Provider health is an operational signal, not automatic authority. Migration between adapters requires readiness, reconciliation and audit.

**DWL.R61.** Scale using indexed exact-host lookup, safe cache invalidation/version fences, bounded per-context job queues, fair scheduling, backpressure, limits on verification/issuance and reconciliation, and retry budgets. One provider outage or malformed request must not exhaust unrelated customers. Avoid per-host static application deployment, per-request full registry scans, wildcard trust and frontend hardcoded per-customer configuration. No unapproved customer billing units or subscription capacity follows from internal resource controls.

**DWL.R62.** Measure activation latency, DNS/TLS backlog, certificate expiry horizon, routing consistency, failure rates and resource usage. Qualification must cover declared representative load, concurrent reservations/cutover, provider outage, partial publication, restart/replay and cache staleness. Deployment scale targets and vendor SLA require a separately measured implementation plan; no unsupported throughput or availability guarantee is established.

**DWL.R63.** Audit successful/rejected sensitive operations and system actions under existing Audit and Domain History contracts; record actor/context, mapping/brand version, prior/new state, reason, correlation, timestamps and non-secret evidence. No DNS challenge plaintext, key, password, cookie, raw token or irrelevant customer data. Use Group 13 record classification, retention, holds and disposal; retain minimal released-host evidence and prevent restored backups from resurrecting released/compromised mappings or stale authority. Do not invent a domain-specific perpetual audit retention or erase legally required records.

**DWL.R64.** All instants use approved UTC storage/API, IST presentation, UUID v7 and current engineering/verification standards. External operations and callbacks are versioned, authenticated, bounded and reconciled. Developer environments may use controlled non-production DNS/TLS test fixtures; they must not be confused with real production public certificate qualification or create any new live domain record without authority.

## 9. Main Portal operational settings inventory

These values are the approved starting engineering defaults under P14; they are not guaranteed SLAs. Each setting uses Master §10 registration, type, scope, validation, version and audit. All settings below are Main Portal-only except the authorized per-entity choices shown separately. No setting overrides Stable Core, commercial terms or applicable Group 13 retention. Values must be validated against qualified provider capabilities. For timing fields without approved numeric range, positive bounded values and dependency validation are required; exact safe bounds are determined by Development and approved before activation, not arbitrarily editable without limits.

| Setting ID | Configuration | Approved initial value / constraint |
|---|---|---|
| DWL.C01 | Official canonical platform hostname | `cbmsys.in`; fixed approved product identity, read-only as product decision; actual canonical login routing qualified before release |
| DWL.C02 | Reserved hostnames/platform namespaces | Central exact/namespace registry; include all platform-owned names and infrastructure endpoints, cannot be claimed by external BYOD |
| DWL.C03 | Supported hostname types and entity applicability | External apex or exact subdomain; Sub-Portal/Organization only; development-controlled, read-only |
| DWL.C04 | Active custom hostname limit | 1 per eligible entity; fixed under this contract |
| DWL.C05 | Replacement candidate limit | 1 under P08; fixed, no serving or added entitlement |
| DWL.C06 | Global capability availability | Main Portal restriction by supported type; initial live enable only after qualification and eligible contract; no default plan grants |
| DWL.C07 | DNS TXT challenge validity | 24 hours; cannot exceed pending reservation deadline |
| DWL.C08 | Never-active reservation validity | 7 calendar days from reservation; retries do not reset deadline; expired claims released safely |
| DWL.C09 | Minimum manual check/reissue interval | 60 seconds per mapping and actor/owner budget; not OTP policy |
| DWL.C10 | Pending qualification polling | 5 minutes when eligible; stop at expiry/terminal/review; respect provider limits |
| DWL.C11 | Active routing/TLS health check interval | 15 minutes target; bounded worker backlog and alerting |
| DWL.C12 | Ambiguous DNS failure confirmation | 3 consecutive failed checks spanning at least 30 minutes; confirmed unsafe condition blocks immediately; outage must not be misclassified as success/loss |
| DWL.C13 | Fresh domain-control revalidation validity | 90 calendar days from last accepted fresh proof; initiate new challenge within last 14 days; reissue within 24h token window as needed, no deadline reset without new accepted proof; immediate requalification on material risk |
| DWL.C14 | Revalidation notice offsets | 14, 7 and 1 day before deadline, authorized recipients, no outbound URL/link |
| DWL.C15 | DNS resolver and routing target registry | Qualified public resolver/edge targets; strict public routing constraints, no arbitrary entity values |
| DWL.C16 | TLS/edge adapter and connections | Registered qualified capability; secret references protected; no provider selection assumed |
| DWL.C17 | TLS renewal timing | Adapter/issuer-recommended window with sufficient verified safety margin; no fixed certificate lifetime assumption; fail-closed at expiry |
| DWL.C18 | Renewal failure alerts / escalation | Immediate first actionable failure, bounded deduplication and escalation by remaining validity; notify before expiry; no links |
| DWL.C19 | Job/claim/retry/reconciliation budgets | Positive bounded per owner, host, provider and global concurrency/rate limits; values established from qualified provider quotas and load evidence before live use |
| DWL.C20 | Authorized branding asset types/limits and theme | Registered safe format/size/dimensions, contrast and fallback; exact limits established in File/Presentation contract before UI publication |
| DWL.C21 | Domain/brand history and proof retention | Group 13 class-specific policy, holds and replay-fence dependencies; no independent arbitrary purge |
| DWL.C22 | Operational health thresholds / monitoring | Qualified operational targets, failure alerts, queue/backpressure thresholds; no customer commercial quota |
| DWL.C23 | Managed subdomain/registrar capability | Not enabled; future extension requires separate explicit approval |

Entity settings: request one eligible hostname, request/reissue proof, authorized replacement, resume/release; choose eligible registered brand fields and assets. Entities do not configure verification/TLS/security bounds, DNS resolver, edge target, ownership proof rules, session domains, commercial eligibility or other entity mappings. Main Portal status/management UI must distinguish editable policy, protected read-only constraints, effective entitlement, registry operations and operational diagnostics. Suggested English menu: **Domain & White Label Management** → Platform Hosts; Custom Domains; Branding; DNS & Certificate Operations; Operational Policies; Audit & History. Menu is a suggested grouping, not final approved screen/API layout.

## 10. Executable acceptance scenarios

Each scenario requires real executed evidence at the appropriate layer; unit mocks alone cannot certify DNS/TLS, browser isolation or multi-worker races. Use separate authorized non-production fixtures and synthetic identities, no production credentials or unauthorized DNS changes. Existing Group 14 minimum backend line and frontend coverage gates remain unchanged; coverage alone is insufficient. The following matrix is a topic-specific minimum, not a substitute for applicable 16-point lifecycle, integration and error-disclosure checks.

| ID | Scenario | Required outcome | Rules |
|---|---|---|---|
| DWL.S01 | Provider requests eligible apex | One reservation; non-serving until proof/routing/TLS | R03,R19–26 |
| DWL.S02 | Organization requests exact subdomain | Own eligible reservation; no Provider privilege | R03,R06,R32 |
| DWL.S03 | Distributor requests direct or inherited hostname | Deny, no record/charge | R04,R16 |
| DWL.S04 | Shop requests hostname | Deny, no independent subscription | R04,R08,R16 |
| DWL.S05 | Unentitled owner or disabled global capability | Deny; no automatic free grant | R14–17 |
| DWL.S06 | User has entitlement but no Permission/Scope | Deny before mutation | R19,R33 |
| DWL.S07 | Provider tries customer domain write | Deny absent separate explicit current authorized governance; service relationship alone insufficient | §7,R03 |
| DWL.S08 | Same host claimed concurrently by two eligible owners | Exactly one non-released reservation, no disclosure to loser | R12,R54 |
| DWL.S09 | Case/terminal dot/IDNA-equivalent duplicate | Same canonical uniqueness result | R10–12 |
| DWL.S10 | URL/path/port/IP/wildcard/reserved/public suffix | Reject before reservation | R10–11 |
| DWL.S11 | Root and `www` submitted as two aliases | Reject second ordinary mapping; no implicit alias | R11,R13 |
| DWL.S12 | Managed subdomain or registrar purchase request | No unsupported capability enabled | R06,C23 |
| DWL.S13 | DNS points to edge, TXT absent/wrong | Remain non-serving; proof fails | R20–23 |
| DWL.S14 | Expired/consumed/old-generation TXT replay | Reject, no state bypass | R20,R30 |
| DWL.S15 | Valid TXT, invalid DNS route | Non-serving | R22–23 |
| DWL.S16 | DNS resolves private IP or dangling route | Reject safely without internal fetch | R22 |
| DWL.S17 | Valid ownership/route but invalid/expired cert | Non-serving; no force activation | R23–26 |
| DWL.S18 | Pending ACME challenge path requested | Only scoped challenge response; no business data | R24 |
| DWL.S19 | All checks pass and edge publication reconciled | Activate exactly one primary; correct brand | R26,R39 |
| DWL.S20 | Edge publishes partial/stale mapping | Fail closed; no mismatched customer response | R26,R30,R36 |
| DWL.S21 | Unknown/forged Host or X-Forwarded-Host | Generic rejection, no tenant fallback | R31,R36 |
| DWL.S22 | Customer A attempts login on Org B host | Reject without account enumeration | R32–33 |
| DWL.S23 | Eligible Customer of Provider A on Provider A host | Correct account entry and limited actual Scope | R32–33 |
| DWL.S24 | Customer outside Provider A service context | Deny, regardless of shared owner/role | R32 |
| DWL.S25 | Valid Organization user selects unauthorized Shop | Deny through central scope | R04,R33 |
| DWL.S26 | Session replay from different hostname | Reject even with valid cookie value | R35 |
| DWL.S27 | State-changing browser request missing CSRF | Reject; same-origin authorized valid flow succeeds | R34–35 |
| DWL.S28 | Native client supplies custom host to expand authority | No expanded access or device capacity | R38 |
| DWL.S29 | Host cache reused across two custom domains | No cross-entity branding, session or data leakage | R36,R39 |
| DWL.S30 | Domain-only entitlement | Active hostname; standard theme and own display name | R14–15,R40 |
| DWL.S31 | Branding-only entitlement | Eligible scoped branding; no domain activation | R14–16,R39–40 |
| DWL.S32 | Both entitlements active | Correct advanced brand on selected host | R39–41 |
| DWL.S33 | Branding expiry with active domain | Safe fallback, host remains eligible | R15,R40 |
| DWL.S34 | Domain entitlement ineffective under Group 11 | Custom host fenced; canonical eligible access retained | R15,R27,R37 |
| DWL.S35 | Uploaded executable SVG/HTML/script/external URL | Reject or safe sanitization as registered; no code execution | R40–41 |
| DWL.S36 | Invalid contrast/asset missing | Reject invalid publication or safe standard fallback | R40–41 |
| DWL.S37 | Provider/Organization branding tries legal impersonation | Reject; legal/issuer/sender responsibilities preserved | R42–43 |
| DWL.S38 | Activation notice includes URL/bare auto-link/QR | Reject; show management data only in authorized UI | R44 |
| DWL.S39 | DNS transient failure under threshold | No unsafe transfer; bounded check; fail if actual traffic unsafe | R27,C12 |
| DWL.S40 | Confirmed DNS control loss | Immediate fence; suspend; fresh verification needed | R27–28,R46 |
| DWL.S41 | Periodic proof deadline missed | Suspend/fence; no old proof replay; canonical fallback | R28,C13 |
| DWL.S42 | TLS renewal success/failure/expiry | Renew early; alert and bound retry; block invalid TLS | R29 |
| DWL.S43 | First claim reservation expires | Fence and release via cleanup; no indefinite unused reserve | R51 |
| DWL.S44 | Candidate prepared while old primary active | Candidate not serving; exactly one active | R49 |
| DWL.S45 | Candidate fails/cancelled/expired | Old eligible primary unchanged; candidate cleaned | R49,R51 |
| DWL.S46 | Concurrent cutover and protective suspension | Current safety restriction wins; no dual active or stale session | R50,R54 |
| DWL.S47 | Successful cutover with delayed edge cache | Old host fenced, new active after safety barrier, no credential redirect | R26,R50 |
| DWL.S48 | Cutover fails before atomic update | Old eligible primary unchanged | R50 |
| DWL.S49 | Release external cleanup uncertain | Releasing, no reclaim, no serving; reconcile safely | R47 |
| DWL.S50 | Released host claimed by different entity | New ID and fresh proof/TLS; prior brand/session/history not reused | R48 |
| DWL.S51 | Delayed callback after release | Ignore/fence stale generation; no resurrection | R30,R54 |
| DWL.S52 | Two independent suspension reasons; one cleared | Remain blocked; resume only after all causes and new proof | R46 |
| DWL.S53 | Organization migrates Provider A→B | Retain Organization mapping; old Provider entry denied, new eligible entry allowed | R52 |
| DWL.S54 | Provider closure / customer own domain survives | Current entitlement/control revalidated; no ownership transfer | R52–53 |
| DWL.S55 | Customer account suspended while domain remains active | Account denied, other eligible accounts unaffected | R33,R46 |
| DWL.S56 | Brand configuration edited by sibling entity | Deny, no sibling cache or asset exposure | R17,R39–41 |
| DWL.S57 | Shop-specific branding under Organization | Only approved presentation, no custom login/independent subscription | R04,R16,P11 |
| DWL.S58 | Main Portal locked setting overridden locally | Reject; version/history/audit correct | R17–18 |
| DWL.S59 | Concurrent verification worker retry / provider rate-limit | Bounded idempotent attempts; no duplicate activation/charge | R30,R54,R61 |
| DWL.S60 | Worker crash after provider request, before completion | Durable reconciliation; unknown not success or blind retry | R26,R30,R60 |
| DWL.S61 | High-volume concurrent hosts and one noisy owner | Indexed correct lookup, fair bounded processing; declared load qualified | R61–62 |
| DWL.S62 | Provider adapter swap / partial readiness | Preserve registry semantics; no unsafe route publication | R60 |
| DWL.S63 | Audit/diagnostic inspection | Correct scoped history, no secret or cross-context payload | R63 |
| DWL.S64 | Restore older registry after release/security revocation | Reconcile latest fences; no automatic resurrection | R63 |
| DWL.S65 | Existing canonical login, OTP/MFA, session and recovery | Existing contracts pass unchanged; no URL or custom-host dependency | R05,R33–38,R44 |
| DWL.S66 | Every invalid lifecycle transition and unauthorized operation | Reject, preserve valid state/history; all allowed edges tested including races | §6,R54 |

**Rule-specific acceptance allocation.** The 66 existing numbered scenarios retain their original outcomes and local rule references. The reference column uses this supplement's R identifiers, section numbers, C setting identifiers and P presentation identifiers. Apply all referenced requirements in full, including applicable operation and lifecycle matrix cells; the following 11 existing rules have no direct R identifier in the numbered scenario table and require these derived checks. These checks do not create new numbered approvals or modify business semantics.

| Existing rule | Required verification at authorized delivery |
|---|---|
| DWL.R01 | Review registry, ingress/context and brand resolution contracts across eligible entities; no second resolver, new entity type or independent business module. |
| DWL.R02 | Verify platform namespace and protected governance remain with authorized Main Portal actors; reject unauthorized reserved-host or peer-entity operation. |
| DWL.R07 | Independently vary ownership, professional/legal identity, DNS proof and brand; none automatically changes access, entitlement or other identity. |
| DWL.R09 | Verify immutable mapping UUID v7, exact owner/type/purpose and normalized hostname; reject unsupported types and unauthorized platform registry writes. |
| DWL.R45 | Exercise every canonical transition, actor/time/generation/reason/policy/audit boundary, immediate serving fence, and terminal/releasing prohibition. |
| DWL.R55 | Verify proof, certificate, edge generation, brand, session, entitlement, operation evidence, domain history and audit retain independent authority and lifecycle. |
| DWL.R56 | Review logical registry fields and conflicts across platform/customer mapping types; verify exact current context, immutable identity and canonical references without imposing physical schema. |
| DWL.R57 | Execute real independent PostgreSQL races for hostname reservation, owner slot/candidate cardinality and generation-safe durable publication; verify constraints and bounded reconciliation. |
| DWL.R58 | Verify independent Brand Profile identity/applicability and immutable published selection; preview cannot change public brand; fallback and cache version preserve history and entitlement. |
| DWL.R59 | Exercise all registered domain and branding operation families with exact authority, safe status/error projections and no public disclosure of sensitive configuration. |
| DWL.R64 | Verify UTC/API/IST and UUID conventions, bounded authenticated external operations and callbacks; separate non-production DNS/TLS fixture evidence from live qualification. |

Apply the existing Foundation Requirement Map and Roadmap, including GF-01B, GF-03A, GF-07A/07E, GF-09A–D, GF-10B/C and GF-11A/B as applicable. All actual test/evidence and runtime/provider qualifications remain separate.

## 11. Documentation and acceptance boundary

This approved supplement specializes Master §6.6. Maintain the Master first and reconcile narrow references in affected Groups and development requirements whenever an explicitly approved change occurs. Use the current normative corpus and the authorized Greenfield Roadmap as the implementation authority. No unresolved choices belong in normative text. Existing Group 14 documentation/implementation gates, source-linked agent contracts and coverage rules remain in force. Acceptance of this concept does not establish runtime readiness, pricing, DNS ownership, certificate issuance, code coverage or production release. Implementation sequencing follows the [Greenfield Roadmap](../../Development/Architecture/CBMS-Greenfield-Development-Roadmap.md), especially 07A and 09A–D, with integrated migration and final acceptance in GF-10–11. No stage or task starts automatically.

## Support-specific White Label integration

Apply [Group 15](../Group-15/15-Support-Service-Desk-and-Ticket-Management.md) for customer-facing support identity, independent internal assistance and restricted complaint/security review. DWL.R05/R37/R39 continue to govern independently known canonical entry and actual host presentation; normal indirect-customer support never advertises or redirects to canonical platform entry or another brand. Organization-host application branding remains independent of current provider support identity. Use only authorized provider sender/route and truthful purpose-bound communication mandate, subject to DWL.R42–R44. No automatic cross-brand fallback, new hostname, native branding or legal impersonation. Qualify actual provider-branded continuity contacts and support projections at applicable roadmap packages; fence former provider context, queued work and sender eligibility at migration. Group 15 is the SSOT for support-specific rules; existing DWL requirement IDs and gates remain binding.

## Session management integration

Session UI, history, revocation, security messages and reports follow Group 04 exact account, host and mapping-generation binding, eligible brand/sender and current provider relationship fencing. No upstream or other-provider identity leakage, cross-host replay, automatic session transfer or unauthorized brand fallback. Independently available canonical entry and truthful legal attribution remain governed by this specification. See [Group 04 — Central Session and Token Management](../Groups-01-14/04-Authentication-and-Security.md#8-decision-0408--central-session-and-token-management-0408-a).

## Cross-domain identity and continuity verification

| Operation boundary | Required proof and projection |
|---|---|
| Host entry and login | Exact trusted host/mapping generation, account context and current eligibility; no host-derived grant or cross-host session replay. |
| Session security activity | Group 04 exact own/administrative scope; safe client metadata and eligible brand/sender; no peer-provider or internal identity leakage. |
| Customer support and independent review | Group 15 current primary provider interface, separate IAR/mandate and truthful attribution; no provider selection or ordinary indirect-customer canonical support redirect. |
| Outbound communication | Group 12 exact purpose, recipient, current sender, route, consent and qualified external registration; no cross-brand fallback or URL. |
| Provider/host cutover | Fence former live authority, stale host/session/token/worker/sender; preserve independent eligible account, ticket, SLA and mandatory history; no automatic new grant. |
| Continuity or failure | Independently qualified eligible branded contact, truthful required legal disclosure and safe non-serving result if none; no false identity or automatic alternate host. |

Apply all DWL, SES and SUP requirements together, including API, SSR, cache, search/count, errors, report/export, native and worker paths. Verify actual provider/host/brand authority and independent legal obligations; a logical matrix is not DNS/TLS or runtime qualification.

## Communication provider configuration boundary

Apply [Group 12 §8](../Groups-01-14/12-Notification-and-Communication-Architecture.md#8-decision-1207--provider-management-routing-and-failover) CPR independent configuration lifecycle and qualification for every eligible provider, connection, sender, external registration and route. Shared connection does not confer sender identity or customer authority. Current brand, lawful rights and exact route generation must be verified; migration and revocation fence stale dispatch without rewriting actual evidence. First installation canonical ingress follows Group 04 §11 and is not a public wizard or cross-brand support path.

Apply [Master §15.4](CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#154-authorized-user-provisioning-no-invitation-model) and [§15.15 SPI.R013](CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1515-sub-portal-initialization-and-operational-configuration-governance-approved) to every host and client: no public registration or self-provisioning; eligible normal login and restricted existing-account proof remain distinct. Optional hostname qualification is not a Sub-Portal creation prerequisite. Revalidate exact host eligibility under [§13.11](CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1311-sub-portal-independent-operational-lifecycle-approved) without Customer lifecycle cascade.

Apply [Master §15.16 OIP.R016–R018](CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1516-organization-initialization-and-operational-configuration-governance-approved) to Organization first login, optional domain/branding, current Provider migration and independent Customer context. Preserve exact host eligibility, separate entitlement and actual Support identity; no mandatory custom host or public registration.

Apply [Master §15.17 BUI.R020–R021](CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1517-business-unit-initialization-and-operational-configuration-governance-approved) to exact unit entry and approved Shop presentation; neither unit has an independent hostname or account context. Existing DWL remains authoritative.
