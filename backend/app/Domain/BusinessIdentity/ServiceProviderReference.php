<?php

declare(strict_types=1);

namespace App\Domain\BusinessIdentity;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** A service relationship reference, never customer ownership or authorization. */
final readonly class ServiceProviderReference
{
    public function __construct(
        public string $kind,
        public ?CanonicalIdentifier $subPortalId,
    ) {
        if (($kind !== 'main' || $subPortalId !== null) && ($kind !== 'sub' || $subPortalId === null)) {
            throw new InvalidArgumentException('Invalid exact service provider reference.');
        }
    }
}
