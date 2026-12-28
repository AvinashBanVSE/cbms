<?php

declare(strict_types=1);

namespace App\Application\Installation;

/**
 * Acquisition boundary for installation readiness evidence. Production
 * composition remains fail-closed until an independently qualified producer
 * is bound; tests may provide an isolated contract-compatible producer.
 */
interface ProtectedInstallationReadinessEvidenceProvider
{
    public function collect(
        InstallationStagingPlan $plan,
        InstallationStagingReconciliation $reconciliation,
    ): ProtectedInstallationReadinessEvidence;
}
