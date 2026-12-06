# Entity-scoped authorization and configuration development plan

Status: authorized implementation plan. Master Decisions and ../../Development/Authorization/authorization-policy-decisions.md own the business rules; the stable backlog records current implementation evidence. No plan item is proof of runtime acceptance.

## 1. Authority and baseline

Use the database-backed permission catalogue, existing entity-owned role tables, explicit assigned scope, central evaluator and existing policy/approval services. Read AGENTS.md and the source-linked contracts before changing any writer. Preserve valid grants, independent entity ownership, credential security and existing commercial entitlement services. Implement the current approved rules without new business modules or duplicate policy stores.

## 2. Fixed boundaries, configurable choices, extension points

| Fixed and server-enforced | Database-managed | Requires implementation when genuinely new |
|---|---|---|
| Entity types, development-defined resource/action applicability, legal structural relationships; account tenant boundary; ownership/data isolation | Presentation labels, global status/assignability and delegation eligibility | New resource operations and their validation, authorization bindings and tests |
| No implicit grants from hierarchy, ownership, service-provider relationship or mapping | Entity roles, role contents, direct user rules, explicit scope assignments | New policy attributes/operators or authentication mechanisms |
| Valid association AND assigned scope AND action authorization | Governed defaults, entity overrides and override permissions | New settings with new business effects |
| Non-overridable integrity bounds and enforcement on every entry point | Supported approval rules, reviewers and stages | New workflow executors or supported client capabilities |

A database permission record represents a supported operation. Adding a row must never manufacture an API, execute arbitrary code, or bypass an implementation binding. Existing capabilities can be grouped, assigned, restricted and configured without a source edit. New functional behavior still needs code. No role name such as Admin, Owner or Manager is an authorization shortcut.

## 3. Separate functional domains from authority scope

Functional domains classify what an operation concerns: identity/accounts, business structure/lifecycle, authorization/roles, mapping, configuration, service catalogue, subscriptions/entitlements, client activation and audit. These are proposed catalogue groupings of existing foundation capabilities, not new modules.

Authority scope identifies the business entities and records on which a user may act. A website domain such as cbmsys.in is a routing/branding concern and never establishes authorization. The exact verified active hostname supplies only an entry-context boundary; current Account Context, service-provider relationship and central authorization remain authoritative. Apply [Master §6.6 and Domain and White Label Governance](../../Normative/Master/CBMS-Domain-and-White-Label-Governance.md).

Permission definition = stable code + functional domain + authoritative Resource + authoritative Action + executable operation binding + exactly one centrally governed Permission Category + applicable entity kinds/contexts + supported scope types + assignable/delegable flags + lifecycle status/version. One central definition can apply to both Shop and Distributor; the grants remain separate. Permission Category is independent from Data/Field Classification and Sensitive Clearance. UI grouping does not determine access.

## 4. Independent entity roles and explicit assignments

Every role belongs to exactly one Business Entity. The same name may exist in several entities, with unrelated contents. Global Default Templates, Entity-owned Local Override Templates, and independent Entity-owned Local Templates are copied or created explicitly under Decision 06.03; changing a Template must not silently change other Templates, existing Roles, or assignments.

Role assignment binds an eligible user association, role-owning entity, explicit authority context, assigned target scope, validity and status. The target must fall within both the assigning business's available authority and the user's assigned authority. Cross-entity use requires an explicit approved scope rule; a role must never travel with a user automatically. New entities are excluded from existing scopes unless a specific authorized future-entity rule says otherwise.

A customer account continues to belong to exactly one Organization architecture. The same human acting for a different Organization must use the applicable separate eligible account; do not introduce cross-tenant account membership as part of this refactor. Within one Organization, a user can have a local role for Shop S1 and a different role for S2.

Main Portal has ecosystem-wide business authority under section 7.2; individual portal users still need explicit association, scope and action grants. Subordinate configuration cannot veto Main Portal's governing authority. Provider users gain no unrestricted customer access from serving an Organization. Organization, Distributor and Shop role administrators manage only the entities and permissions they are explicitly authorized to administer.

Separate role creation, role permission editing, assignment/revocation, scope administration, policy publication and permission-catalogue administration. A role editor may grant only permissions they are authorized to grant, not merely permissions they can use. Catalogue administration follows Master Decisions Section 9.5.1 and final Group 06: independently governed logical Resource, Action, Permission, and Category catalogues; immutable identity and development-defined applicability; exactly one valid Permission Category; Main Portal global status; independent business assignments with explicit structural-parent delegation. Display labels are English and user-friendly. No runtime Resource, Action, Category, identity, or applicability editor. Inactive grants and role membership are frozen across all writers.

## 5. Logical persistence model

These are conceptual records; map them onto existing tables before deciding which migrations are necessary.

| Record group | Required ownership/integrity |
|---|---|
| Domains, resources, actions, permission definitions and applicability | Central catalogue; unique stable codes; explicit executable operation binding; version/status |
| Roles and role-permission links | role.owner_business_id; unique role name within owner; permission applicability validated |
| Role assignments and direct user rules | Valid user association; grantor; entity/context; scope reference; effective/expiry time; status/version |
| User scope assignments, targets and exclusions | Explicit grantor authority; immutable tenant boundary; no implicit future targets |
| Delegations | Who, what, where, limits, duration and revocation; downward and non-escalating |
| Policy definitions/versions and entity configuration | Typed value schema, allowed range, applicable scopes, governing parent, override permission/lock |
| Approval requests and audit history | Separate execution approval; snapshots of requested change and governing versions; append-only history |

Use UUIDv7 for new necessary identifiers. Add foreign keys, scoped uniqueness and composite references where applicable to prevent cross-entity joins. Do not use tenant_id alone as entity isolation: two Shops share a tenant but require independent grants. Query predicates must include target business and current authorization context. Historical permissions are retired rather than deleted while referenced.

## 6. Central decision and enforcement

Resolve trusted account and active business context; load resource ownership server-side. Evaluate stable core, account/association state, business available scope, explicit user scope, applicable active permission grants, and contextual restrictions. Missing or unknown inputs deny. Preserve independent entitlement checks and lifecycle preconditions. Authorization may permit submitting an approval request; execution remains blocked until required approval is complete and authorization is rechecked.

RBAC supplies baseline grants; supported ABAC conditions narrow them; hierarchy/relationship scope is independent. A central policy evaluator coordinates them. It must return a decision with a reason and versions used, not just a role name. Query scoping must enforce list/count/search/export isolation before records are returned. Enforce the same rules on REST, background jobs and all supported clients. Menu visibility is only a presentation of effective access.

Final effective authorization combines eligible positive Role grants, direct grants, and approved Operational Delegation within the same valid authorization context, while preserving each source's provenance, boundaries, and restrictions. Administrative Delegation supplies only its explicitly delegated management capability and does not automatically create ordinary operation-use authority. Apply Business Available Authority Scope, User Assigned Authority Scope, association, Account Context, Permission applicability/status, lifecycle, contextual restrictions, explicit Scope exclusions, Direct Deny and Deny Exception rules in final Master §§8.10–8.16, and applicable D1/D2 rules; a Permission or Scope from an unrelated Entity Context cannot be combined. Dynamic Scope includes future eligible targets, never future Permissions. Central Authorization remains the single decision owner and all missing, invalid, or ambiguous required inputs deny. Direct Deny and Exception selectors remain distinct from User Scope selectors; Mapping is the current Foundation Record Binding family, while mandatory target validation remains universal where applicable. Apply final Master §§8.4–8.16 and D1–D2. Group 09 final approval architecture is in Master §§11.6–11.15: Approval remains optional and Customer-governed; policy source resolution, reviewer authority, Conditional Approval, Policy/Request lifecycle, writer bindings, and future eligible-operation integration use one Common Operation Integration Contract. Group 09 implementation, runtime, concurrency, client/job/API, and AUTH-05/AUTH-21 acceptance remain incomplete.

Recheck actor authority transactionally for role, Scope, Delegation, and grant changes. When an assigned Role gains Permissions, evaluate affected assignees and impact before applicable approval or execution; final execution revalidates versions, current authority, affected assignments, applicable security, impact, and concurrency. Pending operations snapshot relevant versions and revalidate current authority. Delegated Authority is revalidated against the independent Source Authority, grant authority, eligibility, Scope, duration, limits, and restoration requirements; redelegation is prohibited. Preserve an authorized ordinary administrative/recovery path using the final Master Decisions §15.12 authority matrix. Protected Main Portal Owner recovery remains governed by §15.9; independent emergency account restriction must not be blocked by an inactive grant or compromised last administrator.

## 7. Configuration and customization

Each setting declares type, scope, default source, governing relationship, bounds, whether overrides are supported, and effects on existing records. Resolve the applicable Main Portal → Sub-Portal (where applicable) → Organization → local entity chain only for settings governed by those relationships. Service-provider relationships must not be confused with structural parentage. An explicit local override requires both business-level override eligibility and user permission to edit it. A sibling remains unaffected.

Expose effective value, source, local override, locked status and reason. Version edits and require expected_version to prevent lost updates. Define how a provider migration changes effective settings; do not silently reinterpret issued credentials or historical subscription terms. Cosmetic branding/navigation options can be customized within supported bounds; they must never create capabilities or grants.

## 8. Scalability and cache correctness

Index by entity, user association, role, permission, status and scope; batch-load decisions for page lists. Cache keys include principal/account context, owning and target entity, role/scope/policy versions and relevant entitlement/state versions. Revocation must invalidate subsequent requests and queued execution; use transactional version bumps with reliable invalidation. Sensitive mutations recheck authoritative current state. Avoid global user-only permission caches and unbounded recursive hierarchy traversal. Record decision reasons without exposing secrets or sensitive resource content. Benchmark actual entity/role volumes before setting performance targets.

## 9. Delivery sequence and acceptance gates

1. Baseline: repair contract-reference verification; inventory existing protected operations and grants, document current allow/deny behavior, and agree ambiguity resolutions below. Snapshot grants and record migration rollback boundaries.
2. Catalogue: add DB records and validated administrative APIs; seed exact existing codes and applicability idempotently. No automatic new grants. Register code operation bindings and reject unsupported activation. Replace numeric action caps with catalogue-derived validation.
3. Entity roles: evolve existing role tables and add missing entity contexts; scoped CRUD and assignment APIs with grant ceilings, direct rules and explicit scope. Preserve installation bootstrap authority and existing account boundaries.
4. Central evaluator: adapt existing MainPortalAccess, ProviderAccess and customer paths. Run new decisions in shadow comparison while old enforcement remains authoritative; investigate every allow/deny difference. Never combine old and new results with OR.
5. Configuration and frontend: catalogue-driven role editor, eligible permission lists, scope picker, effective-access explanation, override/source display and audit view. Backend validates independently of disabled UI controls. Integrate with actual current routes, not absent reference paths.
6. Controlled cutover: reconcile every migrated assignment, compare scope and capability parity, enable one bounded context at a time, then remove PHP catalogue authority and redundant authorization paths. Maintain a single authoritative writer. Rollback must preserve revocations and new constraints; if legacy logic cannot represent them, fail closed or pause affected operations rather than restoring broader access.
7. Cross-impact verification: installation, sign-in/session invalidation, credential recovery, lifecycle suspension, provider migration, mapping, approvals, entitlements, scheduled jobs, audit and navigation. Refresh source-linked contracts in the same implementation changes.

Acceptance tests must prove: same role name has independent contents across entities; Shop S1 grants do not authorize S2; roles cannot bypass missing association or scope; customer accounts cannot cross Organizations; Main Portal scope does not imply every portal user's access; provider relationships and mapping do not grant customer data; new entities/permissions are not silently granted; unauthorized role edits and grant amplification fail; sensitive data is excluded from Normal grants; revocation affects cache/jobs and pending approvals; concurrent edits are detected; imported grants preserve prior restrictions; unknown operation/configuration inputs deny. Test API access directly, not only menu visibility.

## 10. Acceptance scope

Implement the current Master Decisions and D1–D4. Use the existing AUTH IDs and the acceptance criteria in the stable backlog. No new policy authority or catalogue is implied by this plan. Cover all writer/API/client/job paths, including inactive direct/role grant changes, entity-local and structural-parent configuration, optional approvals/notifications, entitlement override and console-only Owner recovery. Reconcile persisted records without silent access expansion. Execute full backend/frontend suites, PostgreSQL migration/concurrency tests, browser E2E, and both 90% coverage gates before acceptance.
