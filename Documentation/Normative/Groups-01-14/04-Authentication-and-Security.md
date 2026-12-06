# CBMS — Group 04: Authentication and Security

**Status:** Current approved semantic requirements; apply together with the authoritative Master. Original numbered approval texts are not fully enumerated here. Verify applicable requirement and scenario coverage before implementation.

**Authoritative reference:** [Master §15.11](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1511-final-group-04-authentication-credential-otp-mfa-client-and-session-baseline) — Central OTP, password, login, MFA, client, session and credential-setup requirements.

## 1. Decision 04.01 — Delivered OTP

Use central delivered-OTP governance. OTP is six digits; validity is five minutes; resend interval is at least 60 seconds; up to three resends; five wrong attempts per issued OTP. The final permissible resend remains usable. Exhaustion of the configured approved allowance causes a one-hour block. Enforce expiry, attempts and resend controls on the backend. OTP is not a permanent credential and does not replace an independent required MFA challenge.

| Parameter | Approved value |
|---|---|
| OTP length | 6 digits |
| Validity | 5 minutes |
| Resend gap | 60 seconds |
| Resends | 3 |
| Wrong attempts | 5 per issued OTP |
| Exhaustion block | 1 hour |

## 2. Decision 04.02 — Password Policy

- Hierarchically configurable password policy with minimum-length floor of 8; default maximum length 128, with support for at least 64 characters. Never truncate passwords.
- Uppercase, lowercase, numeric and special-character composition requirements are independently configurable; default is no mandatory composition requirement.
- Allowed password characters are ASCII non-space characters.
- Mandatory common/breached-password validation during new credential establishment/change; do not perform an unrelated new-password validation as a prerequisite for ordinary login. Fail closed for mandatory validation.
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
- Username length 3–60 characters; ASCII letters, digits, period, underscore and hyphen. Reserved usernames are governed; enforce applicable uniqueness/context constraints.
- Mobile is optional; the India-only identifier convention is 10 digits. Do not turn the optional identifier into a compulsory account requirement.
- Account contexts and separate contact identifiers remain governed by Group 03.

## 5. Decision 04.05 — Initial credential establishment

- Supported initial proof modes: Temporary Password, delivered OTP, or Both Required. In Both Required, both independent proofs must be validated.
- Initial Temporary Password delivery is email-only; OTP is delivered using the approved configured channel. No email-link credential establishment.
- Temporary proofs expire; approved default Temporary Password validity is 15 minutes. Setup is confined to a restricted setup session and exact target account/context.
- Authorized replacement of initial setup atomically revokes preceding proofs and associated setup sessions. Do not allow concurrent valid initial setups or a revoked proof to be reused.
- Establish the permanent password through the approved setup process; apply Group 04 password policy and applicable MFA enrollment.
- Administrative recovery of an existing account is independently governed by Group 05; do not apply the initial email-only rule to an independently approved administrative recovery channel by implication.

## 6. Decision 04.06 — MFA governance

- Standard TOTP; policy modes Optional (default) and Mandatory. Voluntary MFA enrollment is permitted; a mandatory applicable policy takes precedence.
- MFA is bound to the User Account, with restricted enrollment and challenge flows.
- Once voluntary MFA is enabled, the account must satisfy its MFA challenge at every new authentication. Do not bypass it merely because the current policy is optional.
- Delivered OTP is separate from TOTP MFA. Recovery or setup must not silently disable required MFA or create an authenticated session without meeting applicable proof requirements.

## 7. Decision 04.07 — Clients and devices

| Client | Approved governance |
|---|---|
| Web Portal | No device activation requirement |
| Desktop | Tenant-bound activation using expiring single-use activation secret; successful activation only consumes capacity; multiple users may use one activated desktop |
| Mobile | One active mobile application instance per User Account; replacement is atomic |

Device activation is not user authentication, account authority or a session. Failed activation attempts do not consume capacity. Enforce tenant context, current activation eligibility and independent user authentication. Desktop activation and mobile replacement must be concurrency-safe; do not allow the previous mobile instance to remain independently active after replacement.

## 8. Decision 04.08 — Sessions and tokens

Device activation, User Session and Authentication Token are independent concepts.

| Policy | Default |
|---|---|
| Idle session timeout | 30 minutes |
| Absolute session duration | 12 hours |
| Access token validity | 15 minutes |

- Refresh only within the applicable session bounds; refresh must not extend the absolute authorized session limit.
- Apply compatible stricter policies where multiple policies apply, including client-specific and concurrent session limits.
- Do not arbitrarily evict existing sessions to accommodate a new login. Session and token lifecycle, account state, MFA and device activation must remain independently enforceable.
- Enforce expiration, revocation and exact account/context binding on the server.

## 9. Decision 04.09 — Unified Credential Setup Persistence

Approved Option B: a shared logical credential setup store/service across Main Portal, Sub-Portal Provider and Organization Customer contexts, with strict binding to the correct account and context.

- One active initial setup per User Account; separate account contexts do not create permission to share a proof or setup session.
- Preserve independent proof modes, expiry, attempt counters, blocking and setup-session restrictions.
- Authorized replacement atomically revokes prior proofs/sessions. Shared retention and audit rules apply; protected Main Portal context remains strictly protected.
- Logical persistence unification does not mandate reusing a particular existing physical table or permitting cross-context access.

## 10. Cross-group acceptance focus

Verify identifier modes, account exclusivity, proof expiry and resend limits, password policy, mandatory/voluntary MFA, desktop success-only capacity, mobile replacement, session bounds, unauthorized or revoked setup attempts and concurrency. Account designation, recovery and operational states remain Group 05 concerns; Subscription capacity does not confer authentication or authorization. Time instants use approved UTC conventions. Code and runtime acceptance remain separate.

### Secure error disclosure — applicable common contract

Apply generic, non-enumerating unauthenticated responses to login, credential setup, identifier verification, OTP issuance/resend/verification, MFA and activation as applicable. Do not disclose whether an account exists, which identifier is enabled, which proof failed, an inaccessible device or account state, masked registered contact, MFA enrollment, private policy, remaining attempts or account-specific lock/expiry details unless the approved flow has securely established authority to disclose that exact fact. Public format guidance and non-enumerating throttling guidance remain permitted. Approved OTP limits, validity, password rules, device rules and session semantics remain unchanged; use safe status and timing behavior without weakening rate limits or replay protection. Apply [Group 14 — Secure Error Disclosure Contract](14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) and [Group 10 — error disclosure boundary](10-Sensitive-Data-Classification-and-Protection.md#error-disclosure-boundary). Verification is included in the applicable operation acceptance evidence; no new lifecycle, permission or business rule is created.


### Backend architecture integration

Authentication & Security owns credential, OTP, MFA, session, token, device and recovery mechanisms. Resolve current trusted account context and use authorized contracts across HTTP, CLI, jobs and integrations. Preserve authority freshness and isolation across worker/connection reuse; coordinate account-governance effects through approved contracts, not direct mutations or independent authentication engines. All approved security defaults and proof semantics remain unchanged. Apply [Group 14 — Approved Backend Architecture Contract](14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) (including applicable BA.R and BA.S references). This is an implementation boundary, not a new business rule, lifecycle or permission.

### Domain and White Label integration

Canonical and eligible custom-host web login use the same central Authentication, User Code, credential, MFA and session policies. Exact-host/mapping-generation binding, trusted-host validation and same-origin browser API integration follow [Domain and White Label Governance, §5](../Master/CBMS-Domain-and-White-Label-Governance.md#5-entry-context-authentication-authorization-and-white-label). No cross-host replay, automatic session transfer, outbound verification link or new Desktop/Mobile activation rule is permitted.


---
**Implementation entry requirement:** Complete requirement/scenario traceability, including detailed authentication precedence and revocation cases, remains to be established against Master §15.11. Resolve any mandatory gap not defined in the current corpus before the affected package starts. No implementation acceptance is implied.

## Support integration

Restricted branded pre-login assistance is independently governed by Group 15. It neither replaces authentication/recovery proof nor permits account discovery, cross-host session transfer, credential reset, device bypass or protected-owner recovery. Preserve existing independently known canonical entry; normal indirect-customer support cannot redirect to platform identity. Apply the canonical [Group 15 Support contract](../Group-15/15-Support-Service-Desk-and-Ticket-Management.md).
