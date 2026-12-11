<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class CredentialService
{
    public function __construct(private readonly BreachChecker $breaches) {}

    public function establish(CanonicalIdentifier $account, string $password, PasswordPolicy $policy): void
    {
        $policy->validate($password);
        if ($this->breaches->isBreached($password)) {
            throw new InvalidArgumentException('Rejected credential.');
        }
        if (! defined('PASSWORD_ARGON2ID')) {
            throw new InvalidArgumentException('Adaptive hashing unavailable.');
        }
        DB::transaction(function () use ($account, $password, $policy): void {
            $identity = DB::table('credential_identities')->where('user_id', $account->value)->lockForUpdate()->first();
            if ($identity === null || ! DB::table('user_masters')->where('id', $account->value)
                ->whereNotIn('state', ['Suspended', 'Deactivated', 'Terminated'])->exists()) {
                throw new InvalidArgumentException('Credential subject ineligible.');
            }
            $history = DB::table('password_history')->where('user_id', $account->value)
                ->orderByDesc('created_at')->limit($policy->history)->pluck('hash');
            foreach ($history as $hash) {
                if (is_string($hash) && password_verify($password, $hash)) {
                    throw new InvalidArgumentException('Rejected credential history.');
                }
            }
            $hash = password_hash($password, PASSWORD_ARGON2ID);
            DB::table('credential_identities')->where('user_id', $account->value)->update([
                'password_hash' => $hash, 'established_at' => now(), 'generation' => $identity->generation + 1,
            ]);
            DB::table('password_history')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'user_id' => $account->value,
                'hash' => $hash, 'created_at' => now(),
            ]);
            DB::table('normal_sessions')->whereIn('identity_id', DB::table('account_session_identities')
                ->select('id')->where('user_id', $account->value))->where('state', 'Active')
                ->update(['state' => 'Revoked', 'end_reason' => 'Credential changed', 'ended_at' => now()]);
            DB::table('restricted_security_flows')->where('user_id', $account->value)
                ->whereNull('ended_at')->update(['ended_at' => now()]);
        }, 3);
    }

    public function verify(CanonicalIdentifier $account, string $password): bool
    {
        $hash = DB::table('credential_identities')->where('user_id', $account->value)->value('password_hash');

        return is_string($hash) && password_verify($password, $hash);
    }
}
