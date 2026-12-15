<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Resolves CPR.R014 evidence against the exact current contract revision and selection generation. */
final class ChannelQualificationEvidenceResolver
{
    public function requireCurrent(
        CanonicalIdentifier $evidence,
        CanonicalIdentifier $catalogue,
        CanonicalIdentifier $contractVersion,
        int $contractRevision,
        int $generation,
        ProviderChannel $channel,
    ): void {
        /** @var object{id:string,catalogue_id:string,contract_version_id:string,contract_revision:int|string,selection_generation:int|string,channel:string,external_environment:string,adapter_identity:string,adapter_version:int|string,purpose:string,actual_result:string,checked_at:string,recheck_at:string}|null $row */
        $row = DB::table('communication_channel_qualification_evidence')->where('id', $evidence->value)
            ->where('catalogue_id', $catalogue->value)->where('contract_version_id', $contractVersion->value)
            ->where('contract_revision', $contractRevision)->where('selection_generation', $generation)
            ->where('channel', $channel->value)->first([
                'id', 'catalogue_id', 'contract_version_id', 'contract_revision', 'selection_generation', 'channel',
                'external_environment', 'adapter_identity', 'adapter_version', 'purpose', 'actual_result', 'checked_at', 'recheck_at',
            ]);
        if ($row === null || $row->actual_result !== 'qualified'
            || $row->external_environment === '' || $row->purpose === ''
            || CarbonImmutable::parse($row->checked_at)->isAfter(CarbonImmutable::now())
            || ! CarbonImmutable::parse($row->recheck_at)->isAfter(CarbonImmutable::now())) {
            throw new InvalidArgumentException('Current communication qualification evidence is unavailable.');
        }

        /** @var object{state:string,revision:int|string,contract:string}|null $contract */
        $contract = DB::table('communication_channel_contract_versions')->where('id', $contractVersion->value)
            ->where('catalogue_id', $catalogue->value)->sharedLock()->first(['state', 'revision', 'contract']);
        if ($contract === null || $contract->state !== ChannelContractVersionState::Published->value
            || (int) $contract->revision !== $contractRevision || ! is_string($contract->contract)) {
            throw new InvalidArgumentException('Current communication qualification evidence is unavailable.');
        }
        try {
            $definition = json_decode($contract->contract, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Current communication qualification evidence is unavailable.', previous: $exception);
        }
        if (! is_array($definition)
            || ($definition['adapter_identity'] ?? null) !== $row->adapter_identity
            || ($definition['adapter_version'] ?? null) !== (int) $row->adapter_version) {
            throw new InvalidArgumentException('Current communication qualification evidence is unavailable.');
        }

        /** @var string|null $latest */
        $latest = DB::table('communication_channel_qualification_evidence')
            ->where('catalogue_id', $catalogue->value)->where('contract_version_id', $contractVersion->value)
            ->where('contract_revision', $contractRevision)->where('selection_generation', $generation)
            ->where('channel', $channel->value)->where('external_environment', $row->external_environment)
            ->where('adapter_identity', $row->adapter_identity)->where('adapter_version', $row->adapter_version)
            ->where('purpose', $row->purpose)->max('checked_at');
        if (! is_string($latest)) {
            throw new InvalidArgumentException('Current communication qualification evidence is unavailable.');
        }
        $currentRows = DB::table('communication_channel_qualification_evidence')
            ->where('catalogue_id', $catalogue->value)->where('contract_version_id', $contractVersion->value)
            ->where('contract_revision', $contractRevision)->where('selection_generation', $generation)
            ->where('channel', $channel->value)->where('external_environment', $row->external_environment)
            ->where('adapter_identity', $row->adapter_identity)->where('adapter_version', $row->adapter_version)
            ->where('purpose', $row->purpose)->where('checked_at', $latest)->get(['id', 'actual_result']);
        if ($currentRows->count() !== 1) {
            throw new InvalidArgumentException('Current communication qualification evidence is unavailable.');
        }
        /** @var object{id:string,actual_result:string}|null $currentRow */
        $currentRow = $currentRows->first();
        if ($currentRow === null || $currentRow->id !== $row->id || $currentRow->actual_result !== 'qualified') {
            throw new InvalidArgumentException('Current communication qualification evidence is unavailable.');
        }
    }
}
