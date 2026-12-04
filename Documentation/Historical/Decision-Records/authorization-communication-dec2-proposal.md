# DEC-2 — SMS and WhatsApp Communication Decision Proposal

## Existing approved requirements

- CBM supports OTP delivery through email, SMS to a registered mobile number, and WhatsApp to a registered mobile number.
- OTP and temporary-password delivery must not contain URLs, links, QR codes, or equivalent link actions.
- Optional business notifications currently use exact-business configuration, authorized user/role recipients, versioned policies, audit/outbox history, and approved email only.
- Optional notification messages must not contain credentials, target identity, links, or untrusted event payloads.
- Communication delivery and notification routing remain separate concerns.

Authoritative references include the Master Business and Architecture Decisions, `BusinessNotifications`, `ApprovedEmail`, `SetupDelivery`, `AccountRecovery`, and the current notification event matrix at `../../Verification/Acceptance-Matrices/authorization-notification-event-matrix.md`.

## Current implementation

| Area | Current state | Evidence |
|---|---|---|
| Optional notification catalogue | 21 selectable events | `BusinessNotifications::EVENTS` |
| Optional notification configuration | Exact business, user/role recipients, version, configured approval | `BusinessNotifications`, notification controller/routes |
| Optional delivery | Email only | `ApprovedEmail::send`, `BusinessNotifications::deliverPending` |
| Credential/OTP delivery | Existing email-oriented `SetupDelivery` path with no-link protections | `SetupDelivery`, account setup/recovery tests |
| Delivery history | Pending/sending/sent/failed/cancelled rows | `business_notification_deliveries` |
| Audit | Domain audit event plus notification delivery record | `portal_events`, notification delivery table |
| Recipient authorization | Effective `notifications.receive` rechecked at claim time | `BusinessNotifications::selected`, `deliverPending` |
| Retry behavior | No automatic replay after an ambiguous external send | `deliverPending` claim/send flow |
| External provider configuration | No SMS or WhatsApp provider configured | Source/configuration inspection |

## Missing capabilities and decisions

| Decision area | Missing question | Security/operational consequence |
|---|---|---|
| Channel scope | Are SMS/WhatsApp for OTP only, optional notifications, or both? | Optional notifications have different consent, content, recipient, and audit requirements from OTP |
| Configuration ownership | Main Portal, Business Entity, or both? | Wrong jurisdiction can allow cross-entity delivery configuration |
| Mobile verification | What proves the registered number is controlled by the account? | A login alias is not proof of SMS/WhatsApp ownership; unverified numbers enable account takeover |
| Provider selection | Which provider(s), regions, and data-processing terms are approved? | Provider choice affects privacy, residency, delivery status, and idempotency |
| Credential management | Where are provider credentials stored and rotated? | Secrets must remain outside source/config commits and be access-controlled |
| Failure handling | What is a permanent failure versus temporary failure? | Incorrect classification can silently lose OTPs or expose repeated attempts |
| Retry policy | Which messages may retry, with what limit/backoff? | OTP replay and duplicate notifications create security and usability risks |
| Ambiguous delivery | What happens when provider acceptance is unknown? | Blind retry can duplicate OTPs or security notifications |
| Deduplication | What is the idempotency key? | Provider/application mismatch can duplicate messages |
| Sensitive notifications | Which events may use SMS/WhatsApp? | Short channels can expose sensitive state and have weaker privacy controls |
| Opt-in/consent | Is optional notification channel opt-in required? | Unauthorized messages may violate business/security requirements |

## Viable options

### Option A — Email-only operational baseline (recommended until decision)

Keep current implementation as the only active channel. Continue to prepare channel-neutral notification contracts, but do not advertise or configure SMS/WhatsApp. This avoids unapproved providers, secret handling, ambiguous-delivery semantics, and false availability claims.

### Option B — OTP-only SMS/WhatsApp first

Implement provider-backed SMS/WhatsApp only for OTP and temporary-password flows. Require verified mobile ownership, per-account channel availability, provider credentials in a secret manager, bounded attempts, provider idempotency keys, and explicit ambiguous-send handling. Keep optional business notifications email-only until separately approved.

### Option C — OTP and selected optional notifications

Extend Option B to a decision-approved subset of low-sensitivity events. Add channel-specific policy configuration, content templates, consent, rate limits, provider delivery status, and event/channel deduplication. Sensitive events remain email-only or are prohibited.

## Technical recommendation

Adopt **Option A immediately** and decide whether to authorize **Option B** as a separate implementation increment. Do not implement Option C without an approved event-by-event sensitivity and consent decision. If Option B is approved, implementation must first define provider, credential storage, verified-number lifecycle, message templates, rate limiting, idempotency, failure taxonomy, ambiguous-send handling, audit fields, and PostgreSQL/integration regression scenarios. No provider should be selected, purchased, activated, or configured as part of this assignment.

## Decision requested

1. Are SMS and WhatsApp authorized for OTP delivery in the next implementation increment?
2. If yes, which approved provider/region and credential-management mechanism apply?
3. Are either channel authorized for optional notifications? If yes, identify the exact event subset, configuration owner, consent rule, and sensitive-information restrictions.
4. Define retry and ambiguous-delivery semantics before implementation.

---

## Recovery reconciliation (authorized documentation update)

This proposal is retained for provenance, but its framing is corrected. The decision-recovery pass established that **SMS, WhatsApp, and OTP are already previously approved capabilities**, not options awaiting approval:

| DEC-2 item | Authoritative answer (existing approved decision) | Classification |
|---|---|---|
| Email/SMS/WhatsApp are approved channels | §4.11 Group B1 "Communication & Notification Services": "message delivery through approved channels such as email, SMS, and WhatsApp" | PREVIOUSLY APPROVED — EXPLICIT |
| OTP via Email/SMS/WhatsApp | §3.15.3 mode 2: "OTP Password Setup: CBM sends a one-time verification code through an enabled and verified channel—Email, SMS…, or WhatsApp…; No URL or link is used." §3.15.5 "OTP delivery through Email, SMS, or WhatsApp is an approved CBM capability." §15.7 | PREVIOUSLY APPROVED — EXPLICIT |
| Temporary Password is email-only | §3.15.4 "transmitted only through the configured email mechanism"; §15.8 "Temporary Passwords must be transmitted only through the configured email channel" | PREVIOUSLY APPROVED — EXPLICIT |
| Absolute no-URL/no-link across every channel | §4.11 "Absolute prohibition on outbound URLs and links" (non-overridable Stable Core); §3.15.6; §19 | PREVIOUSLY APPROVED — EXPLICIT |
| Per-Business-Entity channel configuration | Line 1202 / §4.11 B1: "Each Business Entity independently configures… supported channels within its authorized jurisdiction" | PREVIOUSLY APPROVED — EXPLICIT |
| Authentication proofs ≠ optional notifications | Line 1202 / §4.11 B1: "Authentication proofs (OTP/MFA) and credential establishment/delivery are not optional notifications"; Notification ≠ Communication | PREVIOUSLY APPROVED — EXPLICIT |
| OTP lifecycle (single-use, time-limited, rate-limited, replay-protected, log-excluded) | §3.15.5, §15.7 | PREVIOUSLY APPROVED — EXPLICIT |
| India-only mobile coverage | §6B.2 "the approved product scope is India-only" | PREVIOUSLY APPROVED — EXPLICIT |

**Question 1 is therefore withdrawn — it re-asks an already-approved capability.** The proposal's "Option A — Email-only operational baseline (recommended until decision)" is recorded as **not adopted**: it contradicts the approved requirement that OTP may use SMS/WhatsApp, and an approved capability must not be re-presented as a future option.

### What genuinely remains undecided (operational, not architectural)

These are the only open DEC-2 items and are implementation-level; they do not block the implemented multi-channel dispatch framework or the email delivery path:

1. **Provider/region selection** for SMS and WhatsApp (no live provider is selected, purchased, activated, or configured without authorization).
2. **Provider-credential storage/rotation mechanism** (secret-manager choice; credentials stay out of source/config).
3. **Retry / ambiguous-delivery taxonomy and idempotency key** for provider sends.
4. **Consent rule and exact optional-event subset** permitted on SMS/WhatsApp. Optional notifications over those channels are intentionally **not** invented here: `config/communication.php` scopes SMS/WhatsApp to OTP only, so the approved rules are not exceeded and no unapproved consent/sensitivity policy is created.

The implemented, independently verifiable infrastructure: `config/communication.php` (channel enablement/verification/purpose), `App\Communication\OutboundMessage` (channel+purpose contract), `App\Communication\MessageDispatcher` (central channel resolution + no-URL enforcement), and `SetupDelivery::handles` (+91 E.164 India mobile presentation) with OTP channel resolution. Coverage: `tests/Feature/CommunicationChannelTest.php` (19 tests). Concrete provider-integration, credential-security, delivery-status, retry, failure-handling, dedup, and ambiguous-delivery recommendations are recorded below.

### Concrete technical recommendations (recommendations only — not implemented, not authorized to activate)

These are the recommended shape for the four open operational items above. They are recommendations for project-owner review, not approved requirements and not implemented code:

- **Provider integration.** Keep a provider-agnostic transport contract behind `MessageDispatcher`; add an `App\Communication\Transport\SmsTransport` / `WhatsappTransport` interface implemented per provider. Dispatch stays channel-driven; a provider is selected only by config, and an unconfigured provider fails closed (current behaviour). Present India mobile numbers as verified +91 E.164 (already implemented in `SetupDelivery::handles`).
- **Credential security.** Store provider keys in the secret manager / environment only (already the case: `config/communication.php` reads `COMM_SMS_KEY` / `COMM_WHATSAPP_KEY` from env). Never commit, log, or expose them; never include them in an `OutboundMessage`. Rotate by re-deploying configuration, not by editing stored rows.
- **Delivery status.** Reuse the existing notification-outbox status model (`pending` → `sending` → `sent`/`failed`/`cancelled`) for any new channel, claiming a row under lock before send so a status is never reported without a persisted record.
- **Retries / failure handling.** Distinguish transient failure (retryable, bounded attempts with backoff) from permanent failure (no retry, terminal `failed`). Never auto-replay after an ambiguous external outcome — mirror the existing outbox rule "claim before sending; never automatically replay an ambiguous external send."
- **Deduplication.** Key idempotency on `(purpose, recipient handle, message id)`; the notification outbox already dedups on `(event_id, business_id, recipient_id)`. OTP is intentionally *not* deduplicated across sends (each verification is a distinct purpose-bound secret).
- **Ambiguous delivery.** When a provider outcome is unknown, mark the send ambiguous and require re-issuing a *new* OTP rather than replaying the old one (consistent with §3.15.5 "invalidated after successful verification" and single-use semantics).
