<?php

declare(strict_types=1);

namespace App\Domain\AccountIdentity;

enum AccountState: string
{
    case PendingVerification = 'Pending Verification';
    case Active = 'Active';
    case Locked = 'Locked';
    case Suspended = 'Suspended';
    case Deactivated = 'Deactivated';
    case Terminated = 'Terminated';

    public function mayTransitionTo(self $next): bool
    {
        return match ($this) {
            self::PendingVerification => in_array($next, [self::Active, self::Terminated], true),
            self::Active => in_array($next, [self::Locked, self::Suspended, self::Deactivated, self::Terminated], true),
            self::Locked => in_array($next, [self::Active, self::Suspended, self::Deactivated, self::Terminated], true),
            self::Suspended => in_array($next, [self::Active, self::Deactivated, self::Terminated], true),
            self::Deactivated => in_array($next, [self::Active, self::Terminated], true),
            self::Terminated => false,
        };
    }

    public function allowsSelfServiceRecovery(): bool
    {
        return $this === self::Active || $this === self::Locked;
    }

    public function allowsAdministrativeRecovery(): bool
    {
        return match ($this) {
            self::Active, self::Locked, self::Suspended, self::Deactivated => true,
            self::PendingVerification, self::Terminated => false,
        };
    }
}
