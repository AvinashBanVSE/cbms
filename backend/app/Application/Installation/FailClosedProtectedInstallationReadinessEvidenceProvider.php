<?php

declare(strict_types=1);

namespace App\Application\Installation;

use InvalidArgumentException;

/** Default evidence acquisition remains unavailable until a trusted producer is qualified. */
final class FailClosedProtectedInstallationReadinessEvidenceProvider implements ProtectedInstallationReadinessEvidenceProvider
{
    public function collect(
        InstallationStagingPlan $plan,
        InstallationStagingReconciliation $reconciliation,
    ): ProtectedInstallationReadinessEvidence {
        throw new InvalidArgumentException('Protected installation readiness evidence unavailable.');
    }
}
