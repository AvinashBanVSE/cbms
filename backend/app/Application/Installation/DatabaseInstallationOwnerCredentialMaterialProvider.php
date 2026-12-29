<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Shared\Database\DatabaseRow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Reads only an already completed prospective-owner setup. It does not create
 * credentials, verify client input or enable serving; the atomic writer remains
 * the sole consumer of the material.
 */
final class DatabaseInstallationOwnerCredentialMaterialProvider implements ProtectedInstallationCredentialMaterialProvider
{
    public function material(
        InstallationStagingPlan $plan,
        InstallationFinalizationAdmission $admission,
    ): ProtectedInstallationCredentialMaterial {
        if ($admission->target->value !== $plan->target->value
            || $admission->secretId !== $plan->secretId
            || $admission->generation !== $plan->generation
            || $admission->inputFingerprint !== $plan->inputFingerprint) {
            throw new InvalidArgumentException('Protected credential material binding is unavailable.');
        }

        $row = DB::table('installation_owner_setups')
            ->where('target_id', $plan->target->value)
            ->where('secret_id', $plan->secretId)
            ->where('generation', $plan->generation)
            ->where('account_id', $plan->accountSubject->value)
            ->where('fingerprint', $plan->inputFingerprint)
            ->where('mode', $plan->credentialMode)
            ->whereNull('closed_at')
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->first([
                'email_verified_at', 'temporary_verified_at', 'otp_verified_at',
                'password_ciphertext', 'password_established_at',
                'seed_ciphertext', 'verified_step', 'totp_enrolled_at', 'mode',
            ]);
        if (! is_object($row)) {
            throw new InvalidArgumentException('Protected credential setup is unavailable.');
        }
        try {
            InstallationOwnerRecords::requireComplete($row);
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException('Protected credential setup is incomplete.', previous: $exception);
        }

        try {
            $passwordHash = Crypt::decryptString(DatabaseRow::string($row, 'password_ciphertext'));
            $seed = Crypt::decryptString(DatabaseRow::string($row, 'seed_ciphertext'));
            if (password_get_info($passwordHash)['algoName'] !== 'argon2id' || strlen($seed) !== 20) {
                throw new InvalidArgumentException('Protected credential material is invalid.');
            }
        } catch (InvalidArgumentException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new InvalidArgumentException('Protected credential setup is unavailable.', previous: $exception);
        } finally {
            if (isset($seed) && function_exists('sodium_memzero')) {
                sodium_memzero($seed);
            }
        }

        return new ProtectedInstallationCredentialMaterial(
            $plan->target,
            $plan->generation,
            $plan->accountSubject,
            $passwordHash,
            CarbonImmutable::parse(DatabaseRow::string($row, 'password_established_at')),
            DatabaseRow::string($row, 'seed_ciphertext'),
            DatabaseRow::integer($row, 'verified_step'),
            CarbonImmutable::parse(DatabaseRow::string($row, 'totp_enrolled_at')),
        );
    }
}
