<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Authorization\AdministrativeLockout;
use App\Application\Configuration\SecuritySettings;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** Authenticated, own-account identifier maintenance with separate delivered verification. */
final readonly class LoginIdentifiers
{
    public function __construct(
        private SessionLedger $sessions,
        private RestrictedProofs $proofs,
        private DeliveredOtp $otp,
        private IdentifierChangeBoundary $boundary,
    ) {}

    public function requestVerification(
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $sessionSecret,
        string $kind,
        string $proposed,
    ): void {
        $normalized = $this->contact($kind, $proposed);
        $issued = DB::transaction(function () use ($account, $session, $sessionSecret, $kind, $normalized): bool {
            $this->sessions->assertCurrent($account, $session, $sessionSecret);
            $this->boundary->verify($account, $session, 'identifiers.request_verification', ['kind' => $kind, 'destination' => $normalized]);
            $code = $this->otp->issue($account, 'identifier-'.$kind, $this->binding($account, $session, $kind, $normalized));
            if ($code === null) {
                return false;
            }
            $this->boundary->stageOtp($account, $kind, $normalized, $code);

            return true;
        }, 3);
        if (! $issued) {
            throw new InvalidArgumentException('Identifier verification unavailable.');
        }
    }

    public function completeVerification(
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $sessionSecret,
        string $kind,
        string $proposed,
        #[SensitiveParameter] string $code,
    ): bool {
        $normalized = $this->contact($kind, $proposed);

        return DB::transaction(function () use ($account, $session, $sessionSecret, $kind, $normalized, $code): bool {
            AdministrativeLockout::serializeChange();
            $this->sessions->assertCurrent($account, $session, $sessionSecret);
            $this->boundary->verify($account, $session, 'identifiers.complete_verification', ['kind' => $kind, 'destination' => $normalized]);
            if (! $this->otp->verify($account, 'identifier-'.$kind, $code, $this->binding($account, $session, $kind, $normalized))) {
                return false;
            }
            DB::table('user_masters')->where('id', $account->value)->update([$kind => $normalized, $kind.'_verified' => true]);
            $this->proofs->invalidateRecovery($account->value);
            $this->boundary->recordChanged($account, $kind);

            return true;
        }, 3);
    }

    public function updateLoginOptions(
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $sessionSecret,
        ?string $username,
        bool $emailEnabled,
        bool $mobileEnabled,
        bool $usernameEnabled,
    ): void {
        if ($username !== null && preg_match('/\A[A-Za-z0-9._-]{3,60}\z/D', $username) !== 1) {
            throw new InvalidArgumentException('Identifier options unavailable.');
        }
        DB::transaction(function () use ($account, $session, $sessionSecret, $username, $emailEnabled, $mobileEnabled, $usernameEnabled): void {
            AdministrativeLockout::serializeChange();
            $this->sessions->assertCurrent($account, $session, $sessionSecret);
            $binding = SecurityAccounts::binding($account->value);
            try {
                $options = app(SecuritySettings::class)->loginOptions(CanonicalIdentifier::fromString($binding['business']));
            } catch (InvalidArgumentException) {
                throw new InvalidArgumentException('Identifier options unavailable.');
            }
            if (($emailEnabled && ! $options['email']) || ($mobileEnabled && ! $options['mobile']) || ($usernameEnabled && ! $options['username'])) {
                throw new InvalidArgumentException('Identifier options unavailable.');
            }
            $options = [
                'username' => $username === null ? null : strtolower($username), 'username_login_enabled' => $usernameEnabled,
                'email_login_enabled' => $emailEnabled, 'mobile_login_enabled' => $mobileEnabled,
            ];
            $this->boundary->verify($account, $session, 'identifiers.update_options', $options);
            $user = SecurityAccounts::lock($account);
            if (($emailEnabled && ! $user->email_verified)
                || ($mobileEnabled && ($user->mobile === null || ! $user->mobile_verified))
                || ($usernameEnabled && $username === null)
                || ! ($emailEnabled || $mobileEnabled || $usernameEnabled)) {
                throw new InvalidArgumentException('Identifier options unavailable.');
            }

            DB::table('user_masters')->where('id', $account->value)->update($options);
            $this->proofs->invalidateRecovery($account->value);
            $this->boundary->recordChanged($account, 'login-options');
        }, 3);
    }

    public function requestInitialEmailOtp(
        CanonicalIdentifier $account,
        CanonicalIdentifier $proof,
        #[SensitiveParameter] string $proofSecret,
    ): void {
        if (! $this->initialEmail($account, $proof, $proofSecret, null)) {
            throw new InvalidArgumentException('Identifier verification unavailable.');
        }
    }

    public function verifyInitialEmailOtp(
        CanonicalIdentifier $account,
        CanonicalIdentifier $proof,
        #[SensitiveParameter] string $proofSecret,
        #[SensitiveParameter] string $code,
    ): bool {
        return $this->initialEmail($account, $proof, $proofSecret, $code);
    }

    private function initialEmail(
        CanonicalIdentifier $account,
        CanonicalIdentifier $proof,
        #[SensitiveParameter] string $proofSecret,
        #[SensitiveParameter] ?string $code,
    ): bool {
        return DB::transaction(function () use ($account, $proof, $proofSecret, $code): bool {
            $user = SecurityAccounts::lock($account);
            if ($user->state !== 'Pending Verification' || $user->email_verified || SecurityAccounts::isProtected($user->id)) {
                throw new InvalidArgumentException('Identifier verification unavailable.');
            }
            $this->boundary->verifyInitialProof($account, $proof, $proofSecret);
            $binding = $this->binding($account, $proof, 'email', $user->email);
            if ($code === null) {
                $otp = $this->otp->issue($account, 'initial-email-verification', $binding);
                if ($otp === null) {
                    return false;
                }
                $this->boundary->stageOtp($account, 'email', $user->email, $otp);

                return true;
            }
            if (! $this->otp->verify($account, 'initial-email-verification', $code, $binding)) {
                return false;
            }
            DB::table('user_masters')->where('id', $account->value)->update(['email_verified' => true]);
            $this->boundary->recordChanged($account, 'initial-email');

            return true;
        }, 3);
    }

    private function contact(string $kind, string $proposed): string
    {
        if ($kind === 'email' && strlen($proposed) <= 254 && filter_var($proposed, FILTER_VALIDATE_EMAIL) !== false) {
            return strtolower($proposed);
        }
        if ($kind === 'mobile' && preg_match('/\A[0-9]{10}\z/D', $proposed) === 1) {
            return $proposed;
        }

        throw new InvalidArgumentException('Identifier verification unavailable.');
    }

    private function binding(CanonicalIdentifier $account, CanonicalIdentifier $session, string $kind, string $proposed): string
    {
        $before = SecurityAccounts::lock($account);

        return hash('sha256', json_encode([$session->value, $proposed, $kind === 'email' ? $before->email : $before->mobile], JSON_THROW_ON_ERROR));
    }
}
