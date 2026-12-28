<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Security\CredentialSetupMode;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Locked records shared by prospective-owner setup and finalization integration. */
final class InstallationOwnerRecords
{
    public static function requireProofs(object $row): void
    {
        $mode = CredentialSetupMode::requireExplicit($row->mode);
        if ($row->email_verified_at === null
            || ($mode !== CredentialSetupMode::Otp && $row->temporary_verified_at === null)
            || ($mode !== CredentialSetupMode::TemporaryPassword && $row->otp_verified_at === null)) {
            throw new InvalidArgumentException('Incomplete protected setup.');
        }
    }

    /**
     * Require the complete non-secret evidence projection consumed by the
     * atomic installation writer. Raw password and TOTP values are never read
     * from the record by this guard.
     */
    public static function requireComplete(object $row): void
    {
        self::requireProofs($row);
        $verifiedStep = (string) ($row->verified_step ?? '');
        if (! is_string($row->password_ciphertext ?? null)
            || trim($row->password_ciphertext) === ''
            || ! is_string($row->seed_ciphertext ?? null)
            || trim($row->seed_ciphertext) === ''
            || preg_match('/^\d+$/D', $verifiedStep) !== 1
            || (strlen($verifiedStep) > strlen((string) PHP_INT_MAX)
                || (strlen($verifiedStep) === strlen((string) PHP_INT_MAX)
                    && strcmp($verifiedStep, (string) PHP_INT_MAX) > 0))
            || ! is_string($row->password_established_at ?? null)
            || trim($row->password_established_at) === ''
            || ! is_string($row->totp_enrolled_at ?? null)
            || trim($row->totp_enrolled_at) === '') {
            throw new InvalidArgumentException('Incomplete protected setup.');
        }
    }

    public static function current(InstallationStagingPlan $plan): object
    {
        $row = DB::table('installation_owner_setups')
            ->where('target_id', $plan->target->value)
            ->where('generation', $plan->generation)
            ->where('secret_id', $plan->secretId)
            ->where('account_id', $plan->accountSubject->value)
            ->where('fingerprint', $plan->inputFingerprint)
            ->where('mode', $plan->credentialMode)
            ->whereNull('closed_at')
            ->where('failures', '<', 5)
            ->where('expires_at', '>', now())
            ->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException('Protected setup unavailable.');
        }

        return $row;
    }

    public static function erase(): array
    {
        return [
            'closed_at' => now(),
            'session_verifier' => null,
            'session_ciphertext' => null,
            'session_delivery_claimed_at' => null,
            'session_delivery_state' => null,
            'temporary_verifier' => null,
            'temporary_ciphertext' => null,
            'temporary_delivery_claimed_at' => null,
            'temporary_delivery_state' => null,
            'email_otp_ciphertext' => null,
            'email_otp_delivery_claimed_at' => null,
            'email_otp_delivery_state' => null,
            'setup_otp_ciphertext' => null,
            'setup_otp_delivery_claimed_at' => null,
            'setup_otp_delivery_state' => null,
            'seed_verifier' => null,
            'seed_ciphertext' => null,
            'totp_delivery_claimed_at' => null,
            'totp_delivery_state' => null,
            'password_ciphertext' => null,
        ];
    }

    /**
     * Invalidate every still-open setup bound to one terminal installation
     * attempt. An operator action for one attempt must not close a newer
     * replacement setup.
     */
    public static function closeForAttempt(
        CanonicalIdentifier $target,
        string $secretId,
        int $generation,
    ): void {
        DB::table('installation_owner_setups')
            ->where('target_id', $target->value)
            ->where('secret_id', $secretId)
            ->where('generation', $generation)
            ->whereNull('closed_at')
            ->update(self::erase());
    }
}
