<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Installation\ProtectedRecoveryAccess;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

final class CredentialService
{
    public function __construct(
        private readonly BreachChecker $breaches,
        private readonly RestrictedProofs $proofs,
        private readonly PasswordPolicyResolver $policies,
    ) {}

    public function establish(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
    ): void {
        $this->store($account, $flow, $secret, $password, initial: true);
    }

    public function change(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
    ): void {
        $this->store($account, $flow, $secret, $password, initial: false);
    }

    public function recoverPassword(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        PasswordRecoveryBoundary $boundary,
    ): void {
        $this->store($account, $flow, $secret, $password, initial: false, recovery: $boundary);
    }

    public function recoverAdministrativePassword(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        AdministrativeRecoveryCompletion $effects,
        ?ProtectedRecoveryAccess $console = null,
    ): void {
        $this->store($account, $flow, $secret, $password, initial: false, administrative: $effects, console: $console);
    }

    private function store(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        bool $initial,
        ?PasswordRecoveryBoundary $recovery = null,
        ?AdministrativeRecoveryCompletion $administrative = null,
        ?ProtectedRecoveryAccess $console = null,
    ): void {
        DB::transaction(fn () => $this->requireProof($account, $flow, $secret, $initial, $recovery, $administrative !== null, $console));
        $binding = SecurityAccounts::binding($account->value);
        $protectedOwner = SecurityAccounts::isProtected($account->value);
        $scope = CanonicalIdentifier::fromString($binding['business']);
        $policy = $this->policies->passwordPolicy($scope, $protectedOwner);
        $policy->validate($password);
        if ($this->breaches->isBreached($password) || ! defined('PASSWORD_ARGON2ID')) {
            throw new InvalidArgumentException('Rejected credential.');
        }
        $hash = password_hash($password, PASSWORD_ARGON2ID);

        DB::transaction(function () use ($account, $flow, $secret, $password, $hash, $initial, $recovery, $administrative, $console, $scope, $protectedOwner): void {
            if ($recovery !== null || $administrative !== null) {
                SecurityChangeFence::acquire();
            }
            SecurityAccounts::lock($account);
            if (SecurityAccounts::binding($account->value)['business'] !== $scope->value
                || SecurityAccounts::isProtected($account->value) !== $protectedOwner) {
                throw new InvalidArgumentException('Credential context changed.');
            }
            $policy = $this->policies->passwordPolicy($scope, $protectedOwner);
            $policy->validate($password);
            $purpose = $this->requireProof($account, $flow, $secret, $initial, $recovery, $administrative !== null, $console);
            /** @var object{password_hash: ?string, generation: int}|null $identity */
            $identity = DB::table('credential_identities')->where('user_id', $account->value)->lockForUpdate()->first();
            if ($identity === null || ($identity->password_hash === null) !== ($initial || $purpose !== null)) {
                throw new InvalidArgumentException('Credential subject ineligible.');
            }
            $history = DB::table('password_history')->where('user_id', $account->value)
                ->orderByDesc('created_at')->orderByDesc('id')->limit($policy->history)->pluck('hash');
            foreach ($history as $previous) {
                if (is_string($previous) && password_verify($password, $previous)) {
                    throw new InvalidArgumentException('Rejected credential history.');
                }
            }
            DB::table('credential_identities')->where('user_id', $account->value)->update([
                'password_hash' => $hash, 'established_at' => now(), 'generation' => $identity->generation + 1,
            ]);
            DB::table('password_history')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'user_id' => $account->value,
                'hash' => $hash, 'created_at' => now(),
            ]);
            $operation = $initial ? 'initial_setup'
                : ($administrative !== null ? 'administrative_recovery' : ($recovery !== null ? 'self_recovery' : 'password_change'));
            app(CredentialSecurityEventCapture::class)->passwordChanged($account, $flow, $identity->generation + 1, $operation);
            SecurityAccounts::revokeSessions($account->value, $recovery === null && $purpose === null ? 'Credential changed' : 'Credential recovered');
            if ($purpose === AdministrativeRecoveryPurpose::Combined) {
                DB::table('restricted_security_flows')->where('id', $flow->value)->update([
                    'credential_generation' => $identity->generation + 1, 'recovery_password_completed' => true,
                ]);

                return;
            }
            $this->proofs->close($account->value);
            if ($recovery !== null) {
                SecurityAccounts::fenceUserActivations($account->value);
                $recovery->recordPasswordRecovery($account, $flow);
            }
            if ($purpose !== null) {
                $administrative?->completed($account, $flow, $purpose);
            }
        }, 3);
    }

    private function requireProof(CanonicalIdentifier $account, CanonicalIdentifier $flow, #[SensitiveParameter] string $secret, bool $initial, ?PasswordRecoveryBoundary $recovery, bool $administrative, ?ProtectedRecoveryAccess $console): ?AdministrativeRecoveryPurpose
    {
        if ($administrative) {
            return $this->proofs->requireAdministrativePasswordRecovery($account, $flow, $secret, $console);
        }
        if ($initial) {
            $this->proofs->requireSetup($account, $flow, $secret);
        } elseif ($recovery !== null) {
            $channel = $this->proofs->requirePasswordRecovery($account, $flow, $secret);
            $context = SecurityAccounts::binding($account->value);
            if (! $recovery->permitsSelfService($context['kind'], CanonicalIdentifier::fromString($context['business']), $channel)) {
                throw new InvalidArgumentException('Restricted proof rejected.');
            }
        } else {
            $this->proofs->requirePasswordChange($account, $flow, $secret);
        }

        return null;
    }
}
