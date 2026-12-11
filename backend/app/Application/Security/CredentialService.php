<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

final class CredentialService
{
    public function __construct(private readonly BreachChecker $breaches, private readonly RestrictedProofs $proofs) {}

    public function establish(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        PasswordPolicy $policy,
    ): void {
        $this->store($account, $flow, $secret, $password, $policy, initial: true);
    }

    public function change(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        PasswordPolicy $policy,
    ): void {
        $this->store($account, $flow, $secret, $password, $policy, initial: false);
    }

    private function store(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        PasswordPolicy $policy,
        bool $initial,
    ): void {
        DB::transaction(fn () => $this->requireProof($account, $flow, $secret, $initial));
        if (SecurityAccounts::isProtected($account->value) && $policy->minimum < 15) {
            throw new InvalidArgumentException('Invalid protected password policy.');
        }
        $policy->validate($password);
        if ($this->breaches->isBreached($password) || ! defined('PASSWORD_ARGON2ID')) {
            throw new InvalidArgumentException('Rejected credential.');
        }
        $hash = password_hash($password, PASSWORD_ARGON2ID);

        DB::transaction(function () use ($account, $flow, $secret, $password, $hash, $policy, $initial): void {
            $this->requireProof($account, $flow, $secret, $initial);
            /** @var object{password_hash: ?string, generation: int}|null $identity */
            $identity = DB::table('credential_identities')->where('user_id', $account->value)->lockForUpdate()->first();
            if ($identity === null || ($identity->password_hash === null) !== $initial) {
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
            SecurityAccounts::revokeSessions($account->value, 'Credential changed');
            $this->proofs->close($account->value);
        }, 3);
    }

    private function requireProof(CanonicalIdentifier $account, CanonicalIdentifier $flow, #[SensitiveParameter] string $secret, bool $initial): void
    {
        if ($initial) {
            $this->proofs->requireSetup($account, $flow, $secret);
        } else {
            $this->proofs->requirePasswordChange($account, $flow, $secret);
        }
    }
}
