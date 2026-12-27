<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Installation\ProtectedInstallationBoundary;
use App\Application\Installation\ProtectedOwnerHandover;
use App\Application\Installation\RequestAttributeProtectedOwnerHandover;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Http\Request;
use Tests\TestCase;

final class ProtectedConsoleOwnerHandoverControllerTest extends TestCase
{
    public function test_owner_code_route_delegates_to_the_protected_installation_boundary(): void
    {
        $target = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $handover = $this->createMock(ProtectedOwnerHandover::class);
        $boundary = $this->createMock(ProtectedInstallationBoundary::class);
        $boundary->expects(self::once())->method('committedOwnerCode')->with($target, $account, $handover)
            ->willReturn('AA0001');
        $this->app->instance(ProtectedOwnerHandover::class, $handover);
        $this->app->instance(ProtectedInstallationBoundary::class, $boundary);

        $this->postJson('/api/v1/protected-console/'.$target->value.'/owner-code', ['account' => $account->value])
            ->assertOk()->assertExactJson(['user_code' => 'AA0001']);
    }

    public function test_request_attribute_handover_requires_the_exact_prequalified_edge(): void
    {
        $target = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $handover = $this->createMock(ProtectedOwnerHandover::class);
        $handover->expects(self::once())->method('assertVerifiedSubject')->with($target, $account);
        $handover->expects(self::once())->method('recordAuthorizedDisclosure')->with($target, $account);
        $request = Request::create('/api/v1/protected-console/'.$target->value.'/owner-code');
        $request->attributes->set(RequestAttributeProtectedOwnerHandover::ATTRIBUTE, $handover);

        $adapter = new RequestAttributeProtectedOwnerHandover($request);
        $adapter->assertVerifiedSubject($target, $account);
        $adapter->recordAuthorizedDisclosure($target, $account);
    }

    public function test_owner_code_route_fails_closed_without_a_prequalified_console_edge(): void
    {
        $target = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();

        $this->postJson('/api/v1/protected-console/'.$target->value.'/owner-code', ['account' => $account->value])
            ->assertStatus(500)->assertExactJson(['message' => 'The request could not be completed.']);
    }
}
