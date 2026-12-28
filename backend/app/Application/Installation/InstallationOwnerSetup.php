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
use Throwable;

/**
 * INS.R011–R016 prospective-owner setup. It creates no live user, role or
 * serving route; finalization remains a separate atomic boundary.
 */
final readonly class InstallationOwnerSetup implements ProtectedInstallationOwnerSetupContract
{
    private const DELIVERY_CLAIM_LEASE_SECONDS = 300;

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
        $session = $this->existingSession($plan) ?? $this->beginRecord($plan);
        $this->resumeDelivery($plan, 'installation.session');
        $this->resumeDelivery($plan, 'installation.temporary');

        return $session;
    }

    /** Begin setup and deliver the private session only through the qualified owner channel. */
    public function beginForOwnerChannel(InstallationStagingPlan $plan): void
    {
        $this->existingSession($plan) ?? $this->beginRecord($plan);
        $this->resumeDelivery($plan, 'installation.session');
        $this->resumeDelivery($plan, 'installation.temporary');
    }

    /** Resume every already-persisted private delivery after an interrupted setup request. */
    public function resumeForOwnerChannel(InstallationStagingPlan $plan): void
    {
        if ($this->existingSession($plan) === null) {
            throw new InvalidArgumentException('Protected owner setup unavailable.');
        }
        $this->resumeDelivery($plan, 'installation.session');
        $this->resumeDelivery($plan, 'installation.temporary');
        if ($this->hasPendingTotpDelivery($plan)) {
            $this->resumeDelivery($plan, 'installation.totp');
        }
    }

    /**
     * Resume one pending private delivery with its stable channel idempotency
     * reference. A short durable claim prevents concurrent resume requests from
     * dispatching the same persisted value together; an expired claim remains
     * recoverable after an interrupted request.
     */
    public function resumeDelivery(InstallationStagingPlan $plan, string $purpose): void
    {
        $this->independent();
        /** @var array{setup:string,reference:string,value:string,delivered:string,claim:string,state:string}|null $pending */
        $pending = DB::transaction(function () use ($plan, $purpose): ?array {
            $this->lockPlan($plan);
            $row = InstallationOwnerRecords::current($plan);
            $mapping = match ($purpose) {
                'installation.session' => [$row->session_ciphertext ?? null, $row->session_delivery_reference ?? null,
                    $row->session_delivered_at ?? null, 'session_delivery_claimed_at', 'session_delivered_at', 'session_delivery_state'],
                'installation.temporary' => [$row->temporary_ciphertext ?? null, $row->temporary_delivery_reference ?? null,
                    $row->temporary_delivered_at ?? null, 'temporary_delivery_claimed_at', 'temporary_delivered_at', 'temporary_delivery_state'],
                'installation.totp' => [$row->seed_ciphertext ?? null, $row->totp_delivery_reference ?? null,
                    $row->totp_delivered_at ?? null, 'totp_delivery_claimed_at', 'totp_delivered_at', 'totp_delivery_state'],
                default => throw new InvalidArgumentException('Protected owner delivery purpose unavailable.'),
            };
            $state = InstallationOwnerDeliveryState::tryFrom((string) ($row->{$mapping[5]} ?? InstallationOwnerDeliveryState::Pending->value));
            if ($state === null || ($mapping[2] !== null && $state !== InstallationOwnerDeliveryState::Delivered)) {
                throw new InvalidArgumentException('Protected owner delivery recovery unavailable.');
            }
            if ($state === InstallationOwnerDeliveryState::Uncertain) {
                throw new InvalidArgumentException('Protected owner delivery reconciliation required.');
            }
            if ($mapping[2] !== null) {
                return null;
            }
            if ($state === InstallationOwnerDeliveryState::Delivered) {
                throw new InvalidArgumentException('Protected owner delivery recovery unavailable.');
            }
            if ($purpose === 'installation.temporary' && $row->temporary_verified_at !== null) {
                return null;
            }
            if ($purpose === 'installation.totp' && $row->totp_enrolled_at !== null) {
                return null;
            }
            $claimedAt = $row->{$mapping[3]} ?? null;
            if ($claimedAt !== null) {
                try {
                    if (CarbonImmutable::parse((string) $claimedAt)
                        ->addSeconds(self::DELIVERY_CLAIM_LEASE_SECONDS)->isFuture()) {
                        return null;
                    }
                } catch (Throwable $exception) {
                    throw new InvalidArgumentException('Protected owner delivery recovery unavailable.', previous: $exception);
                }
            }
            if ($purpose === 'installation.temporary'
                && CredentialSetupMode::requireExplicit($row->mode) === CredentialSetupMode::Otp) {
                return null;
            }
            if (! is_string($mapping[0]) || ! is_string($mapping[1])) {
                throw new InvalidArgumentException('Protected owner delivery recovery unavailable.');
            }
            try {
                $value = Crypt::decryptString($mapping[0]);
            } catch (Throwable $exception) {
                throw new InvalidArgumentException('Protected owner delivery recovery unavailable.', previous: $exception);
            }

            if (DB::table('installation_owner_setups')->where('id', $row->id)
                ->whereNull($mapping[4])
                ->update([
                    $mapping[3] => now(),
                    $mapping[5] => InstallationOwnerDeliveryState::Claimed->value,
                ]) !== 1) {
                throw new InvalidArgumentException('Protected owner delivery recovery unavailable.');
            }

            return [
                'setup' => $row->id,
                'reference' => $mapping[1],
                'value' => $value,
                'delivered' => $mapping[4],
                'claim' => $mapping[3],
                'state' => $mapping[5],
            ];
        });
        if ($pending === null) {
            return;
        }

        try {
            $reference = InstallationOwnerDeliveryReference::fromString($pending['reference'])->value;
            $this->channel->deliver($plan, $pending['setup'], $purpose, $pending['value'], $reference);
        } catch (Throwable $exception) {
            DB::table('installation_owner_setups')->where('id', $pending['setup'])
                ->whereNull($pending['delivered'])->whereNotNull($pending['claim'])
                ->update([$pending['state'] => InstallationOwnerDeliveryState::Uncertain->value]);
            throw new InvalidArgumentException('Protected owner delivery outcome unavailable.', previous: $exception);
        } finally {
            self::clearSensitive($pending['value']);
        }
        try {
            if (DB::table('installation_owner_setups')->where('id', $pending['setup'])->whereNull('closed_at')
                ->whereNull($pending['delivered'])->whereNotNull($pending['claim'])
                ->update([
                    $pending['delivered'] => now(),
                    $pending['claim'] => null,
                    $pending['state'] => InstallationOwnerDeliveryState::Delivered->value,
                ]) !== 1) {
                throw new InvalidArgumentException('Protected owner delivery recovery unavailable.');
            }
        } catch (Throwable $exception) {
            DB::table('installation_owner_setups')->where('id', $pending['setup'])
                ->whereNull($pending['delivered'])
                ->update([$pending['state'] => InstallationOwnerDeliveryState::Uncertain->value]);
            throw new InvalidArgumentException('Protected owner delivery recovery unavailable.', previous: $exception);
        }
    }

    /** @return string */
    private function beginRecord(InstallationStagingPlan $plan): string
    {
        $this->independent();
        $session = bin2hex(random_bytes(32));
        $id = CanonicalIdentifier::generate()->value;
        DB::transaction(function () use ($plan, $session, $id): void {
            $deadline = $this->lockPlan($plan);
            $mode = CredentialSetupMode::requireExplicit($plan->credentialMode);
            $policy = InstallationOwnerSetupPolicy::from($this->channel->policy($plan), $mode);
            $now = CarbonImmutable::now();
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
                'session_ciphertext' => Crypt::encryptString($session),
                'session_delivery_reference' => 'installation.session:'.$id,
                'session_delivered_at' => null,
                'expires_at' => min($deadline, $now->addMinutes($policy->sessionMinutes)),
                'temporary_verifier' => $temporary === null ? null : $this->secrets->digest('installation.temporary:'.$id, $temporary),
                'temporary_ciphertext' => $temporary === null ? null : Crypt::encryptString($temporary),
                'temporary_delivery_reference' => $temporary === null ? null : 'installation.temporary:'.$id,
                'temporary_delivered_at' => null,
                'temporary_expires_at' => $temporary === null ? null : min($deadline, $now->addMinutes($policy->temporaryPasswordMinutes)),
                'created_at' => $now,
            ]);
        });

        return $session;
    }

    private function existingSession(InstallationStagingPlan $plan): ?string
    {
        $this->independent();
        $exists = DB::table('installation_owner_setups')
            ->where('target_id', $plan->target->value)->where('secret_id', $plan->secretId)
            ->where('generation', $plan->generation)->where('account_id', $plan->accountSubject->value)
            ->where('fingerprint', $plan->inputFingerprint)->where('mode', $plan->credentialMode)
            ->whereNull('closed_at')->exists();
        if (! $exists) {
            return null;
        }

        return DB::transaction(function () use ($plan): string {
            $this->lockPlan($plan);
            $row = InstallationOwnerRecords::current($plan);
            if (! is_string($row->session_ciphertext ?? null)) {
                throw new InvalidArgumentException('Protected owner delivery recovery unavailable.');
            }
            try {
                return Crypt::decryptString($row->session_ciphertext);
            } catch (Throwable $exception) {
                throw new InvalidArgumentException('Protected owner delivery recovery unavailable.', previous: $exception);
            }
        });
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
        $this->channel->assertPrivateSession($plan);
        /** @var array{setup:string,reference:string,value:string,delivered:string,claim:string,state:string}|null $pending */
        $pending = DB::transaction(function () use ($plan, $session, $purpose): ?array {
            $row = $this->session($plan, $session);
            $this->otpField($row, $purpose);
            [$ciphertextColumn, $referenceColumn, $deliveredColumn, $claimColumn, $stateColumn] = $this->otpDeliveryColumns($purpose);
            $ciphertext = $row->{$ciphertextColumn} ?? null;
            $reference = $row->{$referenceColumn} ?? null;
            $deliveredAt = $row->{$deliveredColumn} ?? null;
            $state = InstallationOwnerDeliveryState::tryFrom((string) ($row->{$stateColumn} ?? InstallationOwnerDeliveryState::Pending->value));
            if ($state === null || $state === InstallationOwnerDeliveryState::Uncertain) {
                throw new InvalidArgumentException('Installation OTP delivery reconciliation required.');
            }
            if ($deliveredAt === null && ($ciphertext !== null || $reference !== null)) {
                if ($state === InstallationOwnerDeliveryState::Delivered) {
                    throw new InvalidArgumentException('Installation OTP delivery recovery unavailable.');
                }
                $claimedAt = $row->{$claimColumn} ?? null;
                if ($state === InstallationOwnerDeliveryState::Claimed && $claimedAt === null) {
                    throw new InvalidArgumentException('Installation OTP delivery recovery unavailable.');
                }
                if ($claimedAt !== null) {
                    try {
                        if (CarbonImmutable::parse((string) $claimedAt)
                            ->addSeconds(self::DELIVERY_CLAIM_LEASE_SECONDS)->isFuture()) {
                            return null;
                        }
                    } catch (Throwable $exception) {
                        throw new InvalidArgumentException('Installation OTP delivery recovery unavailable.', previous: $exception);
                    }
                }
                if (! is_string($ciphertext) || ! is_string($reference)) {
                    throw new InvalidArgumentException('Installation OTP delivery recovery unavailable.');
                }
                try {
                    $code = Crypt::decryptString($ciphertext);
                } catch (Throwable $exception) {
                    throw new InvalidArgumentException('Installation OTP delivery recovery unavailable.', previous: $exception);
                }

                if (DB::table('installation_owner_setups')->where('id', $row->id)
                    ->whereNull($deliveredColumn)->update([
                        $claimColumn => now(),
                        $stateColumn => InstallationOwnerDeliveryState::Claimed->value,
                    ]) !== 1) {
                    throw new InvalidArgumentException('Installation OTP delivery recovery unavailable.');
                }

                return [
                    'setup' => $row->id, 'reference' => $reference, 'value' => $code,
                    'delivered' => $deliveredColumn, 'claim' => $claimColumn, 'state' => $stateColumn,
                ];
            }

            $code = $this->otp->issueInstallation($plan->target, $purpose, $row->id);
            if ($code === null) {
                throw new InvalidArgumentException('Installation OTP unavailable.');
            }
            $reference = 'installation.otp:'.$purpose.':'.CanonicalIdentifier::generate()->value;
            DB::table('installation_owner_setups')->where('id', $row->id)->update([
                $ciphertextColumn => Crypt::encryptString($code),
                $referenceColumn => $reference,
                $deliveredColumn => null,
                $claimColumn => now(),
                $stateColumn => InstallationOwnerDeliveryState::Claimed->value,
            ]);

            return [
                'setup' => $row->id, 'reference' => $reference, 'value' => $code,
                'delivered' => $deliveredColumn, 'claim' => $claimColumn, 'state' => $stateColumn,
            ];
        });
        if ($pending === null) {
            return;
        }
        try {
            $reference = InstallationOwnerDeliveryReference::fromString($pending['reference'])->value;
            $this->channel->deliver($plan, $pending['setup'], $purpose, $pending['value'], $reference);
        } catch (Throwable $exception) {
            DB::table('installation_owner_setups')->where('id', $pending['setup'])
                ->whereNull($pending['delivered'])->whereNotNull($pending['claim'])
                ->update([$pending['state'] => InstallationOwnerDeliveryState::Uncertain->value]);
            throw new InvalidArgumentException('Installation OTP delivery outcome unavailable.', previous: $exception);
        } finally {
            self::clearSensitive($pending['value']);
        }
        try {
            if (DB::table('installation_owner_setups')->where('id', $pending['setup'])->whereNull('closed_at')
                ->whereNull($pending['delivered'])->whereNotNull($pending['claim'])
                ->update([
                    $pending['delivered'] => now(),
                    $pending['claim'] => null,
                    $pending['state'] => InstallationOwnerDeliveryState::Delivered->value,
                ]) !== 1) {
                throw new InvalidArgumentException('Installation OTP delivery recovery unavailable.');
            }
        } catch (Throwable $exception) {
            DB::table('installation_owner_setups')->where('id', $pending['setup'])
                ->whereNull($pending['delivered'])
                ->update([$pending['state'] => InstallationOwnerDeliveryState::Uncertain->value]);
            throw new InvalidArgumentException('Installation OTP delivery recovery unavailable.', previous: $exception);
        }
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
                $changes = ['temporary_verified_at' => now(), 'temporary_verifier' => null, 'temporary_ciphertext' => null];
            } else {
                $field = $this->otpField($row, $purpose);
                if (! $this->otp->verifyInstallation($plan->target, $purpose, $value, $row->id)) {
                    return false;
                }
                [$ciphertextColumn] = $this->otpDeliveryColumns($purpose);
                $changes = [$field => now(), $ciphertextColumn => null];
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
                'totp_delivery_reference' => 'installation.totp:'.$row->id,
            ]);

            return $seed;
        });
    }

    /** Establish credentials and deliver the one-time TOTP seed through the private owner channel. */
    public function establishForOwnerChannel(InstallationStagingPlan $plan, #[SensitiveParameter] string $session,
        #[SensitiveParameter] string $password): void
    {
        if ($this->hasEstablishedTotpSeed($plan, $session)) {
            $this->resumeDelivery($plan, 'installation.totp');

            return;
        }
        $seed = $this->establish($plan, $session, $password);
        try {
            $this->resumeDelivery($plan, 'installation.totp');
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

    /** @return array{0:string,1:string,2:string,3:string,4:string} */
    private function otpDeliveryColumns(string $purpose): array
    {
        return match ($purpose) {
            'installation.email' => [
                'email_otp_ciphertext', 'email_otp_delivery_reference', 'email_otp_delivered_at',
                'email_otp_delivery_claimed_at', 'email_otp_delivery_state',
            ],
            'installation.setup' => [
                'setup_otp_ciphertext', 'setup_otp_delivery_reference', 'setup_otp_delivered_at',
                'setup_otp_delivery_claimed_at', 'setup_otp_delivery_state',
            ],
            default => throw new InvalidArgumentException('Installation OTP purpose unavailable.'),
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

    private function hasEstablishedTotpSeed(InstallationStagingPlan $plan, #[SensitiveParameter] string $session): bool
    {
        $this->independent();

        return DB::transaction(function () use ($plan, $session): bool {
            return is_string($this->session($plan, $session)->seed_ciphertext ?? null);
        });
    }

    private function hasPendingTotpDelivery(InstallationStagingPlan $plan): bool
    {
        $this->independent();

        return DB::transaction(function () use ($plan): bool {
            $this->lockPlan($plan);
            $row = InstallationOwnerRecords::current($plan);

            return $row->totp_delivered_at === null
                && $row->totp_enrolled_at === null
                && is_string($row->seed_ciphertext ?? null)
                && is_string($row->totp_delivery_reference ?? null);
        });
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

    private static function clearSensitive(string &$value): void
    {
        if (function_exists('sodium_memzero')) {
            sodium_memzero($value);
        }
    }
}
