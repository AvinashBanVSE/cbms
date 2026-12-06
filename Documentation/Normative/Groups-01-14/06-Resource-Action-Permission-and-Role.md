# CBMS — Group 06: Resource, Action, Permission and Role Architecture

**Status:** Current normative requirements. Apply with the authoritative Master and complete applicable requirement and scenario coverage before implementation.

**Authoritative reference:** [Master §9.5.2](../Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#952-final-group-06-resource-action-permission-category-role-and-template-baseline) — Catalogue, category, template and role rules, refresh, assignment and freeze.

## 1. Resource, Action and Permission catalogue

- A common, development-controlled, database-backed catalogue is the authoritative registration model. Use stable independent identities (UUID v7 under the approved project identifier convention).
- Resource and Action are separate concepts. A Permission is an explicitly registered valid Resource–Action binding; the catalogue is not the Cartesian product of all Resources and all Actions.
- Development defines supported executable behavior and valid applicability. Runtime configuration cannot invent an unsupported executable operation, broaden development-defined applicability, or create executable behavior through arbitrary catalogue data.
- A catalogue registration, Module introduction or new permission definition must not automatically grant the Permission to an existing Role, User or Template.
- Permission is not Authority Scope, Delegation, Direct Deny, Clearance, Subscription Entitlement or Approval. The centralized authorization evaluator must enforce the independent applicable controls.

## 2. Permission Categories

The approved Permission Categories are Normal and Sensitive. Category is a property of the applicable registered Permission, separate from the underlying data classification model of Group 10.

- Do not equate a Sensitive Permission with universal mandatory MFA or universal mandatory human approval. Apply independently approved applicable security and approval policy.
- Category must not allow an authority expansion outside the valid resource/action/context binding.
- Data classified Sensitive may require independent protection even when the applicable operation Permission is Normal. Conversely, a Sensitive Permission is not automatic clearance for every protected field.

## 3. Roles and Templates

- Role and Template are independently governed objects. A template is not an effective grant by itself.
- Template-derived material and existing Role configurations are not silently expanded merely because a global template or catalogue changes. Preserve the applicable approved snapshot and refresh semantics.
- Local and global governance remain bounded by their approved scope. Template changes must not create unauthorized permissions, silently rewrite an independent Role, or expand another entity's authority.
- Effective authority derives only from valid grants through the central evaluator, not from catalogue presence or a Template's existence.

## 4. Role lifecycle and emergency freeze

Role state inventory: Active, Inactive, Archived. Inactive is the emergency freeze state for the applicable Role; the global freeze semantics must not be weakened.

- Freeze prohibits both new assignments and removal of applicable existing direct/role assignments, including membership revocation through the frozen assignment path. It is not only a restriction on additions.
- Independent security actions such as suspending a User Account or revoking its sessions remain independently available under their own authorization, rather than being blocked by the Role's assignment freeze.
- Do not bypass freeze through alternative APIs, templates, bulk operations or indirect mutation paths. Lifecycle and assignment changes must remain explicit, authorized and auditable.
- Preserve independent history and avoid implicitly restoring unrelated authority. Archived must not be mistaken for ordinary Active operation.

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
