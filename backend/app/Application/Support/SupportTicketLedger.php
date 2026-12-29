<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists exact support-ticket context and lifecycle; it grants no authority and does not expose a route. */
final readonly class SupportTicketLedger
{
    public function __construct(private SupportTicketLifecycle $lifecycle = new SupportTicketLifecycle) {}

    public function materializeSubmitted(
        CanonicalIdentifier $ticket,
        string $ticketReference,
        string $ticketType,
        string $subject,
        string $description,
        string $requesterReference,
        string $accountContextReference,
        string $scopeReference,
        string $affectedEntityReference,
        string $originalProviderReference,
        string $currentProviderReference,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->requireTransaction();
        $this->requireReference($ticketReference, 80, 'Support ticket reference is unavailable.');
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{2,79}$/D', $ticketReference) !== 1) {
            throw new InvalidArgumentException('Support ticket reference is unavailable.');
        }
        if (! in_array($ticketType, ['incident', 'service_request', 'question', 'complaint', 'feature_request', 'security_incident'], true)
            || $subject === '' || trim($subject) !== $subject || str_contains($subject, "\0")
            || $description === '' || trim($description) !== $description || str_contains($description, "\0")) {
            throw new InvalidArgumentException('Support ticket content is unavailable.');
        }
        foreach ([$requesterReference, $accountContextReference, $scopeReference, $affectedEntityReference,
            $originalProviderReference, $currentProviderReference] as $reference) {
            $this->requireReference($reference, 150, 'Support ticket context binding is unavailable.');
        }
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);

        $existing = DB::table('support_tickets')->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()->first();
        if ($existing !== null) {
            if (! $this->sameTicket($existing, $ticket, $ticketReference, $ticketType, $subject, $description,
                $requesterReference, $accountContextReference, $scopeReference, $affectedEntityReference,
                $originalProviderReference, $currentProviderReference)) {
                throw new InvalidArgumentException('Support ticket idempotency binding conflicts.');
            }

            return;
        }
        if (DB::table('support_tickets')->where('id', $ticket->value)->exists()
            || DB::table('support_tickets')->where('ticket_reference', $ticketReference)->exists()) {
            throw new InvalidArgumentException('Support ticket identity already exists.');
        }
        $now = now();
        DB::table('support_tickets')->insert([
            'id' => $ticket->value, 'ticket_reference' => $ticketReference, 'ticket_type' => $ticketType,
            'subject' => $subject, 'description' => $description,
            'requester_reference' => $requesterReference, 'account_context_reference' => $accountContextReference,
            'scope_reference' => $scopeReference, 'affected_entity_reference' => $affectedEntityReference,
            'original_provider_reference' => $originalProviderReference,
            'current_provider_reference' => $currentProviderReference,
            'state' => SupportTicketState::Submitted->value, 'revision' => 1,
            'idempotency_key' => $idempotencyKey, 'actor_reference' => $actor->value,
            'reason' => $reason, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->history($ticket->value, 1, null, SupportTicketState::Submitted->value, $actor, $reason,
            $this->historySnapshot($ticket->value, $ticketReference, $ticketType, $requesterReference,
                $accountContextReference, $scopeReference, $affectedEntityReference,
                $originalProviderReference, $currentProviderReference, SupportTicketState::Submitted->value, 1));
    }

    public function transition(
        CanonicalIdentifier $ticket,
        int $expectedRevision,
        SupportTicketState $next,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireReason($reason);
        $row = DB::table('support_tickets')->where('id', $ticket->value)->lockForUpdate()->first();
        if ($row === null || DatabaseRow::integer($row, 'revision') !== $expectedRevision) {
            throw new InvalidArgumentException('Support ticket is unavailable or stale.');
        }
        $current = SupportTicketState::tryFrom(DatabaseRow::string($row, 'state'));
        if ($current === null) {
            throw new InvalidArgumentException('Support ticket transition is unavailable.');
        }
        $next = $this->lifecycle->transition($current, $next);
        $revision = $expectedRevision + 1;
        $rowId = DatabaseRow::string($row, 'id');
        $this->history($rowId, $revision, $current->value, $next->value, $actor, $reason,
            $this->historySnapshot($rowId, DatabaseRow::string($row, 'ticket_reference'), DatabaseRow::string($row, 'ticket_type'),
                DatabaseRow::string($row, 'requester_reference'), DatabaseRow::string($row, 'account_context_reference'),
                DatabaseRow::string($row, 'scope_reference'), DatabaseRow::string($row, 'affected_entity_reference'),
                DatabaseRow::string($row, 'original_provider_reference'), DatabaseRow::string($row, 'current_provider_reference'),
                $next->value, $revision));
        DB::table('support_tickets')->where('id', $rowId)->update([
            'state' => $next->value, 'revision' => $revision,
            'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
        ]);

        return $revision;
    }

    /** @return array<string,string|int> */
    public function snapshot(CanonicalIdentifier $ticket): array
    {
        $this->requireTransaction();
        $row = DB::table('support_tickets')->where('id', $ticket->value)->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException('Support ticket is unavailable.');
        }

        return [
            'record_family' => 'support', 'record_type' => 'support_ticket',
            'record_id' => DatabaseRow::string($row, 'id'), 'ticket_reference' => DatabaseRow::string($row, 'ticket_reference'),
            'ticket_type' => DatabaseRow::string($row, 'ticket_type'), 'requester_reference' => DatabaseRow::string($row, 'requester_reference'),
            'account_context_reference' => DatabaseRow::string($row, 'account_context_reference'),
            'scope_reference' => DatabaseRow::string($row, 'scope_reference'),
            'affected_entity_reference' => DatabaseRow::string($row, 'affected_entity_reference'),
            'original_provider_reference' => DatabaseRow::string($row, 'original_provider_reference'),
            'current_provider_reference' => DatabaseRow::string($row, 'current_provider_reference'),
            'state' => DatabaseRow::string($row, 'state'), 'revision' => DatabaseRow::integer($row, 'revision'),
        ];
    }

    private function sameTicket(
        object $row,
        CanonicalIdentifier $ticket,
        string $ticketReference,
        string $ticketType,
        string $subject,
        string $description,
        string $requesterReference,
        string $accountContextReference,
        string $scopeReference,
        string $affectedEntityReference,
        string $originalProviderReference,
        string $currentProviderReference,
    ): bool {
        return DatabaseRow::string($row, 'id') === $ticket->value
            && DatabaseRow::string($row, 'ticket_reference') === $ticketReference
            && DatabaseRow::string($row, 'ticket_type') === $ticketType
            && DatabaseRow::string($row, 'subject') === $subject
            && DatabaseRow::string($row, 'description') === $description
            && DatabaseRow::string($row, 'requester_reference') === $requesterReference
            && DatabaseRow::string($row, 'account_context_reference') === $accountContextReference
            && DatabaseRow::string($row, 'scope_reference') === $scopeReference
            && DatabaseRow::string($row, 'affected_entity_reference') === $affectedEntityReference
            && DatabaseRow::string($row, 'original_provider_reference') === $originalProviderReference
            && DatabaseRow::string($row, 'current_provider_reference') === $currentProviderReference;
    }

    /** @return array<string,string|int|null> */
    private function historySnapshot(
        string $id,
        string $reference,
        string $type,
        string $requester,
        string $account,
        string $scope,
        string $entity,
        string $originalProvider,
        string $currentProvider,
        string $state,
        int $revision,
    ): array {
        return [
            'id' => $id, 'ticket_reference' => $reference, 'ticket_type' => $type,
            'requester_reference' => $requester, 'account_context_reference' => $account,
            'scope_reference' => $scope, 'affected_entity_reference' => $entity,
            'original_provider_reference' => $originalProvider,
            'current_provider_reference' => $currentProvider, 'state' => $state, 'revision' => $revision,
        ];
    }

    /** @param array<string,string|int|null> $snapshot */
    private function history(string $ticket, int $revision, ?string $from, string $to,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        try {
            $json = json_encode($snapshot, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Support ticket history is unavailable.', previous: $exception);
        }
        DB::table('support_ticket_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'ticket_id' => $ticket,
            'revision' => $revision, 'from_state' => $from, 'to_state' => $to,
            'actor_reference' => $actor->value, 'reason' => $reason,
            'snapshot' => $json, 'recorded_at' => DB::raw('clock_timestamp()'),
        ]);
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Support ticket work requires its owning transaction.');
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
            throw new InvalidArgumentException('Support ticket idempotency key is unavailable.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Support ticket operation reason is invalid.');
        }
    }
}
