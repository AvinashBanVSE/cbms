# CBMS — Group 06: Resource, Action, Permission and Role Architecture

**Status:** Current normative requirements. Apply with the authoritative Master and complete applicable requirement and scenario coverage before implementation.

**Authoritative reference:** [Master §9.5.2](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#952-final-group-06-resource-action-permission-category-role-and-template-baseline) — Catalogue, category, template and role rules, refresh, assignment and freeze.


**Approved initial administrative authority cross-impact.** Apply [Master §15.13](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1513-initial-administrative-authority-default-administrative-roles-and-business-entity-provisioning-governance-approved): one protected Super Administrator role/assignment with all current/future registered authority, plus four eligible Global Default Administrative Template profiles. Complete authorized provisioning under IAP.R011–R014 creates and assigns an independent entity-owned initial Role using the exact eligible profile, without a separate Main Portal actor or giving the creator continuing target-context authority; ordinary template selection, changes and catalogue registration do not auto-grant. No copy, assignment, archive, deletion or mutation of supreme authority by ordinary role management. Current global emergency freeze is an operation safety cutoff; the protected Owner can perform authorized unfreeze. Ordinary roles retain existing controls.

## 1. Resource, Action and Permission catalogue

- A common, development-controlled, database-backed catalogue is the authoritative registration model. Use stable independent identities (UUID v7 under the approved project identifier convention).
- Resource and Action are separate concepts. A Permission is an explicitly registered valid Resource–Action binding; the catalogue is not the Cartesian product of all Resources and all Actions.
- Development defines supported executable behavior and valid applicability. Runtime configuration cannot invent an unsupported executable operation, broaden development-defined applicability, or create executable behavior through arbitrary catalogue data.
- A catalogue registration, Module introduction or new permission definition must not automatically grant the Permission to an existing Role, User or Template.
- Permission is not Authority Scope, Delegation, Direct Deny, Clearance, Subscription Entitlement or Approval. The centralized authorization evaluator must enforce the independent applicable controls.

## 2. Permission Categories

The independent central Permission Category Catalogue contains exactly Normal and Sensitive. Every Permission has exactly one valid globally governed Category across all applicable Entity Types; missing/invalid classification cannot permit registration or execution. Category and runtime applicability cannot be reclassified by an administrator. Authorized development reclassification preserves identity, grants and history and revalidates affected operations (Master §9.5.2). Category is independent of Group 10 data classification.

- Do not equate a Sensitive Permission with universal mandatory MFA or universal mandatory human approval. Apply independently approved applicable security and approval policy.
- Category must not allow an authority expansion outside the valid resource/action/context binding.
- Data classified Sensitive may require independent protection even when the applicable operation Permission is Normal. Conversely, a Sensitive Permission is not automatic clearance for every protected field.

## 3. Roles and Templates

- Role and Template are independently governed objects. A template is not an effective grant by itself.
- Template-derived material and existing Role configurations are not silently expanded merely because a global template or catalogue changes. Preserve the applicable approved snapshot and refresh semantics.
- Local and global governance remain bounded by their approved scope. Template changes must not create unauthorized permissions, silently rewrite an independent Role, or expand another entity's authority.
- Effective authority derives only from valid grants through the central evaluator, not from catalogue presence or a Template's existence.

## 4. Role lifecycle and emergency freeze

Role state inventory: Active, Inactive, Archived. A Role's Inactive state is distinct from the global Permission Inactive emergency freeze. Apply Master §§9.5.1–9.5.2:

| Independent control | Effective operation / assignment behavior |
|---|---|
| Global Permission Inactive | Main Portal-only emergency freeze: operation execution and new/removal of direct/role grants are prohibited; no membership assignment or revocation when Role contains that inactive Permission; preserve stored assignments. |
| Permission Nonassignable (independent of Active status) | No new grants; existing effective grants and authorized removal remain subject to all current controls, including global freeze. |
| Role Active | Eligible assignments and authorized modifications; contributes only currently eligible Permissions. |
| Role Inactive | No effective Permissions or new assignments; retain stored assignments; authorized definition changes for future reactivation remain possible subject to global Permission freeze and independent safeguards. |
| Role Archived | Final; end current User–Role assignments under applicable freeze/lockout safeguards and preserve history; no new assignments, return to Active/Inactive or ordinary hard deletion. |

Main Portal exclusively governs global Permission Active/Inactive. Role reactivation requires review of current Permissions, assignments, Account States, Contexts, Scope and security requirements; no restoration of ineligible authority. Global freeze cannot be bypassed through Role lifecycle or modification, templates, delegation, bulk or alternate writers. Independent authorized Account Suspension and Session/Token Revocation remain available. Administrative Lockout Protection applies to Role changes. Preserve distinct history, version and applicable approval. Verify each independent control and combinations, particularly an Inactive Role containing an Active Permission versus an Active Role containing a globally Inactive Permission.

### Catalogue, Template and Role operation acceptance

Apply Master §§9.5.1–9.5.2 and authorization policy invariants D1–D4. These are verification boundaries for the existing independently governed objects; they do not introduce a new Template lifecycle, Role state, approval floor or grant.

| Operation family | Required authority and acceptance boundary |
|---|---|
| Register or change Resource/Action/Permission semantics | Development-controlled; reject overlapping/invalid definitions, Cartesian generation and runtime executable changes; preserve semantic identity and history according to the authoritative contract |
| Friendly label, global status, assignability | Authorized Main Portal governance; labels do not change identity; status and assignability are independent; existing grant and removal behavior follows §4 and Master §9.5.1 |
| Reclassify Permission | Authorized development change only; preserve identity and stored grants; review affected Roles, Users, Templates and pending operations; current category governs execution |
| Create independent Global, Local Override or Local Template | Exact owner and eligible selections; Local Override retains source ID/version, no live inheritance, independent Local variants; no cross-provider or tenant authority |
| Select preferred Local Override or Global Default | One eligible choice per corresponding Global Template, for future explicit Role creation only; unavailable selection requires explicit eligible replacement; no silent substitution or grant |
| Create Role, Template from Role, or combined Role-and-Template | Validate eligible selections and independent authority for each resulting object; combined creation atomic; copy selections/provenance, never Users, assignments, Scope, Delegation, Deny, Clearance or other independent authority |
| Refresh Local Override | Explicit authorized three-way comparison of original Global Version, current Local Override and latest eligible Global Version; preserve deliberate valid changes; resolve conflicts and actual access expansion; no silent change to Roles |
| Refresh or modify actual Role | Separate versioned operation, including assigned Role; review affected assignments, actual metadata/expansion/restriction/mixed effects, Grant Authority and applicable approval; reject stale proposal; prior effective version remains subject to current controls while approval pending |
| Archive Template | No new Role/Template derivation or refresh from archived source; independently eligible Local Overrides and existing Roles remain independent; retain provenance and history |
| Assign/revoke Role membership or direct Permission | Exact owner, current eligible actor and target, scope and grant/management authority; no new inactive or nonassignable Permission grant; global freeze prohibits both specified addition and removal including membership change where Role contains frozen Permission |
| Role deactivate/reactivate/archive | Apply exact Active/Inactive/Archived rules and independent freeze/lockout; no effective grant while Inactive; no terminal revival; archival ends assignments only if applicable guards allow |
| Reuse name or restore prior Role version | Active/Inactive name unique within owner; archived name may belong to independently identified new Role; restoring old configuration requires new authorized versioned change, not historical rollback |

For each family verify current authority, wrong owner/context, version and concurrent mutation, grant/assignment impact, applicable configured approval, secure errors and actual retained history. Verify distinct permission status/assignability combinations across direct grants, assigned and unassigned Roles, Template-derived changes and alternate writers. Do not copy Master rules into separate competing normative catalogues.

## 5. Cross-group boundaries

A Module's commercial availability is independent of Permission definition and assignment. Entitlement is not a Permission grant. Mapping and Ownership provide no role or permission authority. Scope, Delegation, Deny, Approval and field clearance remain independent applicable constraints. Any new Module/Resource/Action integration must follow the common development-controlled catalogue contract, including identity, applicability, authorization and cross-impact verification.

### Secure error disclosure — applicable common contract

Resource, Action, Permission, role and template validation/assignment errors shall not disclose inaccessible catalogue entries, role assignments, users, effective grants or internal permission identifiers. Public/authorized friendly labels may be shown only within the applicable read/disclosure boundary. A validation error does not grant catalogue or role discovery authority. Apply [Group 14 — Secure Error Disclosure Contract](14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) and [Group 10 — error disclosure boundary](10-Sensitive-Data-Classification-and-Protection.md#error-disclosure-boundary). Verification is included in the applicable operation acceptance evidence; no new lifecycle, permission or business rule is created.


### Backend architecture integration

Authorization owns the independent resource, action, permission, role and template responsibilities. Development-controlled registration, stable identities, validated idempotent catalogue synchronization and runtime assignment are distinct. Avoid uncontrolled boot-time writes and automatic authority expansion. Use authoritative contracts; no new catalogue editor, category or role rule is introduced. Apply [Group 14 — Approved Backend Architecture Contract](14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) (including applicable BA.R and BA.S references). This is an implementation boundary, not a new business rule, lifecycle or permission.

### Domain and White Label integration

Domain and White Label management uses development-registered supported Resource–Action–Permission definitions and existing Friendly Label, status, assignability and template governance. No runtime-created executable permissions or automatic grants are introduced. See [Domain and White Label Governance, §7](../Master/CBMS-Domain-and-White-Label-Governance.md#7-operations-and-authority-matrix).


---
**Implementation entry requirement:** Use the Master template/role rules and applicable D1–D4; complete remaining operation matrix and scenario traceability. Resolve any mandatory gap not defined in the current corpus before the affected package starts. No implementation acceptance is implied.

## Support integration

Register the explicit Group 15 Support resources, actions and applicable exact-target operations. Support roles/teams do not themselves grant authority, and do not generate Cartesian permissions. Apply existing Normal/Sensitive categories, versioned templates and registered operation bindings; no new account type or runtime executable catalogue. Apply the canonical [Group 15 Support contract](../Group-15/15-Support-Service-Desk-and-Ticket-Management.md).

## Session management integration

Register Group 04 Session operation bindings, including Sensitive administrative view, revoke, bulk, history/export and configuration; Normal eligible policy view; intrinsic own-account security operations are not ordinary assignable business roles. No role label, designation, device or support assignment creates session authority. Normal/Sensitive categories remain independent of classification. Apply [Group 04 — Central Session and Token Management](04-Authentication-and-Security.md#8-decision-0408--central-session-and-token-management-0408-a).
