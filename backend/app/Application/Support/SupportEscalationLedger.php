<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists purpose-bound escalation records without transferring ticket responsibility or authority. */
final readonly class SupportEscalationLedger
{
    public function __construct(private SupportEscalationLifecycle $lifecycle = new SupportEscalationLifecycle()) {}

    public function create(
        CanonicalIdentifier $escalation,
        string $escalationReference,
        CanonicalIdentifier $sourceTicket,
        string $purpose,
        string $senderReference,
        string $receivingDeskReference,
        string $authorizedPayload,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->requireTransaction();
        $this->requireReference($escalationReference, 80, 'Support escalation reference is unavailable.');
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{2,79}$/D', $escalationReference) !== 1) {
            throw new InvalidArgumentException('Support escalation reference is unavailable.');
        }
        if (! in_array($purpose, ['functional', 'hierarchical', 'provider', 'security'], true)) {
            throw new InvalidArgumentException('Support escalation purpose is unavailable.');
        }
        $this->requireReference($senderReference, 150, 'Support escalation sender is unavailable.');
        $this->requireReference($receivingDeskReference, 150, 'Support escalation receiving desk is unavailable.');
        $payload = $this->canonicalPayload($authorizedPayload);
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);
        if (! DB::table('support_tickets')->where('id', $sourceTicket->value)->exists()) {
            throw new InvalidArgumentException('Support escalation source ticket is unavailable.');
        }
        $existing = DB::table('support_escalations')->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()->first();
        if ($existing !== null) {
            if ($existing->id !== $escalation->value || $existing->escalation_reference !== $escalationReference
                || $existing->source_ticket_id !== $sourceTicket->value || $existing->purpose !== $purpose
                || $existing->sender_reference !== $senderReference
                || $existing->receiving_desk_reference !== $receivingDeskReference
                || $this->canonicalPayload((string) $existing->authorized_payload) !== $payload) {
                throw new InvalidArgumentException('Support escalation idempotency binding conflicts.');
            }

            return;
        }
        if (DB::table('support_escalations')->where('id', $escalation->value)->exists()
            || DB::table('support_escalations')->where('escalation_reference', $escalationReference)->exists()) {
            throw new InvalidArgumentException('Support escalation identity already exists.');
        }
        $now = now();
        DB::table('support_escalations')->insert([
            'id' => $escalation->value, 'escalation_reference' => $escalationReference,
            'source_ticket_id' => $sourceTicket->value, 'purpose' => $purpose,
            'sender_reference' => $senderReference, 'receiving_desk_reference' => $receivingDeskReference,
            'authorized_payload' => $payload, 'state' => SupportEscalationState::Pending->value, 'revision' => 1,
            'idempotency_key' => $idempotencyKey, 'actor_reference' => $actor->value,
            'reason' => $reason, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->history($escalation->value, 1, null, SupportEscalationState::Pending->value,
            $actor, $reason, $this->snapshotData($escalation->value, $escalationReference, $sourceTicket->value,
                $purpose, $senderReference, $receivingDeskReference, $payload,
                SupportEscalationState::Pending->value, 1));
    }

    public function transition(
        CanonicalIdentifier $escalation,
        int $expectedRevision,
        SupportEscalationState $next,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireReason($reason);
        $row = DB::table('support_escalations')->where('id', $escalation->value)->lockForUpdate()->first();
        if ($row === null || ! is_numeric($row->revision ?? null) || (int) $row->revision !== $expectedRevision) {
            throw new InvalidArgumentException('Support escalation is unavailable or stale.');
        }
        $current = SupportEscalationState::tryFrom((string) $row->state);
        if ($current === null) {
            throw new InvalidArgumentException('Support escalation transition is unavailable.');
        }
        $next = $this->lifecycle->transition($current, $next);
        $revision = $expectedRevision + 1;
        $payload = $this->canonicalPayload((string) $row->authorized_payload);
        $this->history((string) $row->id, $revision, $current->value, $next->value, $actor, $reason,
            $this->snapshotData((string) $row->id, (string) $row->escalation_reference,
                (string) $row->source_ticket_id, (string) $row->purpose,
                (string) $row->sender_reference, (string) $row->receiving_desk_reference,
                $payload, $next->value, $revision));
        DB::table('support_escalations')->where('id', $row->id)->update([
            'state' => $next->value, 'revision' => $revision,
            'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
        ]);

        return $revision;
    }

    /** @return array<string,mixed> */
    public function snapshot(CanonicalIdentifier $escalation): array
    {
        $this->requireTransaction();
        $row = DB::table('support_escalations')->where('id', $escalation->value)->lockForUpdate()->first();
        if ($row === null || ! is_numeric($row->revision ?? null)) {
            throw new InvalidArgumentException('Support escalation is unavailable.');
        }

        return $this->snapshotData(
            (string) $row->id, (string) $row->escalation_reference, (string) $row->source_ticket_id,
            (string) $row->purpose, (string) $row->sender_reference,
            (string) $row->receiving_desk_reference, $this->canonicalPayload((string) $row->authorized_payload),
            (string) $row->state, (int) $row->revision,
        );
    }

    /** @return array<string,mixed> */
    private function snapshotData(string $id, string $reference, string $sourceTicket, string $purpose,
        string $sender, string $receivingDesk, string $payload, string $state, int $revision): array
    {
        try {
            $decoded = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Support escalation payload is unavailable.', previous: $exception);
        }

        return ['record_family' => 'support', 'record_type' => 'support_escalation',
            'record_id' => $id, 'escalation_reference' => $reference, 'source_ticket_id' => $sourceTicket,
            'purpose' => $purpose, 'sender_reference' => $sender,
            'receiving_desk_reference' => $receivingDesk, 'authorized_payload' => $decoded,
            'state' => $state, 'revision' => $revision];
    }

    /** @param array<string,mixed> $snapshot */
    private function history(string $escalation, int $revision, ?string $from, string $to,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        try {
            $json = json_encode($snapshot, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Support escalation history is unavailable.', previous: $exception);
        }
        DB::table('support_escalation_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'escalation_id' => $escalation,
            'revision' => $revision, 'from_state' => $from, 'to_state' => $to,
            'actor_reference' => $actor->value, 'reason' => $reason,
            'snapshot' => $json, 'recorded_at' => now(),
        ]);
    }

    private function canonicalPayload(string $payload): string
    {
        try {
            $decoded = json_decode($payload, false, 512, JSON_THROW_ON_ERROR);
            if (! is_object($decoded)) {
                throw new InvalidArgumentException('Support escalation payload must be an object.');
            }

            return json_encode($decoded, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Support escalation payload is unavailable.', previous: $exception);
        }
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Support escalation work requires its owning transaction.');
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
            throw new InvalidArgumentException('Support escalation idempotency key is unavailable.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500
            || preg_match('/[\r\n\x00]/', $reason)) {
            throw new InvalidArgumentException('Support escalation operation reason is invalid.');
        }
    }
}
