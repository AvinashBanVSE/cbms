<?php

declare(strict_types=1);

namespace App\Application\Commercial;

enum CommercialCatalogueRecordState: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Inactive = 'inactive';
    case Archived = 'archived';

    public function allowsVersionChange(): bool
    {
        return $this !== self::Archived;
    }

    public function allowsMetadataEdit(): bool
    {
        return $this === self::Draft;
    }

    public function allowsTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Draft => [self::Active, self::Archived],
            self::Active => [self::Inactive, self::Archived],
            self::Inactive => [self::Active, self::Archived],
            self::Archived => [],
        }, true);
    }
}
