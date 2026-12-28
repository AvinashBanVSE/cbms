<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Resolves only the latest unexpired evidence for the exact current configuration and adapter tuple. */
final readonly class ProviderConfigurationQualificationEvidenceResolver
{
    public function __construct(private ProviderAdapterRegistry $adapters) {}

    public function requireCurrent(CanonicalIdentifier $evidence, CanonicalIdentifier $configuration): void
    {
        /** @var object{id:string,configuration_type:string,provider_definition_id:?string,connection_id:?string,channel:?string,purpose:?string,state:string,version:int|string,details:mixed}|null $record */
        $record = DB::table('communication_provider_configurations')->where('id', $configuration->value)
            ->sharedLock()->first(['id', 'configuration_type', 'provider_definition_id', 'connection_id', 'channel', 'purpose', 'state', 'version', 'details']);
        $kind = $record === null ? null : ProviderConfigurationKind::tryFrom($record->configuration_type);
        if ($record === null || $record->state === ProviderConfigurationState::Archived->value || $kind === null) {
            throw new InvalidArgumentException('Current provider configuration qualification is unavailable.');
        }

        if ($kind === ProviderConfigurationKind::ProviderConnection) {
            $definitionId = $record->provider_definition_id;
            $definitionDetails = is_string($definitionId)
                ? DB::table('communication_provider_configurations')
                    ->where('id', $definitionId)
                    ->where('configuration_type', ProviderConfigurationKind::ProviderDefinition->value)
                    ->value('details')
                : null;
        } else {
            $connectionId = $record->connection_id;
            $definitionDetails = is_string($connectionId)
                ? DB::table('communication_provider_configurations as connection')
                    ->join('communication_provider_configurations as definition', 'definition.id', '=', 'connection.provider_definition_id')
                    ->where('connection.id', $connectionId)
                    ->where('connection.configuration_type', ProviderConfigurationKind::ProviderConnection->value)
                    ->where('definition.configuration_type', ProviderConfigurationKind::ProviderDefinition->value)
                    ->value('definition.details')
                : null;
        }
        try {
            $definition = is_string($definitionDetails) ? json_decode($definitionDetails, true, flags: JSON_THROW_ON_ERROR) : null;
        } catch (\JsonException $exception) {
            throw new InvalidArgumentException('Current provider configuration qualification is unavailable.', previous: $exception);
        }
        $identity = is_array($definition) ? ($definition['identity'] ?? null) : null;
        $version = is_array($definition) ? ($definition['version'] ?? null) : null;
        if (! is_string($identity) || ! is_int($version)) {
            throw new InvalidArgumentException('Current provider configuration qualification is unavailable.');
        }
        $this->adapters->providerConfigurationQualificationProbe($identity, $version);
        /** @var object{id:string,configuration_id:string,configuration_version:int|string,channel:string,external_environment:string,adapter_identity:string,adapter_version:int|string,purpose:string,method:string,actual_result:string,checked_at:string,recheck_at:string,evidence_reference:?string,provider_rights_reference:?string}|null $row */
        $row = DB::table('communication_provider_configuration_qualification_evidence')
            ->where('id', $evidence->value)->where('configuration_id', $configuration->value)
            ->where('configuration_version', (int) $record->version)
            ->where('adapter_identity', $identity)->where('adapter_version', $version)
            ->first(['id', 'configuration_id', 'configuration_version', 'channel', 'external_environment', 'adapter_identity',
                'adapter_version', 'purpose', 'method', 'actual_result', 'checked_at', 'recheck_at',
                'evidence_reference', 'provider_rights_reference']);
        $channel = $row === null ? null : ProviderChannel::tryFrom($row->channel);
        if ($row === null || $channel === null
            || ($kind !== ProviderConfigurationKind::ProviderConnection
                && ($row->channel !== $record->channel || $row->purpose !== $record->purpose))
            || $row->actual_result !== ChannelQualificationResult::Qualified->value
            || $row->evidence_reference === null
            || $row->provider_rights_reference === null
            || CarbonImmutable::parse($row->checked_at)->isAfter(CarbonImmutable::now())
            || ! CarbonImmutable::parse($row->recheck_at)->isAfter(CarbonImmutable::now())) {
            throw new InvalidArgumentException('Current provider configuration qualification is unavailable.');
        }
        $this->adapters->requireCapability($identity, $version, $channel, ProviderAdapterCapability::Dispatch);
        $latest = DB::table('communication_provider_configuration_qualification_evidence')
            ->where('configuration_id', $configuration->value)->where('configuration_version', (int) $record->version)
            ->where('channel', $row->channel)->where('purpose', $row->purpose)
            ->where('external_environment', $row->external_environment)->where('adapter_identity', $identity)
            ->where('adapter_version', $version)->max('checked_at');
        $latestRows = DB::table('communication_provider_configuration_qualification_evidence')
            ->where('configuration_id', $configuration->value)->where('configuration_version', (int) $record->version)
            ->where('channel', $row->channel)->where('purpose', $row->purpose)
            ->where('external_environment', $row->external_environment)->where('adapter_identity', $identity)
            ->where('adapter_version', $version)->where('checked_at', $latest)->get(['id']);
        if ($latestRows->count() !== 1 || $latestRows->first()?->id !== $row->id) {
            throw new InvalidArgumentException('Current provider configuration qualification is unavailable.');
        }
    }
}
