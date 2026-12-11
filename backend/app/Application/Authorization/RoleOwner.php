<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

final readonly class RoleOwner
{
    public function __construct(public string $type, public CanonicalIdentifier $id)
    {
        if (! in_array($type, ['main', 'provider', 'organization', 'distributor', 'shop'], true)) {
            throw new InvalidArgumentException('Invalid role owner.');
        }
    }
}
