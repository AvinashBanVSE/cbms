<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** Rechecks current Main Portal authority before the owning channel-catalogue safeguards run. */
final readonly class AuthenticatedChannelCatalogueChange implements AuthorityChangeGuard
{
    /** @var list<string> */
    private const OPERATIONS = [
        'channel_catalogue.metadata_edit',
        'channel_contract_versions.create_edit',
        'channel_contract_versions.validate',
        'channel_contract_versions.publish',
        'channel_contract_versions.discard',
        'channel_contract_versions.select_effective',
        'channel_catalogue.activate',
        'channel_catalogue.deactivate',
        'channel_catalogue.archive',
        'channel_catalogue.view_history',
    ];

    public function __construct(
        private CentralAuthorization $authorization,
        private TrustedContext $actor,
        private CanonicalIdentifier $session,
        #[SensitiveParameter] private string $secret,
        private AuthorityChangeGuard $safeguards,
        private ProviderAdapterRegistry $adapters,
    ) {}

    /**
     * @param  array<string,mixed>  $before
     * @param  array<string,mixed>  $after
     */
    public function verify(
        string $operation,
        ?CanonicalIdentifier $actor,
        array $before,
        array $after,
        string $reason,
    ): void {
        SecurityChangeFence::assertHeld();
        if (! in_array($operation, self::OPERATIONS, true)
            || $actor?->value !== $this->actor->account->value
            || $reason === '' || trim($reason) !== $reason || strlen($reason) > 500) {
            throw new InvalidArgumentException('Channel catalogue operation is unavailable.');
        }

        $mainId = DB::table('main_portal_identity')->where('slot', 1)->value('id');
        if (! is_string($mainId) || $this->actor->kind !== 'main' || $this->actor->context->value !== $mainId) {
            throw new InvalidArgumentException('Main Portal channel authority is unavailable.');
        }
        $catalogueId = $this->catalogueId($operation, $before, $after);
        if (! DB::table('communication_channel_catalogues')->where('id', $catalogueId)->exists()) {
            throw new InvalidArgumentException('Channel catalogue operation is unavailable.');
        }
        $this->assertOperationSnapshot($operation, $before, $after, $catalogueId);

        $grant = $this->authorization->businessGrant(
            $this->actor,
            $this->session,
            $this->secret,
            $operation,
            CanonicalIdentifier::fromString($mainId),
        );
        $this->requireOperationQualification($operation, $after, $catalogueId);
        $authorizedAfter = [...$after, 'authority' => ['source' => $grant->source, 'reference' => $grant->id]];
        $this->safeguards->verify($operation, $actor, $before, $authorizedAfter, $reason);
    }

    /**
     * @param  array<string,mixed>  $before
     * @param  array<string,mixed>  $after
     */
    private function catalogueId(string $operation, array $before, array $after): string
    {
        $value = $operation === 'channel_catalogue.view_history'
            ? ($after['catalogue_id'] ?? null)
            : ($after['catalogue_id'] ?? $before['catalogue_id'] ?? $after['id'] ?? $before['id'] ?? null);
        if (! is_string($value)) {
            throw new InvalidArgumentException('Channel catalogue operation is unavailable.');
        }
        try {
            CanonicalIdentifier::fromString($value);
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException('Channel catalogue operation is unavailable.', previous: $exception);
        }

        return $value;
    }

    /**
     * @param  array<string,mixed>  $before
     * @param  array<string,mixed>  $after
     */
    private function assertOperationSnapshot(string $operation, array $before, array $after, string $catalogueId): void
    {
        $valid = match ($operation) {
            'channel_catalogue.metadata_edit' => ($before['id'] ?? null) === $catalogueId
                && ($after['id'] ?? null) === $catalogueId
                && ($before['state'] ?? null) === ChannelCatalogueState::Draft->value
                && ($after['state'] ?? null) === ChannelCatalogueState::Draft->value
                && is_int($before['version'] ?? null)
                && ($after['version'] ?? null) === $before['version'] + 1,
            'channel_contract_versions.create_edit' => ($after['catalogue_id'] ?? $before['id'] ?? null) === $catalogueId
                && ($after['state'] ?? null) === ChannelContractVersionState::Draft->value
                && (! isset($before['catalogue_id'])
                    ? (($before['id'] ?? null) === $catalogueId
                        && $this->allowsContractMutation($before['state'] ?? null)
                        && ($after['revision'] ?? null) === 1)
                    : (($before['id'] ?? null) === ($after['id'] ?? null)
                        && $before['catalogue_id'] === $catalogueId
                        && ($before['state'] ?? null) === ChannelContractVersionState::Draft->value
                        && is_int($before['revision'] ?? null)
                        && ($after['revision'] ?? null) === $before['revision'] + 1
                        && $this->allowsContractMutation($before['catalogue_state'] ?? null)
                        && ($after['catalogue_state'] ?? null) === $before['catalogue_state'])),
            'channel_contract_versions.validate' => ($before['id'] ?? null) === ($after['id'] ?? null)
                && ($before['catalogue_id'] ?? null) === $catalogueId
                && ($after['catalogue_id'] ?? null) === $catalogueId
                && in_array($before['state'] ?? null, [ChannelContractVersionState::Draft->value,
                    ChannelContractVersionState::Published->value], true)
                && ($after['state'] ?? null) === $before['state']
                && ($this->isStructuralValidationSnapshot($before, $after)
                    || $this->isQualificationRequestSnapshot($before, $after)),
            'channel_contract_versions.publish' => ($before['id'] ?? null) === ($after['id'] ?? null)
                && ($before['catalogue_id'] ?? null) === $catalogueId
                && ($after['catalogue_id'] ?? null) === $catalogueId
                && ($before['state'] ?? null) === ChannelContractVersionState::Draft->value
                && ($after['state'] ?? null) === ChannelContractVersionState::Published->value
                && is_int($before['revision'] ?? null)
                && ($after['revision'] ?? null) === $before['revision'] + 1,
            'channel_contract_versions.discard' => ($before['id'] ?? null) === ($after['id'] ?? null)
                && ($before['catalogue_id'] ?? null) === $catalogueId
                && ($after['catalogue_id'] ?? null) === $catalogueId
                && ($before['state'] ?? null) === ChannelContractVersionState::Draft->value
                && ($after['state'] ?? null) === ChannelContractVersionState::Discarded->value
                && is_int($before['revision'] ?? null)
                && ($after['revision'] ?? null) === $before['revision'] + 1,
            'channel_contract_versions.select_effective' => ($before['catalogue_id'] ?? null) === $catalogueId
                && ($after['catalogue_id'] ?? null) === $catalogueId
                && in_array($before['catalogue_state'] ?? null, [ChannelCatalogueState::Draft->value,
                    ChannelCatalogueState::Active->value, ChannelCatalogueState::Inactive->value], true)
                && ($after['catalogue_state'] ?? null) === $before['catalogue_state']
                && is_int($before['catalogue_version'] ?? null)
                && ($after['catalogue_version'] ?? null) === $before['catalogue_version']
                && $this->isEffectiveSelectionBefore($before)
                && $this->hasNextSelectionGeneration($before, $after)
                && ($after['contract_state'] ?? null) === ChannelContractVersionState::Published->value
                && is_int($after['contract_revision'] ?? null)
                && $this->isCanonicalReference($after['contract_version_id'] ?? null)
                && $this->isCanonicalReference($after['qualification_reference'] ?? null)
                && $this->hasQualificationContext($after)
                && $this->isCanonicalReference($after['applicability_reference'] ?? null)
                && $this->isCanonicalReference($after['impact_review_reference'] ?? null),
            'channel_catalogue.activate' => $this->sameCatalogueIdentity($before, $after)
                && in_array($before['state'] ?? null, [ChannelCatalogueState::Draft->value,
                    ChannelCatalogueState::Inactive->value], true)
                && ($after['state'] ?? null) === ChannelCatalogueState::Active->value
                && is_int($before['version'] ?? null)
                && ($after['version'] ?? null) === $before['version'] + 1
                && $this->hasQualificationContext($after)
                && $this->isCanonicalReference($after['qualification_reference'] ?? null)
                && $this->isCanonicalReference($after['applicability_reference'] ?? null)
                && $this->isSelectedContract($after['selected_contract'] ?? null),
            'channel_catalogue.deactivate' => $this->sameCatalogueIdentity($before, $after)
                && ($before['state'] ?? null) === ChannelCatalogueState::Active->value
                && ($after['state'] ?? null) === ChannelCatalogueState::Inactive->value
                && is_int($before['version'] ?? null)
                && ($after['version'] ?? null) === $before['version'] + 1
                && $this->isCanonicalReference($after['impact_review_reference'] ?? null)
                && $this->isCanonicalReference($after['dispatch_cutoff_reference'] ?? null),
            'channel_catalogue.archive' => $this->sameCatalogueIdentity($before, $after)
                && in_array($before['state'] ?? null, [ChannelCatalogueState::Draft->value,
                    ChannelCatalogueState::Active->value, ChannelCatalogueState::Inactive->value], true)
                && ($after['state'] ?? null) === ChannelCatalogueState::Archived->value
                && is_int($before['version'] ?? null)
                && ($after['version'] ?? null) === $before['version'] + 1
                && $this->isCanonicalReference($after['impact_review_reference'] ?? null),
            'channel_catalogue.view_history' => $before === ['catalogue_id' => $catalogueId]
                && $after === $before,
            default => false,
        };

        if (! $valid) {
            throw new InvalidArgumentException('Channel catalogue operation snapshot is unavailable.');
        }
    }

    /** @param array<string,mixed> $after */
    private function requireOperationQualification(string $operation, array $after, string $catalogueId): void
    {
        if ($operation === 'channel_contract_versions.select_effective') {
            $this->requireQualification($after, $catalogueId, $after['contract_version_id'] ?? null,
                $after['contract_revision'] ?? null, $after['generation'] ?? null,
                $after['qualification_environment'] ?? null, $after['qualification_purpose'] ?? null);
        } elseif ($operation === 'channel_catalogue.activate') {
            $selected = $after['selected_contract'] ?? null;
            if (! is_array($selected)) {
                throw new InvalidArgumentException('Channel activation qualification is unavailable.');
            }
            $this->requireQualification($after, $catalogueId, $selected['contract_version_id'] ?? null,
                $selected['contract_revision'] ?? null, $selected['generation'] ?? null,
                $after['qualification_environment'] ?? null, $after['qualification_purpose'] ?? null);
        }
    }

    /** @param array<string,mixed> $snapshot */
    private function requireQualification(
        array $snapshot,
        string $catalogueId,
        mixed $contractVersion,
        mixed $contractRevision,
        mixed $generation,
        mixed $externalEnvironment,
        mixed $purpose,
    ): void {
        $reference = $snapshot['qualification_reference'] ?? null;
        $channelValue = DB::table('communication_channel_catalogues')->where('id', $catalogueId)->value('channel');
        if (! is_string($reference) || ! is_string($contractVersion) || ! is_int($contractRevision)
            || ! is_int($generation) || ! is_string($channelValue)
            || ! is_string($externalEnvironment) || ! is_string($purpose)) {
            throw new InvalidArgumentException('Current communication qualification evidence is unavailable.');
        }
        try {
            $channel = ProviderChannel::from($channelValue);
            (new ChannelQualificationEvidenceResolver($this->adapters))->requireCurrent(
                CanonicalIdentifier::fromString($reference), CanonicalIdentifier::fromString($catalogueId),
                CanonicalIdentifier::fromString($contractVersion), $contractRevision, $generation, $channel,
                $externalEnvironment, $purpose,
            );
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException('Current communication qualification evidence is unavailable.', previous: $exception);
        }
    }

    /**
     * @param  array<string,mixed>  $before
     * @param  array<string,mixed>  $after
     */
    private function isStructuralValidationSnapshot(array $before, array $after): bool
    {
        return $after === [...$before, 'validation' => [
            'registered_capability' => true,
            'external_qualification' => 'not_assessed',
        ]];
    }

    /**
     * @param  array<string,mixed>  $before
     * @param  array<string,mixed>  $after
     */
    private function isQualificationRequestSnapshot(array $before, array $after): bool
    {
        return ($before['state'] ?? null) === ChannelContractVersionState::Published->value
            && ($after['id'] ?? null) === ($before['id'] ?? null)
            && ($after['catalogue_id'] ?? null) === ($before['catalogue_id'] ?? null)
            && ($after['revision'] ?? null) === ($before['revision'] ?? null)
            && ($after['state'] ?? null) === ChannelContractVersionState::Published->value
            && ($after['validation'] ?? null) === [
                'registered_capability' => true,
                'external_qualification' => 'not_assessed',
            ]
            && is_int($after['selection_generation'] ?? null) && $after['selection_generation'] > 0
            && ! array_key_exists('qualification_reference', $after)
            && $this->hasQualificationContext($after);
    }

    /** @param array<array-key,mixed> $snapshot */
    private function hasQualificationContext(array $snapshot): bool
    {
        $environment = $snapshot['qualification_environment'] ?? null;
        $purpose = $snapshot['qualification_purpose'] ?? null;

        return is_string($environment) && preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $environment) === 1
            && is_string($purpose) && preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $purpose) === 1;
    }

    /**
     * @param  array<string,mixed>  $before
     * @param  array<string,mixed>  $after
     */
    private function sameCatalogueIdentity(array $before, array $after): bool
    {
        return ($before['id'] ?? null) === ($after['id'] ?? null)
            && ($before['channel'] ?? null) === ($after['channel'] ?? null)
            && ($before['metadata'] ?? null) === ($after['metadata'] ?? null);
    }

    private function isCanonicalReference(mixed $value): bool
    {
        if (! is_string($value)) {
            return false;
        }
        try {
            CanonicalIdentifier::fromString($value);
        } catch (InvalidArgumentException) {
            return false;
        }

        return true;
    }

    private function allowsContractMutation(mixed $catalogueState): bool
    {
        return in_array($catalogueState, [ChannelCatalogueState::Draft->value,
            ChannelCatalogueState::Active->value, ChannelCatalogueState::Inactive->value], true);
    }

    private function isSelectedContract(mixed $value): bool
    {
        return is_array($value)
            && array_keys($value) === ['contract_version_id', 'contract_revision', 'generation',
                'qualification_reference', 'qualification_environment', 'qualification_purpose']
            && $this->isCanonicalReference($value['contract_version_id'] ?? null)
            && is_int($value['contract_revision'] ?? null)
            && is_int($value['generation'] ?? null)
            && $this->isCanonicalReference($value['qualification_reference'] ?? null)
            && is_string($value['qualification_environment'] ?? null)
            && is_string($value['qualification_purpose'] ?? null)
            && $this->hasQualificationContext($value);
    }

    /** @param array<string,mixed> $before */
    private function isEffectiveSelectionBefore(array $before): bool
    {
        if (! is_int($before['generation'] ?? null)) {
            return false;
        }
        if ($before['generation'] === 0) {
            return ($before['contract_version_id'] ?? null) === null
                && ($before['contract_revision'] ?? null) === null
                && ($before['qualification_reference'] ?? null) === null
                && ($before['qualification_environment'] ?? null) === null
                && ($before['qualification_purpose'] ?? null) === null;
        }

        $hasBoundQualification = $this->isCanonicalReference($before['qualification_reference'] ?? null)
            && $this->hasQualificationContext($before);
        $isLegacyUnbound = ($before['qualification_reference'] ?? null) === null
            && ($before['qualification_environment'] ?? null) === null
            && ($before['qualification_purpose'] ?? null) === null;

        return $before['generation'] > 0
            && $this->isCanonicalReference($before['contract_version_id'] ?? null)
            && is_int($before['contract_revision'] ?? null)
            && ($hasBoundQualification || $isLegacyUnbound);
    }

    /**
     * @param  array<string,mixed>  $before
     * @param  array<string,mixed>  $after
     */
    private function hasNextSelectionGeneration(array $before, array $after): bool
    {
        $beforeGeneration = $before['generation'] ?? null;
        $afterGeneration = $after['generation'] ?? null;

        return is_int($beforeGeneration) && is_int($afterGeneration)
            && $afterGeneration === $beforeGeneration + 1;
    }
}
