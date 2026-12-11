<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\DataGovernance\CredentialCleanup;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** Non-serving restricted proof ledger. The owning operation qualifies issuance and dispatch. */
final class RestrictedProofs
{
    public function __construct(
        private readonly SecretVerifier $verifiers,
        private readonly DeliveredOtp $otp,
        private readonly SessionPolicy $policy = new SessionPolicy,
    ) {}

    /**
     * Called by the authorized ordinary provisioning operation with its resolved effective mode.
     *
     * @return array{id: CanonicalIdentifier, secret: string, temporary: ?string}
     */
    public function beginSetup(CanonicalIdentifier $account, string $mode): array
    {
        if (! in_array($mode, ['otp', 'temporary', 'both'], true)) {
            throw new InvalidArgumentException('Setup policy unavailable.');
        }

        return DB::transaction(function () use ($account, $mode): array {
            $user = SecurityAccounts::lock($account);
            if ($user->state !== 'Pending Verification' || SecurityAccounts::isProtected($user->id)) {
                throw new InvalidArgumentException('Initial setup unavailable.');
            }
            /** @var object{password_hash: ?string, generation: int}|null $credential */
            $credential = DB::table('credential_identities')->where('user_id', $user->id)->first();
            if ($credential === null || $credential->password_hash !== null) {
                throw new InvalidArgumentException('Initial setup unavailable.');
            }
            $temporary = $mode === 'otp' ? null : bin2hex(random_bytes(16));
            $flow = $this->issue($user->id, 'initial-setup', $credential->generation, $mode, $temporary);

            return [...$flow, 'temporary' => $temporary];
        }, 3);
    }

    public function issueSetupOtp(CanonicalIdentifier $account, CanonicalIdentifier $flow, #[SensitiveParameter] string $secret): string
    {
        return DB::transaction(function () use ($account, $flow, $secret): ?string {
            $row = $this->locked($account, $flow, $secret, 'initial-setup');
            if ($row->mode === 'temporary' || $row->otp_verified) {
                throw new InvalidArgumentException('OTP not applicable.');
            }

            return $this->otp->issue($account, 'initial-setup', $flow->value);
        }, 3) ?? throw new InvalidArgumentException('OTP allowance exhausted.');
    }

    public function proveSetup(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] ?string $otp,
        #[SensitiveParameter] ?string $temporary,
    ): bool {
        return DB::transaction(function () use ($account, $flow, $secret, $otp, $temporary): bool {
            $row = $this->locked($account, $flow, $secret, 'initial-setup');
            $otpVerified = $row->otp_verified || ($row->mode !== 'temporary' && $otp !== null
                && $this->otp->verify($account, 'initial-setup', $otp, $flow->value));
            $temporaryVerified = $row->temporary_verified || ($temporary !== null && $row->temporary_verifier !== null
                && $this->verifiers->matches('temporary:'.$flow->value, $temporary, $row->temporary_verifier));
            DB::table('restricted_security_flows')->where('id', $flow->value)->update([
                'otp_verified' => $otpVerified,
                'temporary_verified' => $temporaryVerified,
                'temporary_verifier' => $temporaryVerified ? null : $row->temporary_verifier,
            ]);

            return $this->setupSatisfied($row->mode, $otpVerified, $temporaryVerified);
        }, 3);
    }

    /** @return array{id: CanonicalIdentifier, secret: string} */
    public function beginEnrollment(CanonicalIdentifier $account, #[SensitiveParameter] string $password): array
    {
        return DB::transaction(function () use ($account, $password): array {
            $user = SecurityAccounts::lock($account);
            /** @var object{password_hash: ?string, generation: int}|null $credential */
            $credential = DB::table('credential_identities')->where('user_id', $user->id)->first();
            if (! in_array($user->state, ['Pending Verification', 'Active'], true)
                || $credential?->password_hash === null || ! password_verify($password, $credential->password_hash)
                || DB::table('totp_authenticators')->where('user_id', $user->id)->exists()) {
                throw new InvalidArgumentException('Enrollment unavailable.');
            }

            return $this->issue($user->id, 'mfa-enrollment', $credential->generation);
        }, 3);
    }

    /** @return array{id: CanonicalIdentifier, secret: string} */
    public function beginPasswordChange(
        CanonicalIdentifier $account,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode,
        TotpAuthenticator $totp,
    ): array {
        $flow = DB::transaction(function () use ($account, $password, $mfaCode, $totp): ?array {
            $user = SecurityAccounts::lock($account);
            /** @var object{password_hash: ?string, generation: int}|null $credential */
            $credential = DB::table('credential_identities')->where('user_id', $user->id)->first();
            if ($user->state !== 'Active' || $credential?->password_hash === null
                || ! password_verify($password, $credential->password_hash)) {
                return null;
            }
            $hasMfa = DB::table('totp_authenticators')->where('user_id', $user->id)->exists();
            if (($hasMfa || $this->policy->mandatoryMfa || SecurityAccounts::isProtected($user->id))
                && (! $hasMfa || $mfaCode === null || ! $totp->challenge($account, $mfaCode))) {
                return null;
            }

            return $this->issue($user->id, 'password-change', $credential->generation);
        }, 3);

        return $flow ?? throw new InvalidArgumentException('Credential change unavailable.');
    }

    public function requirePasswordChange(CanonicalIdentifier $account, CanonicalIdentifier $flow, #[SensitiveParameter] string $secret): void
    {
        $this->locked($account, $flow, $secret, 'password-change');
    }

    /** @return array{id: CanonicalIdentifier, secret: string} */
    public function beginAuthenticatorMaintenance(
        CanonicalIdentifier $account,
        string $purpose,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] string $code,
        TotpAuthenticator $totp,
    ): array {
        if (! in_array($purpose, ['mfa-replacement', 'mfa-disable'], true)) {
            throw new InvalidArgumentException('Invalid authenticator purpose.');
        }

        $flow = DB::transaction(function () use ($account, $purpose, $password, $code, $totp): ?array {
            $user = SecurityAccounts::lock($account);
            /** @var object{password_hash: ?string, generation: int}|null $credential */
            $credential = DB::table('credential_identities')->where('user_id', $user->id)->first();
            if ($user->state !== 'Active' || ($purpose === 'mfa-disable' && $this->requiresMfa($account))
                || $credential?->password_hash === null || ! password_verify($password, $credential->password_hash)
                || ! $totp->challenge($account, $code)) {
                return null;
            }

            return $this->issue($user->id, $purpose, $credential->generation);
        }, 3);

        return $flow ?? throw new InvalidArgumentException('Authenticator maintenance unavailable.');
    }

    private function requiresMfa(CanonicalIdentifier $account): bool
    {
        return $this->policy->mandatoryMfa || SecurityAccounts::isProtected($account->value);
    }

    public function requireAuthenticatorMaintenance(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $secret,
        string $purpose,
    ): void {
        $this->locked($account, $flow, $secret, $purpose);
        if ($purpose === 'mfa-disable' && $this->requiresMfa($account)) {
            throw new InvalidArgumentException('Mandatory authenticator cannot be disabled.');
        }
    }

    /** Validate inside the same transaction as the credential write. */
    public function requireSetup(CanonicalIdentifier $account, CanonicalIdentifier $flow, #[SensitiveParameter] string $secret): void
    {
        $row = $this->locked($account, $flow, $secret, 'initial-setup');
        if (! $this->setupSatisfied($row->mode, $row->otp_verified, $row->temporary_verified)) {
            throw new InvalidArgumentException('Incomplete setup proof.');
        }
    }

    public function requireEnrollment(CanonicalIdentifier $account, CanonicalIdentifier $flow, #[SensitiveParameter] string $secret): void
    {
        $this->locked($account, $flow, $secret, 'mfa-enrollment');
    }

    /** Preserve nonsecret flow evidence while invalidating verifier material. */
    public function close(string $user, ?string $purpose = null): void
    {
        $flows = DB::table('restricted_security_flows')->where('user_id', $user)->whereNull('ended_at');
        if ($purpose !== null) {
            $flows->where('purpose', $purpose);
        }
        $flows->update(['ended_at' => now(), 'secret_verifier' => str_repeat('0', 64), 'temporary_verifier' => null]);
        if ($purpose === null || $purpose === 'initial-setup') {
            DB::table('otp_issues')->where('user_id', $user)->where('purpose', 'initial-setup')
                ->whereNull('consumed_at')->update(['consumed_at' => now(), 'verifier' => str_repeat('0', 64)]);
        }
    }

    private function setupSatisfied(?string $mode, bool $otp, bool $temporary): bool
    {
        return match ($mode) {
            'otp' => $otp,
            'temporary' => $temporary,
            'both' => $otp && $temporary,
            default => false,
        };
    }

    /** @return array{id: CanonicalIdentifier, secret: string} */
    private function issue(string $user, string $purpose, int $generation, ?string $mode = null, #[SensitiveParameter] ?string $temporary = null): array
    {
        $binding = SecurityAccounts::binding($user);
        $this->close($user, $purpose);
        $id = CanonicalIdentifier::generate();
        $secret = bin2hex(random_bytes(32));
        DB::table('restricted_security_flows')->insert([
            'id' => $id->value, 'user_id' => $user, 'purpose' => $purpose,
            'context_kind' => $binding['kind'], 'business_id' => $binding['business'],
            'secret_verifier' => $this->verifiers->digest($purpose.':'.$id->value, $secret),
            'credential_generation' => $generation, 'mode' => $mode,
            'temporary_verifier' => $temporary === null ? null : $this->verifiers->digest('temporary:'.$id->value, $temporary),
            'expires_at' => now()->addMinutes($purpose === 'initial-setup' ? 15 : 5), 'created_at' => now(),
        ]);

        return ['id' => $id, 'secret' => $secret];
    }

    /** @return object{mode: ?string, otp_verified: bool, temporary_verified: bool, temporary_verifier: ?string} */
    private function locked(CanonicalIdentifier $account, CanonicalIdentifier $flow, #[SensitiveParameter] string $secret, string $purpose): object
    {
        $user = SecurityAccounts::lock($account);
        $binding = SecurityAccounts::binding($user->id);
        /** @var object{mode: ?string, otp_verified: bool, temporary_verified: bool, temporary_verifier: ?string, ended_at: ?string, expires_at: string, secret_verifier: string, credential_generation: int}|null $row */
        $row = DB::table('restricted_security_flows')->where('id', $flow->value)->where('user_id', $user->id)
            ->where('purpose', $purpose)->where('context_kind', $binding['kind'])->where('business_id', $binding['business'])
            ->lockForUpdate()->first();
        $generation = DB::table('credential_identities')->where('user_id', $user->id)->value('generation');
        $eligible = match ($purpose) {
            'initial-setup' => $user->state === 'Pending Verification',
            'password-change', 'mfa-replacement', 'mfa-disable' => $user->state === 'Active',
            'mfa-enrollment' => in_array($user->state, ['Pending Verification', 'Active'], true),
            default => false,
        };
        if ($row === null || $row->credential_generation !== $generation
            || ! CredentialCleanup::proofValid($row->ended_at !== null, false, now()->gte(CarbonImmutable::parse($row->expires_at)), $eligible)
            || ! $this->verifiers->matches($purpose.':'.$flow->value, $secret, $row->secret_verifier)) {
            throw new InvalidArgumentException('Restricted proof rejected.');
        }

        return $row;
    }
}
