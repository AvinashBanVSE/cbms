<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists a distinct chargeback lifecycle and never contacts a live provider. */
final readonly class CommercialChargebackExecutionStore
{
    public function __construct(private AuthorityChangeGuard $authority) {}

    public function initiate(
        CommercialChargebackExecutionDefinition $definition,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->requireReason($reason);

        return DB::transaction(function () use ($definition, $actor, $reason): CanonicalIdentifier {
            SecurityChangeFence::acquire();
            $payment = DB::table('commercial_payment_attempts')->where('id', $definition->paymentAttempt->value)
                ->lockForUpdate()->first();
            if ($payment === null
                || $this->stringValue($this->rowValue($payment, 'context_reference'), 'Commercial chargeback context')
                    !== $definition->contextReference
                || $this->stringValue($this->rowValue($payment, 'state'), 'Commercial chargeback payment state')
                    !== CommercialPaymentAttemptState::Successful->value
                || $this->stringValue($this->rowValue($payment, 'currency'), 'Commercial chargeback currency')
                    !== $definition->currency) {
                throw new InvalidArgumentException('Commercial chargeback payment is unavailable.');
            }
            $this->lock('commercial-chargeback:'.$definition->contextReference.':'.$definition->idempotencyKey);
            $existing = DB::table('commercial_chargeback_executions')
                ->where('context_reference', $definition->contextReference)
                ->where('idempotency_key', $definition->idempotencyKey)->first();
            if ($existing !== null) {
                if ($this->stringValue($this->rowValue($existing, 'payment_attempt_id'), 'Commercial chargeback payment')
                        !== $definition->paymentAttempt->value
                    || $this->integerValue($this->rowValue($existing, 'amount_minor')) !== $definition->amountMinor
                    || $this->stringValue($this->rowValue($existing, 'currency'), 'Commercial chargeback currency')
                        !== $definition->currency) {
                    throw new InvalidArgumentException('Commercial chargeback idempotency key conflicts.');
                }

                return CanonicalIdentifier::fromString($this->stringValue($this->rowValue($existing, 'id'),
                    'Commercial chargeback execution identity'));
            }
            $reserved = $this->reservedAmount($definition->paymentAttempt);
            $paymentAmount = $this->integerValue($this->rowValue($payment, 'amount_minor'));
            if ($definition->amountMinor > $paymentAmount
                || $definition->amountMinor > PHP_INT_MAX - $reserved
                || $reserved + $definition->amountMinor > $paymentAmount) {
                throw new InvalidArgumentException('Commercial chargeback amount exceeds the available balance.');
            }

            $id = CanonicalIdentifier::generate();
            $snapshot = ['chargeback_id' => $id->value, 'payment_attempt_id' => $definition->paymentAttempt->value,
                'context_reference' => $definition->contextReference, 'amount_minor' => $definition->amountMinor,
                'currency' => $definition->currency, 'idempotency_key' => $definition->idempotencyKey,
                'state' => CommercialChargebackExecutionState::Pending->value];
            $this->authority->verify('commercial_chargeback_executions.initiate', $actor, [], $snapshot, $reason);
            DB::table('commercial_chargeback_executions')->insert([
                'id' => $id->value, 'context_reference' => $definition->contextReference,
                'payment_attempt_id' => $definition->paymentAttempt->value, 'amount_minor' => $definition->amountMinor,
                'currency' => $definition->currency, 'idempotency_key' => $definition->idempotencyKey,
                'state' => CommercialChargebackExecutionState::Pending->value, 'revision' => 1,
                'snapshot' => $this->encode($snapshot), 'actor_reference' => $actor->value, 'reason' => $reason,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->history($id->value, 1, CommercialChargebackExecutionState::Pending, $actor, $reason, $snapshot);

            return $id;
        }, 3);
    }

    public function process(CanonicalIdentifier $chargeback, int $expectedRevision,
        CanonicalIdentifier $actor, string $reason): int
    {
        return $this->transition($chargeback, $expectedRevision, CommercialChargebackExecutionState::Processing,
            $actor, $reason);
    }

    public function cancel(CanonicalIdentifier $chargeback, int $expectedRevision,
        CanonicalIdentifier $actor, string $reason): int
    {
        return $this->transition($chargeback, $expectedRevision, CommercialChargebackExecutionState::Cancelled,
            $actor, $reason);
    }

    public function recordOutcome(CanonicalIdentifier $chargeback, int $expectedRevision,
        CommercialChargebackExecutionOutcomeEvidence $evidence, CanonicalIdentifier $actor, string $reason): int
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($chargeback, $expectedRevision, $evidence, $actor, $reason): int {
            SecurityChangeFence::acquire();
            $row = $this->lockChargeback($chargeback, $expectedRevision);
            $state = CommercialChargebackExecutionState::from($this->stringValue($this->rowValue($row, 'state'),
                'Commercial chargeback state'));
            if (! in_array($state, [CommercialChargebackExecutionState::Pending,
                CommercialChargebackExecutionState::Processing], true)
                || $this->integerValue($this->rowValue($row, 'amount_minor')) !== $evidence->amountMinor
                || $this->stringValue($this->rowValue($row, 'currency'), 'Commercial chargeback currency')
                    !== $evidence->currency) {
                throw new InvalidArgumentException('Commercial chargeback outcome is unavailable.');
            }
            $next = $expectedRevision + 1;
            $id = $this->stringValue($this->rowValue($row, 'id'), 'Commercial chargeback execution identity');
            $snapshot = ['chargeback_id' => $id, 'provider_reference' => $evidence->providerReference,
                'evidence_reference' => $evidence->evidenceReference, 'outcome' => $evidence->outcome->value,
                'revision' => $next];
            $this->authority->verify('commercial_chargeback_executions.outcome', $actor,
                ['chargeback_id' => $id, 'state' => $state->value, 'revision' => $expectedRevision],
                $snapshot, $reason);
            DB::table('commercial_chargeback_executions')->where('id', $id)->update([
                'state' => $evidence->outcome->value, 'revision' => $next,
                'outcome_provider_reference' => $evidence->providerReference,
                'outcome_evidence_reference' => $evidence->evidenceReference,
                'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
            ]);
            $this->history($id, $next, $evidence->outcome, $actor, $reason, $snapshot);

            return $next;
        }, 3);
    }

    /** @return array<string,mixed> */
    public function snapshot(CanonicalIdentifier $chargeback): array
    {
        $row = DB::table('commercial_chargeback_executions')->where('id', $chargeback->value)->first();
        if ($row === null) {
            throw new InvalidArgumentException('Commercial chargeback execution is unavailable.');
        }

        return [
            'chargeback_id' => $this->stringValue($this->rowValue($row, 'id'), 'Commercial chargeback identity'),
            'payment_attempt_id' => $this->stringValue($this->rowValue($row, 'payment_attempt_id'),
                'Commercial chargeback payment'),
            'amount_minor' => $this->integerValue($this->rowValue($row, 'amount_minor')),
            'currency' => $this->stringValue($this->rowValue($row, 'currency'), 'Commercial chargeback currency'),
            'state' => $this->stringValue($this->rowValue($row, 'state'), 'Commercial chargeback state'),
            'revision' => $this->integerValue($this->rowValue($row, 'revision')),
        ];
    }

    private function reservedAmount(CanonicalIdentifier $payment): int
    {
        $states = [CommercialChargebackExecutionState::Pending->value,
            CommercialChargebackExecutionState::Processing->value, CommercialChargebackExecutionState::Successful->value];
        $chargebacks = $this->integerValue(DB::table('commercial_chargeback_executions')
            ->where('payment_attempt_id', $payment->value)->whereIn('state', $states)->sum('amount_minor'));
        $refunds = $this->integerValue(DB::table('commercial_refund_executions')
            ->where('payment_attempt_id', $payment->value)
            ->whereIn('state', [CommercialRefundExecutionState::Pending->value,
                CommercialRefundExecutionState::Processing->value, CommercialRefundExecutionState::Successful->value])
            ->sum('amount_minor'));
        if ($chargebacks > PHP_INT_MAX - $refunds) {
            throw new InvalidArgumentException('Commercial chargeback balance exceeds supported precision.');
        }

        return $chargebacks + $refunds;
    }

    private function transition(CanonicalIdentifier $chargeback, int $expectedRevision,
        CommercialChargebackExecutionState $target, CanonicalIdentifier $actor, string $reason): int
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($chargeback, $expectedRevision, $target, $actor, $reason): int {
            SecurityChangeFence::acquire();
            $row = $this->lockChargeback($chargeback, $expectedRevision);
            $from = CommercialChargebackExecutionState::from($this->stringValue($this->rowValue($row, 'state'),
                'Commercial chargeback state'));
            if ($from !== CommercialChargebackExecutionState::Pending
                || ! in_array($target, [CommercialChargebackExecutionState::Processing,
                    CommercialChargebackExecutionState::Cancelled], true)) {
                throw new InvalidArgumentException('Commercial chargeback transition is unavailable.');
            }
            $next = $expectedRevision + 1;
            $id = $this->stringValue($this->rowValue($row, 'id'), 'Commercial chargeback execution identity');
            $snapshot = ['chargeback_id' => $id, 'from_state' => $from->value, 'to_state' => $target->value,
                'revision' => $next];
            $this->authority->verify('commercial_chargeback_executions.transition', $actor,
                ['chargeback_id' => $id, 'state' => $from->value, 'revision' => $expectedRevision], $snapshot, $reason);
            DB::table('commercial_chargeback_executions')->where('id', $id)->update([
                'state' => $target->value, 'revision' => $next, 'actor_reference' => $actor->value,
                'reason' => $reason, 'updated_at' => now(),
            ]);
            $this->history($id, $next, $target, $actor, $reason, $snapshot);

            return $next;
        }, 3);
    }

    private function lockChargeback(CanonicalIdentifier $chargeback, int $expectedRevision): object
    {
        $row = DB::table('commercial_chargeback_executions')->where('id', $chargeback->value)
            ->lockForUpdate()->first();
        if ($row === null || $this->integerValue($this->rowValue($row, 'revision')) !== $expectedRevision) {
            throw new InvalidArgumentException('Commercial chargeback execution is unavailable for transition.');
        }

        return $row;
    }

    /** @param array<string,mixed> $snapshot */
    private function history(string $id, int $revision, CommercialChargebackExecutionState $state,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        DB::table('commercial_chargeback_execution_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'chargeback_execution_id' => $id,
            'revision' => $revision, 'state' => $state->value, 'actor_reference' => $actor->value,
            'reason' => $reason, 'snapshot' => $this->encode($snapshot), 'recorded_at' => now(),
        ]);
    }

    private function lock(string $key): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500
            || preg_match('/[\r\n\x00]/', $reason) === 1) {
            throw new InvalidArgumentException('Commercial chargeback reason is unavailable.');
        }
    }

    /** @param array<string,mixed> $value */
    private function encode(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial chargeback snapshot is unavailable.', previous: $exception);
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
