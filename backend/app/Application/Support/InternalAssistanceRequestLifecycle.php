<?php

declare(strict_types=1);

namespace App\Application\Support;

use InvalidArgumentException;

/** Enforces the bounded IAR state graph without transferring source-ticket responsibility. */
final readonly class InternalAssistanceRequestLifecycle
{
    public function transition(
        InternalAssistanceRequestState $current,
        InternalAssistanceRequestState $next,
    ): InternalAssistanceRequestState {
        if (! $current->allowsTransitionTo($next)) {
            throw new InvalidArgumentException('Internal Assistance Request transition is unavailable.');
        }

        return $next;
    }
}
