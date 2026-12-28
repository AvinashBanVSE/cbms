<?php

declare(strict_types=1);

namespace App\Application\Support;

use InvalidArgumentException;

/** Enforces immutable-version article publication and archival transitions. */
final readonly class KnowledgeArticleLifecycle
{
    public function transition(KnowledgeArticleState $current, KnowledgeArticleState $next): KnowledgeArticleState
    {
        if (! $current->allowsTransitionTo($next)) {
            throw new InvalidArgumentException('Knowledge article transition is unavailable.');
        }

        return $next;
    }
}
