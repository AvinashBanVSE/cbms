<?php

declare(strict_types=1);

namespace App\Application\Security;

use InvalidArgumentException;
use SensitiveParameter;

final class SecretVerifier
{
    public function digest(string $purpose, #[SensitiveParameter] string $secret): string
    {
        if ($purpose === '' || $secret === '') {
            throw new InvalidArgumentException('Invalid secret purpose.');
        }
        $key = config('app.key');
        if (! is_string($key) || $key === '') {
            throw new InvalidArgumentException('Missing protected verifier key.');
        }

        return hash_hmac('sha256', $purpose."\0".$secret, $key);
    }

    public function matches(string $purpose, #[SensitiveParameter] string $secret, string $stored): bool
    {
        return hash_equals($stored, $this->digest($purpose, $secret));
    }
}
