<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Execution\DomainTransactionBoundary;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\ExecutionTransaction;
use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * Source-owned protected installation attempt lifecycle. It never creates an
 * installed portal, owner, role, credential or provider configuration.
 */
final class ProtectedInstallationAttempt implements ProtectedInstallationAttemptContract
{
    private const OWNER = 'protected-installation';

    private const BEGIN_OPERATION = 'installation.begin';

    private const VERIFY_OPERATION = 'installation.verify';

    public function __construct(
        private readonly DomainTransactionBoundary $transactions,
        private readonly ExecutionTransaction $execution,
        private readonly ProtectedConsoleAuthority $console,
        private readonly DeploymentSecretVerifier $verifier,
    ) {}

    public function begin(
        CanonicalIdentifier $target,
        string $operatorReference,
        string $reason,
        string $requestKey,
        #[SensitiveParameter] string $protectedKey,
        int $lifetimeMinutes = 15,
    ): InstallationAttempt {
        $this->validateReference($operatorReference, 150);
        $this->validateReference($reason, 255);
        $this->validateReference($requestKey, 255);
        $this->validateProtectedKey($protectedKey);
        if ($lifetimeMinutes < 1 || $lifetimeMinutes > 15) {
            throw new InvalidArgumentException('Installation secret lifetime is unavailable.');
        }
        $this->console->assertAuthorized($target, ProtectedConsolePurpose::MainPortalInstallation);

        $secret = bin2hex(random_bytes(32));
        $secretId = CanonicalIdentifier::generate();
        $issuedAt = CarbonImmutable::now();
        $expiresAt = $issuedAt->addMinutes($lifetimeMinutes);
        $fingerprint = hash('sha256', json_encode([
            'target' => $target->value, 'operator' => $operatorReference, 'reason' => $reason,
            'lifetime' => $lifetimeMinutes,
        ], JSON_THROW_ON_ERROR));
        $binding = hash('sha256', json_encode([
            'target' => $target->value, 'operator' => $operatorReference, 'reason' => $reason,
        ], JSON_THROW_ON_ERROR));
        $issued = null;

        $outcome = $this->execution->execute(
            self::OWNER,
            self::BEGIN_OPERATION,
            $target->value,
            $requestKey,
            $fingerprint,
            $operatorReference,
            function (string $attemptId) use ($target, $operatorReference, $reason, $secret, $secretId, $issuedAt, $expiresAt,
                $protectedKey, &$issued): ExecutionOutcome {
                return $this->transactions->protectedInstallation(function () use ($target, $operatorReference, $reason, $secret,
                    $secretId, $issuedAt, $expiresAt, $protectedKey, &$issued): ExecutionOutcome {
                    // INS.R001: once the singleton Main Portal identity exists, no new
                    // installation secret may be issued for any target.
                    if (DB::table('main_portal_identity')->exists()) {
                        return new ExecutionOutcome('rejected:singleton', [
                            'target' => $target->value, 'operator_reference' => $operatorReference,
                            'reason' => $reason, 'outcome' => 'unavailable', 'state' => 'installed',
                        ]);
                    }

                    /** @var object{state:string,generation:int|string,blocked_until:?string}|null $control */
                    $control = DB::table('installation_controls')->where('target_id', $target->value)->lockForUpdate()->first();
                    if ($control === null) {
                        DB::table('installation_controls')->insert([
                            'target_id' => $target->value, 'state' => 'uninitialized', 'generation' => 1,
                            'created_at' => $issuedAt, 'updated_at' => $issuedAt,
                        ]);
                        /** @var object{state:string,generation:int|string,blocked_until:?string}|null $control */
                        $control = DB::table('installation_controls')->where('target_id', $target->value)->lockForUpdate()->first();
                    }
                    if ($control === null || $control->state !== 'uninitialized'
                        || ($control->blocked_until !== null && $issuedAt->lt(CarbonImmutable::parse($control->blocked_until)))) {
                        return new ExecutionOutcome('rejected:unavailable', [
                            'target' => $target->value, 'operator_reference' => $operatorReference,
                            'reason' => $reason, 'outcome' => 'unavailable',
                            'state' => $control === null ? 'uninitialized' : $control->state,
                        ]);
                    }
                    if (DB::table('deployment_secrets')->where('target_id', $target->value)->where('state', 'issued')->exists()) {
                        return new ExecutionOutcome('rejected:secret-issued', [
                            'target' => $target->value, 'operator_reference' => $operatorReference,
                            'reason' => $reason, 'outcome' => 'unavailable', 'state' => 'preparing',
                        ]);
                    }

                    $generation = (int) $control->generation + 1;
                    DB::table('installation_controls')->where('target_id', $target->value)->update([
                        'state' => 'preparing', 'generation' => $generation,
                        'operator_reference' => $operatorReference, 'blocked_until' => null,
                        'installed_at' => null, 'updated_at' => $issuedAt,
                    ]);
                    DB::table('deployment_secrets')->insert([
                        'id' => $secretId->value, 'target_id' => $target->value, 'generation' => $generation,
                        'operator_reference' => $operatorReference,
                        'verifier_reference' => $this->verifier->issueVerifier($secret, $protectedKey),
                        'state' => 'issued', 'issued_at' => $issuedAt, 'expires_at' => $expiresAt,
                    ]);
                    $issued = new InstallationAttempt($target, $secretId->value, $generation, $secret, $expiresAt);

                    return new ExecutionOutcome($secretId->value, [
                        'target' => $target->value, 'generation' => $generation, 'operator_reference' => $operatorReference,
                        'reason' => $reason, 'state' => 'preparing',
                    ]);
                });
            },
            requestBinding: $binding,
        );

        if (str_starts_with($outcome, 'rejected:')) {
            throw new InvalidArgumentException($outcome === 'rejected:secret-issued'
                ? 'Installation secret is already issued.'
                : 'Installation attempt is unavailable.');
        }

        if (! $issued instanceof InstallationAttempt) {
            throw new InvalidArgumentException('Installation attempt replay cannot disclose a secret.');
        }

        return $issued;
    }

    public function verify(
        CanonicalIdentifier $target,
        string $operatorReference,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $protectedKey,
        ?string $reason = null,
        ?string $requestKey = null,
    ): InstallationSecretVerification {
        $this->validateReference($operatorReference, 150);
        $this->validateProtectedKey($protectedKey);
        $reason ??= 'Protected installation secret verification';
        $requestKey ??= 'verify-'.CanonicalIdentifier::generate()->value;
        $this->validateReference($reason, 255);
        $this->validateReference($requestKey, 255);
        $this->console->assertAuthorized($target, ProtectedConsolePurpose::MainPortalInstallation);

        $secretDigest = hash('sha256', $secret);
        $fingerprint = hash('sha256', json_encode([
            'target' => $target->value, 'operator' => $operatorReference,
            'secret_digest' => $secretDigest, 'reason' => $reason,
        ], JSON_THROW_ON_ERROR));
        $binding = hash('sha256', json_encode([
            'target' => $target->value, 'operator' => $operatorReference,
        ], JSON_THROW_ON_ERROR));

        $outcome = $this->execution->execute(
            self::OWNER,
            self::VERIFY_OPERATION,
            $target->value,
            $requestKey,
            $fingerprint,
            $operatorReference,
            function () use ($target, $operatorReference, $secret, $protectedKey, $reason): ExecutionOutcome {
                return $this->transactions->protectedInstallation(function () use ($target, $operatorReference, $secret,
                    $protectedKey, $reason): ExecutionOutcome {
                    $now = CarbonImmutable::now();
                    /** @var object{state:string,generation:int|string,blocked_until:?string}|null $control */
                    $control = DB::table('installation_controls')->where('target_id', $target->value)->lockForUpdate()->first();
                    if ($control === null || $control->state !== 'preparing'
                        || ($control->blocked_until !== null && $now->lt(CarbonImmutable::parse($control->blocked_until)))) {
                        return new ExecutionOutcome('rejected:unavailable', [
                            'target' => $target->value, 'operator_reference' => $operatorReference,
                            'reason' => $reason, 'outcome' => 'unavailable', 'state' => 'uninitialized',
                        ]);
                    }
                    /** @var object{id:string,generation:int|string,operator_reference:string,verifier_reference:?string,state:string,expires_at:string,wrong_attempts:int|string}|null $row */
                    $row = DB::table('deployment_secrets')->where('target_id', $target->value)
                        ->where('generation', $control->generation)->where('state', 'issued')->lockForUpdate()->first();
                    if ($row === null || $row->operator_reference !== $operatorReference) {
                        return new ExecutionOutcome('rejected:unavailable', [
                            'target' => $target->value, 'operator_reference' => $operatorReference,
                            'reason' => $reason, 'outcome' => 'unavailable', 'state' => $control->state,
                        ]);
                    }
                    $baseFacts = [
                        'target' => $target->value, 'operator_reference' => $operatorReference,
                        'secret_id' => $row->id, 'generation' => (int) $row->generation,
                        'reason' => $reason,
                    ];
                    if ($now->gte(CarbonImmutable::parse($row->expires_at))) {
                        DB::table('deployment_secrets')->where('id', $row->id)->update([
                            'state' => 'expired', 'verifier_reference' => null,
                        ]);
                        InstallationOwnerRecords::closeForAttempt($target, $row->id, (int) $row->generation);
                        DB::table('installation_controls')->where('target_id', $target->value)->update([
                            'state' => 'uninitialized', 'operator_reference' => null, 'updated_at' => $now,
                        ]);

                        return new ExecutionOutcome('rejected:expired', [...$baseFacts,
                            'outcome' => 'expired', 'state' => 'uninitialized']);
                    }
                    if (! is_string($row->verifier_reference) || ! $this->verifier->matches($secret, $protectedKey, $row->verifier_reference)) {
                        $attempts = (int) $row->wrong_attempts + 1;
                        if ($attempts >= 5) {
                            DB::table('deployment_secrets')->where('id', $row->id)->update([
                                'state' => 'revoked', 'verifier_reference' => null, 'wrong_attempts' => 5,
                            ]);
                            InstallationOwnerRecords::closeForAttempt($target, $row->id, (int) $row->generation);
                            DB::table('installation_controls')->where('target_id', $target->value)->update([
                                'state' => 'uninitialized', 'operator_reference' => null,
                                'blocked_until' => $now->addHour(), 'updated_at' => $now,
                            ]);
                        } else {
                            DB::table('deployment_secrets')->where('id', $row->id)->update(['wrong_attempts' => $attempts]);
                        }
                        $state = $attempts >= 5 ? 'revoked' : 'invalid';

                        return new ExecutionOutcome('rejected:'.$state, [...$baseFacts,
                            'outcome' => $state, 'state' => $attempts >= 5 ? 'uninitialized' : 'preparing',
                            'wrong_attempts' => $attempts]);
                    }

                    return new ExecutionOutcome('verified:'.$row->id.':'.$row->generation, [...$baseFacts,
                        'outcome' => 'verified', 'state' => 'preparing']);
                });
            },
            requestBinding: $binding,
        );

        if (! str_starts_with($outcome, 'verified:')) {
            throw new InvalidArgumentException('Installation secret verification failed.');
        }

        [, $secretId, $generation] = explode(':', $outcome, 3);

        return new InstallationSecretVerification($target, $secretId, (int) $generation, $operatorReference);
    }

    /** Read-only status for the authorized protected console; no secret material is returned. */
    public function status(CanonicalIdentifier $target): InstallationAttemptStatus
    {
        $this->console->assertAuthorized($target, ProtectedConsolePurpose::MainPortalInstallation);

        return $this->transactions->protectedInstallation(function () use ($target): InstallationAttemptStatus {
            /** @var object{state:string,generation:int|string,blocked_until:?string}|null $control */
            $control = DB::table('installation_controls')->where('target_id', $target->value)
                ->sharedLock()->first(['state', 'generation', 'blocked_until']);
            if ($control === null) {
                return new InstallationAttemptStatus($target, 'uninitialized', 0, null, null, 0, null);
            }

            /** @var object{state:string,expires_at:string,wrong_attempts:int|string}|null $secret */
            $secret = DB::table('deployment_secrets')->where('target_id', $target->value)
                ->where('generation', $control->generation)->sharedLock()
                ->first(['state', 'expires_at', 'wrong_attempts']);

            return new InstallationAttemptStatus(
                $target,
                $control->state,
                (int) $control->generation,
                $secret?->state,
                $secret === null ? null : CarbonImmutable::parse($secret->expires_at),
                $secret === null ? 0 : (int) $secret->wrong_attempts,
                $control->blocked_until === null ? null : CarbonImmutable::parse($control->blocked_until),
            );
        });
    }

    /** Abort only a Preparing attempt; it never reopens an Installed target. */
    public function abort(CanonicalIdentifier $target, string $operatorReference, string $reason, string $requestKey): void
    {
        $this->validateReference($operatorReference, 150);
        $this->validateReference($reason, 255);
        $this->validateReference($requestKey, 255);
        $this->console->assertAuthorized($target, ProtectedConsolePurpose::MainPortalInstallation);
        $now = CarbonImmutable::now();
        $fingerprint = hash('sha256', json_encode([
            'target' => $target->value, 'operator' => $operatorReference, 'reason' => $reason,
        ], JSON_THROW_ON_ERROR));
        $binding = hash('sha256', json_encode([
            'target' => $target->value, 'operator' => $operatorReference,
        ], JSON_THROW_ON_ERROR));

        $outcome = $this->execution->execute(
            self::OWNER,
            'installation.abort',
            $target->value,
            $requestKey,
            $fingerprint,
            $operatorReference,
            function () use ($target, $operatorReference, $reason, $now): ExecutionOutcome {
                return $this->transactions->protectedInstallation(function () use ($target, $operatorReference, $reason, $now): ExecutionOutcome {
                    $control = DB::table('installation_controls')->where('target_id', $target->value)->lockForUpdate()->first();
                    if ($control === null || $control->state !== 'preparing' || $control->operator_reference !== $operatorReference) {
                        return new ExecutionOutcome('rejected:unavailable', [
                            'target' => $target->value, 'operator_reference' => $operatorReference,
                            'reason' => $reason, 'outcome' => 'unavailable',
                            'state' => $control === null ? 'uninitialized' : $control->state,
                        ]);
                    }
                    $secret = DB::table('deployment_secrets')->where('target_id', $target->value)
                        ->where('state', 'issued')->lockForUpdate()->first(['id', 'generation']);
                    if ($secret !== null) {
                        DB::table('deployment_secrets')->where('id', $secret->id)->update([
                            'state' => 'revoked', 'verifier_reference' => null,
                        ]);
                        InstallationOwnerRecords::closeForAttempt($target, DatabaseRow::string($secret, 'id'), DatabaseRow::integer($secret, 'generation'));
                    }
                    DB::table('installation_controls')->where('target_id', $target->value)->update([
                        'state' => 'uninitialized', 'operator_reference' => null, 'installed_at' => null, 'updated_at' => $now,
                    ]);

                    return new ExecutionOutcome($target->value, [
                        'target' => $target->value, 'operator_reference' => $operatorReference,
                        'reason' => $reason, 'state' => 'uninitialized',
                    ]);
                });
            },
            requestBinding: $binding,
        );

        if ($outcome === 'rejected:unavailable') {
            throw new InvalidArgumentException('Installation abort is unavailable.');
        }
    }

    /** Reconciles one expired Preparing attempt without installing or reopening it. */
    public function reconcileExpired(CanonicalIdentifier $target, string $operatorReference, string $reason, string $requestKey): void
    {
        $this->validateReference($operatorReference, 150);
        $this->validateReference($reason, 255);
        $this->validateReference($requestKey, 255);
        $this->console->assertAuthorized($target, ProtectedConsolePurpose::MainPortalInstallation);
        $now = CarbonImmutable::now();
        $fingerprint = hash('sha256', json_encode([
            'target' => $target->value, 'operator' => $operatorReference, 'reason' => $reason,
        ], JSON_THROW_ON_ERROR));
        $binding = hash('sha256', json_encode([
            'target' => $target->value, 'operator' => $operatorReference,
        ], JSON_THROW_ON_ERROR));

        $outcome = $this->execution->execute(
            self::OWNER,
            'installation.reconcile-expired',
            $target->value,
            $requestKey,
            $fingerprint,
            $operatorReference,
            function () use ($target, $operatorReference, $reason, $now): ExecutionOutcome {
                return $this->transactions->protectedInstallation(function () use ($target, $operatorReference, $reason, $now): ExecutionOutcome {
                    $control = DB::table('installation_controls')->where('target_id', $target->value)->lockForUpdate()->first();
                    if ($control === null || $control->state !== 'preparing' || $control->operator_reference !== $operatorReference) {
                        return new ExecutionOutcome('rejected:unavailable', [
                            'target' => $target->value, 'operator_reference' => $operatorReference,
                            'reason' => $reason, 'outcome' => 'unavailable',
                            'state' => $control === null ? 'uninitialized' : $control->state,
                            'secret_state' => 'unknown',
                        ]);
                    }
                    $secret = DB::table('deployment_secrets')->where('target_id', $target->value)
                        ->where('generation', $control->generation)->where('state', 'issued')->lockForUpdate()->first();
                    if ($secret === null || $now->lt(CarbonImmutable::parse(DatabaseRow::string($secret, 'expires_at')))) {
                        return new ExecutionOutcome('rejected:unavailable', [
                            'target' => $target->value, 'operator_reference' => $operatorReference,
                            'reason' => $reason, 'outcome' => 'unavailable',
                            'state' => $control->state, 'secret_state' => $secret === null ? 'missing' : 'issued',
                        ]);
                    }

                    $secretId = DatabaseRow::string($secret, 'id');
                    $secretGeneration = DatabaseRow::integer($secret, 'generation');
                    DB::table('deployment_secrets')->where('id', $secretId)->update([
                        'state' => 'expired', 'verifier_reference' => null,
                    ]);
                    InstallationOwnerRecords::closeForAttempt($target, $secretId, $secretGeneration);
                    DB::table('installation_controls')->where('target_id', $target->value)->update([
                        'state' => 'uninitialized', 'operator_reference' => null, 'installed_at' => null, 'updated_at' => $now,
                    ]);

                    return new ExecutionOutcome($target->value, [
                        'target' => $target->value, 'operator_reference' => $operatorReference,
                        'reason' => $reason, 'state' => 'uninitialized',
                    ]);
                });
            },
            requestBinding: $binding,
        );

        if ($outcome === 'rejected:unavailable') {
            throw new InvalidArgumentException('Expired installation reconciliation is unavailable.');
        }
    }

    private function validateReference(string $value, int $maxLength): void
    {
        if (trim($value) === '' || strlen($value) > $maxLength) {
            throw new InvalidArgumentException('Installation reference is unavailable.');
        }
    }

    private function validateProtectedKey(string $key): void
    {
        if ($key === '') {
            throw new InvalidArgumentException('Installation verifier key is unavailable.');
        }
    }
}
