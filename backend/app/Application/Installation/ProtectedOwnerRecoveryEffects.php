<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Security\AdministrativeRecoveryCompletion;
use App\Application\Security\AdministrativeRecoveryPurpose;
use App\Domain\AccountIdentity\AccountState;
use App\Shared\Identity\CanonicalIdentifier;

/** Console-specific explicit confirmation, operator evidence and effective recovery-path verification. */
interface ProtectedOwnerRecoveryEffects extends AdministrativeRecoveryCompletion
{
    /** Return a qualified non-secret operator reference after confirming the exact requested action. */
    public function confirm(CanonicalIdentifier $target, CanonicalIdentifier $account, string $operation, string $reason): string;

    public function initiated(CanonicalIdentifier $target, CanonicalIdentifier $account, CanonicalIdentifier $flow, AdministrativeRecoveryPurpose $purpose, string $operator, string $reason): void;

    public function restored(CanonicalIdentifier $target, CanonicalIdentifier $account, AccountState $before, int $version, string $operator, string $reason): void;
}
