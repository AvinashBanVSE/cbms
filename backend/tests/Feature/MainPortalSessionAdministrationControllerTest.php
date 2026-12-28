<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\TrustedIngressProvider;
use App\Application\Security\MainPortalSessionAdministrationGatewayContract;
use App\Application\Security\SessionAdministrationOperation;
use App\Application\Security\SessionAdministrationProof;
use App\Application\Security\SessionAdministrationResult;
use App\Application\Security\SessionAdministrationTarget;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Http\Request;
use Tests\TestCase;

final class MainPortalSessionAdministrationControllerTest extends TestCase
{
    public function test_history_route_binds_exact_history_selection_and_returns_safe_projection(): void
    {
        $target = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $current = CanonicalIdentifier::generate();
        $subject = CanonicalIdentifier::generate();
        $first = CanonicalIdentifier::generate();
        $second = CanonicalIdentifier::generate();
        $ingress = CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4);
        $projection = [[
            'id' => $first->value, 'session' => CanonicalIdentifier::generate()->value,
            'operation' => 'sessions.revoke_other', 'outcome' => 'revoked',
            'expected_generation' => '1', 'actual_generation' => '1', 'recorded_at' => '2026-12-28T00:00:00+00:00',
        ]];

        $gateway = $this->createMock(MainPortalSessionAdministrationGatewayContract::class);
        $gateway->expects(self::once())->method('history')->with(
            $target, $ingress, $actor, $current, 'current-session-secret', $subject,
            self::callback(static fn (array $history): bool => count($history) === 2
                && $history[0]->value === $first->value
                && $history[1]->value === $second->value),
        )->willReturn($projection);
        $this->app->instance(MainPortalSessionAdministrationGatewayContract::class, $gateway);
        $ingressProvider = $this->createMock(TrustedIngressProvider::class);
        $ingressProvider->expects(self::once())->method('resolve')->with(self::isInstanceOf(Request::class))
            ->willReturn($ingress);
        $this->app->instance(TrustedIngressProvider::class, $ingressProvider);

        $this->postJson('/api/v1/main-portal/'.$target->value.'/sessions/history', [
            'account' => $actor->value,
            'session' => $current->value,
            'secret' => 'current-session-secret',
            'target_account' => $subject->value,
            'history' => [$first->value, $second->value],
        ])->assertOk()->assertExactJson(['history' => $projection])
            ->assertJsonMissingPath('secret')
            ->assertJsonMissingPath('reason')
            ->assertJsonMissingPath('password')
            ->assertJsonMissingPath('mfa_code');
    }

    public function test_view_other_route_binds_exact_selection_and_returns_only_bounded_projection(): void
    {
        $target = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $current = CanonicalIdentifier::generate();
        $subject = CanonicalIdentifier::generate();
        $first = CanonicalIdentifier::generate();
        $second = CanonicalIdentifier::generate();
        $ingress = CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4);
        $projection = [
            ['id' => $first->value, 'client' => 'web', 'state' => 'Active'],
            ['id' => $second->value, 'state' => 'Revoked'],
        ];

        $gateway = $this->createMock(MainPortalSessionAdministrationGatewayContract::class);
        $gateway->expects(self::once())->method('view')->with(
            $target,
            $ingress,
            $actor,
            $current,
            'current-session-secret',
            $subject,
            self::callback(static fn (array $sessions): bool => count($sessions) === 2
                && $sessions[0]->value === $first->value
                && $sessions[1]->value === $second->value),
        )->willReturn($projection);
        $this->app->instance(MainPortalSessionAdministrationGatewayContract::class, $gateway);
        $ingressProvider = $this->createMock(TrustedIngressProvider::class);
        $ingressProvider->expects(self::once())->method('resolve')->with(self::isInstanceOf(Request::class))
            ->willReturn($ingress);
        $this->app->instance(TrustedIngressProvider::class, $ingressProvider);

        $this->postJson('/api/v1/main-portal/'.$target->value.'/sessions/view-other', [
            'account' => $actor->value,
            'session' => $current->value,
            'secret' => 'current-session-secret',
            'target_account' => $subject->value,
            'sessions' => [$first->value, $second->value],
        ])->assertOk()->assertExactJson(['sessions' => $projection])
            ->assertJsonMissingPath('secret')
            ->assertJsonMissingPath('password')
            ->assertJsonMissingPath('mfa_code');
    }

    public function test_revoke_other_route_binds_the_registered_operation_and_returns_bounded_outcomes(): void
    {
        $target = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $current = CanonicalIdentifier::generate();
        $subject = CanonicalIdentifier::generate();
        $session = CanonicalIdentifier::generate();
        $confirmation = CanonicalIdentifier::generate();
        $ingress = CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4);
        $result = new SessionAdministrationResult(CanonicalIdentifier::generate(), [[
            'session' => $session,
            'outcome' => 'revoked',
            'expectedGeneration' => 3,
            'actualGeneration' => 3,
        ]]);

        $gateway = $this->createMock(MainPortalSessionAdministrationGatewayContract::class);
        $gateway->expects(self::once())->method('revoke')->with(
            $target,
            $ingress,
            $actor,
            $current,
            'current-session-secret',
            $subject,
            SessionAdministrationOperation::RevokeSelected,
            self::callback(static fn (array $targets): bool => count($targets) === 1
                && $targets[0] instanceof SessionAdministrationTarget
                && $targets[0]->session->value === $session->value
                && $targets[0]->generation === 3),
            'Revoke compromised session',
            'request-01',
            $confirmation,
            self::callback(static fn (SessionAdministrationProof $proof): bool => $proof->password === 'fresh-password'
                && $proof->mfaCode === '123456'),
            null,
        )->willReturn($result);
        $this->app->instance(MainPortalSessionAdministrationGatewayContract::class, $gateway);
        $ingressProvider = $this->createMock(TrustedIngressProvider::class);
        $ingressProvider->expects(self::once())->method('resolve')->with(self::isInstanceOf(Request::class))
            ->willReturn($ingress);
        $this->app->instance(TrustedIngressProvider::class, $ingressProvider);

        $this->postJson('/api/v1/main-portal/'.$target->value.'/sessions/revoke-other', [
            'account' => $actor->value,
            'session' => $current->value,
            'secret' => 'current-session-secret',
            'password' => 'fresh-password',
            'mfa_code' => '123456',
            'target_account' => $subject->value,
            'targets' => [['session' => $session->value, 'generation' => 3]],
            'reason' => 'Revoke compromised session',
            'request_key' => 'request-01',
            'confirmation' => $confirmation->value,
        ])->assertOk()->assertExactJson([
            'attempt' => $result->attempt->value,
            'outcomes' => [[
                'session' => $session->value,
                'outcome' => 'revoked',
                'expected_generation' => 3,
                'actual_generation' => 3,
            ]],
        ])->assertJsonMissingPath('secret')
            ->assertJsonMissingPath('password')
            ->assertJsonMissingPath('mfa_code');
    }

    public function test_bulk_revoke_route_requires_preview_and_binds_the_bulk_operation(): void
    {
        $target = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $current = CanonicalIdentifier::generate();
        $subject = CanonicalIdentifier::generate();
        $first = CanonicalIdentifier::generate();
        $second = CanonicalIdentifier::generate();
        $confirmation = CanonicalIdentifier::generate();
        $preview = CanonicalIdentifier::generate();
        $ingress = CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4);
        $result = new SessionAdministrationResult(CanonicalIdentifier::generate(), []);

        $gateway = $this->createMock(MainPortalSessionAdministrationGatewayContract::class);
        $gateway->expects(self::once())->method('revoke')->with(
            $target, $ingress, $actor, $current, 'current-session-secret', $subject,
            SessionAdministrationOperation::BulkRevoke,
            self::callback(static fn (array $targets): bool => count($targets) === 2),
            'Revoke all affected sessions', 'request-02', $confirmation,
            self::callback(static fn (SessionAdministrationProof $proof): bool => $proof->password === 'fresh-password'
                && $proof->mfaCode === null),
            $preview,
        )->willReturn($result);
        $this->app->instance(MainPortalSessionAdministrationGatewayContract::class, $gateway);
        $ingressProvider = $this->createMock(TrustedIngressProvider::class);
        $ingressProvider->expects(self::once())->method('resolve')->with(self::isInstanceOf(Request::class))
            ->willReturn($ingress);
        $this->app->instance(TrustedIngressProvider::class, $ingressProvider);

        $this->postJson('/api/v1/main-portal/'.$target->value.'/sessions/bulk-revoke', [
            'account' => $actor->value,
            'session' => $current->value,
            'secret' => 'current-session-secret',
            'password' => 'fresh-password',
            'target_account' => $subject->value,
            'targets' => [
                ['session' => $first->value, 'generation' => 1],
                ['session' => $second->value, 'generation' => 2],
            ],
            'reason' => 'Revoke all affected sessions',
            'request_key' => 'request-02',
            'confirmation' => $confirmation->value,
            'preview' => $preview->value,
        ])->assertOk()->assertExactJson([
            'attempt' => $result->attempt->value,
            'outcomes' => [],
        ]);
    }

    public function test_route_rejects_incomplete_proof_before_resolving_ingress_or_gateway(): void
    {
        $target = CanonicalIdentifier::generate();
        $gateway = $this->createMock(MainPortalSessionAdministrationGatewayContract::class);
        $gateway->expects(self::never())->method('revoke');
        $this->app->instance(MainPortalSessionAdministrationGatewayContract::class, $gateway);
        $ingress = $this->createMock(TrustedIngressProvider::class);
        $ingress->expects(self::never())->method('resolve');
        $this->app->instance(TrustedIngressProvider::class, $ingress);

        $this->postJson('/api/v1/main-portal/'.$target->value.'/sessions/revoke-other', [
            'account' => CanonicalIdentifier::generate()->value,
            'session' => CanonicalIdentifier::generate()->value,
            'secret' => 'current-session-secret',
            'target_account' => CanonicalIdentifier::generate()->value,
            'targets' => [['session' => CanonicalIdentifier::generate()->value, 'generation' => 1]],
            'reason' => 'Missing password',
            'request_key' => 'request-03',
            'confirmation' => CanonicalIdentifier::generate()->value,
        ])->assertStatus(422)->assertExactJson(['message' => 'The request is invalid.']);
    }

    public function test_view_route_rejects_empty_selection_before_resolving_ingress_or_gateway(): void
    {
        $target = CanonicalIdentifier::generate();
        $gateway = $this->createMock(MainPortalSessionAdministrationGatewayContract::class);
        $gateway->expects(self::never())->method('view');
        $this->app->instance(MainPortalSessionAdministrationGatewayContract::class, $gateway);
        $ingress = $this->createMock(TrustedIngressProvider::class);
        $ingress->expects(self::never())->method('resolve');
        $this->app->instance(TrustedIngressProvider::class, $ingress);

        $this->postJson('/api/v1/main-portal/'.$target->value.'/sessions/view-other', [
            'account' => CanonicalIdentifier::generate()->value,
            'session' => CanonicalIdentifier::generate()->value,
            'secret' => 'current-session-secret',
            'target_account' => CanonicalIdentifier::generate()->value,
            'sessions' => [],
        ])->assertStatus(422)->assertExactJson(['message' => 'The request is invalid.']);
    }

    public function test_route_fails_closed_without_a_qualified_ingress(): void
    {
        $target = CanonicalIdentifier::generate();
        $gateway = $this->createMock(MainPortalSessionAdministrationGatewayContract::class);
        $gateway->expects(self::never())->method('revoke');
        $this->app->instance(MainPortalSessionAdministrationGatewayContract::class, $gateway);

        $this->postJson('/api/v1/main-portal/'.$target->value.'/sessions/revoke-other', [
            'account' => CanonicalIdentifier::generate()->value,
            'session' => CanonicalIdentifier::generate()->value,
            'secret' => 'current-session-secret',
            'password' => 'fresh-password',
            'target_account' => CanonicalIdentifier::generate()->value,
            'targets' => [['session' => CanonicalIdentifier::generate()->value, 'generation' => 1]],
            'reason' => 'Missing ingress',
            'request_key' => 'request-04',
            'confirmation' => CanonicalIdentifier::generate()->value,
        ])->assertStatus(500)->assertExactJson(['message' => 'The request could not be completed.']);
    }

    public function test_selected_revoke_rejects_a_preview_before_resolving_ingress_or_gateway(): void
    {
        $target = CanonicalIdentifier::generate();
        $gateway = $this->createMock(MainPortalSessionAdministrationGatewayContract::class);
        $gateway->expects(self::never())->method('revoke');
        $this->app->instance(MainPortalSessionAdministrationGatewayContract::class, $gateway);
        $ingress = $this->createMock(TrustedIngressProvider::class);
        $ingress->expects(self::never())->method('resolve');
        $this->app->instance(TrustedIngressProvider::class, $ingress);

        $this->postJson('/api/v1/main-portal/'.$target->value.'/sessions/revoke-other', [
            'account' => CanonicalIdentifier::generate()->value,
            'session' => CanonicalIdentifier::generate()->value,
            'secret' => 'current-session-secret',
            'password' => 'fresh-password',
            'target_account' => CanonicalIdentifier::generate()->value,
            'targets' => [['session' => CanonicalIdentifier::generate()->value, 'generation' => 1]],
            'reason' => 'Preview is not valid for selected revocation',
            'request_key' => 'request-06',
            'confirmation' => CanonicalIdentifier::generate()->value,
            'preview' => CanonicalIdentifier::generate()->value,
        ])->assertStatus(422);
    }
}
