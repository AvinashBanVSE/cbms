<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Support\AuthorizedSupportSlaMeasurementOperations;
use App\Application\Support\SupportSlaCycleType;
use App\Application\Support\SupportSlaInterval;
use App\Application\Support\SupportSlaMeasurementLedger;
use App\Application\Support\SupportSlaMeasurementOutcome;
use App\Application\Support\SupportSlaThresholdPolicy;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class AuthorizedSupportSlaMeasurementOperationsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_interval_path_rejects_a_breach_at_the_exact_policy_target(): void
    {
        $guard = new class implements AuthorityChangeGuard
        {
            public function verify(string $operation, ?CanonicalIdentifier $actor, array $before,
                array $after, string $reason): void {}
        };
        $tickets = new SupportTicketLedger;
        $operations = new AuthorizedSupportSlaMeasurementOperations(new SupportSlaMeasurementLedger, $tickets, $guard);
        $ticket = CanonicalIdentifier::generate();
        $measurement = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Support SLA measurement outcome conflicts with policy target.');

        DB::transaction(function () use ($tickets, $operations, $ticket, $measurement, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000063', 'question', 'Exact target SLA ticket', 'Details.',
                'requester-63', 'account-63', 'organization-63', 'unit-63', 'provider-63', 'provider-63',
                'support-ticket-key-63', $actor, 'materialize exact target SLA ticket',
            );
            $operations->recordFromIntervals(
                $measurement, $ticket, 1, 'cycle-63',
                new SupportSlaThresholdPolicy(SupportSlaCycleType::Resolution, 7200, [], false),
                'policy-63', 'v1', 'calendar-63', 'v1', 'Asia/Kolkata',
                CarbonImmutable::parse('2027-01-04 09:00:00 Asia/Kolkata'),
                CarbonImmutable::parse('2027-01-04 11:00:00 Asia/Kolkata'),
                [new SupportSlaInterval(
                    CarbonImmutable::parse('2027-01-04 09:00:00 Asia/Kolkata'),
                    CarbonImmutable::parse('2027-01-04 11:00:00 Asia/Kolkata'),
                )], [], SupportSlaMeasurementOutcome::Breached, 'support-sla-key-63', $actor,
                'reject breach at exact target',
            );
        });
    }

    public function test_measurement_requires_central_authority_and_exact_binding(): void
    {
        $guard = new class implements AuthorityChangeGuard
        {
            /** @var list<string> */
            public array $operations = [];

            public function verify(string $operation, ?CanonicalIdentifier $actor, array $before,
                array $after, string $reason): void
            {
                $this->operations[] = $operation;
                if (($after['record_family'] ?? null) !== 'support'
                    || ($after['record_type'] ?? null) !== 'support_ticket_sla_measurement'
                    || ($after['ticket_id'] ?? null) === null
                    || ($after['policy_version'] ?? null) === null
                    || ($after['elapsed_seconds'] ?? null) !== 3600) {
                    throw new InvalidArgumentException('Support SLA measurement binding unavailable.');
                }
            }
        };
        $tickets = new SupportTicketLedger;
        $operations = new AuthorizedSupportSlaMeasurementOperations(new SupportSlaMeasurementLedger, $tickets, $guard);
        $ticket = CanonicalIdentifier::generate();
        $measurement = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $operations, $ticket, $measurement, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000062', 'question', 'Authorized SLA ticket', 'Details.',
                'requester-62', 'account-62', 'organization-62', 'unit-62', 'provider-62', 'provider-62',
                'support-ticket-key-62', $actor, 'materialize authorized SLA ticket',
            );
            $operations->recordFromIntervals(
                $measurement, $ticket, 1, 'cycle-62',
                new SupportSlaThresholdPolicy(SupportSlaCycleType::Assignment, 7200, [], false),
                'policy-62', 'v1', 'calendar-62', 'v1', 'Asia/Kolkata',
                CarbonImmutable::parse('2027-01-04 09:00:00 Asia/Kolkata'),
                CarbonImmutable::parse('2027-01-04 10:00:00 Asia/Kolkata'),
                [new SupportSlaInterval(
                    CarbonImmutable::parse('2027-01-04 09:00:00 Asia/Kolkata'),
                    CarbonImmutable::parse('2027-01-04 11:00:00 Asia/Kolkata'),
                )], [], SupportSlaMeasurementOutcome::Unknown, 'support-sla-key-62', $actor,
                'record unresolved assignment timing',
            );
        });

        self::assertSame(['support_sla_measurements.record'], $guard->operations);
    }
}
