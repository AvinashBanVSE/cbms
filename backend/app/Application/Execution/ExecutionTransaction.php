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
     * @param  callable(string): (string|ExecutionOutcome)  $work
     * @param  null|callable(): void  $onCommittedReplay
     */
    public function execute(string $owner, string $operation, string $context, string $key, string $fingerprint, string $actor,
        callable $work, ?string $requestBinding = null, bool $controlledRetry = false, ?callable $onCommittedReplay = null): string
    {
        if ($owner === '' || $operation === '' || $context === '' || $key === '' || $actor === ''
            || preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1
            || ($requestBinding !== null && preg_match('/^[a-f0-9]{64}$/D', $requestBinding) !== 1)) {
            throw new InvalidArgumentException('Invalid operation envelope.');
        }

        return DB::transaction(function () use ($owner, $operation, $context, $key, $fingerprint, $actor, $work, $requestBinding,
            $controlledRetry, $onCommittedReplay): string {
            $identity = hash('sha256', json_encode([$owner, $operation, $context, $key], JSON_THROW_ON_ERROR));
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$identity]);
            /** @var object{id:string, fingerprint:string, request_binding:?string, status:string, outcome_key:?string, retry_count:int}|null $attempt */
            $attempt = DB::table('execution_attempts')->where('owner', $owner)->where('operation', $operation)
                ->where('context_key', $context)->where('request_key', $key)->lockForUpdate()->first();

            if ($attempt !== null && $attempt->status === 'aborted' && $controlledRetry) {
                if ($requestBinding === null || $attempt->fingerprint !== $fingerprint || $attempt->request_binding !== $requestBinding
                    || (int) (is_numeric($attempt->retry_count ?? null) ? $attempt->retry_count : 0) > 0) {
                    throw new InvalidArgumentException('Attempt conflict or uncertain outcome.');
                }
                DB::table('execution_attempts')->where('id', $attempt->id)->update([
                    'status' => 'pending', 'retry_count' => 1, 'completed_at' => null, 'outcome_key' => null,
                ]);
            } elseif ($attempt !== null) {
                $audits = DB::table('mandatory_audit')->where('attempt_id', $attempt->id)->where('owner', $owner)
                    ->where('event', $operation)->where('actor_key', $actor)->where('context_key', $context)->get();
                $audit = $audits->count() === 1 ? $audits->first() : null;
                if ($attempt->fingerprint !== $fingerprint || $attempt->request_binding !== $requestBinding ||
                    $attempt->status !== 'committed' || ! is_string($attempt->outcome_key) ||
                    $audit === null) {
                    throw new InvalidArgumentException('Attempt conflict or uncertain outcome.');
                }
                if ($onCommittedReplay !== null) {
                    $onCommittedReplay();
                }

                return $attempt->outcome_key;
            }

            $id = $attempt === null ? CanonicalIdentifier::generate()->value : $attempt->id;
            if ($attempt === null) {
                DB::table('execution_attempts')->insert([
                    'id' => $id, 'owner' => $owner, 'operation' => $operation, 'context_key' => $context,
                    'request_key' => $key, 'fingerprint' => $fingerprint, 'request_binding' => $requestBinding,
                    'status' => 'pending', 'retry_count' => 0, 'created_at' => now(),
                ]);
            }
            /** @var string|ExecutionOutcome $result */
            $result = $work($id);
            $outcome = $result instanceof ExecutionOutcome ? $result->key : $result;
            $facts = $result instanceof ExecutionOutcome ? $result->auditFacts : (object) [];
            if ($outcome === '') {
                throw new InvalidArgumentException('Missing committed outcome.');
            }

            DB::table('mandatory_audit')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'attempt_id' => $id, 'owner' => $owner,
                'event' => $operation, 'actor_key' => $actor, 'context_key' => $context,
                'facts' => json_encode((object) $facts, JSON_THROW_ON_ERROR), 'occurred_at' => now(),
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
     * @param  array<string, mixed>  $payload
     */
    public function recordEvent(string $attemptId, string $event, string $owner, array $payload): void
    {
        $this->events->assertPayload($event, $payload);
        if ($this->events->owner($event) !== $owner || DB::transactionLevel() < 1
            || DB::table('execution_attempts')->where('id', $attemptId)->where('owner', $owner)
                ->where('status', 'pending')->exists() === false) {
            throw new InvalidArgumentException('Invalid event capture boundary.');
        }
        DB::table('durable_outbox')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'attempt_id' => $attemptId, 'owner' => $owner,
            'event' => $event, 'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'created_at' => DB::raw('clock_timestamp()'),
        ]);
    }
}
