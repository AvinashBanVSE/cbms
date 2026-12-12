<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Authorization\AdministrativeLockout;
use App\Application\Installation\ProtectedRecoveryAccess;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

final class TotpAuthenticator
{
    public function __construct(private readonly RestrictedProofs $proofs, private readonly SecretVerifier $verifiers) {}

    /** Create the authenticator secret inside the password-proved flow. */
    public function prepareEnrollment(CanonicalIdentifier $account, CanonicalIdentifier $flow, #[SensitiveParameter] string $proof, bool $replacement = false): string
    {
        return $this->prepareSeed($account, $flow, $proof, $replacement ? 'mfa-replacement' : 'mfa-enrollment');
    }

    public function prepareRecoveryEnrollment(CanonicalIdentifier $account, CanonicalIdentifier $flow, #[SensitiveParameter] string $proof, ?ProtectedRecoveryAccess $console = null): string
    {
        return $this->prepareSeed($account, $flow, $proof, 'credential-recovery', $console);
    }

    private function prepareSeed(CanonicalIdentifier $account, CanonicalIdentifier $flow, #[SensitiveParameter] string $proof, string $purpose, ?ProtectedRecoveryAccess $console = null): string
    {
        return DB::transaction(function () use ($account, $flow, $proof, $purpose, $console): string {
            $this->requireSeedFlow($account, $flow, $proof, $purpose, $console);
            $secret = random_bytes(20);
            $updated = DB::table('restricted_security_flows')->where('id', $flow->value)->whereNull('temporary_verifier')
                ->update(['temporary_verifier' => $this->verifiers->digest('totp:'.$flow->value, $secret)]);
            if ($updated !== 1) {
                throw new InvalidArgumentException('Authenticator seed already provided.');
            }

            return $secret;
        }, 3);
    }

    public function enroll(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $proof,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $code,
        bool $replacement = false,
    ): void {
        $this->enrollFor($account, $flow, $proof, $secret, $code, $replacement ? 'mfa-replacement' : 'mfa-enrollment');
    }

    public function enrollRecoveredAuthenticator(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $proof,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $code,
        AdministrativeRecoveryCompletion $effects,
        ?ProtectedRecoveryAccess $console = null,
    ): void {
        $this->enrollFor($account, $flow, $proof, $secret, $code, 'credential-recovery', $effects, $console);
    }

    private function enrollFor(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $proof,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $code,
        string $purpose,
        ?AdministrativeRecoveryCompletion $effects = null,
        ?ProtectedRecoveryAccess $console = null,
    ): void {
        $enrolled = DB::transaction(function () use ($account, $flow, $proof, $secret, $code, $purpose, $effects, $console): bool {
            if ($purpose === 'credential-recovery') {
                AdministrativeLockout::serializeChange();
            }
            $recovery = $this->requireSeedFlow($account, $flow, $proof, $purpose, $console);
            $replacement = $purpose === 'mfa-replacement';
            /** @var object{temporary_verifier: ?string, failures: int} $row */
            $row = DB::table('restricted_security_flows')->where('id', $flow->value)->firstOrFail();
            if ($row->temporary_verifier === null || $row->failures >= 5
                || DB::table('totp_authenticators')->where('user_id', $account->value)->exists() !== $replacement) {
                throw new InvalidArgumentException('Authenticator enrollment unavailable.');
            }
            $step = intdiv(now()->getTimestamp(), 30);
            if (! $this->verifiers->matches('totp:'.$flow->value, $secret, $row->temporary_verifier)
                || ! $this->matches($secret, $code, $step)) {
                DB::table('restricted_security_flows')->where('id', $flow->value)->increment('failures');
                if ($row->failures === 4) {
                    $this->proofs->close($account->value, $purpose);
                }

                return false;
            }
            $attributes = [
                'encrypted_secret' => Crypt::encryptString($secret), 'last_step' => $step,
                'failed_attempts' => 0, 'window_started_at' => null, 'enrolled_at' => now(),
            ];
            if ($replacement) {
                DB::table('totp_authenticators')->where('user_id', $account->value)->update($attributes);
            } else {
                DB::table('totp_authenticators')->insert(['user_id' => $account->value, ...$attributes]);
            }
            if ($recovery === null) {
                $this->finish($account, $flow, $replacement ? 'Authenticator replaced' : 'Authenticator enrolled');
            } else {
                DB::table('credential_identities')->where('user_id', $account->value)->update(['mfa_reenrollment_required' => false]);
                $this->finish($account, $flow, 'Authenticator recovered');
                $effects?->completed($account, $flow, $recovery);
            }

            return true;
        }, 3);
        if (! $enrolled) {
            throw new InvalidArgumentException('Invalid authenticator proof.');
        }
    }

    public function disable(CanonicalIdentifier $account, CanonicalIdentifier $flow, #[SensitiveParameter] string $proof): void
    {
        DB::transaction(function () use ($account, $flow, $proof): void {
            $this->proofs->requireAuthenticatorMaintenance($account, $flow, $proof, 'mfa-disable');
            if (DB::table('totp_authenticators')->where('user_id', $account->value)->delete() !== 1) {
                throw new InvalidArgumentException('Authenticator disablement unavailable.');
            }
            $this->finish($account, $flow, 'Authenticator disabled');
        }, 3);
    }

    private function requireSeedFlow(CanonicalIdentifier $account, CanonicalIdentifier $flow, #[SensitiveParameter] string $proof, string $purpose, ?ProtectedRecoveryAccess $console): ?AdministrativeRecoveryPurpose
    {
        if ($purpose === 'credential-recovery') {
            return $this->proofs->requireAuthenticatorRecovery($account, $flow, $proof, $console);
        }
        if ($purpose === 'mfa-replacement') {
            $this->proofs->requireAuthenticatorMaintenance($account, $flow, $proof, $purpose);
        } else {
            $this->proofs->requireEnrollment($account, $flow, $proof);
        }

        return null;
    }

    private function finish(CanonicalIdentifier $account, CanonicalIdentifier $flow, string $event): void
    {
        DB::table('authenticator_history')->insert([
            'flow_id' => $flow->value, 'event' => $event, 'recorded_at' => now(),
        ]);
        SecurityAccounts::revokeSessions($account->value, $event);
        $this->proofs->close($account->value);
    }

    public function challenge(CanonicalIdentifier $account, #[SensitiveParameter] string $code): bool
    {
        return DB::transaction(function () use ($account, $code): bool {
            SecurityAccounts::lock($account);
            $context = SecurityAccounts::binding($account->value);
            $limits = app(TotpChallengePolicyResolver::class)->limits(CanonicalIdentifier::fromString($context['business']));
            if ($limits['attempts'] < 1 || $limits['windowSeconds'] < 1) {
                throw new InvalidArgumentException('TOTP challenge rate governance unavailable.');
            }
            /** @var object{last_step: ?int, window_started_at: ?string, failed_attempts: int, encrypted_secret: string}|null $row */
            $row = DB::table('totp_authenticators')->where('user_id', $account->value)->lockForUpdate()->first();
            if ($row === null) {
                return false;
            }
            $windowEnds = $row->window_started_at === null ? null
                : CarbonImmutable::parse($row->window_started_at)->addSeconds($limits['windowSeconds']);
            if ($windowEnds !== null && now()->lt($windowEnds) && $row->failed_attempts >= $limits['attempts']) {
                return false;
            }
            $current = intdiv(now()->getTimestamp(), 30);
            $last = $row->last_step === null ? -1 : $row->last_step;
            $secret = Crypt::decryptString($row->encrypted_secret);
            foreach ([$current - 1, $current, $current + 1] as $step) {
                if ($step > $last && $this->matches($secret, $code, $step)) {
                    DB::table('totp_authenticators')->where('user_id', $account->value)->update([
                        'last_step' => $step, 'failed_attempts' => 0, 'window_started_at' => null,
                    ]);

                    return true;
                }
            }
            $newWindow = $windowEnds === null || now()->gte($windowEnds);
            DB::table('totp_authenticators')->where('user_id', $account->value)->update([
                'failed_attempts' => $newWindow ? 1 : ($row->failed_attempts + 1),
                'window_started_at' => $newWindow ? now() : $row->window_started_at,
            ]);

            return false;
        }, 3);
    }

    private function matches(string $secret, string $code, int $step): bool
    {
        if ($step < 0 || preg_match('/^[0-9]{6}$/D', $code) !== 1) {
            return false;
        }
        $counter = pack('N2', intdiv($step, 4294967296), $step % 4294967296);
        $digest = hash_hmac('sha1', $counter, $secret, true);
        $offset = ord($digest[19]) & 15;
        $value = (((ord($digest[$offset]) & 127) << 24) | (ord($digest[$offset + 1]) << 16)
            | (ord($digest[$offset + 2]) << 8) | ord($digest[$offset + 3])) % 1000000;

        return hash_equals(str_pad((string) $value, 6, '0', STR_PAD_LEFT), $code);
    }
}
