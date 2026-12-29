<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\RequestAttributeTrustedIngressProvider;
use App\Application\Execution\TrustedIngressProvider;
use App\Application\Installation\InstallationAttempt;
use App\Application\Installation\InstallationAttemptStatus;
use App\Application\Installation\InstallationFinalizationAdmission;
use App\Application\Installation\InstallationInput;
use App\Application\Installation\InstallationOwnerSetupStatus;
use App\Application\Installation\InstallationSecretVerification;
use App\Application\Installation\InstallationStagingPlan;
use App\Application\Installation\InstallationStagingReconciliation;
use App\Application\Installation\ProtectedInstallationAttemptContract;
use App\Application\Installation\ProtectedInstallationContext;
use App\Application\Installation\ProtectedInstallationFinalizationAdmissionContract;
use App\Application\Installation\ProtectedInstallationOwnerSetupContract;
use App\Application\Installation\ProtectedInstallationStagingContract;
use App\Application\Installation\RequestAttributeProtectedInstallationContext;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Tests\TestCase;

final class ProtectedConsoleInstallationControllerTest extends TestCase
{
    public function test_begin_route_uses_edge_context_and_returns_only_the_new_secret_once(): void
    {
        $target = CanonicalIdentifier::generate();
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $context = $this->createMock(ProtectedInstallationContext::class);
        $context->expects(self::once())->method('operatorReference')->willReturn('qualified-operator');
        $context->expects(self::once())->method('verifierKey')->willReturn('protected-verifier-key');
        $ingress = $this->createMock(TrustedIngressProvider::class);
        $ingress->expects(self::once())->method('resolve')->with(self::isInstanceOf(Request::class))
            ->willReturn(CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4));
        $issued = new InstallationAttempt($target, CanonicalIdentifier::generate()->value, 2,
            'one-time-installation-secret', CarbonImmutable::now()->addMinutes(15));
        $attempt->expects(self::once())->method('begin')->with(
            $target, 'qualified-operator', 'Prepare isolated installation', 'install-request-01',
            'protected-verifier-key', 15,
        )->willReturn($issued);
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);
        $this->app->instance(ProtectedInstallationContext::class, $context);
        $this->app->instance(TrustedIngressProvider::class, $ingress);

        $this->postJson('/api/v1/protected-console/'.$target->value.'/installation/begin', [
            'request_key' => 'install-request-01', 'reason' => 'Prepare isolated installation',
        ])->assertOk()->assertJsonPath('target', $target->value)
            ->assertJsonPath('secret_id', $issued->secretId)
            ->assertJsonPath('generation', 2)
            ->assertJsonPath('secret', 'one-time-installation-secret')
            ->assertJsonMissingPath('verifier_key');
    }

    public function test_begin_route_fails_closed_without_trusted_ingress_before_issuing_a_secret(): void
    {
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->expects(self::never())->method('begin');
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);

        $this->postJson('/api/v1/protected-console/'.CanonicalIdentifier::generate()->value.'/installation/begin', [
            'request_key' => 'install-request-01', 'reason' => 'Prepare isolated installation',
        ])->assertStatus(500)->assertExactJson(['message' => 'The request could not be completed.']);
    }

    public function test_begin_route_rejects_non_platform_ingress_before_issuing_a_secret(): void
    {
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->expects(self::never())->method('begin');
        $ingress = $this->createMock(TrustedIngressProvider::class);
        $ingress->expects(self::once())->method('resolve')->with(self::isInstanceOf(Request::class))
            ->willReturn(CanonicalIngress::fromVerifiedMapping('provider.cbmsys.in', 'provider.cbmsys.in', 'provider', 4));
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);
        $this->app->instance(TrustedIngressProvider::class, $ingress);

        $this->postJson('/api/v1/protected-console/'.CanonicalIdentifier::generate()->value.'/installation/begin', [
            'request_key' => 'install-request-01', 'reason' => 'Prepare isolated installation',
        ])->assertStatus(500)->assertExactJson(['message' => 'The request could not be completed.']);
    }

    public function test_verify_route_delegates_edge_context_and_exposes_only_non_secret_proof_reference(): void
    {
        $target = CanonicalIdentifier::generate();
        $verification = new InstallationSecretVerification(
            $target,
            CanonicalIdentifier::generate()->value,
            2,
            'qualified-operator',
        );
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->expects(self::once())->method('verify')->with(
            $target,
            'qualified-operator',
            'one-time-installation-secret',
            'protected-verifier-key',
            'Verify protected installation',
            'verify-request-01',
        )->willReturn($verification);
        $context = $this->createMock(ProtectedInstallationContext::class);
        $context->method('operatorReference')->willReturn('qualified-operator');
        $context->method('verifierKey')->willReturn('protected-verifier-key');
        $ingress = $this->createMock(TrustedIngressProvider::class);
        $ingress->expects(self::once())->method('resolve')->with(self::isInstanceOf(Request::class))
            ->willReturn(CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4));
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);
        $this->app->instance(ProtectedInstallationContext::class, $context);
        $this->app->instance(TrustedIngressProvider::class, $ingress);

        $this->postJson('/api/v1/protected-console/'.$target->value.'/installation/verify', [
            'secret' => 'one-time-installation-secret',
            'reason' => 'Verify protected installation',
            'request_key' => 'verify-request-01',
        ])->assertOk()->assertExactJson([
            'target' => $target->value,
            'secret_id' => $verification->secretId,
            'generation' => 2,
            'operator_reference' => 'qualified-operator',
        ])->assertJsonMissingPath('secret')
            ->assertJsonMissingPath('verifier_key');
    }

    public function test_verify_route_fails_closed_without_trusted_ingress(): void
    {
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->expects(self::never())->method('verify');
        $context = $this->createMock(ProtectedInstallationContext::class);
        $context->expects(self::never())->method('operatorReference');
        $context->expects(self::never())->method('verifierKey');
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);
        $this->app->instance(ProtectedInstallationContext::class, $context);

        $this->postJson('/api/v1/protected-console/'.CanonicalIdentifier::generate()->value.'/installation/verify', [
            'secret' => 'one-time-installation-secret',
        ])->assertStatus(500)->assertExactJson(['message' => 'The request could not be completed.']);
    }

    public function test_abort_route_delegates_the_protected_operator_context_and_returns_bounded_status(): void
    {
        $target = CanonicalIdentifier::generate();
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->expects(self::once())->method('abort')->with(
            $target,
            'qualified-operator',
            'Cancel stale installation attempt',
            'abort-request-01',
        );
        $context = $this->createMock(ProtectedInstallationContext::class);
        $context->expects(self::once())->method('operatorReference')->willReturn('qualified-operator');
        $ingress = $this->createMock(TrustedIngressProvider::class);
        $ingress->expects(self::once())->method('resolve')->with(self::isInstanceOf(Request::class))
            ->willReturn(CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4));
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);
        $this->app->instance(ProtectedInstallationContext::class, $context);
        $this->app->instance(TrustedIngressProvider::class, $ingress);

        $this->postJson('/api/v1/protected-console/'.$target->value.'/installation/abort', [
            'request_key' => 'abort-request-01',
            'reason' => 'Cancel stale installation attempt',
        ])->assertOk()->assertExactJson(['status' => 'aborted']);
    }

    public function test_reconcile_expired_route_delegates_the_protected_operator_context_and_returns_bounded_status(): void
    {
        $target = CanonicalIdentifier::generate();
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->expects(self::once())->method('reconcileExpired')->with(
            $target,
            'qualified-operator',
            'Reconcile expired installation attempt',
            'reconcile-request-01',
        );
        $context = $this->createMock(ProtectedInstallationContext::class);
        $context->expects(self::once())->method('operatorReference')->willReturn('qualified-operator');
        $ingress = $this->createMock(TrustedIngressProvider::class);
        $ingress->expects(self::once())->method('resolve')->with(self::isInstanceOf(Request::class))
            ->willReturn(CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4));
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);
        $this->app->instance(ProtectedInstallationContext::class, $context);
        $this->app->instance(TrustedIngressProvider::class, $ingress);

        $this->postJson('/api/v1/protected-console/'.$target->value.'/installation/reconcile-expired', [
            'request_key' => 'reconcile-request-01',
            'reason' => 'Reconcile expired installation attempt',
        ])->assertOk()->assertExactJson(['status' => 'reconciled']);
    }

    public function test_verify_route_rejects_a_missing_secret_before_reaching_the_installation_boundary(): void
    {
        $target = CanonicalIdentifier::generate();
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->expects(self::never())->method('verify');
        $context = $this->createMock(ProtectedInstallationContext::class);
        $context->expects(self::never())->method('operatorReference');
        $context->expects(self::never())->method('verifierKey');
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);
        $this->app->instance(ProtectedInstallationContext::class, $context);

        $this->postJson('/api/v1/protected-console/'.$target->value.'/installation/verify', [
            'reason' => 'Verify protected installation',
        ])->assertStatus(422)->assertExactJson(['message' => 'The request is invalid.']);
    }

    public function test_abort_route_rejects_a_missing_reason_before_reaching_the_installation_boundary(): void
    {
        $target = CanonicalIdentifier::generate();
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->expects(self::never())->method('abort');
        $context = $this->createMock(ProtectedInstallationContext::class);
        $context->expects(self::never())->method('operatorReference');
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);
        $this->app->instance(ProtectedInstallationContext::class, $context);

        $this->postJson('/api/v1/protected-console/'.$target->value.'/installation/abort', [
            'request_key' => 'abort-request-01',
        ])->assertStatus(422)->assertExactJson(['message' => 'The request is invalid.']);
    }

    public function test_reconcile_expired_route_rejects_a_missing_request_key_before_reaching_the_installation_boundary(): void
    {
        $target = CanonicalIdentifier::generate();
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->expects(self::never())->method('reconcileExpired');
        $context = $this->createMock(ProtectedInstallationContext::class);
        $context->expects(self::never())->method('operatorReference');
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);
        $this->app->instance(ProtectedInstallationContext::class, $context);

        $this->postJson('/api/v1/protected-console/'.$target->value.'/installation/reconcile-expired', [
            'reason' => 'Reconcile expired installation attempt',
        ])->assertStatus(422)->assertExactJson(['message' => 'The request is invalid.']);
    }

    public function test_abort_route_fails_closed_without_the_qualified_installation_context(): void
    {
        $target = CanonicalIdentifier::generate();
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->expects(self::never())->method('abort');
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);

        $this->postJson('/api/v1/protected-console/'.$target->value.'/installation/abort', [
            'request_key' => 'abort-request-01',
            'reason' => 'Cancel stale installation attempt',
        ])->assertStatus(500)->assertExactJson(['message' => 'The request could not be completed.']);
    }

    public function test_reconcile_expired_route_fails_closed_without_the_qualified_installation_context(): void
    {
        $target = CanonicalIdentifier::generate();
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->expects(self::never())->method('reconcileExpired');
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);

        $this->postJson('/api/v1/protected-console/'.$target->value.'/installation/reconcile-expired', [
            'request_key' => 'reconcile-request-01',
            'reason' => 'Reconcile expired installation attempt',
        ])->assertStatus(500)->assertExactJson(['message' => 'The request could not be completed.']);
    }

    public function test_stage_route_rejects_missing_input_before_reaching_the_staging_boundary(): void
    {
        $target = CanonicalIdentifier::generate();
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->expects(self::never())->method('verify');
        $staging = $this->createMock(ProtectedInstallationStagingContract::class);
        $staging->expects(self::never())->method('prepare');
        $context = $this->createMock(ProtectedInstallationContext::class);
        $context->expects(self::never())->method('operatorReference');
        $context->expects(self::never())->method('verifierKey');
        $ingress = $this->createMock(TrustedIngressProvider::class);
        $ingress->expects(self::never())->method('resolve');
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);
        $this->app->instance(ProtectedInstallationStagingContract::class, $staging);
        $this->app->instance(ProtectedInstallationContext::class, $context);
        $this->app->instance(TrustedIngressProvider::class, $ingress);

        $this->postJson('/api/v1/protected-console/'.$target->value.'/installation/stage', [])
            ->assertStatus(422)->assertExactJson(['message' => 'The request is invalid.']);
    }

    public function test_stage_and_reconcile_route_rejects_missing_input_before_reaching_the_staging_boundary(): void
    {
        $target = CanonicalIdentifier::generate();
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->expects(self::never())->method('verify');
        $staging = $this->createMock(ProtectedInstallationStagingContract::class);
        $staging->expects(self::never())->method('prepare');
        $staging->expects(self::never())->method('reconcile');
        $context = $this->createMock(ProtectedInstallationContext::class);
        $context->expects(self::never())->method('operatorReference');
        $context->expects(self::never())->method('verifierKey');
        $ingress = $this->createMock(TrustedIngressProvider::class);
        $ingress->expects(self::never())->method('resolve');
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);
        $this->app->instance(ProtectedInstallationStagingContract::class, $staging);
        $this->app->instance(ProtectedInstallationContext::class, $context);
        $this->app->instance(TrustedIngressProvider::class, $ingress);

        $this->postJson('/api/v1/protected-console/'.$target->value.'/installation/stage-and-reconcile', [])
            ->assertStatus(422)->assertExactJson(['message' => 'The request is invalid.']);
    }

    public function test_stage_route_reverifies_the_secret_and_returns_bounded_non_serving_evidence(): void
    {
        $target = CanonicalIdentifier::generate();
        $owner = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $verification = new InstallationSecretVerification($target, CanonicalIdentifier::generate()->value, 2, 'qualified-operator');
        $plan = new InstallationStagingPlan(
            $target, $verification->secretId, 2, 'qualified-operator',
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4),
            'console-authorization', 'Example Legal', 'Private Limited', 'Example Trading',
            'association-01', [$owner], $account, 'owner@example.test', 'both_required',
            hash('sha256', 'installation-input'),
        );
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->expects(self::once())->method('verify')->with(
            $target, 'qualified-operator', 'one-time-installation-secret', 'protected-verifier-key',
            'Stage protected installation', 'stage-request-01',
        )->willReturn($verification);
        $staging = $this->createMock(ProtectedInstallationStagingContract::class);
        $staging->expects(self::once())->method('prepare')->with(
            self::callback(static fn (mixed $input): bool => $input instanceof InstallationInput
                && $input->target->value === $target->value
                && $input->ingress->host === 'cbmsys.in'
                && $input->owners[0]->value === $owner->value),
            $verification,
        )->willReturn($plan);
        $context = $this->createMock(ProtectedInstallationContext::class);
        $context->method('operatorReference')->willReturn('qualified-operator');
        $context->method('verifierKey')->willReturn('protected-verifier-key');
        $ingress = $this->createMock(TrustedIngressProvider::class);
        $ingress->expects(self::once())->method('resolve')->willReturn($plan->ingress);
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);
        $this->app->instance(ProtectedInstallationStagingContract::class, $staging);
        $this->app->instance(ProtectedInstallationContext::class, $context);
        $this->app->instance(TrustedIngressProvider::class, $ingress);

        $this->postJson('/api/v1/protected-console/'.$target->value.'/installation/stage', [
            'secret' => 'one-time-installation-secret', 'operator_authorization' => 'console-authorization',
            'reason' => 'Stage protected installation', 'request_key' => 'stage-request-01',
            'legal_name' => 'Example Legal', 'legal_form' => 'Private Limited',
            'professional_name' => 'Example Trading', 'professional_association_reference' => 'association-01',
            'owners' => [$owner->value], 'account_subject' => $account->value,
            'email' => 'owner@example.test', 'credential_mode' => 'both_required',
        ])->assertOk()->assertExactJson([
            'target' => $target->value, 'secret_id' => $plan->secretId, 'generation' => 2,
            'input_fingerprint' => $plan->inputFingerprint, 'serving' => false,
        ]);
    }

    public function test_stage_and_reconcile_route_uses_the_existing_read_only_reconciliation_boundary(): void
    {
        $target = CanonicalIdentifier::generate();
        $owner = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $verification = new InstallationSecretVerification($target, CanonicalIdentifier::generate()->value, 2, 'qualified-operator');
        $plan = new InstallationStagingPlan(
            $target, $verification->secretId, 2, 'qualified-operator',
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4),
            'console-authorization', 'Example Legal', 'Private Limited', 'Example Trading',
            'association-01', [$owner], $account, 'owner@example.test', 'both_required',
            hash('sha256', 'installation-input'),
        );
        $reconciled = new InstallationStagingReconciliation(
            $target, $plan->secretId, $plan->generation, $plan->inputFingerprint, CarbonImmutable::now(),
        );
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->expects(self::once())->method('verify')->with(
            $target, 'qualified-operator', 'one-time-installation-secret', 'protected-verifier-key',
            'Reconcile protected installation', 'stage-reconcile-request-01',
        )->willReturn($verification);
        $staging = $this->createMock(ProtectedInstallationStagingContract::class);
        $staging->expects(self::once())->method('prepare')->with(
            self::isInstanceOf(InstallationInput::class), $verification,
        )->willReturn($plan);
        $staging->expects(self::once())->method('reconcile')->with($plan, $verification)->willReturn($reconciled);
        $context = $this->createMock(ProtectedInstallationContext::class);
        $context->method('operatorReference')->willReturn('qualified-operator');
        $context->method('verifierKey')->willReturn('protected-verifier-key');
        $ingress = $this->createMock(TrustedIngressProvider::class);
        $ingress->expects(self::once())->method('resolve')->willReturn($plan->ingress);
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);
        $this->app->instance(ProtectedInstallationStagingContract::class, $staging);
        $this->app->instance(ProtectedInstallationContext::class, $context);
        $this->app->instance(TrustedIngressProvider::class, $ingress);

        $this->postJson('/api/v1/protected-console/'.$target->value.'/installation/stage-and-reconcile', [
            'secret' => 'one-time-installation-secret', 'operator_authorization' => 'console-authorization',
            'reason' => 'Reconcile protected installation', 'request_key' => 'stage-reconcile-request-01',
            'legal_name' => 'Example Legal', 'legal_form' => 'Private Limited',
            'professional_name' => 'Example Trading', 'professional_association_reference' => 'association-01',
            'owners' => [$owner->value], 'account_subject' => $account->value,
            'email' => 'owner@example.test', 'credential_mode' => 'both_required',
        ])->assertOk()->assertExactJson([
            'target' => $target->value, 'secret_id' => $plan->secretId, 'generation' => 2,
            'input_fingerprint' => $plan->inputFingerprint,
            'reconciled_at' => $reconciled->reconciledAt->toIso8601String(), 'serving' => false,
        ])->assertJsonMissingPath('secret')->assertJsonMissingPath('verifier_reference');
    }

    public function test_owner_installation_routes_keep_all_private_material_inside_the_protected_contracts(): void
    {
        $target = CanonicalIdentifier::generate();
        $owner = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $verification = new InstallationSecretVerification($target, CanonicalIdentifier::generate()->value, 2, 'qualified-operator');
        $plan = new InstallationStagingPlan(
            $target, $verification->secretId, 2, 'qualified-operator',
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4),
            'console-authorization', 'Example Legal', 'Private Limited', 'Trading name', 'verified-association',
            [$owner], $account, 'owner@example.test', 'both_required', hash('sha256', 'owner-route-input'),
        );
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->method('verify')->willReturn($verification);
        $staging = $this->createMock(ProtectedInstallationStagingContract::class);
        $staging->method('prepare')->willReturn($plan);
        $ownerSetup = $this->createMock(ProtectedInstallationOwnerSetupContract::class);
        $ownerSetup->expects(self::once())->method('beginForOwnerChannel')->with($plan);
        $ownerSetup->expects(self::once())->method('resumeForOwnerChannel')->with($plan);
        $ownerSetup->expects(self::once())->method('status')->with($plan, 'private-session')->willReturn(
            new InstallationOwnerSetupStatus($target, 2, 'both_required', true, false, false, false, false,
                CarbonImmutable::now()->addMinutes(5), 0),
        );
        $ownerSetup->expects(self::once())->method('sendOtp')->with($plan, 'private-session', 'installation.email');
        $ownerSetup->expects(self::once())->method('prove')->with($plan, 'private-session', 'installation.email', '123456')
            ->willReturn(true);
        $ownerSetup->expects(self::once())->method('establishForOwnerChannel')->with($plan, 'private-session', 'Owner-password-12345!');
        $ownerSetup->expects(self::once())->method('enroll')->with($plan, 'private-session', 'synthetic-seed', '123456')
            ->willReturn(false);
        $context = $this->createMock(ProtectedInstallationContext::class);
        $context->method('operatorReference')->willReturn('qualified-operator');
        $context->method('verifierKey')->willReturn('protected-verifier-key');
        $ingress = $this->createMock(TrustedIngressProvider::class);
        $ingress->method('resolve')->willReturn($plan->ingress);
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);
        $this->app->instance(ProtectedInstallationStagingContract::class, $staging);
        $this->app->instance(ProtectedInstallationOwnerSetupContract::class, $ownerSetup);
        $this->app->instance(ProtectedInstallationContext::class, $context);
        $this->app->instance(TrustedIngressProvider::class, $ingress);

        $base = [
            'secret' => 'one-time-installation-secret', 'operator_authorization' => 'console-authorization',
            'reason' => 'Protected owner setup', 'request_key' => 'owner-route-request-01',
            'legal_name' => 'Example Legal', 'legal_form' => 'Private Limited',
            'professional_name' => 'Trading name', 'professional_association_reference' => 'verified-association',
            'owners' => [$owner->value], 'account_subject' => $account->value,
            'email' => 'owner@example.test', 'credential_mode' => 'both_required',
        ];
        $path = '/api/v1/protected-console/'.$target->value.'/installation/owner-setup/';

        $this->postJson($path.'begin', $base)->assertOk()->assertExactJson([
            'target' => $target->value, 'generation' => 2, 'credential_mode' => 'both_required', 'serving' => false,
        ]);
        $this->postJson($path.'resume', $base)->assertOk()->assertExactJson([
            'target' => $target->value, 'generation' => 2, 'status' => 'resumed', 'serving' => false,
        ]);
        $this->postJson($path.'status', [...$base, 'session' => 'private-session'])
            ->assertOk()->assertJsonPath('email_verified', true)->assertJsonPath('serving', false)
            ->assertJsonMissingPath('session')->assertJsonMissingPath('password')->assertJsonMissingPath('totp_seed');
        $this->postJson($path.'send-otp', [...$base, 'session' => 'private-session', 'purpose' => 'installation.email'])
            ->assertOk()->assertExactJson(['status' => 'accepted', 'purpose' => 'installation.email', 'serving' => false]);
        $this->postJson($path.'prove', [...$base, 'session' => 'private-session', 'purpose' => 'installation.email', 'value' => '123456'])
            ->assertOk()->assertExactJson(['verified' => true, 'serving' => false]);
        $this->postJson($path.'establish', [...$base, 'session' => 'private-session', 'password' => 'Owner-password-12345!'])
            ->assertOk()->assertExactJson(['status' => 'accepted', 'serving' => false]);
        $this->postJson($path.'enroll', [...$base, 'session' => 'private-session', 'seed' => 'synthetic-seed', 'code' => '123456'])
            ->assertOk()->assertExactJson(['verified' => false, 'serving' => false]);
    }

    public function test_finalize_admission_route_binds_confirmation_and_returns_only_non_serving_admission(): void
    {
        $target = CanonicalIdentifier::generate();
        $owner = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $verification = new InstallationSecretVerification($target, CanonicalIdentifier::generate()->value, 2, 'qualified-operator');
        $plan = new InstallationStagingPlan(
            $target, $verification->secretId, 2, 'qualified-operator',
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4),
            'console-authorization', 'Example Legal', 'Private Limited', 'Trading name', 'verified-association',
            [$owner], $account, 'owner@example.test', 'both_required', hash('sha256', 'installation-input'),
        );
        $reconciled = new InstallationStagingReconciliation(
            $target, $verification->secretId, 2, $plan->inputFingerprint, CarbonImmutable::now(),
        );
        $admission = new InstallationFinalizationAdmission(
            $target, $verification->secretId, 2, $plan->inputFingerprint, hash('sha256', 'confirmation'), CarbonImmutable::now(),
        );
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->expects(self::once())->method('verify')->willReturn($verification);
        $staging = $this->createMock(ProtectedInstallationStagingContract::class);
        $staging->expects(self::once())->method('prepare')->willReturn($plan);
        $staging->expects(self::once())->method('reconcile')->with($plan, $verification)->willReturn($reconciled);
        $finalization = $this->createMock(ProtectedInstallationFinalizationAdmissionContract::class);
        $finalization->expects(self::once())->method('admit')->with(
            $plan, $reconciled, 'Confirm exact protected installation target', 'finalization-request-01',
        )->willReturn($admission);
        $context = $this->createMock(ProtectedInstallationContext::class);
        $context->method('operatorReference')->willReturn('qualified-operator');
        $context->method('verifierKey')->willReturn('protected-verifier-key');
        $ingress = $this->createMock(TrustedIngressProvider::class);
        $ingress->expects(self::once())->method('resolve')->willReturn($plan->ingress);
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);
        $this->app->instance(ProtectedInstallationStagingContract::class, $staging);
        $this->app->instance(ProtectedInstallationFinalizationAdmissionContract::class, $finalization);
        $this->app->instance(ProtectedInstallationContext::class, $context);
        $this->app->instance(TrustedIngressProvider::class, $ingress);

        $this->postJson('/api/v1/protected-console/'.$target->value.'/installation/finalize-admission', [
            'secret' => 'one-time-installation-secret', 'request_key' => 'finalization-request-01',
            'confirmation' => 'Confirm exact protected installation target',
            'operator_authorization' => 'console-authorization', 'legal_name' => 'Example Legal',
            'legal_form' => 'Private Limited', 'professional_name' => 'Trading name',
            'professional_association_reference' => 'verified-association', 'owners' => [$owner->value],
            'account_subject' => $account->value, 'email' => 'owner@example.test', 'credential_mode' => 'both_required',
        ])->assertOk()->assertJsonPath('target', $target->value)
            ->assertJsonPath('secret_id', $verification->secretId)
            ->assertJsonPath('input_fingerprint', $plan->inputFingerprint)
            ->assertJsonPath('confirmation_fingerprint', $admission->confirmationFingerprint)
            ->assertJsonPath('serving', false)
            ->assertJsonMissingPath('confirmation');
    }

    public function test_finalize_admission_route_fails_closed_without_trusted_platform_ingress(): void
    {
        $target = CanonicalIdentifier::generate();
        $owner = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->expects(self::never())->method('verify');
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);

        $this->postJson('/api/v1/protected-console/'.$target->value.'/installation/finalize-admission', [
            'secret' => 'one-time-installation-secret', 'request_key' => 'finalization-request-01',
            'confirmation' => 'Confirm exact protected installation target',
            'operator_authorization' => 'console-authorization', 'legal_name' => 'Example Legal',
            'legal_form' => 'Private Limited', 'professional_name' => 'Trading name',
            'professional_association_reference' => 'verified-association', 'owners' => [$owner->value],
            'account_subject' => $account->value, 'email' => 'owner@example.test', 'credential_mode' => 'both_required',
        ])->assertStatus(500)->assertExactJson(['message' => 'The request could not be completed.']);
    }

    public function test_status_route_exposes_no_secret_or_verifier_material(): void
    {
        $target = CanonicalIdentifier::generate();
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->expects(self::once())->method('status')->with($target)->willReturn(new InstallationAttemptStatus(
            $target, 'preparing', 2, 'issued', CarbonImmutable::now()->addMinutes(10), 1, null,
        ));
        $context = $this->createMock(ProtectedInstallationContext::class);
        $context->expects(self::once())->method('operatorReference')->willReturn('qualified-operator');
        $ingress = $this->createMock(TrustedIngressProvider::class);
        $ingress->expects(self::once())->method('resolve')->with(self::isInstanceOf(Request::class))
            ->willReturn(CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4));
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);
        $this->app->instance(ProtectedInstallationContext::class, $context);
        $this->app->instance(TrustedIngressProvider::class, $ingress);

        $this->getJson('/api/v1/protected-console/'.$target->value.'/installation/status')
            ->assertOk()->assertJsonPath('state', 'preparing')
            ->assertJsonMissingPath('secret')->assertJsonMissingPath('verifier_reference');
    }

    public function test_owner_setup_begin_route_delegates_to_the_private_channel_without_returning_a_session(): void
    {
        $target = CanonicalIdentifier::generate();
        $owner = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $verification = new InstallationSecretVerification($target, CanonicalIdentifier::generate()->value, 2, 'qualified-operator');
        $plan = new InstallationStagingPlan(
            $target, $verification->secretId, 2, 'qualified-operator',
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4),
            'console-authorization', 'Example Legal', 'Private Limited', 'Example Trading',
            'association-01', [$owner], $account, 'owner@example.test', 'both_required',
            hash('sha256', 'installation-input'),
        );
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->expects(self::once())->method('verify')->willReturn($verification);
        $staging = $this->createMock(ProtectedInstallationStagingContract::class);
        $staging->expects(self::once())->method('prepare')->willReturn($plan);
        $ownerSetup = $this->createMock(ProtectedInstallationOwnerSetupContract::class);
        $ownerSetup->expects(self::once())->method('beginForOwnerChannel')->with($plan);
        $context = $this->createMock(ProtectedInstallationContext::class);
        $context->method('operatorReference')->willReturn('qualified-operator');
        $context->method('verifierKey')->willReturn('protected-verifier-key');
        $ingress = $this->createMock(TrustedIngressProvider::class);
        $ingress->expects(self::once())->method('resolve')->willReturn($plan->ingress);
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);
        $this->app->instance(ProtectedInstallationStagingContract::class, $staging);
        $this->app->instance(ProtectedInstallationOwnerSetupContract::class, $ownerSetup);
        $this->app->instance(ProtectedInstallationContext::class, $context);
        $this->app->instance(TrustedIngressProvider::class, $ingress);

        $this->postJson('/api/v1/protected-console/'.$target->value.'/installation/owner-setup/begin', [
            'secret' => 'one-time-installation-secret', 'operator_authorization' => 'console-authorization',
            'reason' => 'Begin protected owner setup', 'request_key' => 'owner-setup-request-01',
            'legal_name' => 'Example Legal', 'legal_form' => 'Private Limited',
            'professional_name' => 'Example Trading', 'professional_association_reference' => 'association-01',
            'owners' => [$owner->value], 'account_subject' => $account->value,
            'email' => 'owner@example.test', 'credential_mode' => 'both_required',
        ])->assertOk()->assertExactJson([
            'target' => $target->value, 'generation' => 2, 'credential_mode' => 'both_required', 'serving' => false,
        ])->assertJsonMissingPath('session')->assertJsonMissingPath('password')->assertJsonMissingPath('seed');
    }

    public function test_owner_setup_resume_route_retries_persisted_private_delivery_without_disclosing_material(): void
    {
        $target = CanonicalIdentifier::generate();
        $owner = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $verification = new InstallationSecretVerification($target, CanonicalIdentifier::generate()->value, 2, 'qualified-operator');
        $plan = new InstallationStagingPlan(
            $target, $verification->secretId, 2, 'qualified-operator',
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4),
            'console-authorization', 'Example Legal', 'Private Limited', 'Example Trading',
            'association-01', [$owner], $account, 'owner@example.test', 'both_required',
            hash('sha256', 'installation-input'),
        );
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->expects(self::once())->method('verify')->willReturn($verification);
        $staging = $this->createMock(ProtectedInstallationStagingContract::class);
        $staging->expects(self::once())->method('prepare')->willReturn($plan);
        $ownerSetup = $this->createMock(ProtectedInstallationOwnerSetupContract::class);
        $ownerSetup->expects(self::once())->method('resumeForOwnerChannel')->with($plan);
        $context = $this->createMock(ProtectedInstallationContext::class);
        $context->method('operatorReference')->willReturn('qualified-operator');
        $context->method('verifierKey')->willReturn('protected-verifier-key');
        $ingress = $this->createMock(TrustedIngressProvider::class);
        $ingress->expects(self::once())->method('resolve')->willReturn($plan->ingress);
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);
        $this->app->instance(ProtectedInstallationStagingContract::class, $staging);
        $this->app->instance(ProtectedInstallationOwnerSetupContract::class, $ownerSetup);
        $this->app->instance(ProtectedInstallationContext::class, $context);
        $this->app->instance(TrustedIngressProvider::class, $ingress);

        $this->postJson('/api/v1/protected-console/'.$target->value.'/installation/owner-setup/resume', [
            'secret' => 'one-time-installation-secret', 'operator_authorization' => 'console-authorization',
            'reason' => 'Resume interrupted protected owner setup', 'request_key' => 'owner-setup-resume-01',
            'legal_name' => 'Example Legal', 'legal_form' => 'Private Limited',
            'professional_name' => 'Example Trading', 'professional_association_reference' => 'association-01',
            'owners' => [$owner->value], 'account_subject' => $account->value,
            'email' => 'owner@example.test', 'credential_mode' => 'both_required',
        ])->assertOk()->assertExactJson([
            'target' => $target->value, 'generation' => 2, 'status' => 'resumed', 'serving' => false,
        ])->assertJsonMissingPath('session')->assertJsonMissingPath('password')->assertJsonMissingPath('seed');
    }

    public function test_status_route_fails_closed_without_the_qualified_installation_context(): void
    {
        $attempt = $this->createMock(ProtectedInstallationAttemptContract::class);
        $attempt->expects(self::never())->method('status');
        $this->app->instance(ProtectedInstallationAttemptContract::class, $attempt);

        $this->getJson('/api/v1/protected-console/'.CanonicalIdentifier::generate()->value.'/installation/status')
            ->assertStatus(500)->assertExactJson(['message' => 'The request could not be completed.']);
    }

    public function test_installation_context_request_adapter_fails_closed_without_the_qualified_edge(): void
    {
        $request = Request::create('/api/v1/protected-console/'.CanonicalIdentifier::generate()->value.'/installation/begin');
        $adapter = new RequestAttributeProtectedInstallationContext($request);

        $this->expectExceptionMessage('Protected installation ingress unavailable.');
        $adapter->operatorReference();
    }

    public function test_installation_context_adapter_rejects_non_platform_ingress_before_disclosing_context(): void
    {
        $context = $this->createMock(ProtectedInstallationContext::class);
        $context->expects(self::never())->method('operatorReference');
        $request = Request::create('/api/v1/protected-console/'.CanonicalIdentifier::generate()->value.'/installation/begin');
        $request->attributes->set(RequestAttributeTrustedIngressProvider::ATTRIBUTE,
            CanonicalIngress::fromVerifiedMapping('provider.cbmsys.in', 'provider.cbmsys.in', 'provider', 1));
        $request->attributes->set(RequestAttributeProtectedInstallationContext::ATTRIBUTE, $context);
        $adapter = new RequestAttributeProtectedInstallationContext($request);

        $this->expectExceptionMessage('Protected installation ingress unavailable.');
        $adapter->operatorReference();
    }

    public function test_installation_route_fails_closed_without_a_prequalified_console_edge(): void
    {
        $target = CanonicalIdentifier::generate();

        $this->postJson('/api/v1/protected-console/'.$target->value.'/installation/verify', [
            'secret' => 'one-time-installation-secret',
        ])->assertStatus(500)->assertExactJson(['message' => 'The request could not be completed.']);
    }
}
