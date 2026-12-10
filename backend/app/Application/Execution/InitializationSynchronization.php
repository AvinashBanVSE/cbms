<?php

declare(strict_types=1);

namespace App\Application\Execution;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Explicit owner-domain synchronization; never invoked at boot and never overwrites current values. */
final class InitializationSynchronization
{
    /**
     * Both callbacks use the same connection. The owner store enforces uniqueness and history.
     * Existing records, including authorized overrides, are returned untouched.
     *
     * @param  callable(): ?int  $currentVersion
     * @param  callable(): void  $insertAbsent
     */
    public function ensureAbsentOnly(string $owner, string $definition, int $version, callable $currentVersion, callable $insertAbsent): int
    {
        if ($owner === '' || $definition === '' || $version < 1) {
            throw new InvalidArgumentException('Invalid initialization definition.');
        }

        return DB::transaction(function () use ($owner, $definition, $version, $currentVersion, $insertAbsent): int {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['init:'.$owner.':'.$definition]);
            $current = $currentVersion();
            if ($current !== null) {
                if ($current < 1) {
                    throw new InvalidArgumentException('Invalid existing definition version.');
                }

                return $current;
            }
            $insertAbsent();

            return $version;
        }, 3);
    }
}
