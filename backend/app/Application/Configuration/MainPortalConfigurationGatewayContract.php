<?php

declare(strict_types=1);

namespace App\Application\Configuration;

use App\Application\Execution\CanonicalIngress;
use App\Application\Security\SessionAdministrationProof;
use App\Shared\Identity\CanonicalIdentifier;
use SensitiveParameter;

/** Authenticated Main Portal adapter for the canonical configuration writers. */
interface MainPortalConfigurationGatewayContract
{
    public function writeSessionPolicy(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        SessionPolicyChange $change,
        string $requestKey,
        #[SensitiveParameter] SessionAdministrationProof $proof,
        bool $controlledRetry = false,
    ): string;

    public function writeSecurityPolicy(
        CanonicalIdentifier $target,
        CanonicalIngress $ingress,
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        SecurityPolicyChange $change,
        string $requestKey,
        #[SensitiveParameter] SessionAdministrationProof $proof,
        bool $controlledRetry = false,
    ): string;
}
