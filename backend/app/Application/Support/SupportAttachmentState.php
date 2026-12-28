<?php

declare(strict_types=1);

namespace App\Application\Support;

enum SupportAttachmentState: string
{
    case PendingValidation = 'pending_validation';
    case Available = 'available';
    case Quarantined = 'quarantined';
    case Rejected = 'rejected';
    case Removed = 'removed';

    public function allowsTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::PendingValidation => [self::Available, self::Quarantined, self::Rejected],
            self::Quarantined => [self::Available, self::Rejected],
            self::Available => [self::Quarantined, self::Removed],
            self::Rejected => [self::Removed],
            self::Removed => [],
        }, true);
    }

    public function isTerminal(): bool
    {
        return $this === self::Removed;
    }
}
