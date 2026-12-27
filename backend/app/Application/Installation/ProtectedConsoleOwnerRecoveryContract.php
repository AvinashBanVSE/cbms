<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Security\AdministrativeRecoveryPurpose;
use App\Domain\AccountIdentity\AccountState;
use App\Shared\Identity\CanonicalIdentifier;

/** Protected-console recovery contract; it grants no recovery or bootstrap authority by itself. */
interface ProtectedConsoleOwnerRecoveryContract
{
    /** @return array{id: CanonicalIdentifier, secret: string} */
    public function begin(
        CanonicalIdentifier $target,
        CanonicalIdentifier $account,
        AdministrativeRecoveryPurpose $purpose,
        string $reason,
    ): array;

    public function restore(
        CanonicalIdentifier $target,
        CanonicalIdentifier $account,
        AccountState $before,
        int $version,
        string $reason,
    ): int;
}
