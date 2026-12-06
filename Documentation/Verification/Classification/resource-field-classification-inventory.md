# Resource field classification inventory — audit and mapping history metadata increments

> **Historical checkpoint evidence — not greenfield acceptance.** The original evidence below is preserved. The Project Owner approved the replacement [Greenfield Roadmap](../../Development/Architecture/CBMS-Greenfield-Development-Roadmap.md) on 6 December 2026. Do not use these old implementation results, source paths, schema assumptions or scenario completion counts as current verification or as development dependencies. Preserve the underlying approved obligations and establish current traceability and evidence in the [single status register](../../Development/Backlog/authorization-development-backlog.md).

This is a bounded inventory of inspected live projections, not a complete classification of foundation data. Normal/Sensitive are the only clearance categories. Unclassified means no classification decision has been made; it is not a third category. Do not enable disclosure of unclassified fields in new classified projections.

| Source / operation | Fields | Current decision / boundary |
|---|---|---|
| `AuditTrailController`, `portal_events` list | `id`, `action`, `actor_id`, `subject_id`, `recorded_at` | Normal metadata within existing `audit_trail.view` authority and current installed Main Portal eligibility; preserved existing response contract, not a new general business-field classification. |
| Same audit list | `details`, future columns | Not included in the projection, even with Sensitive clearance. No new disclosure authority. |
| `BusinessMappingController::history` | `id`, `action`, `recorded_at`; mapping type and configured policy metadata | Normal metadata limited to the existing participant/action contract. Current entity clearance required; explicit typed catalogue projection, no unknown configuration keys or internal history columns. |
| `LegalIdentityController::store`, `verifyExternally`, `attach` | `legal_name`, `evidence_reference`, verification metadata, identity ID | Legal name and review acknowledgement are Normal for the existing operation; evidence reference is conservatively classified Sensitive for manual/external verification writes. ID-only receipts remain Normal; raw evidence and internal verifier metadata have no read projection. |
| `AuthorizationContextController` | `identity.id`, `identity.code`, `identity.email`, account state, decisions, entitlements, provider directory | Existing authenticated self-identity and explicit Normal self-context metadata only; per-entity clearance required for business sections. Free-form administrative deny reasons are withheld for both clearance levels pending classification; fixed reason label retained. |
| `User` model | `password` | Existing hidden authentication credential; not eligible for business disclosure even under Sensitive clearance. Review other credential storage separately. |

## Implementation boundary

`AuditEventProjection` owns the flat audit-list metadata inventory and drives both selected database columns and response projection. `AuditTrailController` requires the existing action authorization and resolves current clearance for the installed Main Portal before reading events. A missing clearance returns 403. Neither Normal nor Sensitive can disclose unknown fields or raw audit details. Filtering, UTC timestamp formatting, cursor pagination and no-store behavior remain unchanged.

The Normal metadata designation preserves the existing authorized audit-list contract; it does not classify all audit data as Normal. No previously undisclosed field has been enabled. Classification of other business fields, write checks, list/search/export/report/notification/job enforcement, sensitive resource projections and cross-module review remain pending. No new policy permitting arbitrary data disclosure is introduced.

`MappingHistoryProjection` owns the history event and mapping-type metadata projection. Both Normal and Sensitive retain the existing authorized metadata only; missing clearance or invalid type metadata denies the response. Historical lifecycle semantics remain unchanged. `actor_id`, `operation_id` and unknown fields remain undisclosed. This does not classify shared business data values.

`AuthorizationContextProjection` explicitly selects self identity, decision metadata, permission-code lists, precedence tiers, grant-source metadata, entitlement codes/capacities and provider metadata. The existing self identity is not a business clearance grant. Missing current clearance suppresses the corresponding business context. Unknown nested fields and free-form administrative deny reason text are excluded. This change does not classify other users’ identity data or grant access to protected actions.

Legal verification uses current installed Main Portal clearance plus the existing verification permission. Evidence-reference writes require Sensitive clearance; association of an already verified identity requires at least Normal and does not fetch evidence. Directory legal names and identity IDs retain existing metadata disclosure; explicit selected columns prevent future columns from leaking. The Sensitive evidence designation is a restrictive implementation decision, not an approval to disclose evidence; confirm it during acceptance. Evidence remains stored as before; encryption/retention and other resources are outside this increment. No automatic clearance is granted.

### Credential and account security increment

| Source | Fields | Boundary |
|---|---|---|
| `User` default model serialization | Existing identity and login identifier fields (`CredentialProjection::USER_ATTRIBUTES`) | Explicit allowlist; this does not independently authorize reading another user. Password hashes and future attributes are excluded. |
| `client_instances` authorized device list | `CredentialProjection::DEVICE_ATTRIBUTES` | Existing tenant administrator authorization; explicit metadata only. Token hash and other unknown fields are never projected. |
| Desktop code issuance / desktop or mobile activation exchange | Existing code or activation token and the corresponding receipt IDs | Protocol-only disclosure, not a Normal/Sensitive business-field grant. Only the existing authorized issuance/exchange returns the freshly issued secret; no-store. |
| Password history, onboarding and recovery proof hashes, session digests, authenticator stored secrets | Stored credential material | Not business disclosure fields even with Sensitive clearance. Existing proof verification and delivery remain separate. No read endpoint is introduced. |
| Authenticator preparation, CSRF | Fresh setup key / CSRF token | Existing protocol-specific delivery remains authorized by its own workflow and no-store; not a general clearance grant. |

This increment hardens default user serialization and device/activation response projection. It does not claim an exhaustive inspection of every log, exception, job, or credential storage mechanism. No credential lifecycle, storage format, or existing authorization rules are changed.

Framework exception diagnostics: credential-bearing exception messages, SQL bindings, previous exceptions, trace arguments and known credential validation inputs are not business disclosure fields. The standard reportable-exception callback uses only exception type, source basename and line; framework error responses exclude debug traces and unexpected 5xx details. Existing reviewed public domain/validation messages and intentional credential issuance protocols remain independent. Explicit logging, notifications, custom exception handling and storage still require separate review.

Credential delivery: setup and recovery proofs are issuance-only secrets. Delivery checks the configured transport at both preflight and send, rejects unknown and non-delivery transports, mail URLs and global and mailer-specific recipient overrides. Explicit SMTP settings are required instead of MAIL_URL. Existing named in-memory test transports are permitted only in the testing environment. No new storage or retention policy is introduced.

Expired setup and recovery proofs: the scheduled `accounts:purge-expired-setup-proofs` command clears expired OTP/temporary password hashes and setup session digests. It retains expiry metadata, counters, pending recovery state and prior password hashes for history enforcement. This is logical database removal, not backup or physical storage erasure.
