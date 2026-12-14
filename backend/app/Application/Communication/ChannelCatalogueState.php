<?php

declare(strict_types=1);

namespace App\Application\Communication;

enum ChannelCatalogueState: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Inactive = 'inactive';
    case Archived = 'archived';

    public function isInitial(): bool
    {
        return $this === self::Draft;
    }

    public function isTerminal(): bool
    {
        return $this === self::Archived;
    }

    public function allowsMetadataEdit(): bool
    {
        return $this === self::Draft;
    }

    public function allowsContractVersionChange(): bool
    {
        return $this !== self::Archived;
    }

    public function satisfiesActivationPredicate(
        ChannelContractVersionState $currentVersion,
        bool $currentVersionQualified,
        bool $applicabilitySatisfied,
    ): bool
    {
        return in_array($this, [self::Draft, self::Inactive], true)
            && $currentVersion === ChannelContractVersionState::Published
            && $currentVersionQualified
            && $applicabilitySatisfied;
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
