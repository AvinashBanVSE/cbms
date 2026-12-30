<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Communication\NotificationEventCatalogueStore;
use App\Application\Communication\NotificationEventDefinitionState;
use App\Application\Communication\NotificationEventOccurrenceStore;
use App\Application\Communication\SupportNotificationEventOccurrenceProjector;
use App\Application\Support\SupportNotificationEventCatalog;
use App\Application\Support\SupportSlaCycleType;
use App\Application\Support\SupportSlaMeasurementLedger;
use App\Application\Support\SupportSlaMeasurementOutcome;
use App\Application\Support\SupportSlaPolicyVersionLedger;
use App\Application\Support\SupportSlaThresholdPolicy;
use App\Application\Support\SupportSlaWarningLedger;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportSlaWarningNotificationProjectorTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
    }

    public function test_sla_warning_projects_idempotently_without_becoming_a_breach(): void
    {
        $actor = CanonicalIdentifier::generate();
        $ticket = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $measurement = CanonicalIdentifier::generate();
        $tickets = new SupportTicketLedger;
        $catalogue = new NotificationEventCatalogueStore($this);
        $definition = SupportNotificationEventCatalog::definitions()['support.ticket.sla_warning'];
        $event = $catalogue->register(
            'support.ticket.sla_warning', $definition['friendly_name'], $definition['description'],
            $definition['contract'], $actor, 'register SLA warning event',
        );
        $catalogue->transition($event, 1, NotificationEventDefinitionState::Active,
            ['review' => 'SLA warning event contract reviewed'], $actor, 'activate SLA warning event');

        DB::transaction(function () use ($tickets, $ticket, $actor, $policy, $measurement): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-SLA-WARN-EVENT-001', 'service_request', 'SLA warning event ticket', 'Details.',
                'requester-sla-warning-event', 'account-sla-warning-event', 'organization-sla-warning-event',
                'unit-sla-warning-event', 'provider-sla-warning-event', 'provider-sla-warning-event',
                'support-sla-warning-event-ticket', $actor, 'materialize SLA warning event ticket',
            );
            (new SupportSlaPolicyVersionLedger)->define(
                $policy, 'policy-sla-warning-event', 'v1', SupportSlaCycleType::Resolution, 100,
                SupportSlaThresholdPolicy::defaultThresholds(), false,
                CarbonImmutable::parse('2027-01-01 00:00:00 UTC'), null, $actor,
                'define SLA warning event policy',
            );
            (new SupportSlaMeasurementLedger)->record(
                $measurement, $ticket, 1, 'cycle-sla-warning-event', SupportSlaCycleType::Resolution,
                SupportSlaMeasurementOutcome::Met, 'policy-sla-warning-event', 'v1', 'calendar-sla-warning-event',
                'v1', 'Asia/Kolkata', CarbonImmutable::parse('2027-01-02 12:00:00 Asia/Kolkata'),
                75, 'measurement-sla-warning-event', $actor, 'record SLA warning event measurement',
            );
            (new SupportSlaWarningLedger)->emitForMeasurement($measurement, $actor, 'emit SLA warning event');
        });

        $warningValue = DB::table('support_ticket_sla_warnings')->value('id');
        if (! is_string($warningValue)) {
            throw new InvalidArgumentException('SLA warning identity evidence is unavailable.');
        }
        $warning = CanonicalIdentifier::fromString($warningValue);
        $projector = new SupportNotificationEventOccurrenceProjector(new NotificationEventOccurrenceStore($this));
        self::assertSame($warning->value,
            $projector->projectSlaWarning($warning, $actor, 'project SLA warning event')->value);
        self::assertSame($warning->value,
            $projector->projectSlaWarning($warning, $actor, 'replay SLA warning event')->value);

        self::assertSame(1, DB::table('communication_event_occurrences')->count());
        $payloadValue = DB::table('communication_event_occurrences')->value('payload');
        if (! is_string($payloadValue)) {
            throw new InvalidArgumentException('Communication occurrence payload is unavailable.');
        }
        $payload = json_decode($payloadValue, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($payload)) {
            throw new InvalidArgumentException('Communication occurrence payload shape is unavailable.');
        }
        self::assertSame('TKT-SLA-WARN-EVENT-001', $payload['ticket_reference'] ?? null);
        self::assertSame('resolution', $payload['sla_metric'] ?? null);
        self::assertSame('0.5000', $payload['threshold'] ?? null);
    }
}
