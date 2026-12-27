<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Installation\MainPortalOperationalOverviewContract;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class ProtectedConsoleStatusControllerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_status_route_delegates_to_the_safe_overview_contract(): void
    {
        $target = CanonicalIdentifier::generate();
        $overview = $this->createMock(MainPortalOperationalOverviewContract::class);
        $overview->expects(self::once())->method('read')->with($target)->willReturn([
            'target' => $target->value,
            'portal' => CanonicalIdentifier::generate()->value,
            'owner' => CanonicalIdentifier::generate()->value,
            'installation' => 'installed',
            'generation' => 2,
            'settings' => [],
            'operations' => [],
        ]);
        $this->app->instance(MainPortalOperationalOverviewContract::class, $overview);

        $this->getJson('/api/v1/protected-console/'.$target->value.'/status')
            ->assertOk()->assertJsonPath('installation', 'installed');
    }

    public function test_status_route_fails_closed_without_a_prequalified_console_edge(): void
    {
        $this->getJson('/api/v1/protected-console/'.CanonicalIdentifier::generate()->value.'/status')
            ->assertStatus(500)->assertExactJson(['message' => 'The request could not be completed.']);
    }
}
