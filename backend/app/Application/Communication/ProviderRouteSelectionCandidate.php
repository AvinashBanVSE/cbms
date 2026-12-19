<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** A route reference already admitted by independent current eligibility checks; it cannot dispatch. */
final readonly class ProviderRouteSelectionCandidate
{
    public function __construct(
        public CanonicalIdentifier $route,
        public ProviderChannel $channel,
        public string $purpose,
        public string $contextKind,
        public CanonicalIdentifier $contextId,
        public int $priority,
    ) {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $purpose) !== 1
            || ! in_array($contextKind, ['main', 'provider', 'customer'], true)
            || $priority < 1) {
            throw new InvalidArgumentException('Invalid eligible provider route candidate.');
        }
    }
}
