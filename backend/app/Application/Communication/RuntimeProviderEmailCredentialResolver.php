<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/** Resolves exact generation-scoped credentials injected by the runtime secret manager as process variables. */
final class RuntimeProviderEmailCredentialResolver implements ProviderEmailCredentialResolver
{
    public function resolve(ProviderEmailConnection $connection): ProviderEmailCredential
    {
        $prefix = 'CBMS_PROVIDER_EMAIL_CREDENTIAL_'.strtoupper(hash('sha256', $connection->credentialReference))
            .'_G'.$connection->credentialGeneration;
        $secret = self::environment($prefix.'_SECRET');
        if ($secret === null) {
            throw new InvalidArgumentException('Provider Email credential is unavailable.');
        }

        if ($connection->settings instanceof SmtpEmailConnectionSettings) {
            $username = self::environment($prefix.'_USERNAME');
            if ($username === null || trim($username) === '') {
                throw new InvalidArgumentException('Provider Email credential is unavailable.');
            }

            return ProviderEmailCredential::smtp($connection->credentialReference, $connection->credentialGeneration,
                $username, $secret);
        }

        if ($connection->settings instanceof MailjetEmailConnectionSettings) {
            $apiKey = self::environment($prefix.'_USERNAME');
            if ($apiKey === null) {
                throw new InvalidArgumentException('Provider Email credential is unavailable.');
            }

            return ProviderEmailCredential::mailjet($connection->credentialReference, $connection->credentialGeneration,
                $apiKey, $secret);
        }

        return ProviderEmailCredential::zohoCpaas($connection->credentialReference, $connection->credentialGeneration, $secret);
    }

    private static function environment(string $name): ?string
    {
        $value = getenv($name);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
