<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\TrustedIngressProvider;
use App\Application\Security\MainPortalSessionGatewayContract;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Tests\TestCase;

final class MainPortalSessionControllerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_protected_login_route_binds_exact_gateway_inputs_and_returns_session(): void
    {
        $target = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $identity = CanonicalIdentifier::generate();
        $ingress = CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 3);
        $this->app->instance(TrustedIngressProvider::class, new class($ingress) implements TrustedIngressProvider
        {
            public function __construct(private readonly CanonicalIngress $ingress) {}

            public function resolve(Request $request): CanonicalIngress
            {
                return $this->ingress;
            }
        });
        $gateway = $this->createMock(MainPortalSessionGatewayContract::class);
        $gateway->expects(self::once())->method('login')->with(
            $target, $ingress, $account, $identity, 'AB1234', 'email', 'owner@example.test', 'secret', '123456', true,
        )->willReturn(['id' => CanonicalIdentifier::generate()->value, 'secret' => 'session-secret']);
        $this->app->instance(MainPortalSessionGatewayContract::class, $gateway);

        $this->postJson('/api/v1/main-portal/'.$target->value.'/session/login', [
            'account' => $account->value, 'identity' => $identity->value, 'user_code' => 'AB1234',
            'identifier_kind' => 'email', 'identifier' => 'owner@example.test', 'password' => 'secret',
            'mfa_code' => '123456', 'request_restricted_admission' => true,
        ])->assertOk()->assertJson(['secret' => 'session-secret']);
    }

    public function test_protected_logout_and_own_session_routes_use_the_same_gateway_boundary(): void
    {
        $target = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $session = CanonicalIdentifier::generate();
        $ingress = CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 2);
        $this->app->instance(TrustedIngressProvider::class, new class($ingress) implements TrustedIngressProvider
        {
            public function __construct(private readonly CanonicalIngress $ingress) {}

            public function resolve(Request $request): CanonicalIngress
            {
                return $this->ingress;
            }
        });
        $gateway = $this->createMock(MainPortalSessionGatewayContract::class);
        $gateway->expects(self::once())->method('logout')->with($target, $ingress, $account, $session, 'session-secret');
        $gateway->expects(self::once())->method('ownSessions')->with($target, $ingress, $account, $session, 'session-secret')
            ->willReturn([['id' => $session->value, 'client' => 'web', 'current' => true]]);
        $this->app->instance(MainPortalSessionGatewayContract::class, $gateway);

        $this->postJson('/api/v1/main-portal/'.$target->value.'/session/logout', [
            'account' => $account->value, 'session' => $session->value, 'secret' => 'session-secret',
        ])->assertOk()->assertExactJson(['status' => 'logged_out']);
        $this->postJson('/api/v1/main-portal/'.$target->value.'/session/own', [
            'account' => $account->value, 'session' => $session->value, 'secret' => 'session-secret',
        ])->assertOk()->assertExactJson(['sessions' => [['id' => $session->value, 'client' => 'web', 'current' => true]]]);
    }

    public function test_login_route_rejects_requests_without_a_verified_ingress_before_gateway(): void
    {
        $gateway = $this->createMock(MainPortalSessionGatewayContract::class);
        $gateway->expects(self::never())->method('login');
        $this->app->instance(MainPortalSessionGatewayContract::class, $gateway);

        $this->postJson('/api/v1/main-portal/'.CanonicalIdentifier::generate()->value.'/session/login', [
            'account' => CanonicalIdentifier::generate()->value, 'identity' => CanonicalIdentifier::generate()->value,
            'user_code' => 'AB1234', 'identifier_kind' => 'email', 'identifier' => 'owner@example.test',
            'password' => 'secret',
        ])->assertStatus(500)->assertExactJson(['message' => 'The request could not be completed.']);
    }

    public function test_protected_bulk_session_routes_require_gateway_reauthentication_boundary(): void
    {
        $target = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $session = CanonicalIdentifier::generate();
        $revoked = CanonicalIdentifier::generate();
        $ingress = CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 2);
        $this->app->instance(TrustedIngressProvider::class, new class($ingress) implements TrustedIngressProvider
        {
            public function __construct(private readonly CanonicalIngress $ingress) {}

            public function resolve(Request $request): CanonicalIngress
            {
                return $this->ingress;
            }
        });
        $gateway = $this->createMock(MainPortalSessionGatewayContract::class);
        $gateway->expects(self::once())->method('logoutAll')->with(
            $target, $ingress, $account, $session, 'session-secret', 'password', '654321',
        );
        $gateway->expects(self::once())->method('revokeOwn')->with(
            $target, $ingress, $account, $session, 'session-secret', 'password', '654321', [$revoked],
        );
        $this->app->instance(MainPortalSessionGatewayContract::class, $gateway);

        $this->postJson('/api/v1/main-portal/'.$target->value.'/session/logout-all', [
            'account' => $account->value, 'session' => $session->value, 'secret' => 'session-secret',
            'password' => 'password', 'mfa_code' => '654321',
        ])->assertOk()->assertExactJson(['status' => 'logged_out_all']);
        $this->postJson('/api/v1/main-portal/'.$target->value.'/session/revoke-own', [
            'account' => $account->value, 'session' => $session->value, 'secret' => 'session-secret',
            'password' => 'password', 'mfa_code' => '654321', 'sessions' => [$revoked->value],
        ])->assertOk()->assertExactJson(['status' => 'revoked']);
    }
}
