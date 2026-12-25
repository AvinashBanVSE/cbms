<?php

declare(strict_types=1);

namespace App\Application\Communication;

/** Canonical names for generation-scoped provider credential variables injected by the secret manager. */
final class RuntimeProviderEmailCredentialVariables
{
    public static function prefix(string $credentialReference, int $credentialGeneration): string
    {
        return 'CBMS_PROVIDER_EMAIL_CREDENTIAL_'.strtoupper(hash('sha256', $credentialReference))
            .'_G'.$credentialGeneration;
    }

    public static function username(string $credentialReference, int $credentialGeneration): string
    {
        return self::prefix($credentialReference, $credentialGeneration).'_USERNAME';
    }

    public static function secret(string $credentialReference, int $credentialGeneration): string
    {
        return self::prefix($credentialReference, $credentialGeneration).'_SECRET';
    }
}
