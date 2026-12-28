<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Security\PasswordPolicy;
use InvalidArgumentException;
use SensitiveParameter;

/** Default composition: owner delivery is unavailable until its protected route is qualified. */
final class FailClosedInstallationOwnerChannel implements InstallationOwnerChannel
{
    public function assertPrivateSession(InstallationStagingPlan $plan): void
    {
        throw new InvalidArgumentException('Protected owner channel unavailable.');
    }

    public function policy(InstallationStagingPlan $plan): array
    {
        throw new InvalidArgumentException('Protected owner policy unavailable.');
    }

    public function deliver(InstallationStagingPlan $plan, string $setup, string $purpose,
        #[SensitiveParameter] string $value, ?string $deliveryReference = null): void
    {
        throw new InvalidArgumentException('Protected owner delivery route unavailable.');
    }
}
