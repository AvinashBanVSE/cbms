<?php

declare(strict_types=1);

namespace App\Application\Execution;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Durable operation envelope; the owning domain supplies its own validated records and outcome. */
final class ExecutionTransaction
{
    public function __construct(private readonly EventRegistry $events) {}

    /**
     * The callback must use this same database connection and must not perform external I/O.
     * A retry returns only the committed outcome; an uncertain attempt requires reconciliation.
     *
     * @param  callable(string): string  $work
     */
    public function execute(string $owner, string $operation, string $context, string $key, string $fingerprint, string $actor, callable $work): string
    {
        if ($owner === '' || $operation === '' || $context === '' || $key === '' || $actor === ''
            || preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1) {
            throw new InvalidArgumentException('Invalid operation envelope.');
        }

        return DB::transaction(function () use ($owner, $operation, $context, $key, $fingerprint, $actor, $work): string {
            $identity = hash('sha256', json_encode([$owner, $operation, $context, $key], JSON_THROW_ON_ERROR));
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$identity]);
            $attempt = DB::table('execution_attempts')->where('owner', $owner)->where('operation', $operation)
                ->where('context_key', $context)->where('request_key', $key)->lockForUpdate()->first();

            if ($attempt !== null) {
                if ($attempt->fingerprint !== $fingerprint || $attempt->status !== 'committed' || $attempt->outcome_key === null) {
                    throw new InvalidArgumentException('Attempt conflict or uncertain outcome.');
                }

                return (string) $attempt->outcome_key;
            }

            $id = CanonicalIdentifier::generate()->value;
            DB::table('execution_attempts')->insert([
                'id' => $id, 'owner' => $owner, 'operation' => $operation, 'context_key' => $context,
                'request_key' => $key, 'fingerprint' => $fingerprint, 'status' => 'pending', 'created_at' => now(),
            ]);
            $outcome = $work($id);
            if ($outcome === '') {
                throw new InvalidArgumentException('Missing committed outcome.');
            }

            DB::table('mandatory_audit')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'attempt_id' => $id, 'owner' => $owner,
                'event' => $operation, 'actor_key' => $actor, 'context_key' => $context,
                'facts' => '{}', 'occurred_at' => now(),
            ]);
            DB::table('execution_attempts')->where('id', $id)->update([
                'status' => 'committed', 'outcome_key' => $outcome, 'completed_at' => now(),
            ]);

            return $outcome;
        }, 3);
    }

    /**
     * Only a registered owning event is captured; dispatch belongs to a later qualified worker.
     *
     * @param  array<string, bool|int|string|null>  $payload
     */
    public function recordEvent(string $attemptId, string $event, string $owner, array $payload): void
    {
        if ($this->events->owner($event) !== $owner || DB::transactionLevel() < 1
            || DB::table('execution_attempts')->where('id', $attemptId)->where('owner', $owner)
                ->where('status', 'pending')->exists() === false) {
            throw new InvalidArgumentException('Invalid event capture boundary.');
        }
        DB::table('durable_outbox')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'attempt_id' => $attemptId, 'owner' => $owner,
            'event' => $event, 'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }
}
