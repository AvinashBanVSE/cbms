<?php

declare(strict_types=1);

namespace App\Domain\BusinessIdentity;

enum BusinessState: string
{
    case Draft = 'Draft';
    case PendingVerification = 'Pending Verification';
    case Active = 'Active';
    case Suspended = 'Suspended';
    case Deactivated = 'Deactivated';
    case Closed = 'Closed';

    public function permits(self $next): bool
    {
        return match ($this) {
            self::Draft => in_array($next, [self::PendingVerification, self::Active, self::Closed], true),
            self::PendingVerification => in_array($next, [self::Active, self::Closed], true),
            self::Active => in_array($next, [self::Suspended, self::Deactivated, self::Closed], true),
            self::Suspended => in_array($next, [self::Active, self::Deactivated, self::Closed], true),
            self::Deactivated => in_array($next, [self::Active, self::Closed], true),
            self::Closed => false,
        };
    }
}
