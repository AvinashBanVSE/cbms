<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/**
 * Resolves exact generation-scoped credentials injected by the runtime secret manager as process variables.
 *
 * Source-manager names such as MAILJET_API_KEY and MAILJET_SECRET_KEY must be mapped
 * outside the application to the canonical variables returned by RuntimeProviderEmailCredentialVariables.
 * Direct global provider names are intentionally never read here.
 */
final class RuntimeProviderEmailCredentialResolver implements ProviderEmailCredentialResolver
{
    public function resolve(ProviderEmailConnection $connection): ProviderEmailCredential
    {
        $secret = self::environment(RuntimeProviderEmailCredentialVariables::secret(
            $connection->credentialReference, $connection->credentialGeneration));
        if ($secret === null) {
            throw new InvalidArgumentException('Provider Email credential is unavailable.');
        }

        if ($connection->settings instanceof SmtpEmailConnectionSettings) {
            $username = self::environment(RuntimeProviderEmailCredentialVariables::username(
                $connection->credentialReference, $connection->credentialGeneration));
            if ($username === null || trim($username) === '') {
                throw new InvalidArgumentException('Provider Email credential is unavailable.');
            }

            return ProviderEmailCredential::smtp($connection->credentialReference, $connection->credentialGeneration,
                $username, $secret);
        }

        if ($connection->settings instanceof MailjetEmailConnectionSettings) {
            $apiKey = self::environment(RuntimeProviderEmailCredentialVariables::username(
                $connection->credentialReference, $connection->credentialGeneration));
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
