<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Communication\NotificationEventCatalogueStore;
use App\Application\Communication\NotificationEventDefinitionContract;
use App\Application\Communication\NotificationPolicyConfiguration;
use App\Application\Communication\NotificationPolicyDraftStore;
use App\Application\Communication\NotificationPolicyState;
use App\Application\Communication\NotificationPolicyVersionState;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class NotificationPolicyDraftStoreTest extends TestCase implements AuthorityChangeGuard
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

    public function test_draft_version_can_be_created_edited_published_and_policy_archived(): void
    {
        $actor = CanonicalIdentifier::generate();
        [$event, $configuration] = $this->fixture($actor);
        $store = new NotificationPolicyDraftStore($this);

        $created = $store->createDraft($configuration, $actor, 'register protected notification policy');
        self::assertSame('draft', DB::table('communication_notification_policies')->where('id', $created['policy_id']->value)->value('state'));
        self::assertSame('draft', DB::table('communication_notification_policy_versions')->where('id', $created['version_id']->value)->value('state'));

        $edited = new NotificationPolicyConfiguration(
            $event, 1, 'account.security', ['mode' => 'self'], 'independent',
            'designated_administrator', ['mode' => 'unconditional'], $configuration->channelCatalogue,
            $configuration->messageTemplate, 'reminder',
        );
        self::assertSame(2, $store->editDraftVersion($created['version_id'], 1, $edited, $actor,
            'refine protected notification timing'));
        self::assertSame(3, $store->transitionDraftVersion($created['version_id'], 2,
            NotificationPolicyVersionState::Published, $actor, 'publish reviewed policy version'));
        self::assertSame('published', DB::table('communication_notification_policy_versions')
            ->where('id', $created['version_id']->value)->value('state'));
        self::assertSame(2, $store->transitionPolicy($created['policy_id'], 1,
            NotificationPolicyState::Archived, ['review' => 'retire draft policy identity'], $actor,
            'archive retired notification policy'));
        self::assertSame('archived', DB::table('communication_notification_policies')
            ->where('id', $created['policy_id']->value)->value('state'));
        self::assertSame(['notification_event_definitions.register', 'notification_policies.create_draft',
            'notification_policy_versions.edit_draft',
            'notification_policy_versions.publish', 'notification_policies.archive'], $this->operations);
    }

    public function test_invalid_reason_and_impact_review_are_rejected_before_policy_changes(): void
    {
        $actor = CanonicalIdentifier::generate();
        [, $configuration] = $this->fixture($actor);
        $store = new NotificationPolicyDraftStore($this);

        try {
            $store->createDraft($configuration, $actor, ' padded ');
            self::fail('A padded policy reason was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification policy operation reason is invalid.', $exception->getMessage());
        }

        $created = $store->createDraft($configuration, $actor, 'register policy for review');
        try {
            $store->transitionPolicy($created['policy_id'], 1, NotificationPolicyState::Archived,
                ['secret' => 'must not be persisted'], $actor, 'archive policy');
            self::fail('A protected impact-review field was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification policy impact review is unavailable.', $exception->getMessage());
        }
        self::assertSame('draft', DB::table('communication_notification_policies')
            ->where('id', $created['policy_id']->value)->value('state'));
    }

    public function test_activation_and_effective_selection_fail_closed_until_published_active_evidence_exists(): void
    {
        $actor = CanonicalIdentifier::generate();
        [, $configuration] = $this->fixture($actor);
        $store = new NotificationPolicyDraftStore($this);
        $created = $store->createDraft($configuration, $actor, 'register policy for lifecycle checks');

        try {
            $store->transitionPolicy($created['policy_id'], 1, NotificationPolicyState::Active,
                ['review' => 'activation evidence pending'], $actor, 'attempt policy activation');
            self::fail('A policy without a published version was activated.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification policy has no eligible published version.', $exception->getMessage());
        }

        try {
            $store->selectEffectiveVersion($created['policy_id'], 1, $created['version_id'], 1, -1, $actor,
                'reject invalid effective generation');
            self::fail('An invalid effective generation was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification policy effective selection is unavailable or stale.', $exception->getMessage());
        }

        self::assertSame(2, $store->transitionDraftVersion($created['version_id'], 1,
            NotificationPolicyVersionState::Published, $actor, 'publish policy for active-event check'));
        try {
            $store->selectEffectiveVersion($created['policy_id'], 1, $created['version_id'], 2, 0, $actor,
                'reject inactive effective event');
            self::fail('A policy version with an inactive event was selected.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification policy effective event is not Active.', $exception->getMessage());
        }
    }

    public function test_discarded_draft_version_cannot_be_edited_or_republished(): void
    {
        $actor = CanonicalIdentifier::generate();
        [, $configuration] = $this->fixture($actor);
        $store = new NotificationPolicyDraftStore($this);
        $created = $store->createDraft($configuration, $actor, 'register discardable policy');

        self::assertSame(2, $store->transitionDraftVersion($created['version_id'], 1,
            NotificationPolicyVersionState::Discarded, $actor, 'discard superseded policy'));
        try {
            $store->editDraftVersion($created['version_id'], 2, $configuration, $actor, 'edit discarded policy');
            self::fail('A discarded policy version was edited.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification policy Draft version is unavailable or stale.', $exception->getMessage());
        }
    }

    public function test_policy_creation_rejects_stale_events_invalid_capabilities_and_unavailable_references(): void
    {
        $actor = CanonicalIdentifier::generate();
        [$event, $configuration] = $this->fixture($actor);
        $store = new NotificationPolicyDraftStore($this);

        try {
            $store->createDraft(new NotificationPolicyConfiguration(
                $event, 2, $configuration->purpose, $configuration->applicability, $configuration->governanceMode,
                $configuration->recipientCapability, $configuration->condition, $configuration->channelCatalogue,
                $configuration->messageTemplate, $configuration->timing,
            ), $actor, 'reject stale notification event');
            self::fail('A stale notification event definition was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification policy event definition is unavailable or stale.', $exception->getMessage());
        }

        try {
            $store->createDraft(new NotificationPolicyConfiguration(
                $event, 1, 'account.billing', $configuration->applicability, $configuration->governanceMode,
                $configuration->recipientCapability, $configuration->condition, $configuration->channelCatalogue,
                $configuration->messageTemplate, $configuration->timing,
            ), $actor, 'reject unregistered notification capability');
            self::fail('An unregistered notification capability was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification policy references an unregistered event capability.', $exception->getMessage());
        }

        try {
            $store->createDraft(new NotificationPolicyConfiguration(
                $event, 1, $configuration->purpose, $configuration->applicability, $configuration->governanceMode,
                $configuration->recipientCapability, $configuration->condition, CanonicalIdentifier::generate(),
                $configuration->messageTemplate, $configuration->timing,
            ), $actor, 'reject unavailable notification channel');
            self::fail('An unavailable notification channel was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification policy channel or template reference is unavailable.', $exception->getMessage());
        }
    }

    public function test_policy_edits_and_transitions_reject_binding_staleness_and_illegal_states(): void
    {
        $actor = CanonicalIdentifier::generate();
        [$event, $configuration] = $this->fixture($actor);
        $store = new NotificationPolicyDraftStore($this);
        $created = $store->createDraft($configuration, $actor, 'register guarded policy');

        try {
            $store->editDraftVersion(CanonicalIdentifier::fromString($created['version_id']->value), 1, new NotificationPolicyConfiguration(
                $event, 1, 'account.recovery', $configuration->applicability, $configuration->governanceMode,
                $configuration->recipientCapability, $configuration->condition, $configuration->channelCatalogue,
                $configuration->messageTemplate, $configuration->timing,
            ), $actor, 'reject draft binding drift');
            self::fail('A draft binding drift was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification policy Draft version binding is unavailable.', $exception->getMessage());
        }

        try {
            $store->transitionDraftVersion($created['version_id'], 1, NotificationPolicyVersionState::Draft, $actor,
                'reject draft self transition');
            self::fail('A draft self transition was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification policy version transition is unavailable.', $exception->getMessage());
        }

        try {
            $store->transitionPolicy($created['policy_id'], 1, NotificationPolicyState::Inactive,
                ['review' => 'reject inactive draft'], $actor, 'reject inactive draft policy');
            self::fail('An inactive draft policy transition was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification policy transition is unavailable.', $exception->getMessage());
        }

        try {
            $store->selectEffectiveVersion($created['policy_id'], 1, CanonicalIdentifier::generate(), 1, 0, $actor,
                'reject unrelated effective version');
            self::fail('An unrelated effective version was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification policy effective selection is unavailable or stale.', $exception->getMessage());
        }
    }

    public function test_policy_impact_review_rejects_empty_and_nested_protected_inputs(): void
    {
        $actor = CanonicalIdentifier::generate();
        [, $configuration] = $this->fixture($actor);
        $store = new NotificationPolicyDraftStore($this);
        $created = $store->createDraft($configuration, $actor, 'register impact review policy');

        foreach ([[], ['review' => ['token' => 'must not persist']]] as $impactReview) {
            try {
                $store->transitionPolicy($created['policy_id'], 1, NotificationPolicyState::Archived,
                    $impactReview, $actor, 'reject unsafe impact review');
                self::fail('An unsafe notification policy impact review was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Notification policy impact review is unavailable.', $exception->getMessage());
            }
        }
    }

    /** @return array{0:CanonicalIdentifier,1:NotificationPolicyConfiguration} */
    private function fixture(CanonicalIdentifier $actor): array
    {
        $event = (new NotificationEventCatalogueStore($this))->register(
            'account.owner.created', 'Owner created', 'Owner creation event', $this->contract(), $actor,
            'register policy event',
        );
        $channel = CanonicalIdentifier::generate();
        $template = CanonicalIdentifier::generate();
        $now = now();
        DB::table('communication_channel_catalogues')->insert([
            'id' => $channel->value, 'channel' => 'email', 'state' => 'draft', 'metadata' => json_encode(['label' => 'fixture']),
            'version' => 1, 'actor_reference' => $actor->value, 'reason' => 'policy fixture',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('communication_message_templates')->insert([
            'id' => $template->value, 'namespace' => 'security', 'code' => 'owner.created',
            'friendly_name' => 'Owner created', 'description' => 'Policy fixture template',
            'applicability' => json_encode(['purpose' => 'account.security']), 'state' => 'draft', 'revision' => 1,
            'actor_reference' => $actor->value, 'reason' => 'policy fixture', 'created_at' => $now, 'updated_at' => $now,
        ]);

        return [$event, new NotificationPolicyConfiguration(
            $event, 1, 'account.security', ['mode' => 'self'], 'independent',
            'designated_administrator', ['mode' => 'unconditional'], $channel, $template, 'immediate',
        )];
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
