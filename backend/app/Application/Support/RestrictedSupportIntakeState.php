<?php

declare(strict_types=1);

namespace App\Application\Support;

enum RestrictedSupportIntakeState: string
{
    case Received = 'received';
    case UnderReview = 'under_review';
    case Verified = 'verified';
    case Converted = 'converted';
    case Rejected = 'rejected';
    case Expired = 'expired';

    public function allowsTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Received => [self::UnderReview, self::Rejected],
            self::UnderReview => [self::Verified, self::Rejected, self::Expired],
            self::Verified => [self::Converted, self::Expired],
            self::Converted, self::Rejected, self::Expired => [],
        }, true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Converted, self::Rejected, self::Expired], true);
    }
}
