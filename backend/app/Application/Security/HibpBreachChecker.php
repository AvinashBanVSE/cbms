<?php

declare(strict_types=1);

namespace App\Application\Security;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use SensitiveParameter;

/** Password never leaves this process; only the SHA-1 five-character prefix is requested. */
final class HibpBreachChecker implements BreachChecker
{
    public function __construct(private readonly ?LocalBreachDataset $fallback = null) {}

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
            if ($body === '' || strlen($body) > 100000) {
                throw new RuntimeException('Invalid breach response.');
            }

            return BreachRange::contains($body, substr($digest, 5));
        } catch (\Throwable $e) {
            return $this->fallback?->isBreached($password)
                ?? throw new RuntimeException('Breach validation unavailable.', 0, $e);
        }
    }
}
