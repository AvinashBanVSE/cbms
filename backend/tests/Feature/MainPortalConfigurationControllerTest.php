<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Configuration\MainPortalConfigurationGatewayContract;
use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\TrustedIngressProvider;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Http\Request;
use Tests\TestCase;

final class MainPortalConfigurationControllerTest extends TestCase
{
    public function test_configuration_route_rejects_missing_authenticated_change_fields_before_gateway(): void
    {
        $gateway = $this->createMock(MainPortalConfigurationGatewayContract::class);
        $gateway->expects(self::never())->method('writeSessionPolicy');
        $gateway->expects(self::never())->method('writeSecurityPolicy');
        $this->app->instance(MainPortalConfigurationGatewayContract::class, $gateway);

        $this->postJson('/api/v1/main-portal/'.CanonicalIdentifier::generate()->value.'/configuration/session', [])
            ->assertStatus(422)->assertExactJson(['message' => 'The request is invalid.']);
    }

    public function test_configuration_route_delegates_a_bounded_non_serving_security_change(): void
    {
        $target = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $session = CanonicalIdentifier::generate();
        $gateway = $this->createMock(MainPortalConfigurationGatewayContract::class);
        $gateway->expects(self::once())->method('writeSecurityPolicy')->willReturn('configuration-attempt');
        $this->app->instance(MainPortalConfigurationGatewayContract::class, $gateway);
        $ingress = $this->createMock(TrustedIngressProvider::class);
        $ingress->expects(self::once())->method('resolve')->with(self::isInstanceOf(Request::class))
            ->willReturn(CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4));
        $this->app->instance(TrustedIngressProvider::class, $ingress);

        $this->postJson('/api/v1/main-portal/'.$target->value.'/configuration/security', [
            'account' => $account->value, 'session' => $session->value, 'secret' => 'session-secret',
            'password' => 'fresh-password', 'operation' => 'security_policy.configure',
            'values' => ['security.login_mfa' => true], 'expected_revisions' => ['security.login_mfa' => 2],
            'request_key' => 'configuration-request-01',
        ])->assertOk()->assertExactJson(['attempt' => 'configuration-attempt', 'serving' => false]);
    }

    public function test_configuration_route_delegates_a_bounded_non_serving_session_change(): void
    {
        $target = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $session = CanonicalIdentifier::generate();
        $gateway = $this->createMock(MainPortalConfigurationGatewayContract::class);
        $gateway->expects(self::once())->method('writeSessionPolicy')->willReturn('session-configuration-attempt');
        $this->app->instance(MainPortalConfigurationGatewayContract::class, $gateway);
        $ingress = $this->createMock(TrustedIngressProvider::class);
        $ingress->expects(self::once())->method('resolve')->with(self::isInstanceOf(Request::class))
            ->willReturn(CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4));
        $this->app->instance(TrustedIngressProvider::class, $ingress);

        $this->postJson('/api/v1/main-portal/'.$target->value.'/configuration/session', [
            'account' => $account->value, 'session' => $session->value, 'secret' => 'session-secret',
            'password' => 'fresh-password', 'mfa_code' => '123456', 'operation' => 'session_policy.configure',
            'values' => ['session.web_minutes' => 30, 'session.idle_minutes' => 15],
            'expected_revisions' => ['session.web_minutes' => 2, 'session.idle_minutes' => 1],
            'request_key' => 'session-configuration-request-01', 'controlled_retry' => true,
        ])->assertOk()->assertExactJson(['attempt' => 'session-configuration-attempt', 'serving' => false]);
    }
}
