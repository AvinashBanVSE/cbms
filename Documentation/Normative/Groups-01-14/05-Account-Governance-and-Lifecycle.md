# CBMS — Group 05: Account Governance and Lifecycle

**Status:** Partial reconstructed approved semantic baseline; original decision-level completeness not established.  
**Scope:** Formal Group-wise Concept Review beginning 2 December 2026.  
**Authority:** Recovered decision memory, with the independent account and ownership boundaries of Groups 02–04.

**Handoff status (5 December 2026):** Approved concepts are represented to the extent supported by the source-coverage statement in this file. For the status and limits of this 15-document review package, see [Group 14 — Documentary handoff boundary](14-Development-Standards-and-Final-Acceptance.md#documentary-handoff-boundary). This reference does not replace the existing repository SSOT or authorize new concepts or application development.

## 1. Designated administrative accounts

- Exactly one protected installation-bound Main Portal Administrative Account; exactly one Designated Provider Administrative Account for each Sub-Portal; exactly one Designated Customer Administrative Account for each Organization.
- No independent designated administrative account category for a Distributor or Shop. Its users belong to the Organization Customer context.
- A designation is associated with an eligible existing User Account, distinct from account context, authentication credential and Legal Ownership.
- Designation and Legal Ownership are independent. Ownership Registry must not determine designation, recovery authority or account eligibility. Designation must not be interpreted as a general grant of permissions or cross-entity authority.
- Main Portal, Provider and Customer administrative governance remain independently bounded by their respective approved contexts and applicable authorization.

## 2. Designation replacement and lockout protection

- Replacement of a required designated account must be an atomic, integrity-preserving operation. Do not leave a required designation without an eligible account or permit more than the allowed cardinality.
- Separate the designation change from independent credential, role, permission, account-state and ownership changes. A designation operation is not an implicit authorization to modify those objects.
- Preserve independent authorized recovery paths and guard against administrative lockout. Security action against a compromised account must remain possible without creating uncontrolled recovery authority.
- Recovery or replacement does not bypass the centralized authorization boundary or cross-context isolation. Preserve actor, reason, history and audit; handle concurrent modifications safely.

## 3. Existing-account credential recovery

- Distinguish self-service recovery from authorized administrative recovery and from initial credential establishment (Group 04).
- Existing-account recovery is limited to the exact eligible account and context, with applicable authorization, proof and security requirements. It must not provide access to a different account or business context.
- Administrative recovery may use the approved temporary-password delivery mechanism (one-time display to the authorized Administrator for secure delivery), rather than treating Group 04's initial setup email-only delivery requirement as a universal prohibition. Permanent passwords are not disclosed.
- Recovery is not itself MFA bypass, role assignment, designation replacement, device activation or an account-state restoration operation.
- Do not use a recovery operation to grant unrelated account privileges, expand scope, or create authority by virtue of ownership.

## 4. User Account lifecycle

The recovered initial state is **Pending Verification**, not the commercial Subscription state Pending Activation.

| State | Recovered meaning |
|---|---|
| Pending Verification | Initial account verification/setup is outstanding |
| Active | Account operational subject to applicable independent controls |
| Locked | Account locked under applicable account-security controls |
| Suspended | Account subject to authorized suspension |
| Deactivated | Account deactivated |
| Terminated | Final account state |

These are User Account states, not Business Entity states, device activation states, authentication session states or Ownership states. Terminated must not be revived. Authentication, session revocation, credential recovery and account lifecycle operations must preserve their independently approved eligibility and authorization conditions.

## 5. Cross-group acceptance focus

Verify one designated account per applicable context, independent account identity and ownership, atomic replacement, inability to acquire foreign context authority, protected administrative recovery, prevention of accidental lockout, exact account-state constraints, and independent credential/MFA/session governance. Capacity treatment is in Group 11; it does not confer account operation or recovery authority.

### Secure error disclosure — applicable common contract

Self-service recovery and administrative recovery must not reveal protected account existence, state, administrator designation, verified destination, MFA enrollment or recovery eligibility to an unverified or unauthorized requester. Deliver recovery/security communications only under the approved recipient and proof contracts. An authorized actor may receive permitted actionable information for the authorized account; UI wording must not invent a successful recovery or delivery. Lockout protection and recovery authority remain unchanged. Apply [Group 14 — Secure Error Disclosure Contract](14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) and [Group 10 — error disclosure boundary](10-Sensitive-Data-Classification-and-Protection.md#error-disclosure-boundary). Verification is included in the applicable operation acceptance evidence; no new lifecycle, permission or business rule is created.


### Backend architecture integration

Identity & Account Governance owns account lifecycle, administrator designation and recovery authority; Authentication & Security owns the corresponding credential and session mechanisms. Coordinate the approved cross-domain operation and consistency boundary through authoritative contracts. Do not introduce new lifecycle or approval preconditions, bypass current authority or replace the existing administrative jurisdiction and lockout protections. Apply [Group 14 — Approved Backend Architecture Contract](14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) (including applicable BA.R and BA.S references). This is an implementation boundary, not a new business rule, lifecycle or permission.

### Domain and White Label integration

Hostname failure, suspension or release is independent of account lifecycle and does not itself terminate an account. Revalidate current eligible context and fence affected hostname-bound sessions/setup; independently authorized canonical recovery remains subject to existing safeguards. See [Domain and White Label Governance, §6](../Master/CBMS-Domain-and-White-Label-Governance.md#6-domain-lifecycle-and-complete-contract).


---
**Source coverage note:** The recovered decision memory confirms designation cardinalities, ownership independence, atomic replacement, recovery separation and the six-state User Account inventory. Eight original decision areas were reported, but the complete independently approved decision texts and exact transition/operation matrix could not be recovered. In particular, exact replacement/recovery authority by actor and target, all account-state-specific self-service and administrative recovery rules, lockout protection exceptions, and exact transition preconditions require the original approved conversation. They are not silently inferred from repository or agent reports. This document is not a complete final Group 05 rulebook.
