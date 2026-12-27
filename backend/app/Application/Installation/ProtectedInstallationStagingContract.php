<?php

declare(strict_types=1);

namespace App\Application\Installation;

/** Non-serving staging contract for the protected installation console adapter. */
interface ProtectedInstallationStagingContract
{
    public function prepare(InstallationInput $input, InstallationSecretVerification $verification): InstallationStagingPlan;

    public function reconcile(
        InstallationStagingPlan $plan,
        InstallationSecretVerification $verification,
    ): InstallationStagingReconciliation;
}
