<?php

declare(strict_types=1);

namespace App\Application\Communication;

enum NotificationDeliveryAttemptState: string
{
    case Prepared = 'prepared';
    case Dispatching = 'dispatching';
    case AwaitingEvidence = 'awaiting_evidence';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function allowsTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Prepared => [self::Dispatching, self::Cancelled],
            self::Dispatching => [self::AwaitingEvidence, self::Closed],
            self::AwaitingEvidence => [self::Closed],
            self::Closed, self::Cancelled => [],
        }, true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Closed, self::Cancelled], true);
    }
}
