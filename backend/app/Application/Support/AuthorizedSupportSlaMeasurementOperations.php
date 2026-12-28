<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use DateTimeInterface;

/** Applies central authority and exact ticket binding before SLA evidence is recorded. */
final readonly class AuthorizedSupportSlaMeasurementOperations
{
    public function __construct(
        private SupportSlaMeasurementLedger $ledger,
        private SupportTicketLedger $tickets,
        private AuthorityChangeGuard $authority,
    ) {}

    public function record(
        CanonicalIdentifier $measurement,
        CanonicalIdentifier $ticket,
        int $ticketRevision,
        string $cycleReference,
        SupportSlaCycleType $cycleType,
        SupportSlaMeasurementOutcome $outcome,
        string $policyReference,
        string $policyVersion,
        string $calendarReference,
        string $calendarVersion,
        string $calendarTimezone,
        DateTimeInterface $eventAt,
        ?int $elapsedSeconds,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $before = $this->tickets->snapshot($ticket);
        $this->authority->verify('support_sla_measurements.record', $actor, $before, [
            ...$before,
            'record_family' => 'support', 'record_type' => 'support_ticket_sla_measurement',
            'record_id' => $measurement->value, 'ticket_id' => $ticket->value,
            'ticket_revision' => $ticketRevision, 'cycle_reference' => $cycleReference,
            'cycle_type' => $cycleType->value, 'outcome' => $outcome->value,
            'policy_reference' => $policyReference, 'policy_version' => $policyVersion,
            'calendar_reference' => $calendarReference, 'calendar_version' => $calendarVersion,
            'calendar_timezone' => $calendarTimezone, 'event_at' => $eventAt->format(DATE_ATOM),
            'elapsed_seconds' => $elapsedSeconds,
        ], $reason);

        return $this->ledger->record(
            $measurement, $ticket, $ticketRevision, $cycleReference, $cycleType, $outcome,
            $policyReference, $policyVersion, $calendarReference, $calendarVersion, $calendarTimezone,
            $eventAt, $elapsedSeconds, $idempotencyKey, $actor, $reason,
        );
    }
}
