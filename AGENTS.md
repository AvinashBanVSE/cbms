# CBMS — Agent entry instructions

This repository is the current greenfield documentation baseline. Start with [Documentation Index](Documentation/README.md), [Master Decisions](Documentation/Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md), [Group 14](Documentation/Normative/Groups-01-14/14-Development-Standards-and-Final-Acceptance.md), [Group 15](Documentation/Normative/Group-15/15-Support-Service-Desk-and-Ticket-Management.md), [Coding Standards](Documentation/Normative/Development-Standards/CBMS-Coding-Standards-and-Inline-Documentation.md), the [Greenfield Roadmap](Documentation/Development/Architecture/CBMS-Greenfield-Development-Roadmap.md), [Foundation Requirement Map](Documentation/Development/Architecture/CBMS-Foundation-Requirement-Map.md) and [current status register](Documentation/Development/Backlog/authorization-development-backlog.md).

- Work only within explicit authorized scope, dependencies and current stage/package boundaries. Read current G0 and execution authorization from the sole Status Register. Apply Roadmap §3 Backend-first sequence: no Frontend/template/native-client code before independent Backend acceptance and separate Client authorization. Documentation approval does not authorize implementation or deployment; synchronize only under explicit authority.
- Preserve all approved concepts and mandatory safeguards. Use the authoritative requirement source for each decision, verify actual context and feasibility, and stop for demonstrated unresolved contradictions or missing mandatory definitions. Apply the bounded documentary finalization and accepted-revision freeze procedure in the single Status Register; do not reopen documentation for optional refinements, hypothetical gaps or historic numbering differences. Do not invent approval, business rules, lifecycle states, proof or acceptance results.
- Apply the owner's Universal Instruction Preparation Standard (UIPS): verify current context, authoritative sources, authorization and feasibility before issuing concise, executable instructions. Specify scope, dependencies, constraints, acceptance criteria, deliverables, evidence and stop conditions; avoid redundant context or unnecessary micromanagement. Review accuracy, consistency, safety and feasibility.
- Use actual qualified greenfield source and configuration only; never treat superseded implementation, test results or physical schema as a baseline. Preserve current authorized configuration and mandatory business history, audit and verification evidence.
- Maintain one current status register and source-derived API/Agent Contracts. Use the logical operation-family map to allocate current requirements; resolve individual clause, operation, scenario and evidence bindings before serving. Verify applicable requirements against actual execution evidence and independently review each authorized stage before advancement. Do not weaken coverage, security, protected core or acceptance gates.
- Apply [Master §15.13](Documentation/Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md#1513-initial-administrative-authority-default-administrative-roles-and-business-entity-provisioning-governance-approved) for the sole protected Super Administrator and the four initial administrative role profiles; implement only at their authorized Roadmap packages. Do not infer supreme authority from a role label or use a generic bypass.
- Use the approved stack and terminology, English-only UI, and the current normative documents. Do not duplicate business rules in agent instructions. No authority is granted by this routing file.

## Codex Cloud Backend startup

For an authorized CBMS Backend task in Codex Cloud, run the published preparation helper before changing application files. This section applies only to authorized Codex Cloud Backend tasks. Continue to use the existing documentation-only, OpenHands, and VS Code workflows.

Use the explicitly Owner-authorized Backend scope and full source commit. Resolve an authorized ref to its exact commit before invoking the helper. Set `backend_checkout` to a clean separate checkout at that commit or an unused path below `/workspace`. Preserve the initial documentation checkout at `/workspace/cbms` and any existing work. Run in Bash:

```bash
CBMS_AUTHORIZED_SCOPE="$owner_authorized_scope" \
  /workspace/.cbms-backend-qualification/backend prepare "$owner_authorized_commit" "$backend_checkout"
```

Proceed with application work only after the helper exits successfully. If scope or source authorization is missing, the helper is unavailable, or preparation fails, stop Backend work and immediately report the missing prerequisite or the actual command, exit status, and first relevant error.
