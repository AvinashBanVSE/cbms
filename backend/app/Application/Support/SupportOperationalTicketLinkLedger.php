<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Links tickets to exact incident/problem records without changing either lifecycle or exposing projections. */
final readonly class SupportOperationalTicketLinkLedger
{
    public function linkMajorIncident(
        CanonicalIdentifier $link,
        CanonicalIdentifier $ticket,
        int $ticketRevision,
        CanonicalIdentifier $incident,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->link($link, $ticket, $ticketRevision, 'major_incident', $incident, $idempotencyKey, $actor, $reason);
    }

    public function linkProblem(
        CanonicalIdentifier $link,
        CanonicalIdentifier $ticket,
        int $ticketRevision,
        CanonicalIdentifier $problem,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->link($link, $ticket, $ticketRevision, 'support_problem', $problem, $idempotencyKey, $actor, $reason);
    }

    /** @return array<string,string|int> */
    public function snapshot(CanonicalIdentifier $link): array
    {
        $this->requireTransaction();
        $row = DB::table('support_operational_ticket_links')->where('id', $link->value)->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException('Support operational ticket link is unavailable.');
        }

        return [
            'record_family' => 'support', 'record_type' => 'support_ticket_operational_link',
            'record_id' => DatabaseRow::string($row, 'id'), 'ticket_id' => DatabaseRow::string($row, 'ticket_id'),
            'ticket_revision' => DatabaseRow::integer($row, 'ticket_revision'),
            'operational_record_type' => DatabaseRow::string($row, 'operational_record_type'),
            'operational_record_id' => DatabaseRow::string($row, 'operational_record_id'),
        ];
    }

    private function link(
        CanonicalIdentifier $link,
        CanonicalIdentifier $ticket,
        int $ticketRevision,
        string $recordType,
        CanonicalIdentifier $record,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->requireTransaction();
        if ($ticketRevision < 1 || ! in_array($recordType, ['major_incident', 'support_problem'], true)) {
            throw new InvalidArgumentException('Support operational ticket link binding is unavailable.');
        }
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);
        $ticketRow = DB::table('support_tickets')->where('id', $ticket->value)->lockForUpdate()->first();
        if ($ticketRow === null || DatabaseRow::integer($ticketRow, 'revision') !== $ticketRevision) {
            throw new InvalidArgumentException('Support operational ticket link has a stale ticket binding.');
        }
        $table = $recordType === 'major_incident' ? 'support_major_incidents' : 'support_problems';
        if (DB::table($table)->where('id', $record->value)->lockForUpdate()->first() === null) {
            throw new InvalidArgumentException('Support operational ticket link target is unavailable.');
        }
        $existing = DB::table('support_operational_ticket_links')->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()->first();
        if ($existing !== null) {
            if ($existing->id !== $link->value || $existing->ticket_id !== $ticket->value
                || DatabaseRow::integer($existing, 'ticket_revision') !== $ticketRevision
                || $existing->operational_record_type !== $recordType || $existing->operational_record_id !== $record->value) {
                throw new InvalidArgumentException('Support operational ticket link idempotency conflicts.');
            }

            return;
        }
        if (DB::table('support_operational_ticket_links')->where('id', $link->value)->exists()
            || DB::table('support_operational_ticket_links')->where('ticket_id', $ticket->value)
                ->where('operational_record_type', $recordType)->where('operational_record_id', $record->value)->exists()) {
            throw new InvalidArgumentException('Support operational ticket link already exists.');
        }
        $now = now();
        DB::table('support_operational_ticket_links')->insert([
            'id' => $link->value, 'ticket_id' => $ticket->value, 'ticket_revision' => $ticketRevision,
            'operational_record_type' => $recordType, 'operational_record_id' => $record->value,
            'idempotency_key' => $idempotencyKey, 'actor_reference' => $actor->value,
            'reason' => $reason, 'created_at' => $now,
        ]);
        $snapshot = [
            'id' => $link->value, 'ticket_id' => $ticket->value, 'ticket_revision' => $ticketRevision,
            'operational_record_type' => $recordType, 'operational_record_id' => $record->value,
        ];
        try {
            $json = json_encode($snapshot, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Support operational ticket-link history is unavailable.', previous: $exception);
        }
        DB::table('support_operational_ticket_link_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'link_id' => $link->value, 'revision' => 1,
            'actor_reference' => $actor->value, 'reason' => $reason, 'snapshot' => $json, 'recorded_at' => $now,
        ]);
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Support operational ticket-link work requires its owning transaction.');
        }
    }

    private function requireIdempotencyKey(string $value): void
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,199}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Support operational ticket-link idempotency key is unavailable.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Support operational ticket-link operation reason is invalid.');
        }
    }
}
