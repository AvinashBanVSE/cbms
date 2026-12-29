<?php

declare(strict_types=1);

namespace App\Application\Commercial;

enum CommercialCatalogueVersionState: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Discarded = 'discarded';

    public function allowsEdit(): bool
    {
        return $this === self::Draft;
    }

    public function allowsTransitionTo(self $next): bool
    {
        return $this === self::Draft && in_array($next, [self::Published, self::Discarded], true);
    }
}
