# CBMS — Group 05: Account Governance and Lifecycle

**Status:** Current normative requirements. Apply with the authoritative Master and complete applicable requirement and scenario coverage before implementation.

**Authoritative reference:** [Master §15.12](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1512-final-group-05-administrative-account-lifecycle-and-recovery-baseline) — Exact designation jurisdiction, account-state transitions, self-service and administrative recovery, lockout protection and recovery persistence.


**Approved initial administrative authority cross-impact.** Apply [Master §15.13](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1513-initial-administrative-authority-default-administrative-roles-and-business-entity-provisioning-governance-approved) to initial designation, explicit role/scope/grant provisioning, administrative readiness and lockout. Designation alone remains no grant; protected Owner is the sole Super Administrator. Ordinary replacement does not automatically transfer unrelated Roles or scope; verify an effective administrative/recovery path under §15.12.7. Distributor/Shop role holders remain Organization accounts, not designated account categories.

## 1. Designated administrative accounts

- Exactly one protected installation-bound Main Portal Administrative Account, established only by [Group 04 §11](04-Authentication-and-Security.md#11-decision-0410--protected-first-installation); exactly one Designated Provider Administrative Account for each Sub-Portal; exactly one Designated Customer Administrative Account for each Organization.
- No independent designated administrative account category for a Distributor or Shop. Its users belong to the Organization Customer context.
- A designation is associated with an eligible existing User Account, distinct from account context, authentication credential and Legal Ownership.
- Designation and Legal Ownership are independent. Ownership Registry must not determine designation, recovery authority or account eligibility. Designation must not be interpreted as a general grant of permissions or cross-entity authority.
- Main Portal, Provider and Customer administrative governance remain independently bounded by their respective approved contexts and applicable authorization.

## 2. Designation replacement and lockout protection

- Replacement of a required designated account must be an atomic, integrity-preserving operation. Do not leave a required designation without an eligible account or permit more than the allowed cardinality. Initial designation is through complete authorized provisioning under Master IAP.R011: Main Portal creates the first Provider designation, and authorized Main Portal or eligible Sub-Portal creates the first Customer designation within the exact new Organization operation; no separate Main Portal action is required for the Provider path. This confers no subsequent Customer authority; regular replacement may be performed by an authorized Main Portal User or the current corresponding Designated Provider/Customer Administrative Account for its own entity only (Master §15.12.1–15.12.2). This special local replacement authority is nondelegatable and is not obtained from an ordinary Role or Permission. Require eligible Active successor, exact current designation/context, secure actor reauthentication, applicable MFA, Permission, Scope and configured approval. Provider–Customer or sibling relationships do not transfer designation authority.
- Separate the designation change from independent credential, role, permission, account-state and ownership changes. A designation operation is not an implicit authorization to modify those objects.
- Preserve independent authorized recovery paths and guard against administrative lockout. Security action against a compromised account must remain possible without creating uncontrolled recovery authority.
- Recovery or replacement does not bypass the centralized authorization boundary or cross-context isolation. Preserve actor, reason, history and audit; handle concurrent modifications safely.

## 3. Existing-account credential recovery

- Distinguish self-service recovery from authorized administrative recovery and from initial credential establishment (Group 04).
- Existing-account recovery is limited to the exact eligible account and context, with applicable authorization, proof and security requirements. It must not provide access to a different account or business context.
- Administrative recovery may use the approved temporary-password delivery mechanism (one-time display to the authorized Administrator for secure delivery), rather than treating Group 04's initial setup email-only delivery requirement as a universal prohibition. Permanent passwords are not disclosed.
- Protected Owner recovery applies only to the existing installed account, cannot create a replacement or reopen bootstrap, and remains independent of emergency session revocation. Recovery is not itself MFA bypass, role assignment, designation replacement, device activation or an account-state restoration operation. Apply the locked protected Owner credential requirements of Master §§15.11.2,15.11.5 on all applicable recovery paths; forgotten-code retrieval is the separate non-mutating INS.R023 console operation, not a new recovery mode.
- Do not use a recovery operation to grant unrelated account privileges, expand scope, or create authority by virtue of ownership.

### Recovery jurisdiction and state eligibility

Apply the exact Master §15.12.4–15.12.8 contract. Self-service recovery is limited to eligible Active or Locked normal accounts; Locked remains Locked. Protected Main Portal Owner self-service is prohibited. Use User Code, enabled same-account identifier, verified recovery destination, approved OTP and verification of the existing MFA authenticator whenever one is enrolled (including voluntarily enabled Optional MFA), and restricted recovery session. Delivered OTP cannot substitute for TOTP. Default self-service and Email OTP recovery enabled; SMS/WhatsApp OTP recovery disabled by default. No new destination, normal session or URL.

| Administrative recovery target | Authorized jurisdiction |
|---|---|
| Protected Main Portal Owner | Authorized VPS console only, existing account only |
| Main Portal Regular User | Authorized Main Portal User |
| Designated Provider or Customer Administrative Account | Authorized Main Portal User exclusively |
| Regular Provider User | Authorized Main Portal User or eligible same-Sub-Portal Administrator |
| Regular Customer User, including Distributor/Shop-associated account | Authorized Main Portal User or eligible same-Organization Administrator within applicable Scope |

Administrative recovery is eligible for Active, Locked, Suspended and Deactivated accounts, preserving their state. Pending Verification uses initial setup; Terminated is prohibited. Enforce independent Permission, Scope, secure actor proof, applicable MFA and configured approval, exact target, reason and approved target verification; no administrative self-recovery. Verification of the real person's identity is the responsible business's internal matter; do not impose or track identity-verification methods, documents, workflow, status or attestation in the application (Master §15.9). Retain mandatory non-secret recovery audit. Apply actual credential/proof/session/User-bound activation invalidation, independent Tenant Desktop Activation preservation and required security communication under Group 12. Existing protected Owner console recovery remains governed by Master §15.9; it may explicitly perform the separately governed selected restoration action but does not restore automatically.

### Authenticator-loss recovery

Under Master §15.12.6, loss of an enrolled authenticator requires authorized Administrative Recovery in the applicable jurisdiction above; password or delivered OTP alone or together cannot reset it through self-service. Permanently invalidate the old authenticator and require restricted enrollment and verification of a new authenticator by the intended User before normal access. Previously enrolled Optional MFA must be re-enrolled; Mandatory MFA remains mandatory. Do not expose the new authenticator secret to the administrator. Combined password/authenticator recovery satisfies both purposes independently. No backup recovery codes, emergency credentials or bypass are introduced.

## 4. User Account lifecycle

The initial state is **Pending Verification**, not the commercial Subscription state Pending Activation.

| State | Meaning |
|---|---|
| Pending Verification | Initial account verification/setup is outstanding |
| Active | Account operational subject to applicable independent controls |
| Locked | Account locked under applicable account-security controls |
| Suspended | Account subject to authorized suspension |
| Deactivated | Account deactivated |
| Terminated | Final account state |

The exact allowed non-self transitions under Master §15.12.3 are:

| From | Allowed destinations |
|---|---|
| Pending Verification | Active, Terminated |
| Active | Locked, Suspended, Deactivated, Terminated |
| Locked | Active, Suspended, Deactivated, Terminated |
| Suspended | Active, Deactivated, Terminated |
| Deactivated | Active, Terminated |
| Terminated | None |

Verify all fifteen transitions and all forbidden edges, exact actor/context, configured approval, proof prerequisites, reason, state/time ordering, lockout protection, history and concurrency. Pending Verification → Active requires completed approved verification/setup. Suspension/Deactivation invalidate applicable sessions/tokens and User-bound activations, preserve associations and independent Tenant Desktop Activations; Termination also revokes credentials/authenticators, ends User–Business Associations and preserves User ID, User Code and history. Recovery does not itself restore Active.

These are User Account states, not Business Entity states, device activation states, authentication session states or Ownership states. Terminated must not be revived. Authentication, session revocation, credential recovery and account lifecycle operations must preserve their independently approved eligibility and authorization conditions.

### State-operation applicability and recovery persistence

Use Master §§15.12.3–15.12.8. "Eligible" requires exact applicable actor, context, state, proof, reason, scope, configured approval and other independent guards; the protected Owner and designated-account restrictions above remain controlling. A state column is never a permission grant.

| Operation | Pending Verification | Active | Locked | Suspended | Deactivated | Terminated |
|---|---|---|---|---|---|---|
| Complete required initial setup and verification | Eligible → Active | No | No | No | No | No |
| Normal authentication / admission | No | Eligible | No | No | No | No |
| Lock under account-security rules | No | Eligible → Locked | No | No | No | No |
| Restore/unlock by authorized lifecycle operation | No | No | Eligible → Active | Eligible → Active | Eligible → Active | No |
| Suspend | No | Eligible → Suspended | Eligible → Suspended | No | No | No |
| Deactivate | No | Eligible → Deactivated | Eligible → Deactivated | Eligible → Deactivated | No | No |
| Terminate | Eligible | Eligible | Eligible | Eligible | Eligible | No |
| Self-service password recovery (eligible normal account) | No | Eligible, state unchanged | Eligible, remains Locked | No | No | No |
| Administrative recovery (exact jurisdiction) | Initial setup instead | Eligible, state unchanged | Eligible, state unchanged | Eligible, state unchanged | Eligible, state unchanged | No |
| Designation successor eligibility | No | Eligible under §2 | No | No | No | No |
| Governed identity/history view | Independently authorized | Independently authorized | Independently authorized | Independently authorized | Independently authorized | Independently authorized |
| Revive terminal identity | No | No | No | No | No | No |

A required designated account cannot be terminated before authorized atomic replacement. A compromised designated account may be suspended while preserving an independent authorized recovery path. Assess the effective administrative/recovery outcome of relevant designation, account, Role, Permission, Scope and authentication-policy changes; reject loss of the required recovery path transactionally, not by granting substitute authority. Do not require a compromised account to remain Active. Apply Master §15.12.7, including the protected Owner's ordinary non-replaceability.

The existing approved Unified Logical Recovery Persistence and Central Recovery Service under Master §15.12.8 are mandatory. Initial setup and recovery are independent purposes and lifecycles. Bind every recovery process to the exact User Account, Account Context and purpose; allow at most one active Credential Recovery Process per account. Combined password/authenticator recovery must satisfy both independent purposes. Authorized replacement atomically invalidates earlier recovery credentials/sessions without resetting OTP controls, approval or blocking. Completion, replacement and invalidation are concurrency-safe. Preserve necessary non-secret audit/evidence; apply Group 13 security-material cleanup rather than indefinite retention. Protected Owner recovery remains console-only and installation-bound without mandating another physical persistence table.

For each allowed transition and each prohibited operation verify actual actor/context, effective current state, proof/approval, lockout protection and durable outcome. For recovery verify both eligible paths, every ineligible state/jurisdiction, simultaneous replacement/completion, old proof and token rejection, independent Tenant Desktop Activation preservation and required secret-free communication. For designation verify competing successor changes, termination-before-replacement denial and compromised-account suspension with a valid independent path. No recovery or designation effect rewrites Ownership or grants ordinary business access.

## 5. Cross-group acceptance focus

Verify one designated account per applicable context, independent account identity and ownership, atomic replacement, inability to acquire foreign context authority, protected administrative recovery, prevention of accidental lockout, exact account-state constraints, and independent credential/MFA/session governance. Capacity treatment is in Group 11; it does not confer account operation or recovery authority.

### Secure error disclosure — applicable common contract

Self-service recovery and administrative recovery must not reveal protected account existence, state, administrator designation, verified destination, MFA enrollment or recovery eligibility to an unverified or unauthorized requester. Deliver recovery/security communications only under the approved recipient and proof contracts. An authorized actor may receive permitted actionable information for the authorized account; UI wording must not invent a successful recovery or delivery. Lockout protection and recovery authority remain unchanged. Apply [Group 14 — Secure Error Disclosure Contract](14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) and [Group 10 — error disclosure boundary](10-Sensitive-Data-Classification-and-Protection.md#error-disclosure-boundary). Verification is included in the applicable operation acceptance evidence; no new lifecycle, permission or business rule is created.


### Backend architecture integration

Identity & Account Governance owns account lifecycle, administrator designation and recovery authority; Authentication & Security owns the corresponding credential and session mechanisms. Coordinate the approved cross-domain operation and consistency boundary through authoritative contracts. Do not introduce new lifecycle or approval preconditions, bypass current authority or replace the existing administrative jurisdiction and lockout protections. Apply [Group 14 — Approved Backend Architecture Contract](14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) (including applicable BA.R and BA.S references). This is an implementation boundary, not a new business rule, lifecycle or permission.

### Domain and White Label integration

Hostname failure, suspension or release is independent of account lifecycle and does not itself terminate an account. Revalidate current eligible context and fence affected hostname-bound sessions/setup; independently authorized canonical recovery remains subject to existing safeguards. See [Domain and White Label Governance, §6](../Master/CBMS-Domain-and-White-Label-Governance.md#6-domain-lifecycle-and-complete-contract).


---
**Implementation entry requirement:** Use the exact lifecycle and authority in Master §15.12; complete operation/scenario traceability before delivery. Resolve any mandatory gap not defined in the current corpus before the affected package starts. No implementation acceptance is implied.

## Support integration

Apply current account eligibility, revocation, authorized representative and restricted support purpose boundaries under Group 15; no terminated account access, no normal session via support intake, no new administrative recovery or designation authority. Ineligible agent access ends immediately and eligible work is requeued without SLA reset. Apply the canonical [Group 15 Support contract](../Group-15/15-Support-Service-Desk-and-Ticket-Management.md).

## Session management integration

Apply the exact credential/account/device/session invalidation and lock boundaries in Group 04. Administrative session revocation is distinct from credential recovery, account suspension, designation and independent device activation. Protected Main Portal Owner self-management and authorized console-only emergency revocation preserve the protected identity and independent recovery path. No ordinary administrator or bulk operation may revoke protected owner sessions. Apply [Group 04 — Central Session and Token Management](04-Authentication-and-Security.md#8-decision-0408--central-session-and-token-management-0408-a).

Apply [Master §15.4](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#154-authorized-user-provisioning-no-invitation-model) and [§15.15 SPI.R003,R015](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1515-sub-portal-initialization-and-operational-configuration-governance-approved) to Main Portal-exclusive initial Provider provisioning and subsequent authorized authenticated account administration. Preserve designation replacement, exclusive designated-account administrative recovery and independent lockout protection. Provider entity state under [Master §13.11](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1311-sub-portal-independent-operational-lifecycle-approved) is not an account-state transition.

Apply [Master §15.16](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1516-organization-initialization-and-operational-configuration-governance-approved) OIP.R004–R006,R013–R014,R018 to independent complete initial Customer designation under IAP.R011, eligible unit-role holders, independent account lifecycle, authorized replacement and recovery. Preserve Main Portal-exclusive designated-account administrative recovery and current lockout protection; entity cascade is not an automatic account-state transition.

Apply [Master §15.17](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1517-business-unit-initialization-and-operational-configuration-governance-approved) BUI.R007–R012,R019 to eligible unit role holders, exact administrative/recovery jurisdiction, whole affected-scope guards and lockout protection. Unit entity state does not itself set account-wide state.

Apply [Master §13.9](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#139-closure-preconditions) AR-03 to committed Draft/Pending Verification entity closure: fence affected normal access and preserve account/designation history; do not automatically terminate an account or remove its designation. Existing required-designation replacement, recovery and lockout safeguards remain binding. No independent retirement exception or account-state transition is inferred from closure.
