<?php

declare(strict_types=1);

namespace App\Application\Installation;

use SensitiveParameter;

/** Non-serving owner-setup boundary for the protected installation console. */
interface ProtectedInstallationOwnerSetupContract
{
    public function beginForOwnerChannel(InstallationStagingPlan $plan): void;

    /** Resume persisted private deliveries without returning setup secrets. */
    public function resumeForOwnerChannel(InstallationStagingPlan $plan): void;

    public function status(InstallationStagingPlan $plan, #[SensitiveParameter] string $session): InstallationOwnerSetupStatus;

    public function sendOtp(InstallationStagingPlan $plan, #[SensitiveParameter] string $session, string $purpose): void;

    public function prove(
        InstallationStagingPlan $plan,
        #[SensitiveParameter] string $session,
        string $purpose,
        #[SensitiveParameter] string $value,
    ): bool;

    public function establishForOwnerChannel(
        InstallationStagingPlan $plan,
        #[SensitiveParameter] string $session,
        #[SensitiveParameter] string $password,
    ): void;

    public function enroll(
        InstallationStagingPlan $plan,
        #[SensitiveParameter] string $session,
        #[SensitiveParameter] string $seed,
        #[SensitiveParameter] string $code,
    ): bool;
}
