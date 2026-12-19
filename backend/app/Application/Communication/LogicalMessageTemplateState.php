<?php

declare(strict_types=1);

namespace App\Application\Communication;

enum LogicalMessageTemplateState: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Inactive = 'inactive';
    case Archived = 'archived';

    public function allowsTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Draft => [self::Active, self::Archived],
            self::Active => [self::Inactive, self::Archived],
            self::Inactive => [self::Active, self::Archived],
            self::Archived => [],
        }, true);
    }

    public function allowsDraftMetadataEdit(): bool
    {
        return $this === self::Draft;
    }

    public function allowsVariantChanges(): bool
    {
        return $this !== self::Archived;
    }

    public function allowsNewRendering(): bool
    {
        return $this === self::Active;
    }
}
