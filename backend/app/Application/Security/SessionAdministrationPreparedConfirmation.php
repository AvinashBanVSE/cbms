<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;

/** Explicit selection snapshot and independent acknowledgement reference. */
final readonly class SessionAdministrationPreparedConfirmation
{
    public function __construct(
        public CanonicalIdentifier $confirmation,
        public ?CanonicalIdentifier $preview,
    ) {}
}
