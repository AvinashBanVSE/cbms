# CBMS — Group 03: Account Binding Model

**Status:** Reconstructed approved semantic baseline; original transcript completeness not certified.  
**Scope:** Formal Group-wise Concept Review beginning 2 December 2026.  
**Authority:** Recovered Group 03 approval memory, interpreted together with approved Group 02 and Group 05 boundaries.

**Handoff status (5 December 2026):** Approved concepts are represented to the extent supported by the source-coverage statement in this file. For the status and limits of this 15-document review package, see [Group 14 — Documentary handoff boundary](14-Development-Standards-and-Final-Acceptance.md#documentary-handoff-boundary). This reference does not replace the existing repository SSOT or authorize new concepts or application development.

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
- A natural person may participate in different Organizations only through separate eligible accounts and their own contact identifiers. Do not collapse those accounts into a common login identity on the basis of the same person or ownership.
- Context exclusivity must be enforced by authoritative backend validation and data integrity. Do not accept ambiguous bindings or infer scope from an alternative account context.
- User Code is a distinct account authentication identifier; approved six-character format AA0000 (two letters and four digits). Authentication rules are governed by Group 04.
- Main Portal, Provider and Customer authentication use the common mechanism with strict context isolation; the shared identity model does not provide cross-context authority.

## 3. Independent authority and administrative governance

- Account binding is not Permission, Scope, Delegation, Legal Ownership or commercial entitlement.
- Roles and authorization are evaluated independently within the proper context; a Provider account is not an Organization Customer account.
- The designation of administrative accounts, recovery and account lifecycle are governed independently by Group 05. Do not use Ownership Registry as a condition for account binding, credentials, administrative designation or recovery.
- The common logical credential-setup persistence model is governed by Group 04, with strict exact-account/context binding and one active initial setup per account. It does not merge account contexts.

## 4. Integrity and acceptance focus

Verify exclusive binding, eligible entity kind/context, no contradictory binding, no ambiguous authentication routing, independent account lifecycle, exact context authorization and cross-Organization isolation. Preserve valid account identity and do not assign authority through ownership, Mapping, provider relationship or subscription entitlement. The approved logical separation does not itself specify every physical migration, table column or implementation detail; code conformity remains a separate obligation.

### Secure error disclosure — applicable common contract

Account lookup, User Code routing, context binding, uniqueness and registration failures shall not disclose a protected account, identifier, binding, tenant, provider or alternative account context. Keep the exclusive account model and approved identifier semantics unchanged; do not expose internal binding-table names or conflicting record identifiers. Apply [Group 14 — Secure Error Disclosure Contract](14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) and [Group 10 — error disclosure boundary](10-Sensitive-Data-Classification-and-Protection.md#error-disclosure-boundary). Verification is included in the applicable operation acceptance evidence; no new lifecycle, permission or business rule is created.


### Backend architecture integration

Identity & Account Governance owns identity and exclusive account binding. Trusted execution context must be established from authoritative bindings, not client-supplied tenant identifiers or stale job facts. Apply explicit context isolation, logical data ownership, database integrity and applicable table-wise RLS review; no change to account exclusivity or approved binding model. Apply [Group 14 — Approved Backend Architecture Contract](14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) (including applicable BA.R and BA.S references). This is an implementation boundary, not a new business rule, lifecycle or permission.

### Domain and White Label integration

An exact active Custom Hostname supplies a restricted entry context only. The owning Sub-Portal or Organization is resolved server-side; independent Provider and Customer Account Bindings and one Organization Customer Account Context remain authoritative. Distribution Units and Shops do not acquire separate Account Contexts. Apply [Domain and White Label Governance, §5](../Master/CBMS-Domain-and-White-Label-Governance.md#5-entry-context-authentication-authorization-and-white-label).


---
**Source coverage note:** The formal Group 03 acceptance retained Option A, shared identity/authentication and exclusive contexts, including separate accounts/contact identifiers across Organizations. Complete original decision numbering, all detailed storage constraints and exact original approval messages were not recovered. No physical table or implementation claims are derived from repository documentation.
