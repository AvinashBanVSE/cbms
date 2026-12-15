<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Authorization\RoleOwner;
use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;
use SensitiveParameter;

/** Current authenticated authority plus the owning operation's independent safeguards. */
final readonly class AuthenticatedProviderConfigurationChange implements AuthorityChangeGuard
{
    /** @var list<string> */
    private const OPERATIONS = [
        'provider_configuration.configure_draft',
        'provider_configuration.qualify',
        'provider_configuration.activate',
        'provider_configuration.deactivate',
        'provider_configuration.archive',
    ];

    public function __construct(
        private CentralAuthorization $authorization,
        private TrustedContext $actor,
        private CanonicalIdentifier $session,
        #[SensitiveParameter] private string $secret,
        private AuthorityChangeGuard $safeguards,
    ) {}

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function verify(
        string $operation,
        ?CanonicalIdentifier $actor,
        array $before,
        array $after,
        string $reason,
    ): void {
        SecurityChangeFence::assertHeld();
        if (! in_array($operation, self::OPERATIONS, true) || $actor?->value !== $this->actor->account->value
            || trim($reason) === '' || $reason !== trim($reason) || $after === []) {
            throw new InvalidArgumentException('Provider configuration operation is unavailable.');
        }

        $target = $this->target($after);
        $this->assertSnapshotBoundary($operation, $before, $after);
        $grant = $this->authorization->businessGrant(
            $this->actor,
            $this->session,
            $this->secret,
            $operation,
            $target->id,
        );

        $authorizedAfter = [...$after, 'authority' => ['source' => $grant->source, 'reference' => $grant->id]];
        $this->safeguards->verify($operation, $actor, $before, $authorizedAfter, $reason);
    }

    /** @param array<string, mixed> $snapshot */
    private function target(array $snapshot): RoleOwner
    {
        $kind = $snapshot['configuration_type'] ?? null;
        $ownerKind = $snapshot['owner_kind'] ?? null;
        $ownerId = $snapshot['owner_id'] ?? null;
        $contextKind = $snapshot['context_kind'] ?? null;
        $contextId = $snapshot['context_id'] ?? null;

        if (! is_string($kind) || ProviderConfigurationKind::tryFrom($kind) === null
            || ! is_string($ownerKind) || ! is_string($ownerId)
            || ! is_string($contextKind) || ! is_string($contextId)
            || $ownerKind !== $contextKind || $ownerId !== $contextId
            || ($kind === ProviderConfigurationKind::ProviderDefinition->value && $contextKind !== 'main')) {
            throw new InvalidArgumentException('Provider configuration operation is unavailable.');
        }

        try {
            return new RoleOwner($contextKind, CanonicalIdentifier::fromString($contextId));
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException('Provider configuration operation is unavailable.', previous: $exception);
        }
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function assertSnapshotBoundary(string $operation, array $before, array $after): void
    {
        $id = $after['id'] ?? null;
        $version = $after['version'] ?? null;
        $state = $after['state'] ?? null;
        $beforeState = $before['state'] ?? null;
        $validState = match ($operation) {
            'provider_configuration.configure_draft' => $state === ProviderConfigurationState::Draft->value
                && ($before === [] || $beforeState === ProviderConfigurationState::Draft->value),
            'provider_configuration.qualify' => is_int($version) && $version >= 1
                && $state === $beforeState && $before !== [],
            'provider_configuration.activate' => $state === ProviderConfigurationState::Active->value
                && in_array($beforeState, [ProviderConfigurationState::Draft->value,
                    ProviderConfigurationState::Inactive->value], true),
            'provider_configuration.deactivate' => $state === ProviderConfigurationState::Inactive->value
                && $beforeState === ProviderConfigurationState::Active->value,
            'provider_configuration.archive' => $state === ProviderConfigurationState::Archived->value
                && in_array($beforeState, [ProviderConfigurationState::Draft->value,
                    ProviderConfigurationState::Active->value, ProviderConfigurationState::Inactive->value], true),
            default => false,
        };
        if (! is_string($id) || ! is_int($version) || $version < 1 || ! $validState) {
            throw new InvalidArgumentException('Provider configuration operation is unavailable.');
        }
        try {
            CanonicalIdentifier::fromString($id);
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException('Provider configuration operation is unavailable.', previous: $exception);
        }

        if ($before === []) {
            if ($operation !== 'provider_configuration.configure_draft' || $version !== 1
                || DB::table('communication_provider_configurations')->where('id', $id)->exists()) {
                throw new InvalidArgumentException('Provider configuration operation is unavailable.');
            }

            return;
        }

        $beforeId = $before['id'] ?? null;
        $beforeVersion = $before['version'] ?? null;
        $beforeState = $before['state'] ?? null;
        $versionMatches = is_int($beforeVersion) && ($operation === 'provider_configuration.qualify'
            ? $version === $beforeVersion
            : $version === $beforeVersion + 1);
        if (! is_string($beforeId) || $beforeId !== $id || ! is_int($beforeVersion)
            || ! $versionMatches || ! is_string($beforeState)) {
            throw new InvalidArgumentException('Provider configuration operation is unavailable.');
        }

        /** @var object{id:string,configuration_type:string,owner_kind:string,owner_id:string,context_kind:string,context_id:string,semantic_key:string,state:string,version:int|string,details:mixed}|null $current */
        $current = DB::table('communication_provider_configurations')->where('id', $id)->sharedLock()->first();
        if ($current === null || (int) $current->version !== $beforeVersion || $current->state !== $beforeState
            || $current->configuration_type !== ($before['configuration_type'] ?? null)
            || $current->owner_kind !== ($before['owner_kind'] ?? null) || $current->owner_id !== ($before['owner_id'] ?? null)
            || $current->context_kind !== ($before['context_kind'] ?? null) || $current->context_id !== ($before['context_id'] ?? null)
            || $current->semantic_key !== ($before['semantic_key'] ?? null)
            || $after['configuration_type'] !== $before['configuration_type']
            || $after['owner_kind'] !== $before['owner_kind'] || $after['owner_id'] !== $before['owner_id']
            || $after['context_kind'] !== $before['context_kind'] || $after['context_id'] !== $before['context_id']
            || $after['semantic_key'] !== $before['semantic_key']) {
            throw new InvalidArgumentException('Provider configuration operation is unavailable.');
        }

        if ($operation === 'provider_configuration.qualify') {
            $qualification = $after['qualification'] ?? null;
            if (! is_array($qualification) || ! is_string($qualification['channel'] ?? null)
                || ProviderChannel::tryFrom($qualification['channel']) === null
                || ! is_string($qualification['purpose'] ?? null)
                || ! is_string($qualification['external_environment'] ?? null)
                || ! is_string($qualification['adapter_identity'] ?? null)
                || ! is_int($qualification['adapter_version'] ?? null) || $qualification['adapter_version'] < 1
                || $state !== $beforeState) {
                throw new InvalidArgumentException('Provider configuration operation is unavailable.');
            }
        }
        if ($operation === 'provider_configuration.activate'
            && ($before['configuration_type'] ?? null) !== ProviderConfigurationKind::ProviderDefinition->value
            && ! $this->isCanonicalReference($after['qualification_reference'] ?? null)) {
            throw new InvalidArgumentException('Provider configuration operation is unavailable.');
        }

        if (! is_string($current->details)) {
            throw new InvalidArgumentException('Provider configuration operation is unavailable.');
        }
        try {
            $details = json_decode($current->details, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Provider configuration operation is unavailable.', previous: $exception);
        }
        if (! is_array($details) || $details !== ($before['details'] ?? null)) {
            throw new InvalidArgumentException('Provider configuration operation is unavailable.');
        }
    }

    private function isCanonicalReference(mixed $value): bool
    {
        if (! is_string($value)) {
            return false;
        }
        try {
            CanonicalIdentifier::fromString($value);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }
}
