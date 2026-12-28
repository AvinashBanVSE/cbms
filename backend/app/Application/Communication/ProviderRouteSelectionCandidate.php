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
        public ?int $routeVersion = null,
        public ?CanonicalIdentifier $connectionId = null,
        public ?int $connectionVersion = null,
        public ?string $credentialReference = null,
        public ?int $credentialGeneration = null,
        public ?string $senderIdentityReference = null,
    ) {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $purpose) !== 1
            || ! in_array($contextKind, ['main', 'provider', 'customer'], true)
            || $priority < 1
            || (($routeVersion !== null || $connectionId !== null || $connectionVersion !== null
                || $credentialReference !== null || $credentialGeneration !== null)
                && ($routeVersion === null || $routeVersion < 1 || $connectionId === null
                    || $connectionVersion === null || $connectionVersion < 1
                    || $credentialReference === null
                    || preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $credentialReference) !== 1
                    || $credentialGeneration === null || $credentialGeneration < 1))) {
            throw new InvalidArgumentException('Invalid eligible provider route candidate.');
        }
        if ($senderIdentityReference !== null
            && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $senderIdentityReference) !== 1) {
            throw new InvalidArgumentException('Invalid eligible provider sender identity.');
        }
    }
}
