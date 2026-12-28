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
            'temporary_verifier' => null,
            'seed_verifier' => null,
            'seed_ciphertext' => null,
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
