# CBMS — Group 03: Account Binding Model

**Status:** Current normative requirements. Apply with the authoritative Master and complete applicable requirement and scenario coverage before implementation.

**Authoritative reference:** [Master §15](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#15-user-account-lifecycle-and-initial-credential-establishment) — Canonical account and binding semantics; see also Master §3.15.


**Approved initial administrative authority cross-impact.** Account provisioning must apply [Master §15.13](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1513-initial-administrative-authority-default-administrative-roles-and-business-entity-provisioning-governance-approved). The protected Owner, Provider and Customer initial accounts retain the three exclusive contexts; Distributor/Shop administrative role holders are eligible Organization accounts. No new account tier or Ownership-derived grant. Verify exact initial binding, association and atomic provisioning.

## 1. Final architecture

Maintain a single authoritative User identity master and common authentication mechanism, with separate account binding tables for independent account contexts (approved Option A). Each User Account has an exclusive authoritative binding; account context is not inferred from the user's name, ownership, session or a caller-supplied context.

The three account contexts are:

| Context | Account binding |
|---|---|
| Main Portal | Main Portal account context |
| Sub-Portal | Service Provider account context, bound to the applicable Sub-Portal |
| Organization | Customer account context, bound to the applicable Organization |

Distributor and Shop users operate through the applicable Organization customer context. A Distributor or Shop does not create a separate fourth or fifth top-level account context.

## 2. Identity and exclusivity

- One account has one exclusive authoritative context. A contradictory Main Portal, Provider or Customer binding is invalid.
- A natural person may participate in different Organizations only through separate eligible accounts, separate credentials, distinct User Codes and their own verified contact identifiers. The mandatory Email and any registered optional Mobile Number cannot be reused across that person's Organization-specific accounts (Master §3.15.1). Do not collapse those accounts into a common login identity on the basis of the same person or ownership; this rule does not redefine Main Portal or Provider personnel governance.
- Context exclusivity must be enforced by authoritative backend validation and data integrity. Do not accept ambiguous bindings or infer scope from an alternative account context.
- User Code is a distinct system-generated, immutable, portal-wide unique account identifier; approved six-character format AA0000 (two uppercase English letters and four decimal digits). No manual selection, replacement or reuse after termination. Verify collision-safe allocation and safe exhaustion of the finite 6,760,000-code namespace (Master §3.15.2); it is not a secret or authority grant. Authentication rules are governed by Group 04.
- Main Portal, Provider and Customer authentication use the common mechanism with strict context isolation; the shared identity model does not provide cross-context authority.

## 3. Independent authority and administrative governance

- Account binding is not Permission, Scope, Delegation, Legal Ownership or commercial entitlement.
- Roles and authorization are evaluated independently within the proper context; a Provider account is not an Organization Customer account.
- The designation of administrative accounts, recovery and account lifecycle are governed independently by Group 05. Do not use Ownership Registry as a condition for account binding, credentials, administrative designation or recovery.
- The common logical credential-setup persistence model is governed by Group 04, with strict exact-account/context binding and one active initial setup per account. It does not merge account contexts.

## 4. Integrity and acceptance focus

Verify exclusive binding, eligible entity kind/context, no contradictory binding, no ambiguous authentication routing, independent account lifecycle, exact context authorization and cross-Organization isolation. Preserve valid account identity and do not assign authority through ownership, Mapping, provider relationship or subscription entitlement. The approved logical separation does not itself specify every physical migration, table column or implementation detail; code conformity remains a separate obligation.

### Account binding operation acceptance

Apply Master §§3.15, 15.1, 15.4 and 15.12 together with Groups 04–05. Account Binding is an exclusive context identity, not a separately approved operational lifecycle. The User Account lifecycle and independently governed associations, sessions and credentials apply; do not introduce a binding activation or transfer state.

| Logical operation | Preconditions / authority | Required effect and acceptance |
|---|---|---|
| Provision ordinary User Account and binding | Exact eligible context and authorized provisioner under applicable Group 05/Master governance | Create one User identity with one exclusive binding and immutable unique User Code; reject no binding, contradictory binding, wrong entity kind, unauthorized target or partial commit |
| Allocate User Code | Central allocation for eligible new account | Exact AA0000 format, portal-wide collision-safe non-reusable identity; reject caller-selected or malformed code; exhaust namespace safely without format change |
| Establish initial credential | Exact existing account/context and approved Group 04 setup | No alternate context, normal access before required verification, or reset of code; proof/session replacement cannot affect another account |
| Authenticate and establish trusted context | Same User Code, enabled identifier, password and applicable MFA plus client/state controls | Resolve one authoritative context; reject mismatched identifier/account, contradictory bindings and caller-selected foreign context |
| Associate eligible Distributor/Shop | Separately authorized Customer account association within its own Organization | Independent association and scope; no fourth/fifth binding, new User Master or authority by association alone |
| Provision account for same person in another Organization | Independently eligible new account and own distinct verified contact identifiers | New identity, credentials and User Code; reject reused account and prohibited contact reuse; no cross-Organization session or scope |
| Account termination | Authorized exact Group 05 operation | Preserve User identity/code/history; invalidate applicable access as specified by Group 05; no binding reuse for a returning individual |
| Protected installation binding | Exact bounded INS console authority | Atomically establish the installation-bound Main Portal Owner binding; no ordinary staging account or later bootstrap replacement |
| Read account or binding information | Independent exact permission/context and disclosure authority | No enumeration, foreign context or internal physical binding details in unauthorized output |

Test the positive and negative identity/context cases, concurrent competing creation or collision, transaction rollback, current state/proof admission and exact authorization at every applicable entry point. Physical table design must enforce the already approved separate binding architecture, not replace it with a context field or inferred binding.

### Secure error disclosure — applicable common contract

Account lookup, User Code routing, context binding, uniqueness and registration failures shall not disclose a protected account, identifier, binding, tenant, provider or alternative account context. Keep the exclusive account model and approved identifier semantics unchanged; do not expose internal binding-table names or conflicting record identifiers. Apply [Group 14 — Secure Error Disclosure Contract](14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) and [Group 10 — error disclosure boundary](10-Sensitive-Data-Classification-and-Protection.md#error-disclosure-boundary). Verification is included in the applicable operation acceptance evidence; no new lifecycle, permission or business rule is created.


### Backend architecture integration

Identity & Account Governance owns identity and exclusive account binding. Trusted execution context must be established from authoritative bindings, not client-supplied tenant identifiers or stale job facts. Apply explicit context isolation, logical data ownership, database integrity and applicable table-wise RLS review; no change to account exclusivity or approved binding model. Apply [Group 14 — Approved Backend Architecture Contract](14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) (including applicable BA.R and BA.S references). This is an implementation boundary, not a new business rule, lifecycle or permission.

### Domain and White Label integration

An exact active Custom Hostname supplies a restricted entry context only. The owning Sub-Portal or Organization is resolved server-side; independent Provider and Customer Account Bindings and one Organization Customer Account Context remain authoritative. Distribution Units and Shops do not acquire separate Account Contexts. Apply [Domain and White Label Governance, §5](../Master/CBMS-Domain-and-White-Label-Governance.md#5-entry-context-authentication-authorization-and-white-label).


---
**Implementation entry requirement:** Complete requirement/scenario traceability and physical binding constraints require G0 review; use the current Master and this Group. Resolve any mandatory gap not defined in the current corpus before the affected package starts. No implementation acceptance is implied.

## Support integration

Support requester, agent and participant use existing exclusive Main Portal, Provider or Customer Account Contexts; there is no new support account type or Distributor/Shop context. Restricted intake is not an account binding or normal session. Apply the canonical [Group 15 Support contract](../Group-15/15-Support-Service-Desk-and-Ticket-Management.md).

## Session management integration

Session records bind the exact exclusive account, not a natural person, selected unit or provider relationship. Every eligible account has own-session security management. Distributor/Shop association creates neither an independent account nor an account-wide administrator grant. Apply [Group 04 — Central Session and Token Management](04-Authentication-and-Security.md#8-decision-0408--central-session-and-token-management-0408-a).

## Protected first installation

Apply [Group 04 §11](04-Authentication-and-Security.md#11-decision-0410--protected-first-installation) for prospective reserved identity, non-serving preparation and atomic singleton/Owner exclusive binding and designation. No staging account, console operator or deployment secret grants an ordinary Account Context or role. Installed terminal; no owner replacement through bootstrap.

Apply [Master §15.4](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#154-authorized-user-provisioning-no-invitation-model) and [§15.15](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1515-sub-portal-initialization-and-operational-configuration-governance-approved) to authenticated entity/account provisioning and the first Provider Account. No public or self-registration on any host or client; subsequent ordinary account creation uses existing authorized context and jurisdiction. No additional binding category.

Apply [Master §15.16](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1516-organization-initialization-and-operational-configuration-governance-approved) OIP.R001–R006,R013–R014 to exact Organization/Tenant Customer binding and initial designation by the authorized creator under IAP.R011, including eligible existing/new Organization account reuse for units. Preserve three exclusive contexts, authenticated creation and no independent child account context.

Apply [Master §15.17](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1517-business-unit-initialization-and-operational-configuration-governance-approved) BUI.R007–R011 to unit-owned role, eligible existing/new Customer account and exact working context. Context selection is not an account binding; no new context or duplicate account on reuse.
