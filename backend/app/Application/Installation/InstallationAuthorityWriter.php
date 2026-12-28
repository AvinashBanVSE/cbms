<?php

declare(strict_types=1);

namespace App\Application\Installation;

/**
 * GF-05C integration boundary. All methods run inside the same database transaction.
 * A live implementation must be registered separately from the non-serving admission.
 */
interface InstallationAuthorityWriter
{
    /** Lock and authenticate the exact console confirmation, ownership, policy, configuration and provider versions. */
    public function lockConfirmedScope(InstallationStagingPlan $plan, string $confirmationFingerprint): void;

    /** Reserve the user code, create the pending identity and credential row, bind the portal and sole protected owner. */
    public function createBoundIdentity(InstallationStagingPlan $plan): void;

    /** Establish approved roles, assignments, settings, security history and required domain events. */
    public function installAuthority(InstallationStagingPlan $plan, string $setupId): void;

    /** Verify the complete persisted authority, including ownership and configuration, without side effects. */
    public function assertInstalledScope(InstallationStagingPlan $plan): void;
}
