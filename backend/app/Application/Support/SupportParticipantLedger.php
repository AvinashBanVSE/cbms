<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists exact support participants and revocation history without granting permission by itself. */
final readonly class SupportParticipantLedger
{
    public function add(
        CanonicalIdentifier $participant,
        CanonicalIdentifier $ticket,
        string $participantReference,
        string $participantRole,
        string $scopeReference,
        string $purpose,
        string $classification,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->requireTransaction();
        foreach ([
            [$participantReference, 150, 'Support participant identity is unavailable.'],
            [$participantRole, 100, 'Support participant role is unavailable.'],
            [$scopeReference, 150, 'Support participant scope is unavailable.'],
            [$purpose, 100, 'Support participant purpose is unavailable.'],
        ] as [$value, $max, $message]) {
            $this->requireReference($value, $max, $message);
        }
        if (! in_array($classification, ['normal', 'sensitive'], true)) {
            throw new InvalidArgumentException('Support participant classification is unavailable.');
        }
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);
        $ticketRow = DB::table('support_tickets')->where('id', $ticket->value)->lockForUpdate()->first();
        if ($ticketRow === null || in_array(DatabaseRow::string($ticketRow, 'state'), [
            SupportTicketState::Closed->value, SupportTicketState::Cancelled->value, SupportTicketState::Rejected->value,
        ], true)) {
            throw new InvalidArgumentException('Support participant requires a nonterminal support ticket.');
        }
        $existing = DB::table('support_ticket_participants')->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()->first();
        if ($existing !== null) {
            if (DatabaseRow::string($existing, 'id') !== $participant->value
                || DatabaseRow::string($existing, 'ticket_id') !== $ticket->value
                || DatabaseRow::string($existing, 'participant_reference') !== $participantReference
                || DatabaseRow::string($existing, 'participant_role') !== $participantRole
                || DatabaseRow::string($existing, 'scope_reference') !== $scopeReference
                || DatabaseRow::string($existing, 'purpose') !== $purpose
                || DatabaseRow::string($existing, 'classification') !== $classification) {
                throw new InvalidArgumentException('Support participant idempotency binding conflicts.');
            }

            return $participant;
        }
        if (DB::table('support_ticket_participants')->where('id', $participant->value)->exists()) {
            throw new InvalidArgumentException('Support participant identity already exists.');
        }
        $now = now();
        DB::table('support_ticket_participants')->insert([
            'id' => $participant->value, 'ticket_id' => $ticket->value,
            'participant_reference' => $participantReference, 'participant_role' => $participantRole,
            'scope_reference' => $scopeReference, 'purpose' => $purpose, 'classification' => $classification,
            'granted_at' => $now, 'revoked_at' => null, 'revision' => 1,
            'idempotency_key' => $idempotencyKey, 'actor_reference' => $actor->value,
            'reason' => $reason, 'updated_at' => $now,
        ]);
        $this->history($participant->value, 1, 'granted', $actor, $reason,
            $this->snapshotData($participant->value, $ticket->value, $participantReference,
                $participantRole, $scopeReference, $purpose, $classification, $now, null, 1));

        return $participant;
    }

    public function revoke(CanonicalIdentifier $participant, int $expectedRevision,
        CanonicalIdentifier $actor, string $reason): int
    {
        $this->requireTransaction();
        $this->requireReason($reason);
        $row = DB::table('support_ticket_participants')->where('id', $participant->value)
            ->lockForUpdate()->first();
        if ($row === null || DatabaseRow::integer($row, 'revision') !== $expectedRevision) {
            throw new InvalidArgumentException('Support participant is unavailable or stale.');
        }
        if (DatabaseRow::value($row, 'revoked_at') !== null) {
            throw new InvalidArgumentException('Support participant is already revoked.');
        }
        $revision = $expectedRevision + 1;
        $now = now();
        $rowId = DatabaseRow::string($row, 'id');
        $this->history($rowId, $revision, 'revoked', $actor, $reason,
            $this->snapshotData($rowId, DatabaseRow::string($row, 'ticket_id'),
                DatabaseRow::string($row, 'participant_reference'), DatabaseRow::string($row, 'participant_role'),
                DatabaseRow::string($row, 'scope_reference'), DatabaseRow::string($row, 'purpose'),
                DatabaseRow::string($row, 'classification'), DatabaseRow::string($row, 'granted_at'), $now, $revision));
        DB::table('support_ticket_participants')->where('id', $rowId)->update([
            'revoked_at' => $now, 'revision' => $revision,
            'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => $now,
        ]);

        return $revision;
    }

    /** @return array<string,string|int|null> */
    public function assertCurrent(CanonicalIdentifier $participant, CanonicalIdentifier $ticket,
        string $participantReference, string $purpose): array
    {
        $this->requireTransaction();
        $row = DB::table('support_ticket_participants')->where('id', $participant->value)
            ->lockForUpdate()->first();
        if ($row === null || DatabaseRow::string($row, 'ticket_id') !== $ticket->value
            || DatabaseRow::string($row, 'participant_reference') !== $participantReference
            || DatabaseRow::string($row, 'purpose') !== $purpose
            || DatabaseRow::value($row, 'revoked_at') !== null) {
            throw new InvalidArgumentException('Support participant is unavailable or revoked.');
        }

        return $this->snapshotData(DatabaseRow::string($row, 'id'), DatabaseRow::string($row, 'ticket_id'),
            DatabaseRow::string($row, 'participant_reference'), DatabaseRow::string($row, 'participant_role'),
            DatabaseRow::string($row, 'scope_reference'), DatabaseRow::string($row, 'purpose'),
            DatabaseRow::string($row, 'classification'), DatabaseRow::string($row, 'granted_at'),
            DatabaseRow::nullableString($row, 'revoked_at'), DatabaseRow::integer($row, 'revision'));
    }

    /** @return array<string,string|int|null> */
    public function snapshot(CanonicalIdentifier $participant): array
    {
        $this->requireTransaction();
        $row = DB::table('support_ticket_participants')->where('id', $participant->value)
            ->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException('Support participant is unavailable.');
        }

        return $this->snapshotData(DatabaseRow::string($row, 'id'), DatabaseRow::string($row, 'ticket_id'),
            DatabaseRow::string($row, 'participant_reference'), DatabaseRow::string($row, 'participant_role'),
            DatabaseRow::string($row, 'scope_reference'), DatabaseRow::string($row, 'purpose'),
            DatabaseRow::string($row, 'classification'), DatabaseRow::string($row, 'granted_at'),
            DatabaseRow::nullableString($row, 'revoked_at'), DatabaseRow::integer($row, 'revision'));
    }

    /** @return array<string,string|int|null> */
    private function snapshotData(string $id, string $ticket, string $participant, string $role,
        string $scope, string $purpose, string $classification, DateTimeInterface|string $grantedAt,
        DateTimeInterface|string|null $revokedAt, int $revision): array
    {
        return ['record_family' => 'support', 'record_type' => 'support_ticket_participant',
            'record_id' => $id, 'ticket_id' => $ticket, 'participant_reference' => $participant,
            'participant_role' => $role, 'scope_reference' => $scope, 'purpose' => $purpose,
            'classification' => $classification,
            'granted_at' => $grantedAt instanceof DateTimeInterface ? $grantedAt->format(DATE_ATOM) : $grantedAt,
            'revoked_at' => $revokedAt instanceof DateTimeInterface ? $revokedAt->format(DATE_ATOM) : $revokedAt,
            'revision' => $revision];
    }

    /** @param array<string,string|int|null> $snapshot */
    private function history(string $participant, int $revision, string $action,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        try {
            $json = json_encode($snapshot, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Support participant history is unavailable.', previous: $exception);
        }
        DB::table('support_ticket_participant_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'participant_id' => $participant,
            'revision' => $revision, 'action' => $action, 'actor_reference' => $actor->value,
            'reason' => $reason, 'snapshot' => $json, 'recorded_at' => now(),
        ]);
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Support participant work requires its owning transaction.');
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
            throw new InvalidArgumentException('Support participant idempotency key is unavailable.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500
            || preg_match('/[\r\n\x00]/', $reason)) {
            throw new InvalidArgumentException('Support participant reason is invalid.');
        }
    }
}
