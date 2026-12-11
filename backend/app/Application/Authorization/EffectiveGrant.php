<?php

declare(strict_types=1);

namespace App\Application\Authorization;

/** Exact authority provenance for the owning transaction and its audit. Never a reusable token. */
final readonly class EffectiveGrant
{
    public function __construct(
        public string $source,
        public string $id,
        public ?ProtectedRoleIdentity $protected = null,
    ) {}
}
