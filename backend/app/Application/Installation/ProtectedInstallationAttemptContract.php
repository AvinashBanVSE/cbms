<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Shared\Identity\CanonicalIdentifier;
use SensitiveParameter;

/** Non-serving protected installation lifecycle contract for qualified console adapters. */
interface ProtectedInstallationAttemptContract
{
    public function begin(
        CanonicalIdentifier $target,
        string $operatorReference,
        string $reason,
        string $requestKey,
        #[SensitiveParameter] string $protectedKey,
        int $lifetimeMinutes = 15,
    ): InstallationAttempt;

    public function verify(
        CanonicalIdentifier $target,
        string $operatorReference,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $protectedKey,
        ?string $reason = null,
        ?string $requestKey = null,
    ): InstallationSecretVerification;

    public function status(CanonicalIdentifier $target): InstallationAttemptStatus;

    public function abort(CanonicalIdentifier $target, string $operatorReference, string $reason, string $requestKey): void;

    public function reconcileExpired(CanonicalIdentifier $target, string $operatorReference, string $reason, string $requestKey): void;
}
