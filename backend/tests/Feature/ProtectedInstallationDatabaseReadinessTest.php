<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\CanonicalIngress;
use App\Application\Installation\ProtectedInstallationDatabaseReadiness;
use App\Application\Installation\InstallationStagingPlan;
use App\Application\Installation\InstallationStagingReconciliation;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ProtectedInstallationDatabaseReadinessTest extends TestCase
{
    public function test_database_readiness_is_a_concrete_non_serving_component(): void
    {
        self::assertInstanceOf(ProtectedInstallationDatabaseReadiness::class, new ProtectedInstallationDatabaseReadiness());
    }

    public function test_database_readiness_rejects_a_plan_reconciliation_mismatch_before_database_access(): void
    {
        $plan = new InstallationStagingPlan(
            CanonicalIdentifier::generate(), 'secret-one', 1, 'operator-one',
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 1),
            'authorization', 'Legal', 'Private Limited', 'Trading', 'Association',
            [CanonicalIdentifier::generate()], CanonicalIdentifier::generate(), 'owner@example.test',
            'both_required', str_repeat('a', 64),
        );
        $reconciliation = new InstallationStagingReconciliation(
            CanonicalIdentifier::generate(), 'secret-one', 1, $plan->inputFingerprint,
            CarbonImmutable::now(),
        );

        $this->expectException(InvalidArgumentException::class);
        (new ProtectedInstallationDatabaseReadiness())->assertReady($plan, $reconciliation);
    }
}
