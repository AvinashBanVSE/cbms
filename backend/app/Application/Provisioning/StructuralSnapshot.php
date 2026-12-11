<?php

declare(strict_types=1);

namespace App\Application\Provisioning;

use App\Domain\BusinessIdentity\BusinessKind;
use App\Domain\BusinessIdentity\BusinessState;
use App\Shared\Identity\CanonicalIdentifier;

/** Persisted structural facts only; not permission, commercial readiness or activation. */
final readonly class StructuralSnapshot
{
    public function __construct(
        public CanonicalIdentifier $business,
        public BusinessKind $kind,
        public BusinessState $state,
        public int $version,
        public CanonicalIdentifier $account,
        public ?CanonicalIdentifier $parent,
    ) {}
}
