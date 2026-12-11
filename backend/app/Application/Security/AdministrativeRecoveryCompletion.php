<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;

/** Complete durable evidence and queue required communication without external dispatch in this transaction. */
interface AdministrativeRecoveryCompletion
{
    public function completed(CanonicalIdentifier $account, CanonicalIdentifier $flow, AdministrativeRecoveryPurpose $purpose): void;
}
