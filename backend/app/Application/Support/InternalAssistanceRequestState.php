<?php

declare(strict_types=1);

namespace App\Application\Support;

enum InternalAssistanceRequestState: string
{
    case Submitted = 'submitted';
    case Accepted = 'accepted';
    case InProgress = 'in_progress';
    case AwaitingInformation = 'awaiting_information';
    case Resolved = 'resolved';
    case Completed = 'completed';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function allowsTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Submitted => [self::Accepted, self::Rejected, self::Cancelled],
            self::Accepted => [self::InProgress, self::Cancelled],
            self::InProgress => [self::AwaitingInformation, self::Resolved, self::Cancelled],
            self::AwaitingInformation => [self::InProgress, self::Cancelled],
            self::Resolved => [self::InProgress, self::Completed],
            self::Completed, self::Rejected, self::Cancelled => [],
        }, true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Completed, self::Rejected, self::Cancelled], true);
    }
}
