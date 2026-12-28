<?php

declare(strict_types=1);

namespace App\Application\Installation;

use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Read-only validation of the canonical prospective-owner setup. It consumes
 * persisted proof state only; it never accepts client flags or raw secrets.
 */
final readonly class ProtectedInstallationOwnerSetupReadiness
{
    public function assertReady(InstallationStagingPlan $plan): void
    {
        if (! Schema::hasTable('installation_owner_setups')) {
            throw new InvalidArgumentException('Protected owner setup schema is unavailable.');
        }

        try {
            InstallationOwnerRecords::requireComplete(InstallationOwnerRecords::current($plan));
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException('Protected owner setup readiness is unavailable.', previous: $exception);
        }
    }
}
