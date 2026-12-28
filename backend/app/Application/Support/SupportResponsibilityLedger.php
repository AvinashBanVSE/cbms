<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Identity\CanonicalIdentifier;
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
        if ($ticketRow === null || ! is_numeric($ticketRow->revision ?? null)
            || (int) $ticketRow->revision !== $ticketRevision
            || ! in_array($ticketRow->state, [
                SupportTicketState::Submitted->value, SupportTicketState::InProgress->value,
                SupportTicketState::AwaitingCustomer->value, SupportTicketState::AwaitingExternal->value,
            ], true)) {
            throw new InvalidArgumentException('Support assignment requires an exact assignable ticket revision.');
        }
        $existing = DB::table('support_ticket_responsibilities')->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()->first();
        if ($existing !== null) {
            if ($existing->id !== $responsibility->value || $existing->ticket_id !== $ticket->value
                || (int) $existing->ticket_revision !== $ticketRevision || $existing->assignment_reference !== $assignmentReference
                || $existing->desk_reference !== $deskReference || $existing->queue_reference !== $queueReference
                || $existing->agent_reference !== $agentReference) {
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
        if ($current !== null && $current->desk_reference === $deskReference
            && $current->queue_reference === $queueReference && $current->agent_reference === $agentReference) {
            throw new InvalidArgumentException('Support assignment is already current.');
        }
        $now = now();
        if ($current !== null) {
            $this->history((string) $current->id, 2, 'ended', $actor, $reason, $this->snapshotRow($current, $now));
            DB::table('support_ticket_responsibilities')->where('id', $current->id)->update(['ended_at' => $now]);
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
        if ($row === null || ! is_numeric($row->ticket_revision ?? null)) {
            throw new InvalidArgumentException('Current support responsibility is unavailable.');
        }

        return [
            'record_family' => 'support', 'record_type' => 'support_ticket_responsibility',
            'record_id' => (string) $row->id, 'ticket_id' => (string) $row->ticket_id,
            'ticket_revision' => (int) $row->ticket_revision, 'desk_reference' => (string) $row->desk_reference,
            'queue_reference' => (string) $row->queue_reference, 'agent_reference' => $row->agent_reference,
        ];
    }

    /** @return array<string,string|int|null> */
    private function snapshotRow(object $row, mixed $endedAt): array
    {
        return [
            'id' => (string) $row->id, 'ticket_id' => (string) $row->ticket_id,
            'ticket_revision' => (int) $row->ticket_revision, 'assignment_reference' => (string) $row->assignment_reference,
            'desk_reference' => (string) $row->desk_reference, 'queue_reference' => (string) $row->queue_reference,
            'agent_reference' => $row->agent_reference, 'started_at' => (string) $row->started_at,
            'ended_at' => $endedAt instanceof \DateTimeInterface ? $endedAt->format(DATE_ATOM) : (string) $endedAt,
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
            'reason' => $reason, 'snapshot' => $json, 'recorded_at' => now(),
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
