<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists time-limited diagnostic grants; it never reads or exposes business data. */
final readonly class SupportDiagnosticDisclosureLedger
{
    public function grant(
        CanonicalIdentifier $disclosure,
        CanonicalIdentifier $ticket,
        string $requesterReference,
        string $recipientReference,
        string $purpose,
        string $fieldScope,
        string $projectionReference,
        string $underlyingAuthorityReference,
        string $approvalReference,
        DateTimeInterface $expiresAt,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->requireTransaction();
        foreach ([
            [$requesterReference, 150, 'Support diagnostic requester is unavailable.'],
            [$recipientReference, 150, 'Support diagnostic recipient is unavailable.'],
            [$purpose, 100, 'Support diagnostic purpose is unavailable.'],
            [$fieldScope, 200, 'Support diagnostic field scope is unavailable.'],
            [$projectionReference, 150, 'Support diagnostic projection is unavailable.'],
            [$underlyingAuthorityReference, 150, 'Support diagnostic authority reference is unavailable.'],
            [$approvalReference, 150, 'Support diagnostic approval reference is unavailable.'],
        ] as [$value, $max, $message]) {
            $this->requireReference($value, $max, $message);
        }
        if (preg_match('/^[a-z][a-z0-9_.:-]{0,99}$/D', $purpose) !== 1
            || preg_match('/^[a-z][a-z0-9_.:-]{0,199}$/D', $fieldScope) !== 1
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,149}$/D', $projectionReference) !== 1) {
            throw new InvalidArgumentException('Support diagnostic scope is unavailable.');
        }
        if (! CarbonImmutable::instance($expiresAt)->isAfter(CarbonImmutable::now())) {
            throw new InvalidArgumentException('Support diagnostic disclosure must expire in the future.');
        }
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);
        if (! DB::table('support_tickets')->where('id', $ticket->value)->exists()) {
            throw new InvalidArgumentException('Support diagnostic ticket is unavailable.');
        }
        $existing = DB::table('support_diagnostic_disclosures')->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()->first();
        if ($existing !== null) {
            if ($existing->id !== $disclosure->value || $existing->ticket_id !== $ticket->value
                || $existing->requester_reference !== $requesterReference
                || $existing->recipient_reference !== $recipientReference || $existing->purpose !== $purpose
                || $existing->field_scope !== $fieldScope || $existing->projection_reference !== $projectionReference
                || $existing->underlying_authority_reference !== $underlyingAuthorityReference
                || $existing->approval_reference !== $approvalReference
                || ! CarbonImmutable::parse((string) $existing->expires_at)->equalTo(CarbonImmutable::instance($expiresAt))
                || $existing->actor_reference !== $actor->value || $existing->reason !== $reason) {
                throw new InvalidArgumentException('Support diagnostic disclosure idempotency binding conflicts.');
            }

            return $disclosure;
        }
        if (DB::table('support_diagnostic_disclosures')->where('id', $disclosure->value)->exists()) {
            throw new InvalidArgumentException('Support diagnostic disclosure identity already exists.');
        }
        $now = now();
        DB::table('support_diagnostic_disclosures')->insert([
            'id' => $disclosure->value, 'ticket_id' => $ticket->value,
            'requester_reference' => $requesterReference, 'recipient_reference' => $recipientReference,
            'purpose' => $purpose, 'field_scope' => $fieldScope,
            'projection_reference' => $projectionReference,
            'underlying_authority_reference' => $underlyingAuthorityReference,
            'approval_reference' => $approvalReference, 'expires_at' => $expiresAt, 'revoked_at' => null,
            'revision' => 1, 'idempotency_key' => $idempotencyKey,
            'actor_reference' => $actor->value, 'reason' => $reason,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->history($disclosure->value, 1, 'granted', $actor, $reason,
            $this->snapshotData($disclosure->value, $ticket->value, $requesterReference,
                $recipientReference, $purpose, $fieldScope, $projectionReference,
                $underlyingAuthorityReference, $approvalReference, $expiresAt, null, 1));

        return $disclosure;
    }

    public function revoke(
        CanonicalIdentifier $disclosure,
        int $expectedRevision,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireReason($reason);
        $row = DB::table('support_diagnostic_disclosures')->where('id', $disclosure->value)
            ->lockForUpdate()->first();
        if ($row === null || ! is_numeric($row->revision ?? null) || (int) $row->revision !== $expectedRevision) {
            throw new InvalidArgumentException('Support diagnostic disclosure is unavailable or stale.');
        }
        if ($row->revoked_at !== null) {
            throw new InvalidArgumentException('Support diagnostic disclosure is already revoked.');
        }
        $revision = $expectedRevision + 1;
        $now = now();
        $this->history((string) $row->id, $revision, 'revoked', $actor, $reason,
            $this->snapshotData((string) $row->id, (string) $row->ticket_id,
                (string) $row->requester_reference, (string) $row->recipient_reference,
                (string) $row->purpose, (string) $row->field_scope,
                (string) $row->projection_reference, (string) $row->underlying_authority_reference,
                (string) $row->approval_reference, CarbonImmutable::parse((string) $row->expires_at), $now, $revision));
        DB::table('support_diagnostic_disclosures')->where('id', $row->id)->update([
            'revoked_at' => $now, 'revision' => $revision,
            'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => $now,
        ]);

        return $revision;
    }

    /** @return array<string,string|int|null> */
    public function assertUsable(
        CanonicalIdentifier $disclosure,
        CanonicalIdentifier $ticket,
        string $recipientReference,
        string $purpose,
        string $projectionReference,
    ): array {
        $this->requireTransaction();
        $row = DB::table('support_diagnostic_disclosures')->where('id', $disclosure->value)
            ->lockForUpdate()->first();
        if ($row === null || $row->ticket_id !== $ticket->value
            || $row->recipient_reference !== $recipientReference || $row->purpose !== $purpose
            || $row->projection_reference !== $projectionReference || $row->revoked_at !== null
            || CarbonImmutable::now()->greaterThanOrEqualTo(CarbonImmutable::parse((string) $row->expires_at))) {
            throw new InvalidArgumentException('Support diagnostic disclosure is unavailable or expired.');
        }

        return $this->snapshotData((string) $row->id, (string) $row->ticket_id,
            (string) $row->requester_reference, (string) $row->recipient_reference,
            (string) $row->purpose, (string) $row->field_scope,
            (string) $row->projection_reference, (string) $row->underlying_authority_reference,
            (string) $row->approval_reference, CarbonImmutable::parse((string) $row->expires_at),
            $row->revoked_at === null ? null : CarbonImmutable::parse((string) $row->revoked_at),
            (int) $row->revision);
    }

    /** @return array<string,string|int|null> */
    public function snapshot(CanonicalIdentifier $disclosure): array
    {
        $this->requireTransaction();
        $row = DB::table('support_diagnostic_disclosures')->where('id', $disclosure->value)
            ->lockForUpdate()->first();
        if ($row === null || ! is_numeric($row->revision ?? null)) {
            throw new InvalidArgumentException('Support diagnostic disclosure is unavailable.');
        }

        return $this->snapshotData((string) $row->id, (string) $row->ticket_id,
            (string) $row->requester_reference, (string) $row->recipient_reference,
            (string) $row->purpose, (string) $row->field_scope,
            (string) $row->projection_reference, (string) $row->underlying_authority_reference,
            (string) $row->approval_reference, CarbonImmutable::parse((string) $row->expires_at),
            $row->revoked_at === null ? null : CarbonImmutable::parse((string) $row->revoked_at),
            (int) $row->revision);
    }

    /** @return array<string,string|int|null> */
    private function snapshotData(string $id, string $ticket, string $requester, string $recipient,
        string $purpose, string $fieldScope, string $projection, string $authority, string $approval,
        DateTimeInterface $expiresAt, ?DateTimeInterface $revokedAt, int $revision): array
    {
        return ['record_family' => 'support', 'record_type' => 'support_diagnostic_disclosure',
            'record_id' => $id, 'ticket_id' => $ticket, 'requester_reference' => $requester,
            'recipient_reference' => $recipient, 'purpose' => $purpose, 'field_scope' => $fieldScope,
            'projection_reference' => $projection, 'underlying_authority_reference' => $authority,
            'approval_reference' => $approval, 'expires_at' => $expiresAt->format(DATE_ATOM),
            'revoked_at' => $revokedAt?->format(DATE_ATOM), 'revision' => $revision];
    }

    /** @param array<string,string|int|null> $snapshot */
    private function history(string $disclosure, int $revision, string $action,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        try {
            $json = json_encode($snapshot, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Support diagnostic disclosure history is unavailable.', previous: $exception);
        }
        DB::table('support_diagnostic_disclosure_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'disclosure_id' => $disclosure,
            'revision' => $revision, 'action' => $action, 'actor_reference' => $actor->value,
            'reason' => $reason, 'snapshot' => $json, 'recorded_at' => now(),
        ]);
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Support diagnostic disclosure work requires its owning transaction.');
        }
    }

    private function requireReference(string $value, int $max, string $message): void
    {
        if ($value === '' || trim($value) !== $value || mb_strlen($value) > $max
            || preg_match('/[\r\n\x00]/', $value)) {
            throw new InvalidArgumentException($message);
        }
    }

    private function requireIdempotencyKey(string $value): void
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,199}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Support diagnostic disclosure idempotency key is unavailable.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500
            || preg_match('/[\r\n\x00]/', $reason)) {
            throw new InvalidArgumentException('Support diagnostic disclosure reason is invalid.');
        }
    }
}
