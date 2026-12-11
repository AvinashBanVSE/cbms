<?php

declare(strict_types=1);

namespace App\Application\Provisioning;

use App\Domain\BusinessIdentity\BusinessKind;
use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Exact target shape, not a creator grant or a commercial entitlement. */
final readonly class CreationPlan
{
    public function __construct(
        public CanonicalIdentifier $business,
        public BusinessKind $kind,
        public ?CanonicalIdentifier $parent,
        public ?CanonicalIdentifier $reuseAccount,
    ) {
        if ($kind->isUnit() !== ($parent !== null) || (! $kind->isUnit() && $reuseAccount !== null)) {
            throw new InvalidArgumentException('Invalid creation target shape.');
        }
    }
}
