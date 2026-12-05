# CBMS — Agent Entry Point

Read this file before exploring or changing the repository. Read [Instructions.md](Instructions.md) for mandatory execution governance; it is binding together with the approved documentation. This entry point routes agents to authoritative sources and does not duplicate business rules or grant execution authority. Project documentation and technical identifiers are English.

## 1. Start every assignment

1. Identify the owner's current task, allowed operations, restrictions and required acceptance. Do not infer implementation, Git, package, database or deployment authority from concept approval.
2. Establish the actual repository root, Git common directory, active worktree, branch, full HEAD and tracked/staged/unstaged/untracked status. Preserve unexpected work; do not reset or overwrite. Check runtime/database identity only when relevant and authorized.
3. Read [Documentation/README.md](Documentation/README.md) and the applicable approved decisions below. Read the existing authorized checkpoint/backlog entries relevant to the assignment. Check current source evidence rather than assuming previous PASS/Complete status applies.
4. Before any development, modification, dependency, configuration, test or documentation action, inspect the available skills for a task-specific skill. If an applicable skill exists, invoke and follow it before acting; if none exists, record that result and follow this repository's governing instructions. Do not invent, import or install a skill without the required authorization and source.
5. Use the freshness procedure below to decide whether source-linked Agent Contracts are usable. Inspect only relevant source, dependencies, consumers and tests; broaden discovery only where required for correctness, security, architecture or complete acceptance.
6. Establish measurable Definition of Done and requirement-level traceability; then execute only the authorized milestone under `Instructions.md`. For read-only/documentary assignments, do not initiate application work or unauthorized writes.

## 2. Authority routing

| Need | Authoritative source / reference |
|---|---|
| Documentation entry, authority and precedence | [Documentation index](Documentation/README.md) |
| Business concepts and architecture | [Master Decisions](Documentation/Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md), including §8.9 lifecycle standard, and relevant [Groups 01–14](Documentation/Normative/Groups-01-14/) |
| Authorization policy invariants D1–D4 | [Authorization Policy Decisions](Documentation/Development/Authorization/authorization-policy-decisions.md) with applicable approved groups |
| Architecture, Protected Core, security, testing, Git and Foundation acceptance | [Group 14](Documentation/Normative/Groups-01-14/14-Development-Standards-and-Final-Acceptance.md), including [BA contract](Documentation/Normative/Groups-01-14/14-Development-Standards-and-Final-Acceptance.md#approved-backend-architecture-contract) and [ED contract](Documentation/Normative/Groups-01-14/14-Development-Standards-and-Final-Acceptance.md#secure-error-disclosure-contract) |
| Coding profiles, inline documentation, dependencies and enforcement | [Approved Coding Standards](Documentation/Normative/Development-Standards/CBMS-Coding-Standards-and-Inline-Documentation.md), CS.R01–CS.R48 and CS.S01–CS.S30 |
| Source-linked implemented behavior | [Agent Contracts](Documentation/Development/Agent-Contracts/agent-contracts.md), only when verified for the actual source tree |
| Durable implementation, verification, blockers and acceptance status | [Existing authorization development backlog](Documentation/Development/Backlog/authorization-development-backlog.md), interpreted and reconciled for the actual baseline |
| API/technical and verification evidence | [Development references](Documentation/Development/) and [Verification](Documentation/Verification/), bound to actual revision and scope |
| Historical decisions | [Historical records](Documentation/Historical/), provenance only |

New final approved decisions prevail over conflicting older statements. Preserve valid non-conflicting older requirements. Never resolve a genuine unresolved approved-rule conflict by assumption. Source, test results, old proposals, comments and checksum results cannot override approved concepts. Report exact conflicting clauses and continue unaffected authorized work.

## 3. Scratch baseline and contract freshness

The owner intends a new backend Foundation implementation from the verified documentation-only baseline. Use the authorized persistent scratch workspace and branch, not the former `master` by default. Preserve the former application and backups. Do not initialize, overwrite, remove, restore, merge old history or start implementation without the applicable task authority. The previous Agent Contracts, manifest, backlog status, API descriptions and historical tests relate to an earlier source tree until verified/reconciled for the new one.

- **Before the new checker/source exists:** classify the prior contract and [checksum manifest](Documentation/Generated/Checksums/agent-contracts.sha256) as historical/unverified for scratch. Use approved requirements and actual new source where present. Missing checker/source is an expected bootstrap condition, not a passing check. Establish the applicable approved contract mechanism during authorized development; do not fabricate hashes or silently drop this obligation.
- **When the checker exists and applies:** inspect its scope and safe read-only invocation, then run the authorized freshness check (existing convention: `bash scripts/check-agent-contracts.sh`). If fresh, use verified statements as navigation to the relevant source. If stale/missing/incomplete, inspect affected actual source and governing requirements; do not assume freshness. In read-only work report staleness and do not refresh.
- **Authorized source/contract updates:** the changing agent owns semantic reconciliation, accurate citations, watched-source coverage, approved refresh (existing convention: `bash scripts/check-agent-contracts.sh --refresh`, only when applicable), manifest diff review, freshness rerun and relevant tests. Never refresh unrelated historical hashes merely to silence an error. Freshness verifies source linkage, not runtime behavior or acceptance.

## 4. Mandatory execution boundaries

Apply `Instructions.md` throughout. In particular: create and review a task plan for every multi-step assignment; split work into small verifiable tasks; complete implementation, required tests and review before marking each task done; and inspect cross-impact before starting the next task. Use one authoritative operation and central RBAC/ABAC model; current trusted context; independent domain controls; real PostgreSQL verification; Secure Error Disclosure; approved Coding Standards from the first file; semantic inline documentation; protected security scenarios; complete prerequisite and cross-impact review. Never weaken security, tests, coverage or acceptance. Preserve the authorized protected baseline; adapt an incompatible old protected test only under specific owner authorization. Implement only the assigned backend Foundation scope; do not invent a new roadmap or start future business modules/frontend development by inference.

Use the existing durable status authority for progress; keep legacy evidence distinct from current scratch status. Complete the whole authorized operation/milestone, not just code creation. Backend whole-application line coverage ≥90%; applicable frontend metrics independently ≥90%; all applicable mandatory scenarios and traceability 100%. Record actual unexecuted/blocked checks; no fabricated pass. Full Foundation acceptance requires the Group 14 integrated gates and independent approval, not backend-only completion.

Stop at the authorized boundary. Report actual changes, tests, coverage, gaps, blockers, checkpoint, repository state and next authorized action. No unauthorized commit, remote synchronization, push, merge, deletion or deployment. Do not duplicate this project's normative corpus in agent instructions; use the references above.
