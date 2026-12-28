<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Installation\FailClosedProtectedInstallationReadinessEvidenceProvider;
use App\Application\Installation\ProtectedInstallationReadinessEvidenceProvider;
use Tests\TestCase;

final class ProtectedInstallationReadinessEvidenceProviderTest extends TestCase
{
    public function test_default_readiness_evidence_provider_is_fail_closed(): void
    {
        self::assertInstanceOf(
            FailClosedProtectedInstallationReadinessEvidenceProvider::class,
            app(ProtectedInstallationReadinessEvidenceProvider::class),
        );
    }
}
