<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Target-bound console access. Recheck the authorized installation on every protected step. */
final readonly class ProtectedRecoveryAccess
{
    public function __construct(
        private ProtectedInstallationBoundary $installation,
        public CanonicalIdentifier $target,
    ) {}

    public function assertCurrent(CanonicalIdentifier $account): void
    {
        if (DB::transactionLevel() < 1 || $this->installation->existingOwnerRecovery($this->target)->value !== $account->value) {
            throw new InvalidArgumentException('Protected recovery unavailable.');
        }
    }
}
