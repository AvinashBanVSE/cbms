<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists provider-neutral notification policy Drafts without evaluation, serving or delivery activation. */
final readonly class NotificationPolicyDraftStore
{
    public function __construct(private AuthorityChangeGuard $authority) {}

    /** @return array{policy_id:CanonicalIdentifier,version_id:CanonicalIdentifier} */
    public function createDraft(
        NotificationPolicyConfiguration $configuration,
        CanonicalIdentifier $actor,
        string $reason,
    ): array {
        return DB::transaction(function () use ($configuration, $actor, $reason): array {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                'notification-policy:'.$configuration->eventDefinition->value,
            ]);
            $event = DB::table('communication_event_definitions')->where('id', $configuration->eventDefinition->value)
                ->lockForUpdate()->first(['id', 'definition', 'revision']);
            if ($event === null || ! is_string($event->id ?? null) || ! is_string($event->definition ?? null)
                || ! is_numeric($event->revision ?? null) || (int) $event->revision !== $configuration->eventDefinitionRevision) {
                throw new InvalidArgumentException('Notification policy event definition is unavailable or stale.');
            }
            $this->assertReferences($configuration, $event->definition);
            $policy = CanonicalIdentifier::generate();
            $version = CanonicalIdentifier::generate();
            $after = [
                'id' => $policy->value, 'version_id' => $version->value, 'version' => 1, 'revision' => 1,
                'state' => 'draft', 'configuration' => $configuration->toArray(),
            ];
            $this->authority->verify('notification_policies.create_draft', $actor, [], $after, $reason);
            $now = now();
            DB::table('communication_notification_policies')->insert([
                'id' => $policy->value, 'event_definition_id' => $configuration->eventDefinition->value,
                'event_definition_revision' => $configuration->eventDefinitionRevision,
                'purpose' => $configuration->purpose, 'applicability' => $this->json($configuration->applicability),
                'governance_mode' => $configuration->governanceMode, 'state' => 'draft', 'revision' => 1,
                'actor_reference' => $actor->value, 'reason' => $reason, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('communication_notification_policy_versions')->insert([
                'id' => $version->value, 'policy_id' => $policy->value, 'version' => 1, 'revision' => 1,
                'state' => 'draft', 'configuration' => $this->json($configuration->toArray()),
                'actor_reference' => $actor->value, 'reason' => $reason, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->history('communication_notification_policy_history', $policy->value, 1, 'registered', null,
                'draft', $actor, $reason, [...$after, 'event_definition_id' => $configuration->eventDefinition->value]);
            $this->history('communication_notification_policy_version_history', $version->value, 1, 'created', null,
                'draft', $actor, $reason, $after, 'version_id');

            return ['policy_id' => $policy, 'version_id' => $version];
        }, 3);
    }

    /** Edit only a Draft policy version; its logical policy binding remains immutable. */
    public function editDraftVersion(
        CanonicalIdentifier $version,
        int $expectedRevision,
        NotificationPolicyConfiguration $configuration,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use ($version, $expectedRevision, $configuration, $actor, $reason): int {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $row = DB::table('communication_notification_policy_versions as v')
                ->join('communication_notification_policies as p', 'p.id', '=', 'v.policy_id')
                ->where('v.id', $version->value)->lockForUpdate()->first([
                    'v.id', 'v.policy_id', 'v.version', 'v.revision', 'v.state',
                    'p.event_definition_id', 'p.event_definition_revision', 'p.purpose', 'p.applicability',
                    'p.governance_mode', 'p.state as policy_state',
                ]);
            if ($row === null || ! is_string($row->id ?? null) || ! is_string($row->policy_id ?? null)
                || ! is_string($row->state ?? null) || ! is_string($row->policy_state ?? null)
                || ! is_string($row->event_definition_id ?? null) || ! is_string($row->purpose ?? null)
                || ! is_string($row->applicability ?? null) || ! is_string($row->governance_mode ?? null)
                || ! is_numeric($row->revision ?? null) || (int) $row->revision !== $expectedRevision
                || $row->state !== NotificationPolicyVersionState::Draft->value
                || $row->policy_state === NotificationPolicyState::Archived->value) {
                throw new InvalidArgumentException('Notification policy Draft version is unavailable or stale.');
            }
            if ($configuration->eventDefinition->value !== $row->event_definition_id
                || $configuration->eventDefinitionRevision !== (int) $row->event_definition_revision
                || $configuration->purpose !== $row->purpose
                || $this->json($configuration->applicability) !== $row->applicability
                || $configuration->governanceMode !== $row->governance_mode) {
                throw new InvalidArgumentException('Notification policy Draft version binding is unavailable.');
            }
            $event = DB::table('communication_event_definitions')->where('id', $configuration->eventDefinition->value)
                ->lockForUpdate()->first(['definition', 'revision']);
            if ($event === null || ! is_string($event->definition ?? null) || ! is_numeric($event->revision ?? null)
                || (int) $event->revision !== $configuration->eventDefinitionRevision) {
                throw new InvalidArgumentException('Notification policy Draft version event definition is stale.');
            }
            $this->assertReferences($configuration, $event->definition);
            $revision = $expectedRevision + 1;
            $after = [
                'policy_id' => $row->policy_id, 'version_id' => $row->id, 'version' => (int) $row->version,
                'revision' => $revision, 'state' => NotificationPolicyVersionState::Draft->value,
                'configuration' => $configuration->toArray(),
            ];
            $before = ['policy_id' => $row->policy_id, 'version_id' => $row->id, 'version' => (int) $row->version,
                'revision' => $expectedRevision, 'state' => $row->state];
            $this->authority->verify('notification_policy_versions.edit_draft', $actor, $before, $after, $reason);
            $this->history('communication_notification_policy_version_history', $row->id, $revision, 'edited',
                NotificationPolicyVersionState::Draft->value, NotificationPolicyVersionState::Draft->value,
                $actor, $reason, $after, 'version_id');
            DB::table('communication_notification_policy_versions')->where('id', $row->id)->update([
                'revision' => $revision, 'configuration' => $this->json($configuration->toArray()),
                'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
            ]);

            return $revision;
        }, 3);
    }

    public function transitionDraftVersion(
        CanonicalIdentifier $version,
        int $expectedRevision,
        NotificationPolicyVersionState $next,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use ($version, $expectedRevision, $next, $actor, $reason): int {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $row = DB::table('communication_notification_policy_versions as v')
                ->join('communication_notification_policies as p', 'p.id', '=', 'v.policy_id')
                ->where('v.id', $version->value)->lockForUpdate()->first([
                    'v.id', 'v.policy_id', 'v.version', 'v.revision', 'v.state', 'v.configuration',
                    'p.state as policy_state',
                ]);
            if ($row === null || ! is_string($row->id ?? null) || ! is_string($row->policy_id ?? null)
                || ! is_string($row->state ?? null) || ! is_string($row->configuration ?? null)
                || ! is_string($row->policy_state ?? null) || ! is_numeric($row->revision ?? null)
                || (int) $row->revision !== $expectedRevision
                || $row->policy_state === 'archived') {
                throw new InvalidArgumentException('Notification policy version is unavailable or stale.');
            }
            $current = NotificationPolicyVersionState::from($row->state);
            if (! $current->allowsTransitionTo($next)) {
                throw new InvalidArgumentException('Notification policy version transition is unavailable.');
            }
            $configuration = NotificationPolicyConfiguration::fromArray($this->decode($row->configuration));
            $event = DB::table('communication_event_definitions')->where('id', $configuration->eventDefinition->value)
                ->lockForUpdate()->first(['definition', 'revision']);
            if ($event === null || ! is_string($event->definition ?? null) || ! is_numeric($event->revision ?? null)
                || (int) $event->revision !== $configuration->eventDefinitionRevision) {
                throw new InvalidArgumentException('Notification policy version references a stale event definition.');
            }
            $this->assertReferences($configuration, $event->definition);
            $revision = $expectedRevision + 1;
            $after = ['policy_id' => $row->policy_id, 'version_id' => $row->id, 'version' => (int) $row->version,
                'revision' => $revision, 'state' => $next->value, 'configuration' => $configuration->toArray()];
            $operation = $next === NotificationPolicyVersionState::Published
                ? 'notification_policy_versions.publish' : 'notification_policy_versions.discard';
            $this->authority->verify($operation, $actor, [
                'policy_id' => $row->policy_id, 'version_id' => $row->id, 'version' => (int) $row->version,
                'revision' => $expectedRevision, 'state' => $current->value, 'configuration' => $configuration->toArray(),
            ], $after, $reason);
            $action = $next === NotificationPolicyVersionState::Published ? 'published' : 'discarded';
            $this->history('communication_notification_policy_version_history', $row->id, $revision, $action,
                $current->value, $next->value, $actor, $reason, $after, 'version_id');
            DB::table('communication_notification_policy_versions')->where('id', $row->id)->update([
                'revision' => $revision, 'state' => $next->value, 'actor_reference' => $actor->value,
                'reason' => $reason, 'updated_at' => now(),
            ]);

            return $revision;
        }, 3);
    }

    /** Transition a logical policy only after its published configuration is eligible. */
    /** @param array<string,mixed> $impactReview */
    public function transitionPolicy(
        CanonicalIdentifier $policy,
        int $expectedRevision,
        NotificationPolicyState $next,
        array $impactReview,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use ($policy, $expectedRevision, $next, $impactReview, $actor, $reason): int {
            $this->requireReason($reason);
            $this->validateImpactReview($impactReview);
            SecurityChangeFence::acquire();
            $row = DB::table('communication_notification_policies')->where('id', $policy->value)
                ->lockForUpdate()->first([
                    'id', 'event_definition_id', 'event_definition_revision', 'purpose', 'applicability',
                    'governance_mode', 'state', 'revision', 'created_at',
                ]);
            if ($row === null || ! is_string($row->id ?? null) || ! is_string($row->event_definition_id ?? null)
                || ! is_string($row->purpose ?? null) || ! is_string($row->applicability ?? null)
                || ! is_string($row->governance_mode ?? null) || ! is_string($row->state ?? null)
                || ! is_numeric($row->event_definition_revision ?? null) || ! is_numeric($row->revision ?? null)
                || (int) $row->revision !== $expectedRevision || $row->state === NotificationPolicyState::Archived->value) {
                throw new InvalidArgumentException('Notification policy is unavailable or stale.');
            }
            $current = NotificationPolicyState::from($row->state);
            if (! $current->allowsTransitionTo($next)) {
                throw new InvalidArgumentException('Notification policy transition is unavailable.');
            }
            if ($next === NotificationPolicyState::Active) {
                $this->assertActivationReady($row);
            }
            $revision = $expectedRevision + 1;
            $after = [
                'policy_id' => $row->id,
                'event_definition_id' => $row->event_definition_id,
                'event_definition_revision' => (int) $row->event_definition_revision,
                'purpose' => $row->purpose,
                'applicability' => $this->decode($row->applicability),
                'governance_mode' => $row->governance_mode,
                'revision' => $revision,
                'state' => $next->value,
                'impact_review' => $impactReview,
            ];
            $operation = match ($next) {
                NotificationPolicyState::Active => 'notification_policies.activate',
                NotificationPolicyState::Inactive => 'notification_policies.deactivate',
                NotificationPolicyState::Archived => 'notification_policies.archive',
                NotificationPolicyState::Draft => throw new InvalidArgumentException('Notification policy transition is unavailable.'),
            };
            $this->authority->verify($operation, $actor, [
                'policy_id' => $row->id, 'revision' => $expectedRevision, 'state' => $current->value,
            ], $after, $reason);
            $action = match ($next) {
                NotificationPolicyState::Active => 'activated',
                NotificationPolicyState::Inactive => 'deactivated',
                NotificationPolicyState::Archived => 'archived',
                NotificationPolicyState::Draft => throw new InvalidArgumentException('Notification policy transition is unavailable.'),
            };
            $this->history('communication_notification_policy_history', $row->id, $revision, $action,
                $current->value, $next->value, $actor, $reason, $after);
            DB::table('communication_notification_policies')->where('id', $row->id)->update([
                'state' => $next->value, 'revision' => $revision, 'actor_reference' => $actor->value,
                'reason' => $reason, 'updated_at' => now(),
            ]);

            return $revision;
        }, 3);
    }

    public function selectEffectiveVersion(
        CanonicalIdentifier $policy,
        int $expectedPolicyRevision,
        CanonicalIdentifier $version,
        int $expectedVersionRevision,
        int $expectedGeneration,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use (
            $policy, $expectedPolicyRevision, $version, $expectedVersionRevision, $expectedGeneration, $actor, $reason,
        ): int {
            $this->requireReason($reason);
            if ($expectedPolicyRevision < 1 || $expectedVersionRevision < 1 || $expectedGeneration < 0
                || $expectedGeneration === PHP_INT_MAX) {
                throw new InvalidArgumentException('Notification policy effective selection is unavailable or stale.');
            }
            SecurityChangeFence::acquire();
            $policyRow = DB::table('communication_notification_policies')->where('id', $policy->value)
                ->lockForUpdate()->first(['id', 'event_definition_id', 'event_definition_revision', 'state', 'revision']);
            $versionRow = DB::table('communication_notification_policy_versions')->where('id', $version->value)
                ->lockForUpdate()->first(['id', 'policy_id', 'version', 'revision', 'state', 'configuration']);
            if ($policyRow === null || $versionRow === null || ! is_string($policyRow->id ?? null)
                || ! is_string($policyRow->state ?? null) || ! is_string($versionRow->id ?? null)
                || ! is_string($versionRow->policy_id ?? null) || ! is_string($versionRow->state ?? null)
                || ! is_string($versionRow->configuration ?? null) || ! is_numeric($policyRow->revision ?? null)
                || ! is_numeric($versionRow->revision ?? null) || (int) $policyRow->revision !== $expectedPolicyRevision
                || (int) $versionRow->revision !== $expectedVersionRevision || $versionRow->policy_id !== $policy->value
                || $policyRow->state === 'archived' || $versionRow->state !== NotificationPolicyVersionState::Published->value) {
                throw new InvalidArgumentException('Notification policy effective selection is unavailable or stale.');
            }
            $configuration = NotificationPolicyConfiguration::fromArray($this->decode($versionRow->configuration));
            if ($configuration->eventDefinition->value !== $policyRow->event_definition_id
                || $configuration->eventDefinitionRevision !== (int) $policyRow->event_definition_revision) {
                throw new InvalidArgumentException('Notification policy effective selection binding is unavailable.');
            }
            $event = DB::table('communication_event_definitions')->where('id', $configuration->eventDefinition->value)
                ->lockForUpdate()->first(['definition', 'revision', 'state']);
            if ($event === null || ! is_string($event->definition ?? null) || ! is_string($event->state ?? null)
                || ! is_numeric($event->revision ?? null) || (int) $event->revision !== $configuration->eventDefinitionRevision
                || $event->state !== NotificationEventDefinitionState::Active->value) {
                throw new InvalidArgumentException('Notification policy effective event is not Active.');
            }
            $this->assertReferences($configuration, $event->definition, requireActive: true);
            $current = DB::table('communication_notification_policy_effective_versions')->where('policy_id', $policy->value)
                ->lockForUpdate()->first(['generation', 'version_id']);
            if ($current !== null && (! is_numeric($current->generation ?? null) || (int) $current->generation < 0)) {
                throw new InvalidArgumentException('Notification policy effective selection generation is corrupt.');
            }
            $currentGeneration = $current === null ? 0 : (int) $current->generation;
            if ($currentGeneration !== $expectedGeneration) {
                throw new InvalidArgumentException('Notification policy effective selection generation is stale.');
            }
            $generation = $currentGeneration + 1;
            $after = ['policy_id' => $policy->value, 'policy_revision' => $expectedPolicyRevision,
                'version_id' => $version->value, 'version_revision' => $expectedVersionRevision,
                'generation' => $generation, 'configuration' => $configuration->toArray()];
            $this->authority->verify('notification_policies.select_effective', $actor,
                ['policy_id' => $policy->value, 'generation' => $currentGeneration,
                    'version_id' => $current->version_id ?? null], $after, $reason);
            DB::table('communication_notification_policy_effective_version_history')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'policy_id' => $policy->value,
                'generation' => $generation, 'previous_version_id' => $current->version_id ?? null,
                'version_id' => $version->value, 'version_revision' => $expectedVersionRevision,
                'actor_reference' => $actor->value, 'reason' => $reason,
                'snapshot' => $this->json($after), 'recorded_at' => now(),
            ]);
            $selection = ['policy_id' => $policy->value, 'generation' => $generation,
                'version_id' => $version->value, 'version_revision' => $expectedVersionRevision,
                'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now()];
            if ($current === null) {
                DB::table('communication_notification_policy_effective_versions')->insert($selection);
            } else {
                DB::table('communication_notification_policy_effective_versions')->where('policy_id', $policy->value)
                    ->update($selection);
            }

            return $generation;
        }, 3);
    }

    /** @param array<string,mixed> $snapshot */
    private function history(string $table, string $id, int $revision, string $action, ?string $from, string $to,
        CanonicalIdentifier $actor, string $reason, array $snapshot, string $column = 'policy_id'): void
    {
        DB::table($table)->insert([
            'id' => CanonicalIdentifier::generate()->value, $column => $id, 'revision' => $revision,
            'action' => $action, 'from_state' => $from, 'to_state' => $to,
            'actor_reference' => $actor->value, 'reason' => $reason,
            'snapshot' => $this->json($snapshot), 'recorded_at' => now(),
        ]);
    }

    /** @param array<string,mixed> $value */
    private function json(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Notification policy configuration is unavailable.', previous: $exception);
        }
    }

    /** @return array<string,mixed> */
    private function decode(string $value): array
    {
        try {
            $decoded = json_decode($value, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Notification policy event definition is corrupt.', previous: $exception);
        }
        if (! is_array($decoded) || array_is_list($decoded)) {
            throw new InvalidArgumentException('Notification policy event definition is corrupt.');
        }

        return $decoded;
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Notification policy operation reason is invalid.');
        }
    }

    /** @param object{ id:string,event_definition_id:string,event_definition_revision:int|string,purpose:string,applicability:string,governance_mode:string,state:string,revision:int|string } $policy */
    private function assertActivationReady(object $policy): void
    {
        $version = DB::table('communication_notification_policy_versions')->where('policy_id', $policy->id)
            ->where('state', NotificationPolicyVersionState::Published->value)
            ->orderByDesc('version')->lockForUpdate()->first(['configuration']);
        if ($version === null || ! is_string($version->configuration ?? null)) {
            throw new InvalidArgumentException('Notification policy has no eligible published version.');
        }
        $configuration = NotificationPolicyConfiguration::fromArray($this->decode($version->configuration));
        if ($configuration->eventDefinition->value !== $policy->event_definition_id
            || $configuration->eventDefinitionRevision !== (int) $policy->event_definition_revision
            || $configuration->purpose !== $policy->purpose
            || $this->json($configuration->applicability) !== $policy->applicability
            || $configuration->governanceMode !== $policy->governance_mode) {
            throw new InvalidArgumentException('Notification policy published configuration is not bound to the policy.');
        }
        $event = DB::table('communication_event_definitions')->where('id', $configuration->eventDefinition->value)
            ->lockForUpdate()->first(['definition', 'revision', 'state']);
        if ($event === null || ! is_string($event->definition ?? null) || ! is_string($event->state ?? null)
            || ! is_numeric($event->revision ?? null) || (int) $event->revision !== $configuration->eventDefinitionRevision
            || $event->state !== NotificationEventDefinitionState::Active->value) {
            throw new InvalidArgumentException('Notification policy activation event is not Active.');
        }
        $this->assertReferences($configuration, $event->definition, requireActive: true);
    }

    /** @param array<string,mixed> $impactReview */
    private function validateImpactReview(array $impactReview): void
    {
        if ($impactReview === [] || array_is_list($impactReview) || $this->containsProtectedKey($impactReview)) {
            throw new InvalidArgumentException('Notification policy impact review is unavailable.');
        }
    }

    /** @param array<string,mixed> $value */
    private function containsProtectedKey(array $value): bool
    {
        foreach ($value as $key => $nested) {
            if (is_string($key) && in_array(strtolower($key), ['access_key', 'api_key', 'authorization', 'bearer',
                'client_secret', 'credential', 'endpoint', 'password', 'private_key', 'secret', 'token', 'webhook'], true)) {
                return true;
            }
            if (is_array($nested) && $this->containsProtectedKey($nested)) {
                return true;
            }
        }

        return false;
    }

    private function assertReferences(
        NotificationPolicyConfiguration $configuration,
        string $definitionJson,
        bool $requireActive = false,
    ): void
    {
        $eventContract = NotificationEventDefinitionContract::fromArray($this->decode($definitionJson));
        if (! in_array($configuration->purpose, $eventContract->purposes, true)) {
            throw new InvalidArgumentException('Notification policy references an unregistered event capability.');
        }
        $eventContract->validateRecipientCapability($configuration->recipientCapability, $configuration->purpose);
        NotificationConditionExpression::validateAgainstEvent(
            $configuration->condition,
            $eventContract,
            $configuration->purpose,
        );
        $channel = DB::table('communication_channel_catalogues')->where('id', $configuration->channelCatalogue->value)->first(['id', 'state']);
        $template = DB::table('communication_message_templates')->where('id', $configuration->messageTemplate->value)->first(['id', 'state']);
        if ($channel === null || $template === null || ($requireActive
            && (($channel->state ?? null) !== ChannelCatalogueState::Active->value
                || ($template->state ?? null) !== LogicalMessageTemplateState::Active->value))) {
            throw new InvalidArgumentException('Notification policy channel or template reference is unavailable.');
        }
    }
}
