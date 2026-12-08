# CBMS Documentation

Centralized Business Management System (CBMS) — India-only multi-tenant B2B SaaS and White Label Foundation.

This directory is the single organized root-level documentation system for the project. It holds current approved normative requirements, current technical/development references and applicable independent verification evidence. This index routes readers and AI agents to the authoritative source for each kind of information; it does not restate business rules.

## Authority and precedence

1. **Current approved normative requirements govern.** Apply the fifteen concept groups, both supplements and Master together. Resolve any actual conflict or mandatory missing definition explicitly before affected implementation; do not choose between contradictory rules by date or assumption.
2. **Master Decisions** are the authoritative business and architecture reference and the primary Single Source of Truth (SSOT). The Owner-approved targeted initial administrative provisioning and protected Super Administrator decision is [Master §15.13](Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1513-initial-administrative-authority-default-administrative-roles-and-business-entity-provisioning-governance-approved) (IAP.R001–R016, IAP.S001–S014); apply its exact protected-Owner exception to ordinary authorization rules, and preserve all other approved boundaries.
3. **Federated SSOT:** apply each current authoritative contract in its defined responsibility. Cross-references do not cancel applicable rules.
4. **Implementation descriptions and verification results do not override approved requirements.** The application source code does not override an approved concept.
5. **No approved concept, lifecycle, security rule, architecture decision, development standard or acceptance requirement may be changed** without explicit Project Owner approval. Approved status is separate from implementation acceptance.

The approved final documents include **fifteen concept-group documents plus two approved supplementary specifications**: Coding Standards and Inline Documentation, and Domain Name and White Label Governance. Neither supplement is a concept group.

## Concept-approved specifications (seventeen)

Concept approval is distinct from documentary acceptance. Apply the current canonical corpus and the bounded documentary acceptance procedure in the single Status Register; the inventory is not a certification of independent verification.

Fifteen concept groups:

| # | Document | Group |
|---|---|---|
| 01 | [Distributor–Shop Mapping and Lifecycle](Normative/Groups-01-14/01-Distributor-Shop-Mapping-and-Lifecycle.md) | Business relationship mapping |
| 02 | [Ownership Model](Normative/Groups-01-14/02-Ownership-Model.md) | Independent ownership |
| 03 | [Account Binding Model](Normative/Groups-01-14/03-Account-Binding-Model.md) | Account context binding |
| 04 | [Authentication and Security](Normative/Groups-01-14/04-Authentication-and-Security.md) | Credentials, MFA, sessions |
| 05 | [Account Governance and Lifecycle](Normative/Groups-01-14/05-Account-Governance-and-Lifecycle.md) | Account states and governance |
| 06 | [Resource, Action, Permission and Role](Normative/Groups-01-14/06-Resource-Action-Permission-and-Role.md) | Permission catalogue and roles |
| 07 | [Scope and Delegation](Normative/Groups-01-14/07-Scope-and-Delegation.md) | Authority scope and delegation |
| 08 | [Direct Deny and Record-Level Authorization](Normative/Groups-01-14/08-Direct-Deny-and-Record-Level-Authorization.md) | Deny and record binding |
| 09 | [Approval Architecture](Normative/Groups-01-14/09-Approval-Architecture.md) | Approval lifecycle |
| 10 | [Sensitive Data Classification and Protection](Normative/Groups-01-14/10-Sensitive-Data-Classification-and-Protection.md) | Data classification and disclosure |
| 11 | [Module, Subscription and Commercial Architecture](Normative/Groups-01-14/11-Module-Subscription-and-Commercial-Architecture.md) | Subscriptions and entitlement |
| 12 | [Notification and Communication Architecture](Normative/Groups-01-14/12-Notification-and-Communication-Architecture.md) | Notifications and delivery |
| 13 | [Data Retention, Archival, Historical Records and Data Disposal Governance](Normative/Groups-01-14/13-Data-Retention-Archival-Historical-Records-and-Data-Disposal-Governance.md) | Data governance |
| 14 | [Development Standards, SSOT, Verification and Final Acceptance](Normative/Groups-01-14/14-Development-Standards-and-Final-Acceptance.md) | Development and acceptance standards |
| 15 | [Support, Service Desk and Ticket Management](Normative/Group-15/15-Support-Service-Desk-and-Ticket-Management.md) | Strict White Label support, SLA, escalation and continuity |

Two approved supplementary specifications:

| Document | Authority |
|---|---|
| [CBMS Coding Standards and Inline Documentation](Normative/Development-Standards/CBMS-Coding-Standards-and-Inline-Documentation.md) | Approved and mandatory; CS.R01–CS.R48, CS.S01–CS.S30, Option C. Supplementary contract under Group 14; not a concept group. |
| [CBMS Domain Name and White Label Governance](Normative/Master/CBMS-Domain-and-White-Label-Governance.md) | Approved supplementary normative contract under Master §6.6; not a concept group. Defines domain/branding applicability, lifecycle, configuration and acceptance. |

## Other authoritative normative references

- [Master Business and Architecture Decisions](Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md) — primary SSOT for business concepts and architecture.
- [Approved Backend Architecture Contract](Normative/Groups-01-14/14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) — 14 logical responsibilities; BA.R01–BA.R50, BA.S01–BA.S40.
- [Secure Error Disclosure Contract](Normative/Groups-01-14/14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) — ED.R01–ED.R23, ED.S01–ED.S24.
- [Authorization Policy Decisions](Development/Authorization/authorization-policy-decisions.md) — ratified authorization policy invariants (D1–D4).

## Approved development roadmap

The [CBMS Greenfield Foundation Development Roadmap](Development/Architecture/CBMS-Greenfield-Development-Roadmap.md) is the sole current sequencing authority. G0 and GF-01–GF-11 (48 work packages) define dependency order, staged exposure, Foundation-first scope and all mandatory cumulative acceptance gates. Roadmap §3 controls Backend-first delivery, independent Backend acceptance, subsequent Client entry/template qualification and Client delivery, then integrated Foundation acceptance. Implementation requires separate authorization. The [single status register](Development/Backlog/authorization-development-backlog.md) tracks actual implementation, verification and acceptance.

## How to locate a requirement

| You need… | Go to |
|---|---|
| A business concept, lifecycle or architecture rule | `Normative/Master/…` then the relevant Group 01–15 document |
| Domain, Custom Hostname, DNS/TLS lifecycle, White Label or brand presentation | Master §6.6 → `Normative/Master/CBMS-Domain-and-White-Label-Governance.md` |
| Support ticket routing, SLA, complaints, IAR, knowledge or support data | Master §6.7 → [Group 15](Normative/Group-15/15-Support-Service-Desk-and-Ticket-Management.md) |
| Session management, limits, administrative scope and security activity | Master §15.11.7 → [Group 04](Normative/Groups-01-14/04-Authentication-and-Security.md#8-decision-0408--central-session-and-token-management-0408-a) |
| Logical operation-family and acceptance allocation | [Foundation Requirement Map](Development/Architecture/CBMS-Foundation-Requirement-Map.md); exact source requirements remain authoritative |
| Logical domain ownership and relationships | [Architecture Map](Development/Architecture/architecture-map.html) |
| A development standard, coverage gate or acceptance requirement | Group 14, then the Backend Architecture / Error Disclosure / Coding Standards contracts |
| An authorization policy invariant | `Development/Authorization/authorization-policy-decisions.md` |
| Current implemented behavior of a cross-cutting contract | `Development/Agent-Contracts/agent-contracts.md` — establish and verify from actual greenfield source at G0 and during delivery |
| Approved development sequence, dependencies and stage gates | `Development/Architecture/CBMS-Greenfield-Development-Roadmap.md` |
| Implementation, verification or blocker status | `Development/Backlog/authorization-development-backlog.md` (sole current register) |
| Current API behavior | `Development/API/entity-role-api.md` — establish and verify current greenfield contracts as operations are delivered |
| Acceptance matrices and verification evidence | `Verification/…`; use only evidence tied to the actual authorized scope, revision and environment |

Do not scan the whole repository for a requirement: use the routing table above and the SSOT it points to. Do not duplicate a rule across documents.

## Artifact categories

| Category | Location | Meaning |
|---|---|---|
| Normative | `Normative/` | Approved requirements. Authoritative. |
| Technical reference | `Development/` | Architecture maps, API behavior, agent contracts, development plans, backlog. Describes current or intended implementation; not concept authority. |
| Verification | `Verification/` (when current evidence is produced) | Current authorized scope/revision-bound acceptance evidence; not new requirements. |
| Generated | `Generated/` (when required) | Current source-derived integrity manifests only. |

## Current completeness and readiness

The [single status register](Development/Backlog/authorization-development-backlog.md) records open mandatory requirements, actual traceability, implementation and acceptance. Group 12 and Group 14 provide current normative definitions and derived verification allocations. Apply the bounded documentary finalization procedure in the Status Register and Decision 14.02; historical count differences alone are not defects or a requirement to reconstruct old numbering. Protected installation and provider configuration have defined normative contracts and require actual qualification and acceptance at delivery. Apply the current engineering matrices and logical map without treating operation-family references as complete individual requirement coverage. Use the complete current Master sections for account, authorization, lifecycle and related requirements. Resolve genuine remaining mandatory gaps with explicit owner authority before affected work; do not infer absent rules or certify completeness from counts.

Keep only current final project rules and useful current evidence. No standalone project-decision history, superseded proposals, obsolete implementation evidence or stale generated manifests belong in the active tree. Mandatory business Domain History, Audit Trail, retention, preservation and current independent verification remain binding.

## Documentation-only publication versus implementation verification

The remote documentation baseline does not by itself contain or qualify the Development Server's application source. Documentation publication:

- does **not** verify that the application conforms to these requirements;
- does **not** establish implementation, runtime, coverage or production acceptance;
- cannot run source-dependent checks (for example the Agent Contract freshness check, which requires the application source tree).

Actual implementation verification is a separate obligation tracked in `Development/Backlog/authorization-development-backlog.md` and is not achieved by documentary work.

For documentation acceptance, independently verify complete current implementation-independent rules, lifecycle/operation matrices, acceptance criteria and logical requirement-to-package allocation, including all cross-document dependencies. Resolve missing normative definitions or contradictions under explicit Owner authority; do not defer a missing business/security rule to coding. Actual physical schema, source-derived contracts, implementation tests, runtime/provider qualification and production release evidence are separate execution/acceptance obligations. Their absence before development does not by itself constitute missing normative documentation. Documentation readiness must not be asserted while genuine mandatory normative gaps remain; it does not grant execution or deployment authority.

## Protected installation and communication configuration

- [Protected First Installation — Group 04 §11](Normative/Groups-01-14/04-Authentication-and-Security.md#11-decision-0410--protected-first-installation): INS rules, lifecycle, console authority and committed User Code handover.
- [Main Portal Initialization and Operational Configuration — Master §15.14](Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1514-main-portal-initialization-and-operational-configuration-governance-approved): MPI inputs, source-linked initial record/configuration inventory, first-login overview, dependency/readiness and integrated acceptance; domain defaults remain in their canonical source clauses.
- [Communication Provider Configuration — Group 12 §8](Normative/Groups-01-14/12-Notification-and-Communication-Architecture.md#8-decision-1207--provider-management-routing-and-failover): CPR rules, independent lifecycles, qualification and acceptance.

- [Sub-Portal Initialization and Operational Configuration — Master §15.15](Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1515-sub-portal-initialization-and-operational-configuration-governance-approved): SPI provisioning, first login, source-linked configuration and operation readiness. Apply [§15.4](Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#154-authorized-user-provisioning-no-invitation-model) for authenticated-only creation and [§13.11](Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1311-sub-portal-independent-operational-lifecycle-approved) for independent six-state Provider lifecycle; no Customer cascade.

- [Organization Initialization and Operational Configuration — Master §15.16](Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1516-organization-initialization-and-operational-configuration-governance-approved): OIP complete independent authenticated Main Portal or eligible Sub-Portal provisioning, first Customer account/designation/login, source-linked configuration, existing Parent prerequisite, combined capacity and operation readiness. [§5.4](Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#54-organization-network-configurations) retains the three network arrangements; no separate initialization model.

- [Distributor and Shop Initialization — Master §15.17](Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1517-business-unit-initialization-and-operational-configuration-governance-approved): BUI independent complete unit provisioning by authorized Main Portal or eligible Organization, existing/new Customer account, local configuration and readiness, with existing independent Mapping and lifecycle rules.

- Approved architectural resolutions: [initial Trial onboarding](Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#148-trial-and-initial-commercial-activation-1107), [initial credential route](Normative/Groups-01-14/12-Notification-and-Communication-Architecture.md#81-independent-provider-configuration-contract), [pre-activation closure](Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#139-closure-preconditions) and [capacity reservation](Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#145-a-capacity-lifecycle-and-over-allocation-1106).
