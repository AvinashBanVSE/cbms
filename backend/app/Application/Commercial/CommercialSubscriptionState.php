<?php

declare(strict_types=1);

namespace App\Application\Commercial;

enum CommercialSubscriptionState: string
{
    case PendingActivation = 'pending_activation';
    case Trial = 'trial';
    case Active = 'active';
    case GracePeriod = 'grace_period';
    case Suspended = 'suspended';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function allowsTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::PendingActivation => [self::Trial, self::Active, self::Cancelled, self::Expired],
            self::Trial => [self::Active, self::GracePeriod, self::Suspended, self::Cancelled, self::Expired],
            self::Active => [self::GracePeriod, self::Suspended, self::Cancelled, self::Expired],
            self::GracePeriod => [self::Suspended, self::Cancelled, self::Expired],
            self::Suspended => [self::Trial, self::Active, self::GracePeriod, self::Cancelled, self::Expired],
            self::Cancelled, self::Expired => [],
        }, true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Cancelled, self::Expired], true);
    }
}
