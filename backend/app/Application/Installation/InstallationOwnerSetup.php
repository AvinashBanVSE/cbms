<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Security\BreachChecker;
use App\Application\Security\CredentialSetupMode;
use App\Application\Security\DeliveredOtp;
use App\Application\Security\SecretVerifier;
use App\Application\Security\TotpAuthenticator;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * INS.R011–R016 prospective-owner setup. It creates no live user, role or
 * serving route; finalization remains a separate atomic boundary.
 */
final readonly class InstallationOwnerSetup
{
    public function __construct(
        private InstallationOwnerChannel $channel,
        private DeliveredOtp $otp,
        private SecretVerifier $secrets,
        private TotpAuthenticator $totp,
        private BreachChecker $breaches,
    ) {}

    /** The private session is returned only to the owner-facing channel. */
    public function begin(InstallationStagingPlan $plan): string
    {
        [$session, $id, $temporary] = $this->beginRecord($plan);
        if ($temporary !== null) {
            $this->channel->deliver($plan, $id, 'installation.temporary', $temporary);
        }

        return $session;
    }

    /** Begin setup and deliver the private session only through the qualified owner channel. */
    public function beginForOwnerChannel(InstallationStagingPlan $plan): void
    {
        [$session, $id, $temporary] = $this->beginRecord($plan);
        $this->channel->deliver($plan, $id, 'installation.session', $session);
        if ($temporary !== null) {
            $this->channel->deliver($plan, $id, 'installation.temporary', $temporary);
        }
    }

    /** @return array{0:string,1:string,2:?string} */
    private function beginRecord(InstallationStagingPlan $plan): array
    {
        $this->independent();
        $session = bin2hex(random_bytes(32));
        $id = CanonicalIdentifier::generate()->value;
        $temporary = DB::transaction(function () use ($plan, $session, $id): ?string {
            $deadline = $this->lockPlan($plan);
            $policy = $this->channel->policy($plan);
            $mode = CredentialSetupMode::requireExplicit($plan->credentialMode);
            $now = CarbonImmutable::now();
            if ($policy['sessionMinutes'] < 1 || ! $policy['password']->protectedOwner
                || ($mode !== CredentialSetupMode::Otp && $policy['temporaryPasswordMinutes'] < 1)) {
                throw new InvalidArgumentException('Protected setup policy unavailable.');
            }
            $temporary = $mode === CredentialSetupMode::Otp ? null : bin2hex(random_bytes(16));
            DB::table('installation_owner_setups')
                ->where('target_id', $plan->target->value)
                ->where('generation', '<', $plan->generation)
                ->whereNull('closed_at')
                ->update(self::eraseSetup());
            DB::table('installation_owner_setups')->insert([
                'id' => $id,
                'target_id' => $plan->target->value,
                'secret_id' => $plan->secretId,
                'generation' => $plan->generation,
                'account_id' => $plan->accountSubject->value,
                'fingerprint' => $plan->inputFingerprint,
                'mode' => $mode->value,
                'session_verifier' => $this->secrets->digest('installation.session:'.$id, $session),
                'expires_at' => min($deadline, $now->addMinutes($policy['sessionMinutes'])),
                'temporary_verifier' => $temporary === null ? null : $this->secrets->digest('installation.temporary:'.$id, $temporary),
                'temporary_expires_at' => $temporary === null ? null : min($deadline, $now->addMinutes($policy['temporaryPasswordMinutes'])),
                'created_at' => $now,
            ]);

            return $temporary;
        });

        return [$session, $id, $temporary];
    }

    /** Return only non-secret proof progress for the exact private setup session. */
    public function status(InstallationStagingPlan $plan, #[SensitiveParameter] string $session): InstallationOwnerSetupStatus
    {
        $this->independent();

        return DB::transaction(function () use ($plan, $session): InstallationOwnerSetupStatus {
            $row = $this->session($plan, $session);

            return new InstallationOwnerSetupStatus(
                $plan->target,
                $plan->generation,
                CredentialSetupMode::requireExplicit($row->mode)->value,
                $row->email_verified_at !== null,
                $row->temporary_verified_at !== null,
                $row->otp_verified_at !== null,
                $row->password_established_at !== null,
                $row->totp_enrolled_at !== null,
                CarbonImmutable::parse($row->expires_at),
                (int) $row->failures,
            );
        });
    }

    public function sendOtp(InstallationStagingPlan $plan, #[SensitiveParameter] string $session, string $purpose): void
    {
        $this->independent();
        [$id, $code] = DB::transaction(function () use ($plan, $session, $purpose): array {
            $row = $this->session($plan, $session);
            $this->otpField($row, $purpose);

            return [$row->id, $this->otp->issueInstallation($plan->target, $purpose, $row->id)];
        });
        if ($code === null) {
            throw new InvalidArgumentException('Installation OTP unavailable.');
        }
        $this->channel->deliver($plan, $id, $purpose, $code);
    }

    public function prove(InstallationStagingPlan $plan, #[SensitiveParameter] string $session,
        string $purpose, #[SensitiveParameter] string $value): bool
    {
        $this->independent();

        return DB::transaction(function () use ($plan, $session, $purpose, $value): bool {
            $row = $this->session($plan, $session);
            if ($purpose === 'installation.temporary') {
                if ($row->temporary_verifier === null || $row->temporary_expires_at === null
                    || CarbonImmutable::now()->gte(CarbonImmutable::parse($row->temporary_expires_at))) {
                    return false;
                }
                if ($value === '' || ! $this->secrets->matches('installation.temporary:'.$row->id, $value, $row->temporary_verifier)) {
                    return $this->failure($row);
                }
                $changes = ['temporary_verified_at' => now(), 'temporary_verifier' => null];
            } else {
                $field = $this->otpField($row, $purpose);
                if (! $this->otp->verifyInstallation($plan->target, $purpose, $value, $row->id)) {
                    return false;
                }
                $changes = [$field => now()];
            }
            DB::table('installation_owner_setups')->where('id', $row->id)->update($changes);

            return true;
        });
    }

    /** Returns the seed once through the private owner channel only. */
    public function establish(InstallationStagingPlan $plan, #[SensitiveParameter] string $session,
        #[SensitiveParameter] string $password): string
    {
        $this->independent();
        DB::transaction(function () use ($plan, $session, $password): void {
            InstallationOwnerRecords::requireProofs($this->session($plan, $session));
            $this->passwordPolicy($plan, $password);
        });
        if (! defined('PASSWORD_ARGON2ID') || $this->breaches->isBreached($password)) {
            throw new InvalidArgumentException('Protected credential unavailable.');
        }
        $hash = password_hash($password, PASSWORD_ARGON2ID);

        return DB::transaction(function () use ($plan, $session, $password, $hash): string {
            $row = $this->session($plan, $session);
            InstallationOwnerRecords::requireProofs($row);
            $this->passwordPolicy($plan, $password);
            if ($row->password_ciphertext !== null) {
                throw new InvalidArgumentException('Enrollment already initialized.');
            }
            $seed = random_bytes(20);
            DB::table('installation_owner_setups')->where('id', $row->id)->update([
                'password_ciphertext' => Crypt::encryptString($hash),
                'password_established_at' => now(),
                'seed_verifier' => $this->secrets->digest('installation.totp:'.$row->id, $seed),
            ]);

            return $seed;
        });
    }

    /** Establish credentials and deliver the one-time TOTP seed through the private owner channel. */
    public function establishForOwnerChannel(InstallationStagingPlan $plan, #[SensitiveParameter] string $session,
        #[SensitiveParameter] string $password): void
    {
        $seed = $this->establish($plan, $session, $password);
        try {
            $id = DB::transaction(function () use ($plan, $session): string {
                return $this->session($plan, $session)->id;
            });
            $this->channel->deliver($plan, $id, 'installation.totp', $seed);
        } finally {
            if (function_exists('sodium_memzero')) {
                sodium_memzero($seed);
            }
        }
    }

    public function enroll(InstallationStagingPlan $plan, #[SensitiveParameter] string $session,
        #[SensitiveParameter] string $seed, #[SensitiveParameter] string $code): bool
    {
        $this->independent();

        return DB::transaction(function () use ($plan, $session, $seed, $code): bool {
            $row = $this->session($plan, $session);
            InstallationOwnerRecords::requireProofs($row);
            if ($row->seed_verifier === null || $row->password_ciphertext === null) {
                return false;
            }
            $step = $this->totp->installationStep($seed, $code);
            if ($step === null || ! $this->secrets->matches('installation.totp:'.$row->id, $seed, $row->seed_verifier)) {
                return $this->failure($row);
            }
            DB::table('installation_owner_setups')->where('id', $row->id)->update([
                'seed_ciphertext' => Crypt::encryptString($seed),
                'verified_step' => $step,
                'totp_enrolled_at' => now(),
                'seed_verifier' => null,
            ]);

            return true;
        });
    }

    private function passwordPolicy(InstallationStagingPlan $plan, #[SensitiveParameter] string $password): void
    {
        $policy = $this->channel->policy($plan)['password'];
        if (! $policy->protectedOwner || $policy->minimum < 15) {
            throw new InvalidArgumentException('Protected password policy unavailable.');
        }
        $policy->validate($password);
    }

    private function otpField(object $row, string $purpose): string
    {
        return match (true) {
            $purpose === 'installation.email' && $row->email_verified_at === null => 'email_verified_at',
            $purpose === 'installation.setup' && $row->otp_verified_at === null
                && $row->mode !== CredentialSetupMode::TemporaryPassword->value => 'otp_verified_at',
            default => throw new InvalidArgumentException('Installation proof unavailable.'),
        };
    }

    private function session(InstallationStagingPlan $plan, #[SensitiveParameter] string $session): object
    {
        $this->lockPlan($plan);
        $row = InstallationOwnerRecords::current($plan);
        if (! $this->secrets->matches('installation.session:'.$row->id, $session, $row->session_verifier)) {
            throw new InvalidArgumentException('Protected session unavailable.');
        }

        return $row;
    }

    private function lockPlan(InstallationStagingPlan $plan): CarbonImmutable
    {
        $this->channel->assertPrivateSession($plan);
        $control = DB::table('installation_controls')->where('target_id', $plan->target->value)
            ->where('generation', $plan->generation)->where('operator_reference', $plan->operatorReference)
            ->where('state', 'preparing')->lockForUpdate()->first();
        $deadline = DB::table('deployment_secrets')->where('id', $plan->secretId)
            ->where('target_id', $plan->target->value)->where('generation', $plan->generation)
            ->where('operator_reference', $plan->operatorReference)->where('state', 'issued')
            ->lockForUpdate()->value('expires_at');
        if ($control === null || ! is_string($deadline) || CarbonImmutable::now()->gte(CarbonImmutable::parse($deadline))
            || ! hash_equals($plan->computedFingerprint(), $plan->inputFingerprint)
            || ! DB::table('execution_attempts')->where('owner', 'protected-installation')
                ->where('operation', 'installation.stage')->where('context_key', $plan->target->value)
                ->where('status', 'committed')->where('fingerprint', $plan->inputFingerprint)
                ->where('outcome_key', 'staged:'.$plan->secretId.':'.$plan->generation)->exists()) {
            throw new InvalidArgumentException('Protected installation unavailable.');
        }

        return CarbonImmutable::parse($deadline);
    }

    private static function eraseSetup(): array
    {
        return InstallationOwnerRecords::erase();
    }

    private function failure(object $row): bool
    {
        $failures = (int) $row->failures + 1;
        DB::table('installation_owner_setups')->where('id', $row->id)
            ->update(['failures' => $failures] + ($failures >= 5 ? InstallationOwnerRecords::erase() : []));

        return false;
    }

    private function independent(): void
    {
        if (DB::transactionLevel() !== 0) {
            throw new InvalidArgumentException('Independent setup transaction required.');
        }
    }
}
