<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;
use SensitiveParameter;

/** Qualified owning operations must bind policy, delivery and effect writers. No default implementation is registered. */
interface PasswordRecoveryBoundary
{
    /** Revalidate effective self-service and email policy and exact eligible context. */
    public function permitsSelfService(string $contextKind, CanonicalIdentifier $business): bool;

    /** Stage a protected-purpose delivery in the current transaction without sending externally. */
    public function stageEmailOtp(CanonicalIdentifier $account, CanonicalIdentifier $flow, string $verifiedEmail, #[SensitiveParameter] string $otp): void;

    /** Atomically fence User-bound activations and retain a secret-free event, audit and communication intent. */
    public function recordPasswordRecovery(CanonicalIdentifier $account, CanonicalIdentifier $flow): void;
}
