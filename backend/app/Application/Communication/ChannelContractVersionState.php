<?php

declare(strict_types=1);

namespace App\Application\Communication;

enum ChannelContractVersionState: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Discarded = 'discarded';

    public function isInitial(): bool
    {
        return $this === self::Draft;
    }

    public function isTerminal(): bool
    {
        return $this !== self::Draft;
    }

    public function allowsEdit(): bool
    {
        return $this === self::Draft;
    }

    public function allowsPublicationUnder(ChannelCatalogueState $channel): bool
    {
        return $this === self::Draft && $channel !== ChannelCatalogueState::Archived;
    }

    public function allowsValidation(): bool
    {
        return $this === self::Draft || $this === self::Published;
    }

    public function isStateEligibleForSelectionBy(ChannelCatalogueState $channel): bool
    {
        return $this === self::Published && $channel !== ChannelCatalogueState::Archived;
    }

    public function satisfiesDispatchStatePredicate(ChannelCatalogueState $channel): bool
    {
        return $this === self::Published && $channel === ChannelCatalogueState::Active;
    }

    public function satisfiesActivationPredicate(
        ChannelCatalogueState $channel,
        bool $qualified,
        bool $applicabilitySatisfied,
    ): bool {
        return $this === self::Published
            && in_array($channel, [ChannelCatalogueState::Draft, ChannelCatalogueState::Inactive], true)
            && $qualified
            && $applicabilitySatisfied;
    }

    public function allowsTransitionTo(self $next): bool
    {
        return $this === self::Draft && in_array($next, [self::Published, self::Discarded], true);
    }
}
