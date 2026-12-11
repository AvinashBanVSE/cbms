<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Shared\Identity\CanonicalIdentifier;

/** Future central operation integration supplies the authenticated actor and independent guards. */
interface RoleChangeAuthority
{
    /**
     * Authorize and record the exact operation with current grant authority, impact, lockout and applicable approval.
     *
     * @param  list<string>  $before
     * @param  list<string>  $after
     * @param  list<string>  $affectedAccounts
     */
    public function assertCurrent(
        string $operation,
        RoleOwner $owner,
        CanonicalIdentifier $record,
        array $before,
        array $after,
        array $affectedAccounts,
    ): void;
}
