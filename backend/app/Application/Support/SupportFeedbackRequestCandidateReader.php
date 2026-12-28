<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Identifies one eligible feedback-request candidate without sending or mutating support records. */
final readonly class SupportFeedbackRequestCandidateReader
{
    /** @return array{ticket:string,closed_revision:int,closed_at:CarbonImmutable,idempotency_key:string}|null */
    public function eligible(CanonicalIdentifier $ticket): ?array
    {
        return DB::transaction(function () use ($ticket): ?array {
            $row = DB::table('support_tickets')->where('id', $ticket->value)->lockForUpdate()->first([
                'state', 'revision',
            ]);
            if ($row === null || ! is_numeric($row->revision ?? null)) {
                throw new InvalidArgumentException('Support ticket is unavailable for feedback request planning.');
            }
            if ($row->state !== SupportTicketState::Closed->value) {
                return null;
            }

            $closure = DB::table('support_ticket_history')->where('ticket_id', $ticket->value)
                ->where('to_state', SupportTicketState::Closed->value)->orderByDesc('revision')
                ->first(['revision', 'recorded_at']);
            $latest = DB::table('support_ticket_history')->where('ticket_id', $ticket->value)
                ->orderByDesc('revision')->first(['revision', 'to_state']);
            if ($closure === null || $latest === null || ! is_numeric($closure->revision ?? null)
                || ! is_numeric($latest->revision ?? null) || (int) $row->revision !== (int) $closure->revision
                || (int) $latest->revision !== (int) $closure->revision
                || $latest->to_state !== SupportTicketState::Closed->value
                || ! is_string($closure->recorded_at ?? null)) {
                return null;
            }
            if (DB::table('support_ticket_feedback')->where('ticket_id', $ticket->value)->exists()) {
                return null;
            }

            try {
                $closedAt = CarbonImmutable::parse($closure->recorded_at)->utc();
            } catch (\Throwable $exception) {
                throw new InvalidArgumentException('Support closure timestamp is unavailable.', previous: $exception);
            }

            return [
                'ticket' => $ticket->value, 'closed_revision' => (int) $closure->revision,
                'closed_at' => $closedAt,
                'idempotency_key' => 'support_feedback_request_'.$ticket->value.'_'.(int) $closure->revision,
            ];
        }, 3);
    }
}
