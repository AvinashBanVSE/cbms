<?php

declare(strict_types=1);

namespace App\Application\Installation;

/** GF-05B implementation must use protected random issuance, one-way verifier and constant-time proof. */
interface DeploymentSecretVerifier
{
    public function issueVerifier(string $secret, string $protectedKey): string;

    public function matches(string $secret, string $protectedKey, string $storedVerifier): bool;
}
