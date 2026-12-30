<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists provider-neutral payment attempts and verified outcome evidence. */
final readonly class CommercialPaymentAttemptStore
{
    public function __construct(private AuthorityChangeGuard $authority) {}

    public function initiate(
        CommercialPaymentAttemptDefinition $definition,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->requireReason($reason);

        return DB::transaction(function () use ($definition, $actor, $reason): CanonicalIdentifier {
            SecurityChangeFence::acquire();
            $invoice = DB::table('commercial_invoices')->where('id', $definition->invoice->value)->first();
            if ($invoice === null
                || $this->stringValue($this->rowValue($invoice, 'context_reference'), 'Commercial invoice context')
                    !== $definition->contextReference
                || ! in_array($this->stringValue($this->rowValue($invoice, 'state'), 'Commercial invoice state'),
                    [CommercialInvoiceState::Open->value, CommercialInvoiceState::PastDue->value,
                        CommercialInvoiceState::PartiallyPaid->value], true)
                || $this->integerValue($this->rowValue($invoice, 'total_minor')) < $definition->amountMinor) {
                throw new InvalidArgumentException('Commercial payment invoice is unavailable.');
            }
            $this->lock('commercial-payment:'.$definition->contextReference.':'.$definition->idempotencyKey);
            $existing = DB::table('commercial_payment_attempts')
                ->where('context_reference', $definition->contextReference)
                ->where('idempotency_key', $definition->idempotencyKey)->first();
            if ($existing !== null) {
                if ($this->stringValue($this->rowValue($existing, 'invoice_id'), 'Commercial payment invoice')
                        !== $definition->invoice->value
                    || $this->stringValue($this->rowValue($existing, 'method_reference'), 'Commercial payment method')
                        !== $definition->methodReference
                    || $this->integerValue($this->rowValue($existing, 'amount_minor')) !== $definition->amountMinor) {
                    throw new InvalidArgumentException('Commercial payment idempotency key conflicts.');
                }

                return CanonicalIdentifier::fromString($this->stringValue($this->rowValue($existing, 'id'),
                    'Commercial payment attempt identity'));
            }
            $id = CanonicalIdentifier::generate();
            $snapshot = $this->encode([
                'context_reference' => $definition->contextReference, 'invoice_id' => $definition->invoice->value,
                'method_reference' => $definition->methodReference, 'amount_minor' => $definition->amountMinor,
                'currency' => $definition->currency, 'idempotency_key' => $definition->idempotencyKey,
            ]);
            $this->authority->verify('commercial_payment_attempts.initiate', $actor, [], [
                'attempt_id' => $id->value, 'state' => CommercialPaymentAttemptState::Initiated->value,
                'snapshot' => $snapshot,
            ], $reason);
            DB::table('commercial_payment_attempts')->insert([
                'id' => $id->value, 'context_reference' => $definition->contextReference,
                'invoice_id' => $definition->invoice->value, 'method_reference' => $definition->methodReference,
                'amount_minor' => $definition->amountMinor, 'currency' => $definition->currency,
                'idempotency_key' => $definition->idempotencyKey,
                'state' => CommercialPaymentAttemptState::Initiated->value, 'revision' => 1,
                'snapshot' => $snapshot, 'actor_reference' => $actor->value, 'reason' => $reason,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->history($id->value, 1, CommercialPaymentAttemptState::Initiated, $actor, $reason, $snapshot);

            return $id;
        }, 3);
    }

    public function markProcessing(CanonicalIdentifier $attempt, int $expectedRevision,
        CanonicalIdentifier $actor, string $reason): int
    {
        return $this->transition($attempt, $expectedRevision, CommercialPaymentAttemptState::Processing, $actor, $reason);
    }

    public function recordOutcome(CanonicalIdentifier $attempt, int $expectedRevision,
        CommercialPaymentOutcomeEvidence $evidence, CanonicalIdentifier $actor, string $reason): int
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($attempt, $expectedRevision, $evidence, $actor, $reason): int {
            $row = $this->lockAttempt($attempt, $expectedRevision);
            $state = CommercialPaymentAttemptState::from($this->stringValue($this->rowValue($row, 'state'),
                'Commercial payment state'));
            if (! in_array($state, [CommercialPaymentAttemptState::Initiated, CommercialPaymentAttemptState::Processing], true)
                || $this->integerValue($this->rowValue($row, 'amount_minor')) !== $evidence->amountMinor
                || $this->stringValue($this->rowValue($row, 'currency'), 'Commercial payment currency')
                    !== $evidence->currency) {
                throw new InvalidArgumentException('Commercial payment outcome is unavailable.');
            }
            $next = $expectedRevision + 1;
            $id = $this->stringValue($this->rowValue($row, 'id'), 'Commercial payment attempt identity');
            $outcomeSnapshot = ['attempt_id' => $id, 'provider_reference' => $evidence->providerReference,
                'evidence_reference' => $evidence->evidenceReference, 'outcome' => $evidence->outcome->value,
                'revision' => $next];
            SecurityChangeFence::acquire();
            $this->authority->verify('commercial_payment_attempts.outcome', $actor,
                ['attempt_id' => $id, 'state' => $state->value, 'revision' => $expectedRevision],
                $outcomeSnapshot, $reason);
            DB::table('commercial_payment_attempts')->where('id', $id)->update([
                'state' => $evidence->outcome->value, 'revision' => $next,
                'outcome_provider_reference' => $evidence->providerReference,
                'outcome_evidence_reference' => $evidence->evidenceReference,
                'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
            ]);
            $this->history($id, $next, $evidence->outcome, $actor, $reason, $outcomeSnapshot);

            return $next;
        }, 3);
    }

    /** @return array<string,mixed> */
    public function snapshot(CanonicalIdentifier $attempt): array
    {
        $row = DB::table('commercial_payment_attempts')->where('id', $attempt->value)->first();
        if ($row === null) {
            throw new InvalidArgumentException('Commercial payment attempt is unavailable.');
        }

        return ['attempt_id' => $this->stringValue($this->rowValue($row, 'id'), 'Commercial payment attempt identity'),
            'invoice_id' => $this->stringValue($this->rowValue($row, 'invoice_id'), 'Commercial payment invoice'),
            'state' => $this->stringValue($this->rowValue($row, 'state'), 'Commercial payment state'),
            'amount_minor' => $this->integerValue($this->rowValue($row, 'amount_minor')),
            'revision' => $this->integerValue($this->rowValue($row, 'revision'))];
    }

    private function transition(CanonicalIdentifier $attempt, int $expectedRevision,
        CommercialPaymentAttemptState $target, CanonicalIdentifier $actor, string $reason): int
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($attempt, $expectedRevision, $target, $actor, $reason): int {
            $row = $this->lockAttempt($attempt, $expectedRevision);
            $from = CommercialPaymentAttemptState::from($this->stringValue($this->rowValue($row, 'state'),
                'Commercial payment state'));
            if ($from !== CommercialPaymentAttemptState::Initiated || $target !== CommercialPaymentAttemptState::Processing) {
                throw new InvalidArgumentException('Commercial payment transition is unavailable.');
            }
            $next = $expectedRevision + 1;
            $id = $this->stringValue($this->rowValue($row, 'id'), 'Commercial payment attempt identity');
            SecurityChangeFence::acquire();
            $this->authority->verify('commercial_payment_attempts.processing', $actor,
                ['attempt_id' => $id, 'state' => $from->value, 'revision' => $expectedRevision],
                ['attempt_id' => $id, 'state' => $target->value, 'revision' => $next], $reason);
            DB::table('commercial_payment_attempts')->where('id', $id)->update([
                'state' => $target->value, 'revision' => $next, 'actor_reference' => $actor->value,
                'reason' => $reason, 'updated_at' => now(),
            ]);
            $this->history($id, $next, $target, $actor, $reason, ['attempt_id' => $id, 'state' => $target->value]);

            return $next;
        }, 3);
    }

    private function lockAttempt(CanonicalIdentifier $attempt, int $expectedRevision): object
    {
        SecurityChangeFence::acquire();
        $row = DB::table('commercial_payment_attempts')->where('id', $attempt->value)->lockForUpdate()->first();
        if ($row === null || $this->integerValue($this->rowValue($row, 'revision')) !== $expectedRevision) {
            throw new InvalidArgumentException('Commercial payment attempt is unavailable for transition.');
        }

        return $row;
    }

    private function history(string $id, int $revision, CommercialPaymentAttemptState $state,
        CanonicalIdentifier $actor, string $reason, mixed $snapshot): void
    {
        DB::table('commercial_payment_attempt_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'attempt_id' => $id, 'revision' => $revision,
            'state' => $state->value, 'actor_reference' => $actor->value, 'reason' => $reason,
            'snapshot' => is_string($snapshot) ? $snapshot : (is_array($snapshot)
                ? $this->encode($snapshot) : throw new InvalidArgumentException('Commercial payment snapshot is unavailable.')),
            'recorded_at' => now(),
        ]);
    }

    /** @param array<array-key,mixed> $value */
    private function encode(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial payment snapshot is unavailable.', previous: $exception);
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
            throw new InvalidArgumentException('Commercial payment reason is unavailable.');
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
