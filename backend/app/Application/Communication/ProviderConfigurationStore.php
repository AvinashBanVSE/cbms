<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/**
 * Persists independent provider configuration records through the existing
 * guarded configuration writer. State changes never qualify external use.
 */
final class ProviderConfigurationStore
{
    public function __construct(
        private readonly AuthorityChangeGuard $authority,
        private readonly ProviderAdapterRegistry $adapters,
    ) {}

    public function registerDraft(
        ProviderConfigurationDraft $draft,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        return DB::transaction(function () use ($draft, $actor, $reason): CanonicalIdentifier {
            $this->requireReason($reason);
            $details = $this->details($draft);
            SecurityChangeFence::acquire();
            DB::statement('SET CONSTRAINTS communication_provider_history_config_fk DEFERRED');
            $adapter = $this->assertRegisteredAdapter($draft);
            if ($draft->kind === ProviderConfigurationKind::Route) {
                $this->assertCompatibleChannelContract($draft, $adapter);
            }
            $identity = implode(':', [$draft->kind->value, $draft->owner->type, $draft->owner->id->value,
                $draft->context->type, $draft->context->id->value, $draft->semanticKey]);
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['provider-configuration:'.$identity]);
            if (DB::table('communication_provider_configurations')
                ->where('configuration_type', $draft->kind->value)
                ->where('owner_kind', $draft->owner->type)->where('owner_id', $draft->owner->id->value)
                ->where('context_kind', $draft->context->type)->where('context_id', $draft->context->id->value)
                ->where('semantic_key', $draft->semanticKey)->exists()) {
                throw new InvalidArgumentException('Provider configuration identity already exists.');
            }

            $id = CanonicalIdentifier::generate();
            $after = $this->snapshot($id->value, $draft, 1, ProviderConfigurationState::Draft->value, $details);
            $this->authority->verify('provider_configuration.configure_draft', $actor, [], $after, $reason);
            $this->appendHistory($id->value, 1, 'registered', null, ProviderConfigurationState::Draft->value,
                $actor, $reason, $after);
            DB::table('communication_provider_configurations')->insert([
                'id' => $id->value,
                'configuration_type' => $draft->kind->value,
                'owner_kind' => $draft->owner->type,
                'owner_id' => $draft->owner->id->value,
                'context_kind' => $draft->context->type,
                'context_id' => $draft->context->id->value,
                'semantic_key' => $draft->semanticKey,
                'channel' => $draft->channel?->value,
                'purpose' => $draft->purpose,
                'provider_definition_id' => $draft->providerDefinition?->value,
                'connection_id' => $draft->connection?->value,
                'sender_identity_id' => $draft->senderIdentity?->value,
                'external_registration_id' => $draft->externalRegistration?->value,
                'channel_contract_version_id' => $draft->channelContractVersion?->value,
                'channel_contract_revision' => $draft->channelContractRevision,
                'state' => ProviderConfigurationState::Draft->value,
                'version' => 1,
                'details' => $this->object($details),
                'actor_reference' => $actor->value,
                'reason' => $reason,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $id;
        }, 3);
    }

    /** Edit the typed details of a Draft without changing its semantic identity or relationships. */
    /** @param array<string,mixed> $details */
    public function editDraft(
        CanonicalIdentifier $configuration,
        int $expectedVersion,
        array $details,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use ($configuration, $expectedVersion, $details, $actor, $reason): int {
            $this->requireReason($reason);
            $this->assertSafeDetails($details);
            SecurityChangeFence::acquire();
            /** @var object{id:string,configuration_type:string,owner_kind:string,owner_id:string,context_kind:string,context_id:string,semantic_key:string,channel:?string,purpose:?string,provider_definition_id:?string,connection_id:?string,sender_identity_id:?string,external_registration_id:?string,channel_contract_version_id:?string,channel_contract_revision:?int,state:string,version:int,details:mixed,actor_reference:string,reason:string} $row */
            $row = DB::table('communication_provider_configurations')->where('id', $configuration->value)->lockForUpdate()->first()
                ?? throw new InvalidArgumentException('Provider configuration is unavailable.');
            if ($row->state !== ProviderConfigurationState::Draft->value || $row->version !== $expectedVersion) {
                throw new InvalidArgumentException('Provider configuration Draft is unavailable or stale.');
            }
            $details = $this->detailsForEdit($row->configuration_type, $details);
            if ($row->configuration_type === ProviderConfigurationKind::Route->value) {
                $this->assertStoredRouteContractIsCurrent($row);
            }
            $next = $expectedVersion + 1;
            $after = $this->rowSnapshot($row, $next, $details);
            $before = $this->rowSnapshot($row, $row->version, $this->decodeObject($row->details));
            $this->authority->verify('provider_configuration.configure_draft', $actor, $before, $after, $reason);
            $this->appendHistory($row->id, $next, 'draft_edited', ProviderConfigurationState::Draft->value,
                ProviderConfigurationState::Draft->value, $actor, $reason, $after);
            DB::table('communication_provider_configurations')->where('id', $row->id)->update([
                'version' => $next,
                'details' => $this->object($details),
                'actor_reference' => $actor->value,
                'reason' => $reason,
                'updated_at' => now(),
            ]);

            return $next;
        }, 3);
    }

    /** Apply one CPR.R008 state transition without changing its independent identity or configuration. */
    public function transition(
        CanonicalIdentifier $configuration,
        int $expectedVersion,
        ProviderConfigurationState $destination,
        CanonicalIdentifier $actor,
        string $reason,
        ?CanonicalIdentifier $qualification = null,
    ): int {
        return DB::transaction(function () use ($configuration, $expectedVersion, $destination, $actor, $reason, $qualification): int {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();

            /** @var object{id:string,configuration_type:string,connection_id:?string,sender_identity_id:?string,external_registration_id:?string,channel_contract_version_id:?string}|null $observed */
            $observed = DB::table('communication_provider_configurations')->where('id', $configuration->value)->first([
                'id', 'configuration_type', 'connection_id', 'sender_identity_id', 'external_registration_id',
                'channel_contract_version_id',
            ]);
            if ($observed === null) {
                throw new InvalidArgumentException('Provider configuration is unavailable.');
            }
            $this->acquireAffectedChannelFences($observed);

            /** @var object{id:string,configuration_type:string,owner_kind:string,owner_id:string,context_kind:string,context_id:string,semantic_key:string,channel:?string,purpose:?string,provider_definition_id:?string,connection_id:?string,sender_identity_id:?string,external_registration_id:?string,channel_contract_version_id:?string,channel_contract_revision:int|string|null,state:string,version:int|string,details:mixed} $row */
            $row = DB::table('communication_provider_configurations')->where('id', $configuration->value)->lockForUpdate()->first()
                ?? throw new InvalidArgumentException('Provider configuration is unavailable.');
            $current = ProviderConfigurationState::tryFrom($row->state);
            if ((int) $row->version !== $expectedVersion || $current === null || ! $current->allowsTransitionTo($destination)) {
                throw new InvalidArgumentException('Provider configuration is unavailable, stale, or not eligible for this transition.');
            }
            if ($destination === ProviderConfigurationState::Active) {
                $this->assertActivationReadiness($row, $qualification);
            } elseif ($qualification !== null) {
                throw new InvalidArgumentException('Unexpected provider configuration qualification evidence.');
            }

            [$operation, $action] = match ([$current, $destination]) {
                [ProviderConfigurationState::Draft, ProviderConfigurationState::Active],
                [ProviderConfigurationState::Inactive, ProviderConfigurationState::Active] => ['provider_configuration.activate', 'activated'],
                [ProviderConfigurationState::Active, ProviderConfigurationState::Inactive] => ['provider_configuration.deactivate', 'deactivated'],
                [ProviderConfigurationState::Draft, ProviderConfigurationState::Archived],
                [ProviderConfigurationState::Active, ProviderConfigurationState::Archived],
                [ProviderConfigurationState::Inactive, ProviderConfigurationState::Archived] => ['provider_configuration.archive', 'archived'],
                default => throw new InvalidArgumentException('Provider configuration transition is unavailable.'),
            };

            $details = $this->decodeObject($row->details);
            $before = $this->rowSnapshot($row, (int) $row->version, $details);
            $next = $expectedVersion + 1;
            $after = [...$before, 'state' => $destination->value, 'version' => $next];
            if ($destination === ProviderConfigurationState::Active && $qualification !== null) {
                $this->authority->verify($operation, $actor, $before,
                    [...$after, 'qualification_reference' => $qualification->value], $reason);
            } else {
                $this->authority->verify($operation, $actor, $before, $after, $reason);
            }
            $this->appendHistory($row->id, $next, $action, $current->value, $destination->value,
                $actor, $reason, $after);
            DB::table('communication_provider_configurations')->where('id', $row->id)->update([
                'state' => $destination->value,
                'version' => $next,
                'actor_reference' => $actor->value,
                'reason' => $reason,
                'updated_at' => now(),
            ]);

            return $next;
        }, 3);
    }

    /** Persist one actual provider-bound qualification observation for an exact configuration version. */
    public function qualify(
        CanonicalIdentifier $configuration,
        int $expectedVersion,
        ProviderChannel $channel,
        string $externalEnvironment,
        string $purpose,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        return DB::transaction(function () use ($configuration, $expectedVersion, $channel, $externalEnvironment, $purpose, $actor, $reason): CanonicalIdentifier {
            $this->requireReason($reason);
            if ($expectedVersion < 1 || preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $externalEnvironment) !== 1
                || preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $purpose) !== 1) {
                throw new InvalidArgumentException('Provider configuration qualification is unavailable.');
            }
            SecurityChangeFence::acquire();
            /** @var object{id:string,configuration_type:string,connection_id:?string,provider_definition_id:?string,channel:?string,purpose:?string}|null $observed */
            $observed = DB::table('communication_provider_configurations')->where('id', $configuration->value)
                ->first(['id', 'configuration_type', 'connection_id', 'provider_definition_id', 'channel', 'purpose']);
            if ($observed === null) {
                throw new InvalidArgumentException('Provider configuration qualification is unavailable.');
            }
            $kind = ProviderConfigurationKind::tryFrom($observed->configuration_type);
            if ($kind === null || $kind === ProviderConfigurationKind::ProviderDefinition
                || ($kind !== ProviderConfigurationKind::ProviderConnection
                    && ($observed->channel !== $channel->value || $observed->purpose !== $purpose))) {
                throw new InvalidArgumentException('Provider configuration qualification context is unavailable.');
            }
            $this->acquireQualificationChannelFence($configuration, $channel);
            /** @var object{id:string,configuration_type:string,owner_kind:string,owner_id:string,context_kind:string,context_id:string,semantic_key:string,connection_id:?string,provider_definition_id:?string,sender_identity_id:?string,external_registration_id:?string,channel_contract_version_id:?string,channel_contract_revision:int|string|null,state:string,version:int|string,channel:?string,purpose:?string,details:mixed}|null $row */
            $row = DB::table('communication_provider_configurations')->where('id', $configuration->value)->lockForUpdate()->first([
                'id', 'configuration_type', 'owner_kind', 'owner_id', 'context_kind', 'context_id', 'semantic_key',
                'connection_id', 'provider_definition_id', 'sender_identity_id', 'external_registration_id',
                'channel_contract_version_id', 'channel_contract_revision', 'state', 'version', 'channel', 'purpose', 'details',
            ]);
            if ($row === null || (int) $row->version !== $expectedVersion
                || $row->state === ProviderConfigurationState::Archived->value) {
                throw new InvalidArgumentException('Provider configuration qualification is stale or unavailable.');
            }
            $adapter = $this->adapterForConfiguration($row, $channel);
            $probe = $this->adapters->providerConfigurationQualificationProbe($adapter->identity, $adapter->version);
            $request = new ProviderConfigurationQualificationRequest(
                $configuration,
                $expectedVersion,
                $kind,
                $channel,
                $externalEnvironment,
                $purpose,
                $adapter->identity,
                $adapter->version,
                $this->emailConnectionForQualification($row, $adapter),
            );
            if ($kind === ProviderConfigurationKind::Route) {
                $this->assertCurrentRouteChannelQualification($row, $channel, $externalEnvironment, $purpose);
            }
            $before = $this->rowSnapshot($row, (int) $row->version, $this->decodeObject($row->details));
            $this->authority->verify('provider_configuration.qualify', $actor, $before, [
                ...$before,
                'qualification' => [
                    'channel' => $channel->value,
                    'purpose' => $purpose,
                    'external_environment' => $externalEnvironment,
                    'adapter_identity' => $adapter->identity,
                    'adapter_version' => $adapter->version,
                ],
            ], $reason);

            // External probes are never retried by the transaction manager.
            $observation = $probe->inspect($request);
            if ($observation->checkedAt->isAfter(CarbonImmutable::now())
                || ($observation->result === ChannelQualificationResult::Qualified
                    && $observation->providerRightsReference === null)) {
                throw new InvalidArgumentException('Provider configuration qualification observation is unavailable.');
            }
            $evidence = CanonicalIdentifier::generate();
            DB::table('communication_provider_configuration_qualification_evidence')->insert([
                'id' => $evidence->value,
                'configuration_id' => $configuration->value,
                'configuration_version' => $expectedVersion,
                'channel' => $channel->value,
                'external_environment' => $externalEnvironment,
                'adapter_identity' => $adapter->identity,
                'adapter_version' => $adapter->version,
                'purpose' => $purpose,
                'method' => $observation->method,
                'actual_result' => $observation->result->value,
                'checked_at' => $observation->checkedAt,
                'recheck_at' => $observation->recheckAt,
                'provider_rights_reference' => $observation->providerRightsReference,
                'evidence_reference' => $observation->evidenceReference,
                'actor_reference' => $actor->value,
                'reason' => $reason,
                'recorded_at' => now(),
            ]);

            return $evidence;
        }, 1);
    }

    /** @param object{id:string,configuration_type:string,provider_definition_id:?string,connection_id:?string,sender_identity_id:?string,external_registration_id:?string,channel_contract_version_id:?string,channel_contract_revision:int|string|null,version:int|string,channel:?string,purpose:?string,details:mixed} $row */
    private function assertActivationReadiness(object $row, ?CanonicalIdentifier $qualification): void
    {
        $kind = ProviderConfigurationKind::tryFrom($row->configuration_type)
            ?? throw new InvalidArgumentException('Provider configuration activation is unavailable.');
        if ($kind === ProviderConfigurationKind::ProviderDefinition) {
            $details = $this->decodeObject($row->details);
            $identity = $details['identity'] ?? null;
            $version = $details['version'] ?? null;
            if (! is_string($identity) || ! is_int($version) || $qualification !== null) {
                throw new InvalidArgumentException('Provider Definition activation requires its registered adapter.');
            }
            $this->adapters->get($identity, $version);

            return;
        }
        if ($qualification === null) {
            throw new InvalidArgumentException('Provider configuration activation requires current qualification evidence.');
        }
        (new ProviderConfigurationQualificationEvidenceResolver($this->adapters))->requireCurrent($qualification,
            CanonicalIdentifier::fromString($row->id));

        $parent = $kind === ProviderConfigurationKind::ProviderConnection
            ? $row->provider_definition_id
            : $row->connection_id;
        $expectedType = $kind === ProviderConfigurationKind::ProviderConnection
            ? ProviderConfigurationKind::ProviderDefinition
            : ProviderConfigurationKind::ProviderConnection;
        if (! is_string($parent) || DB::table('communication_provider_configurations')->where('id', $parent)
            ->where('configuration_type', $expectedType->value)->where('state', ProviderConfigurationState::Active->value)
            ->exists() === false) {
            throw new InvalidArgumentException('Provider configuration dependency is not Active.');
        }
        if ($kind === ProviderConfigurationKind::ExternalRegistration && $row->sender_identity_id !== null
            && DB::table('communication_provider_configurations')->where('id', $row->sender_identity_id)
                ->where('configuration_type', ProviderConfigurationKind::SenderIdentity->value)
                ->where('state', ProviderConfigurationState::Active->value)->exists() === false) {
            throw new InvalidArgumentException('Provider configuration dependency is not Active.');
        }
        if ($kind === ProviderConfigurationKind::Route) {
            $channel = ProviderChannel::tryFrom((string) $row->channel)
                ?? throw new InvalidArgumentException('Provider Route channel is unavailable.');
            $adapter = $this->adapterForConfiguration($row, $channel);
            $registrationRequired = ! $adapter->externalRegistrationIsNotApplicable($channel, (string) $row->purpose);
            $sender = DB::table('communication_provider_configurations')->where('id', $row->sender_identity_id ?? null)
                ->where('configuration_type', ProviderConfigurationKind::SenderIdentity->value)
                ->where('state', ProviderConfigurationState::Active->value)->exists();
            $registration = $row->external_registration_id !== null && DB::table('communication_provider_configurations')
                ->where('id', $row->external_registration_id)->where('configuration_type', ProviderConfigurationKind::ExternalRegistration->value)
                ->where('state', ProviderConfigurationState::Active->value)->exists();
            /** @var object{catalogue_id:string,revision:int|string,state:string}|null $contract */
            $contract = DB::table('communication_channel_contract_versions')->where('id', $row->channel_contract_version_id)
                ->sharedLock()->first(['catalogue_id', 'revision', 'state']);
            /** @var object{catalogue_id:string,contract_version_id:string,contract_revision:int|string,generation:int|string,qualification_evidence_id:?string,qualification_environment:?string,qualification_purpose:?string}|null $selection */
            $selection = $contract === null ? null : DB::table('communication_channel_effective_contracts')
                ->where('catalogue_id', $contract->catalogue_id)->sharedLock()->first();
            $catalogueActive = $contract !== null && DB::table('communication_channel_catalogues')->where('id', $contract->catalogue_id)
                ->where('state', ChannelCatalogueState::Active->value)->exists();
            if (! $sender || ($registrationRequired && ! $registration)
                || ($row->external_registration_id !== null && ! $registration) || $contract === null
                || (int) $contract->revision !== (int) $row->channel_contract_revision
                || $contract->state !== ChannelContractVersionState::Published->value || ! $catalogueActive
                || $selection === null || $selection->contract_version_id !== $row->channel_contract_version_id
                || (int) $selection->contract_revision !== (int) $row->channel_contract_revision) {
                throw new InvalidArgumentException('Provider Route dependencies are not Active.');
            }
            /** @var object{channel:string,purpose:string,external_environment:string}|null $evidence */
            $evidence = DB::table('communication_provider_configuration_qualification_evidence')->where('id', $qualification->value)
                ->first(['channel', 'purpose', 'external_environment']);
            if ($evidence === null) {
                throw new InvalidArgumentException('Provider Route qualification is unavailable.');
            }
            $this->assertCurrentRouteChannelQualification($row, ProviderChannel::from($evidence->channel),
                $evidence->external_environment, $evidence->purpose);
        }
    }

    /** @param object{id:string,channel_contract_version_id:?string,channel_contract_revision:int|string|null,channel:?string,purpose:?string} $row */
    private function assertCurrentRouteChannelQualification(
        object $row,
        ProviderChannel $channel,
        string $externalEnvironment,
        string $purpose,
    ): void {
        /** @var object{id:string,catalogue_id:string,revision:int|string,state:string}|null $contract */
        $contract = DB::table('communication_channel_contract_versions')->where('id', $row->channel_contract_version_id)
            ->sharedLock()->first(['id', 'catalogue_id', 'revision', 'state']);
        if ($contract === null || $contract->state !== ChannelContractVersionState::Published->value
            || (int) $contract->revision !== (int) $row->channel_contract_revision) {
            throw new InvalidArgumentException('Provider Route channel contract is stale.');
        }
        /** @var object{channel:string,state:string}|null $catalogue */
        $catalogue = DB::table('communication_channel_catalogues')->where('id', $contract->catalogue_id)
            ->sharedLock()->first(['channel', 'state']);
        /** @var object{contract_version_id:string,contract_revision:int|string,generation:int|string,qualification_evidence_id:?string,qualification_environment:?string,qualification_purpose:?string}|null $selection */
        $selection = DB::table('communication_channel_effective_contracts')->where('catalogue_id', $contract->catalogue_id)
            ->sharedLock()->first();
        if ($catalogue === null || $catalogue->channel !== $channel->value
            || $catalogue->state !== ChannelCatalogueState::Active->value || $selection === null
            || $selection->contract_version_id !== $contract->id
            || (int) $selection->contract_revision !== (int) $contract->revision
            || ! is_string($selection->qualification_evidence_id)
            || $selection->qualification_environment !== $externalEnvironment
            || $selection->qualification_purpose !== $purpose) {
            throw new InvalidArgumentException('Provider Route channel selection is not current and Active.');
        }
        (new ChannelQualificationEvidenceResolver($this->adapters))->requireCurrent(
            CanonicalIdentifier::fromString($selection->qualification_evidence_id), CanonicalIdentifier::fromString($contract->catalogue_id),
            CanonicalIdentifier::fromString($contract->id), (int) $contract->revision, (int) $selection->generation,
            $channel, $externalEnvironment, $purpose,
        );
    }

    /** @param object{configuration_type:string,provider_definition_id:?string,connection_id:?string} $row */
    private function adapterForConfiguration(object $row, ProviderChannel $channel): ProviderAdapterDefinition
    {
        $kind = ProviderConfigurationKind::tryFrom($row->configuration_type)
            ?? throw new InvalidArgumentException('Provider configuration qualification is unavailable.');
        $connectionId = $kind === ProviderConfigurationKind::ProviderConnection
            ? null
            : $row->connection_id;
        $definitionId = $kind === ProviderConfigurationKind::ProviderConnection
            ? $row->provider_definition_id
            : (is_string($connectionId)
                ? DB::table('communication_provider_configurations')->where('id', $connectionId)
                    ->where('configuration_type', ProviderConfigurationKind::ProviderConnection->value)->value('provider_definition_id')
                : null);
        if (! is_string($definitionId)) {
            throw new InvalidArgumentException('Provider configuration adapter is unavailable.');
        }
        $stored = DB::table('communication_provider_configurations')->where('id', $definitionId)
            ->where('configuration_type', ProviderConfigurationKind::ProviderDefinition->value)->value('details');
        $details = $this->decodeObject($stored);
        $identity = $details['identity'] ?? null;
        $version = $details['version'] ?? null;
        if (! is_string($identity) || ! is_int($version)) {
            throw new InvalidArgumentException('Provider configuration adapter is unavailable.');
        }

        return $this->adapters->requireCapability($identity, $version, $channel, ProviderAdapterCapability::Dispatch);
    }

    /** @param object{id:string,configuration_type:string,connection_id:?string,version:int|string} $row */
    private function emailConnectionForQualification(object $row, ProviderAdapterDefinition $adapter): ?ProviderEmailConnection
    {
        if (! $adapter->supports(ProviderChannel::Email, ProviderAdapterCapability::Dispatch)) {
            return null;
        }
        $kind = ProviderConfigurationKind::from($row->configuration_type);
        $connectionId = $kind === ProviderConfigurationKind::ProviderConnection ? $row->id : $row->connection_id;
        if (! is_string($connectionId)) {
            return null;
        }
        /** @var object{id:string,version:int|string,details:mixed,provider_definition_id:?string}|null $connection */
        $connection = DB::table('communication_provider_configurations')->where('id', $connectionId)
            ->where('configuration_type', ProviderConfigurationKind::ProviderConnection->value)
            ->sharedLock()->first(['id', 'version', 'details', 'provider_definition_id']);
        if ($connection === null || ! is_string($connection->provider_definition_id)) {
            return null;
        }
        $details = $this->decodeObject($connection->details);
        $reference = $details['credential_reference'] ?? null;
        $generation = $details['credential_generation'] ?? null;
        if (! is_string($reference) || ! is_int($generation)) {
            return null;
        }

        $settings = match ($adapter->identity) {
            MailjetEmailProviderAdapter::IDENTITY => new MailjetEmailConnectionSettings,
            default => null,
        };
        if ($settings === null) {
            return null;
        }

        return new ProviderEmailConnection($adapter->identity, $adapter->version, $connection->id,
            (int) $connection->version, $reference, $generation, $settings);
    }

    private function acquireQualificationChannelFence(CanonicalIdentifier $configuration, ProviderChannel $channel): void
    {
        /** @var string|null $catalogue */
        $catalogue = DB::table('communication_channel_catalogues')->where('channel', $channel->value)->value('id');
        /** @var object{id:string,configuration_type:string,connection_id:?string,sender_identity_id:?string,external_registration_id:?string,channel_contract_version_id:?string}|null $configurationRow */
        $configurationRow = DB::table('communication_provider_configurations')->where('id', $configuration->value)
            ->first(['id', 'configuration_type', 'connection_id', 'sender_identity_id', 'external_registration_id', 'channel_contract_version_id']);
        if ($configurationRow === null) {
            throw new InvalidArgumentException('Provider configuration channel is unavailable.');
        }
        $catalogues = $this->affectedChannelCatalogueIds($configurationRow);
        if (is_string($catalogue)) {
            $catalogues[] = $catalogue;
        } elseif ($configurationRow->configuration_type === ProviderConfigurationKind::Route->value) {
            throw new InvalidArgumentException('Provider Route channel catalogue is unavailable.');
        }
        $catalogues = array_values(array_unique($catalogues));
        sort($catalogues, SORT_STRING);
        foreach ($catalogues as $affectedCatalogue) {
            ChannelDispatchAdmissionFence::acquire(CanonicalIdentifier::fromString($affectedCatalogue));
        }
    }

    /** @return array<string,mixed> */
    private function details(ProviderConfigurationDraft $draft): array
    {
        if ($draft->kind !== ProviderConfigurationKind::ProviderDefinition) {
            return $draft->details;
        }
        $identity = $draft->details['adapter_identity'] ?? null;
        $version = $draft->details['adapter_version'] ?? null;
        if (! is_string($identity) || ! is_int($version)) {
            throw new InvalidArgumentException('Registered Provider Definition is unavailable.');
        }
        $adapter = $this->adapters->get($identity, $version);
        if ($draft->semanticKey !== $adapter->identity.'@'.$adapter->version) {
            throw new InvalidArgumentException('Provider definition identity does not match its registered adapter.');
        }

        return $adapter->snapshot();
    }

    private function assertRegisteredAdapter(ProviderConfigurationDraft $draft): ?ProviderAdapterDefinition
    {
        if ($draft->kind === ProviderConfigurationKind::ProviderDefinition) {
            return null;
        }
        $definitionId = $draft->providerDefinition?->value;
        if ($definitionId === null && $draft->connection !== null) {
            $definitionId = DB::table('communication_provider_configurations')
                ->where('id', $draft->connection->value)
                ->where('configuration_type', ProviderConfigurationKind::ProviderConnection->value)
                ->value('provider_definition_id');
            if (! is_string($definitionId)) {
                throw new InvalidArgumentException('Provider connection is unavailable.');
            }
        }
        if ($definitionId === null) {
            throw new InvalidArgumentException('Registered Provider Definition is required.');
        }
        $stored = DB::table('communication_provider_configurations')
            ->where('id', $definitionId)
            ->where('configuration_type', ProviderConfigurationKind::ProviderDefinition->value)
            ->value('details');
        $registered = $this->decodeObject($stored);
        $identity = $registered['identity'] ?? null;
        $version = $registered['version'] ?? null;
        if (! is_string($identity) || ! is_int($version)) {
            throw new InvalidArgumentException('Registered Provider Definition is unavailable.');
        }
        $adapter = $this->adapters->get($identity, $version);
        if ($draft->channel !== null) {
            $this->adapters->requireCapability($identity, $version, $draft->channel, ProviderAdapterCapability::Dispatch);
        }

        return $adapter;
    }

    private function assertCompatibleChannelContract(ProviderConfigurationDraft $draft, ?ProviderAdapterDefinition $adapter): void
    {
        if ($adapter === null || $draft->channel === null || $draft->channelContractVersion === null
            || $draft->channelContractRevision === null) {
            throw new InvalidArgumentException('Exact registered channel contract is required for a provider Route.');
        }
        $this->assertCurrentCompatibleChannelContract($draft->channel, $draft->channelContractVersion,
            $draft->channelContractRevision, $adapter);
    }

    /** @param object{connection_id:?string,channel:?string,channel_contract_version_id:?string,channel_contract_revision:int|string|null} $row */
    private function assertStoredRouteContractIsCurrent(object $row): void
    {
        if (! is_string($row->connection_id) || ! is_string($row->channel)
            || ! is_string($row->channel_contract_version_id) || ! is_numeric($row->channel_contract_revision)) {
            throw new InvalidArgumentException('Provider Route contract reference is unavailable.');
        }
        $definitionDetails = DB::table('communication_provider_configurations as connection')
            ->join('communication_provider_configurations as definition', 'definition.id', '=', 'connection.provider_definition_id')
            ->where('connection.id', $row->connection_id)
            ->where('connection.configuration_type', ProviderConfigurationKind::ProviderConnection->value)
            ->where('definition.configuration_type', ProviderConfigurationKind::ProviderDefinition->value)
            ->value('definition.details');
        $definition = $this->decodeObject($definitionDetails);
        $identity = $definition['identity'] ?? null;
        $version = $definition['version'] ?? null;
        if (! is_string($identity) || ! is_int($version)) {
            throw new InvalidArgumentException('Registered Provider Definition is unavailable.');
        }
        $adapter = $this->adapters->get($identity, $version);
        $channel = ProviderChannel::tryFrom($row->channel)
            ?? throw new InvalidArgumentException('Provider Route channel is unavailable.');
        $this->adapters->requireCapability($identity, $version, $channel, ProviderAdapterCapability::Dispatch);
        $this->assertCurrentCompatibleChannelContract($channel,
            CanonicalIdentifier::fromString($row->channel_contract_version_id), (int) $row->channel_contract_revision, $adapter);
    }

    private function assertCurrentCompatibleChannelContract(
        ProviderChannel $channel,
        CanonicalIdentifier $channelContractVersion,
        int $channelContractRevision,
        ProviderAdapterDefinition $adapter,
    ): void {
        /** @var object{version_state:string,current_revision:int|string,contract_snapshot:string,catalogue_state:string,channel:string}|null $row */
        $row = DB::table('communication_channel_contract_versions as versions')
            ->join('communication_channel_catalogues as catalogues', 'catalogues.id', '=', 'versions.catalogue_id')
            ->join('communication_channel_contract_history as history', function (JoinClause $join) use ($channelContractRevision): void {
                $join->on('history.contract_version_id', '=', 'versions.id')
                    ->where('history.revision', '=', $channelContractRevision);
            })
            ->where('versions.id', $channelContractVersion->value)
            ->sharedLock()
            ->first([
                'versions.state as version_state', 'versions.revision as current_revision',
                'history.snapshot as contract_snapshot', 'catalogues.state as catalogue_state',
                'catalogues.channel as channel',
            ]);
        $catalogueState = $row === null ? null : ChannelCatalogueState::tryFrom((string) $row->catalogue_state);
        $versionState = $row === null ? null : ChannelContractVersionState::tryFrom((string) $row->version_state);
        if ($row === null || (int) $row->current_revision !== $channelContractRevision
            || $row->channel !== $channel->value || $catalogueState === null
            || $catalogueState === ChannelCatalogueState::Archived || $versionState === null
            || ! $versionState->allowsValidation()) {
            throw new InvalidArgumentException('Provider Route channel contract is unavailable.');
        }
        $snapshot = $this->decodeObject($row->contract_snapshot);
        $contractDetails = $snapshot['contract'] ?? null;
        if (! is_array($contractDetails)) {
            throw new InvalidArgumentException('Provider Route channel contract history is unavailable.');
        }
        /** @var array<string,mixed> $contractDetails */
        $contract = ChannelContractDefinition::fromArray($channel, $contractDetails, $this->adapters);
        if ($contract->adapterIdentity !== $adapter->identity || $contract->adapterVersion !== $adapter->version
            || ! in_array(ProviderAdapterCapability::Dispatch, $contract->capabilities, true)) {
            throw new InvalidArgumentException('Provider Route channel contract does not match its registered adapter.');
        }
    }

    /** @param array<string,mixed> $details
     * @return array<string,mixed>
     */
    private function detailsForEdit(string $kind, array $details): array
    {
        $this->assertSafeDetails($details);
        if ($kind === ProviderConfigurationKind::ProviderDefinition->value) {
            throw new InvalidArgumentException('Registered provider adapter definitions are immutable.');
        }
        if (in_array($kind, [ProviderConfigurationKind::ProviderConnection->value,
            ProviderConfigurationKind::SenderIdentity->value, ProviderConfigurationKind::ExternalRegistration->value], true)) {
            throw new InvalidArgumentException('Changing provider configuration identity requires a distinct record.');
        }
        $keys = array_keys($details);
        sort($keys);
        if ($kind === ProviderConfigurationKind::Route->value
            && ($keys !== ['priority'] || ! is_int($details['priority'] ?? null) || $details['priority'] < 1)) {
            throw new InvalidArgumentException('Invalid provider route Draft details.');
        }

        return $details;
    }

    /** @param array<string,mixed> $details */
    private function assertSafeDetails(array $details): void
    {
        ProviderConfigurationDraft::validateSafeDetails($details);
    }

    /**
     * @param  array<string,mixed>  $details
     * @return array<string,mixed>
     */
    private function snapshot(string $id, ProviderConfigurationDraft $draft, int $version, string $state, array $details): array
    {
        return [
            'id' => $id,
            'configuration_type' => $draft->kind->value,
            'owner_kind' => $draft->owner->type,
            'owner_id' => $draft->owner->id->value,
            'context_kind' => $draft->context->type,
            'context_id' => $draft->context->id->value,
            'semantic_key' => $draft->semanticKey,
            'channel' => $draft->channel?->value,
            'purpose' => $draft->purpose,
            'provider_definition_id' => $draft->providerDefinition?->value,
            'connection_id' => $draft->connection?->value,
            'sender_identity_id' => $draft->senderIdentity?->value,
            'external_registration_id' => $draft->externalRegistration?->value,
            'channel_contract_version_id' => $draft->channelContractVersion?->value,
            'channel_contract_revision' => $draft->channelContractRevision,
            'state' => $state,
            'version' => $version,
            'details' => $details,
        ];
    }

    /**
     * @param object{
     *     id:string,
     *     configuration_type:string,
     *     owner_kind:string,
     *     owner_id:string,
     *     context_kind:string,
     *     context_id:string,
     *     semantic_key:string,
     *     channel:?string,
     *     purpose:?string,
     *     provider_definition_id:?string,
     *     connection_id:?string,
     *     sender_identity_id:?string,
     *     external_registration_id:?string,
     *     channel_contract_version_id:?string,
     *     channel_contract_revision:int|string|null,
     *     state:string
     * } $row
     * @param  array<string,mixed>  $details
     * @return array<string,mixed>
     */
    private function rowSnapshot(object $row, int $version, array $details): array
    {
        return [
            'id' => (string) $row->id,
            'configuration_type' => (string) $row->configuration_type,
            'owner_kind' => (string) $row->owner_kind,
            'owner_id' => (string) $row->owner_id,
            'context_kind' => (string) $row->context_kind,
            'context_id' => (string) $row->context_id,
            'semantic_key' => (string) $row->semantic_key,
            'channel' => $row->channel === null ? null : (string) $row->channel,
            'purpose' => $row->purpose === null ? null : (string) $row->purpose,
            'provider_definition_id' => $row->provider_definition_id === null ? null : (string) $row->provider_definition_id,
            'connection_id' => $row->connection_id === null ? null : (string) $row->connection_id,
            'sender_identity_id' => $row->sender_identity_id === null ? null : (string) $row->sender_identity_id,
            'external_registration_id' => $row->external_registration_id === null ? null : (string) $row->external_registration_id,
            'channel_contract_version_id' => $row->channel_contract_version_id === null ? null : (string) $row->channel_contract_version_id,
            'channel_contract_revision' => $row->channel_contract_revision === null ? null : (int) $row->channel_contract_revision,
            'state' => (string) $row->state,
            'version' => $version,
            'details' => $details,
        ];
    }

    /** @param array<string,mixed> $snapshot */
    private function appendHistory(
        string $id,
        int $version,
        string $action,
        ?string $fromState,
        string $toState,
        CanonicalIdentifier $actor,
        string $reason,
        array $snapshot,
    ): void {
        DB::table('communication_provider_configuration_history')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'configuration_id' => $id,
            'version' => $version,
            'action' => $action,
            'from_state' => $fromState,
            'to_state' => $toState,
            'actor_reference' => $actor->value,
            'reason' => $reason,
            'snapshot' => $this->object($snapshot),
            'recorded_at' => now(),
        ]);
    }

    /**
     * Acquire every affected channel admission fence before locking a provider configuration row.
     *
     * @param  object{
     *     id:string,
     *     configuration_type:string,
     *     connection_id:?string,
     *     sender_identity_id:?string,
     *     external_registration_id:?string,
     *     channel_contract_version_id:?string
     * }  $configuration
     */
    private function acquireAffectedChannelFences(object $configuration): void
    {
        foreach ($this->affectedChannelCatalogueIds($configuration) as $catalogue) {
            ChannelDispatchAdmissionFence::acquire(CanonicalIdentifier::fromString($catalogue));
        }
    }

    /**
     * @param object{
     *     id:string,
     *     configuration_type:string,
     *     connection_id:?string,
     *     sender_identity_id:?string,
     *     external_registration_id:?string,
     *     channel_contract_version_id:?string
     * } $configuration
     * @return list<string>
     */
    private function affectedChannelCatalogueIds(object $configuration): array
    {
        $type = ProviderConfigurationKind::tryFrom((string) $configuration->configuration_type)
            ?? throw new InvalidArgumentException('Provider configuration is unavailable.');
        $routes = DB::table('communication_provider_configurations as route')
            ->join('communication_channel_contract_versions as contract',
                'contract.id', '=', 'route.channel_contract_version_id')
            ->where('route.configuration_type', ProviderConfigurationKind::Route->value);

        match ($type) {
            ProviderConfigurationKind::ProviderDefinition => $routes
                ->join('communication_provider_configurations as connection', 'connection.id', '=', 'route.connection_id')
                ->where('connection.provider_definition_id', $configuration->id),
            ProviderConfigurationKind::ProviderConnection => $routes->where('route.connection_id', $configuration->id),
            ProviderConfigurationKind::SenderIdentity => $routes->where('route.sender_identity_id', $configuration->id),
            ProviderConfigurationKind::ExternalRegistration => $routes->where('route.external_registration_id', $configuration->id),
            ProviderConfigurationKind::Route => $routes->where('route.id', $configuration->id),
        };

        /** @var list<string> $catalogues */
        $catalogues = $routes->distinct()->orderBy('contract.catalogue_id')->pluck('contract.catalogue_id')->all();

        return $catalogues;
    }

    /** @param array<string,mixed> $value */
    private function object(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Invalid provider configuration metadata.', previous: $exception);
        }
    }

    /** @return array<string,mixed> */
    private function decodeObject(mixed $value): array
    {
        if (! is_string($value)) {
            throw new InvalidArgumentException('Provider configuration record is corrupt.');
        }
        try {
            $object = json_decode($value, false, 512, JSON_THROW_ON_ERROR);
            $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Provider configuration record is corrupt.', previous: $exception);
        }
        if (! is_object($object) || ! is_array($decoded)) {
            throw new InvalidArgumentException('Provider configuration record is corrupt.');
        }

        $result = [];
        foreach ($decoded as $key => $entry) {
            $result[(string) $key] = $entry;
        }

        return $result;
    }

    private function requireReason(string $reason): void
    {
        if (trim($reason) === '' || $reason !== trim($reason) || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Provider configuration reason is required.');
        }
    }
}
