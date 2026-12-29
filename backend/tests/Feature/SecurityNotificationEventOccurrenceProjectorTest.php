<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Communication\NotificationEventCatalogueStore;
use App\Application\Communication\NotificationEventDefinitionState;
use App\Application\Communication\NotificationEventOccurrenceStore;
use App\Application\Communication\SecurityNotificationEventOccurrenceProjector;
use App\Application\Security\SecurityEventContracts;
use App\Application\Security\SecurityNotificationEventCatalog;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SecurityNotificationEventOccurrenceProjectorTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    /** @var list<string> */
    private array $operations = [];

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
        $this->operations[] = $operation;
    }

    public function test_committed_security_outbox_is_projected_idempotently_to_the_occurrence_ledger(): void
    {
        $actor = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $session = CanonicalIdentifier::generate();
        $attempt = CanonicalIdentifier::generate();
        $outbox = CanonicalIdentifier::generate();
        $catalogue = new NotificationEventCatalogueStore($this);
        $definition = SecurityNotificationEventCatalog::definitions()[SecurityEventContracts::LOGIN_SUCCEEDED];
        $event = $catalogue->register(SecurityEventContracts::LOGIN_SUCCEEDED, $definition['friendly_name'],
            $definition['description'], $definition['contract'], $actor, 'register login event');
        $catalogue->transition($event, 1, NotificationEventDefinitionState::Active,
            ['review' => 'security event contract reviewed'], $actor, 'activate login event');
        DB::table('execution_attempts')->insert([
            'id' => $attempt->value, 'owner' => 'security', 'operation' => SecurityEventContracts::LOGIN_SUCCEEDED,
            'context_key' => $account->value, 'request_key' => 'security-projector-request',
            'fingerprint' => hash('sha256', 'security-projector'), 'status' => 'committed',
            'outcome_key' => 'committed', 'created_at' => now(), 'completed_at' => now(),
        ]);
        DB::table('mandatory_audit')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'attempt_id' => $attempt->value,
            'owner' => 'security', 'event' => SecurityEventContracts::LOGIN_SUCCEEDED, 'actor_key' => $actor->value,
            'context_key' => $account->value, 'facts' => '{}', 'occurred_at' => now(),
        ]);
        $activatedAt = DB::table('communication_event_definition_history')
            ->where('event_definition_id', $event->value)->where('revision', 2)->value('recorded_at');
        DB::table('durable_outbox')->insert([
            'id' => $outbox->value, 'attempt_id' => $attempt->value, 'owner' => 'security',
            'event' => SecurityEventContracts::LOGIN_SUCCEEDED,
            'payload' => json_encode(['account' => $account->value, 'session' => $session->value, 'client' => 'web'], JSON_THROW_ON_ERROR),
            // Query-builder date bindings use second precision; keep the outbox event
            // unambiguously after the activation history row.
            'created_at' => CarbonImmutable::parse((string) $activatedAt)->addSecond(),
        ]);
        $catalogue->transition($event, 2, NotificationEventDefinitionState::Inactive,
            ['review' => 'pause historical login event processing'], $actor, 'deactivate historical login event');

        $projector = new SecurityNotificationEventOccurrenceProjector(new NotificationEventOccurrenceStore($this));
        self::assertSame($outbox->value, $projector->project($outbox, $actor, 'project committed login event')->value);
        self::assertSame($outbox->value, $projector->project($outbox, $actor, 'replay committed login event')->value);
        self::assertSame(1, DB::table('communication_event_occurrences')->count());
        $context = json_decode((string) DB::table('communication_event_occurrences')->value('context'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('security.session', $context['type'] ?? null);
        self::assertSame(['notification_event_definitions.register', 'notification_event_definitions.activate',
            'notification_event_definitions.deactivate', 'notification_event_occurrences.record_committed'], $this->operations);
    }

    public function test_projection_fails_closed_when_the_security_definition_is_not_active(): void
    {
        $actor = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $session = CanonicalIdentifier::generate();
        $attempt = CanonicalIdentifier::generate();
        $outbox = CanonicalIdentifier::generate();
        $catalogue = new NotificationEventCatalogueStore($this);
        $definition = SecurityNotificationEventCatalog::definitions()[SecurityEventContracts::LOGIN_SUCCEEDED];
        $catalogue->register(SecurityEventContracts::LOGIN_SUCCEEDED, $definition['friendly_name'],
            $definition['description'], $definition['contract'], $actor, 'register draft login event');
        DB::table('execution_attempts')->insert([
            'id' => $attempt->value, 'owner' => 'security', 'operation' => SecurityEventContracts::LOGIN_SUCCEEDED,
            'context_key' => $account->value, 'request_key' => 'security-projector-request-draft',
            'fingerprint' => hash('sha256', 'security-projector-draft'), 'status' => 'committed',
            'outcome_key' => 'committed', 'created_at' => now(), 'completed_at' => now(),
        ]);
        DB::table('mandatory_audit')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'attempt_id' => $attempt->value,
            'owner' => 'security', 'event' => SecurityEventContracts::LOGIN_SUCCEEDED, 'actor_key' => $actor->value,
            'context_key' => $account->value, 'facts' => '{}', 'occurred_at' => now(),
        ]);
        DB::table('durable_outbox')->insert([
            'id' => $outbox->value, 'attempt_id' => $attempt->value, 'owner' => 'security',
            'event' => SecurityEventContracts::LOGIN_SUCCEEDED,
            'payload' => json_encode(['account' => $account->value, 'session' => $session->value, 'client' => 'web'], JSON_THROW_ON_ERROR),
            'created_at' => '2027-01-03T10:00:00Z',
        ]);

        $this->expectException(InvalidArgumentException::class);
        (new SecurityNotificationEventOccurrenceProjector(new NotificationEventOccurrenceStore($this)))
            ->project($outbox, $actor, 'reject draft event projection');
    }

    public function test_projection_fails_closed_when_the_security_attempt_is_not_committed(): void
    {
        $actor = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $attempt = CanonicalIdentifier::generate();
        $outbox = CanonicalIdentifier::generate();
        DB::table('execution_attempts')->insert([
            'id' => $attempt->value, 'owner' => 'security', 'operation' => SecurityEventContracts::LOGIN_SUCCEEDED,
            'context_key' => $account->value, 'request_key' => 'security-projector-request-pending',
            'fingerprint' => hash('sha256', 'security-projector-pending'), 'status' => 'pending',
            'outcome_key' => null, 'created_at' => now(), 'completed_at' => null,
        ]);
        DB::table('durable_outbox')->insert([
            'id' => $outbox->value, 'attempt_id' => $attempt->value, 'owner' => 'security',
            'event' => SecurityEventContracts::LOGIN_SUCCEEDED,
            'payload' => json_encode(['account' => $account->value, 'session' => CanonicalIdentifier::generate()->value,
                'client' => 'web'], JSON_THROW_ON_ERROR),
            'created_at' => '2027-01-03T10:00:00Z',
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Security notification outbox commit is unavailable.');
        (new SecurityNotificationEventOccurrenceProjector(new NotificationEventOccurrenceStore($this)))
            ->project($outbox, $actor, 'reject pending security event projection');
    }
}
