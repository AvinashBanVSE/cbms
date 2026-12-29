<?php

declare(strict_types=1);

namespace App\Application\Commercial;

enum CommercialAddonState: string
{
    case PendingActivation = 'pending_activation';
    case Active = 'active';
    case Suspended = 'suspended';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function allowsTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::PendingActivation => [self::Active, self::Cancelled, self::Expired],
            self::Active => [self::Suspended, self::Cancelled, self::Expired],
            self::Suspended => [self::Active, self::Cancelled, self::Expired],
            self::Cancelled, self::Expired => [],
        }, true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Cancelled, self::Expired], true);
    }
}
