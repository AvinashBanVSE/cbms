<?php

declare(strict_types=1);

namespace App\Application\Support;

enum SupportTicketState: string
{
    case Submitted = 'submitted';
    case InProgress = 'in_progress';
    case AwaitingCustomer = 'awaiting_customer';
    case AwaitingExternal = 'awaiting_external';
    case Resolved = 'resolved';
    case Closed = 'closed';
    case Cancelled = 'cancelled';
    case Rejected = 'rejected';

    public function allowsTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Submitted => [self::InProgress, self::Cancelled, self::Rejected],
            self::InProgress => [self::AwaitingCustomer, self::AwaitingExternal, self::Resolved, self::Cancelled],
            self::AwaitingCustomer => [self::InProgress, self::Cancelled],
            self::AwaitingExternal => [self::InProgress, self::Cancelled],
            self::Resolved => [self::InProgress, self::Closed],
            self::Closed, self::Cancelled, self::Rejected => [],
        }, true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Closed, self::Cancelled, self::Rejected], true);
    }
}
