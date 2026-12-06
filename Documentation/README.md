# CBMS Documentation

Centralized Business Management System (CBMS) — India-only multi-tenant B2B SaaS Foundation.

This directory is the single organized root-level documentation system for the project. It holds the approved normative requirements, the supporting technical and development references, the verification evidence, and the historical decision records. This index routes readers and AI agents to the authoritative source for each kind of information; it does not restate business rules.

## Authority and precedence

1. **Approved normative requirements govern.** The fourteen concept-group documents and the approved Coding Standards specification are final and approved. Where an older document contradicts a newer approved final document, the newer final document takes precedence.
2. **Master Decisions** are the authoritative business and architecture reference and the primary Single Source of Truth (SSOT).
3. **Valid older requirements are preserved** unless superseded. A requirement is not cancelled merely because it is not repeated in a newer document.
4. **Implementation descriptions, verification results and historical evidence do not override approved requirements.** The application source code does not override an approved concept.
5. **No approved concept, lifecycle, security rule, architecture decision, development standard or acceptance requirement may be changed** without explicit Project Owner approval. Approved status is separate from implementation acceptance.

The approved final documents include **fourteen concept-group documents plus two approved supplementary specifications**: Coding Standards and Inline Documentation, and Domain Name and White Label Governance. Neither supplement is a fifteenth concept group.

## Final approved documents (sixteen)

Fourteen concept groups:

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

Two approved supplementary specifications:

| Document | Authority |
|---|---|
| [CBMS Coding Standards and Inline Documentation](Normative/Development-Standards/CBMS-Coding-Standards-and-Inline-Documentation.md) | Approved and mandatory; CS.R01–CS.R48, CS.S01–CS.S30, Option C. Supplementary contract under Group 14; not a concept group. |
| [CBMS Domain Name and White Label Governance](Normative/Master/CBMS-Domain-and-White-Label-Governance.md) | Approved supplementary normative contract under Master §6.6; not a concept group. Defines domain/branding applicability, lifecycle, configuration and acceptance. |

## Other authoritative normative references

- [Master Business and Architecture Decisions](Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md) — primary SSOT for business concepts and architecture.
- [Approved Backend Architecture Contract](Normative/Groups-01-14/14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) — 13 logical responsibilities; BA.R01–BA.R50, BA.S01–BA.S40.
- [Secure Error Disclosure Contract](Normative/Groups-01-14/14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) — ED.R01–ED.R23, ED.S01–ED.S24.
- [Authorization Policy Decisions](Development/Authorization/authorization-policy-decisions.md) — ratified authorization policy invariants (D1–D4).

## How to locate a requirement

| You need… | Go to |
|---|---|
| A business concept, lifecycle or architecture rule | `Normative/Master/…` then the relevant Group 01–14 document |
| Domain, Custom Hostname, DNS/TLS lifecycle, White Label or brand presentation | Master §6.6 → `Normative/Master/CBMS-Domain-and-White-Label-Governance.md` |
| A development standard, coverage gate or acceptance requirement | Group 14, then the Backend Architecture / Error Disclosure / Coding Standards contracts |
| An authorization policy invariant | `Development/Authorization/authorization-policy-decisions.md` |
| Current implemented behavior of a cross-cutting contract | `Development/Agent-Contracts/agent-contracts.md` (source-linked; not authority) |
| Implementation, verification or blocker status | `Development/Backlog/authorization-development-backlog.md` |
| Current API behavior | `Development/API/entity-role-api.md` |
| Acceptance matrices and verification evidence | `Verification/…` |
| A resolved decision record or historical audit | `Historical/…` |

Do not scan the whole repository for a requirement: use the routing table above and the SSOT it points to. Do not duplicate a rule across documents.

## Artifact categories

| Category | Location | Meaning |
|---|---|---|
| Normative | `Normative/` | Approved requirements. Authoritative. |
| Technical reference | `Development/` | Architecture maps, API behavior, agent contracts, development plans, backlog. Describes current or intended implementation; not concept authority. |
| Verification | `Verification/` | Acceptance matrices, classification inventories and evidence records. Evidence of what was tested at a checkpoint; not new requirements. |
| Historical | `Historical/` | Resolved decision records and review evidence. Preserved for provenance; historical alternatives are superseded, not active choices. |
| Generated | `Generated/` | Documentation integrity manifests (for example `Checksums/agent-contracts.sha256`). |
| Proposals | `Proposals/` | Only genuinely unresolved owner decisions. Currently empty; resolved proposals are retained under `Historical/Decision-Records/`. |

## Documentary source-coverage limitations

Preserved accurately; these are limitations on original-approval traceability, not statements that the approved documents are pending:

- **Group 14:** the owner's approval reported **720 rules and 475 scenarios**. This English consolidation enumerates **532 rules and 365 scenarios**, plus the BA (50/40) and ED (23/24) supplements. The earlier 188 rules / 110 scenarios for decisions 14.01–14.04 and 14.03-A are reported aggregates whose original per-decision partition is not individually recovered. Missing original rules are **not** reconstructed.
- **Groups 01–13:** each carries a source-coverage note. Reported historical totals (for example Group 11's 722 rules, Group 12's 883 rules and Group 10's 456 rules) are carried-forward reports, not independently certified counts of a recovered original corpus. Group 12 documentary closure and Group 13's delegated decisions (13.04–13.12) retain their stated status.
- Do not equate a reported total, an enumerated rule, a supplementary standard, and actual implementation acceptance. Each is a distinct concept.

## Documentation-only publication versus implementation verification

The documentation can be published on its own branch without application source. That publication:

- does **not** verify that the application conforms to these requirements;
- does **not** establish implementation, runtime, coverage or production acceptance;
- cannot run source-dependent checks (for example the Agent Contract freshness check, which requires the application source tree).

Actual implementation verification is a separate obligation tracked in `Development/Backlog/authorization-development-backlog.md` and is not achieved by documentary work.
