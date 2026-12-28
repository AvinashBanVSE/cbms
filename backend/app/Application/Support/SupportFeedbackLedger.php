<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists one customer feedback record for a closed ticket; it never mutates the ticket lifecycle. */
final readonly class SupportFeedbackLedger
{
    public function submit(
        CanonicalIdentifier $feedback,
        CanonicalIdentifier $ticket,
        int $ticketRevision,
        CanonicalIdentifier $respondent,
        int $rating,
        ?string $comment,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->requireTransaction();
        if ($rating < 1 || $rating > 5) {
            throw new InvalidArgumentException('Support feedback rating is unavailable.');
        }
        if ($ticketRevision < 1) {
            throw new InvalidArgumentException('Support feedback ticket revision is unavailable.');
        }
        if ($comment !== null && ($comment === '' || trim($comment) !== $comment || str_contains($comment, "\0"))) {
            throw new InvalidArgumentException('Support feedback comment is unavailable.');
        }
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);
        $ticketRow = DB::table('support_tickets')->where('id', $ticket->value)->lockForUpdate()->first();
        if ($ticketRow === null || $ticketRow->state !== SupportTicketState::Closed->value
            || ! is_numeric($ticketRow->revision ?? null) || (int) $ticketRow->revision !== $ticketRevision) {
            throw new InvalidArgumentException('Support feedback requires the exact closed ticket revision.');
        }
        $existing = DB::table('support_ticket_feedback')->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()->first();
        if ($existing !== null) {
            if ($existing->id !== $feedback->value || $existing->ticket_id !== $ticket->value
                || (int) $existing->ticket_revision !== $ticketRevision || $existing->respondent_reference !== $respondent->value
                || (int) $existing->rating !== $rating || $existing->comment !== $comment) {
                throw new InvalidArgumentException('Support feedback idempotency binding conflicts.');
            }

            return $feedback;
        }
        if (DB::table('support_ticket_feedback')->where('id', $feedback->value)->exists()
            || DB::table('support_ticket_feedback')->where('ticket_id', $ticket->value)->exists()) {
            throw new InvalidArgumentException('Support feedback already exists for this ticket.');
        }
        $now = now();
        DB::table('support_ticket_feedback')->insert([
            'id' => $feedback->value, 'ticket_id' => $ticket->value, 'ticket_revision' => $ticketRevision,
            'respondent_reference' => $respondent->value, 'rating' => $rating, 'comment' => $comment,
            'idempotency_key' => $idempotencyKey, 'actor_reference' => $actor->value,
            'reason' => $reason, 'created_at' => $now,
        ]);
        $snapshot = [
            'id' => $feedback->value, 'ticket_id' => $ticket->value, 'ticket_revision' => $ticketRevision,
            'respondent_reference' => $respondent->value, 'rating' => $rating, 'comment' => $comment,
        ];
        try {
            $json = json_encode($snapshot, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Support feedback history is unavailable.', previous: $exception);
        }
        DB::table('support_ticket_feedback_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'feedback_id' => $feedback->value,
            'revision' => 1, 'actor_reference' => $actor->value, 'reason' => $reason,
            'snapshot' => $json, 'recorded_at' => $now,
        ]);

        return $feedback;
    }

    /** @return array<string,string|int|null> */
    public function snapshot(CanonicalIdentifier $feedback): array
    {
        $this->requireTransaction();
        $row = DB::table('support_ticket_feedback')->where('id', $feedback->value)->lockForUpdate()->first();
        if ($row === null || ! is_numeric($row->ticket_revision ?? null)) {
            throw new InvalidArgumentException('Support feedback is unavailable.');
        }

        return [
            'record_family' => 'support', 'record_type' => 'support_feedback', 'record_id' => (string) $row->id,
            'ticket_id' => (string) $row->ticket_id, 'ticket_revision' => (int) $row->ticket_revision,
            'respondent_reference' => (string) $row->respondent_reference, 'rating' => (int) $row->rating,
        ];
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Support feedback work requires its owning transaction.');
        }
    }

    private function requireIdempotencyKey(string $value): void
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,199}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Support feedback idempotency key is unavailable.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Support feedback operation reason is invalid.');
        }
    }
}
