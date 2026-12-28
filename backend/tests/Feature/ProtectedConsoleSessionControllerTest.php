<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\RequestAttributeTrustedIngressProvider;
use App\Application\Installation\ProtectedConsoleAuthority;
use App\Application\Installation\ProtectedConsolePurpose;
use App\Application\Installation\ProtectedConsoleSessionRevocationContract;
use App\Application\Installation\RequestAttributeProtectedConsoleAuthority;
use App\Application\Installation\RequestAttributeProtectedConsoleSessionRevocation;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Http\Request;
use Tests\TestCase;

final class ProtectedConsoleSessionControllerTest extends TestCase
{
    public function test_emergency_revocation_route_delegates_to_the_protected_console_contract(): void
    {
        $target = CanonicalIdentifier::generate();
        $operation = $this->createMock(ProtectedConsoleSessionRevocationContract::class);
        $operation->expects(self::once())->method('revoke')->with($target, 'console-request-01', 'Owner selected emergency revocation')
            ->willReturn('attempt-01');
        $this->app->instance(ProtectedConsoleSessionRevocationContract::class, $operation);

        $this->postJson('/api/v1/protected-console/'.$target->value.'/sessions/emergency-revoke', [
            'request_key' => 'console-request-01', 'reason' => 'Owner selected emergency revocation',
        ])->assertOk()->assertExactJson(['attempt' => 'attempt-01']);
    }

    public function test_request_attribute_adapter_requires_exact_prequalified_console_authority_and_operation(): void
    {
        $target = CanonicalIdentifier::generate();
        $authority = $this->createMock(ProtectedConsoleAuthority::class);
        $authority->expects(self::once())->method('assertAuthorized')->with($target, ProtectedConsolePurpose::EmergencySessionRevocation);
        $operation = $this->createMock(ProtectedConsoleSessionRevocationContract::class);
        $operation->expects(self::once())->method('revoke')->with($target, 'console-request-02', 'Fixture emergency revocation')
            ->willReturn('attempt-02');
        $request = Request::create('/api/v1/protected-console/'.$target->value.'/sessions/emergency-revoke');
        $request->attributes->set(RequestAttributeTrustedIngressProvider::ATTRIBUTE,
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 1));
        $request->attributes->set(RequestAttributeProtectedConsoleAuthority::ATTRIBUTE, $authority);
        $request->attributes->set(RequestAttributeProtectedConsoleSessionRevocation::ATTRIBUTE, $operation);

        self::assertSame('attempt-02', (new RequestAttributeProtectedConsoleSessionRevocation($request))
            ->revoke($target, 'console-request-02', 'Fixture emergency revocation'));
    }

    public function test_request_attribute_adapter_rejects_non_platform_ingress_even_with_console_authority(): void
    {
        $target = CanonicalIdentifier::generate();
        $authority = $this->createMock(ProtectedConsoleAuthority::class);
        $authority->expects(self::never())->method('assertAuthorized');
        $request = Request::create('/api/v1/protected-console/'.$target->value.'/sessions/emergency-revoke');
        $request->attributes->set(RequestAttributeTrustedIngressProvider::ATTRIBUTE,
            CanonicalIngress::fromVerifiedMapping('provider.cbmsys.in', 'provider.cbmsys.in', 'provider', 1));
        $request->attributes->set(RequestAttributeProtectedConsoleAuthority::ATTRIBUTE, $authority);

        $this->expectExceptionMessage('Protected console ingress unavailable.');
        (new RequestAttributeProtectedConsoleAuthority($request))->assertAuthorized(
            $target, ProtectedConsolePurpose::EmergencySessionRevocation,
        );
    }

    public function test_session_revocation_adapter_rejects_non_platform_ingress_before_delegating(): void
    {
        $target = CanonicalIdentifier::generate();
        $authority = $this->createMock(ProtectedConsoleAuthority::class);
        $authority->expects(self::never())->method('assertAuthorized');
        $operation = $this->createMock(ProtectedConsoleSessionRevocationContract::class);
        $operation->expects(self::never())->method('revoke');
        $request = Request::create('/api/v1/protected-console/'.$target->value.'/sessions/emergency-revoke');
        $request->attributes->set(RequestAttributeTrustedIngressProvider::ATTRIBUTE,
            CanonicalIngress::fromVerifiedMapping('provider.cbmsys.in', 'provider.cbmsys.in', 'provider', 1));
        $request->attributes->set(RequestAttributeProtectedConsoleAuthority::ATTRIBUTE, $authority);
        $request->attributes->set(RequestAttributeProtectedConsoleSessionRevocation::ATTRIBUTE, $operation);

        $this->expectExceptionMessage('Protected console ingress unavailable.');
        (new RequestAttributeProtectedConsoleSessionRevocation($request))
            ->revoke($target, 'console-request-04', 'Non-platform ingress');
    }

    public function test_emergency_revocation_route_fails_closed_without_a_prequalified_console_edge(): void
    {
        $target = CanonicalIdentifier::generate();

        $this->postJson('/api/v1/protected-console/'.$target->value.'/sessions/emergency-revoke', [
            'request_key' => 'console-request-03', 'reason' => 'Missing console edge',
        ])->assertStatus(500)->assertExactJson(['message' => 'The request could not be completed.']);
    }
}
