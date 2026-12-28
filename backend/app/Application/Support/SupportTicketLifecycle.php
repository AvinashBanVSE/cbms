<?php

declare(strict_types=1);

namespace App\Application\Support;

use InvalidArgumentException;

/** Enforces the authoritative support-ticket state graph without serving or persisting tickets. */
final readonly class SupportTicketLifecycle
{
    public function transition(SupportTicketState $current, SupportTicketState $next): SupportTicketState
    {
        if (! $current->allowsTransitionTo($next)) {
            throw new InvalidArgumentException('Support ticket transition is unavailable.');
        }

        return $next;
    }
}
