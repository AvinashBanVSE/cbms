<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Shared\Identity\CanonicalIdentifier;

/**
 * Supplied by the qualified owning operation. It rechecks current actor/proof,
 * the specific governance capability, effective impact and configured approval.
 * No unqualified or default implementation is registered.
 */
interface AuthorityChangeGuard
{
    /** @param array<string, mixed> $before
     * @param  array<string, mixed>  $after
     */
    public function verify(
        string $operation,
        ?CanonicalIdentifier $actor,
        array $before,
        array $after,
        string $reason,
    ): void;
}
