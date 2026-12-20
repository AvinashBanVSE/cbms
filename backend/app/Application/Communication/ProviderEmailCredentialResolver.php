<?php

declare(strict_types=1);

namespace App\Application\Communication;

/** Boundary to an approved secret store; no source-controlled or logged credential implementation is provided. */
interface ProviderEmailCredentialResolver
{
    public function resolve(ProviderEmailConnection $connection): ProviderEmailCredential;
}
