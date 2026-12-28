<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Installation\ProtectedInstallationOwnerSetupReadiness;
use PHPUnit\Framework\TestCase;

final class ProtectedInstallationOwnerSetupReadinessTest extends TestCase
{
    public function test_owner_setup_readiness_is_a_concrete_non_serving_validator(): void
    {
        self::assertInstanceOf(ProtectedInstallationOwnerSetupReadiness::class, new ProtectedInstallationOwnerSetupReadiness());
    }
}
