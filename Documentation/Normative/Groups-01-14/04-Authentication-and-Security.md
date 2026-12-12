# CBMS — Group 04: Authentication and Security

**Status:** Current normative authentication and security specification. Apply with the authoritative Master and all applicable verification requirements.

**Authoritative reference:** [Master §15.11](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1511-final-group-04-authentication-credential-otp-mfa-client-and-session-baseline) — Central OTP, password, login, MFA, client, session and credential-setup requirements.


**Approved initial administrative authority cross-impact.** Apply [Master §15.13](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1513-initial-administrative-authority-default-administrative-roles-and-business-entity-provisioning-governance-approved) to the protected installation and all applicable session/security operations. The single protected Super Administrator has supreme authority after successful installation; authentication, proof, valid account/session/client/host, secure console recovery, non-disclosure of secrets and emergency safety controls remain independent. Ordinary actors cannot change the protected role or assignment. No new public bootstrap path.

## 1. Decision 04.01 — Delivered OTP

Use central delivered-OTP governance under Master §15.11.1. Bind each cryptographically generated, single-use OTP to the exact User Account and registered purpose. OTP is six digits; default validity is five minutes; minimum resend interval is 60 seconds; up to three resends after initial issuance; five wrong attempts per issued OTP. Resend and verification-attempt counters are independent. Five incorrect attempts invalidate that issued OTP; a permitted replacement invalidates the preceding OTP. The final permissible resend remains usable within its validity and attempt limits. The one-hour block applies when the resend allowance is exhausted and another OTP is required, not merely when the last permitted resend is issued. New requests, setup replacement or channel switching cannot bypass counters or blocking. Enforce expiry, attempts and resend controls on the backend. OTP is not a permanent credential and does not replace an independent required MFA challenge.

| Parameter | Approved default or bound (Master §15.11.1) |
|---|---|
| OTP length | 6 digits |
| Validity | Default 5 minutes |
| Resend gap | Minimum 60 seconds |
| Resends | Maximum 3 after initial issuance |
| Wrong attempts | 5 per issued OTP |
| Exhaustion block | 1 hour when another OTP is required after resend allowance exhaustion |

## 2. Decision 04.02 — Password Policy

- Hierarchically configurable password policy under Master §15.11.2 (ordinary minimum floor and separately locked protected Owner minimum); default maximum and client support as defined there. Never truncate passwords.
- Uppercase, lowercase, numeric and special-character composition requirements are independently configurable; default is no mandatory composition requirement.
- Allowed password characters are ASCII non-space characters.
- Mandatory common/breached-password validation during creation, change and reset; HIBP Pwned Passwords is the approved primary breached-password mechanism, with a trusted, verified, sufficiently fresh local dataset fallback (Master §15.11.2). If neither trusted mechanism is available, fail closed for credential creation/change/reset; provider unavailability alone must not block ordinary authentication with an existing valid credential. Apply current mandatory password policy through the restricted credential-update process when necessary; no recovery of plaintext password properties from hashes.
- Password history configurable from 5 to 10 (default 5). Password expiry disabled.
- Enforce applicable policy server-side. Credential policy does not alter account identity, state or permissions.

## 3. Decision 04.03 — Login Credentials

Approved Option C: User Code + an enabled login identifier (Email, Username or Mobile) + Password, followed by applicable MFA.

- User Code is required for each new authentication; first login requires manual entry. Remembering the code on a client is consent-based, not a substitute for authentication.
- Initial setup and credential changes use the applicable restricted setup flow and session; authentication is not established merely by entering an identifier or temporary proof.
- The enabled login identifier is governed by 04.04. Independent account context and state restrictions apply.

## 4. Decision 04.04 — Login identifiers

- Email is mandatory and verified. Mobile and Username are optional. Default enablement: Email on, Mobile and Username off.
- Apply approved entity/setting-specific configuration and overrides. Email/Mobile verification uses delivered OTP; email links are not the approved credential verification mechanism.
- Username length 3–60 characters; ASCII letters, digits, period, underscore and hyphen; compare case-insensitively and apply the Main Portal Reserved Username Registry. Email comparison is case-insensitive. Changes to identifiers require secure authenticated procedures; every account must retain at least one usable enabled identifier (Master §15.11.3). Enforce applicable uniqueness/context constraints.
- Mobile is optional; the India-only identifier convention is 10 digits. Do not turn the optional identifier into a compulsory account requirement.
- Account contexts and separate contact identifiers remain governed by Group 03.

## 5. Decision 04.05 — Initial credential establishment

- Supported initial proof modes: Temporary Password, delivered OTP, or Both Required. Resolve the approved starting ordinary-account mode and explicit protected installation selection under Master §15.11.4; no fallback from an invalid effective policy. In Both Required, both independent proofs must be validated.
- Initial Temporary Password delivery is email-only; OTP is delivered using the approved configured channel. No email-link credential establishment.
- Temporary proofs expire. Apply the independent Temporary Password and restricted Setup Session validity settings, defaults, bounds, applicability and deadline protection under Master §15.11.4. Setup is confined to a valid restricted session and exact target account/context; no expired proof reuse or revival.
- Authorized replacement of initial setup atomically revokes preceding proofs and associated setup sessions without resetting Central OTP counters or blocking. Do not allow concurrent valid initial setups or a revoked proof to be reused. OTP verification consumes the OTP; password validation/storage failure may be retried within the valid restricted session without reusing that OTP. Successful password establishment atomically invalidates related temporary credentials and setup sessions. Ordinary configuration changes are prospective except required security revocation; mandatory current password and Stable Core security controls still apply (Master §15.11.4).
- Establish the permanent password through the approved setup process; apply Group 04 password policy and applicable MFA enrollment.
- Administrative recovery of an existing account is independently governed by Group 05; do not apply the initial email-only rule to an independently approved administrative recovery channel by implication.

## 6. Decision 04.06 — MFA governance

- Standard TOTP; ordinary policy modes and default under Master §15.11.5. The protected Super Administrator has locked Mandatory MFA under that clause. Voluntary enrollment for eligible ordinary accounts remains permitted; a mandatory applicable policy takes precedence.
- MFA is bound to the User Account, with restricted enrollment and challenge flows.
- Once voluntary MFA is enabled, the account must satisfy its MFA challenge at every new authentication. Do not bypass it merely because the current policy is optional.
- Delivered OTP is separate from TOTP MFA. Under Master §15.11.5, TOTP uses six digits and a standard 30-second time-step; apply the Main Portal-only attempt/window parameters, account-wide counter, reset, concurrency and no-bypass rules under Master §15.11.5. Enrollment requires applicable password proof and new-authenticator verification; ordinary replacement requires password, existing MFA and replacement verification. Optional disablement requires password and existing MFA; Mandatory MFA cannot be self-disabled. Changing Mandatory to Optional does not remove an enrolled authenticator. Authenticator loss follows Group 05 and Master §15.12.6; neither setup nor recovery bypasses required enrollment/challenge or creates normal access prematurely.

## 7. Decision 04.07 — Clients and devices

| Client | Approved governance |
|---|---|
| Web Portal | No device activation requirement |
| Desktop | Tenant-bound activation using expiring single-use activation secret; successful activation only consumes capacity; multiple users may use one activated desktop |
| Mobile | One active mobile application instance per User Account; replacement is atomic |

Device activation is not user authentication, account authority or a session. Failed activation attempts do not consume capacity. Enforce tenant context, current activation eligibility and independent user authentication. Desktop activation and mobile replacement must be concurrency-safe; do not allow the previous mobile instance to remain independently active after replacement.

## 8. Decision 04.08 — Central Session and Token Management (04.08-A)

### 8.1 Architecture and availability

**SES.R001.** One central Session and Token Management service owns normal sessions, authentication secrets and revocation across Main Portal, Provider and Customer accounts and Web/Desktop/Mobile clients. Every eligible User Account, including Organization, Distributor and Shop-associated users, has core self-service session management without paid add-on or separate account context. Device activation, account state, session, token family, restricted purpose and business operation authority remain independent.

**SES.R002.** An authenticated session binds exactly one exclusive User Account/Account Context, applicable Organization, client and activated instance where required; Web additionally binds exact trusted host/mapping generation. A natural person with separate accounts has separate sessions. No ownership, service relationship, client, host, support assignment or UI-selected unit grants session authority.

### 8.2 Session identity and records

**SES.R003.** Use immutable logical UUID v7 record ID, independent cryptographically random authentication secret of at least 128 bits of entropy, exact account/context, client/device and host generation, authentication time and proof assurance, last meaningful activity, effective policy/version, idle/absolute deadlines, state, terminal time/reason, token family and revocation/security generation. UUID, user code or reference is not a bearer credential. Use server UTC instants/TIMESTAMPTZ, ISO 8601 UTC API and IST presentation; no raw secrets in records exposed to users.

**SES.R004.** Store only necessary protected session credential/verifier material; maintain independently governed security activity, session history and audit. Distinguish current Session ID from opaque cookie/token material; rotate secret without creating a second logical session when required, and invalidate replaced secrets. Full new authentication after terminal state creates a new session.

### 8.3 Lifecycle and atomicity

**SES.R005.** Normal authenticated session starts Active only after successful required authentication, account/context/client eligibility and atomic limit check. Active transitions only to Logged Out (ordinary current logout or explicit voluntary logout-all of own account), Revoked (selected/other-session remote termination, security/administrative action), or Expired (idle/absolute expiry). All three terminal states final; never restore by refresh, policy relaxation, account restoration or retry. Record reason separately; no extra state for limit, token replay, MFA or device activation.

**SES.R006.** Effective expiry occurs at or after earliest applicable deadline regardless of scheduler/materialized row state. Serialize competing logout, revoke, refresh, expiry and creation against exact account/session generation and authoritative time; record one terminal outcome, never overwrite it with later action. Idempotent repeated termination returns safe current outcome for authorized actor. Reject stale writes after effective cutoff; operations committed before cutoff remain valid. No apparent success while actual effect unknown.

### 8.4 Self-service management

**SES.R007.** Provide English My Account → Security → Sessions & Devices and Security Activity on each supported client. Eligible authenticated user may view own active sessions/current marker, permitted history, sign out current, terminate one or selected other sessions, sign out all others, sign out all including current, and report suspicious session. Exact current marker derives server-side. Self-service logout and security reduction are intrinsic account security operations, not ordinary business roles or purchased permissions. Normal access remains subject to account eligibility; no new general session for restricted accounts.

**SES.R008.** Current logout is always available to the current session holder, without extra proof, including restricted flow abandonment. Remote own-session revocation, selected/other/all and suspicious-session revocation require fresh account-bound proof at least one approved authentication factor within five minutes, and stronger/full authentication where applicable policy requires. Require explicit target/confirmation, no proof bypass; consume purpose-bound proof for authorized operation, do not extend absolute session lifetime. Logout-all must include current session, all normal sessions in exact account, tokens and applicable outstanding authentication-admission proofs; record voluntary logout-all as Logged Out for affected Active normal sessions and preserve any already-terminal outcomes; selected/other-session revocation uses Revoked. Do not revoke unrelated restricted recovery/setup or independent Desktop activation by inference. Apply separate credential recovery rules to those purposes.

**SES.R009.** Reporting suspicious session offers safe revocation and approved account-security/recovery or branded Support route, without automatically resetting password/MFA, blocking account or creating broader authority. No login impersonation, retrieval of secret or switching into another user's session.

### 8.5 Administrative jurisdiction

**SES.R010.** Administrative view, history, revoke single/selected/all, bulk, statistics and policy operations require separately registered permissions, exact target account/session, current actor/context, full affected scope, clearance, applicable deny/delegation/approval and stronger fresh authentication where required. Admin revoke/configuration requires fresh password and applicable MFA proof within five minutes; actual operation must revalidate current authority and proof at execution. Do not impose universal additional approval floor. Administration is not recovery, business access or positive grant.

**SES.R011.** Main Portal may administer its own eligible users and only specifically authorized cross-context security governance; Sub-Portal may administer eligible users in its own Provider context, never customer sessions by provider relationship alone. Organization administrators may manage eligible exact Organization customer accounts with sufficient affected scope. Designated account protection, administrative recovery exclusivity and lockout prevention remain independent. No ordinary administrator may revoke protected Main Portal Owner sessions; Owner manages own sessions, and separately authorized VPS console emergency revocation is limited to existing protected owner/session and records actual console source, reason and outcome without exposing secrets or altering owner identity or recovery authority.

**SES.R012.** Distributor/Shop authorized administrator may view only permitted session data and revoke a session only if explicit scope covers the entire possible effect of that session. For account-wide sessions require authority over the entire affected account, including all applicable business unit associations/scope, not just a matching unit. A user associated with one unit is not necessarily limited to that unit. A unit-restricted session is eligible only if an independently authorized existing server-enforced restriction genuinely limits every affected operation to that unit; no new unit-session mode is introduced here. UI-selected unit or last activity is never proof. Otherwise deny and refer to eligible Organization authority; no global effect from partial scope. No new account tier or designated administrator.

### 8.6 Concurrent limits

**SES.R013.** Default maximum simultaneously effective Active normal sessions per exact account: Web 3, Desktop 2, Mobile 1, overall 6. Independently evaluate both per-client and overall caps; Mobile one active instance and default one normal mobile session are distinct. Session limits do not determine Desktop activation entitlement/capacity or commercial user counts. Restricted-purpose records do not consume normal slots; enforce independent bounded admission and proof attempt limits.

**SES.R014.** Main Portal governs configurable positive limits and compatible locked bounds; lower limits may apply. At limit, no arbitrary eviction, no normal session/token issuance until capacity available. Only after full required login proof and current account eligibility may a short-lived, purpose-bound restricted admission flow show minimal own-session list and allow explicitly selected revocation; maximum five minutes, cannot use business APIs, no second account or host transfer. Revalidate all eligibility/proof, expiry and caps atomically when issuing normal session; cancellation/expiry consumes no normal slot. Concurrent login or Mobile replacement cannot exceed caps; failed replacement preserves old eligible activation/session unless explicitly separately revoked. No silent old session eviction.

**SES.R015.** Reducing limits blocks new admissions while over limit; authorized explicit reduction selects sessions and preserves actual evidence. Existing sessions remain subject to all independent validity/security constraints. No forced arbitrary eviction. Full new login and refresh must not reserve stale capacity; expired sessions excluded using actual effective deadlines.

### 8.7 Timeout and reauthentication

**SES.R016.** Default idle 30 minutes, absolute 12 hours, access token validity 15 minutes where applicable. Effective policy independently enforces each stricter compatible bound on backend. Idle reset only after valid registered meaningful user-initiated operation or explicit Continue Session before expiry; never automatic polling, background sync, token refresh, websocket heartbeat, automatic navigation or client-supplied activity flag. Absolute deadline fixed for logical session; step-up proof/continue/refresh does not extend it. Full fresh authentication creates a new session under current limits.

**SES.R017.** Warn five minutes before earliest applicable expiry when feasible (if effective duration shorter, warn within remaining time without extending it). Distinguish idle warning with explicit continue action from absolute warning requiring new authentication. Persistent Remember Me disabled by default; remembering User Code per existing consent rule is separate. No persistent credential can bypass approved authentication, expiry or limits. Reauthentication proof is exact account, session or restricted purpose, operation, host/client and time bound; no reusable cross-purpose proof.

**SES.R018.** Main Portal sets security defaults, locked guardrails and explicit per-entity/per-setting override eligibility under existing policy governance; local settings may only tighten compatible effective limits. Apply min of applicable upper bounds, no privilege from policy inheritance. Apply stricter current policy to existing sessions before next request, no extension of established absolute deadline or revival of expired session on relaxation. Reject impossible policies/administrative lockout; preserve security history and audit.

### 8.8 Tokens, devices and revocation

**SES.R019.** Web uses secure host-only HttpOnly cookies, Secure over HTTPS, SameSite Lax or Strict as qualified, CSRF protection, regeneration on authentication/security boundary changes, no URL/local-storage auth secrets or cross-host cookie reuse. Native clients use secure transport and qualified OS-protected storage, short-lived access tokens and rotating refresh tokens with server-protected verifier/family binding. No plaintext bearer logging; no automatic new OAuth/federation architecture.

**SES.R020.** Refresh only while exact session, current account/context, host/device, security generation, idle/absolute and token validity allow. Atomic single-use rotation; client single-flight refresh, no grace accepting replayed old credential; concurrent duplicate presentation must not mint two valid successors. Reuse revokes affected session and token family; legitimate lost-response/duplicate case fails safely and may require new authentication. No old credential resurrection. Access token lifetime never exceeds remaining session bounds. All request paths, workers and long-lived connections enforce current revocation and authorization; no reliance on token expiry alone, stale caches or arbitrary positive TTL. Recheck at security-sensitive commit boundary; stop/revalidate streams/subscriptions, reject subsequent access after effective revocation.

**SES.R021.** Password change/reset/recovery invalidates applicable old sessions/tokens and proofs under Group 04/05; authenticator changes invalidate applicable sessions; mandatory MFA change revalidates current assurance and blocks noncompliant normal access. Account suspension/deactivation/termination revokes applicable normal sessions; Locked blocks normal access under current lock/security policy while preserving only explicitly eligible recovery; no revival of revoked session. Mobile replacement revokes old instance sessions atomically; Desktop activation revocation invalidates corresponding sessions of all users of that activation. Ordinary logout or account revocation does not revoke independent Tenant Desktop Activation. Preserve Group 05 recovery consequences for user-bound devices.

**SES.R022.** Role, permission, Direct Deny, scope and association changes apply immediately at subsequent authorization decisions; no blanket logout merely because role/scope changes unless actual session eligibility lost. Ownership changes do not automatically affect sessions. Entitlement, entity lifecycle, host suspension/release/replacement and provider migration apply their exact current boundaries; deny stale host/provider/context and revalidate all affected sessions, without universal logout or foreign tenant effect. Offline device cannot access server with revoked session; local data not automatically erased.

### 8.9 Restricted authentication and support

**SES.R023.** Setup, MFA enrollment/challenge, credential recovery and admission-limit flows are distinct short-lived restricted purposes using existing central mechanisms; exact account/context and proof binding, independent expiry/revocation, no normal business operations, no conversion of a restricted credential into general authority. Completion invalidates restricted proof/session and requires approved normal authentication/issuance. Group 15 restricted pre-login intake is not a normal session or recovery proof. Support case/mandate grants no session management or impersonation authority.

### 8.10 Permissions and exact record binding

**SES.R024.** Register Session Record-binding Family independently under Group 08, in addition to Mapping and Support. Resolve server-owned exact account and session (and parent/child token, client/device, history record where applicable); view/termination of existing session uses exact binding; creation has no existing session target; collection/bulk resolves each eligible target and filters before count, search/export or mutation. No new record-specific positive grant or generic expansion of other families. Self-service identity exact equality; administrative permission, scope, applicable Direct Deny and approval remain independent. Default nondelegatable until explicitly eligible.

**SES.R025.** Use registered logical operation matrix below; Normal/Sensitive are permission categories, not data classification. Intrinsic self-service security operations are not assignable administrative permissions and cannot be removed by ordinary role configuration; apply current exact authentication, purpose and data protections. All other administrative actions require explicit eligible grants and current authority; no implied authority from labels or account designation.

### 8.11 Bulk revocation and protected operations

**SES.R026.** Bulk revocation uses authorized bounded explicit target selection/snapshot and preview limited to eligible accounts/sessions, reason, confirmation and fresh proof. Revalidate each actual target and affected scope before execution; never expand selection dynamically or expose ineligible counts/identities. Protected Owner excluded from ordinary bulk operation; no override through queue or system actor. No automatic account suspension, device activation revocation or password reset.

**SES.R027.** Per-target atomic idempotency, generation fencing, concurrency, bounded batches and actual outcomes (revoked, already terminal, denied/ineligible, failed/uncertain). Proof and applicable configured approval valid at execution; if queued processing cannot finish within valid authority/proof, stop remaining work and require fresh authorized continuation. No blind retry or full-success claim for partial/unknown results. Preserve security history and audit. Console emergency revocation requires qualified noninteractive or interactive authorized VPS console entry, exact protected owner target and no reusable secret or web/API equivalent; preserve independent recovery path.

### 8.12 Security history, privacy and communications

**SES.R028.** Separate login/security activity, session lifecycle history and comprehensive Audit Trail with purpose-specific retention/holds/disposal under Group 13. Record actual actor or system/console source, exact target/context, operation, reason, timestamp and outcome, non-secret evidence; include failed/rejected security actions where required. User-facing fields: client and safe browser/OS/device label, sign-in/last meaningful activity/end time, eligible termination reason, privacy-safe IP representation and optional clearly approximate location only if qualified. No compulsory GPS, continuous tracking or invasive fingerprinting; IP/user-agent signals alone are not identity or proof of compromise.

**SES.R029.** Register Group 12 events for new successful login, previously unrecognized client (qualified signal, not confirmed compromise), remote/administrator revocation, all-session revocation and token replay, plus existing password/MFA events. Default enabled for successful login, previously unrecognized client, remote revocation, administrative revocation, all-session revocation and high-priority token replay; ordinary idle expiry normally no notification. Deduplicate, use actual committed outcome, eligible verified recipients, registered policy/consent/protected-purpose contract and qualified brand/sender. No unapproved mandatory delivery purpose, duplicate engine, secret, URL or cross-brand fallback; notification failure does not undo security revocation. No actual login success or send inferred from attempt.

### 8.13 White Label and migration

**SES.R030.** Use eligible current host/brand and exact context for session UI, errors, history, notifications and exports. Indirect customers do not see internal Main Portal, other providers, technical hostnames, provider IDs or upstream actor details through ordinary workflows; truthful legally required disclosures remain. Organization custom-host presentation remains independent of provider support identity. Do not redirect ordinary indirect-customer support to canonical platform; independently available canonical entry remains governed by DWL. No cross-host replay, transfer or unauthorized fallback.

**SES.R031.** At provider migration/host generation cutover, fence former provider-bound access, sender/cache/job/connection and affected host sessions; preserve independent eligible customer accounts and exact session history. Revalidate current eligibility before any subsequent use, no automatic access to another provider or session resurrection. Closure/offboarding preserves mandatory records while blocking ineligible live access.

### 8.14 Verification standard and delivery

**SES.R032.** Use OWASP ASVS 5.0 Level 2 as minimum application security verification baseline; identify applicable additional Level 3 controls for sensitive authentication/administration by documented risk and feasibility, no weakening of stronger CBMS rules. Map all applicable ASVS controls to exact tests/evidence and justify genuine non-applicability; unresolved mandatory requirement blocks acceptance. NIST SP 800-63B-4 session guidance and RFC 9700 refresh rotation/replay principles are engineering references, not a claim of AAL2 or OAuth adoption/certification. Full reauthentication is new normal admission under CBMS absolute bounds, not ordinary extension.

**SES.R033.** Apply all sixteen lifecycle checks, original Foundation gates, BA/ED/CS/DWL and SUP requirements, real PostgreSQL integrity/concurrency, actual browser and qualified native clients, server-side enforcement on alternate paths and independent backend line ≥90%, frontend lines/statements/functions/branches each ≥90%. Map each SES requirement and scenario to actual registered operation/test/evidence at G0 and relevant package. No implementation or runtime certification by this specification.

### 8.15 Authoritative normal-session lifecycle

Initial: Active. Four states, three non-self transitions, three terminal states.

| Current state | Allowed destinations |
|---|---|
| Active | Logged Out, Revoked, Expired |
| Logged Out | None |
| Revoked | None |
| Expired | None |

### 8.16 Operation and authority matrix

| Operation | Authority / permission category | Applicability | Mandatory guard |
|---|---|---|---|
| Authenticate/create normal session | Intrinsic authenticated admission | No existing target | Full required proof; current eligibility and atomic caps |
| View own active/current/history | Intrinsic own-account security | All eligible history; active list effective Active only | Exact own account; safe field projection |
| Logout current | Intrinsic current holder | Active; idempotent terminal result | No extra proof; invalidate exact session/token |
| Revoke own one/selected/others/all | Intrinsic own-account security | Effective Active; terminal no-op | Fresh proof, exact explicit selection; all includes current |
| Report suspicious session | Intrinsic own-account security | Eligible own record | Fresh proof for revocation, optional authorized support/recovery |
| View other user's sessions/statistics | Sensitive | All eligible; active count effective Active | Explicit permission/scope/record/clearance; filter before counts |
| Revoke other session/selected/all | Sensitive | Effective Active only | Fresh proof, complete affected scope, reason, approval if configured |
| Bulk revoke | Sensitive | Effective Active only | Bounded snapshot, per-target gates/outcomes, protected exclusion |
| View other security history/export | Sensitive | Eligible retained history | Independent classification and export authority |
| View effective session policy | Normal | Current eligible context | No hidden private policy disclosure |
| Configure session policy | Sensitive | Common configuration lifecycle | Exact override eligibility, fresh proof, lockout protection |
| Refresh/token rotation | Registered internal auth operation | Effective Active only | Exact family, one-use rotation, deadline, replay fence |
| Expire/invalidate security event | Registered system purpose | Active only | Actual authoritative trigger and exact affected target |
| Protected owner emergency revoke | Console-only protected operation | Effective Active owner session(s) | Exact installation, authority, no web/API route |
| Restricted admission/abandon | Restricted purpose only | Valid unexpired proof | No normal session or business operations; cap check |

### 8.17 Acceptance scenarios

| Scenario ID | Verification | Expected outcome | Requirement references |
|---|---|---|---|
| SES.S001 | All contexts: Main Portal, Provider, Organization, Distributor and Shop users login/list own sessions | Exact existing account context; core own management across clients | SES.R001, SES.R002, SES.R007 |
| SES.S002 | Account isolation: Same person with two accounts and substituted IDs | Separate sessions; no cross-context access | SES.R001, SES.R002, SES.R003, SES.R024 |
| SES.S003 | Session identity: Logical UUID or old secret used as bearer | Denied; protected independent random credential | SES.R003, SES.R004, SES.R019 |
| SES.S004 | Lifecycle: All three allowed edges and all forbidden edges including terminal revival | Only defined transition; one terminal result | SES.R005, SES.R006 |
| SES.S005 | Expiry race: At exact deadline and scheduler delayed; concurrent logout/revoke/refresh | Effective expired; one outcome; no resurrection | SES.R005, SES.R006, SES.R016, SES.R020 |
| SES.S006 | Self-service: Current logout without fresh proof, own selected/others/all with fresh proof | Correct target only; all includes current; no role lockout | SES.R007, SES.R008, SES.R025 |
| SES.S007 | Proof expiry: Remote revoke with stale, foreign-purpose or missing factor | Denied; fresh exact proof required | SES.R008, SES.R017 |
| SES.S008 | Suspicious session: Report unknown client and terminate | Safe action, no automatic credential reset or impersonation | SES.R009 |
| SES.S009 | Provider jurisdiction: Provider attempts customer or peer-provider management | No relationship-derived access | SES.R010, SES.R011 |
| SES.S010 | Platform jurisdiction: Main Portal ordinary user attempts cross-context revocation | Denied absent explicit security authority | SES.R010, SES.R011 |
| SES.S011 | Organization scope: Eligible Organization admin and foreign account substitution | Only exact authorized affected account | SES.R010, SES.R011, SES.R024 |
| SES.S012 | Unit overlap: Distributor/Shop manager targets user with multiple unit access or organization-wide session | Deny whole session without full affected scope | SES.R010, SES.R012 |
| SES.S013 | Unit boundary: UI-selected unit versus actual existing server-enforced limited session | UI not authority; valid limited target only if explicitly authorized | SES.R002, SES.R012 |
| SES.S014 | Owner protection: Admin/bulk/HTTP tries revoke owner; owner self and qualified console revoke | Ordinary admin denied, exact self/console eligible | SES.R011, SES.R026, SES.R027 |
| SES.S015 | Client caps: Web fourth, desktop third, mobile second and overall seventh admission | Both caps enforced; no arbitrary eviction | SES.R013, SES.R014 |
| SES.S016 | Limit race: Two logins compete for last slot | At most one new active session | SES.R014, SES.R015 |
| SES.S017 | Admission flow: Incomplete auth, expired limit flow, business API and target substitution | No session disclosure before full proof; restricted only | SES.R014, SES.R023 |
| SES.S018 | Limit reduction: Lower cap below current count; attempt new login | No new admission, no arbitrary eviction; authorized reduction | SES.R015, SES.R018 |
| SES.S019 | Idle activity: Background polling/refresh/sync/heartbeat vs actual request | No automatic idle reset; eligible action only | SES.R016 |
| SES.S020 | Absolute timeout: Continuous activity and fresh step-up before 12h | No extension; full new authentication required | SES.R016, SES.R017 |
| SES.S021 | Warning: Idle/absolute warning with explicit continue | Idle only resets; absolute new login; no hidden activity | SES.R016, SES.R017 |
| SES.S022 | Policy precedence: Multiple valid policies, unauthorized unit override, relaxation | Stricter bound, explicit eligibility, no revival/extension | SES.R018 |
| SES.S023 | Cookie security: Fixation, CSRF, cross-host replay, browser storage inspection | Safe rotation, host-only secure cookies; no secret leakage | SES.R019, SES.R030 |
| SES.S024 | Native security: Token stored in actual supported OS and rotated | Qualified protected storage, exact family | SES.R019, SES.R020 |
| SES.S025 | Refresh concurrency: Concurrent refresh/lost response and replay | No second valid successor; reuse revokes family; safe reauth | SES.R020 |
| SES.S026 | Immediate revocation: Old token across workers/cache/stream after revocation | Subsequent access denied; no stale effect | SES.R006, SES.R020 |
| SES.S027 | Account security: Password reset/recovery, MFA changes, mandatory MFA, suspension, lock, termination | Exact approved session/account effects; no bypass | SES.R021, SES.R022, SES.R023 |
| SES.S028 | Desktop sharing: One activation, multiple users, logout then activation revoke | Logout affects own only; revoke activation affects linked sessions | SES.R021 |
| SES.S029 | Mobile replacement: Failed then successful atomic replacement | Failed preserves eligible old instance; success fences old sessions | SES.R014, SES.R021 |
| SES.S030 | Permission change: Role/deny/scope change and ownership change | Current operation authority, no unrelated blanket logout | SES.R022 |
| SES.S031 | Restricted flows: Setup/recovery/MFA/support intake calls ordinary business API | Denied; no normal authority or new credential engine | SES.R023 |
| SES.S032 | Record binding: Substitute child token/device/history IDs and collection targets | Exact parent binding and scope; no count leak | SES.R024, SES.R025 |
| SES.S033 | Admin permissions: Role label only, Direct Deny, approval required, stale proof | Deny absent all applicable gates; no universal approval floor | SES.R010, SES.R024, SES.R025 |
| SES.S034 | Bulk execution: Mixed eligible/ineligible records, replay, expiry during queue | Exact snapshot; per-target true outcome; stop stale work | SES.R026, SES.R027 |
| SES.S035 | History: Export or log security history including secret or hidden actor | Safe field projection and independent audit; no raw credentials | SES.R003, SES.R004, SES.R028, SES.R030 |
| SES.S036 | Notification: Login/replay/remote revoke events retried with ineligible sender | Actual outcome, deduplication, no fallback/secret | SES.R029, SES.R030 |
| SES.S037 | Brand: Organization host and indirect customer session UI/history/errors | Correct host/brand, no internal or peer identity | SES.R002, SES.R030 |
| SES.S038 | Migration: Former provider stale host/session/worker, eligible customer context | Fence affected access; preserve history and eligible independent identity | SES.R022, SES.R031 |
| SES.S039 | Retention: Expired retained history with legal hold | No forbidden disposal; independent security/audit retention | SES.R028, SES.R031 |
| SES.S040 | Offline native: Remote revoke while device offline | No further server access; do not claim local data erased | SES.R020, SES.R022 |
| SES.S041 | Standards: ASVS controls and CBMS stricter requirements mapped | Applicable evidence, gaps blocking; no false certification | SES.R032, SES.R033 |
| SES.S042 | Final verification: Actual DB concurrency, E2E and independent coverage | All applicable lifecycle and acceptance gates pass | SES.R033 |

### 8.18 Requirement-to-delivery mapping

| Requirement | Development packages |
|---|---|
| SES.R001 | 03A,03B,05C,08B,08C,09D |
| SES.R002 | 03A,03B,05C,08B,08C,09D |
| SES.R003 | 02C,03A,04B,11A |
| SES.R004 | 02C,03A,04B,11A |
| SES.R005 | 03A,03E,11B |
| SES.R006 | 03A,03E,11B |
| SES.R007 | 03B,03C,04D,05C,08B,08C,09D |
| SES.R008 | 03B,03C,04D,05C,08B,08C,09D |
| SES.R009 | 03B,03C,04D,05C,08B,08C,09D |
| SES.R010 | 03B,03C,04D,05C,08B,08C |
| SES.R011 | 03B,03C,04D,05C,08B,08C |
| SES.R012 | 03B,03C,04D,05C,08B,08C |
| SES.R013 | 03A,04A,08C,09C |
| SES.R014 | 03A,04A,08C,09C |
| SES.R015 | 03A,04A,08C,09C |
| SES.R016 | 03A,04A,05C,08C,09D |
| SES.R017 | 03A,04A,05C,08C,09D |
| SES.R018 | 03A,04A,05C,08C,09D |
| SES.R019 | 03A,03E,09B,09C,09D,10B |
| SES.R020 | 03A,03E,09B,09C,09D,10B |
| SES.R021 | 03A,03E,09B,09C,09D,10B |
| SES.R022 | 03A,03E,09B,09C,09D,10B |
| SES.R023 | 03A,03E,04D,08E |
| SES.R024 | 03B,03C,03D,04D |
| SES.R025 | 03B,03C,03D,04D |
| SES.R026 | 04D,05B,05C,08C,11B |
| SES.R027 | 04D,05B,05C,08C,11B |
| SES.R028 | 04B,05A,06C,06D,10A |
| SES.R029 | 04B,05A,06C,06D,10A |
| SES.R030 | 09B,09D,10B,10C |
| SES.R031 | 09B,09D,10B,10C |
| SES.R032 | G0,03A,03C,04D,05C,08C,09D,11A,11B |
| SES.R033 | G0,03A,03C,04D,05C,08C,09D,11A,11B |

Engineering references: [OWASP ASVS 5.0 V7](https://github.com/OWASP/ASVS/blob/master/5.0/en/0x16-V7-Session-Management.md), [OWASP Session Management Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html), [NIST SP 800-63B-4 Session Management](https://pages.nist.gov/800-63-4/sp800-63b/session/), [RFC 9700 §4.14](https://www.rfc-editor.org/rfc/rfc9700.html#section-4.14). Apply current normative requirements above; references do not override CBMS authority or imply certification.

## 9. Decision 04.09 — Unified Credential Setup Persistence

Approved Option B: a shared logical credential setup store/service across Main Portal, Sub-Portal Provider and Organization Customer contexts, with strict binding to the correct account and context.

- One active initial setup per User Account; separate account contexts do not create permission to share a proof or setup session.
- Preserve independent proof modes, expiry, attempt counters, blocking and setup-session restrictions.
- Authorized replacement atomically revokes prior proofs/sessions. Shared retention and audit rules apply; protected Main Portal context remains strictly protected.
- Logical persistence unification does not mandate reusing a particular existing physical table or permitting cross-context access.

### Credential, identifier and device operation acceptance (04.01–04.07, 04.09)

These checks specialize Master §15.11.1–15.11.6 and the approved Group 04 setup persistence. SES and INS retain their independent numbered rules, scenarios and matrices. No additional proof mode, account state, authentication lifecycle or default is introduced.

| Operation | Required precondition and result | Required rejection and integrity checks |
|---|---|---|
| Issue delivered OTP | Registered exact account and purpose, eligible verified destination where required, current issuance limits, cryptographic six-digit single-use value | Wrong context/purpose, unregistered destination, blocked issuance, leakage; delivery outcome not proof of verification |
| Resend delivered OTP | Enforce minimum 60 seconds, three resends after initial issuance, independent attempt counters; permitted replacement invalidates old OTP | Early resend, parallel issue, old proof replay, channel/setup replacement cannot reset limits |
| Verify delivered OTP | Correct exact current unexpired proof, consume on success; fifth incorrect attempt invalidates issued OTP | At/after expiry, wrong purpose, consumed/replaced proof, concurrent verification; final permitted resend remains usable |
| OTP exhaustion and block | One-hour block when exhausted resend allowance and another OTP required | No premature block on issuing final permitted resend; no bypass via new request, setup replacement or channel switch |
| Validate and store permanent password | Effective compatible minimum/maximum/composition, non-space ASCII, mandatory breach/common check, history and adaptive hashing | Invalid length/characters, reuse, breach, unavailable trusted check on create/change/reset; no truncation or plaintext; existing valid login not blocked solely by breach-check provider outage |
| Password policy change | Current stricter compatible settings, explicit override authority; restricted secure update when necessary | Impossible policy, weakening locked control, inferred plaintext properties from hash, routine expiry/bulk reset; compromise replacement separate |
| Primary authentication | User Code plus same-account enabled identifier and password, exact binding, state, client and MFA gates | First login requires manual User Code; remember code only with explicit removable consent, never as authentication; reject missing/mismatched identifier and foreign context |
| Register or change Email/Mobile/Username | Mandatory Email, optional Mobile/Username, approved normalization/format; verify Email/Mobile via delivered OTP, exact secure account action | Invalid/unverified contact use, reserved username, last usable identifier removal, forbidden cross-Organization reuse; no URL, User ID/code or authority change |
| Begin initial setup | Exact account/context, one active process, configured Email Temporary Password, OTP Password Setup or Both Required; mandatory independent Email verification as applicable | Missing applicable proof, unauthorized fallback, unverified required contact, wrong account/purpose; Temporary Password email-only and setup-only |
| Verify setup proof / store permanent password | Valid proof mode, restricted time-bound session, current password and MFA requirements; atomically invalidate related temporary credentials/sessions on success | OTP replay, stale proof, password save failure permits valid restricted-session retry without OTP reuse, no normal access before required setup completion |
| Replace initial setup | Exact authorized account/context; atomically revoke old proofs and restricted sessions, preserve OTP counters/block | Concurrent replacement/completion and old-session reuse; no prospective config change silently invalidating established credential or weakening mandatory current controls |
| Enroll/replace/disable or challenge MFA | TOTP and required exact password/current/new authenticator proof; Mandatory wins; voluntary enrolled MFA challenged on every new authentication | Delivered OTP substitution, unverified replacement, mandatory self-disable, replay or limit bypass; loss uses Group 05, not self-service authenticator reset |
| Desktop activation | Exact tenant and eligible entitlement, expiring single-use code; successful atomic activation consumes capacity; independent user authentication | Wrong tenant, invalid/reused code, missing capacity, simultaneous final slot; failed activation no consumption; user logout/termination does not revoke independent tenant activation |
| Mobile activation/replacement and device revocation | Exact User Account and current authority; one active instance, atomic successful replacement; independent session consequences | Failed replacement preserves previous eligible instance; no old generation after successful replacement; no unrelated tenant activation revocation |
| Protected proof/session/device evidence | Exact actor/context and non-secret audit, independently governed retention and cleanup | No plaintext OTP/password/TOTP or bearer material; no unauthorized account/contact existence or diagnostic leakage |

Exercise applicable expiry boundaries, concurrent operations in both orders, rollback, rate limits, invalid state/context and independent security audit on all relevant entry paths. The acceptance matrix governs current logical behavior; exact source and execution evidence remain delivery obligations.

## 10. Cross-group acceptance focus

Verify identifier modes, account exclusivity, proof expiry and resend limits, password policy, mandatory/voluntary MFA, desktop success-only capacity, mobile replacement, session bounds, unauthorized or revoked setup attempts and concurrency. Account designation, recovery and operational states remain Group 05 concerns; Subscription capacity does not confer authentication or authorization. Time instants use approved UTC conventions. Code and runtime acceptance remain separate.

### Secure error disclosure — applicable common contract

Apply generic, non-enumerating unauthenticated responses to login, credential setup, identifier verification, OTP issuance/resend/verification, MFA and activation as applicable. Do not disclose whether an account exists, which identifier is enabled, which proof failed, an inaccessible device or account state, masked registered contact, MFA enrollment, private policy, remaining attempts or account-specific lock/expiry details unless the approved flow has securely established authority to disclose that exact fact. Public format guidance and non-enumerating throttling guidance remain permitted. Approved OTP limits, validity, password rules, device rules and session semantics remain unchanged; use safe status and timing behavior without weakening rate limits or replay protection. Apply [Group 14 — Secure Error Disclosure Contract](14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) and [Group 10 — error disclosure boundary](10-Sensitive-Data-Classification-and-Protection.md#error-disclosure-boundary). Verification is included in the applicable operation acceptance evidence; no new lifecycle, permission or business rule is created.


### Backend architecture integration

Authentication & Security owns credential, OTP, MFA, session, token, device and recovery mechanisms. Resolve current trusted account context and use authorized contracts across HTTP, CLI, jobs and integrations. Preserve authority freshness and isolation across worker/connection reuse; coordinate account-governance effects through approved contracts, not direct mutations or independent authentication engines. All approved security defaults and proof semantics remain unchanged. Apply [Group 14 — Approved Backend Architecture Contract](14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) (including applicable BA.R and BA.S references). This is an implementation boundary, not a new business rule, lifecycle or permission.

### Domain and White Label integration

Canonical and eligible custom-host web login use the same central Authentication, User Code, credential, MFA and session policies. Exact-host/mapping-generation binding, trusted-host validation and same-origin browser API integration follow [Domain and White Label Governance, §5](../Master/CBMS-Domain-and-White-Label-Governance.md#5-entry-context-authentication-authorization-and-white-label). No cross-host replay, automatic session transfer, outbound verification link or new Desktop/Mobile activation rule is permitted.


---
**Implementation entry requirement:** Complete applicable authentication requirement/scenario traceability against Master §15.11, including SES requirements and registered operation evidence. Resolve any mandatory gap not defined in the current corpus before the affected package starts. No implementation acceptance is implied.

## Support integration

Restricted branded pre-login assistance is independently governed by Group 15. It neither replaces authentication/recovery proof nor permits account discovery, cross-host session transfer, credential reset, device bypass or protected-owner recovery. Preserve existing independently known canonical entry; normal indirect-customer support cannot redirect to platform identity. Apply the canonical [Group 15 Support contract](../Group-15/15-Support-Service-Desk-and-Ticket-Management.md).

## 11. Decision 04.10 — Protected First Installation

**INS.R001.** First installation establishes exactly one Main Portal installation identity and exactly one protected installation-bound Main Portal Owner administrative account, with the required valid Ownership links and exclusive Main Portal Account Binding. This is not a new account tier or a reusable recovery mechanism.

**INS.R002.** Only a Project Owner-authorized installation operator using a qualified authenticated VPS console may initiate, prepare, authorize or finalize installation. OS access alone is not proof of Project Owner authorization; verify actual operator, designated target environment, explicit installation authorization and reason. No Web/API/native/job/public wizard or support route; no shared or emergency application account.

**INS.R003.** Installation operator is a restricted infrastructure actor, not an ordinary CBMS User, Owner Master legal owner or automatically privileged account. Record actual operator and explicitly designated initial account subject separately. Initial owner personally supplies required private credential proofs via protected console interaction; no operator impersonation or shared permanent password/TOTP.

**INS.R004.** Only in Uninitialized/Preparing may the exact authorized console operation provision the bounded bootstrap configuration and initial protected designation/authority defined by Master and Group 05. Configuration scope is limited to prerequisites and the exact intended installation; no arbitrary permission/approval editor, downstream tenant, subscription or business action. Initial approved governing authority is explicitly validated: the sole protected Super Administrator role and assignment under Master §15.13, not an ordinary generic grant-all role or reusable bootstrap. Ordinary authorization/approval begins after finalization subject to the exact protected Owner exception.

**INS.R005.** Before issuing a live installation secret verify actual target database, schema and migrations, trusted canonical ingress, secure secret management, operator/access control, required applicable policy, qualified protected-purpose delivery, valid owner identity and mandatory evidence/recovery path. Use isolated authorized qualification for test sends and no real procurement by inference. The bounded console staging authority may establish eligible Main Portal-owned protected-purpose connection/sender/registration/route configurations under Group 12 CPR within the exact prospective installation identity. Their independent Active/qualification gates remain required; before Installed, only the explicitly authorized installation qualification and initial owner proof dispatch may use them. No ordinary user or customer communication or unrelated route is exposed. Commit eligible configuration references atomically with installation; aborted staged configuration is fenced and cleaned without erasing actual external evidence. Missing or ambiguous prerequisite fails closed.

**INS.R006.** One logical installation control record per explicitly authorized deployment target: Uninitialized initial; Preparing for one exact bounded attempt; Installed terminal. Uninitialized→Preparing; Preparing→Uninitialized on authorized abort/expiry/definite noncommit cleanup; Preparing→Installed only on atomic completion. No reinstall, reset, parallel Preparing or terminal reversal. Unknown outcome is an independent fence, not a state.

**INS.R007.** Generate independent cryptographically secure random deployment secret with at least 256 bits entropy; default and maximum lifetime 15 minutes from issuance; shorter authorized values permitted. At most one effective issued secret per installation target; use exact installation/attempt/operator binding, immutable logical ID separate from raw secret. Issue only on authorized console admission; secret is not a user password, OTP or session.

**INS.R008.** Issued initial; Consumed, Expired, Revoked terminal. Issued→Consumed only in successful atomic installation commit; Issued→Expired at deadline; Issued→Revoked on authorized abort/replacement, compromise or attempt exhaustion. No terminal revival; verifier invalid at effective expiry even if background cleanup delayed.

**INS.R009.** Display or deliver the secret only via authorized protected console/secret channel once; no logs, shell arguments/history, URLs, clipboard persistence, source, ordinary env file, API or audit plaintext. Store a protected non-reversible verifier using approved cryptography and constant-time verification; protect memory, limit retrieval and purge obsolete verifier under Group 13.

**INS.R010.** Require authenticated authorized operator plus exact bound secret, current target and purpose for all secret-bearing admission/finalization. Five incorrect verification attempts per issued secret maximum, then revoke and apply one-hour issuance/verification block for that installation target; no reset through replacement, parallel process or operator change. Counters durable and atomic. These are independent deployment-secret controls, not Group 04 delivered OTP counters.

**INS.R011.** Preparing contains isolated, restricted staged data and proof references bound to one prospective immutable owner/account/installation identity and exact attempt generation; staging is not a normal Main Portal or User Account, does not grant normal session/role or expose business data. No partially valid account is available to normal APIs. Use authoritative common validators and security mechanisms; no second credential engine.

**INS.R012.** Stage only required canonical identity, valid legal ownership records/links, exact protected account identifiers, explicit initial applicable settings and qualified protected communication references, plus approved initial authority. Apply [Master §15.14](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1514-main-portal-initialization-and-operational-configuration-governance-approved) MPI.R001–R002 to the exact input and prerequisite allocation; no unrelated optional settings are required. Verify configuration versions, provenance and permitted values, including security controls and no-link policy. No secret plaintext or changes to unrelated deployment.

**INS.R013.** Mandatory exact owner email and approved User Code allocation, optional identifiers only under Group 04. Verify mandatory email via existing delivered OTP contract, separately from initial setup proof mode as needed; no verification link, manual verified flag or console-based bypass. Bind proofs to reserved prospective owner identity and attempt, with existing counters and validity.

**INS.R014.** Apply the explicitly selected and validated protected installation mode under Master §15.11.4 and MPI.R002 before live secret issuance; Temporary Password, delivered OTP or Both Required remain the supported modes; Temporary Password email-only with independent Temporary Password and restricted Setup Session validity under Master §15.11.4; OTP uses approved eligible channel, six digits, five minutes, 60-second resend, three resends, five wrong attempts per issued OTP and one-hour exhaustion block. Mandatory email verification remains distinct; reuse a proof only if its registered purpose expressly covers both, otherwise separate. No delivery attempt is proof of receipt or verification.

**INS.R015.** Initial owner establishes permanent password privately through protected restricted console input after applicable proof; apply approved password validation, breach/common check and history. Apply the separately locked protected Owner minimum password length and Mandatory TOTP under Master §§15.11.2,15.11.5; correct enrollment/verification is required before finalization. The ordinary Optional default remains unchanged. No TOTP seed or password visible to operator/audit; no automatic normal session from setup.

**INS.R016.** Every initial setup/verification proof uses existing central persistence, exact prospective subject, installation, purpose and attempt generation, one active setup; replacement invalidates old proofs and restricted sessions. All required proof outcomes must be valid at their required verification and finalization boundary under existing purpose contract; installation secret deadline caps the preparation. No proof transfer across attempts; no extension by refresh.

**INS.R017.** Before commit require explicit console confirmation of exact deployment target, intended protected owner identity, non-secret configuration summary and initial authorized scope; revalidate operator authority, current target, state, secret, proof, ownership, account constraints, all qualifications and actual dependencies. No confirmation substitutes for proof.

**INS.R018.** Use authoritative PostgreSQL transaction/constraints and serialized exact installation control. Commit singleton, valid entity/ownership, protected account/binding/designation, established credential/MFA, protected Super Administrator role/assignment and initial approved supreme authority/configuration, required audit/evidence and secret consumption with Installed marker as one integrity boundary. Non-transactional external proof sends are independently durable evidence and never part of a claimed distributed atomic transaction.

**INS.R019.** Enforce uniqueness of installation singleton, protected identity/designation and one effective attempt/secret; lock/version/fence exact target and recheck actual expiry under authoritative time at commit. Competing abort, replacement, expiry and finalization cannot commit contradictory outcomes.

**INS.R020.** On definite failed commit preserve no live partial records; isolate/clean staged material and invalidate proofs/secret on aborted, expired or revoked attempt. Return Preparing→Uninitialized only after verified noncommit and authorized cleanup; preserve required non-secret audit and external proof delivery/cost evidence. Do not delete unrelated valid data or reset database.

**INS.R021.** Lost response, process crash or inconsistent evidence fences admission and further finalization; reconcile authoritative singleton, Installed marker, consumed secret and transaction evidence. Confirmed commit means Installed; confirmed noncommit permits authorized cleanup/retry; ambiguous outcome stays fenced and escalates integrity incident. No blind reset or rerun.

**INS.R022.** Installed permanently disables issuance, preparation and finalization in all entry paths, including direct console and restored stale cache. Consumed/expired/revoked proof cannot reopen installation. No reset command, emergency bootstrap credential or normal approval bypass. Startup verifies committed singleton and protected binding; inconsistency denies normal serving and requires authorized integrity recovery, not reinstall.

**INS.R023.** After verified Installed, provide the intended personally verified protected Owner the exact committed immutable User Code and non-secret first-login instructions through protected console interaction, without exposing credentials or issuing a session. If response is lost, reconcile authoritative Installed/Consumed outcome first under INS.R021; an explicitly Owner-authorized qualified console operation may retrieve the same committed identifier for the verified intended Owner, including later forgotten-code retrieval. Verify exact target, existing protected identity, operator authorization and intended subject using the existing protected-owner verification/recovery contract as applicable; no new identifier, proof bypass, account disclosure to unauthorized operator, public discovery, repeat installation, recovery secret or normal session. Audit the access/outcome without secrets; no outbound human-facing link. The existing Owner verification/recovery jurisdiction and internal identity-verification responsibility are unchanged; do not introduce a separate tracked identity-verification workflow or mandatory new evidence document. Handover/retrieval is not a normal authentication prerequisite or factor. Owner then uses normal Group 04 authentication with the manually entered code, enabled identifier, permanent password and mandatory TOTP. Subsequent configuration/ownership operations follow Master §§15.13–15.14 and applicable operation contracts; no automatic console session or bypass.

**INS.R024.** Only independent approved VPS console recovery of existing protected owner under Group 05; preserve identity, ownership and history, revoke applicable old sessions/tokens and respect selected authorized recovery purpose. Cannot create, replace or reinstall owner. Emergency session revocation is independent.

**INS.R025.** Record actual console actor, exact installation/attempt/target identity, authorization reference, non-secret configuration/proof evidence, timestamps, reason, state transition and actual outcome. Record rejected attempts/security incidents safely, preserve independently required audit and external evidence under Group 13, never expose raw secret/password/OTP/TOTP.

**INS.R026.** Backups and restoration must preserve or reconcile authoritative installed identity and bootstrap closure against independently protected installation evidence; stale backup cannot reopen issuance or resurrect credential. New test installation requires separately authorized isolated deployment target; no production clone/reset shortcut.

**INS.R027.** Apply Group 14 all sixteen lifecycle checks to installation and secret separately, current ASVS Level 2 and applicable additional Level 3, real PostgreSQL constraints/concurrency, authorized console-only execution, qualified provider proof, secret leakage tests and ordinary post-install authentication/recovery. No deployment or runtime acceptance implied by specification.

### 11.1 Installation and deployment-secret lifecycles

| Definition | Initial | States | Allowed non-self transitions | Terminal |
|---|---|---|---|---|
| Installation Control | Uninitialized | Uninitialized, Preparing, Installed | Uninitialized→Preparing; Preparing→Uninitialized/Installed | Installed |
| Deployment Secret | Issued | Issued, Consumed, Expired, Revoked | Issued→Consumed/Expired/Revoked | Consumed, Expired, Revoked |

Two definitions, seven states and six non-self transitions. Preparing→Uninitialized requires verified noncommit and cleanup, not an Installed reversal. Expiry/exhaustion immediately fences preparation; a delayed cleanup cannot authorize use. All terminal secrets irreversible. Unknown outcomes and blocked admission are independent control conditions, not lifecycle states.

### 11.2 Operation matrix

| Operation | Source / applicability | Result | Mandatory guard |
|---|---|---|---|
| Authorize / qualify target | Uninitialized | Unchanged | Authorized console operator; verified actual prerequisites; no normal access |
| Begin / issue secret | Uninitialized | Preparing; secret Issued | Exact operator/target, no block or unresolved outcome; atomic singleton attempt |
| Prepare / configure / verify owner proofs | Preparing + effective Issued | Unchanged | Bounded stage, exact subject and purpose; approved proof modes, current security controls |
| Replace/abort | Preparing | Uninitialized; Issued→Revoked if applicable | Authorized console, verified noncommit and safe cleanup; block remains; new admission separate |
| Effective expiry/exhaustion | Preparing | Fence; Issued→Expired/Revoked | Server cutoff or attempt exhaustion; cleanup before Uninitialized; no normal operation |
| Finalize | Preparing + effective Issued | Installed + Consumed | Explicit confirmation, all proof/authority/qualification; one atomic commit |
| Reconcile uncertain | Preparing or apparent Installed | No assumed transition | Authoritative actual transaction evidence; fence new operations until reconciled |
| Inspect status/evidence | Any | Unchanged | Authorized console safe projection; no raw credential |
| Retrieve committed Owner User Code / normal authentication | Installed only | Unchanged | INS.R023 exact verified handover or retrieval; Group 04 normal proof/session and current eligibility; no bootstrap reopening |
| Existing protected owner recovery | Installed only | Unchanged | Group 05 exact existing owner console-only contract |
| Reopen/reinstall/reset | Installed | Forbidden | No alternate path or marker deletion bypass |

Only separately authorized console operator may perform installation operations; designated initial owner provides personal credential proofs. Registered system actions may enforce expiry/fence and retain evidence but cannot establish initial authority or finalize independently. No runtime user permission or ordinary business approval bypass is introduced.

#### Prerequisite and proof boundary

Apply INS.R002–R005, R011–R017 and Group 12 §8 together. The authorized console qualification before live secret issuance verifies actual prerequisites and the exact protected-purpose route capability, using only authorized test effects. Bounded pre-installation configuration authority is limited to the intended target and prospective installation identity; it does not activate ordinary serving or expose a normal User Account. Live owner proof dispatch and credential establishment require the effective bound Preparing attempt. Recheck applicable configuration generation, qualification and all required proofs before finalization; no circular dependency on an already installed or authenticated Owner. If qualification or owner proof cannot be completed within its applicable cutoff, fence the attempt and follow the existing verified cleanup and new-admission rules; do not extend a secret, proof or block.

| Boundary | Permitted actor/effect | Prohibited effect |
|---|---|---|
| Pre-admission qualification | Authorized console operator; verify target and prerequisites, bounded configuration and explicitly authorized test qualification (INS.R002–R005) | Ordinary login, live owner proof without effective attempt, unrelated provider/customer configuration |
| Preparing | Authorized console operator performs bounded staging; designated account subject privately completes personal credential proofs (INS.R003, R011–R016) | Operator impersonation, ordinary account/session, manual verification flag, arbitrary authority |
| Finalization | Authorized console operator explicitly confirms exact target; all subject proofs and qualifications revalidated; one atomic commit (INS.R017–R019) | Secret alone, delegated runtime actor, external delivery receipt as owner proof, partial success |
| Aborted, expired, blocked or uncertain | Registered enforcement and authorized console reconciliation/cleanup under INS.R008–R010, R020–R021 | Blind retry, counter reset, extending cutoff, duplicate owner |
| Installed | Normal Group 04 authentication and separately authorized existing-owner recovery (INS.R022–R024, R026) | Reopening bootstrap, installing another owner, installation secret as login credential |

The designated Main Portal Owner administrative account subject is distinct from the informational Legal Ownership records; no legal Ownership Link is an eligibility credential or authority grant ([Master §5.3–5.3.1](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#53-ownership-links-and-ownership-identity) and [Group 02](02-Ownership-Model.md)). The required valid installation Ownership records remain part of atomic integrity under INS.R001 and R018.

### 11.3 Acceptance scenarios and delivery

| Scenario | Verification | Expected result | Requirement | Packages |
|---|---|---|---|---|
| INS.S001 | Singleton identity | Two installation attempts against same installation target; only one valid singleton and protected designation may commit. | INS.R001 | G0,02A,05B |
| INS.S002 | Console authority | Invoke from web, API, job, unauthorized OS identity or unauthorized environment; no bootstrap effect. | INS.R002 | G0,02A,05B |
| INS.S003 | Actor separation | Different authorized operator and designated subject; preserve attribution and no operator account/credential grant. | INS.R003 | G0,02A,05B |
| INS.S004 | Initial authority | Attempt arbitrary tenant creation, unrelated role grant, policy weakening or normal operation during bootstrap; deny. On successful installation verify sole protected Super Administrator authority under IAP.S001–S004. | INS.R004 | G0,02A,05B |
| INS.S005 | Prerequisite qualification | Wrong DB, unavailable proof provider, incompatible schema or unsafe runtime; no installation admission. | INS.R005 | G0,02A,05B |
| INS.S006 | Installation state | Verify all three edges and every forbidden edge, including installed reset and repeated admission. | INS.R006 | 02A,03A,05B |
| INS.S007 | Secret identity and issuance | Issue two concurrently; at most one valid secret, unpredictable credential and correct exact context. | INS.R007 | 02A,03A,05B |
| INS.S008 | Secret lifecycle | Exercise all three transitions, terminal replay, exact deadline and delayed scheduler. | INS.R008 | 02A,03A,05B |
| INS.S009 | Secret handling | Inspect process arguments, history, logs, DB projection, error and audit; no raw secret. | INS.R009 | 02A,03A,05B |
| INS.S010 | Attempt controls | Concurrent wrong attempts, replacement during block, expiry and authorized retry after block; no counter bypass. | INS.R010 | 02A,03A,05B |
| INS.S011 | Preparation boundary | Call normal business/login endpoints during preparation, substitute subject or attempt; deny. | INS.R011 | 03A,05A,05B,05C |
| INS.S012 | Configuration staging | Invalid ownership, missing registered setting, unsafe default or unqualified sender; finalization blocked. | INS.R012 | 03A,05A,05B,05C |
| INS.S013 | Owner identifier and email verification | Email proof absent, wrong destination, duplicate identifier, expired/replayed OTP; no Active owner. | INS.R013 | 03A,05A,05B,05C |
| INS.S014 | Initial credential proof | Test each mode, missing half of Both Required, independent temporary-password and setup-session expiry under Master §15.11.4, OTP limit and no revival; no weaker fallback. | INS.R014 | 03A,05A,05B,05C |
| INS.S015 | Permanent credential and MFA | Reject breached password, protected Owner password below Master §15.11.2 minimum, missing mandatory TOTP or unverified enrollment; ordinary optional mode remains as approved. | INS.R015 | 03A,05A,05B,05C |
| INS.S016 | Proof validity and binding | Replace setup or attempt, replay old proof, expire while finalizing; reject stale evidence. | INS.R016 | 03A,05A,05B,05C |
| INS.S017 | Final confirmation | Change target, owner, config generation or qualification after preview; deny until fresh validated preparation. | INS.R017 | 02A,05B,05C |
| INS.S018 | Atomic completion | Inject failure at each write; no partial live owner; successful commit has all required records and consumed secret. | INS.R018 | 02A,05B,05C |
| INS.S019 | Concurrent operation | Independent PostgreSQL connections race finalization vs finalization, abort, replacement and cutoff; one durable outcome. | INS.R019 | 02A,05B,05C |
| INS.S020 | Failure and cleanup | Rollback, cleanup failure or previously sent proof; non-serving until cleanup verified; no duplicate send inferred. | INS.R020 | 02A,05B,05C |
| INS.S021 | Uncertain commit | Crash before/after commit, lost response and inconsistent records; no second owner or false success. | INS.R021 | 02A,05B,05C |
| INS.S022 | Permanent closure | Replay secret after success, delete marker in test, restore stale data or invoke alternate route; no duplicate bootstrap. | INS.R022 | 02A,05B,05C |
| INS.S023 | Post-install access | Verified committed User Code handover/retrieval under INS.R023, including lost response and denied wrong subject; normal login with mandatory TOTP; secret cannot authenticate, initial operator has no implicit access. | INS.R023 | 05C,11A,11B |
| INS.S024 | Existing-owner recovery | Try recovery with missing owner or foreign target; deny creation; eligible existing recovery preserves identity. | INS.R024 | 03E,05B,05C |
| INS.S025 | Audit and preservation | Inspect failed, revoked, expired and successful records; required evidence present, no secrets; hold prevents prohibited disposal. | INS.R025 | 05C,11A,11B |
| INS.S026 | Recovery/restore fencing | Restore pre-install snapshot into previously installed target; deny bootstrap until verified integrity reconciliation. | INS.R026 | 10D,11B |
| INS.S027 | Acceptance | Run all positive/negative states, operations, races, actual proof and recovery tests on isolated authorized target; no fake success. | INS.R027 | 05C,11A,11B |

Verify all 32 mandatory lifecycle checks, permitted/forbidden edges, operation authority, proof deadlines, exact target and race/failure orders. All independent Foundation security/coverage gates remain. Engineering references: [OWASP Secrets Management](https://cheatsheetseries.owasp.org/cheatsheets/Secrets_Management_Cheat_Sheet.html), [ASVS 5.0 Authentication](https://github.com/OWASP/ASVS/blob/master/5.0/en/0x15-V6-Authentication.md), [ASVS 5.0 Configuration](https://github.com/OWASP/ASVS/blob/master/5.0/en/0x22-V13-Configuration.md), [NIST SP 800-63B-4](https://pages.nist.gov/800-63-4/sp800-63b.html), [PostgreSQL transaction isolation](https://www.postgresql.org/docs/18/transaction-iso.html). Deployment-secret entropy, 15-minute maximum and independent five-attempt/one-hour block are CBMS-specific security defaults/limits, not claims of NIST mandates. Actual console, provider and runtime qualification remain required.

Apply [Master §15.4](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#154-authorized-user-provisioning-no-invitation-model) and [§15.15 SPI.R004](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1515-sub-portal-initialization-and-operational-configuration-governance-approved) to ordinary pre-provisioned account proof and User Code handover. Public/restricted login, setup, verification, MFA and recovery do not create accounts or entities. Sub-Portal first login uses ordinary effective policy, not INS or protected Owner console recovery; preserve all existing no-link, non-enumeration and session rules.

Apply [Master §15.16](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1516-organization-initialization-and-operational-configuration-governance-approved) OIP.R006,R009,R017 to ordinary pre-provisioned Customer credential establishment, committed code handover, normal first login and applicable client/session qualification. No public provisioning, protected installation exception for Customers or forced native activation for eligible Web operations.

Apply [Master §15.17](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1517-business-unit-initialization-and-operational-configuration-governance-approved) BUI.R010–R012,R020 to applicable ordinary new-account proof, existing account reuse, exact context and whole affected-scope session controls. No forced credential reset or relogin solely from unit assignment; independently applicable proof and admission rules remain binding.

Apply [Group 12 §8.1](12-Notification-and-Communication-Architecture.md#81-independent-provider-configuration-contract) approved initial credential routing for AR-02, and [Master §14.8](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#148-trial-and-initial-commercial-activation-1107) for actual first-account commercial capacity. Preserve ordinary proof, email verification, setup mode, immutable User Code, no-link and existing INS staged proof; no dispatch before verified ordinary provisioning commit.
