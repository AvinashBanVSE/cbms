<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/**
 * Non-secret generic dispatch envelope produced by the authorized message,
 * recipient and route composition layer.
 *
 * The envelope does not decide who may receive a message or which provider is
 * eligible. It carries the already-resolved references so the worker can bind
 * them to the immutable Attempt snapshot before any provider effect.
 */
final readonly class NotificationProviderEmailDispatchInput
{
    public function __construct(
        public ProviderEmailSubmission $submission,
        public string $recipientReference,
        public string $routeReference,
        public int $routeVersion,
        public string $senderIdentityReference,
    ) {
        foreach ([
            $recipientReference,
            $routeReference,
            $senderIdentityReference,
        ] as $reference) {
            if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $reference) !== 1) {
                throw new InvalidArgumentException('Notification provider dispatch reference is unavailable.');
            }
        }
        if ($routeVersion < 1) {
            throw new InvalidArgumentException('Notification provider dispatch route version is unavailable.');
        }
    }
}
