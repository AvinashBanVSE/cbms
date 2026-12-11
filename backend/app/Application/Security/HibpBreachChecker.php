<?php

declare(strict_types=1);

namespace App\Application\Security;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use SensitiveParameter;

/** Password never leaves this process; only the SHA-1 five-character prefix is requested. */
final class HibpBreachChecker implements BreachChecker
{
    public function isBreached(#[SensitiveParameter] string $password): bool
    {
        $digest = strtoupper(sha1($password));
        try {
            $response = Http::timeout(3)->withHeaders(['Add-Padding' => 'true'])
                ->get('https://api.pwnedpasswords.com/range/'.substr($digest, 0, 5));
            if (! $response->successful()) {
                throw new RuntimeException('Breach source unavailable.');
            }
            $body = $response->body();
            if (strlen($body) > 100000 || ! preg_match('/\A[A-F0-9]{35}:[0-9]+(?:\r?\n[A-F0-9]{35}:[0-9]+)*\r?\n?\z/D', $body)) {
                throw new RuntimeException('Invalid breach response.');
            }
            foreach (explode("\n", trim($body)) as $line) {
                if (hash_equals(substr($digest, 5), substr($line, 0, 35))) {
                    return (int) substr($line, 36) > 0;
                }
            }

            return false;
        } catch (\Throwable $e) {
            throw new RuntimeException('Breach validation unavailable.', 0, $e);
        }
    }
}
