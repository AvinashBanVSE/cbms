# Ownership Mutation — Approved Requirements and Implementation Discrepancy Record

Status: **approved requirements consolidated in Master Decisions; implementation reconciliation pending**.

Authoritative requirements are in `Documentation/Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md`, especially §§3.8, 5.3, 7, 17A, 19, and 20. This file is retained only as a navigation record for the current implementation discrepancy. It is not a pending product proposal and does not create independent requirements.

## Approved model

- Every ownership-eligible Business Entity has an independent Owner ID Set and explicit Ownership Links.
- Main Portal, Sub-Portal, Organization, Distributor, and Shop use the same informational Ownership concept.
- Structural membership does not determine or inherit Ownership; identical, partially overlapping, and different Owner Sets are valid.
- Ownership Change and Owner Information Correction are distinct operations. Ownership Change is atomic, affects only the intended business, preserves unchanged links, and preserves necessary history and audit records.
- Owner Master and Ownership Link writes are exclusively available to authorized Main Portal Users. Sub-Portals, Organizations, Distributors, and Shops have only governed read access within permitted scope and disclosure limits.
- Ownership does not create or determine User Accounts, credentials, Roles, Permissions, Authority Scope, Delegation, Approval Eligibility, lifecycle state, or Service Provider Migration eligibility.

## Current implementation discrepancies

The current source evidence remains create-oriented and contains assumptions that conflict with the approved model:

- `BusinessStructure`/`BusinessStructureController` enforce or validate same-owner child relationships and ownership consistency.
- `TrustedOwnership` supplies common-owner and nonempty/equal-owner predicates used by structural and migration paths.
- Ownership writes are not yet a unified atomic Ownership Change or Owner Information Correction flow with the approved Main Portal-exclusive boundary.
- Existing ownership storage and `ownership-check` behavior do not yet provide the complete approved correction/change/history/disclosure model.
- Existing lifecycle snapshots and migration preconditions may treat Ownership as an operational consistency input; the approved model requires Ownership to remain informational and independent.

These are implementation and verification discrepancies, not pending conceptual alternatives. Their reconciliation is tracked under `AUTH-07` in `Documentation/Development/Backlog/authorization-development-backlog.md`, with related lifecycle, authorization, browser, and cross-impact evidence remaining under their existing workstreams. No source code, migration, test, or configuration change is authorized by this record.

## Evidence references

- `backend/app/Domain/BusinessStructure.php`
- `backend/app/Http/Controllers/BusinessStructureController.php`
- `backend/app/Authorization/TrustedOwnership.php`
- `backend/app/Domain/ServiceProviderMigration.php`
- `backend/app/Accounts/BusinessOwnerAccounts.php`
- `backend/app/Authorization/AuthorizationBoundary.php`
- `Documentation/Development/Agent-Contracts/agent-contracts.md`
- `Documentation/Development/Backlog/authorization-development-backlog.md`
