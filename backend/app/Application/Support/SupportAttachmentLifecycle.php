<?php

declare(strict_types=1);

namespace App\Application\Support;

use InvalidArgumentException;

/** Enforces attachment validation, quarantine and removal transitions. */
final readonly class SupportAttachmentLifecycle
{
    public function transition(SupportAttachmentState $current, SupportAttachmentState $next): SupportAttachmentState
    {
        if (! $current->allowsTransitionTo($next)) {
            throw new InvalidArgumentException('Support attachment transition is unavailable.');
        }

        return $next;
    }
}
