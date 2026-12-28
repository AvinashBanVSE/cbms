<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Closes only an unchanged, due resolution cycle through the canonical audited ticket ledger. */
final readonly class SupportResolutionAutoCloser
{
    public function __construct(
        private SupportResolutionReminderSchedule $schedule = new SupportResolutionReminderSchedule(),
        private SupportTicketLedger $tickets = new SupportTicketLedger(),
    ) {}

    public function closeIfDue(
        CanonicalIdentifier $ticket,
        CarbonImmutable $now,
        CanonicalIdentifier $actor,
        string $reason,
    ): ?int {
        return DB::transaction(function () use ($ticket, $now, $actor, $reason): ?int {
            $row = DB::table('support_tickets')->where('id', $ticket->value)->lockForUpdate()->first([
                'state', 'revision',
            ]);
            if ($row === null || ! is_numeric($row->revision ?? null)) {
                throw new InvalidArgumentException('Support ticket is unavailable for automatic closure.');
            }
            if ($row->state !== SupportTicketState::Resolved->value) {
                return null;
            }

            $resolution = DB::table('support_ticket_history')->where('ticket_id', $ticket->value)
                ->where('to_state', SupportTicketState::Resolved->value)->orderByDesc('revision')
                ->first(['revision', 'recorded_at']);
            $latest = DB::table('support_ticket_history')->where('ticket_id', $ticket->value)
                ->orderByDesc('revision')->first(['revision', 'to_state']);
            if ($resolution === null || $latest === null || ! is_numeric($resolution->revision ?? null)
                || ! is_numeric($latest->revision ?? null) || (int) $row->revision !== (int) $resolution->revision
                || (int) $latest->revision !== (int) $resolution->revision
                || $latest->to_state !== SupportTicketState::Resolved->value
                || ! is_string($resolution->recorded_at ?? null)) {
                return null;
            }

            try {
                $resolvedAt = CarbonImmutable::parse($resolution->recorded_at)->utc();
                $currentTime = $now->utc();
            } catch (\Throwable $exception) {
                throw new InvalidArgumentException('Support resolution timestamp is unavailable.', previous: $exception);
            }
            if ($this->schedule->automaticClosureAt($resolvedAt)->greaterThan($currentTime)) {
                return null;
            }

            return $this->tickets->transition(
                $ticket, (int) $row->revision, SupportTicketState::Closed, $actor, $reason,
            );
        }, 3);
    }
}
