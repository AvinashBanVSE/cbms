<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\DatabaseRecoveryNoticeDispatchAdmission;
use App\Application\Communication\MailjetEmailConnectionSettings;
use App\Application\Communication\ProviderEmailConnection;
use App\Application\Communication\ProviderEmailCredentialResolver;
use App\Application\Communication\RecoveryNoticeDispatchAdmission;
use App\Application\Communication\RuntimeProviderEmailCredentialResolver;
use App\Application\Communication\SmtpEmailConnectionSettings;
use App\Application\Communication\SmtpEmailTlsMode;
use App\Application\Communication\ZohoCpaasDataCenter;
use App\Application\Communication\ZohoCpaasEmailConnectionSettings;
use InvalidArgumentException;
use Tests\TestCase;

final class RuntimeProviderEmailCredentialResolverTest extends TestCase
{
    public function test_runtime_secret_resolution_is_bound_to_exact_reference_and_generation(): void
    {
        $connection = new ProviderEmailConnection('provider.smtp', 1, '0194f7b9-8c0a-7e12-8a2b-0ab7dd04a901', 3,
            'credential.smtp', 8, new SmtpEmailConnectionSettings('smtp.example.test', 587, SmtpEmailTlsMode::StartTls));
        $prefix = self::variablePrefix($connection->credentialReference, $connection->credentialGeneration);
        self::setRuntimeSecret($prefix.'_SECRET', 'synthetic-smtp-secret');
        self::setRuntimeSecret($prefix.'_USERNAME', 'synthetic-smtp-user');

        try {
            $credential = (new RuntimeProviderEmailCredentialResolver)->resolve($connection);
            self::assertSame($connection->credentialReference, $credential->reference);
            self::assertSame(8, $credential->generation);
            self::assertSame('smtp', $credential->kind);
            self::assertSame('synthetic-smtp-user', $credential->username());
            self::assertSame('synthetic-smtp-secret', $credential->secret());
            ob_start();
            var_dump($credential);
            $debug = ob_get_clean();
            self::assertIsString($debug);
            self::assertStringNotContainsString('synthetic-smtp-secret', $debug);
            self::assertStringContainsString('[redacted]', $debug);
        } finally {
            self::clearRuntimeSecret($prefix.'_SECRET');
            self::clearRuntimeSecret($prefix.'_USERNAME');
        }
    }

    public function test_zoho_runtime_secret_binding_resolves_only_the_exact_generation(): void
    {
        $connection = new ProviderEmailConnection('provider.zoho-cpaas-email', 1, '0194f7b9-8c0a-7e12-8a2b-0ab7dd04a903', 3,
            'credential.zoho', 4, new ZohoCpaasEmailConnectionSettings(ZohoCpaasDataCenter::Europe));
        $prefix = self::variablePrefix($connection->credentialReference, $connection->credentialGeneration);
        self::setRuntimeSecret($prefix.'_SECRET', 'synthetic-zoho-secret');

        try {
            $credential = (new RuntimeProviderEmailCredentialResolver)->resolve($connection);
            self::assertSame('zoho_cpaas_api_key', $credential->kind);
            self::assertSame('credential.zoho', $credential->reference);
            self::assertSame(4, $credential->generation);
            self::assertSame('synthetic-zoho-secret', $credential->secret());
        } finally {
            self::clearRuntimeSecret($prefix.'_SECRET');
        }
    }

    public function test_missing_or_stale_runtime_generation_fails_closed(): void
    {
        $connection = new ProviderEmailConnection('provider.zoho-cpaas-email', 1, '0194f7b9-8c0a-7e12-8a2b-0ab7dd04a902', 3,
            'credential.zoho', 4, new ZohoCpaasEmailConnectionSettings(ZohoCpaasDataCenter::Europe));
        $oldPrefix = self::variablePrefix($connection->credentialReference, 3);
        self::setRuntimeSecret($oldPrefix.'_SECRET', 'synthetic-zoho-secret');

        try {
            $this->expectException(InvalidArgumentException::class);
            (new RuntimeProviderEmailCredentialResolver)->resolve($connection);
        } finally {
            self::clearRuntimeSecret($oldPrefix.'_SECRET');
        }
    }

    public function test_mailjet_runtime_binding_uses_exact_api_key_and_secret_generation(): void
    {
        $connection = new ProviderEmailConnection('provider.mailjet_email', 1, '0194f7b9-8c0a-7e12-8a2b-0ab7dd04a904', 3,
            'credential.mailjet', 6, new MailjetEmailConnectionSettings);
        $prefix = self::variablePrefix($connection->credentialReference, $connection->credentialGeneration);
        self::setRuntimeSecret($prefix.'_SECRET', 'synthetic-mailjet-secret');
        self::setRuntimeSecret($prefix.'_USERNAME', 'synthetic-mailjet-api-key');

        try {
            $credential = (new RuntimeProviderEmailCredentialResolver)->resolve($connection);
            self::assertSame('mailjet_api', $credential->kind);
            self::assertSame('synthetic-mailjet-api-key', $credential->username());
            self::assertSame('synthetic-mailjet-secret', $credential->secret());
        } finally {
            self::clearRuntimeSecret($prefix.'_SECRET');
            self::clearRuntimeSecret($prefix.'_USERNAME');
        }
    }

    public function test_application_binds_production_admission_and_runtime_secret_resolver(): void
    {
        self::assertInstanceOf(DatabaseRecoveryNoticeDispatchAdmission::class, app(RecoveryNoticeDispatchAdmission::class));
        self::assertInstanceOf(RuntimeProviderEmailCredentialResolver::class, app(ProviderEmailCredentialResolver::class));
    }

    private static function variablePrefix(string $reference, int $generation): string
    {
        return 'CBMS_PROVIDER_EMAIL_CREDENTIAL_'.strtoupper(hash('sha256', $reference)).'_G'.$generation;
    }

    private static function setRuntimeSecret(string $name, string $value): void
    {
        putenv($name.'='.$value);
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
    }

    private static function clearRuntimeSecret(string $name): void
    {
        putenv($name);
        unset($_ENV[$name], $_SERVER[$name]);
    }
}
