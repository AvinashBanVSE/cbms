<?php

declare(strict_types=1);

namespace App\Application\Configuration;

use App\Application\Authorization\AdministrativeLockout;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Authorization\RoleOwner;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Execution\InitializationSynchronization;
use App\Application\Execution\TrustedContext;
use App\Application\Security\SessionAdministrationProof;
use App\Application\Security\SessionLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Closure;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;
use Throwable;

/** Internal owning transaction for exact session-policy governance. */
final readonly class SessionPolicyWriter
{
    public function __construct(
        private SessionSettings $settings,
        private CentralAuthorization $authorization,
        private ExecutionTransaction $execution,
        private InitializationSynchronization $synchronization,
        private SessionPolicySafeguards $safeguards,
        private AdministrativeLockout $lockout,
    ) {}

    /** A failed challenge is committed before denial; domain failures roll back their own savepoint. */
    public function execute(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        RoleOwner $target,
        SessionPolicyChange $change,
        string $requestKey,
        #[SensitiveParameter] SessionAdministrationProof $freshProof,
        bool $controlledRetry = false,
    ): string {
        $failure = null;
        $result = DB::transaction(function () use ($actor, $session, $secret, $target, $change, $requestKey, $freshProof, $controlledRetry, &$failure): ?string {
            $failure = null;
            SessionSettings::serializePolicy();
            $write = $this->issuer($actor, $session, $secret, $target, $change, $freshProof);
            if ($write === null) {
                return null;
            }
            try {
                return (new ConfigurationCommand($target, $change))->executeDirect($actor, $session, $requestKey, $write, $controlledRetry);
            } catch (Throwable $error) {
                $failure = $error;

                return null;
            }
        }, 3);
        if ($failure !== null) {
            throw $failure;
        }

        return $result ?? throw new InvalidArgumentException('Configuration proof unavailable.');
    }

    /** @return (Closure(string, bool=):string)|null One exact, one-use writer in this authenticated transaction. */
    public function issuer(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        RoleOwner $target, SessionPolicyChange $change, #[SensitiveParameter] SessionAdministrationProof $freshProof): ?Closure
    {
        SessionSettings::serializePolicy();
        $this->authorization->sessionPolicy($actor, $session, $secret, $change->operation, $target);
        $safeguards = $this->safeguards;
        if ($safeguards instanceof DatabaseConfigurationSafeguards) {
            $safeguards = $safeguards->authenticate($actor, $session, $secret, $freshProof, new ConfigurationCommand($target, $change));
            if ($safeguards === null) {
                return null;
            }
        }
        $transaction = DB::scalar('SELECT txid_current()');
        $used = false;

        return function (string $key, bool $controlledRetry = false) use ($actor, $session, $secret, $target, $change, $freshProof, $safeguards, $transaction, &$used): string {
            if ($used || ! is_numeric($transaction) || $transaction !== DB::scalar('SELECT txid_current()')) {
                throw new InvalidArgumentException('Configuration writer binding unavailable.');
            }
            $used = true;

            return $this->write($actor, $session, $secret, $target, $change, $key, $freshProof, $safeguards, $controlledRetry);
        };
    }

    private function write(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        RoleOwner $target,
        SessionPolicyChange $change,
        string $requestKey,
        #[SensitiveParameter] SessionAdministrationProof $freshProof,
        SessionPolicySafeguards $safeguards,
        bool $controlledRetry,
    ): string {
        return DB::transaction(function () use ($actor, $session, $secret, $target, $change, $requestKey, $freshProof, $safeguards, $controlledRetry): string {
            // Take the common fence before authority, execution, setting or administrative-path rows.
            SessionSettings::serializePolicy();
            ['permission' => $permission, 'grant' => $grant] = $this->authorization->sessionPolicy($actor, $session, $secret, $change->operation, $target);
            $fingerprint = $change->fingerprint($target->id->value);
            $binding = ConfigurationCommand::writerBinding($actor, $session);

            return $this->execution->execute('security', $change->operation->value, $target->id->value, $requestKey, $fingerprint, $actor->account->value,
                function (string $id) use ($actor, $session, $secret, $target, $change, $fingerprint, $permission, $grant, $freshProof, $safeguards): ExecutionOutcome {
                    $attempt = CanonicalIdentifier::fromString($id);
                    ['proof' => $proof, 'approval' => $approval] = $safeguards->verifyAndConsume(
                        $actor, $session, $secret, $change, $freshProof, $target, $fingerprint, $grant, $attempt,
                    );
                    if (DB::table('mandatory_audit')->where('owner', 'security')->where('facts->configuration_proof', $proof->value)->exists()) {
                        throw new InvalidArgumentException('Session policy proof has already been used.');
                    }
                    $revisions = [];
                    foreach ($change->values as $key => $value) {
                        $revisions[$key] = $this->apply($target, $key, $value, $change, $attempt);
                    }
                    $this->settings->assertAffectedPolicies($target, SessionLedger::applyPolicyDeadlines(...));
                    $this->lockout->assertPreserved();

                    return new ExecutionOutcome($id, [
                        'permission' => $permission->value,
                        'authority_source' => $grant->source,
                        'authority_reference' => $grant->id,
                        'working_context' => $actor->context->value,
                        'configuration_proof' => $proof->value,
                        'configuration_approval' => $approval?->value,
                        'setting_revisions' => $revisions,
                    ]);
                }, $binding, controlledRetry: $controlledRetry, onCommittedReplay: function () use ($actor, $session, $secret, $freshProof, $target, $change, $grant, $requestKey, $safeguards): void {
                    $safeguards->assertFreshProof($actor, $session, $secret, $freshProof);
                    if ($safeguards instanceof DatabaseConfigurationSafeguards) {
                        $safeguards->assertReplay($actor, $session, $secret, new ConfigurationCommand($target, $change), $grant, $requestKey);
                    }
                });
        }, 3);
    }

    private function apply(RoleOwner $target, string $key, int|bool|null $value, SessionPolicyChange $change, CanonicalIdentifier $attempt): int
    {
        $current = $this->settings->current($key, $target);
        if ($change->operation === SessionPolicyOperation::Synchronize) {
            if (! is_int($value)) {
                throw new InvalidArgumentException('Invalid synchronization bound.');
            }

            return $this->synchronization->ensureAbsentOnly(
                'security', $target->id->value.':'.$key, 1,
                static fn (): ?int => $current?->revision,
                function () use ($key, $target, $value, $attempt): void {
                    $this->settings->append($key, $target->id, 0, null, false, $value, $attempt);
                },
            );
        }

        $local = $current?->local_value;
        $eligible = $current->override_eligible ?? false;
        $maximum = $current?->locked_maximum;
        if (($current->revision ?? 0) !== $change->expectedRevisions[$key]) {
            throw new InvalidArgumentException('Stale configuration revision.');
        }

        match ($change->operation) {
            SessionPolicyOperation::Configure => $local = $this->localValue($value, $target, $eligible),
            SessionPolicyOperation::SetLockedMaximum => $maximum = is_int($value) ? $value : throw new InvalidArgumentException('Invalid locked maximum.'),
            SessionPolicyOperation::SetOverrideEligibility => $eligible = $value === true,
            SessionPolicyOperation::RemoveOverride => $local = null,
            default => throw new InvalidArgumentException('Invalid session policy operation.'),
        };

        return $this->settings->append($key, $target->id, $change->expectedRevisions[$key], $local, $eligible, $maximum, $attempt);
    }

    private function localValue(int|bool|null $value, RoleOwner $target, bool $eligible): int
    {
        if (! is_int($value) || ($target->type !== 'main' && ! $eligible)) {
            throw new InvalidArgumentException('Configuration override unavailable.');
        }

        return $value;
    }
}
