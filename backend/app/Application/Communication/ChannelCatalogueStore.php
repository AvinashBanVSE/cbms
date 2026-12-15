<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/**
 * Provider-neutral catalogue persistence. It records only governed metadata and
 * contract drafts; publication, effective selection, activation and dispatch
 * remain separate qualification-gated operations.
 */
final class ChannelCatalogueStore
{
    /** @var list<string> */
    private const PROTECTED_METADATA_KEYS = [
        'access_key', 'api_key', 'authorization', 'bearer', 'client_secret', 'credential',
        'endpoint', 'password', 'private_key', 'secret', 'token', 'webhook',
    ];

    public function __construct(
        private readonly AuthorityChangeGuard $authority,
        private readonly ProviderAdapterRegistry $adapters,
    ) {}

    /** Development registration records an immutable channel identity in Draft. */
    /** @param array<string,mixed> $metadata */
    public function register(
        ProviderChannel $channel,
        array $metadata,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        return DB::transaction(function () use ($channel, $metadata, $actor, $reason): CanonicalIdentifier {
            $this->requireReason($reason);
            $metadataJson = $this->object($metadata, 'Invalid channel catalogue metadata.');
            SecurityChangeFence::acquire();
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['communication-channel:'.$channel->value]);
            if (DB::table('communication_channel_catalogues')->where('channel', $channel->value)->exists()) {
                throw new InvalidArgumentException('Communication channel catalogue already exists.');
            }
            $id = CanonicalIdentifier::generate();
            /** @var array<string,mixed> $after */
            $after = ['id' => $id->value, 'channel' => $channel->value, 'state' => ChannelCatalogueState::Draft->value,
                'metadata' => $metadata, 'version' => 1];
            DB::table('communication_channel_catalogues')->insert([
                'id' => $id->value, 'channel' => $channel->value, 'state' => ChannelCatalogueState::Draft->value,
                'metadata' => $metadataJson, 'version' => 1, 'actor_reference' => $actor->value,
                'reason' => $reason, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->appendCatalogueHistory($id->value, 1, 'registered', null, ChannelCatalogueState::Draft->value,
                $actor, $reason, $after);

            return $id;
        }, 3);
    }

    /** Edit only Draft metadata; this never establishes a serving configuration. */
    /** @param array<string,mixed> $metadata */
    public function editMetadata(
        CanonicalIdentifier $catalogue,
        int $expectedVersion,
        array $metadata,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use ($catalogue, $expectedVersion, $metadata, $actor, $reason): int {
            $this->requireReason($reason);
            $metadataJson = $this->object($metadata, 'Invalid channel catalogue metadata.');
            SecurityChangeFence::acquire();
            $row = $this->lockCatalogue($catalogue);
            $state = ChannelCatalogueState::from((string) $row->state);
            if ($row->version !== $expectedVersion || ! $state->allowsMetadataEdit()) {
                throw new InvalidArgumentException('Channel catalogue metadata is unavailable or stale.');
            }
            $next = $expectedVersion + 1;
            /** @var array<string,mixed> $after */
            $after = ['id' => $row->id, 'channel' => $row->channel, 'state' => $row->state,
                'metadata' => $metadata, 'version' => $next];
            $this->authority->verify('channel_catalogue.metadata_edit', $actor, $this->catalogueSnapshot($row), $after, $reason);
            $this->appendCatalogueHistory($row->id, $next, 'metadata_edit', $row->state, $row->state,
                $actor, $reason, $after);
            DB::table('communication_channel_catalogues')->where('id', $row->id)->update([
                'metadata' => $metadataJson, 'version' => $next, 'actor_reference' => $actor->value,
                'reason' => $reason, 'updated_at' => now(),
            ]);

            return $next;
        }, 3);
    }

    /** Create a provider-neutral Draft contract version under a non-terminal catalogue. */
    /** @param array<string,mixed> $contract */
    public function createVersion(
        CanonicalIdentifier $catalogue,
        array $contract,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        return DB::transaction(function () use ($catalogue, $contract, $actor, $reason): CanonicalIdentifier {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $row = $this->lockCatalogue($catalogue);
            if (! ChannelCatalogueState::from((string) $row->state)->allowsContractVersionChange()) {
                throw new InvalidArgumentException('Archived channel catalogue cannot receive a contract version.');
            }
            $definition = ChannelContractDefinition::fromArray(ProviderChannel::from((string) $row->channel), $contract, $this->adapters);
            $contract = $definition->toArray();
            $contractJson = $this->object($contract, 'Invalid channel contract.');
            $latestVersion = DB::table('communication_channel_contract_versions')
                ->where('catalogue_id', $row->id)->max('version');
            if ($latestVersion === null) {
                $version = 1;
            } elseif (is_int($latestVersion)) {
                $version = $latestVersion + 1;
            } elseif (is_string($latestVersion) && ctype_digit($latestVersion)) {
                $version = ((int) $latestVersion) + 1;
            } else {
                throw new InvalidArgumentException('Communication contract version sequence is corrupt.');
            }
            $id = CanonicalIdentifier::generate();
            /** @var array<string,mixed> $after */
            $after = ['id' => $id->value, 'catalogue_id' => $row->id, 'version' => $version,
                'revision' => 1, 'state' => ChannelContractVersionState::Draft->value, 'contract' => $contract];
            $this->authority->verify('channel_contract_versions.create_edit', $actor, $this->catalogueSnapshot($row), $after, $reason);
            DB::table('communication_channel_contract_versions')->insert([
                'id' => $id->value, 'catalogue_id' => $row->id, 'version' => $version, 'revision' => 1,
                'state' => ChannelContractVersionState::Draft->value, 'contract' => $contractJson,
                'actor_reference' => $actor->value, 'reason' => $reason, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->appendContractHistory($id->value, 1, 'created', null, ChannelContractVersionState::Draft->value,
                $actor, $reason, $after);

            return $id;
        }, 3);
    }

    /** Edit only a Draft contract; version identity remains immutable. */
    /** @param array<string,mixed> $contract */
    public function editVersion(
        CanonicalIdentifier $contractVersion,
        int $expectedRevision,
        array $contract,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use ($contractVersion, $expectedRevision, $contract, $actor, $reason): int {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $catalogueId = DB::table('communication_channel_contract_versions')
                ->where('id', $contractVersion->value)->value('catalogue_id');
            if (! is_string($catalogueId)) {
                throw new InvalidArgumentException('Communication contract version is unavailable.');
            }
            $catalogue = $this->lockCatalogue(CanonicalIdentifier::fromString($catalogueId));
            if (! ChannelCatalogueState::from((string) $catalogue->state)->allowsContractVersionChange()) {
                throw new InvalidArgumentException('Archived channel catalogue cannot receive or edit a contract version.');
            }
            $row = $this->lockContract($contractVersion);
            if ($row->catalogue_id !== $catalogue->id || $row->revision !== $expectedRevision
                || ChannelContractVersionState::from((string) $row->state) !== ChannelContractVersionState::Draft) {
                throw new InvalidArgumentException('Communication contract is unavailable or not editable.');
            }
            $definition = ChannelContractDefinition::fromArray(ProviderChannel::from((string) $catalogue->channel), $contract, $this->adapters);
            $contract = $definition->toArray();
            $contractJson = $this->object($contract, 'Invalid channel contract.');
            $next = $expectedRevision + 1;
            /** @var array<string,mixed> $after */
            $after = ['id' => $row->id, 'catalogue_id' => $row->catalogue_id, 'version' => (int) $row->version,
                'revision' => $next, 'state' => $row->state, 'contract' => $contract,
                'catalogue_state' => $catalogue->state];
            $before = [...$this->contractSnapshot($row), 'catalogue_state' => $catalogue->state];
            $this->authority->verify('channel_contract_versions.create_edit', $actor, $before, $after, $reason);
            $this->appendContractHistory($row->id, $next, 'modified', $row->state, $row->state,
                $actor, $reason, $after);
            DB::table('communication_channel_contract_versions')->where('id', $row->id)->update([
                'revision' => $next, 'contract' => $contractJson, 'actor_reference' => $actor->value,
                'reason' => $reason, 'updated_at' => now(),
            ]);

            return $next;
        }, 3);
    }

    /** Validate the immutable contract shape and registered capability; this is not live provider qualification. */
    public function validateVersion(
        CanonicalIdentifier $contractVersion,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        DB::transaction(function () use ($contractVersion, $actor, $reason): void {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $catalogueId = DB::table('communication_channel_contract_versions')
                ->where('id', $contractVersion->value)->value('catalogue_id');
            if (! is_string($catalogueId)) {
                throw new InvalidArgumentException('Communication contract version is unavailable.');
            }
            $catalogue = $this->lockCatalogue(CanonicalIdentifier::fromString($catalogueId));
            $row = $this->lockContract($contractVersion);
            if ($row->catalogue_id !== $catalogue->id
                || ! ChannelContractVersionState::from((string) $row->state)->allowsValidation()) {
                throw new InvalidArgumentException('Communication contract version is not eligible for validation.');
            }

            $channel = ProviderChannel::from((string) $catalogue->channel);
            ChannelContractDefinition::fromArray($channel, $this->decode((string) $row->contract), $this->adapters);
            $snapshot = $this->contractSnapshot($row);
            $this->authority->verify('channel_contract_versions.validate', $actor, $snapshot,
                [...$snapshot, 'validation' => ['registered_capability' => true, 'external_qualification' => 'not_assessed']], $reason);
        }, 3);
    }

    /**
     * Run a code-registered no-effect adapter probe and persist its exact
     * observation for the next effective-selection generation. This does not
     * qualify an adapter that has no registered probe.
     */
    public function qualifyVersion(
        CanonicalIdentifier $catalogue,
        int $expectedCatalogueVersion,
        CanonicalIdentifier $contractVersion,
        int $expectedContractRevision,
        int $expectedSelectionGeneration,
        string $externalEnvironment,
        string $purpose,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        return DB::transaction(function () use (
            $catalogue,
            $expectedCatalogueVersion,
            $contractVersion,
            $expectedContractRevision,
            $expectedSelectionGeneration,
            $externalEnvironment,
            $purpose,
            $actor,
            $reason,
        ): CanonicalIdentifier {
            $this->requireReason($reason);
            if ($expectedCatalogueVersion < 1 || $expectedContractRevision < 1 || $expectedSelectionGeneration < 0
                || $expectedSelectionGeneration === PHP_INT_MAX) {
                throw new InvalidArgumentException('Published communication contract is unavailable or stale.');
            }
            SecurityChangeFence::acquire();
            ChannelDispatchAdmissionFence::acquire($catalogue);
            $catalogueRow = $this->lockCatalogue($catalogue);
            $contract = $this->lockContract($contractVersion);
            /** @var object{generation:int|string}|null $currentSelection */
            $currentSelection = DB::table('communication_channel_effective_contracts')
                ->where('catalogue_id', $catalogue->value)->lockForUpdate()->first(['generation']);
            if ($currentSelection === null) {
                $currentGeneration = 0;
            } elseif (is_int($currentSelection->generation) && $currentSelection->generation >= 0) {
                $currentGeneration = $currentSelection->generation;
            } elseif (is_string($currentSelection->generation) && ctype_digit($currentSelection->generation)) {
                $currentGeneration = (int) $currentSelection->generation;
            } else {
                throw new InvalidArgumentException('Effective communication contract generation is corrupt.');
            }
            $channel = ProviderChannel::tryFrom((string) $catalogueRow->channel)
                ?? throw new InvalidArgumentException('Communication channel is unavailable.');
            if ((int) $catalogueRow->version !== $expectedCatalogueVersion
                || ChannelCatalogueState::from((string) $catalogueRow->state) === ChannelCatalogueState::Archived
                || $contract->catalogue_id !== $catalogue->value
                || (int) $contract->revision !== $expectedContractRevision
                || ChannelContractVersionState::from((string) $contract->state) !== ChannelContractVersionState::Published
                || $currentGeneration !== $expectedSelectionGeneration) {
                throw new InvalidArgumentException('Channel qualification context changed during the probe.');
            }
            $definition = ChannelContractDefinition::fromArray($channel, $this->decode((string) $contract->contract), $this->adapters);
            $adapter = $this->adapters->get($definition->adapterIdentity, $definition->adapterVersion);
            $probe = $this->adapters->qualificationProbe($definition->adapterIdentity, $definition->adapterVersion, $channel);
            $request = new ChannelQualificationRequest(
                $channel,
                $externalEnvironment,
                $purpose,
                $expectedContractRevision,
                $expectedSelectionGeneration + 1,
                $definition->destination,
                $definition->content,
            );
            $before = $this->contractSnapshot($contract);
            $this->authority->verify('channel_contract_versions.validate', $actor, $before, [
                ...$before,
                'validation' => ['registered_capability' => true, 'external_qualification' => 'not_assessed'],
                'selection_generation' => $expectedSelectionGeneration + 1,
                'qualification_environment' => $externalEnvironment,
                'qualification_purpose' => $purpose,
            ], $reason);

            // The exact request is authorized while the shared security and dispatch fences
            // and the immutable source rows remain locked. Probes are required to be read-only.
            $observation = $probe->inspect($request);
            if ($observation->checkedAt->isAfter(CarbonImmutable::now())) {
                throw new InvalidArgumentException('Channel qualification observation is unavailable.');
            }

            $evidence = CanonicalIdentifier::generate();
            DB::table('communication_channel_qualification_evidence')->insert([
                'id' => $evidence->value,
                'catalogue_id' => $catalogue->value,
                'contract_version_id' => $contractVersion->value,
                'contract_revision' => $expectedContractRevision,
                'selection_generation' => $expectedSelectionGeneration + 1,
                'channel' => $channel->value,
                'external_environment' => $externalEnvironment,
                'adapter_identity' => $adapter->identity,
                'adapter_version' => $adapter->version,
                'purpose' => $purpose,
                'method' => $observation->method,
                'actual_result' => $observation->result->value,
                'checked_at' => $observation->checkedAt,
                'recheck_at' => $observation->recheckAt,
                'evidence_reference' => $observation->evidenceReference,
                'actor_reference' => $actor->value,
                'reason' => $reason,
                'recorded_at' => now(),
            ]);

            return $evidence;
        }, 1); // A transaction retry must not repeat the external qualification probe.
    }

    /** Publish an immutable, structurally valid contract. Publication does not qualify a provider or enable serving. */
    public function publishVersion(
        CanonicalIdentifier $contractVersion,
        int $expectedRevision,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use ($contractVersion, $expectedRevision, $actor, $reason): int {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $catalogueId = DB::table('communication_channel_contract_versions')
                ->where('id', $contractVersion->value)->value('catalogue_id');
            if (! is_string($catalogueId)) {
                throw new InvalidArgumentException('Communication contract version is unavailable.');
            }
            $catalogue = $this->lockCatalogue(CanonicalIdentifier::fromString($catalogueId));
            $row = $this->lockContract($contractVersion);
            $catalogueState = ChannelCatalogueState::from((string) $catalogue->state);
            $versionState = ChannelContractVersionState::from((string) $row->state);
            if ($row->catalogue_id !== $catalogue->id || $row->revision !== $expectedRevision
                || ! $versionState->allowsPublicationUnder($catalogueState)) {
                throw new InvalidArgumentException('Communication contract version is unavailable or not publishable.');
            }

            $contract = $this->decode((string) $row->contract);
            $definition = ChannelContractDefinition::fromArray(ProviderChannel::from((string) $catalogue->channel), $contract, $this->adapters);
            $contract = $definition->toArray();
            $next = $expectedRevision + 1;
            $before = $this->contractSnapshot($row);
            $after = ['id' => $row->id, 'catalogue_id' => $row->catalogue_id, 'version' => (int) $row->version,
                'revision' => $next, 'state' => ChannelContractVersionState::Published->value, 'contract' => $contract];
            $this->authority->verify('channel_contract_versions.publish', $actor, $before, $after, $reason);
            $this->appendContractHistory($row->id, $next, 'published', $row->state,
                ChannelContractVersionState::Published->value, $actor, $reason, $after);
            DB::table('communication_channel_contract_versions')->where('id', $row->id)->update([
                'revision' => $next, 'state' => ChannelContractVersionState::Published->value,
                'contract' => $this->object($contract, 'Invalid channel contract.'),
                'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
            ]);

            return $next;
        }, 3);
    }

    /** Select a current Published version; injected safeguards must validate the exact qualification and applicability references. */
    public function selectEffectiveVersion(
        CanonicalIdentifier $catalogue,
        int $expectedCatalogueVersion,
        int $expectedGeneration,
        CanonicalIdentifier $contractVersion,
        int $expectedContractRevision,
        CanonicalIdentifier $qualification,
        CanonicalIdentifier $applicability,
        CanonicalIdentifier $impactReview,
        string $qualificationEnvironment,
        string $qualificationPurpose,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use (
            $catalogue,
            $expectedCatalogueVersion,
            $expectedGeneration,
            $contractVersion,
            $expectedContractRevision,
            $qualification,
            $applicability,
            $impactReview,
            $qualificationEnvironment,
            $qualificationPurpose,
            $actor,
            $reason,
        ): int {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            ChannelDispatchAdmissionFence::acquire($catalogue);
            $catalogueRow = $this->lockCatalogue($catalogue);
            $catalogueState = ChannelCatalogueState::from((string) $catalogueRow->state);
            if ($catalogueRow->version !== $expectedCatalogueVersion || $catalogueState === ChannelCatalogueState::Archived) {
                throw new InvalidArgumentException('Channel catalogue is unavailable or stale.');
            }
            $contractRow = $this->lockContract($contractVersion);
            if ($contractRow->catalogue_id !== $catalogueRow->id
                || $contractRow->revision !== $expectedContractRevision
                || ChannelContractVersionState::from((string) $contractRow->state) !== ChannelContractVersionState::Published) {
                throw new InvalidArgumentException('Published communication contract is unavailable or stale.');
            }
            $contract = $this->decode((string) $contractRow->contract);
            ChannelContractDefinition::fromArray(ProviderChannel::from((string) $catalogueRow->channel), $contract, $this->adapters);

            /** @var object{catalogue_id:string,contract_version_id:string,contract_revision:int|string,generation:int|string,qualification_evidence_id:?string,qualification_environment:?string,qualification_purpose:?string}|null $current */
            $current = DB::table('communication_channel_effective_contracts')->where('catalogue_id', $catalogue->value)
                ->lockForUpdate()->first();
            $currentGeneration = $current === null ? 0 : (int) $current->generation;
            if ($currentGeneration !== $expectedGeneration) {
                throw new InvalidArgumentException('Effective communication contract selection is stale.');
            }
            $generation = $currentGeneration + 1;
            $before = [
                'catalogue_id' => $catalogueRow->id,
                'catalogue_state' => $catalogueRow->state,
                'catalogue_version' => (int) $catalogueRow->version,
                'generation' => $currentGeneration,
                'contract_version_id' => $current?->contract_version_id,
                'contract_revision' => $current === null ? null : (int) $current->contract_revision,
                'qualification_reference' => $current?->qualification_evidence_id,
                'qualification_environment' => $current?->qualification_environment,
                'qualification_purpose' => $current?->qualification_purpose,
            ];
            $after = [
                'catalogue_id' => $catalogueRow->id,
                'catalogue_state' => $catalogueRow->state,
                'catalogue_version' => (int) $catalogueRow->version,
                'generation' => $generation,
                'contract_version_id' => $contractRow->id,
                'contract_revision' => (int) $contractRow->revision,
                'contract_state' => $contractRow->state,
                'qualification_reference' => $qualification->value,
                'qualification_environment' => $qualificationEnvironment,
                'qualification_purpose' => $qualificationPurpose,
                'applicability_reference' => $applicability->value,
                'impact_review_reference' => $impactReview->value,
            ];
            $this->authority->verify('channel_contract_versions.select_effective', $actor, $before, $after, $reason);

            $snapshot = [
                'catalogue_id' => $catalogueRow->id,
                'contract_version_id' => $contractRow->id,
                'contract_revision' => (int) $contractRow->revision,
                'generation' => $generation,
                'qualification_reference' => $qualification->value,
                'qualification_environment' => $qualificationEnvironment,
                'qualification_purpose' => $qualificationPurpose,
            ];
            DB::table('communication_channel_effective_contract_history')->insert([
                'id' => CanonicalIdentifier::generate()->value,
                'catalogue_id' => $catalogueRow->id,
                'generation' => $generation,
                'action' => 'selected',
                'contract_version_id' => $contractRow->id,
                'contract_revision' => $contractRow->revision,
                'qualification_evidence_id' => $qualification->value,
                'qualification_environment' => $qualificationEnvironment,
                'qualification_purpose' => $qualificationPurpose,
                'actor_reference' => $actor->value,
                'reason' => $reason,
                'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                'recorded_at' => now(),
            ]);
            $selection = [
                'contract_version_id' => $contractRow->id,
                'contract_revision' => $contractRow->revision,
                'generation' => $generation,
                'qualification_evidence_id' => $qualification->value,
                'qualification_environment' => $qualificationEnvironment,
                'qualification_purpose' => $qualificationPurpose,
                'actor_reference' => $actor->value,
                'reason' => $reason,
                'updated_at' => now(),
            ];
            if ($current === null) {
                DB::table('communication_channel_effective_contracts')->insert([
                    'catalogue_id' => $catalogueRow->id,
                    ...$selection,
                ]);
            } else {
                DB::table('communication_channel_effective_contracts')->where('catalogue_id', $catalogueRow->id)
                    ->update($selection);
            }

            return $generation;
        }, 3);
    }

    /** Activate or reactivate only with a current selected Published version and injected qualification evidence. */
    public function activate(
        CanonicalIdentifier $catalogue,
        int $expectedVersion,
        CanonicalIdentifier $qualification,
        CanonicalIdentifier $applicability,
        string $qualificationEnvironment,
        string $qualificationPurpose,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return $this->transitionCatalogue($catalogue, $expectedVersion, ChannelCatalogueState::Active,
            ['qualification_reference' => $qualification->value, 'qualification_environment' => $qualificationEnvironment,
                'qualification_purpose' => $qualificationPurpose, 'applicability_reference' => $applicability->value],
            'channel_catalogue.activate', $actor, $reason);
    }

    /** Deactivate while fencing new dispatch admission and binding impact/cutoff evidence. */
    public function deactivate(
        CanonicalIdentifier $catalogue,
        int $expectedVersion,
        CanonicalIdentifier $impactReview,
        CanonicalIdentifier $cutoff,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return $this->transitionCatalogue($catalogue, $expectedVersion, ChannelCatalogueState::Inactive,
            ['impact_review_reference' => $impactReview->value, 'dispatch_cutoff_reference' => $cutoff->value],
            'channel_catalogue.deactivate', $actor, $reason);
    }

    /** Archive is terminal and preserves all catalogue and effective-version references. */
    public function archive(
        CanonicalIdentifier $catalogue,
        int $expectedVersion,
        CanonicalIdentifier $impactReview,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return $this->transitionCatalogue($catalogue, $expectedVersion, ChannelCatalogueState::Archived,
            ['impact_review_reference' => $impactReview->value], 'channel_catalogue.archive', $actor, $reason);
    }

    /** @param array<string,string> $evidence */
    private function transitionCatalogue(
        CanonicalIdentifier $catalogue,
        int $expectedVersion,
        ChannelCatalogueState $destination,
        array $evidence,
        string $operation,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use ($catalogue, $expectedVersion, $destination, $evidence, $operation, $actor, $reason): int {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            ChannelDispatchAdmissionFence::acquire($catalogue);
            $row = $this->lockCatalogue($catalogue);
            $state = ChannelCatalogueState::from((string) $row->state);
            if ($row->version !== $expectedVersion || ! $state->allowsTransitionTo($destination)) {
                throw new InvalidArgumentException('Channel catalogue is unavailable, stale, or not eligible for this transition.');
            }
            $activationEvidence = [];
            if ($destination === ChannelCatalogueState::Active) {
                /** @var object{contract_version_id:string,contract_revision:int|string,generation:int|string,qualification_evidence_id:?string,qualification_environment:?string,qualification_purpose:?string}|null $selection */
                $selection = DB::table('communication_channel_effective_contracts')->where('catalogue_id', $row->id)
                    ->lockForUpdate()->first();
                if ($selection === null) {
                    throw new InvalidArgumentException('Channel activation requires a selected qualified contract.');
                }
                /** @var object{id:string,catalogue_id:string,revision:int,state:string,contract:string}|null $contract */
                $contract = DB::table('communication_channel_contract_versions')->where('id', $selection->contract_version_id)
                    ->lockForUpdate()->first();
                if ($contract === null || $contract->catalogue_id !== $row->id
                    || $contract->revision !== $selection->contract_revision
                    || ChannelContractVersionState::from((string) $contract->state) !== ChannelContractVersionState::Published) {
                    throw new InvalidArgumentException('Channel activation requires a current Published contract.');
                }
                if (! is_string($selection->qualification_evidence_id)
                    || ! is_string($selection->qualification_environment)
                    || ! is_string($selection->qualification_purpose)) {
                    throw new InvalidArgumentException('Channel activation requires current qualified selection evidence.');
                }
                if ($evidence['qualification_reference'] !== $selection->qualification_evidence_id
                    || $evidence['qualification_environment'] !== $selection->qualification_environment
                    || $evidence['qualification_purpose'] !== $selection->qualification_purpose) {
                    throw new InvalidArgumentException('Channel activation qualification evidence does not match the current selection.');
                }
                $activationEvidence = ['selected_contract' => [
                    'contract_version_id' => $selection->contract_version_id,
                    'contract_revision' => (int) $selection->contract_revision,
                    'generation' => (int) $selection->generation,
                    'qualification_reference' => $selection->qualification_evidence_id,
                    'qualification_environment' => $selection->qualification_environment,
                    'qualification_purpose' => $selection->qualification_purpose,
                ]];
            }

            $next = $expectedVersion + 1;
            $before = $this->catalogueSnapshot($row);
            $after = [
                ...$before,
                'state' => $destination->value,
                'version' => $next,
                ...$evidence,
                ...$activationEvidence,
            ];
            $this->authority->verify($operation, $actor, $before, $after, $reason);
            $action = match ($destination) {
                ChannelCatalogueState::Active => 'activated',
                ChannelCatalogueState::Inactive => 'deactivated',
                ChannelCatalogueState::Archived => 'archived',
                ChannelCatalogueState::Draft => throw new InvalidArgumentException('Channel catalogue cannot transition to Draft.'),
            };
            $this->appendCatalogueHistory($row->id, $next, $action, $row->state, $destination->value,
                $actor, $reason, $after);
            DB::table('communication_channel_catalogues')->where('id', $row->id)->update([
                'state' => $destination->value,
                'version' => $next,
                'actor_reference' => $actor->value,
                'reason' => $reason,
                'updated_at' => now(),
            ]);

            return $next;
        }, 3);
    }

    /** Discard only a Draft; discarded contracts cannot be edited or revived. */
    public function discardVersion(
        CanonicalIdentifier $contractVersion,
        int $expectedRevision,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use ($contractVersion, $expectedRevision, $actor, $reason): int {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $row = $this->lockContract($contractVersion);
            if ($row->revision !== $expectedRevision || ChannelContractVersionState::from((string) $row->state) !== ChannelContractVersionState::Draft) {
                throw new InvalidArgumentException('Communication contract is unavailable or not discardable.');
            }
            $next = $expectedRevision + 1;
            /** @var array<string,mixed> $after */
            $after = ['id' => $row->id, 'catalogue_id' => $row->catalogue_id, 'version' => (int) $row->version,
                'revision' => $next, 'state' => ChannelContractVersionState::Discarded->value,
                'contract' => $this->decode((string) $row->contract)];
            $this->authority->verify('channel_contract_versions.discard', $actor, $this->contractSnapshot($row), $after, $reason);
            $this->appendContractHistory($row->id, $next, 'discarded', $row->state,
                ChannelContractVersionState::Discarded->value, $actor, $reason, $after);
            DB::table('communication_channel_contract_versions')->where('id', $row->id)->update([
                'revision' => $next, 'state' => ChannelContractVersionState::Discarded->value,
                'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
            ]);

            return $next;
        }, 3);
    }

    /** @return array{catalogue: list<array<string,mixed>>, contracts: list<array<string,mixed>>, effective_contracts: list<array<string,mixed>>} */
    public function history(CanonicalIdentifier $catalogue, CanonicalIdentifier $actor): array
    {
        return DB::transaction(function () use ($catalogue, $actor): array {
            SecurityChangeFence::acquire();
            $this->authority->verify('channel_catalogue.view_history', $actor,
                ['catalogue_id' => $catalogue->value], ['catalogue_id' => $catalogue->value], 'view communication history');

            /** @var list<object> $catalogueRows */
            $catalogueRows = DB::table('communication_channel_catalogue_history')->where('catalogue_id', $catalogue->value)
                ->orderBy('version')->get()->all();
            /** @var list<object> $contractRows */
            $contractRows = DB::table('communication_channel_contract_history as history')
                ->join('communication_channel_contract_versions as contract', 'contract.id', '=', 'history.contract_version_id')
                ->where('contract.catalogue_id', $catalogue->value)->orderBy('history.contract_version_id')->orderBy('history.revision')
                ->get()->all();
            /** @var list<object> $effectiveRows */
            $effectiveRows = DB::table('communication_channel_effective_contract_history')
                ->where('catalogue_id', $catalogue->value)->orderBy('generation')->get()->all();
            $catalogueHistory = [];
            foreach ($catalogueRows as $row) {
                $catalogueHistory[] = $this->rowValues($row);
            }
            $contractHistory = [];
            foreach ($contractRows as $row) {
                $contractHistory[] = $this->rowValues($row);
            }
            $effectiveHistory = [];
            foreach ($effectiveRows as $row) {
                $effectiveHistory[] = $this->rowValues($row);
            }

            return ['catalogue' => $catalogueHistory, 'contracts' => $contractHistory,
                'effective_contracts' => $effectiveHistory];
        }, 3);
    }

    /** @return object{id: string, channel: string, state: string, metadata: string, version: int} */
    private function lockCatalogue(CanonicalIdentifier $id): object
    {
        /** @var object{id: string, channel: string, state: string, metadata: string, version: int}|null $row */
        $row = DB::table('communication_channel_catalogues')->where('id', $id->value)->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException('Communication channel catalogue is unavailable.');
        }

        return $row;
    }

    /** @return object{id: string, catalogue_id: string, version: int, revision: int, state: string, contract: string} */
    private function lockContract(CanonicalIdentifier $id): object
    {
        /** @var object{id: string, catalogue_id: string, version: int, revision: int, state: string, contract: string}|null $row */
        $row = DB::table('communication_channel_contract_versions')->where('id', $id->value)->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException('Communication contract version is unavailable.');
        }

        return $row;
    }

    /**
     * @param  object{id: string, channel: string, state: string, metadata: string, version: int}  $row
     * @return array<string, mixed>
     */
    private function catalogueSnapshot(object $row): array
    {
        return ['id' => $row->id, 'channel' => $row->channel, 'state' => $row->state,
            'metadata' => $this->decode((string) $row->metadata), 'version' => (int) $row->version];
    }

    /**
     * @param  object{id: string, catalogue_id: string, version: int, revision: int, state: string, contract: string}  $row
     * @return array<string, mixed>
     */
    private function contractSnapshot(object $row): array
    {
        return ['id' => $row->id, 'catalogue_id' => $row->catalogue_id, 'version' => (int) $row->version,
            'revision' => (int) $row->revision, 'state' => $row->state, 'contract' => $this->decode((string) $row->contract)];
    }

    /** @return array<string,mixed> */
    private function rowValues(object $row): array
    {
        /** @var array<string,mixed> $values */
        $values = get_object_vars($row);

        return $values;
    }

    /** @param array<string,mixed> $snapshot */
    private function appendCatalogueHistory(
        string $catalogue,
        int $version,
        string $action,
        ?string $from,
        string $to,
        CanonicalIdentifier $actor,
        string $reason,
        array $snapshot,
    ): void {
        DB::table('communication_channel_catalogue_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'catalogue_id' => $catalogue, 'version' => $version,
            'action' => $action, 'from_state' => $from, 'to_state' => $to, 'actor_reference' => $actor->value,
            'reason' => $reason, 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'recorded_at' => now(),
        ]);
    }

    /** @param array<string,mixed> $snapshot */
    private function appendContractHistory(
        string $contract,
        int $revision,
        string $action,
        ?string $from,
        string $to,
        CanonicalIdentifier $actor,
        string $reason,
        array $snapshot,
    ): void {
        DB::table('communication_channel_contract_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'contract_version_id' => $contract, 'revision' => $revision,
            'action' => $action, 'from_state' => $from, 'to_state' => $to, 'actor_reference' => $actor->value,
            'reason' => $reason, 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'recorded_at' => now(),
        ]);
    }

    /** @param array<array-key,mixed> $value */
    private function object(array $value, string $message): string
    {
        try {
            $json = json_encode($value, JSON_THROW_ON_ERROR);
            $normalized = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException($message, previous: $exception);
        }
        if (! is_array($normalized) || array_is_list($normalized) || $this->containsProtectedKey($normalized)) {
            throw new InvalidArgumentException($message);
        }

        return $json;
    }

    /** @param array<array-key,mixed> $value */
    private function containsProtectedKey(array $value): bool
    {
        foreach ($value as $key => $nested) {
            if (is_string($key) && in_array(strtolower($key), self::PROTECTED_METADATA_KEYS, true)) {
                return true;
            }
            if (is_array($nested) && $this->containsProtectedKey($nested)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string,mixed> */
    private function decode(string $value): array
    {
        try {
            $decoded = json_decode($value, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Communication record is corrupt.', previous: $exception);
        }
        if (! is_array($decoded) || array_is_list($decoded)) {
            throw new InvalidArgumentException('Communication record is corrupt.');
        }

        /** @var array<string,mixed> $decoded */
        return $decoded;
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || strlen($reason) > 500) {
            throw new InvalidArgumentException('Communication operation reason is invalid.');
        }
    }
}
