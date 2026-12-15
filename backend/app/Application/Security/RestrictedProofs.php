<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Installation\ProtectedRecoveryAccess;
use App\Domain\AccountIdentity\AccountState;
use App\Shared\DataGovernance\CredentialCleanup;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use App\Shared\Security\TotpChallengeVerifier;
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
     * @return array{id: CanonicalIdentifier, secret: string, temporary: ?string, mode:string, temporary_password_channel:?string, otp_channel:?string}
     */
    public function beginSetup(CanonicalIdentifier $account): array
    {
        return DB::transaction(function () use ($account): array {
            $user = SecurityAccounts::lock($account);
            if ($user->state !== 'Pending Verification' || SecurityAccounts::isProtected($user->id)) {
                throw new InvalidArgumentException('Initial setup unavailable.');
            }
            /** @var object{password_hash: ?string, generation: int}|null $credential */
            $credential = DB::table('credential_identities')->where('user_id', $user->id)->first();
            if ($credential === null || $credential->password_hash !== null) {
                throw new InvalidArgumentException('Initial setup unavailable.');
            }
            $context = SecurityAccounts::binding($user->id);
            $setup = app(CredentialSetupPolicyResolver::class)->resolveOrdinarySetup(CanonicalIdentifier::fromString($context['business']));
            $mode = $setup['mode'];
            $validityPolicy = app(SetupSessionValidityResolver::class)->policy(CanonicalIdentifier::fromString($context['business']));
            $validity = $validityPolicy['sessionMinutes'];
            $temporaryValidity = $validityPolicy['temporaryPasswordMinutes'];
            if ($validity < 1) {
                throw new InvalidArgumentException('Setup session validity unavailable.');
            }
            $temporary = $mode === 'otp' ? null : bin2hex(random_bytes(16));
            $flow = $this->issue($user->id, 'initial-setup', $credential->generation, $mode, $temporary,
                validityMinutes: $validity, temporaryValidityMinutes: $temporary === null ? null : $temporaryValidity,
                setupPolicy: [
                    'mode' => $mode,
                    'temporaryPasswordChannel' => $setup['temporary_password_channel'],
                    'otpChannel' => $setup['otp_channel'],
                    'sessionMinutes' => $validity,
                    'temporaryPasswordMinutes' => $temporaryValidity,
                ] + $validityPolicy['provenance']);

            return [...$flow, 'temporary' => $temporary, 'mode' => $mode,
                'temporary_password_channel' => $setup['temporary_password_channel'], 'otp_channel' => $setup['otp_channel']];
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
            $temporaryCurrent = $row->temporary_expires_at !== null && now()->lt(CarbonImmutable::parse($row->temporary_expires_at));
            $temporaryVerified = $row->temporary_verified || ($temporaryCurrent && $temporary !== null && $row->temporary_verifier !== null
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
            /** @var object{password_hash: ?string, generation: int, mfa_reenrollment_required: bool}|null $credential */
            $credential = DB::table('credential_identities')->where('user_id', $user->id)->first();
            if (! in_array($user->state, ['Pending Verification', 'Active'], true)
                || $credential?->password_hash === null || $credential->mfa_reenrollment_required || ! password_verify($password, $credential->password_hash)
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
        TotpChallengeVerifier $totp,
    ): array {
        $flow = DB::transaction(function () use ($account, $password, $mfaCode, $totp): ?array {
            $user = SecurityAccounts::lock($account);
            /** @var object{password_hash: ?string, generation: int, mfa_reenrollment_required: bool}|null $credential */
            $credential = DB::table('credential_identities')->where('user_id', $user->id)->first();
            if ($user->state !== 'Active' || $credential?->password_hash === null
                || ! password_verify($password, $credential->password_hash)) {
                return null;
            }
            $hasMfa = DB::table('totp_authenticators')->where('user_id', $user->id)->exists();
            if (($hasMfa || $this->requiresMfa($account))
                && (! $hasMfa || $mfaCode === null || ! $totp->challenge($account, $mfaCode))) {
                return null;
            }

            return $this->issue($user->id, 'password-change', $credential->generation);
        }, 3);

        return $flow ?? throw new InvalidArgumentException('Credential change unavailable.');
    }

    /**
     * Return the same opaque challenge shape for accepted and ineligible requests.
     * The qualified ingress must apply independent pre-lookup request controls.
     *
     * @return array{id: CanonicalIdentifier, secret: string}
     */
    public function requestPasswordRecovery(
        CanonicalIdentifier $business,
        string $contextKind,
        string $userCode,
        string $identifierKind,
        string $identifier,
        PasswordRecoveryBoundary $boundary,
        RecoveryChannel $channel = RecoveryChannel::Email,
    ): array {
        $flow = CanonicalIdentifier::generate();
        try {
            $issued = DB::transaction(function () use ($business, $contextKind, $userCode, $identifierKind, $identifier, $boundary, $flow, $channel): ?array {
                if (! $this->policy->allowsRecoveryChannel($channel) || ! $boundary->permitsSelfService($contextKind, $business, $channel)) {
                    return null;
                }
                $id = DB::table('user_masters')->where('user_code', $userCode)->value('id');
                if (! is_string($id)) {
                    return null;
                }
                $account = CanonicalIdentifier::fromString($id);
                $user = SecurityAccounts::lock($account);
                $destination = SecurityAccounts::recoveryDestination($user, $channel);
                if (! AccountState::from($user->state)->allowsSelfServiceRecovery()
                    || SecurityAccounts::isProtected($user->id) || $destination === null
                    || ! SecurityAccounts::matchesIdentifier($user, $identifierKind, $identifier)
                    || SecurityAccounts::binding($user->id) !== ['kind' => $contextKind, 'business' => $business->value]) {
                    return null;
                }
                /** @var object{password_hash: ?string, generation: int, mfa_reenrollment_required: bool}|null $credential */
                $credential = DB::table('credential_identities')->where('user_id', $id)->first();
                if ($credential?->password_hash === null || $credential->mfa_reenrollment_required) {
                    return null;
                }
                $code = $this->otp->issue($account, 'credential-recovery', $flow->value);
                if ($code === null) {
                    return null;
                }
                $proof = $this->issue($id, 'credential-recovery', $credential->generation, 'self-password', id: $flow, channel: $channel, destination: $destination);
                $boundary->stageOtp($account, $flow, $channel, $destination, $code);

                return $proof;
            }, 3);
        } catch (InvalidArgumentException) {
            $issued = null;
        }

        return $issued ?? ['id' => $flow, 'secret' => bin2hex(random_bytes(32))];
    }

    public function provePasswordRecovery(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $otp,
        #[SensitiveParameter] ?string $mfaCode,
        TotpChallengeVerifier $totp,
    ): bool {
        return DB::transaction(function () use ($account, $flow, $secret, $otp, $mfaCode, $totp): bool {
            $proof = $this->locked($account, $flow, $secret, 'credential-recovery');
            $this->requireCurrentRecoveryDestination($account, $flow, $proof->mode, $proof->recovery_channel, $proof->recovery_destination_verifier);
            $needsMfa = $this->needsRecoveryMfa($account);
            $otpVerified = $proof->otp_verified || $this->otp->verify($account, 'credential-recovery', $otp, $flow->value);
            $mfaVerified = $proof->recovery_mfa_verified || ($otpVerified && $needsMfa && $mfaCode !== null
                && $totp->challenge($account, $mfaCode));
            DB::table('restricted_security_flows')->where('id', $flow->value)->update([
                'otp_verified' => $otpVerified, 'recovery_mfa_verified' => $mfaVerified,
            ]);

            return $otpVerified && (! $needsMfa || $mfaVerified);
        }, 3);
    }

    public function requirePasswordRecovery(CanonicalIdentifier $account, CanonicalIdentifier $flow, #[SensitiveParameter] string $secret): RecoveryChannel
    {
        $proof = $this->locked($account, $flow, $secret, 'credential-recovery');
        $channel = $this->requireCurrentRecoveryDestination($account, $flow, $proof->mode, $proof->recovery_channel, $proof->recovery_destination_verifier);
        if (! $proof->otp_verified
            || ($this->needsRecoveryMfa($account) && ! $proof->recovery_mfa_verified)) {
            throw new InvalidArgumentException('Restricted proof rejected.');
        }

        return $channel;
    }

    private function requireCurrentRecoveryDestination(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        ?string $mode,
        ?string $channelName,
        ?string $verifier,
    ): RecoveryChannel {
        $channel = RecoveryChannel::tryFrom($channelName ?? '');
        if ($mode !== 'self-password' || $channel === null || $verifier === null || ! $this->policy->allowsRecoveryChannel($channel)) {
            throw new InvalidArgumentException('Restricted proof rejected.');
        }
        $destination = SecurityAccounts::recoveryDestination(SecurityAccounts::lock($account), $channel);
        if ($destination === null || ! $this->verifiers->matches('recovery-destination:'.$flow->value, $destination, $verifier)) {
            throw new InvalidArgumentException('Restricted proof rejected.');
        }

        return $channel;
    }

    /** @return array{id: CanonicalIdentifier, secret: string} Called inside the authorized issuance transaction. */
    public function issueAdministrativeRecovery(CanonicalIdentifier $account, AdministrativeRecoveryPurpose $purpose, ?ProtectedRecoveryAccess $console = null): array
    {
        SecurityChangeFence::acquire();
        $console?->assertCurrent($account);
        $user = SecurityAccounts::lock($account);
        /** @var object{password_hash: ?string, generation: int, mfa_reenrollment_required: bool}|null $credential */
        $credential = DB::table('credential_identities')->where('user_id', $user->id)->first();
        $authenticator = DB::table('totp_authenticators')->where('user_id', $user->id);
        if ($credential === null || SecurityAccounts::isProtected($user->id) !== ($console !== null)
            || ! AccountState::from($user->state)->allowsAdministrativeRecovery()
            || ($credential->password_hash === null && ! $purpose->resetsPassword())
            || ($credential->mfa_reenrollment_required && ! $purpose->replacesAuthenticator())
            || ($purpose->replacesAuthenticator() && ! $credential->mfa_reenrollment_required && ! $authenticator->exists())) {
            throw new InvalidArgumentException('Recovery unavailable.');
        }

        $generation = $credential->generation + 1;
        $changes = ['generation' => $generation];
        if ($purpose->resetsPassword()) {
            $changes += ['password_hash' => null, 'established_at' => null];
        }
        if ($purpose->replacesAuthenticator()) {
            $authenticator->delete();
            $changes['mfa_reenrollment_required'] = true;
        }
        DB::table('credential_identities')->where('user_id', $user->id)->update($changes);
        SecurityAccounts::fenceUserActivations($user->id);
        SecurityAccounts::revokeSessions($user->id, 'Administrative recovery');
        $this->close($user->id);

        return $this->issue($user->id, 'credential-recovery', $generation, $purpose->value);
    }

    /** Swap the one-time administrative handover for a restricted session after the independent factors pass. */
    public function proveAdministrativeRecovery(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $temporary,
        #[SensitiveParameter] ?string $password,
        #[SensitiveParameter] ?string $mfaCode,
        TotpChallengeVerifier $totp,
        ?ProtectedRecoveryAccess $console = null,
    ): ?string {
        return DB::transaction(function () use ($account, $flow, $temporary, $password, $mfaCode, $totp, $console): ?string {
            $row = $this->locked($account, $flow, $temporary, 'credential-recovery', $console);
            $mode = AdministrativeRecoveryPurpose::tryFrom($row->mode ?? '');
            if ($mode === null || $row->temporary_verified || $row->failures >= 5) {
                throw new InvalidArgumentException('Restricted proof rejected.');
            }
            if ($mode === AdministrativeRecoveryPurpose::Authenticator) {
                $hash = DB::table('credential_identities')->where('user_id', $account->value)->value('password_hash');
                if (! is_string($hash) || $password === null || ! password_verify($password, $hash)) {
                    DB::table('restricted_security_flows')->where('id', $flow->value)->increment('failures');
                    if ($row->failures === 4) {
                        $this->invalidateRecovery($account->value);
                    }

                    return null;
                }
            }
            if ($mode === AdministrativeRecoveryPurpose::Password && $this->needsRecoveryMfa($account)
                && ($mfaCode === null || ! $totp->challenge($account, $mfaCode))) {
                return null;
            }
            $secret = bin2hex(random_bytes(32));
            DB::table('restricted_security_flows')->where('id', $flow->value)->update([
                'secret_verifier' => $this->verifiers->digest('credential-recovery:'.$flow->value, $secret),
                'temporary_verified' => true,
            ]);

            return $secret;
        }, 3);
    }

    public function requireAdministrativePasswordRecovery(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $secret,
        ?ProtectedRecoveryAccess $console = null,
    ): AdministrativeRecoveryPurpose {
        $row = $this->locked($account, $flow, $secret, 'credential-recovery', $console);
        $purpose = AdministrativeRecoveryPurpose::tryFrom($row->mode ?? '');
        if ($purpose === null || ! $purpose->resetsPassword() || ! $row->temporary_verified || $row->recovery_password_completed) {
            throw new InvalidArgumentException('Restricted proof rejected.');
        }

        return $purpose;
    }

    public function requireAuthenticatorRecovery(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $secret,
        ?ProtectedRecoveryAccess $console = null,
    ): AdministrativeRecoveryPurpose {
        $row = $this->locked($account, $flow, $secret, 'credential-recovery', $console);
        $purpose = AdministrativeRecoveryPurpose::tryFrom($row->mode ?? '');
        if ($purpose === null || ! $purpose->replacesAuthenticator() || ! $row->temporary_verified
            || ($purpose->resetsPassword() && ! $row->recovery_password_completed)
            || ! $this->requiresReenrollment($account)) {
            throw new InvalidArgumentException('Restricted proof rejected.');
        }

        return $purpose;
    }

    public function requiresReenrollment(CanonicalIdentifier $account): bool
    {
        return DB::table('credential_identities')->where('user_id', $account->value)
            ->where('mfa_reenrollment_required', true)->exists();
    }

    private function needsRecoveryMfa(CanonicalIdentifier $account): bool
    {
        return $this->requiresMfa($account) || DB::table('totp_authenticators')->where('user_id', $account->value)->exists();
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
        TotpChallengeVerifier $totp,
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
        $context = SecurityAccounts::binding($account->value);

        return app(MandatoryMfaPolicyResolver::class)->mandatoryMfa(CanonicalIdentifier::fromString($context['business']))
            || $this->policy->mandatoryMfa || SecurityAccounts::isProtected($account->value);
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

    /** Expiry is effective at its deadline, with cleanup fenced to the exact still-open recovery. */
    public function expireRecovery(CanonicalIdentifier $account, CanonicalIdentifier $flow): bool
    {
        return DB::transaction(function () use ($account, $flow): bool {
            SecurityAccounts::lock($account);
            $at = now();
            $expired = DB::table('restricted_security_flows')->where('user_id', $account->value)
                ->where('id', $flow->value)->where('purpose', 'credential-recovery')->whereNull('ended_at')
                ->where('expires_at', '<=', $at)->update([
                    'ended_at' => $at, 'secret_verifier' => str_repeat('0', 64), 'temporary_verifier' => null,
                ]);
            if ($expired === 0) {
                return false;
            }

            DB::table('otp_issues')->where('user_id', $account->value)->where('purpose', 'credential-recovery')
                ->whereNull('consumed_at')->update(['consumed_at' => $at, 'verifier' => str_repeat('0', 64)]);

            return true;
        }, 3);
    }

    /** Called with the exact account locked when independent identity or credential facts change. */
    public function invalidateRecovery(string $account): void
    {
        $this->close($account, 'credential-recovery');
        DB::table('otp_issues')->where('user_id', $account)->where('purpose', 'credential-recovery')
            ->whereNull('consumed_at')->update(['consumed_at' => now(), 'verifier' => str_repeat('0', 64)]);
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
            DB::table('otp_issues')->where('user_id', $user)->whereIn('purpose', $purpose === null ? ['initial-setup', 'credential-recovery'] : ['initial-setup'])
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

    /**
     * @param  array<string, mixed>|null  $setupPolicy
     * @return array{id: CanonicalIdentifier, secret: string}
     */
    private function issue(string $user, string $purpose, int $generation, ?string $mode = null, #[SensitiveParameter] ?string $temporary = null, ?CanonicalIdentifier $id = null, ?RecoveryChannel $channel = null, ?string $destination = null, ?int $validityMinutes = null, ?int $temporaryValidityMinutes = null, ?array $setupPolicy = null): array
    {
        $binding = SecurityAccounts::binding($user);
        $this->close($user, $purpose);
        $id ??= CanonicalIdentifier::generate();
        $secret = bin2hex(random_bytes(32));
        $issuedAt = now();
        DB::table('restricted_security_flows')->insert([
            'id' => $id->value, 'user_id' => $user, 'purpose' => $purpose,
            'context_kind' => $binding['kind'], 'business_id' => $binding['business'],
            'secret_verifier' => $this->verifiers->digest($purpose.':'.$id->value, $secret),
            'credential_generation' => $generation, 'mode' => $mode, 'recovery_channel' => $channel?->value,
            'recovery_destination_verifier' => $destination === null ? null : $this->verifiers->digest('recovery-destination:'.$id->value, $destination),
            'temporary_verifier' => $temporary === null ? null : $this->verifiers->digest('temporary:'.$id->value, $temporary),
            'expires_at' => $issuedAt->copy()->addMinutes(match ($purpose) {
                'initial-setup' => $validityMinutes ?? throw new InvalidArgumentException('Setup session validity unavailable.'),
                'credential-recovery' => $this->policy->recoveryMinutes,
                default => 5,
            }), 'temporary_expires_at' => $temporary === null ? null : $issuedAt->copy()->addMinutes(
                $temporaryValidityMinutes ?? throw new InvalidArgumentException('Temporary Password validity unavailable.')),
            'setup_policy' => $setupPolicy === null ? null : json_encode($setupPolicy, JSON_THROW_ON_ERROR),
            'created_at' => $issuedAt,
        ]);

        return ['id' => $id, 'secret' => $secret];
    }

    /** @return object{mode: ?string, otp_verified: bool, temporary_verified: bool, recovery_mfa_verified: bool, recovery_password_completed: bool, recovery_channel: ?string, recovery_destination_verifier: ?string, failures: int, temporary_verifier: ?string, temporary_expires_at: ?string, setup_policy: ?string} */
    private function locked(CanonicalIdentifier $account, CanonicalIdentifier $flow, #[SensitiveParameter] string $secret, string $purpose, ?ProtectedRecoveryAccess $console = null): object
    {
        $console?->assertCurrent($account);
        $user = SecurityAccounts::lock($account);
        $binding = SecurityAccounts::binding($user->id);
        /** @var object{mode: ?string, otp_verified: bool, temporary_verified: bool, recovery_mfa_verified: bool, recovery_password_completed: bool, recovery_channel: ?string, recovery_destination_verifier: ?string, failures: int, temporary_verifier: ?string, temporary_expires_at: ?string, setup_policy: ?string, ended_at: ?string, expires_at: string, secret_verifier: string, credential_generation: int}|null $row */
        $row = DB::table('restricted_security_flows')->where('id', $flow->value)->where('user_id', $user->id)
            ->where('purpose', $purpose)->where('context_kind', $binding['kind'])->where('business_id', $binding['business'])
            ->lockForUpdate()->first();
        $generation = DB::table('credential_identities')->where('user_id', $user->id)->value('generation');
        $eligible = match ($purpose) {
            'initial-setup' => $user->state === 'Pending Verification',
            'credential-recovery' => SecurityAccounts::isProtected($user->id) === ($console !== null) && ($row?->mode === 'self-password'
                ? AccountState::from($user->state)->allowsSelfServiceRecovery()
                : AccountState::from($user->state)->allowsAdministrativeRecovery()),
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
