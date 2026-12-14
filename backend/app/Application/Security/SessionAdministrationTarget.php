<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Explicit preview target and observed row generation; IDs are never discovered by the writer. */
final readonly class SessionAdministrationTarget
{
    public function __construct(public CanonicalIdentifier $session, public int $generation)
    {
        if ($generation < 1) {
            throw new InvalidArgumentException('Invalid session administration target.');
        }
    }
}
