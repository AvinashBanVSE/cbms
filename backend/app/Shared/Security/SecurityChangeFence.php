<?php

declare(strict_types=1);

namespace App\Shared\Security;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Shared transaction fence acquired before participating security and authority row locks. */
final class SecurityChangeFence
{
    public static function acquire(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Administrative path check requires the owning transaction.');
        }
        DB::select("SELECT pg_advisory_xact_lock(hashtextextended('cbms-independent-administrative-paths', 0))");
    }
}
