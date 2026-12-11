<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;

/** Owning proof, approval, effective lockout, activation and durable security evidence. */
interface AdministrativeRecoveryEffects
{
    /** Verify the exact selected purposes, current fresh proof and configured approval before mutation. */
    public function verify(TrustedContext $actor, CanonicalIdentifier $session, CanonicalIdentifier $target, AdministrativeRecoveryPurpose $purpose, string $reason): void;

    /** Fence User-bound activations, verify the effective post-write administrative path, and retain the initiation audit. */
    public function initiated(TrustedContext $actor, CanonicalIdentifier $account, CanonicalIdentifier $flow, AdministrativeRecoveryPurpose $purpose, string $reason): void;

    /** Record the committed outcome and required separate communication intent. Do not dispatch inside the transaction. */
    public function completed(CanonicalIdentifier $account, CanonicalIdentifier $flow, AdministrativeRecoveryPurpose $purpose): void;
}
