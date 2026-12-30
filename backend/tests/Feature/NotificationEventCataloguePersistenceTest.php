<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Communication\NotificationEventCatalogueStore;
use App\Application\Communication\NotificationEventDefinitionContract;
use App\Application\Communication\NotificationEventDefinitionState;
use App\Application\Communication\NotificationEventOccurrenceStore;
use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class NotificationEventCataloguePersistenceTest extends TestCase implements AuthorityChangeGuard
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

    public function test_event_registration_is_idempotent_and_keeps_the_definition_in_draft(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new NotificationEventCatalogueStore($this);
        $contract = $this->contract();
        $first = $store->register('account.owner.created', 'Owner created', 'Owner creation event',
            $contract, $actor, 'register owner event');
        $second = $store->register('account.owner.created', 'Owner created', 'Owner creation event',
            $contract, $actor, 'repeat owner event registration');

        self::assertSame($first->value, $second->value);
        self::assertSame('draft', DB::table('communication_event_definitions')->where('id', $first->value)->value('state'));
        self::assertSame(1, DB::table('communication_event_definition_history')->where('event_definition_id', $first->value)->count());
        self::assertSame(['notification_event_definitions.register'], $this->operations);
    }

    public function test_conflicting_code_cannot_replace_a_registered_producer_or_schema(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new NotificationEventCatalogueStore($this);
        $store->register('account.owner.created', 'Owner created', 'Owner creation event',
            $this->contract(), $actor, 'register owner event');
        try {
            $store->register('account.owner.created', 'Owner created', 'Owner creation event',
                new NotificationEventDefinitionContract('accounts', 'different.producer', ['main'], [
                    'owner_id' => ['type' => 'uuid', 'classification' => 'sensitive', 'source' => 'accounts',
                        'allowed_purposes' => ['account.security'], 'required' => true],
                ], [], [], [], [], ['account.security'], 'sensitive'), $actor, 'replace owner producer');
            self::fail('A conflicting event definition reused the stable machine code.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification event definition conflicts with its stable code.', $exception->getMessage());
        }
        self::assertSame(1, DB::table('communication_event_definitions')->count());
    }

    public function test_draft_metadata_edit_increments_revision_and_preserves_contract_identity(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new NotificationEventCatalogueStore($this);
        $event = $store->register('account.owner.created', 'Owner created', 'Owner creation event',
            $this->contract(), $actor, 'register owner event');

        self::assertSame(2, $store->editDraft($event, 1, 'Protected owner created',
            'Protected owner creation event', $actor, 'clarify owner event metadata'));
        self::assertSame(2, DatabaseRow::integerValue(
            DB::table('communication_event_definitions')->where('id', $event->value)->value('revision'),
            'event definition revision',
        ));
        self::assertSame(2, DB::table('communication_event_definition_history')->where('event_definition_id', $event->value)->count());
        self::assertSame(['notification_event_definitions.register', 'notification_event_definitions.edit_draft'], $this->operations);
    }

    public function test_event_lifecycle_requires_impact_review_and_preserves_history(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new NotificationEventCatalogueStore($this);
        $event = $store->register('account.owner.created', 'Owner created', 'Owner creation event',
            $this->contract(), $actor, 'register owner event');
        try {
            $store->transition($event, 1, NotificationEventDefinitionState::Active, [], $actor,
                'activate without review');
            self::fail('An event definition activated without impact review.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification event impact review is unavailable.', $exception->getMessage());
        }

        self::assertSame(2, $store->transition($event, 1, NotificationEventDefinitionState::Active,
            ['review' => 'no pending notification work'], $actor, 'activate reviewed event'));
        self::assertSame(3, $store->transition($event, 2, NotificationEventDefinitionState::Inactive,
            ['review' => 'pause new event processing'], $actor, 'deactivate reviewed event'));
        self::assertSame(4, $store->transition($event, 3, NotificationEventDefinitionState::Archived,
            ['review' => 'retire event definition'], $actor, 'archive reviewed event'));
        self::assertSame('archived', DB::table('communication_event_definitions')->where('id', $event->value)->value('state'));
        self::assertSame(['registered', 'activated', 'deactivated', 'archived'], array_column(
            $store->history($event, $actor, 'read event history'), 'action'));
        self::assertSame([
            'notification_event_definitions.register',
            'notification_event_definitions.activate',
            'notification_event_definitions.deactivate',
            'notification_event_definitions.archive',
            'notification_event_definitions.view_history',
        ], $this->operations);
    }

    public function test_secret_fields_and_malformed_typed_fields_are_rejected_before_persistence(): void
    {
        $secret = fn (): NotificationEventDefinitionContract => new NotificationEventDefinitionContract(
            'accounts', 'accounts.producer', ['main'], [
                'password' => ['type' => 'text', 'classification' => 'sensitive', 'source' => 'accounts',
                    'allowed_purposes' => ['account.security'], 'required' => true],
            ], [], [], [], [], ['account.security'], 'sensitive');
        try {
            $secret();
            self::fail('A secret event field was accepted.');
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }

        try {
            new NotificationEventDefinitionContract('accounts', 'accounts.producer', ['main'], [
                'owner_id' => ['type' => 'unsupported', 'classification' => 'sensitive', 'source' => 'accounts',
                    'allowed_purposes' => ['account.security'], 'required' => true],
            ], [], [], [], [], ['account.security'], 'sensitive');
            self::fail('An unsupported event field type was accepted.');
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
        self::assertSame(0, DB::table('communication_event_definitions')->count());
    }

    public function test_committed_occurrence_is_bound_to_active_definition_and_replay_is_idempotent(): void
    {
        $actor = CanonicalIdentifier::generate();
        $catalogue = new NotificationEventCatalogueStore($this);
        $event = $catalogue->register('account.owner.created', 'Owner created', 'Owner creation event',
            $this->contract(), $actor, 'register owner event');
        $catalogue->transition($event, 1, NotificationEventDefinitionState::Active,
            ['review' => 'event definition reviewed'], $actor, 'activate reviewed event');
        $occurrences = new NotificationEventOccurrenceStore($this);
        $occurrence = CanonicalIdentifier::generate();
        $when = CarbonImmutable::parse('2027-01-03T10:00:00+00:00');
        $context = ['type' => 'main', 'reference' => CanonicalIdentifier::generate()->value];
        $payload = ['owner_id' => CanonicalIdentifier::generate()->value, 'account_name' => 'Example'];
        self::assertSame($occurrence->value, $occurrences->recordCommitted($occurrence, $event, 2,
            'account.security', $context, $payload, $when, 'success', 'account-1', 'corr-1', null,
            'operation-1', $actor, 'record committed owner event')->value);
        self::assertSame($occurrence->value, $occurrences->recordCommitted($occurrence, $event, 2,
            'account.security', $context, $payload, $when, 'success', 'account-1', 'corr-1', null,
            'operation-1', $actor, 'replay committed owner event')->value);
        self::assertSame(1, DB::table('communication_event_occurrences')->count());
        self::assertSame(['notification_event_definitions.register', 'notification_event_definitions.activate',
            'notification_event_occurrences.record_committed'], $this->operations);
    }

    public function test_occurrence_rejects_inactive_definition_missing_required_payload_and_conflicting_replay(): void
    {
        $actor = CanonicalIdentifier::generate();
        $catalogue = new NotificationEventCatalogueStore($this);
        $event = $catalogue->register('account.owner.created', 'Owner created', 'Owner creation event',
            $this->contract(), $actor, 'register owner event');
        $occurrences = new NotificationEventOccurrenceStore($this);
        $occurrence = CanonicalIdentifier::generate();
        $context = ['type' => 'main', 'reference' => 'main-1'];
        try {
            $occurrences->recordCommitted($occurrence, $event, 1, 'account.security', $context, [],
                CarbonImmutable::now(), 'success', null, null, null, null, $actor, 'inactive event');
            self::fail('An occurrence was recorded for an inactive definition.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification event occurrence definition is unavailable.', $exception->getMessage());
        }
        $catalogue->transition($event, 1, NotificationEventDefinitionState::Active,
            ['review' => 'event definition reviewed'], $actor, 'activate reviewed event');
        try {
            $occurrences->recordCommitted($occurrence, $event, 2, 'account.security', $context, [],
                CarbonImmutable::now(), 'success', null, null, null, null, $actor, 'missing owner payload');
            self::fail('An occurrence without a required field was recorded.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Event occurrence payload is unavailable.', $exception->getMessage());
        }
    }

    public function test_exact_occurrence_replay_remains_idempotent_after_definition_deactivation(): void
    {
        $actor = CanonicalIdentifier::generate();
        $catalogue = new NotificationEventCatalogueStore($this);
        $event = $catalogue->register('account.owner.created', 'Owner created', 'Owner creation event',
            $this->contract(), $actor, 'register historical owner event');
        $catalogue->transition($event, 1, NotificationEventDefinitionState::Active,
            ['review' => 'historical event definition reviewed'], $actor, 'activate historical owner event');
        $occurrences = new NotificationEventOccurrenceStore($this);
        $occurrence = CanonicalIdentifier::generate();
        $when = CarbonImmutable::parse('2027-01-03T10:00:00+00:00');
        $context = ['type' => 'main', 'reference' => CanonicalIdentifier::generate()->value];
        $payload = ['owner_id' => CanonicalIdentifier::generate()->value, 'account_name' => 'Example'];

        $occurrences->recordCommitted($occurrence, $event, 2, 'account.security', $context, $payload,
            $when, 'success', 'account-1', 'corr-1', null, 'operation-1', $actor,
            'record historical owner event');
        $catalogue->transition($event, 2, NotificationEventDefinitionState::Inactive,
            ['review' => 'pause new owner event processing'], $actor, 'deactivate historical owner event');

        self::assertSame($occurrence->value, $occurrences->recordCommitted($occurrence, $event, 2,
            'account.security', $context, $payload, $when, 'success', 'account-1', 'corr-1', null,
            'operation-1', $actor, 'replay historical owner event')->value);
        self::assertSame(1, DB::table('communication_event_occurrences')->count());
        self::assertSame([
            'notification_event_definitions.register', 'notification_event_definitions.activate',
            'notification_event_occurrences.record_committed', 'notification_event_definitions.deactivate',
        ], $this->operations);
    }

    public function test_occurrence_replay_rejects_a_different_event_definition_with_the_same_payload(): void
    {
        $actor = CanonicalIdentifier::generate();
        $catalogue = new NotificationEventCatalogueStore($this);
        $event = $catalogue->register('account.owner.created', 'Owner created', 'Owner creation event',
            $this->contract(), $actor, 'register owner created event');
        $otherEvent = $catalogue->register('account.owner.updated', 'Owner updated', 'Owner update event',
            $this->contract(), $actor, 'register owner updated event');
        $catalogue->transition($event, 1, NotificationEventDefinitionState::Active,
            ['review' => 'owner created event reviewed'], $actor, 'activate owner created event');
        $catalogue->transition($otherEvent, 1, NotificationEventDefinitionState::Active,
            ['review' => 'owner updated event reviewed'], $actor, 'activate owner updated event');

        $occurrences = new NotificationEventOccurrenceStore($this);
        $occurrence = CanonicalIdentifier::generate();
        $when = CarbonImmutable::parse('2027-01-03T10:00:00+00:00');
        $context = ['type' => 'main', 'reference' => CanonicalIdentifier::generate()->value];
        $payload = ['owner_id' => CanonicalIdentifier::generate()->value, 'account_name' => 'Example'];
        $occurrences->recordCommitted($occurrence, $event, 2, 'account.security', $context, $payload,
            $when, 'success', 'account-1', 'corr-1', null, 'operation-1', $actor,
            'record owner created occurrence');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Notification event occurrence identity conflicts with its payload.');
        $occurrences->recordCommitted($occurrence, $otherEvent, 2, 'account.security', $context, $payload,
            $when, 'success', 'account-1', 'corr-1', null, 'operation-1', $actor,
            'reject owner updated replay on owner created occurrence');
    }

    public function test_occurrence_references_reject_control_characters(): void
    {
        $actor = CanonicalIdentifier::generate();
        $catalogue = new NotificationEventCatalogueStore($this);
        $event = $catalogue->register('account.owner.created', 'Owner created', 'Owner creation event',
            $this->contract(), $actor, 'register control character event');
        $catalogue->transition($event, 1, NotificationEventDefinitionState::Active,
            ['review' => 'control character event reviewed'], $actor, 'activate control character event');
        $occurrences = new NotificationEventOccurrenceStore($this);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Notification event occurrence reference is unavailable.');
        $occurrences->recordCommitted(
            CanonicalIdentifier::generate(), $event, 2, 'account.security',
            ['type' => 'main', 'reference' => CanonicalIdentifier::generate()->value],
            ['owner_id' => CanonicalIdentifier::generate()->value], CarbonImmutable::now(), 'success',
            'account-1', "corr\n1", null, null, $actor, 'reject control character reference',
        );
    }

    public function test_occurrence_context_reference_rejects_padding_and_control_characters(): void
    {
        $contract = $this->contract();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Event occurrence context is unavailable.');
        $contract->validateOccurrence('account.security', [
            'type' => 'main', 'reference' => " main\n1 ",
        ], ['owner_id' => CanonicalIdentifier::generate()->value]);
    }

    public function test_occurrence_context_rejects_unregistered_context_fields(): void
    {
        $contract = $this->contract();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Event occurrence context is unavailable.');
        $contract->validateOccurrence('account.security', [
            'type' => 'main', 'reference' => CanonicalIdentifier::generate()->value,
            'tenant' => 'unregistered',
        ], ['owner_id' => CanonicalIdentifier::generate()->value]);
    }

    private function contract(): NotificationEventDefinitionContract
    {
        return new NotificationEventDefinitionContract('accounts', 'accounts.owner', ['main', 'organization'], [
            'owner_id' => ['type' => 'uuid', 'classification' => 'sensitive', 'source' => 'accounts',
                'allowed_purposes' => ['account.security'], 'required' => true],
            'account_name' => ['type' => 'text', 'classification' => 'normal', 'source' => 'accounts',
                'allowed_purposes' => ['account.security'], 'required' => false],
        ], ['account_name'], ['designated_administrator'], ['account_name'], ['security-notification'],
            ['account.security'], 'sensitive');
    }
}
