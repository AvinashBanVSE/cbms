<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Internal proof ledger. Dispatch must use a separately qualified protected-purpose route. */
final class DeliveredOtp
{
    public function __construct(private readonly SecretVerifier $verifiers) {}

    public function issue(CanonicalIdentifier $account, string $purpose): string
    {
        if ($purpose === '' || strlen($purpose) > 80) {
            throw new InvalidArgumentException('Invalid OTP purpose.');
        }

        $issued = DB::transaction(function () use ($account, $purpose): ?string {
            DB::table('user_masters')->where('id', $account->value)->lockForUpdate()->firstOrFail();
            DB::table('otp_channels')->insertOrIgnore(['user_id' => $account->value, 'purpose' => $purpose]);
            $channel = DB::table('otp_channels')->where('user_id', $account->value)
                ->where('purpose', $purpose)->lockForUpdate()->first();
            if ($channel === null || ($channel->blocked_until !== null && now()->lt($channel->blocked_until))) {
                throw new InvalidArgumentException('OTP temporarily unavailable.');
            }
            $resends = (int) $channel->resends;
            $lastIssued = $channel->last_issued_at;
            if ($channel->blocked_until !== null && now()->gte($channel->blocked_until)) {
                $resends = 0;
                $lastIssued = null;
            }
            if ($lastIssued !== null) {
                if (now()->diffInSeconds($lastIssued) < 60) {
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
                ->whereNull('consumed_at')->update(['consumed_at' => now()]);
            DB::table('otp_issues')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'user_id' => $account->value,
                'purpose' => $purpose, 'verifier' => $this->verifiers->digest($purpose, $code),
                'expires_at' => now()->addMinutes(5), 'created_at' => now(),
            ]);
            DB::table('otp_channels')->where('user_id', $account->value)->where('purpose', $purpose)
                ->update(['resends' => $resends, 'last_issued_at' => now(), 'blocked_until' => null]);

            return $code;
        }, 3);
        if ($issued === null) {
            throw new InvalidArgumentException('OTP allowance exhausted.');
        }

        return $issued;
    }

    public function verify(CanonicalIdentifier $account, string $purpose, string $code): bool
    {
        return DB::transaction(function () use ($account, $purpose, $code): bool {
            DB::table('otp_channels')->where('user_id', $account->value)->where('purpose', $purpose)->lockForUpdate()->first();
            $issue = DB::table('otp_issues')->where('user_id', $account->value)->where('purpose', $purpose)
                ->whereNull('consumed_at')->orderByDesc('created_at')->lockForUpdate()->first();
            if ($issue === null || now()->gte($issue->expires_at) || (int) $issue->wrong_attempts >= 5) {
                return false;
            }
            $valid = preg_match('/^[0-9]{6}$/D', $code) === 1 &&
                $this->verifiers->matches($purpose, $code, $issue->verifier);
            DB::table('otp_issues')->where('id', $issue->id)->update($valid || (int) $issue->wrong_attempts === 4
                ? ['consumed_at' => now(), 'wrong_attempts' => $issue->wrong_attempts + ($valid ? 0 : 1)]
                : ['wrong_attempts' => $issue->wrong_attempts + 1]);

            return $valid;
        }, 3);
    }
}
