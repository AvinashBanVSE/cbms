<?php

declare(strict_types=1);

namespace App\Application\Installation;

use InvalidArgumentException;
use SensitiveParameter;

/** Keyed one-way deployment-secret verifier; issuance and protected-console authority remain separate. */
final class HmacDeploymentSecretVerifier implements DeploymentSecretVerifier
{
    public function issueVerifier(#[SensitiveParameter] string $secret, #[SensitiveParameter] string $protectedKey): string
    {
        if ($secret === '' || $protectedKey === '') {
            throw new InvalidArgumentException('Invalid deployment secret verifier input.');
        }

        return hash_hmac('sha256', $secret, $protectedKey);
    }

    public function matches(#[SensitiveParameter] string $secret, #[SensitiveParameter] string $protectedKey,
        string $storedVerifier): bool
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $storedVerifier) !== 1) {
            return false;
        }

        try {
            $expected = $this->issueVerifier($secret, $protectedKey);
        } catch (InvalidArgumentException) {
            return false;
        }

        return hash_equals($storedVerifier, $expected);
    }
}
