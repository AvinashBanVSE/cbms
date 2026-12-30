<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists an evidence-bound refund execution without contacting a live provider. */
final readonly class CommercialRefundExecutionStore
{
    public function __construct(private AuthorityChangeGuard $authority) {}

    public function initiate(
        CommercialRefundExecutionDefinition $definition,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->requireReason($reason);

        return DB::transaction(function () use ($definition, $actor, $reason): CanonicalIdentifier {
            SecurityChangeFence::acquire();
            $payment = DB::table('commercial_payment_attempts')->where('id', $definition->paymentAttempt->value)
                ->lockForUpdate()->first();
            if ($payment === null
                || $this->stringValue($this->rowValue($payment, 'context_reference'), 'Commercial refund context')
                    !== $definition->contextReference
                || $this->stringValue($this->rowValue($payment, 'state'), 'Commercial refund payment state')
                    !== CommercialPaymentAttemptState::Successful->value
                || $this->stringValue($this->rowValue($payment, 'currency'), 'Commercial refund currency')
                    !== $definition->currency) {
                throw new InvalidArgumentException('Commercial refund payment is unavailable.');
            }
            $this->lock('commercial-refund:'.$definition->contextReference.':'.$definition->idempotencyKey);
            $existing = DB::table('commercial_refund_executions')
                ->where('context_reference', $definition->contextReference)
                ->where('idempotency_key', $definition->idempotencyKey)->first();
            if ($existing !== null) {
                if ($this->stringValue($this->rowValue($existing, 'payment_attempt_id'), 'Commercial refund payment')
                        !== $definition->paymentAttempt->value
                    || $this->integerValue($this->rowValue($existing, 'amount_minor')) !== $definition->amountMinor
                    || $this->stringValue($this->rowValue($existing, 'currency'), 'Commercial refund currency')
                        !== $definition->currency) {
                    throw new InvalidArgumentException('Commercial refund idempotency key conflicts.');
                }

                return CanonicalIdentifier::fromString($this->stringValue($this->rowValue($existing, 'id'),
                    'Commercial refund execution identity'));
            }
            $reserved = $this->integerValue(DB::table('commercial_refund_executions')
                ->where('payment_attempt_id', $definition->paymentAttempt->value)
                ->whereIn('state', [CommercialRefundExecutionState::Pending->value,
                    CommercialRefundExecutionState::Processing->value, CommercialRefundExecutionState::Successful->value])
                ->sum('amount_minor'));
            $paymentAmount = $this->integerValue($this->rowValue($payment, 'amount_minor'));
            if ($definition->amountMinor > $paymentAmount
                || $definition->amountMinor > PHP_INT_MAX - $reserved
                || $reserved + $definition->amountMinor > $paymentAmount) {
                throw new InvalidArgumentException('Commercial refund amount exceeds the refundable balance.');
            }

            $id = CanonicalIdentifier::generate();
            $snapshot = ['refund_id' => $id->value, 'payment_attempt_id' => $definition->paymentAttempt->value,
                'context_reference' => $definition->contextReference, 'amount_minor' => $definition->amountMinor,
                'currency' => $definition->currency, 'idempotency_key' => $definition->idempotencyKey,
                'state' => CommercialRefundExecutionState::Pending->value];
            $this->authority->verify('commercial_refund_executions.initiate', $actor, [], $snapshot, $reason);
            DB::table('commercial_refund_executions')->insert([
                'id' => $id->value, 'context_reference' => $definition->contextReference,
                'payment_attempt_id' => $definition->paymentAttempt->value, 'amount_minor' => $definition->amountMinor,
                'currency' => $definition->currency, 'idempotency_key' => $definition->idempotencyKey,
                'state' => CommercialRefundExecutionState::Pending->value, 'revision' => 1,
                'snapshot' => $this->encode($snapshot), 'actor_reference' => $actor->value, 'reason' => $reason,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->history($id->value, 1, CommercialRefundExecutionState::Pending, $actor, $reason, $snapshot);

            return $id;
        }, 3);
    }

    public function process(CanonicalIdentifier $refund, int $expectedRevision,
        CanonicalIdentifier $actor, string $reason): int
    {
        return $this->transition($refund, $expectedRevision, CommercialRefundExecutionState::Processing, $actor, $reason);
    }

    public function cancel(CanonicalIdentifier $refund, int $expectedRevision,
        CanonicalIdentifier $actor, string $reason): int
    {
        return $this->transition($refund, $expectedRevision, CommercialRefundExecutionState::Cancelled, $actor, $reason);
    }

    public function recordOutcome(CanonicalIdentifier $refund, int $expectedRevision,
        CommercialRefundExecutionOutcomeEvidence $evidence, CanonicalIdentifier $actor, string $reason): int
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($refund, $expectedRevision, $evidence, $actor, $reason): int {
            SecurityChangeFence::acquire();
            $row = $this->lockRefund($refund, $expectedRevision);
            $state = CommercialRefundExecutionState::from($this->stringValue($this->rowValue($row, 'state'),
                'Commercial refund state'));
            if (! in_array($state, [CommercialRefundExecutionState::Pending, CommercialRefundExecutionState::Processing], true)
                || $this->integerValue($this->rowValue($row, 'amount_minor')) !== $evidence->amountMinor
                || $this->stringValue($this->rowValue($row, 'currency'), 'Commercial refund currency')
                    !== $evidence->currency) {
                throw new InvalidArgumentException('Commercial refund outcome is unavailable.');
            }
            $next = $expectedRevision + 1;
            $id = $this->stringValue($this->rowValue($row, 'id'), 'Commercial refund execution identity');
            $outcomeSnapshot = ['refund_id' => $id, 'provider_reference' => $evidence->providerReference,
                'evidence_reference' => $evidence->evidenceReference, 'outcome' => $evidence->outcome->value,
                'revision' => $next];
            $this->authority->verify('commercial_refund_executions.outcome', $actor,
                ['refund_id' => $id, 'state' => $state->value, 'revision' => $expectedRevision],
                $outcomeSnapshot, $reason);
            DB::table('commercial_refund_executions')->where('id', $id)->update([
                'state' => $evidence->outcome->value, 'revision' => $next,
                'outcome_provider_reference' => $evidence->providerReference,
                'outcome_evidence_reference' => $evidence->evidenceReference,
                'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
            ]);
            $this->history($id, $next, $evidence->outcome, $actor, $reason, $outcomeSnapshot);
            if ($evidence->outcome === CommercialRefundExecutionState::Successful) {
                $this->completePaymentIfFullyRefunded($row, $actor, $reason);
            }

            return $next;
        }, 3);
    }

    private function completePaymentIfFullyRefunded(object $refund, CanonicalIdentifier $actor, string $reason): void
    {
        $paymentId = $this->stringValue($this->rowValue($refund, 'payment_attempt_id'),
            'Commercial refund payment identity');
        $payment = DB::table('commercial_payment_attempts')->where('id', $paymentId)->lockForUpdate()->first();
        if ($payment === null || $this->stringValue($this->rowValue($payment, 'state'), 'Commercial payment state')
            !== CommercialPaymentAttemptState::Successful->value) {
            throw new InvalidArgumentException('Commercial refund payment is unavailable for completion.');
        }
        $refunded = $this->integerValue(DB::table('commercial_refund_executions')
            ->where('payment_attempt_id', $paymentId)->where('state', CommercialRefundExecutionState::Successful->value)
            ->sum('amount_minor'));
        if ($refunded !== $this->integerValue($this->rowValue($payment, 'amount_minor'))) {
            return;
        }
        $currentRevision = $this->integerValue($this->rowValue($payment, 'revision'));
        $next = $currentRevision + 1;
        $snapshot = ['attempt_id' => $paymentId, 'from_state' => CommercialPaymentAttemptState::Successful->value,
            'to_state' => CommercialPaymentAttemptState::ReversedRefunded->value, 'revision' => $next];
        SecurityChangeFence::acquire();
        $this->authority->verify('commercial_payment_attempts.refund', $actor,
            ['attempt_id' => $paymentId, 'state' => CommercialPaymentAttemptState::Successful->value,
                'revision' => $currentRevision], $snapshot, $reason);
        DB::table('commercial_payment_attempts')->where('id', $paymentId)->update([
            'state' => CommercialPaymentAttemptState::ReversedRefunded->value, 'revision' => $next,
            'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
        ]);
        DB::table('commercial_payment_attempt_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'attempt_id' => $paymentId, 'revision' => $next,
            'state' => CommercialPaymentAttemptState::ReversedRefunded->value, 'actor_reference' => $actor->value,
            'reason' => $reason, 'snapshot' => $this->encode($snapshot), 'recorded_at' => now(),
        ]);
    }

    private function transition(CanonicalIdentifier $refund, int $expectedRevision,
        CommercialRefundExecutionState $target, CanonicalIdentifier $actor, string $reason): int
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($refund, $expectedRevision, $target, $actor, $reason): int {
            SecurityChangeFence::acquire();
            $row = $this->lockRefund($refund, $expectedRevision);
            $from = CommercialRefundExecutionState::from($this->stringValue($this->rowValue($row, 'state'),
                'Commercial refund state'));
            if (($from !== CommercialRefundExecutionState::Pending)
                || ! in_array($target, [CommercialRefundExecutionState::Processing, CommercialRefundExecutionState::Cancelled], true)) {
                throw new InvalidArgumentException('Commercial refund transition is unavailable.');
            }
            $next = $expectedRevision + 1;
            $id = $this->stringValue($this->rowValue($row, 'id'), 'Commercial refund execution identity');
            $snapshot = ['refund_id' => $id, 'from_state' => $from->value, 'to_state' => $target->value,
                'revision' => $next];
            $this->authority->verify('commercial_refund_executions.transition', $actor,
                ['refund_id' => $id, 'state' => $from->value, 'revision' => $expectedRevision], $snapshot, $reason);
            DB::table('commercial_refund_executions')->where('id', $id)->update([
                'state' => $target->value, 'revision' => $next, 'actor_reference' => $actor->value,
                'reason' => $reason, 'updated_at' => now(),
            ]);
            $this->history($id, $next, $target, $actor, $reason, $snapshot);

            return $next;
        }, 3);
    }

    private function lockRefund(CanonicalIdentifier $refund, int $expectedRevision): object
    {
        $row = DB::table('commercial_refund_executions')->where('id', $refund->value)->lockForUpdate()->first();
        if ($row === null || $this->integerValue($this->rowValue($row, 'revision')) !== $expectedRevision) {
            throw new InvalidArgumentException('Commercial refund execution is unavailable for transition.');
        }

        return $row;
    }

    /** @param array<string,mixed> $snapshot */
    private function history(string $id, int $revision, CommercialRefundExecutionState $state,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        DB::table('commercial_refund_execution_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'refund_execution_id' => $id, 'revision' => $revision,
            'state' => $state->value, 'actor_reference' => $actor->value, 'reason' => $reason,
            'snapshot' => $this->encode($snapshot), 'recorded_at' => now(),
        ]);
    }

    /** @param array<string,mixed> $value */
    private function encode(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial refund snapshot is unavailable.', previous: $exception);
        }
    }

    private function lock(string $key): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500
            || preg_match('/[\r\n\x00]/', $reason) === 1) {
            throw new InvalidArgumentException('Commercial refund reason is unavailable.');
        }
    }

    private function rowValue(object $row, string $field): mixed
    {
        return get_object_vars($row)[$field] ?? null;
    }

    private function stringValue(mixed $value, string $label): string
    {
        if (! is_string($value) || $value === '') {
            throw new InvalidArgumentException($label.' is unavailable.');
        }

        return $value;
    }

    private function integerValue(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        return 0;
    }
}
