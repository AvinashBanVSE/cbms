<?php

declare(strict_types=1);

namespace App\Application\Support;

enum MajorIncidentState: string
{
    case Reported = 'reported';
    case Investigating = 'investigating';
    case Mitigated = 'mitigated';
    case Resolved = 'resolved';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function allowsTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Reported => [self::Investigating, self::Cancelled],
            self::Investigating => [self::Mitigated, self::Resolved, self::Cancelled],
            self::Mitigated => [self::Investigating, self::Resolved],
            self::Resolved => [self::Investigating, self::Closed],
            self::Closed, self::Cancelled => [],
        }, true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Closed, self::Cancelled], true);
    }
}
