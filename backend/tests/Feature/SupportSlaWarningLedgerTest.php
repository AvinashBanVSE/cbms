<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\SupportSlaCycleType;
use App\Application\Support\SupportSlaMeasurementLedger;
use App\Application\Support\SupportSlaMeasurementOutcome;
use App\Application\Support\SupportSlaPolicyVersionLedger;
use App\Application\Support\SupportSlaThresholdPolicy;
use App\Application\Support\SupportSlaWarningLedger;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportSlaWarningLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_policy_versions_reject_overlapping_effective_windows(): void
    {
        $actor = CanonicalIdentifier::generate();
        $policies = new SupportSlaPolicyVersionLedger;
        $first = CanonicalIdentifier::generate();
        $second = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Support SLA policy effective windows overlap.');

        DB::transaction(function () use ($actor, $policies, $first, $second): void {
            $policies->define(
                $first, 'policy-overlap', 'v1', SupportSlaCycleType::Resolution, 3600,
                SupportSlaThresholdPolicy::defaultThresholds(), false,
                CarbonImmutable::parse('2027-01-01 00:00:00 UTC'),
                CarbonImmutable::parse('2027-02-01 00:00:00 UTC'), $actor,
                'define first non-overlapping policy version',
            );
            $policies->define(
                $second, 'policy-overlap', 'v2', SupportSlaCycleType::Resolution, 7200,
                SupportSlaThresholdPolicy::defaultThresholds(), false,
                CarbonImmutable::parse('2027-01-15 00:00:00 UTC'), null, $actor,
                'reject overlapping policy version',
            );
        });
    }

    public function test_warning_emission_is_version_bound_and_idempotent_per_threshold_cycle(): void
    {
        $actor = CanonicalIdentifier::generate();
        $ticket = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $measurement = CanonicalIdentifier::generate();
        $laterMeasurement = CanonicalIdentifier::generate();
        $tickets = new SupportTicketLedger;
        $policies = new SupportSlaPolicyVersionLedger;
        $measurements = new SupportSlaMeasurementLedger;
        $warnings = new SupportSlaWarningLedger;

        DB::transaction(function () use (
            $actor, $ticket, $policy, $measurement, $laterMeasurement, $tickets, $policies, $measurements, $warnings,
        ): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-SLA-WARN-001', 'service_request', 'SLA warning ticket', 'Details.',
                'requester-sla-warning', 'account-sla-warning', 'organization-sla-warning',
                'unit-sla-warning', 'provider-sla-warning', 'provider-sla-warning',
                'support-sla-warning-ticket', $actor, 'materialize SLA warning ticket',
            );
            $policies->define(
                $policy, 'policy-sla-warning', 'v1', SupportSlaCycleType::Resolution, 100,
                SupportSlaThresholdPolicy::defaultThresholds(), false,
                CarbonImmutable::parse('2027-01-01 00:00:00 UTC'), null, $actor,
                'define SLA warning policy',
            );
            $measurements->record(
                $measurement, $ticket, 1, 'cycle-sla-warning', SupportSlaCycleType::Resolution,
                SupportSlaMeasurementOutcome::Unknown, 'policy-sla-warning', 'v1', 'calendar-sla-warning',
                'v1', 'Asia/Kolkata', CarbonImmutable::parse('2027-01-02 12:00:00 Asia/Kolkata'),
                75, 'measurement-sla-warning', $actor, 'record SLA warning measurement',
            );

            $first = $warnings->emitForMeasurement($measurement, $actor, 'emit SLA warnings');
            $second = $warnings->emitForMeasurement($measurement, $actor, 'replay SLA warnings');

            self::assertCount(2, $first);
            self::assertSame(array_map(static fn (CanonicalIdentifier $id): string => $id->value, $first),
                array_map(static fn (CanonicalIdentifier $id): string => $id->value, $second));

            $measurements->record(
                $laterMeasurement, $ticket, 1, 'cycle-sla-warning', SupportSlaCycleType::Resolution,
                SupportSlaMeasurementOutcome::Unknown, 'policy-sla-warning', 'v1', 'calendar-sla-warning',
                'v1', 'Asia/Kolkata', CarbonImmutable::parse('2027-01-02 12:10:00 Asia/Kolkata'),
                100, 'measurement-sla-warning-later', $actor, 'record exact-target SLA warning measurement',
            );
            $third = $warnings->emitForMeasurement($laterMeasurement, $actor, 'emit exact-target SLA warnings');

            self::assertCount(4, $third);
            self::assertSame(4, DB::table('support_ticket_sla_warnings')->count());
            self::assertSame(['0.5000', '0.7500', '0.9000', '1.0000'], DB::table('support_ticket_sla_warnings')
                ->orderBy('threshold')->pluck('threshold')->map(static function (mixed $value): string {
                    if (! is_string($value)) {
                        throw new InvalidArgumentException('SLA warning threshold evidence is unavailable.');
                    }

                    return $value;
                })->all());
        });
    }
}
