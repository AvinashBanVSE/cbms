<?php

declare(strict_types=1);

namespace App\Application\Support;

use InvalidArgumentException;

/** Enforces evidence-driven major-incident investigation, mitigation and closure. */
final readonly class MajorIncidentLifecycle
{
    public function transition(MajorIncidentState $current, MajorIncidentState $next): MajorIncidentState
    {
        if (! $current->allowsTransitionTo($next)) {
            throw new InvalidArgumentException('Major incident transition is unavailable.');
        }

        return $next;
    }
}
