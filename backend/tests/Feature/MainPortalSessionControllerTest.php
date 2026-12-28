<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\RequestAttributeTrustedIngressProvider;
use App\Application\Execution\TrustedIngressProvider;
use App\Application\Installation\MainPortalOperationalOverviewContract;
use App\Application\Installation\ProtectedConsoleAuthority;
use App\Application\Installation\ProtectedConsolePurpose;
use App\Application\Installation\RequestAttributeProtectedConsoleAuthority;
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

    public function test_restricted_admission_routes_list_and_complete_only_through_the_gateway(): void
    {
        $target = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $flow = CanonicalIdentifier::generate();
        $selected = CanonicalIdentifier::generate();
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
        $gateway->expects(self::once())->method('restrictedAdmissionOptions')->with(
            $target, $ingress, $account, $flow, 'restricted-flow-secret',
        )->willReturn([['id' => $selected->value, 'client' => 'web']]);
        $gateway->expects(self::once())->method('completeRestrictedAdmission')->with(
            $target, $ingress, $account, $flow, 'restricted-flow-secret', $selected,
        )->willReturn(['id' => CanonicalIdentifier::generate()->value, 'secret' => 'session-secret']);
        $this->app->instance(MainPortalSessionGatewayContract::class, $gateway);

        $this->postJson('/api/v1/main-portal/'.$target->value.'/session/restricted-admission/options', [
            'account' => $account->value, 'flow' => $flow->value, 'secret' => 'restricted-flow-secret',
        ])->assertOk()->assertExactJson(['sessions' => [['id' => $selected->value, 'client' => 'web']]]);
        $this->postJson('/api/v1/main-portal/'.$target->value.'/session/restricted-admission/complete', [
            'account' => $account->value, 'flow' => $flow->value,
            'secret' => 'restricted-flow-secret', 'selected_session' => $selected->value,
        ])->assertOk()->assertJsonPath('secret', 'session-secret');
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
        $gateway->expects(self::once())->method('logout')->with($target, $ingress, $account, $session, 'session-secret')
            ->willReturn('revoked');
        $gateway->expects(self::once())->method('ownSessions')->with($target, $ingress, $account, $session, 'session-secret')
            ->willReturn([['id' => $session->value, 'client' => 'web', 'current' => true]]);
        $this->app->instance(MainPortalSessionGatewayContract::class, $gateway);

        $this->postJson('/api/v1/main-portal/'.$target->value.'/session/logout', [
            'account' => $account->value, 'session' => $session->value, 'secret' => 'session-secret',
        ])->assertOk()->assertExactJson(['status' => 'revoked']);
        $this->postJson('/api/v1/main-portal/'.$target->value.'/session/own', [
            'account' => $account->value, 'session' => $session->value, 'secret' => 'session-secret',
        ])->assertOk()->assertExactJson(['sessions' => [['id' => $session->value, 'client' => 'web', 'current' => true]]]);
    }

    public function test_protected_security_activity_route_uses_the_authenticated_account_projection(): void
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
        $activity = [[
            'id' => CanonicalIdentifier::generate()->value,
            'event' => 'security.login_succeeded',
            'session' => $session->value,
            'recorded_at' => '2026-12-22T12:00:00Z',
        ]];
        $gateway = $this->createMock(MainPortalSessionGatewayContract::class);
        $gateway->expects(self::once())->method('ownSecurityActivity')->with(
            $target, $ingress, $account, $session, 'session-secret', 2,
        )->willReturn($activity);
        $this->app->instance(MainPortalSessionGatewayContract::class, $gateway);

        $this->postJson('/api/v1/main-portal/'.$target->value.'/session/security-activity', [
            'account' => $account->value, 'session' => $session->value, 'secret' => 'session-secret', 'limit' => 2,
        ])->assertOk()->assertExactJson(['activity' => $activity]);
    }

    public function test_protected_owner_route_delegates_to_existing_owner_session_boundary(): void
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
        $gateway->expects(self::once())->method('assertOwnerSession')->with($target, $ingress, $account, $session, 'session-secret');
        $this->app->instance(MainPortalSessionGatewayContract::class, $gateway);

        $this->postJson('/api/v1/main-portal/'.$target->value.'/session/owner', [
            'account' => $account->value, 'session' => $session->value, 'secret' => 'session-secret',
        ])->assertOk()->assertExactJson(['status' => 'owner_verified']);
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
        $gateway->expects(self::once())->method('logoutOthers')->with(
            $target, $ingress, $account, $session, 'session-secret', 'password', '654321',
        );
        $gateway->expects(self::once())->method('revokeOwn')->with(
            $target, $ingress, $account, $session, 'session-secret', 'password', '654321', [$revoked],
        )->willReturn([['session' => $revoked->value, 'outcome' => 'revoked']]);
        $this->app->instance(MainPortalSessionGatewayContract::class, $gateway);

        $this->postJson('/api/v1/main-portal/'.$target->value.'/session/logout-all', [
            'account' => $account->value, 'session' => $session->value, 'secret' => 'session-secret',
            'password' => 'password', 'mfa_code' => '654321',
        ])->assertOk()->assertExactJson(['status' => 'logged_out_all']);
        $this->postJson('/api/v1/main-portal/'.$target->value.'/session/logout-others', [
            'account' => $account->value, 'session' => $session->value, 'secret' => 'session-secret',
            'password' => 'password', 'mfa_code' => '654321',
        ])->assertOk()->assertExactJson(['status' => 'logged_out_others']);
        $this->postJson('/api/v1/main-portal/'.$target->value.'/session/revoke-own', [
            'account' => $account->value, 'session' => $session->value, 'secret' => 'session-secret',
            'password' => 'password', 'mfa_code' => '654321', 'sessions' => [$revoked->value],
        ])->assertOk()->assertExactJson([
            'status' => 'revoked',
            'outcomes' => [['session' => $revoked->value, 'outcome' => 'revoked']],
        ]);
    }

    public function test_suspicious_session_route_requires_confirmation_and_delegates_safe_revocation(): void
    {
        $target = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $current = CanonicalIdentifier::generate();
        $suspicious = CanonicalIdentifier::generate();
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
        $gateway->expects(self::once())->method('reportSuspicious')->with(
            $target, $ingress, $account, $current, 'session-secret', 'password', '654321', $suspicious,
        )->willReturn('revoked');
        $this->app->instance(MainPortalSessionGatewayContract::class, $gateway);

        $this->postJson('/api/v1/main-portal/'.$target->value.'/session/report-suspicious', [
            'account' => $account->value, 'session' => $current->value,
            'suspicious_session' => $suspicious->value, 'secret' => 'session-secret',
            'password' => 'password', 'mfa_code' => '654321', 'confirm' => true,
        ])->assertOk()->assertExactJson(['status' => 'reported', 'revocation' => 'revoked']);

        $gateway->expects(self::never())->method('reportSuspicious');
        $this->postJson('/api/v1/main-portal/'.$target->value.'/session/report-suspicious', [
            'account' => $account->value, 'session' => $current->value,
            'suspicious_session' => $suspicious->value, 'secret' => 'session-secret',
            'password' => 'password', 'confirm' => false,
        ])->assertStatus(422)->assertExactJson(['message' => 'The request is invalid.']);
    }

    public function test_protected_main_portal_overview_requires_platform_ingress(): void
    {
        $target = CanonicalIdentifier::generate();
        $ingress = CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4);
        $this->app->instance(TrustedIngressProvider::class, new class($ingress) implements TrustedIngressProvider
        {
            public function __construct(private readonly CanonicalIngress $ingress) {}

            public function resolve(Request $request): CanonicalIngress
            {
                return $this->ingress;
            }
        });
        $overview = $this->createMock(MainPortalOperationalOverviewContract::class);
        $overview->expects(self::once())->method('read')->with($target)->willReturn([
            'target' => $target->value, 'portal' => CanonicalIdentifier::generate()->value,
            'owner' => CanonicalIdentifier::generate()->value, 'installation' => 'installed',
            'generation' => 2, 'settings' => [], 'operations' => [],
        ]);
        $this->app->instance(MainPortalOperationalOverviewContract::class, $overview);

        $this->getJson('/api/v1/main-portal/'.$target->value.'/overview')
            ->assertOk()->assertJsonPath('installation', 'installed');
    }

    public function test_protected_main_portal_overview_rejects_non_platform_ingress_before_read(): void
    {
        $target = CanonicalIdentifier::generate();
        $this->app->instance(TrustedIngressProvider::class, new class implements TrustedIngressProvider
        {
            public function resolve(Request $request): CanonicalIngress
            {
                return CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'external', 1);
            }
        });
        $overview = $this->createMock(MainPortalOperationalOverviewContract::class);
        $overview->expects(self::never())->method('read');
        $this->app->instance(MainPortalOperationalOverviewContract::class, $overview);

        $this->getJson('/api/v1/main-portal/'.$target->value.'/overview')
            ->assertStatus(500)->assertExactJson(['message' => 'The request could not be completed.']);
    }

    public function test_request_attribute_console_adapter_delegates_only_to_prequalified_authority(): void
    {
        $target = CanonicalIdentifier::generate();
        $authority = $this->createMock(ProtectedConsoleAuthority::class);
        $authority->expects(self::once())->method('assertAuthorized')->with($target, ProtectedConsolePurpose::MainPortalSetupOverview);
        $request = Request::create('/api/v1/main-portal/'.$target->value.'/overview');
        $request->attributes->set(RequestAttributeTrustedIngressProvider::ATTRIBUTE,
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 1));
        $request->attributes->set(RequestAttributeProtectedConsoleAuthority::ATTRIBUTE, $authority);

        (new RequestAttributeProtectedConsoleAuthority($request))->assertAuthorized($target, ProtectedConsolePurpose::MainPortalSetupOverview);
    }
}
