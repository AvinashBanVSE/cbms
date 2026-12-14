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

    /** Verify the owning operation acquired the fence before taking approval/policy locks; never acquire it late. */
    public static function assertHeld(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('The owning security fence is required.');
        }
        /** @var object{held: bool}|null $result */
        $result = DB::selectOne(<<<'SQL'
SELECT EXISTS (
    SELECT 1 FROM pg_locks
    WHERE locktype = 'advisory' AND pid = pg_backend_pid() AND granted
      AND mode = 'ExclusiveLock' AND objsubid = 1
      AND classid::bigint = ((hashtextextended('cbms-independent-administrative-paths', 0) >> 32) & 4294967295)
      AND objid::bigint = (hashtextextended('cbms-independent-administrative-paths', 0) & 4294967295)
) AS held
SQL);
        if ($result === null || $result->held !== true) {
            throw new InvalidArgumentException('The owning security fence is required.');
        }
    }
}
