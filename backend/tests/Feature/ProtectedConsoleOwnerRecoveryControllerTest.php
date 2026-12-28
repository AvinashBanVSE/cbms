<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\RequestAttributeTrustedIngressProvider;
use App\Application\Installation\ProtectedConsoleAuthority;
use App\Application\Installation\ProtectedConsoleOwnerRecoveryContract;
use App\Application\Installation\ProtectedConsolePurpose;
use App\Application\Installation\RequestAttributeProtectedConsoleAuthority;
use App\Application\Installation\RequestAttributeProtectedConsoleOwnerRecovery;
use App\Application\Security\AdministrativeRecoveryPurpose;
use App\Domain\AccountIdentity\AccountState;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Http\Request;
use Tests\TestCase;

final class ProtectedConsoleOwnerRecoveryControllerTest extends TestCase
{
    public function test_recovery_routes_delegate_begin_and_restore_to_the_protected_console_contract(): void
    {
        $target = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $flow = ['id' => CanonicalIdentifier::generate(), 'secret' => 'restricted-flow-secret'];
        $recovery = $this->createMock(ProtectedConsoleOwnerRecoveryContract::class);
        $recovery->expects(self::once())->method('begin')->with(
            $target, $account, AdministrativeRecoveryPurpose::Combined, 'Owner selected recovery',
        )->willReturn($flow);
        $recovery->expects(self::once())->method('restore')->with(
            $target, $account, AccountState::Suspended, 3, 'Owner restored protected account',
        )->willReturn(4);
        $this->app->instance(ProtectedConsoleOwnerRecoveryContract::class, $recovery);

        $this->postJson('/api/v1/protected-console/'.$target->value.'/owner-recovery/begin', [
            'account' => $account->value, 'purpose' => 'admin-combined', 'reason' => 'Owner selected recovery',
        ])->assertOk()->assertJsonPath('flow.id', $flow['id']->value)->assertJsonPath('flow.secret', 'restricted-flow-secret');
        $this->postJson('/api/v1/protected-console/'.$target->value.'/owner-recovery/restore', [
            'account' => $account->value, 'before' => 'Suspended', 'version' => 3,
            'reason' => 'Owner restored protected account',
        ])->assertOk()->assertExactJson(['version' => 4]);
    }

    public function test_request_attribute_recovery_adapter_requires_exact_console_authority_and_operation(): void
    {
        $target = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $authority = $this->createMock(ProtectedConsoleAuthority::class);
        $authority->expects(self::exactly(2))->method('assertAuthorized')->with($target, ProtectedConsolePurpose::ExistingOwnerRecovery);
        $operation = $this->createMock(ProtectedConsoleOwnerRecoveryContract::class);
        $operation->expects(self::once())->method('begin')->with(
            $target, $account, AdministrativeRecoveryPurpose::Password, 'Fixture recovery',
        )->willReturn(['id' => CanonicalIdentifier::generate(), 'secret' => 'fixture-secret']);
        $operation->expects(self::once())->method('restore')->with(
            $target, $account, AccountState::Deactivated, 5, 'Fixture restore',
        )->willReturn(6);
        $request = Request::create('/api/v1/protected-console/'.$target->value.'/owner-recovery');
        $request->attributes->set(RequestAttributeTrustedIngressProvider::ATTRIBUTE,
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 1));
        $request->attributes->set(RequestAttributeProtectedConsoleAuthority::ATTRIBUTE, $authority);
        $request->attributes->set(RequestAttributeProtectedConsoleOwnerRecovery::ATTRIBUTE, $operation);
        $adapter = new RequestAttributeProtectedConsoleOwnerRecovery($request);

        self::assertSame('fixture-secret', $adapter->begin(
            $target, $account, AdministrativeRecoveryPurpose::Password, 'Fixture recovery',
        )['secret']);
        self::assertSame(6, $adapter->restore($target, $account, AccountState::Deactivated, 5, 'Fixture restore'));
    }

    public function test_recovery_adapter_rejects_non_platform_ingress_before_delegating(): void
    {
        $target = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $authority = $this->createMock(ProtectedConsoleAuthority::class);
        $authority->expects(self::never())->method('assertAuthorized');
        $operation = $this->createMock(ProtectedConsoleOwnerRecoveryContract::class);
        $operation->expects(self::never())->method('begin');
        $request = Request::create('/api/v1/protected-console/'.$target->value.'/owner-recovery/begin');
        $request->attributes->set(RequestAttributeTrustedIngressProvider::ATTRIBUTE,
            CanonicalIngress::fromVerifiedMapping('provider.cbmsys.in', 'provider.cbmsys.in', 'provider', 1));
        $request->attributes->set(RequestAttributeProtectedConsoleAuthority::ATTRIBUTE, $authority);
        $request->attributes->set(RequestAttributeProtectedConsoleOwnerRecovery::ATTRIBUTE, $operation);

        $this->expectExceptionMessage('Protected console ingress unavailable.');
        (new RequestAttributeProtectedConsoleOwnerRecovery($request))->begin(
            $target, $account, AdministrativeRecoveryPurpose::Password, 'Non-platform ingress',
        );
    }

    public function test_recovery_route_fails_closed_without_a_prequalified_console_edge(): void
    {
        $target = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();

        $this->postJson('/api/v1/protected-console/'.$target->value.'/owner-recovery/begin', [
            'account' => $account->value, 'purpose' => 'admin-combined', 'reason' => 'Missing console edge',
        ])->assertStatus(500)->assertExactJson(['message' => 'The request could not be completed.']);
    }
}
