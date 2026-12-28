<?php

declare(strict_types=1);

namespace App\Application\Support;

use InvalidArgumentException;

/** Enforces restricted intake review and one-time conversion without granting access. */
final readonly class RestrictedSupportIntakeLifecycle
{
    public function transition(
        RestrictedSupportIntakeState $current,
        RestrictedSupportIntakeState $next,
    ): RestrictedSupportIntakeState {
        if (! $current->allowsTransitionTo($next)) {
            throw new InvalidArgumentException('Restricted support intake transition is unavailable.');
        }

        return $next;
    }
}
