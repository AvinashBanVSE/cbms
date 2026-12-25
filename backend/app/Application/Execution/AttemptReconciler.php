<?php

declare(strict_types=1);

namespace App\Application\Execution;

use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Recovery is explicit: a missing response fences the key; only authoritative noncommit frees it. */
final class AttemptReconciler
{
    /** @param list<string> $effectKeys Independent exact effects; never substituted for the command fingerprint. */
    public function fence(string $owner, string $operation, string $context, string $key, string $fingerprint, ?string $requestBinding = null, array $effectKeys = []): string
    {
        if ($owner === '' || $operation === '' || $context === '' || $key === '' || preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1
            || ($requestBinding !== null && preg_match('/^[a-f0-9]{64}$/D', $requestBinding) !== 1)) {
            throw new InvalidArgumentException('Invalid attempt identity.');
        }

        $effectKeys = $this->normalizeEffectKeys($effectKeys);

        return DB::transaction(function () use ($owner, $operation, $context, $key, $fingerprint, $requestBinding, $effectKeys): string {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [hash('sha256', json_encode([$owner, $operation, $context, $key], JSON_THROW_ON_ERROR))]);
            $row = DB::table('execution_attempts')->where('owner', $owner)->where('operation', $operation)
                ->where('context_key', $context)->where('request_key', $key)->lockForUpdate()->first();
            if ($row !== null) {
                if ($row->fingerprint !== $fingerprint || $row->request_binding !== $requestBinding || ! is_string($row->id)) {
                    throw new InvalidArgumentException('Attempt identity conflict.');
                }
                $storedEffectKeys = [];
                if ($row->effect_keys !== null) {
                    if (! is_string($row->effect_keys)) {
                        throw new InvalidArgumentException('Attempt identity conflict.');
                    }
                    try {
                        $decodedEffectKeys = json_decode($row->effect_keys, true, flags: JSON_THROW_ON_ERROR);
                    } catch (\JsonException) {
                        throw new InvalidArgumentException('Attempt identity conflict.');
                    }
                    if (! is_array($decodedEffectKeys)) {
                        throw new InvalidArgumentException('Attempt identity conflict.');
                    }
                    $storedEffectKeys = $this->normalizeEffectKeys($decodedEffectKeys);
                }
                if ($storedEffectKeys !== $effectKeys) {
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
                'request_key' => $key, 'fingerprint' => $fingerprint, 'request_binding' => $requestBinding,
                'status' => 'uncertain', 'created_at' => now(),
                'effect_keys' => $effectKeys === [] ? null : json_encode($effectKeys, JSON_THROW_ON_ERROR),
            ]);

            return $id;
        }, 3);
    }

    /** @param array<mixed> $effectKeys
     * @return list<string>
     */
    private function normalizeEffectKeys(array $effectKeys): array
    {
        if (! array_is_list($effectKeys)) {
            throw new InvalidArgumentException('Invalid effect evidence.');
        }
        foreach ($effectKeys as $effectKey) {
            if (! is_string($effectKey) || preg_match('/^[a-f0-9]{64}$/D', $effectKey) !== 1) {
                throw new InvalidArgumentException('Invalid effect evidence.');
            }
        }
        if (count($effectKeys) !== count(array_unique($effectKeys))) {
            throw new InvalidArgumentException('Invalid effect evidence.');
        }
        sort($effectKeys, SORT_STRING);

        return $effectKeys;
    }

    /**
     * Probe must query the domain authority on this connection under its own record lock.
     * false means proven noncommit; true or null keeps the attempt fenced for manual recovery.
     *
     * @param  callable(string): ?bool  $authoritativeCommitProbe
     */
    public function proveNoncommit(string $attemptId, callable $authoritativeCommitProbe, ?string $requestBinding = null): void
    {
        if ($requestBinding !== null && preg_match('/^[a-f0-9]{64}$/D', $requestBinding) !== 1) {
            throw new InvalidArgumentException('Invalid request binding.');
        }
        DB::transaction(function () use ($attemptId, $authoritativeCommitProbe, $requestBinding): void {
            $row = DB::table('execution_attempts')->where('id', $attemptId)->lockForUpdate()->first();
            if ($row === null || $row->status !== 'uncertain'
                || ($requestBinding !== null && $row->request_binding !== $requestBinding)
                || $authoritativeCommitProbe($attemptId) !== false) {
                throw new InvalidArgumentException('Noncommit is not proven.');
            }
            DB::table('execution_attempts')->where('id', $attemptId)->update(['status' => 'aborted']);
            DB::table('capacity_allocations')->where('attempt_id', $attemptId)->whereIn('state', ['reserved', 'uncertain'])
                ->update(['state' => 'released']);
        }, 3);
    }

    /**
     * Release one exact attempt inside the owning writer's savepoint.
     *
     * @param  callable(string): bool  $hasDomainEvidence
     */
    public function authorizeAtomicRetry(string $owner, string $operation, string $context, string $key,
        string $fingerprint, string $binding, callable $hasDomainEvidence): void
    {
        SecurityChangeFence::assertHeld();
        $id = DB::table('execution_attempts')->where('owner', $owner)->where('operation', $operation)
            ->where('context_key', $context)->where('request_key', $key)->where('fingerprint', $fingerprint)
            ->where('request_binding', $binding)->where('status', 'uncertain')->where('retry_count', 0)
            ->whereNull('outcome_key')->whereNull('completed_at')->lockForUpdate()->value('id');
        if (! is_string($id)) {
            throw new InvalidArgumentException('Original uncertain attempt unavailable.');
        }
        $this->proveNoncommit($id, static fn (string $attempt): bool => DB::table('mandatory_audit')->where('attempt_id', $attempt)->exists()
            || DB::table('durable_outbox')->where('attempt_id', $attempt)->exists()
            || DB::table('capacity_allocations')->where('attempt_id', $attempt)->where('state', '<>', 'released')->exists()
            || $hasDomainEvidence($attempt), $binding);
    }

    /** Record a spent retry budget after the owning savepoint rolled back. */
    public function retainAtomicRetryFence(string $attempt): void
    {
        SecurityChangeFence::assertHeld();
        DB::table('execution_attempts')->where('id', $attempt)->where('status', 'uncertain')->update(['retry_count' => 1]);
    }

    /** Reconcile a verified committed outcome into the same attempt; no business mutation is performed here. */
    public function recordCommitted(string $attemptId, string $owner, string $operation, string $actor, string $context, string $outcome): void
    {
        if ($attemptId === '' || $owner === '' || $operation === '' || $actor === '' || $context === '' || $outcome === '') {
            throw new InvalidArgumentException('Invalid committed outcome evidence.');
        }
        DB::transaction(function () use ($attemptId, $owner, $operation, $actor, $context, $outcome): void {
            $row = DB::table('execution_attempts')->where('id', $attemptId)->lockForUpdate()->first();
            if ($row === null || $row->status !== 'uncertain' || $row->owner !== $owner || $row->operation !== $operation || $row->context_key !== $context) {
                throw new InvalidArgumentException('Committed outcome evidence is unavailable.');
            }
            $audits = DB::table('mandatory_audit')->where('attempt_id', $attemptId)->lockForUpdate()->get();
            if ($audits->count() > 1) {
                throw new InvalidArgumentException('Committed outcome audit identity is unavailable.');
            }
            $audit = $audits->first();
            if ($audit !== null && ($audit->owner !== $owner || $audit->event !== $operation
                || $audit->actor_key !== $actor || $audit->context_key !== $context)) {
                throw new InvalidArgumentException('Committed outcome audit identity is unavailable.');
            }
            if ($audit === null) {
                DB::table('mandatory_audit')->insert([
                    'id' => CanonicalIdentifier::generate()->value, 'attempt_id' => $attemptId, 'owner' => $owner,
                    'event' => $operation, 'actor_key' => $actor, 'context_key' => $context,
                    'facts' => json_encode(['reconciled' => true], JSON_THROW_ON_ERROR), 'occurred_at' => now(),
                ]);
            }
            // A verified committed business outcome consumes every allocation
            // retained as reserved/uncertain by this exact operation attempt.
            DB::table('capacity_allocations')->where('attempt_id', $attemptId)
                ->whereIn('state', ['reserved', 'uncertain'])->update(['state' => 'consumed']);
            DB::table('execution_attempts')->where('id', $attemptId)->update(['status' => 'committed', 'outcome_key' => $outcome, 'completed_at' => now()]);
        }, 3);
    }
}
