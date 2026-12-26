<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\MailjetEmailConnectionSettings;
use App\Application\Communication\MailjetEmailProviderAdapter;
use App\Application\Communication\MailjetProviderConfigurationQualificationProbe;
use App\Application\Communication\ProviderChannel;
use App\Application\Communication\ProviderConfigurationKind;
use App\Application\Communication\ProviderConfigurationQualificationRequest;
use App\Application\Communication\ProviderEmailConnection;
use App\Application\Communication\ProviderEmailCredential;
use App\Application\Communication\ProviderEmailCredentialResolver;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class MailjetProviderConfigurationQualificationProbeTest extends TestCase
{
    public function test_read_only_profile_check_qualifies_exact_mailjet_connection(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.mailjet.com/v3.1/REST/myprofile' => Http::response(['ID' => 12], 200)]);
        $probe = new MailjetProviderConfigurationQualificationProbe(app(Factory::class),
            new class implements ProviderEmailCredentialResolver
            {
                public function resolve(ProviderEmailConnection $connection): ProviderEmailCredential
                {
                    return ProviderEmailCredential::mailjet($connection->credentialReference,
                        $connection->credentialGeneration, 'synthetic-key', 'synthetic-secret');
                }
            });

        $observation = $probe->inspect($this->request());

        self::assertSame('qualified', $observation->result->value);
        self::assertSame('mailjet:account-profile', $observation->providerRightsReference);
        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://api.mailjet.com/v3.1/REST/myprofile'
                && $request->method() === 'GET'
                && $request->hasHeader('Authorization', 'Basic '.base64_encode('synthetic-key:synthetic-secret'));
        });
    }

    public function test_profile_client_error_is_not_qualified_and_never_retried(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.mailjet.com/v3.1/REST/myprofile' => Http::response([], 401)]);
        $probe = new MailjetProviderConfigurationQualificationProbe(app(Factory::class),
            new class implements ProviderEmailCredentialResolver
            {
                public function resolve(ProviderEmailConnection $connection): ProviderEmailCredential
                {
                    return ProviderEmailCredential::mailjet($connection->credentialReference,
                        $connection->credentialGeneration, 'synthetic-key', 'synthetic-secret');
                }
            });

        $observation = $probe->inspect($this->request());

        self::assertSame('not_qualified', $observation->result->value);
        self::assertCount(1, Http::recorded());
    }

    public function test_profile_rate_limit_is_indeterminate_and_never_retried(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.mailjet.com/v3.1/REST/myprofile' => Http::response([], 429)]);
        $probe = new MailjetProviderConfigurationQualificationProbe(app(Factory::class),
            new class implements ProviderEmailCredentialResolver
            {
                public function resolve(ProviderEmailConnection $connection): ProviderEmailCredential
                {
                    return ProviderEmailCredential::mailjet($connection->credentialReference,
                        $connection->credentialGeneration, 'synthetic-key', 'synthetic-secret');
                }
            });

        $observation = $probe->inspect($this->request());

        self::assertSame('indeterminate', $observation->result->value);
        self::assertSame('mailjet:profile:provider-error', $observation->evidenceReference);
        self::assertCount(1, Http::recorded());
    }

    private function request(): ProviderConfigurationQualificationRequest
    {
        return new ProviderConfigurationQualificationRequest(
            CanonicalIdentifier::fromString('0194f7b9-8c0a-7e12-8a2b-0ab7dd04a904'), 1,
            ProviderConfigurationKind::ProviderConnection, ProviderChannel::Email, 'provider_sandbox',
            'security_recovery_notice', MailjetEmailProviderAdapter::IDENTITY, MailjetEmailProviderAdapter::VERSION,
            new ProviderEmailConnection(MailjetEmailProviderAdapter::IDENTITY, MailjetEmailProviderAdapter::VERSION,
                '0194f7b9-8c0a-7e12-8a2b-0ab7dd04a904', 1, 'credential.mailjet', 6,
                new MailjetEmailConnectionSettings),
        );
    }
}
