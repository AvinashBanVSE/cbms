<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** §8.8 and §§8.14–8.15. Validity is effective without waiting for reconciliation. */
final class AuthorityLifecycle
{
    public static function state(string $stored, string $starts, ?string $ends, CarbonImmutable $at): string
    {
        if (self::terminal($stored)) {
            return $stored;
        }
        if ($ends !== null && $at->gte(CarbonImmutable::parse($ends))) {
            return 'Expired';
        }

        return $stored === 'Scheduled' && $at->gte(CarbonImmutable::parse($starts)) ? 'Active' : $stored;
    }

    public static function terminal(string $state): bool
    {
        return in_array($state, ['Expired', 'Revoked', 'Terminated'], true);
    }

    public static function transition(string $kind, string $stored, string $starts, ?string $ends, string $action, CarbonImmutable $at): string
    {
        $current = self::state($stored, $starts, $ends, $at);
        if (self::terminal($stored) || ($current === 'Expired' && $action !== 'clock')) {
            throw new InvalidArgumentException('Authority lifecycle transition unavailable.');
        }

        return match (true) {
            $action === 'clock' && $current !== $stored => $current,
            $action === 'revoke' => 'Revoked',
            $action === 'terminate' => 'Terminated',
            $action === 'suspend' && $kind !== 'deny' && $current !== 'Suspended' => 'Suspended',
            $action === 'resume' && $kind !== 'deny' && $current === 'Suspended' => $at->lt(CarbonImmutable::parse($starts)) ? 'Scheduled' : 'Active',
            default => throw new InvalidArgumentException('Authority lifecycle transition unavailable.'),
        };
    }
}
