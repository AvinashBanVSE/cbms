<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\RoleOwner;
use App\Shared\Identity\CanonicalIdentifier;

/** Owner-domain current eligibility and cause-specific restoration review adapter; no default binding is qualified. */
interface ClearanceRestorationReadiness
{
    /** @param array<string, string|int> $grantSnapshot
     * @param  list<string>  $affectedAccounts
     */
    public function evaluate(
        RoleOwner $governing,
        CanonicalIdentifier $grant,
        int $expectedVersion,
        CanonicalIdentifier $actor,
        array $grantSnapshot,
        array $affectedAccounts,
    ): ClearanceRestorationEvidence;
}
