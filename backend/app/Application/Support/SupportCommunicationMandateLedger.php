<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists exact service-communication mandates without sending or activating a provider route. */
final readonly class SupportCommunicationMandateLedger
{
    public function grant(
        CanonicalIdentifier $mandate,
        CanonicalIdentifier $ticket,
        string $providerReference,
        string $contextReference,
        string $operationReference,
        string $purpose,
        string $authorizedActorReference,
        string $senderIdentityReference,
        string $contentTemplateReference,
        string $authorizationReference,
        DateTimeInterface $validFrom,
        DateTimeInterface $validUntil,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->requireTransaction();
        foreach ([
            [$providerReference, 150, 'Support mandate provider is unavailable.'],
            [$contextReference, 150, 'Support mandate context is unavailable.'],
            [$operationReference, 150, 'Support mandate operation is unavailable.'],
            [$purpose, 100, 'Support mandate purpose is unavailable.'],
            [$authorizedActorReference, 150, 'Support mandate actor is unavailable.'],
            [$senderIdentityReference, 150, 'Support mandate sender is unavailable.'],
            [$contentTemplateReference, 150, 'Support mandate template is unavailable.'],
            [$authorizationReference, 150, 'Support mandate authorization is unavailable.'],
        ] as [$value, $max, $message]) {
            $this->requireReference($value, $max, $message);
        }
        if (! CarbonImmutable::instance($validUntil)->isAfter(CarbonImmutable::instance($validFrom))) {
            throw new InvalidArgumentException('Support communication mandate validity window is unavailable.');
        }
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);
        if (! DB::table('support_tickets')->where('id', $ticket->value)->exists()) {
            throw new InvalidArgumentException('Support mandate ticket is unavailable.');
        }
        $existing = DB::table('support_communication_mandates')->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()->first();
        if ($existing !== null) {
            if (DatabaseRow::string($existing, 'id') !== $mandate->value
                || DatabaseRow::string($existing, 'ticket_id') !== $ticket->value
                || DatabaseRow::string($existing, 'provider_reference') !== $providerReference
                || DatabaseRow::string($existing, 'context_reference') !== $contextReference
                || DatabaseRow::string($existing, 'operation_reference') !== $operationReference
                || DatabaseRow::string($existing, 'purpose') !== $purpose
                || DatabaseRow::string($existing, 'authorized_actor_reference') !== $authorizedActorReference
                || DatabaseRow::string($existing, 'sender_identity_reference') !== $senderIdentityReference
                || DatabaseRow::string($existing, 'content_template_reference') !== $contentTemplateReference
                || DatabaseRow::string($existing, 'authorization_reference') !== $authorizationReference
                || ! CarbonImmutable::parse(DatabaseRow::string($existing, 'valid_from'))->equalTo(CarbonImmutable::instance($validFrom))
                || ! CarbonImmutable::parse(DatabaseRow::string($existing, 'valid_until'))->equalTo(CarbonImmutable::instance($validUntil))
                || DatabaseRow::string($existing, 'actor_reference') !== $actor->value
                || DatabaseRow::string($existing, 'reason') !== $reason) {
                throw new InvalidArgumentException('Support communication mandate idempotency binding conflicts.');
            }

            return $mandate;
        }
        if (DB::table('support_communication_mandates')->where('id', $mandate->value)->exists()) {
            throw new InvalidArgumentException('Support communication mandate identity already exists.');
        }
        $now = now();
        DB::table('support_communication_mandates')->insert([
            'id' => $mandate->value, 'ticket_id' => $ticket->value,
            'provider_reference' => $providerReference, 'context_reference' => $contextReference,
            'operation_reference' => $operationReference, 'purpose' => $purpose,
            'authorized_actor_reference' => $authorizedActorReference,
            'sender_identity_reference' => $senderIdentityReference,
            'content_template_reference' => $contentTemplateReference,
            'authorization_reference' => $authorizationReference,
            'valid_from' => $validFrom, 'valid_until' => $validUntil, 'revoked_at' => null,
            'revision' => 1, 'idempotency_key' => $idempotencyKey,
            'actor_reference' => $actor->value, 'reason' => $reason,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->history($mandate->value, 1, 'granted', $actor, $reason,
            $this->snapshotData($mandate->value, $ticket->value, $providerReference, $contextReference,
                $operationReference, $purpose, $authorizedActorReference, $senderIdentityReference,
                $contentTemplateReference, $authorizationReference, $validFrom, $validUntil, null, 1));

        return $mandate;
    }

    public function revoke(CanonicalIdentifier $mandate, int $expectedRevision,
        CanonicalIdentifier $actor, string $reason): int
    {
        $this->requireTransaction();
        $this->requireReason($reason);
        $row = DB::table('support_communication_mandates')->where('id', $mandate->value)
            ->lockForUpdate()->first();
        if ($row === null || DatabaseRow::integer($row, 'revision') !== $expectedRevision) {
            throw new InvalidArgumentException('Support communication mandate is unavailable or stale.');
        }
        if (DatabaseRow::value($row, 'revoked_at') !== null) {
            throw new InvalidArgumentException('Support communication mandate is already revoked.');
        }
        $revision = $expectedRevision + 1;
        $now = now();
        $rowId = DatabaseRow::string($row, 'id');
        $this->history($rowId, $revision, 'revoked', $actor, $reason,
            $this->snapshotData($rowId, DatabaseRow::string($row, 'ticket_id'),
                DatabaseRow::string($row, 'provider_reference'), DatabaseRow::string($row, 'context_reference'),
                DatabaseRow::string($row, 'operation_reference'), DatabaseRow::string($row, 'purpose'),
                DatabaseRow::string($row, 'authorized_actor_reference'), DatabaseRow::string($row, 'sender_identity_reference'),
                DatabaseRow::string($row, 'content_template_reference'), DatabaseRow::string($row, 'authorization_reference'),
                CarbonImmutable::parse(DatabaseRow::string($row, 'valid_from')),
                CarbonImmutable::parse(DatabaseRow::string($row, 'valid_until')), $now, $revision));
        DB::table('support_communication_mandates')->where('id', $rowId)->update([
            'revoked_at' => $now, 'revision' => $revision,
            'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => $now,
        ]);

        return $revision;
    }

    /** @return array<string,string|int|null> */
    public function assertUsable(CanonicalIdentifier $mandate, CanonicalIdentifier $ticket,
        string $providerReference, string $contextReference, string $operationReference,
        string $purpose, string $senderIdentityReference, string $contentTemplateReference,
        ?DateTimeInterface $at = null): array
    {
        $this->requireTransaction();
        $row = DB::table('support_communication_mandates')->where('id', $mandate->value)
            ->lockForUpdate()->first();
        $observedAt = CarbonImmutable::instance($at ?? CarbonImmutable::now());
        if ($row === null || DatabaseRow::string($row, 'ticket_id') !== $ticket->value
            || DatabaseRow::string($row, 'provider_reference') !== $providerReference
            || DatabaseRow::string($row, 'context_reference') !== $contextReference
            || DatabaseRow::string($row, 'operation_reference') !== $operationReference
            || DatabaseRow::string($row, 'purpose') !== $purpose
            || DatabaseRow::string($row, 'sender_identity_reference') !== $senderIdentityReference
            || DatabaseRow::string($row, 'content_template_reference') !== $contentTemplateReference
            || DatabaseRow::value($row, 'revoked_at') !== null
            || $observedAt->lessThan(CarbonImmutable::parse(DatabaseRow::string($row, 'valid_from')))
            || $observedAt->greaterThanOrEqualTo(CarbonImmutable::parse(DatabaseRow::string($row, 'valid_until')))) {
            throw new InvalidArgumentException('Support communication mandate is unavailable, expired or revoked.');
        }

        return $this->snapshotData(DatabaseRow::string($row, 'id'), DatabaseRow::string($row, 'ticket_id'),
            DatabaseRow::string($row, 'provider_reference'), DatabaseRow::string($row, 'context_reference'),
            DatabaseRow::string($row, 'operation_reference'), DatabaseRow::string($row, 'purpose'),
            DatabaseRow::string($row, 'authorized_actor_reference'), DatabaseRow::string($row, 'sender_identity_reference'),
            DatabaseRow::string($row, 'content_template_reference'), DatabaseRow::string($row, 'authorization_reference'),
            CarbonImmutable::parse(DatabaseRow::string($row, 'valid_from')),
            CarbonImmutable::parse(DatabaseRow::string($row, 'valid_until')),
            ($revokedAt = DatabaseRow::nullableString($row, 'revoked_at')) === null ? null : CarbonImmutable::parse($revokedAt),
            DatabaseRow::integer($row, 'revision'));
    }

    /** @return array<string,string|int|null> */
    public function snapshot(CanonicalIdentifier $mandate): array
    {
        $this->requireTransaction();
        $row = DB::table('support_communication_mandates')->where('id', $mandate->value)->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException('Support communication mandate is unavailable.');
        }

        return $this->snapshotData(DatabaseRow::string($row, 'id'), DatabaseRow::string($row, 'ticket_id'),
            DatabaseRow::string($row, 'provider_reference'), DatabaseRow::string($row, 'context_reference'),
            DatabaseRow::string($row, 'operation_reference'), DatabaseRow::string($row, 'purpose'),
            DatabaseRow::string($row, 'authorized_actor_reference'), DatabaseRow::string($row, 'sender_identity_reference'),
            DatabaseRow::string($row, 'content_template_reference'), DatabaseRow::string($row, 'authorization_reference'),
            CarbonImmutable::parse(DatabaseRow::string($row, 'valid_from')),
            CarbonImmutable::parse(DatabaseRow::string($row, 'valid_until')),
            ($revokedAt = DatabaseRow::nullableString($row, 'revoked_at')) === null ? null : CarbonImmutable::parse($revokedAt),
            DatabaseRow::integer($row, 'revision'));
    }

    /** @return array<string,string|int|null> */
    private function snapshotData(string $id, string $ticket, string $provider, string $context,
        string $operation, string $purpose, string $authorizedActor, string $sender, string $template,
        string $authorization, DateTimeInterface $from, DateTimeInterface $until,
        ?DateTimeInterface $revoked, int $revision): array
    {
        return ['record_family' => 'support', 'record_type' => 'support_communication_mandate',
            'record_id' => $id, 'ticket_id' => $ticket, 'provider_reference' => $provider,
            'context_reference' => $context, 'operation_reference' => $operation, 'purpose' => $purpose,
            'authorized_actor_reference' => $authorizedActor, 'sender_identity_reference' => $sender,
            'content_template_reference' => $template, 'authorization_reference' => $authorization,
            'valid_from' => $from->format(DATE_ATOM), 'valid_until' => $until->format(DATE_ATOM),
            'revoked_at' => $revoked?->format(DATE_ATOM), 'revision' => $revision];
    }

    /** @param array<string,string|int|null> $snapshot */
    private function history(string $mandate, int $revision, string $action,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        try {
            $json = json_encode($snapshot, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Support communication mandate history is unavailable.', previous: $exception);
        }
        DB::table('support_communication_mandate_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'mandate_id' => $mandate,
            'revision' => $revision, 'action' => $action, 'actor_reference' => $actor->value,
            'reason' => $reason, 'snapshot' => $json, 'recorded_at' => now(),
        ]);
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Support communication mandate work requires its owning transaction.');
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
            throw new InvalidArgumentException('Support communication mandate idempotency key is unavailable.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500
            || preg_match('/[\r\n\x00]/', $reason)) {
            throw new InvalidArgumentException('Support communication mandate reason is invalid.');
        }
    }
}
