<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\SupportSlaCycleType;
use App\Application\Support\SupportSlaMeasurementLedger;
use App\Application\Support\SupportSlaMeasurementOutcome;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportSlaMeasurementLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_measurement_records_exact_versioned_evidence_and_idempotent_replay(): void
    {
        $tickets = new SupportTicketLedger();
        $measurements = new SupportSlaMeasurementLedger();
        $ticket = CanonicalIdentifier::generate();
        $measurement = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $eventAt = CarbonImmutable::parse('2026-12-30 10:15:00 Asia/Kolkata');

        DB::transaction(function () use ($tickets, $measurements, $ticket, $measurement, $actor, $eventAt): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000060', 'incident', 'SLA ticket', 'Details.',
                'requester-60', 'account-60', 'organization-60', 'unit-60', 'provider-60', 'provider-60',
                'support-ticket-key-60', $actor, 'materialize SLA ticket',
            );
            $measurements->record(
                $measurement, $ticket, 1, 'cycle-60', SupportSlaCycleType::FirstMeaningfulResponse,
                SupportSlaMeasurementOutcome::Started, 'policy-60', 'v1', 'calendar-60', 'v1',
                'Asia/Kolkata', $eventAt, null, 'support-sla-key-60', $actor, 'start first response cycle',
            );
            $measurements->record(
                $measurement, $ticket, 1, 'cycle-60', SupportSlaCycleType::FirstMeaningfulResponse,
                SupportSlaMeasurementOutcome::Started, 'policy-60', 'v1', 'calendar-60', 'v1',
                'Asia/Kolkata', $eventAt, null, 'support-sla-key-60', $actor, 'start first response cycle',
            );

            self::assertSame(1, DB::table('support_ticket_sla_measurements')->count());
            self::assertSame('first_meaningful_response', DB::table('support_ticket_sla_measurements')
                ->where('id', $measurement->value)->value('cycle_type'));
        });
    }

    public function test_measurement_rejects_completed_outcome_without_actual_interval(): void
    {
        $tickets = new SupportTicketLedger();
        $measurements = new SupportSlaMeasurementLedger();
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($tickets, $measurements, $ticket, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000061', 'question', 'SLA rejection ticket', 'Details.',
                'requester-61', 'account-61', 'organization-61', 'unit-61', 'provider-61', 'provider-61',
                'support-ticket-key-61', $actor, 'materialize SLA rejection ticket',
            );
            $measurements->record(
                CanonicalIdentifier::generate(), $ticket, 1, 'cycle-61', SupportSlaCycleType::Resolution,
                SupportSlaMeasurementOutcome::Met, 'policy-61', 'v1', 'calendar-61', 'v1',
                'Asia/Kolkata', CarbonImmutable::now(), null, 'support-sla-key-61', $actor,
                'reject missing elapsed interval',
            );
        });
    }
}
