<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Resolves provider-qualified Recovery Notice route candidates without granting dispatch authority. */
final class RecoveryNoticeRouteAdmissionResolver
{
    public function __construct(
        private readonly ProviderAdapterRegistry $adapters,
    ) {}

    /** @return list<ProviderRouteSelectionCandidate> */
    public function resolve(RecoveryNoticeSystemPrincipal $principal): array
    {
        if ($principal->event !== RecoveryNoticePurposeContract::SOURCE_EVENT
            || $principal->purpose !== RecoveryNoticePurposeContract::PURPOSE
            || $principal->policyVersion !== RecoveryNoticePurposeContract::VERSION) {
            throw new InvalidArgumentException('Recovery notice route is unavailable.');
        }

        $contextKind = self::configurationContextKind($principal->contextKind);

        /** @var Collection<int,object{id:string,configuration_type:string,owner_kind:string,owner_id:string,context_kind:string,context_id:string,channel:string,purpose:string,connection_id:?string,sender_identity_id:?string,external_registration_id:?string,channel_contract_version_id:?string,channel_contract_revision:int|string|null,state:string,version:int|string,details:mixed}> $routes */
        $routes = DB::table('communication_provider_configurations')
            ->where('configuration_type', ProviderConfigurationKind::Route->value)
            ->where('state', ProviderConfigurationState::Active->value)
            ->where('channel', ProviderChannel::Email->value)
            ->where('purpose', RecoveryNoticePurposeContract::PURPOSE)
            ->where('context_kind', $contextKind)
            ->where('context_id', $principal->contextId->value)
            ->orderBy('id')
            ->get([
                'id', 'configuration_type', 'owner_kind', 'owner_id', 'context_kind', 'context_id',
                'channel', 'purpose', 'connection_id', 'sender_identity_id', 'external_registration_id',
                'channel_contract_version_id', 'channel_contract_revision', 'state', 'version', 'details',
            ]);

        $candidates = [];
        foreach ($routes as $route) {
            try {
                $candidates[] = $this->admit($route, $principal);
            } catch (InvalidArgumentException) {
                // A stale, unqualified or malformed route is ineligible; it is never partially admitted.
            }
        }

        return $candidates;
    }

    public static function configurationContextKind(string $accountContextKind): string
    {
        return match ($accountContextKind) {
            'main' => 'main',
            'provider' => 'provider',
            'customer' => 'organization',
            default => throw new InvalidArgumentException('Recovery notice route is unavailable.'),
        };
    }

    /** @param object{id:string,configuration_type:string,owner_kind:string,owner_id:string,context_kind:string,context_id:string,channel:string,purpose:string,connection_id:?string,sender_identity_id:?string,external_registration_id:?string,channel_contract_version_id:?string,channel_contract_revision:int|string|null,state:string,version:int|string,details:mixed} $route */
    private function admit(object $route, RecoveryNoticeSystemPrincipal $principal): ProviderRouteSelectionCandidate
    {
        if ($route->configuration_type !== ProviderConfigurationKind::Route->value
            || $route->state !== ProviderConfigurationState::Active->value
            || $route->channel !== ProviderChannel::Email->value
            || $route->purpose !== RecoveryNoticePurposeContract::PURPOSE
            || $route->context_id !== $principal->contextId->value
            || ! is_string($route->connection_id) || ! is_string($route->sender_identity_id)
            || ! is_string($route->channel_contract_version_id) || ! is_numeric($route->channel_contract_revision)) {
            throw new InvalidArgumentException('Recovery notice route is unavailable.');
        }

        $details = $this->decodeObject($route->details);
        $priority = $details['priority'] ?? null;
        if (! is_int($priority) || $priority < 1) {
            throw new InvalidArgumentException('Recovery notice route is unavailable.');
        }

        $routeEvidence = $this->currentConfigurationEvidence($route->id, (int) $route->version,
            ProviderChannel::Email, RecoveryNoticePurposeContract::PURPOSE, null);
        $environment = $routeEvidence->external_environment;
        $routeId = CanonicalIdentifier::fromString($route->id);
        (new ProviderConfigurationQualificationEvidenceResolver($this->adapters))->requireCurrent($routeEvidence->id, $routeId);

        $connection = $this->activeConfiguration($route->connection_id, ProviderConfigurationKind::ProviderConnection);
        if ($connection->provider_definition_id === null) {
            throw new InvalidArgumentException('Recovery notice route is unavailable.');
        }
        $connectionDetails = $this->decodeObject($connection->details);
        $credentialReference = $connectionDetails['credential_reference'] ?? null;
        $credentialGeneration = $connectionDetails['credential_generation'] ?? null;
        if (! is_string($credentialReference)
            || preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $credentialReference) !== 1
            || ! is_int($credentialGeneration) || $credentialGeneration < 1) {
            throw new InvalidArgumentException('Recovery notice route is unavailable.');
        }
        $definition = $this->activeConfiguration($connection->provider_definition_id, ProviderConfigurationKind::ProviderDefinition);
        $definitionDetails = $this->decodeObject($definition->details);
        $adapterIdentity = $definitionDetails['identity'] ?? null;
        $adapterVersion = $definitionDetails['version'] ?? null;
        if (! is_string($adapterIdentity) || ! is_int($adapterVersion)) {
            throw new InvalidArgumentException('Recovery notice route is unavailable.');
        }
        $adapter = $this->adapters->requireCapability(
            $adapterIdentity,
            $adapterVersion,
            ProviderChannel::Email,
            ProviderAdapterCapability::Dispatch,
        );

        $this->requireCurrentComponent($connection, $environment);
        $sender = $this->activeConfiguration($route->sender_identity_id, ProviderConfigurationKind::SenderIdentity);
        if ($sender->connection_id !== $connection->id || $sender->channel !== ProviderChannel::Email->value
            || $sender->purpose !== RecoveryNoticePurposeContract::PURPOSE) {
            throw new InvalidArgumentException('Recovery notice route is unavailable.');
        }
        $senderDetails = $this->decodeObject($sender->details);
        $senderIdentityReference = $senderDetails['external_identity_reference'] ?? null;
        if (! is_string($senderIdentityReference)
            || preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $senderIdentityReference) !== 1) {
            throw new InvalidArgumentException('Recovery notice route is unavailable.');
        }
        $this->requireCurrentComponent($sender, $environment);

        $registrationRequired = ! $adapter->externalRegistrationIsNotApplicable(
            ProviderChannel::Email,
            RecoveryNoticePurposeContract::PURPOSE,
        );
        if ($route->external_registration_id === null) {
            if ($registrationRequired) {
                throw new InvalidArgumentException('Recovery notice route is unavailable.');
            }
        } else {
            $registration = $this->activeConfiguration($route->external_registration_id, ProviderConfigurationKind::ExternalRegistration);
            if ($registration->connection_id !== $connection->id || $registration->channel !== ProviderChannel::Email->value
                || $registration->purpose !== RecoveryNoticePurposeContract::PURPOSE
                || ($registration->sender_identity_id !== null && $registration->sender_identity_id !== $sender->id)) {
                throw new InvalidArgumentException('Recovery notice route is unavailable.');
            }
            $this->requireCurrentComponent($registration, $environment);
        }

        $this->requireCurrentChannelContract($route, $environment);

        return new ProviderRouteSelectionCandidate(
            $routeId,
            ProviderChannel::Email,
            RecoveryNoticePurposeContract::PURPOSE,
            $principal->contextKind,
            $principal->contextId,
            $priority,
            (int) $route->version,
            CanonicalIdentifier::fromString($connection->id),
            (int) $connection->version,
            $credentialReference,
            $credentialGeneration,
            $senderIdentityReference,
        );
    }

    /** @return object{id:string,configuration_type:string,provider_definition_id:?string,connection_id:?string,sender_identity_id:?string,channel:?string,purpose:?string,state:string,version:int|string,details:mixed} */
    private function activeConfiguration(string $id, ProviderConfigurationKind $kind): object
    {
        /** @var object{id:string,configuration_type:string,provider_definition_id:?string,connection_id:?string,sender_identity_id:?string,channel:?string,purpose:?string,state:string,version:int|string,details:mixed}|null $row */
        $row = DB::table('communication_provider_configurations')->where('id', $id)
            ->where('configuration_type', $kind->value)->where('state', ProviderConfigurationState::Active->value)
            ->sharedLock()->first([
                'id', 'configuration_type', 'provider_definition_id', 'connection_id', 'sender_identity_id',
                'channel', 'purpose', 'state', 'version', 'details',
            ]);
        if ($row === null) {
            throw new InvalidArgumentException('Recovery notice route is unavailable.');
        }

        return $row;
    }

    /** @param object{id:string,version:int|string,channel:?string,purpose:?string} $configuration */
    private function requireCurrentComponent(object $configuration, string $environment): void
    {
        $channel = $configuration->channel === null ? ProviderChannel::Email : ProviderChannel::tryFrom($configuration->channel);
        $purpose = $configuration->purpose ?? RecoveryNoticePurposeContract::PURPOSE;
        if ($channel !== ProviderChannel::Email || $purpose !== RecoveryNoticePurposeContract::PURPOSE) {
            throw new InvalidArgumentException('Recovery notice route is unavailable.');
        }
        $evidence = $this->currentConfigurationEvidence($configuration->id, (int) $configuration->version,
            ProviderChannel::Email, RecoveryNoticePurposeContract::PURPOSE, $environment);
        (new ProviderConfigurationQualificationEvidenceResolver($this->adapters))->requireCurrent(
            $evidence->id,
            CanonicalIdentifier::fromString($configuration->id),
        );
    }

    /** @return object{id:CanonicalIdentifier,external_environment:string} */
    private function currentConfigurationEvidence(
        string $configuration,
        int $version,
        ProviderChannel $channel,
        string $purpose,
        ?string $environment,
    ): object {
        $query = DB::table('communication_provider_configuration_qualification_evidence')
            ->where('configuration_id', $configuration)->where('configuration_version', $version)
            ->where('channel', $channel->value)->where('purpose', $purpose);
        if ($environment !== null) {
            $query->where('external_environment', $environment);
        }
        $latest = (clone $query)->max('checked_at');
        if (! is_string($latest)) {
            throw new InvalidArgumentException('Recovery notice route is unavailable.');
        }
        /** @var Collection<int,object{id:string,external_environment:string}> $rows */
        $rows = $query->where('checked_at', $latest)->get(['id', 'external_environment']);
        $row = $rows->first();
        if ($rows->count() !== 1 || $row === null) {
            throw new InvalidArgumentException('Recovery notice route is unavailable.');
        }

        return (object) [
            'id' => CanonicalIdentifier::fromString($row->id),
            'external_environment' => $row->external_environment,
        ];
    }

    /** @param object{channel_contract_version_id:?string,channel_contract_revision:int|string|null} $route */
    private function requireCurrentChannelContract(object $route, string $environment): void
    {
        $contractId = $route->channel_contract_version_id;
        $revision = (int) $route->channel_contract_revision;
        /** @var object{id:string,catalogue_id:string,revision:int|string}|null $contract */
        $contract = DB::table('communication_channel_contract_versions')->where('id', $contractId)
            ->where('revision', $revision)->where('state', ChannelContractVersionState::Published->value)
            ->sharedLock()->first(['id', 'catalogue_id', 'revision']);
        if ($contract === null) {
            throw new InvalidArgumentException('Recovery notice route is unavailable.');
        }
        $catalogue = DB::table('communication_channel_catalogues')->where('id', $contract->catalogue_id)
            ->where('channel', ProviderChannel::Email->value)->where('state', ChannelCatalogueState::Active->value)
            ->sharedLock()->exists();
        /** @var object{contract_version_id:string,contract_revision:int|string,generation:int|string,qualification_evidence_id:?string,qualification_environment:?string,qualification_purpose:?string}|null $selection */
        /** @var object{contract_version_id:string,contract_revision:int|string,generation:int|string,qualification_evidence_id:?string,qualification_environment:?string,qualification_purpose:?string}|null $selection */
        $selection = DB::table('communication_channel_effective_contracts')->where('catalogue_id', $contract->catalogue_id)
            ->sharedLock()->first([
                'contract_version_id', 'contract_revision', 'generation', 'qualification_evidence_id',
                'qualification_environment', 'qualification_purpose',
            ]);
        if (! $catalogue || $selection === null || $selection->contract_version_id !== $contract->id
            || (int) $selection->contract_revision !== (int) $contract->revision
            || ! is_string($selection->qualification_evidence_id)
            || $selection->qualification_environment !== $environment
            || $selection->qualification_purpose !== RecoveryNoticePurposeContract::PURPOSE) {
            throw new InvalidArgumentException('Recovery notice route is unavailable.');
        }
        (new ChannelQualificationEvidenceResolver($this->adapters))->requireCurrent(
            CanonicalIdentifier::fromString($selection->qualification_evidence_id),
            CanonicalIdentifier::fromString($contract->catalogue_id),
            CanonicalIdentifier::fromString($contract->id),
            (int) $contract->revision,
            (int) $selection->generation,
            ProviderChannel::Email,
            $environment,
            RecoveryNoticePurposeContract::PURPOSE,
        );
    }

    /** @return array<string,mixed> */
    private function decodeObject(mixed $value): array
    {
        try {
            $decoded = is_string($value) ? json_decode($value, true, flags: JSON_THROW_ON_ERROR) : $value;
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Recovery notice route is unavailable.', previous: $exception);
        }
        if (! is_array($decoded) || array_is_list($decoded)) {
            throw new InvalidArgumentException('Recovery notice route is unavailable.');
        }

        $object = [];
        foreach ($decoded as $key => $item) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Recovery notice route is unavailable.');
            }
            $object[$key] = $item;
        }

        return $object;
    }
}
