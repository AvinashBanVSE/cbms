<?php

declare(strict_types=1);

namespace App\Application\Communication;

enum NotificationDigestCollectionState: string
{
    case Open = 'open';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function allowsTransitionTo(self $next): bool
    {
        return $this === self::Open && in_array($next, [self::Closed, self::Cancelled], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Closed, self::Cancelled], true);
    }
}
