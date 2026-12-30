<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists exact desk/queue responsibility intervals without granting eligibility or resetting SLA state. */
final readonly class SupportResponsibilityLedger
{
    public function assign(
        CanonicalIdentifier $responsibility,
        CanonicalIdentifier $ticket,
        int $ticketRevision,
        string $assignmentReference,
        string $deskReference,
        string $queueReference,
        ?string $agentReference,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->requireTransaction();
        $this->requireReference($assignmentReference, 80, 'Support assignment reference is unavailable.');
        $this->requireReference($deskReference, 150, 'Support desk reference is unavailable.');
        $this->requireReference($queueReference, 150, 'Support queue reference is unavailable.');
        if ($agentReference !== null) {
            $this->requireReference($agentReference, 150, 'Support agent reference is unavailable.');
        }
        if ($ticketRevision < 1) {
            throw new InvalidArgumentException('Support assignment ticket revision is unavailable.');
        }
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);
        $ticketRow = DB::table('support_tickets')->where('id', $ticket->value)->lockForUpdate()->first();
        if ($ticketRow === null || DatabaseRow::integer($ticketRow, 'revision') !== $ticketRevision
            || ! in_array(DatabaseRow::string($ticketRow, 'state'), [
                SupportTicketState::Submitted->value, SupportTicketState::InProgress->value,
                SupportTicketState::AwaitingCustomer->value, SupportTicketState::AwaitingExternal->value,
            ], true)) {
            throw new InvalidArgumentException('Support assignment requires an exact assignable ticket revision.');
        }
        $existing = DB::table('support_ticket_responsibilities')->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()->first();
        if ($existing !== null) {
            if (DatabaseRow::string($existing, 'id') !== $responsibility->value
                || DatabaseRow::string($existing, 'ticket_id') !== $ticket->value
                || DatabaseRow::integer($existing, 'ticket_revision') !== $ticketRevision
                || DatabaseRow::string($existing, 'assignment_reference') !== $assignmentReference
                || DatabaseRow::string($existing, 'desk_reference') !== $deskReference
                || DatabaseRow::string($existing, 'queue_reference') !== $queueReference
                || DatabaseRow::nullableString($existing, 'agent_reference') !== $agentReference) {
                throw new InvalidArgumentException('Support assignment idempotency binding conflicts.');
            }

            return $responsibility;
        }
        if (DB::table('support_ticket_responsibilities')->where('id', $responsibility->value)->exists()
            || DB::table('support_ticket_responsibilities')->where('assignment_reference', $assignmentReference)->exists()) {
            throw new InvalidArgumentException('Support assignment identity already exists.');
        }
        $current = DB::table('support_ticket_responsibilities')->where('ticket_id', $ticket->value)
            ->whereNull('ended_at')->lockForUpdate()->first();
        if ($current !== null && DatabaseRow::string($current, 'desk_reference') === $deskReference
            && DatabaseRow::string($current, 'queue_reference') === $queueReference
            && DatabaseRow::nullableString($current, 'agent_reference') === $agentReference) {
            throw new InvalidArgumentException('Support assignment is already current.');
        }
        $now = now();
        if ($current !== null) {
            $currentId = DatabaseRow::string($current, 'id');
            $this->history($currentId, 2, 'ended', $actor, $reason, $this->snapshotRow($current, $now));
            DB::table('support_ticket_responsibilities')->where('id', $currentId)->update(['ended_at' => $now]);
        }
        DB::table('support_ticket_responsibilities')->insert([
            'id' => $responsibility->value, 'ticket_id' => $ticket->value, 'ticket_revision' => $ticketRevision,
            'assignment_reference' => $assignmentReference, 'desk_reference' => $deskReference,
            'queue_reference' => $queueReference, 'agent_reference' => $agentReference,
            'started_at' => $now, 'ended_at' => null, 'idempotency_key' => $idempotencyKey,
            'actor_reference' => $actor->value, 'reason' => $reason,
        ]);
        $this->history($responsibility->value, 1, 'assigned', $actor, $reason, [
            'id' => $responsibility->value, 'ticket_id' => $ticket->value, 'ticket_revision' => $ticketRevision,
            'assignment_reference' => $assignmentReference, 'desk_reference' => $deskReference,
            'queue_reference' => $queueReference, 'agent_reference' => $agentReference,
            'started_at' => $now->toISOString(), 'ended_at' => null,
        ]);

        return $responsibility;
    }

    /** @return array<string,string|int|null> */
    public function snapshot(CanonicalIdentifier $ticket): array
    {
        $this->requireTransaction();
        $row = DB::table('support_ticket_responsibilities')->where('ticket_id', $ticket->value)
            ->whereNull('ended_at')->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException('Current support responsibility is unavailable.');
        }

        return [
            'record_family' => 'support', 'record_type' => 'support_ticket_responsibility',
            'record_id' => DatabaseRow::string($row, 'id'), 'ticket_id' => DatabaseRow::string($row, 'ticket_id'),
            'ticket_revision' => DatabaseRow::integer($row, 'ticket_revision'),
            'desk_reference' => DatabaseRow::string($row, 'desk_reference'),
            'queue_reference' => DatabaseRow::string($row, 'queue_reference'),
            'agent_reference' => DatabaseRow::nullableString($row, 'agent_reference'),
        ];
    }

    /** @return array<string,string|int|null> */
    private function snapshotRow(object $row, DateTimeInterface|string $endedAt): array
    {
        return [
            'id' => DatabaseRow::string($row, 'id'), 'ticket_id' => DatabaseRow::string($row, 'ticket_id'),
            'ticket_revision' => DatabaseRow::integer($row, 'ticket_revision'),
            'assignment_reference' => DatabaseRow::string($row, 'assignment_reference'),
            'desk_reference' => DatabaseRow::string($row, 'desk_reference'),
            'queue_reference' => DatabaseRow::string($row, 'queue_reference'),
            'agent_reference' => DatabaseRow::nullableString($row, 'agent_reference'),
            'started_at' => DatabaseRow::string($row, 'started_at'),
            'ended_at' => $endedAt instanceof DateTimeInterface ? $endedAt->format(DATE_ATOM) : $endedAt,
        ];
    }

    /** @param array<string,string|int|null> $snapshot */
    private function history(string $responsibility, int $revision, string $action,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        try {
            $json = json_encode($snapshot, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Support responsibility history is unavailable.', previous: $exception);
        }
        DB::table('support_ticket_responsibility_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'responsibility_id' => $responsibility,
            'revision' => $revision, 'action' => $action, 'actor_reference' => $actor->value,
            'reason' => $reason, 'snapshot' => $json, 'recorded_at' => DB::raw('clock_timestamp()'),
        ]);
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Support responsibility work requires its owning transaction.');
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
            throw new InvalidArgumentException('Support assignment idempotency key is unavailable.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Support assignment operation reason is invalid.');
        }
    }
}
