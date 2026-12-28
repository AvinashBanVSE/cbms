<?php

declare(strict_types=1);

namespace App\Application\Support;

enum SupportEscalationState: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';
    case Completed = 'completed';

    public function allowsTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Pending => [self::Accepted, self::Rejected, self::Withdrawn],
            self::Accepted => [self::Completed],
            self::Rejected, self::Withdrawn, self::Completed => [],
        }, true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Rejected, self::Withdrawn, self::Completed], true);
    }
}
