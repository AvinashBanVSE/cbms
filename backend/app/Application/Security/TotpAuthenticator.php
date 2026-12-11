<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class TotpAuthenticator
{
    /** Internal enrollment requires separately validated password proof and exact restricted purpose. */
    public function enroll(CanonicalIdentifier $account, string $secret, string $code): void
    {
        if (strlen($secret) < 20 || ! $this->matches($secret, $code, intdiv(time(), 30))) {
            throw new InvalidArgumentException('Invalid authenticator proof.');
        }
        DB::transaction(function () use ($account, $secret): void {
            DB::table('user_masters')->where('id', $account->value)->lockForUpdate()->firstOrFail();
            if (DB::table('totp_authenticators')->where('user_id', $account->value)->exists()) {
                throw new InvalidArgumentException('Authenticator replacement requires existing proof.');
            }
            DB::table('totp_authenticators')->insert([
                'user_id' => $account->value, 'encrypted_secret' => Crypt::encryptString($secret),
                'last_step' => intdiv(time(), 30), 'enrolled_at' => now(),
            ]);
        }, 3);
    }

    public function challenge(CanonicalIdentifier $account, string $code): bool
    {
        return DB::transaction(function () use ($account, $code): bool {
            $row = DB::table('totp_authenticators')->where('user_id', $account->value)->lockForUpdate()->first();
            if ($row === null) {
                return false;
            }
            if ($row->window_started_at !== null && now()->diffInSeconds($row->window_started_at) < 60 &&
                (int) $row->failed_attempts >= 5) {
                return false;
            }
            $current = intdiv(time(), 30);
            $last = $row->last_step === null ? -1 : (int) $row->last_step;
            $secret = Crypt::decryptString($row->encrypted_secret);
            foreach ([$current - 1, $current, $current + 1] as $step) {
                if ($step > $last && $this->matches($secret, $code, $step)) {
                    DB::table('totp_authenticators')->where('user_id', $account->value)->update([
                        'last_step' => $step, 'failed_attempts' => 0, 'window_started_at' => null,
                    ]);

                    return true;
                }
            }
            $newWindow = $row->window_started_at === null || now()->diffInSeconds($row->window_started_at) >= 60;
            DB::table('totp_authenticators')->where('user_id', $account->value)->update([
                'failed_attempts' => $newWindow ? 1 : ((int) $row->failed_attempts + 1),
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
        $value = (unpack('N', substr($digest, $offset, 4))[1] & 0x7fffffff) % 1000000;

        return hash_equals(str_pad((string) $value, 6, '0', STR_PAD_LEFT), $code);
    }
}
