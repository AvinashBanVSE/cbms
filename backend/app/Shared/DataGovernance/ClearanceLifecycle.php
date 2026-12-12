<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

use InvalidArgumentException;

/** Five-state clearance lifecycle with its exact eight non-self transitions. */
final class ClearanceLifecycle
{
    private const EDGES = [
        'Active' => ['Suspended', 'Expired', 'Revoked', 'Terminated'],
        'Suspended' => ['Active', 'Expired', 'Revoked', 'Terminated'],
    ];

    public static function transition(
        string $current,
        string $next,
        bool $authorized,
        bool $atEndTime = false,
        bool $restorationReady = false,
        bool $dependencyEnded = false,
    ): string {
        if (! in_array($current, ['Active', 'Suspended', 'Expired', 'Revoked', 'Terminated'], true)
            || ! in_array($next, ['Active', 'Suspended', 'Expired', 'Revoked', 'Terminated'], true)
            || ! in_array($next, self::EDGES[$current] ?? [], true)) {
            throw new InvalidArgumentException('Prohibited clearance lifecycle transition.');
        }
        if ($next === 'Expired' && ! $atEndTime) {
            throw new InvalidArgumentException('Clearance has not reached its end time.');
        }
        if ($next === 'Terminated' && ! $dependencyEnded) {
            throw new InvalidArgumentException('Clearance dependency remains eligible.');
        }
        if (in_array($next, ['Suspended', 'Active', 'Revoked'], true) && ! $authorized) {
            throw new InvalidArgumentException('Current clearance authority is required.');
        }
        if ($current === 'Suspended' && $next === 'Active' && ! $restorationReady) {
            throw new InvalidArgumentException('Clearance restoration review and current eligibility are required.');
        }

        return $next;
    }
}
