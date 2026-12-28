<?php

declare(strict_types=1);

namespace App\Application\Installation;

/**
 * Qualified, non-secret proof and configuration readiness supplied by the
 * protected installation integration.  The application does not infer these
 * facts from a request, a deployment secret or a test fixture.
 */
interface ProtectedInstallationFinalizationReadiness
{
    public function assertReady(
        InstallationStagingPlan $plan,
        InstallationStagingReconciliation $reconciliation,
    ): void;
}
