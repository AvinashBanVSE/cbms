<?php

declare(strict_types=1);

namespace App\Application\Execution;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Recovery is explicit: a missing response fences the key; only authoritative noncommit frees it. */
final class AttemptReconciler
{
    public function fence(string $owner, string $operation, string $context, string $key, string $fingerprint): string
    {
        if ($owner === '' || $operation === '' || $context === '' || $key === '' || preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1) {
            throw new InvalidArgumentException('Invalid attempt identity.');
        }

        return DB::transaction(function () use ($owner, $operation, $context, $key, $fingerprint): string {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [hash('sha256', json_encode([$owner, $operation, $context, $key], JSON_THROW_ON_ERROR))]);
            $row = DB::table('execution_attempts')->where('owner', $owner)->where('operation', $operation)
                ->where('context_key', $context)->where('request_key', $key)->lockForUpdate()->first();
            if ($row !== null) {
                if ($row->fingerprint !== $fingerprint || ! is_string($row->id)) {
                    throw new InvalidArgumentException('Attempt identity conflict.');
                }

                if ($row->status === 'uncertain') {
                    DB::table('capacity_allocations')->where('attempt_id', $row->id)->where('state', 'reserved')->update(['state' => 'uncertain']);
                }

                return $row->id;
            }
            $id = CanonicalIdentifier::generate()->value;
            DB::table('execution_attempts')->insert([
                'id' => $id, 'owner' => $owner, 'operation' => $operation, 'context_key' => $context,
                'request_key' => $key, 'fingerprint' => $fingerprint, 'status' => 'uncertain', 'created_at' => now(),
            ]);

            return $id;
        }, 3);
    }

    /**
     * Probe must query the domain authority on this connection under its own record lock.
     * false means proven noncommit; true or null keeps the attempt fenced for manual recovery.
     *
     * @param  callable(string): ?bool  $authoritativeCommitProbe
     */
    public function proveNoncommit(string $attemptId, callable $authoritativeCommitProbe): void
    {
        DB::transaction(function () use ($attemptId, $authoritativeCommitProbe): void {
            $row = DB::table('execution_attempts')->where('id', $attemptId)->lockForUpdate()->first();
            if ($row === null || $row->status !== 'uncertain' || $authoritativeCommitProbe($attemptId) !== false) {
                throw new InvalidArgumentException('Noncommit is not proven.');
            }
            DB::table('execution_attempts')->where('id', $attemptId)->update(['status' => 'aborted']);
            DB::table('capacity_allocations')->where('attempt_id', $attemptId)->whereIn('state', ['reserved', 'uncertain'])
                ->update(['state' => 'released']);
        }, 3);
    }
}
