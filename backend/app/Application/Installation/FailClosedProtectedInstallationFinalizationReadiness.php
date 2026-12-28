<?php

declare(strict_types=1);

namespace App\Application\Installation;

use InvalidArgumentException;

/** Default composition keeps finalization non-serving until qualified proof is bound. */
final class FailClosedProtectedInstallationFinalizationReadiness implements ProtectedInstallationFinalizationReadiness
{
    public function assertReady(
        InstallationStagingPlan $plan,
        InstallationStagingReconciliation $reconciliation,
    ): void {
        throw new InvalidArgumentException('Protected installation readiness unavailable.');
    }
}
