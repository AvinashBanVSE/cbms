<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Security\PasswordPolicy;
use SensitiveParameter;

/** Bound only by the trusted console and qualified protected delivery integration. */
interface InstallationOwnerChannel
{
    /** Authenticate the private prospective-owner session, independently of operator privilege. */
    public function assertPrivateSession(InstallationStagingPlan $plan): void;

    /** @return array{sessionMinutes:int,temporaryPasswordMinutes:int,password:PasswordPolicy} */
    public function policy(InstallationStagingPlan $plan): array;

    /** Reauthorize exact purpose and destination. Persist dispatch and uncertainty independently. */
    public function deliver(InstallationStagingPlan $plan, string $setup, string $purpose, #[SensitiveParameter] string $value): void;
}
