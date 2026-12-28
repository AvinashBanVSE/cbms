<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Reads due reminder candidates for the current resolution cycle; it never dispatches or changes ticket state. */
final readonly class SupportResolutionReminderCandidateReader
{
    public function __construct(private SupportResolutionReminderSchedule $schedule = new SupportResolutionReminderSchedule()) {}

    /** @return list<array{day:int,due_at:CarbonImmutable,valid_until:CarbonImmutable,idempotency_key:string,resolution_revision:int,materialized:bool}> */
    public function scheduled(CanonicalIdentifier $ticket): array
    {
        return DB::transaction(function () use ($ticket): array {
            $row = DB::table('support_tickets')->where('id', $ticket->value)->lockForUpdate()->first([
                'state', 'revision',
            ]);
            if ($row === null || ! is_numeric($row->revision ?? null)) {
                throw new InvalidArgumentException('Support ticket is unavailable for reminder planning.');
            }
            if ($row->state !== SupportTicketState::Resolved->value) {
                return [];
            }

            $resolution = DB::table('support_ticket_history')->where('ticket_id', $ticket->value)
                ->where('to_state', SupportTicketState::Resolved->value)->orderByDesc('revision')
                ->first(['revision', 'recorded_at']);
            $latest = DB::table('support_ticket_history')->where('ticket_id', $ticket->value)
                ->orderByDesc('revision')->first(['revision', 'to_state']);
            if ($resolution === null || $latest === null || ! is_numeric($resolution->revision ?? null)
                || ! is_numeric($latest->revision ?? null) || (int) $latest->revision !== (int) $resolution->revision
                || $latest->to_state !== SupportTicketState::Resolved->value
                || ! is_string($resolution->recorded_at ?? null)) {
                return [];
            }

            try {
                $resolvedAt = CarbonImmutable::parse($resolution->recorded_at)->utc();
            } catch (\Throwable $exception) {
                throw new InvalidArgumentException('Support resolution timestamp is unavailable.', previous: $exception);
            }

            $candidates = [];
            foreach ($this->schedule->reminders($resolvedAt) as $reminder) {
                if ($reminder['due_at']->greaterThan($currentTime)) {
                    continue;
                }
                $idempotencyKey = 'support_resolution_reminder_'.$ticket->value.'_'.(int) $resolution->revision
                    .'_'.$reminder['day'];
                $candidates[] = [
                    'day' => $reminder['day'], 'due_at' => $reminder['due_at'], 'valid_until' => $reminder['valid_until'],
                    'idempotency_key' => $idempotencyKey, 'resolution_revision' => (int) $resolution->revision,
                    'materialized' => DB::table('communication_notification_schedule_occurrences')
                        ->where('idempotency_key', $idempotencyKey)->exists(),
                ];
            }

            return $candidates;
        }, 3);
    }

    /** @return list<array{day:int,due_at:CarbonImmutable,valid_until:CarbonImmutable,idempotency_key:string,resolution_revision:int,materialized:bool}> */
    public function due(CanonicalIdentifier $ticket, CarbonImmutable $now): array
    {
        $currentTime = $now->utc();

        return array_values(array_filter(
            $this->scheduled($ticket),
            static fn (array $candidate): bool => ! $candidate['due_at']->greaterThan($currentTime),
        ));
    }
}
