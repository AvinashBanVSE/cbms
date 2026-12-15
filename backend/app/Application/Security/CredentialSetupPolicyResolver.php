<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;

/** Resolves exact setup-purpose channels for an exact account context. */
interface CredentialSetupPolicyResolver
{
    /** @return array{mode:string, temporary_password_channel:?string, otp_channel:?string} */
    public function resolveOrdinarySetup(CanonicalIdentifier $scope): array;
}
