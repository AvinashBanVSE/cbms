<?php

declare(strict_types=1);

namespace App\Application\Support;

use InvalidArgumentException;

/** Enforces evidence-driven problem investigation, known-error and closure transitions. */
final readonly class SupportProblemLifecycle
{
    public function transition(SupportProblemState $current, SupportProblemState $next): SupportProblemState
    {
        if (! $current->allowsTransitionTo($next)) {
            throw new InvalidArgumentException('Support problem transition is unavailable.');
        }

        return $next;
    }
}
