<?php

declare(strict_types=1);

namespace App\Application\Execution;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Server-resolved facts only. A requested target ID is never an actor, grant, or context. */
final readonly class TrustedContext
{
    private function __construct(
        public CanonicalIdentifier $actor,
        public CanonicalIdentifier $account,
        public string $kind,
        public CanonicalIdentifier $context,
        public string $purpose,
    ) {
    }

    /** Called only after the owning authentication and binding readers verify current facts. */
    public static function fromVerifiedFacts(
        CanonicalIdentifier $actor,
        CanonicalIdentifier $account,
        string $kind,
        CanonicalIdentifier $context,
        string $purpose,
    ): self {
        if (in_array($kind, ['main', 'provider', 'organization', 'unit'], true) === false || $purpose === '') {
            throw new InvalidArgumentException('Invalid trusted context.');
        }

        return new self($actor, $account, $kind, $context, $purpose);
    }
}
