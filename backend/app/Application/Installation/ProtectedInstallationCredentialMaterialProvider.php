<?php

declare(strict_types=1);

namespace App\Application\Installation;

/**
 * Trusted acquisition boundary for the already-established protected Owner
 * credential and mandatory authenticator. No production implementation is
 * registered until its proof and credential setup workflow is qualified.
 */
interface ProtectedInstallationCredentialMaterialProvider
{
    public function material(
        InstallationStagingPlan $plan,
        InstallationFinalizationAdmission $admission,
    ): ProtectedInstallationCredentialMaterial;
}
