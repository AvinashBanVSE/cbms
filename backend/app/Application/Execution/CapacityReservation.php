<?php

declare(strict_types=1);

namespace App\Application\Execution;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** AR-04 allocation ledger; each operation runs under the exact pool row lock. */
final class CapacityReservation
{
    public function reserve(string $pool, string $subject, string $attempt, int $seconds): string
    {
        if ($pool === '' || $subject === '' || $seconds < 1) {
            throw new InvalidArgumentException('Invalid allocation request.');
        }

        return DB::transaction(function () use ($pool, $subject, $attempt, $seconds): string {
            if (DB::table('execution_attempts')->where('id', $attempt)->where('status', 'pending')->exists() === false) {
                throw new InvalidArgumentException('Allocation requires a pending operation.');
            }
            $record = DB::table('capacity_pools')->where('pool_key', $pool)->lockForUpdate()->first();
            if ($record === null) {
                throw new InvalidArgumentException('Unknown capacity pool.');
            }
            $existing = DB::table('capacity_allocations')->where('pool_key', $pool)->where('subject_key', $subject)->first();
            if ($existing !== null) {
                if ($existing->attempt_id === $attempt && $existing->state === 'reserved' && is_string($existing->id)) {
                    return $existing->id;
                }
                throw new InvalidArgumentException('Allocation conflict.');
            }
            $used = DB::table('capacity_allocations')->where('pool_key', $pool)
                ->whereIn('state', ['reserved', 'consumed', 'uncertain'])->count();
            if ($record->limit_value !== null && $used >= $record->limit_value) {
                throw new InvalidArgumentException('Capacity unavailable.');
            }
            $id = CanonicalIdentifier::generate()->value;
            DB::table('capacity_allocations')->insert([
                'id' => $id, 'pool_key' => $pool, 'subject_key' => $subject, 'attempt_id' => $attempt,
                'state' => 'reserved', 'expires_at' => now()->addSeconds($seconds), 'created_at' => now(),
            ]);

            return $id;
        }, 3);
    }

    public function convert(string $pool, string $allocation, string $attempt): void
    {
        if (DB::table('execution_attempts')->where('id', $attempt)->where('status', 'pending')->exists() === false) {
            throw new InvalidArgumentException('Conversion requires an atomic creation operation.');
        }
        $this->transition($pool, $allocation, $attempt, 'consumed');
    }

    /** Release requires the owning domain to establish authoritative noncommit before calling. */
    public function releaseUncommitted(string $pool, string $allocation, string $attempt): void
    {
        $this->transition($pool, $allocation, $attempt, 'released');
    }

    private function transition(string $pool, string $allocation, string $attempt, string $next): void
    {
        DB::transaction(function () use ($pool, $allocation, $attempt, $next): void {
            if (DB::table('capacity_pools')->where('pool_key', $pool)->lockForUpdate()->first() === null) {
                throw new InvalidArgumentException('Unknown capacity pool.');
            }
            $row = DB::table('capacity_allocations')->where('id', $allocation)->where('pool_key', $pool)->lockForUpdate()->first();
            if ($row === null || $row->attempt_id !== $attempt || ($row->state !== 'reserved' && $row->state !== $next)) {
                throw new InvalidArgumentException('Invalid allocation transition.');
            }
            if ($row->state === 'reserved') {
                DB::table('capacity_allocations')->where('id', $allocation)->update(['state' => $next]);
            }
        }, 3);
    }
}
