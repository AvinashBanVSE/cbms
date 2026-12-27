<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Installation\MainPortalOperationalOverviewContract;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class ProtectedConsoleOperationPrerequisitesControllerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_prerequisite_route_delegates_to_the_source_owned_projection(): void
    {
        $target = CanonicalIdentifier::generate();
        $overview = $this->createMock(MainPortalOperationalOverviewContract::class);
        $overview->expects(self::once())->method('readRegisteredOperationPrerequisites')
            ->with($target, 'accounts.recover')->willReturn([
                'target' => $target->value,
                'operation' => 'accounts.recover',
                'context' => 'main',
                'state' => 'satisfied',
                'prerequisites' => [],
            ]);
        $this->app->instance(MainPortalOperationalOverviewContract::class, $overview);

        $this->getJson('/api/v1/protected-console/'.$target->value.'/operations/accounts.recover/prerequisites')
            ->assertOk()->assertJsonPath('operation', 'accounts.recover')->assertJsonPath('state', 'satisfied');
    }

    public function test_prerequisite_route_fails_closed_without_a_prequalified_console_edge(): void
    {
        $this->getJson('/api/v1/protected-console/'.CanonicalIdentifier::generate()->value.'/operations/accounts.recover/prerequisites')
            ->assertStatus(500)->assertExactJson(['message' => 'The request could not be completed.']);
    }
}
