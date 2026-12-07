# CBMS — Group 02: Ownership Model

**Status:** Current normative requirements. Apply with the authoritative Master and complete applicable requirement and scenario coverage before implementation.

**Authoritative reference:** [Master §5](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#5-business-entity-and-ownership-model) — Canonical ownership and independent authority boundaries; Owner Master and links under Group 02.


**Initial provisioning cross-impact.** [Master §15.13](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1513-initial-administrative-authority-default-administrative-roles-and-business-entity-provisioning-governance-approved) governs complete independent provisioning. Ordinary creation, activation, login and operations never require recorded Owner Sets or Ownership Links or a separate Main Portal action. Only authorized Main Portal performs independent registry writes; the protected first installation remains separately governed by INS. No subordinate registry write, fabricated owner, new approval floor or Ownership-derived access.

## 1. Decision 02.01 — Independent Business Ownership

- Organization, Distributor and Shop each have their own independent business ownership information. Ownership is not inherited from the structural Parent Organization.
- Owner sets for different business entities may be identical, overlap or be entirely different. Neither ownership equality nor inheritance is mandatory.
- Each business has its own Ownership Links and Ownership IDs connecting it to Owners. Ownership may remain unrecorded; initial establishment or change of a recorded set requires at least one valid Owner. Missing registry data never blocks ordinary creation, activation, login or operations. Under Master §5.3.1 the same independent informational model applies to Main Portal and Sub-Portal; ownership is not immutable after installation. Ownership records do not model equity, shares, percentages, investment, profit entitlement or economic interest.
- Use a unified owner-set change model covering additions, removals, replacements and complete replacement of the owner set; enforce the minimum-owner invariant for an established recorded set.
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
- All ordinary Owner Master creation and updates and all Ownership Link writes are restricted to authorized Main Portal users with applicable Permission, central Authorization and configured approval. This is a backend-enforced Stable Core boundary and cannot be delegated, inherited or overridden at subordinate levels. The separately authorized one-time console installation is bounded by Group 04 INS; it is not ordinary registry authority.
- Sub-Portal access is governed read-only within its permitted scope; it cannot create or mutate registry information.
- An Organization's principal administrator may have consolidated governed read-only access across its own Organization. Distributor and Shop have governed read-only access to their own permitted Ownership Information. This does not extend to other Organizations or permit mutation; common ownership must not disclose unrelated relationships or protected fields.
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
- Preserve prior ownership information and change evidence without destructively rewriting history. Govern historical read access. Keep unchanged Ownership Links during an atomic owner-set change; lifecycle snapshots, restoration and rollback must not overwrite later authorized ownership changes (Master §5.3–5.3.1).
- Validate Owner ID, Business ID, link integrity and duplicate prevention. A recorded owner set is validated independently for each business; an unrecorded set is not a failure of ordinary provisioning or readiness.
- Different or unrecorded owner sets are valid; neither differences nor missing registry data block ordinary creation, activation, login, migration, normal operations or authorization. Ownership is not a service-provider migration predicate.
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

Verify uniqueness, minimum owner set when recorded and absence of any ordinary provisioning or access dependency, atomic replacement and cross-entity isolation as applicable. Do not treat any runtime evidence as established merely by documenting these rules.

### Registry operation and authority acceptance

This matrix elaborates the approved §1–§7 and Master §5.3–5.3.1 rules. Owner and Ownership Link have no operational lifecycle, so a state-transition matrix is not applicable. Apply the common data-governance contract to retention and disposal, rather than treating it as registry-state management.

| Logical operation | Eligible ordinary actor / target | Required result and rejection boundary |
|---|---|---|
| Create Owner Master identity | Authorized Main Portal User | Distinct immutable Owner ID, required legal identity fields and reliable identity validation; no automatic merging by name or account creation |
| Correct existing Owner information | Authorized Main Portal User, exact Owner ID | Preserve same identity and existing links; reject substitution of another legal person, unauthorized fields or foreign scope |
| Establish or change Owner Set (add, remove, replace or replace all) | Authorized Main Portal User, exact Business ID | Validate resulting nonempty valid owner set; preserve unchanged Ownership IDs; apply atomic update; reject invalid, duplicate, unrelated or empty resulting links |
| View current ownership | Independently authorized Main Portal, governed Sub-Portal or eligible own-entity reader under §3 | Exact permitted field/record projection only; common Owner ID never grants unrelated business access |
| View ownership history | Independently authorized reader within applicable context | Preserve correction/change distinction and necessary evidence; no unauthorized relationship or personal data disclosure |
| Apply entity lifecycle operation or provider migration | Independently authorized owning-domain actor | No mutation or restoration of Owner Set by implication; preserve later authorized ownership change; differences are not migration or authorization predicates |
| Establish initial Main Portal ownership | Exact authorized console operation under INS | Atomic bounded installation contract only; no general registry write authority |

Every ordinary write is Main Portal-only, subject to the existing authorization and configured approval rules; the separate installation exception is limited to INS. For each operation test valid inputs, wrong identity/context/actor, denied field disclosure and required audit. Concurrent owner-set changes must preserve the resulting minimum owner for a recorded set and link uniqueness; rejected updates must not partially remove or recreate links. A registry operation never grants administrative or login authority.

### Secure error disclosure — applicable common contract

Owner searches, duplicate-identity checks, ownership changes and history retrieval shall not disclose an inaccessible Owner ID, legal identity, owner set, ownership association or other entity’s records through an error or validation response. Authorized ownership operators may receive necessary permitted field guidance. Ownership never grants account or diagnostic authority. Apply [Group 14 — Secure Error Disclosure Contract](14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) and [Group 10 — error disclosure boundary](10-Sensitive-Data-Classification-and-Protection.md#error-disclosure-boundary). Verification is included in the applicable operation acceptance evidence; no new lifecycle, permission or business rule is created.


### Backend architecture integration

Business Ownership retains the independent Owner Master, Ownership Links and history. Use its authorized write contracts and controlled reads; ownership is not an authorization fact that grants authority. Preserve Main Portal exclusive write authority, informational semantics and absence of an operational ownership lifecycle. Apply [Group 14 — Approved Backend Architecture Contract](14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) (including applicable BA.R and BA.S references). This is an implementation boundary, not a new business rule, lifecycle or permission.


---
**Implementation entry requirement:** Complete requirement/scenario traceability remains to be established; use current ownership requirements in Master and this Group. Resolve any mandatory gap not defined in the current corpus before the affected package starts. No implementation acceptance is implied.

## Support integration

Legal Ownership, common ownership or Owner Master linkage does not grant Support Agent, requester, complaint reviewer, ticket or diagnostic-disclosure authority. Support uses existing independently authorized Account Context and exact record scope. Apply the canonical [Group 15 Support contract](../Group-15/15-Support-Service-Desk-and-Ticket-Management.md).

## First installation ownership boundary

Apply [Group 04 §11](04-Authentication-and-Security.md#11-decision-0410--protected-first-installation) for atomic creation of the required Main Portal ownership links and protected administrative identity. Legal Ownership remains independent of the authorized console operator, account designation and initial governing authority. Ordinary authorized ownership changes remain governed by this Group.

Apply [Master §15.16](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1516-organization-initialization-and-operational-configuration-governance-approved) OIP.R002–R005,R013 to independent Organization/child provisioning. Main Portal retains exclusive separate Ownership writes; no recorded Owner Set or registry action is required for ordinary creation, activation, login or operations. No ownership-derived authority, inherited Owner Set or subordinate registry write.

Apply [Master §15.17](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1517-business-unit-initialization-and-operational-configuration-governance-approved) BUI.R005–R006,R009 to independent unit identity and separate optional-to-provision Ownership recording. Preserve exclusive Main Portal registry writes and governed disclosure; no identity or authority inheritance.
