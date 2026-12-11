<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** Internal proof ledger. Dispatch must use a separately qualified protected-purpose route. */
final class DeliveredOtp
{
    public function __construct(private readonly SecretVerifier $verifiers) {}

    public function issue(CanonicalIdentifier $account, string $purpose, string $binding): ?string
    {
        if ($purpose === '' || strlen($purpose) > 80) {
            throw new InvalidArgumentException('Invalid OTP purpose.');
        }

        return DB::transaction(function () use ($account, $purpose, $binding): ?string {
            SecurityAccounts::lock($account);
            DB::table('otp_channels')->insertOrIgnore(['user_id' => $account->value, 'purpose' => $purpose]);
            /** @var object{resends: int, blocked_until: ?string, last_issued_at: ?string}|null $channel */
            $channel = DB::table('otp_channels')->where('user_id', $account->value)
                ->where('purpose', $purpose)->lockForUpdate()->first();
            if ($channel === null || ($channel->blocked_until !== null && now()->lt(CarbonImmutable::parse($channel->blocked_until)))) {
                throw new InvalidArgumentException('OTP temporarily unavailable.');
            }
            $resends = $channel->resends;
            $lastIssued = $channel->last_issued_at;
            if ($channel->blocked_until !== null && now()->gte(CarbonImmutable::parse($channel->blocked_until))) {
                $resends = 0;
                $lastIssued = null;
            }
            if ($lastIssued !== null) {
                if (now()->lt(CarbonImmutable::parse($lastIssued)->addMinute())) {
                    throw new InvalidArgumentException('OTP resend interval.');
                }
                if ($resends >= 3) {
                    DB::table('otp_channels')->where('user_id', $account->value)->where('purpose', $purpose)
                        ->update(['blocked_until' => now()->addHour()]);

                    return null;
                }
                $resends++;
            }
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            DB::table('otp_issues')->where('user_id', $account->value)->where('purpose', $purpose)
                ->whereNull('consumed_at')->update(['consumed_at' => now(), 'verifier' => str_repeat('0', 64)]);
            DB::table('otp_issues')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'user_id' => $account->value,
                'purpose' => $purpose, 'verifier' => $this->verifiers->digest($purpose.':'.$binding, $code),
                'expires_at' => now()->addMinutes(5), 'created_at' => now(),
            ]);
            DB::table('otp_channels')->where('user_id', $account->value)->where('purpose', $purpose)
                ->update(['resends' => $resends, 'last_issued_at' => now(), 'blocked_until' => null]);

            return $code;
        }, 3);
    }

    public function verify(CanonicalIdentifier $account, string $purpose, #[SensitiveParameter] string $code, string $binding): bool
    {
        return DB::transaction(function () use ($account, $purpose, $code, $binding): bool {
            SecurityAccounts::lock($account);
            DB::table('otp_channels')->where('user_id', $account->value)->where('purpose', $purpose)->lockForUpdate()->first();
            /** @var object{id: string, expires_at: string, verifier: string, wrong_attempts: int}|null $issue */
            $issue = DB::table('otp_issues')->where('user_id', $account->value)->where('purpose', $purpose)
                ->whereNull('consumed_at')->orderByDesc('created_at')->lockForUpdate()->first();
            if ($issue === null || now()->gte(CarbonImmutable::parse($issue->expires_at)) || $issue->wrong_attempts >= 5) {
                return false;
            }
            $valid = preg_match('/^[0-9]{6}$/D', $code) === 1 &&
                $this->verifiers->matches($purpose.':'.$binding, $code, $issue->verifier);
            DB::table('otp_issues')->where('id', $issue->id)->update($valid || $issue->wrong_attempts === 4
                ? ['consumed_at' => now(), 'verifier' => str_repeat('0', 64), 'wrong_attempts' => $issue->wrong_attempts + ($valid ? 0 : 1)]
                : ['wrong_attempts' => $issue->wrong_attempts + 1]);

            return $valid;
        }, 3);
    }
}
