<?php

declare(strict_types=1);

namespace App\Application\Installation;

/** Protected-console integration contract for the non-serving finalization admission boundary. */
interface ProtectedInstallationFinalizationAdmissionContract
{
    public function admit(
        InstallationStagingPlan $plan,
        InstallationStagingReconciliation $reconciliation,
        string $confirmation,
        string $requestKey,
    ): InstallationFinalizationAdmission;
}
