<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Database\DatabaseRow;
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
            if ($event === null || DatabaseRow::integer($event, 'revision') !== $configuration->eventDefinitionRevision) {
                throw new InvalidArgumentException('Notification policy event definition is unavailable or stale.');
            }
            $this->assertReferences($configuration, DatabaseRow::string($event, 'definition'));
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
            if ($row === null || DatabaseRow::integer($row, 'revision') !== $expectedRevision
                || DatabaseRow::string($row, 'state') !== NotificationPolicyVersionState::Draft->value
                || DatabaseRow::string($row, 'policy_state') === NotificationPolicyState::Archived->value) {
                throw new InvalidArgumentException('Notification policy Draft version is unavailable or stale.');
            }
            $rowId = DatabaseRow::string($row, 'id');
            $rowPolicyId = DatabaseRow::string($row, 'policy_id');
            $rowEventId = DatabaseRow::string($row, 'event_definition_id');
            $rowPurpose = DatabaseRow::string($row, 'purpose');
            $rowApplicability = DatabaseRow::string($row, 'applicability');
            $rowGovernanceMode = DatabaseRow::string($row, 'governance_mode');
            $rowVersion = DatabaseRow::integer($row, 'version');
            $rowState = DatabaseRow::string($row, 'state');
            if ($configuration->eventDefinition->value !== $rowEventId
                || $configuration->eventDefinitionRevision !== DatabaseRow::integer($row, 'event_definition_revision')
                || $configuration->purpose !== $rowPurpose
                || $configuration->applicability !== $this->decode($rowApplicability)
                || $configuration->governanceMode !== $rowGovernanceMode) {
                throw new InvalidArgumentException('Notification policy Draft version binding is unavailable.');
            }
            $event = DB::table('communication_event_definitions')->where('id', $configuration->eventDefinition->value)
                ->lockForUpdate()->first(['definition', 'revision']);
            if ($event === null || DatabaseRow::integer($event, 'revision') !== $configuration->eventDefinitionRevision) {
                throw new InvalidArgumentException('Notification policy Draft version event definition is stale.');
            }
            $this->assertReferences($configuration, DatabaseRow::string($event, 'definition'));
            $revision = $expectedRevision + 1;
            $after = [
                'policy_id' => $rowPolicyId, 'version_id' => $rowId, 'version' => $rowVersion,
                'revision' => $revision, 'state' => NotificationPolicyVersionState::Draft->value,
                'configuration' => $configuration->toArray(),
            ];
            $before = ['policy_id' => $rowPolicyId, 'version_id' => $rowId, 'version' => $rowVersion,
                'revision' => $expectedRevision, 'state' => $rowState];
            $this->authority->verify('notification_policy_versions.edit_draft', $actor, $before, $after, $reason);
            $this->history('communication_notification_policy_version_history', $rowId, $revision, 'edited',
                NotificationPolicyVersionState::Draft->value, NotificationPolicyVersionState::Draft->value,
                $actor, $reason, $after, 'version_id');
            DB::table('communication_notification_policy_versions')->where('id', $rowId)->update([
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
            if ($row === null || DatabaseRow::integer($row, 'revision') !== $expectedRevision
                || DatabaseRow::string($row, 'policy_state') === 'archived') {
                throw new InvalidArgumentException('Notification policy version is unavailable or stale.');
            }
            $rowId = DatabaseRow::string($row, 'id');
            $rowPolicyId = DatabaseRow::string($row, 'policy_id');
            $rowState = DatabaseRow::string($row, 'state');
            $rowConfiguration = DatabaseRow::string($row, 'configuration');
            $rowVersion = DatabaseRow::integer($row, 'version');
            $current = NotificationPolicyVersionState::from($rowState);
            if (! $current->allowsTransitionTo($next)) {
                throw new InvalidArgumentException('Notification policy version transition is unavailable.');
            }
            $configuration = NotificationPolicyConfiguration::fromArray($this->decode($rowConfiguration));
            $event = DB::table('communication_event_definitions')->where('id', $configuration->eventDefinition->value)
                ->lockForUpdate()->first(['definition', 'revision']);
            if ($event === null || DatabaseRow::integer($event, 'revision') !== $configuration->eventDefinitionRevision) {
                throw new InvalidArgumentException('Notification policy version references a stale event definition.');
            }
            $this->assertReferences($configuration, DatabaseRow::string($event, 'definition'));
            $revision = $expectedRevision + 1;
            $after = ['policy_id' => $rowPolicyId, 'version_id' => $rowId, 'version' => $rowVersion,
                'revision' => $revision, 'state' => $next->value, 'configuration' => $configuration->toArray()];
            $operation = $next === NotificationPolicyVersionState::Published
                ? 'notification_policy_versions.publish' : 'notification_policy_versions.discard';
            $this->authority->verify($operation, $actor, [
                'policy_id' => $rowPolicyId, 'version_id' => $rowId, 'version' => $rowVersion,
                'revision' => $expectedRevision, 'state' => $current->value, 'configuration' => $configuration->toArray(),
            ], $after, $reason);
            $action = $next === NotificationPolicyVersionState::Published ? 'published' : 'discarded';
            $this->history('communication_notification_policy_version_history', $rowId, $revision, $action,
                $current->value, $next->value, $actor, $reason, $after, 'version_id');
            DB::table('communication_notification_policy_versions')->where('id', $rowId)->update([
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
            if ($row === null || DatabaseRow::integer($row, 'revision') !== $expectedRevision
                || DatabaseRow::string($row, 'state') === NotificationPolicyState::Archived->value) {
                throw new InvalidArgumentException('Notification policy is unavailable or stale.');
            }
            $rowId = DatabaseRow::string($row, 'id');
            $rowEventId = DatabaseRow::string($row, 'event_definition_id');
            $rowEventRevision = DatabaseRow::integer($row, 'event_definition_revision');
            $rowPurpose = DatabaseRow::string($row, 'purpose');
            $rowApplicability = DatabaseRow::string($row, 'applicability');
            $rowGovernanceMode = DatabaseRow::string($row, 'governance_mode');
            $rowState = DatabaseRow::string($row, 'state');
            $current = NotificationPolicyState::from($rowState);
            if (! $current->allowsTransitionTo($next)) {
                throw new InvalidArgumentException('Notification policy transition is unavailable.');
            }
            if ($next === NotificationPolicyState::Active) {
                $this->assertActivationReady($rowId, $rowEventId, $rowEventRevision, $rowPurpose,
                    $rowApplicability, $rowGovernanceMode);
            }
            $revision = $expectedRevision + 1;
            $after = [
                'policy_id' => $rowId,
                'event_definition_id' => $rowEventId,
                'event_definition_revision' => $rowEventRevision,
                'purpose' => $rowPurpose,
                'applicability' => $this->decode($rowApplicability),
                'governance_mode' => $rowGovernanceMode,
                'revision' => $revision,
                'state' => $next->value,
                'impact_review' => $impactReview,
            ];
            [$operation, $action] = match ($next) {
                NotificationPolicyState::Active => ['notification_policies.activate', 'activated'],
                NotificationPolicyState::Inactive => ['notification_policies.deactivate', 'deactivated'],
                NotificationPolicyState::Archived => ['notification_policies.archive', 'archived'],
                NotificationPolicyState::Draft => throw new InvalidArgumentException('Notification policy transition is unavailable.'),
            };
            $this->authority->verify($operation, $actor, [
                'policy_id' => $rowId, 'revision' => $expectedRevision, 'state' => $current->value,
            ], $after, $reason);
            $this->history('communication_notification_policy_history', $rowId, $revision, $action,
                $current->value, $next->value, $actor, $reason, $after);
            DB::table('communication_notification_policies')->where('id', $rowId)->update([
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
            if ($policyRow === null || $versionRow === null
                || DatabaseRow::integer($policyRow, 'revision') !== $expectedPolicyRevision
                || DatabaseRow::integer($versionRow, 'revision') !== $expectedVersionRevision
                || DatabaseRow::string($versionRow, 'policy_id') !== $policy->value
                || DatabaseRow::string($policyRow, 'state') === 'archived'
                || DatabaseRow::string($versionRow, 'state') !== NotificationPolicyVersionState::Published->value) {
                throw new InvalidArgumentException('Notification policy effective selection is unavailable or stale.');
            }
            $policyRowEventId = DatabaseRow::string($policyRow, 'event_definition_id');
            $policyRowEventRevision = DatabaseRow::integer($policyRow, 'event_definition_revision');
            $versionConfiguration = DatabaseRow::string($versionRow, 'configuration');
            $configuration = NotificationPolicyConfiguration::fromArray($this->decode($versionConfiguration));
            if ($configuration->eventDefinition->value !== $policyRowEventId
                || $configuration->eventDefinitionRevision !== $policyRowEventRevision) {
                throw new InvalidArgumentException('Notification policy effective selection binding is unavailable.');
            }
            $event = DB::table('communication_event_definitions')->where('id', $configuration->eventDefinition->value)
                ->lockForUpdate()->first(['definition', 'revision', 'state']);
            if ($event === null || DatabaseRow::integer($event, 'revision') !== $configuration->eventDefinitionRevision
                || DatabaseRow::string($event, 'state') !== NotificationEventDefinitionState::Active->value) {
                throw new InvalidArgumentException('Notification policy effective event is not Active.');
            }
            $this->assertReferences($configuration, DatabaseRow::string($event, 'definition'), requireActive: true);
            $current = DB::table('communication_notification_policy_effective_versions')->where('policy_id', $policy->value)
                ->lockForUpdate()->first(['generation', 'version_id']);
            if ($current !== null && DatabaseRow::integer($current, 'generation') < 0) {
                throw new InvalidArgumentException('Notification policy effective selection generation is corrupt.');
            }
            $currentGeneration = $current === null ? 0 : DatabaseRow::integer($current, 'generation');
            if ($currentGeneration !== $expectedGeneration) {
                throw new InvalidArgumentException('Notification policy effective selection generation is stale.');
            }
            $generation = $currentGeneration + 1;
            $after = ['policy_id' => $policy->value, 'policy_revision' => $expectedPolicyRevision,
                'version_id' => $version->value, 'version_revision' => $expectedVersionRevision,
                'generation' => $generation, 'configuration' => $configuration->toArray()];
            $this->authority->verify('notification_policies.select_effective', $actor,
                ['policy_id' => $policy->value, 'generation' => $currentGeneration,
                    'version_id' => $current === null ? null : DatabaseRow::nullableString($current, 'version_id')], $after, $reason);
            DB::table('communication_notification_policy_effective_version_history')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'policy_id' => $policy->value,
                'generation' => $generation,
                'previous_version_id' => $current === null ? null : DatabaseRow::nullableString($current, 'version_id'),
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
        $result = [];
        foreach ($decoded as $key => $nested) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Notification policy event definition is corrupt.');
            }
            $result[$key] = $nested;
        }

        return $result;
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Notification policy operation reason is invalid.');
        }
    }

    private function assertActivationReady(
        string $policyId,
        string $eventDefinitionId,
        int $eventDefinitionRevision,
        string $purpose,
        string $applicability,
        string $governanceMode,
    ): void {
        $version = DB::table('communication_notification_policy_versions')->where('policy_id', $policyId)
            ->where('state', NotificationPolicyVersionState::Published->value)
            ->orderByDesc('version')->lockForUpdate()->first(['configuration']);
        if ($version === null) {
            throw new InvalidArgumentException('Notification policy has no eligible published version.');
        }
        $configuration = NotificationPolicyConfiguration::fromArray($this->decode(DatabaseRow::string($version, 'configuration')));
        if ($configuration->eventDefinition->value !== $eventDefinitionId
            || $configuration->eventDefinitionRevision !== $eventDefinitionRevision
            || $configuration->purpose !== $purpose
            || $configuration->applicability !== $this->decode($applicability)
            || $configuration->governanceMode !== $governanceMode) {
            throw new InvalidArgumentException('Notification policy published configuration is not bound to the policy.');
        }
        $event = DB::table('communication_event_definitions')->where('id', $configuration->eventDefinition->value)
            ->lockForUpdate()->first(['definition', 'revision', 'state']);
        if ($event === null || DatabaseRow::integer($event, 'revision') !== $configuration->eventDefinitionRevision
            || DatabaseRow::string($event, 'state') !== NotificationEventDefinitionState::Active->value) {
            throw new InvalidArgumentException('Notification policy activation event is not Active.');
        }
        $this->assertReferences($configuration, DatabaseRow::string($event, 'definition'), requireActive: true);
    }

    /** @param array<array-key,mixed> $impactReview */
    private function validateImpactReview(array $impactReview): void
    {
        if ($impactReview === [] || array_is_list($impactReview)) {
            throw new InvalidArgumentException('Notification policy impact review is unavailable.');
        }
        $normalized = [];
        foreach ($impactReview as $key => $nested) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Notification policy impact review is unavailable.');
            }
            $normalized[$key] = $nested;
        }
        if ($this->containsProtectedKey($normalized)) {
            throw new InvalidArgumentException('Notification policy impact review is unavailable.');
        }
    }

    /** @param array<array-key,mixed> $value */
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
    ): void {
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
