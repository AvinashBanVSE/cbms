<?php

declare(strict_types=1);

namespace App\Application\Support;

use InvalidArgumentException;

/** Enforces escalation acceptance and completion without transferring source-ticket responsibility. */
final readonly class SupportEscalationLifecycle
{
    public function transition(SupportEscalationState $current, SupportEscalationState $next): SupportEscalationState
    {
        if (! $current->allowsTransitionTo($next)) {
            throw new InvalidArgumentException('Support escalation transition is unavailable.');
        }

        return $next;
    }
}
