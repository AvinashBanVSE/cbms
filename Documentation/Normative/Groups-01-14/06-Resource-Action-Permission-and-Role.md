# CBMS — Group 06: Resource, Action, Permission and Role Architecture

**Status:** Partial reconstructed approved semantic baseline; original numbered approval corpus not certified.  
**Scope:** Formal Group-wise Concept Review beginning 2 December 2026.  
**Authority:** Recovered conversation memory, not current implementation.

**Handoff status (5 December 2026):** Approved concepts are represented to the extent supported by the source-coverage statement in this file. For the status and limits of this 15-document review package, see [Group 14 — Documentary handoff boundary](14-Development-Standards-and-Final-Acceptance.md#documentary-handoff-boundary). This reference does not replace the existing repository SSOT or authorize new concepts or application development.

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

Recovered Role state inventory: Active, Inactive, Archived. Inactive is the emergency freeze state for the applicable Role; the global freeze semantics must not be weakened.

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
**Source coverage note:** The memory confirms the catalogue architecture, Normal/Sensitive distinction, independent role/template governance and exact two-direction assignment freeze. The complete original four-decision texts were not retrieved. Template type definitions, exact refresh/merge rules, template governance matrices, Role initial/terminal semantics and exhaustive transition/operation matrices require recovery from approved discussions before claiming complete Group 06 coverage. Agent reports are not used to promote those missing details to approved rules.
