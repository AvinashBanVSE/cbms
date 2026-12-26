<?php

declare(strict_types=1);

namespace App\Application\Configuration;

use App\Application\Authorization\AuthorityScope;
use App\Application\Execution\InitializationInventory;
use App\Application\Security\CredentialSetupMode;
use App\Application\Security\CredentialSetupPolicyResolver;
use App\Shared\Configuration\EffectiveSetting;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Trusted internal composition of MPI.R004–R008 inventory and current owning configuration. */
final readonly class ConfigurationInitialization implements CredentialSetupPolicyResolver
{
    public function __construct(
        private InitializationInventory $inventory,
        private AuthorityScope $scopes,
        private SessionSettings $sessions,
        private SecuritySettings $security,
    ) {}

    /**
     * Exact persisted security facts and fixed boundaries. Other domains need their owner reader.
     * Authorization and permitted disclosure belong to the calling operation.
     *
     * @return list<array<string, mixed>>
     */
    public function settings(CanonicalIdentifier $scope): array
    {
        return DB::transaction(function () use ($scope): array {
            SessionSettings::serializePolicy();
            $owner = $this->scopes->resolve($scope);
            $context = in_array($owner->type, ['distributor', 'shop'], true) ? 'unit' : $owner->type;
            $effective = [];
            $metadata = [];
            $nonSessionKeys = 0;
            $nonSessionResolved = 0;
            foreach ($this->inventory->settings($context) as $entry) {
                $key = $entry['key'];
                if (! is_string($key) || ! in_array($entry['owner'], ['platform', 'security'], true)) {
                    continue;
                }
                if ($entry['owner'] === 'platform') {
                    continue;
                }
                if (! str_starts_with($key, 'session.')) {
                    $nonSessionKeys++;
                    try {
                        $resolved = $this->security->read($key, $scope);
                    } catch (InvalidArgumentException $error) {
                        if ($error->getMessage() !== 'Missing security governance.') {
                            throw $error;
                        }

                        continue;
                    }
                    $nonSessionResolved++;
                    $current = $this->security->current($key, $owner);
                    $metadata[$key] = [
                        'sourceScope' => $resolved['sourceScope'], 'scopeRevisions' => $resolved['revisions'],
                        'overrideEligible' => $current->override_eligible ?? false,
                    ];
                    $effective[$key] = $resolved['setting'];

                    continue;
                }
                $resolved = $this->sessions->read($key, $scope);
                $effective[$key] = $resolved['setting'];
                $current = $this->sessions->current($key, $owner);
                $metadata[$key] = [
                    'sourceScope' => $resolved['sourceScope'], 'scopeRevisions' => $resolved['revisions'],
                    'overrideEligible' => $current->override_eligible ?? false,
                    'lockedMaximum' => $current?->locked_maximum,
                ];
            }
            $this->sessions->readPolicy($scope);
            if ($nonSessionResolved === $nonSessionKeys) {
                $this->security->readPolicy($scope);
            }
            $entries = [];
            foreach ($this->inventory->settings($context, $effective) as $entry) {
                $key = $entry['key'];
                $entries[] = [...$entry, 'scope' => $scope->value,
                    'currentResolved' => isset($metadata[$key])
                        || ($entry['owner'] === 'platform'
                            && in_array($entry['initialCategory'], ['fixed', 'approved-default'], true)),
                    ...($metadata[$key] ?? [])];
            }

            return $entries;
        });
    }

    /**
     * Return the canonical operation catalogue for a context without granting authority.
     * The protected overview uses this to identify source-owned contracts; readiness remains
     * operation-specific and must still be evaluated by the owning operation.
     *
     * @return list<array{key:string, owner:string, source:string, contexts:list<string>, requiredSettings:list<string>, authoritySource:string, recordFamily:?string}>
     */
    public function operations(string $context): array
    {
        return $this->inventory->operations($context);
    }

    /**
     * The owner reader validates applicability, inheritance, overrides and current qualification.
     * Missing evidence fails closed. Invoke inside the operation's owning transaction.
     *
     * @param  callable(string, CanonicalIdentifier): EffectiveSetting  $readCurrent
     * @return array<string, EffectiveSetting>
     */
    public function prerequisites(string $operation, CanonicalIdentifier $scope, callable $readCurrent): array
    {
        SessionSettings::serializePolicy();
        $owner = $this->scopes->resolve($scope);
        $context = in_array($owner->type, ['distributor', 'shop'], true) ? 'unit' : $owner->type;

        return $this->inventory->currentPrerequisites($operation, $context, fn (string $key): EffectiveSetting => $readCurrent($key, $scope));
    }

    /**
     * Return the exact registered prerequisite projection for one operation.
     * This reports current setting facts only; it does not evaluate authority, route
     * qualification, installation, or serving readiness.
     *
     * @param  callable(string, CanonicalIdentifier): EffectiveSetting  $readCurrent
     * @return array{operation:string, context:string, state:string, prerequisites:list<array{key:string, state:string, definitionVersion:int, valueVersion:?int}>}
     */
    public function prerequisiteProjection(string $operation, CanonicalIdentifier $scope, callable $readCurrent): array
    {
        SessionSettings::serializePolicy();
        $owner = $this->scopes->resolve($scope);
        $context = in_array($owner->type, ['distributor', 'shop'], true) ? 'unit' : $owner->type;

        return $this->inventory->prerequisiteProjection($operation, $context,
            fn (string $key): EffectiveSetting => $readCurrent($key, $scope));
    }

    /**
     * Resolve the ordinary policy already read by the owning setup operation.
     * Channel qualification and actual delivery remain with the owning adapter.
     *
     * @param  array<string, EffectiveSetting>  $settings
     * @return array{mode: string, temporary_password_channel: ?string, otp_channel: ?string}
     */
    public function ordinarySetup(array $settings): array
    {
        $mode = $settings['credential.setup_mode'] ?? null;
        $channel = $settings['credential.setup_channel'] ?? null;
        if ($mode === null || $channel === null) {
            throw new InvalidArgumentException('Current setup configuration unavailable.');
        }
        $this->inventory->validateCurrent('credential.setup_mode', $mode);
        $this->inventory->validateCurrent('credential.setup_channel', $channel);
        $selected = CredentialSetupMode::requireExplicit((string) $mode->value);
        $temporaryPasswordChannel = in_array($selected, [CredentialSetupMode::TemporaryPassword, CredentialSetupMode::Both], true)
            ? 'email' : null;
        $otpChannel = in_array($selected, [CredentialSetupMode::Otp, CredentialSetupMode::Both], true)
            ? (string) $channel->value : null;

        return ['mode' => $selected->ordinaryMode(), 'temporary_password_channel' => $temporaryPasswordChannel,
            'otp_channel' => $otpChannel];
    }

    public function assertDraftSetup(CanonicalIdentifier $business): void
    {
        $this->ordinarySetup($this->security->draftSetup($business));
    }

    /**
     * Resolve and validate the current effective mode/channel for one exact setup subject.
     *
     * @return array{mode:string, temporary_password_channel:?string, otp_channel:?string}
     */
    public function resolveOrdinarySetup(CanonicalIdentifier $scope): array
    {
        return DB::transaction(function () use ($scope): array {
            $settings = [
                'credential.setup_mode' => $this->security->read('credential.setup_mode', $scope)['setting'],
                'credential.setup_channel' => $this->security->read('credential.setup_channel', $scope)['setting'],
            ];

            return $this->ordinarySetup($settings);
        });
    }
}
