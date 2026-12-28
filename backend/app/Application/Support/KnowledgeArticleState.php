<?php

declare(strict_types=1);

namespace App\Application\Support;

enum KnowledgeArticleState: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Unpublished = 'unpublished';
    case Archived = 'archived';

    public function allowsTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Draft => [self::Published, self::Archived],
            self::Published => [self::Unpublished, self::Archived],
            self::Unpublished => [self::Published, self::Archived],
            self::Archived => [],
        }, true);
    }

    public function isTerminal(): bool
    {
        return $this === self::Archived;
    }
}
