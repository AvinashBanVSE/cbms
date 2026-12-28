<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Security\PasswordPolicy;
use SensitiveParameter;

/** Bound only by a trusted console and separately qualified protected delivery. */
interface InstallationOwnerChannel
{
    public function assertPrivateSession(InstallationStagingPlan $plan): void;

    /** @return array{sessionMinutes:int,temporaryPasswordMinutes:int,temporaryPasswordChannel:?string,otpChannel:?string,password:PasswordPolicy} */
    public function policy(InstallationStagingPlan $plan): array;

    /**
     * Persist dispatch/uncertainty independently; never disclose the value to
     * the operator console. The reference is stable across resume attempts and
     * must be treated as the channel idempotency key.
     */
    public function deliver(
        InstallationStagingPlan $plan,
        string $setup,
        string $purpose,
        #[SensitiveParameter] string $value,
        string $deliveryReference,
    ): void;
}
