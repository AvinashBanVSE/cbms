# CBMS — Group 02: Ownership Model

**Status:** Reconstructed approved semantic baseline; original transcript completeness not certified.  
**Scope:** Formal Group-wise Concept Review beginning 2 December 2026.  
**Authority:** Recovered approved-decision conversation memory; independent review reference.

**Handoff status (5 December 2026):** Approved concepts are represented to the extent supported by the source-coverage statement in this file. For the status and limits of this 15-document review package, see [Group 14 — Documentary handoff boundary](14-Development-Standards-and-Final-Acceptance.md#documentary-handoff-boundary). This reference does not replace the existing repository SSOT or authorize new concepts or application development.

## 1. Decision 02.01 — Independent Business Ownership

- Organization, Distributor and Shop each have their own independent business ownership information. Ownership is not inherited from the structural Parent Organization.
- Owner sets for different business entities may be identical, overlap or be entirely different. Neither ownership equality nor inheritance is mandatory.
- Each business has its own Ownership Links and Ownership IDs connecting it to Owners. A business eligible for ownership requires at least one valid owner.
- Use a unified owner-set change model covering additions, removals, replacements and complete replacement of the owner set; enforce the minimum-owner invariant on the resulting set.
- A change to one entity's ownership does not automatically mutate ownership information of other entities. Structural hierarchy, service-provider relationship, Mapping and operational authority remain independent.

Example: Organization O may have Owners A and B, Distributor D may have A and C, and Shop S may have only E. These different sets are valid without ownership-based authorization or migration restrictions.

## 2. Decision 02.02 — Independent Owner Master

- Maintain an independent Owner Master with an immutable, unique Owner ID. Owner Type is Individual or an eligible Legal Entity.
- Official name and Owner Type are required. Additional legal identity information is recorded only as necessary.
- Never merge Owners solely because names match. Reuse an existing Owner ID only when identity is reliably established.
- The same Owner may be linked to multiple independent businesses, with separate Ownership Links.
- Correcting or updating information for the same Owner does not create a new Owner ID or constitute an ownership transfer. Changing the owner set is an independent ownership change.
- Preserve identity and history with referential integrity.

## 3. Decision 02.03 — Ownership Registry write authority and governed reading

- Ownership Registry is reference/informational information only.
- All Owner Master creation and updates and all Ownership Link writes are restricted to authorized Main Portal users. This is a backend-enforced Stable Core boundary.
- Sub-Portal access is governed read-only within its permitted scope; it cannot create or mutate registry information.
- An Organization's principal administrator may have consolidated governed read-only access across its own Organization. This does not extend to other Organizations or permit mutation.
- Apply independent data access, scope, permission and audit controls. Ownership itself does not provide reading authority.

## 4. Decision 02.04 — No ownership operational lifecycle

- Ownership is informational; neither Owner nor Ownership Link has an operational suspension, deactivation, reactivation or comparable status lifecycle.
- The eligibility to update registry information is independent of the Business Entity's operational state. Authorized Main Portal users may correct or update ownership information at any time.
- A registry update has no automatic effect on business state, structural hierarchy, scope, permissions or any independent system.
- Preserve necessary change history and audit. Do not equate a registry change with a Business Entity Lifecycle Operation.

## 5. Decision 02.05 — Common informational model across contexts

- Apply the same informational registry model across applicable contexts, including any distinction between an administrator and a business owner.
- Ownership does not establish platform authority, provider relationships, administrative accounts, scope or permissions.
- There is no separate owner operational lifecycle or special ownership-derived workflow. Common identity, history, authorization and integrity rules apply.
- A login User Account and an ownership record are wholly distinct.

## 6. Decision 02.06 — Complete separation from User Account Management

- Owner Master, Ownership Link and User Account are independent concepts with distinct Owner ID, Ownership ID and User ID.
- An Owner need not possess a login User Account. A User Account need not represent an Owner.
- Ownership does not create credentials, roles, permissions, scope, delegation, administrative designation, recovery authority or account eligibility.
- Ownership must never be an input that grants or determines authentication, authorization, permission, delegation or eligibility. No owner-linked authority eligibility is permitted.
- Account lifecycle, account recovery, designated administrative accounts and legal ownership are separately governed. Changes in one do not automatically change the others.

## 7. Decision 02.07 — Ownership history, integrity and correction

- Maintain current ownership information with necessary Ownership Change History. History is a domain record, separate from the comprehensive Audit Trail.
- Preserve prior ownership information and change evidence without destructively rewriting history. Govern historical read access.
- Validate Owner ID, Business ID, link integrity and duplicate prevention. The required owner set is valid independently for each business.
- Different owner sets are valid; differences do not block migration, normal operations or authorization. Ownership is not a service-provider migration predicate.
- Only authorized Main Portal users correct registry data and links.

## 8. Integrated verification

| Boundary | Expected behavior |
|---|---|
| Owner information correction | Same verified Owner ID retained |
| Business ownership change | Only targeted business's links change |
| Owner has no User Account | Valid |
| User owns no business | Valid |
| Sub-Portal or Organization write | Not authorized |
| Business suspended, deactivated or closed | No ownership lifecycle transition; authorized registry updates remain independent |
| Service-provider migration | Ownership differences not an eligibility predicate |
| Owner set changes | No automatic account, scope or permission changes |

Verify uniqueness, minimum owner set, atomic replacement and cross-entity isolation as applicable. Do not treat any runtime evidence as established merely by documenting these rules.

### Secure error disclosure — applicable common contract

Owner searches, duplicate-identity checks, ownership changes and history retrieval shall not disclose an inaccessible Owner ID, legal identity, owner set, ownership association or other entity’s records through an error or validation response. Authorized ownership operators may receive necessary permitted field guidance. Ownership never grants account or diagnostic authority. Apply [Group 14 — Secure Error Disclosure Contract](14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) and [Group 10 — error disclosure boundary](10-Sensitive-Data-Classification-and-Protection.md#error-disclosure-boundary). Verification is included in the applicable operation acceptance evidence; no new lifecycle, permission or business rule is created.


### Backend architecture integration

Business Ownership retains the independent Owner Master, Ownership Links and history. Use its authorized write contracts and controlled reads; ownership is not an authorization fact that grants authority. Preserve Main Portal exclusive write authority, informational semantics and absence of an operational ownership lifecycle. Apply [Group 14 — Approved Backend Architecture Contract](14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) (including applicable BA.R and BA.S references). This is an implementation boundary, not a new business rule, lifecycle or permission.


---
**Source coverage note:** Decision memory records seven approved decision areas (02.01–02.07), including rule groups of 12, 13, 15, 7, 6, 12 and 10 rules. The complete verbatim original numbered corpus was not retrieved; this document consolidates the recovered semantics without inventing missing subrules or certifying 75/75 literal traceability.
