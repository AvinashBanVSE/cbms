<?php

declare(strict_types=1);

namespace App\Application\Support;

enum SupportProblemState: string
{
    case Identified = 'identified';
    case Investigating = 'investigating';
    case KnownError = 'known_error';
    case Resolved = 'resolved';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function allowsTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Identified => [self::Investigating, self::Cancelled],
            self::Investigating => [self::KnownError, self::Resolved, self::Cancelled],
            self::KnownError => [self::Investigating, self::Resolved],
            self::Resolved => [self::Investigating, self::Closed],
            self::Closed, self::Cancelled => [],
        }, true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Closed, self::Cancelled], true);
    }
}
