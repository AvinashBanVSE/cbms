<?php

declare(strict_types=1);

namespace App\Shared\Security;

use App\Shared\Identity\CanonicalIdentifier;
use SensitiveParameter;

/** Narrow authentication capability used when a credential flow requires current TOTP proof. */
interface TotpChallengeVerifier
{
    public function challenge(CanonicalIdentifier $account, #[SensitiveParameter] string $code): bool;
}
