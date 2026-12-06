# CBMS API contracts — greenfield baseline

**Status:** Current source-derived API contracts are not yet established on the approved greenfield baseline. Derive endpoint names, payloads and behavior from authorized actual implementation.

The [approved Greenfield Roadmap](../Architecture/CBMS-Greenfield-Development-Roadmap.md) governs delivery. Define and verify current API contracts with each authorized package against the actual source and [Master Decisions](../../Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md), applicable Group requirements and Group 14 validation, secure errors and authorization. Maintain this existing reference as source-derived contracts are established.

The [single status register](../Backlog/authorization-development-backlog.md) owns implementation and acceptance status. No application development is authorized.

Apply [Group 15](../../Normative/Group-15/15-Support-Service-Desk-and-Ticket-Management.md) when establishing actual support API contracts, including server-derived provider routing, exact record binding and separate customer-facing/internal projections. No upstream identity fields or unsupported endpoints are implied.

## Session management integration

Derive actual session API contracts from Group 04: own and administrative operations, exact account/session targets, bounded bulk action, fresh proof, independent lifecycle, authoritative expiry/revocation and safe response projections. Do not expose bearer credentials or invent endpoints before source exists. See [Group 04 — Central Session and Token Management](../../Normative/Groups-01-14/04-Authentication-and-Security.md#8-decision-0408--central-session-and-token-management-0408-a).
