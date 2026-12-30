<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Records an immutable internal reconciliation without changing financial state. */
final readonly class CommercialPaymentReconciliationStore
{
    public function __construct(private AuthorityChangeGuard $authority) {}

    public function reconcileInvoice(
        CommercialPaymentReconciliationDefinition $definition,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->requireReason($reason);

        return DB::transaction(function () use ($definition, $actor, $reason): CanonicalIdentifier {
            SecurityChangeFence::acquire();
            $invoice = DB::table('commercial_invoices')->where('id', $definition->invoice->value)
                ->lockForUpdate()->first();
            if ($invoice === null
                || $this->stringValue($this->rowValue($invoice, 'context_reference'), 'Commercial invoice context')
                    !== $definition->contextReference) {
                throw new InvalidArgumentException('Commercial reconciliation invoice is unavailable.');
            }

            $payments = DB::table('commercial_payment_attempts')->where('invoice_id', $definition->invoice->value)
                ->orderBy('id')->get();
            $allocations = DB::table('commercial_payment_allocations')
                ->where('invoice_id', $definition->invoice->value)->orderBy('id')->get();
            $paymentById = [];
            foreach ($payments as $payment) {
                $paymentId = $this->stringValue($this->rowValue($payment, 'id'), 'Commercial payment identity');
                $paymentById[$paymentId] = $payment;
            }

            $allocatedTotal = 0;
            $allocatedByPayment = [];
            $exceptions = [];
            foreach ($allocations as $allocation) {
                $allocationId = $this->stringValue($this->rowValue($allocation, 'id'),
                    'Commercial allocation identity');
                $paymentId = $this->stringValue($this->rowValue($allocation, 'payment_attempt_id'),
                    'Commercial allocation payment');
                $amount = $this->integerValue($this->rowValue($allocation, 'amount_minor'));
                $allocatedTotal = $this->safeAdd($allocatedTotal, $amount);
                $allocatedByPayment[$paymentId] = $this->safeAdd($allocatedByPayment[$paymentId] ?? 0, $amount);
                $payment = $paymentById[$paymentId] ?? null;
                if ($payment === null) {
                    $exceptions[] = ['kind' => 'allocation_without_payment', 'allocation_id' => $allocationId,
                        'payment_attempt_id' => $paymentId];

                    continue;
                }
                if ($this->stringValue($this->rowValue($payment, 'state'), 'Commercial payment state')
                    !== CommercialPaymentAttemptState::Successful->value) {
                    $exceptions[] = ['kind' => 'allocation_without_successful_payment', 'allocation_id' => $allocationId,
                        'payment_attempt_id' => $paymentId];
                }
                if ($amount > $this->integerValue($this->rowValue($payment, 'amount_minor'))) {
                    $exceptions[] = ['kind' => 'allocation_exceeds_payment', 'allocation_id' => $allocationId,
                        'payment_attempt_id' => $paymentId];
                }
            }

            $successfulTotal = 0;
            $unresolved = [];
            $observations = [];
            foreach ($payments as $payment) {
                $paymentId = $this->stringValue($this->rowValue($payment, 'id'), 'Commercial payment identity');
                $state = $this->stringValue($this->rowValue($payment, 'state'), 'Commercial payment state');
                if ($state === CommercialPaymentAttemptState::Successful->value) {
                    $amount = $this->integerValue($this->rowValue($payment, 'amount_minor'));
                    $successfulTotal = $this->safeAdd($successfulTotal, $amount);
                    $allocated = $allocatedByPayment[$paymentId] ?? 0;
                    if ($allocated < $amount) {
                        $observations[] = ['kind' => 'successful_payment_unallocated', 'payment_attempt_id' => $paymentId,
                            'amount_minor' => $amount - $allocated];
                    }
                } elseif (in_array($state, [CommercialPaymentAttemptState::Initiated->value,
                    CommercialPaymentAttemptState::Processing->value], true)) {
                    $unresolved[] = ['kind' => 'payment_outcome_unresolved', 'payment_attempt_id' => $paymentId,
                        'state' => $state];
                }
            }

            $total = $this->integerValue($this->rowValue($invoice, 'total_minor'));
            if ($allocatedTotal > $total) {
                $exceptions[] = ['kind' => 'invoice_over_allocated', 'allocated_minor' => $allocatedTotal,
                    'invoice_total_minor' => $total];
            }
            $currentState = CommercialInvoiceState::from($this->stringValue($this->rowValue($invoice, 'state'),
                'Commercial invoice state'));
            if (in_array($currentState, [CommercialInvoiceState::Open, CommercialInvoiceState::PartiallyPaid,
                CommercialInvoiceState::Paid, CommercialInvoiceState::PastDue], true) && $allocatedTotal <= $total) {
                $dueAt = $this->stringValue($this->rowValue($invoice, 'due_at'), 'Commercial invoice due time');
                $expectedState = $allocatedTotal >= $total
                    ? CommercialInvoiceState::Paid
                    : (CarbonImmutable::now()->gte(CarbonImmutable::parse($dueAt))
                        ? CommercialInvoiceState::PastDue
                        : ($allocatedTotal > 0 ? CommercialInvoiceState::PartiallyPaid : CommercialInvoiceState::Open));
                if ($currentState !== $expectedState) {
                    $exceptions[] = ['kind' => 'invoice_state_balance_mismatch',
                        'recorded_state' => $currentState->value, 'derived_state' => $expectedState->value];
                }
            }
            $outcome = $exceptions !== [] ? CommercialReconciliationOutcome::Exception
                : ($unresolved !== [] ? CommercialReconciliationOutcome::Uncertain : CommercialReconciliationOutcome::Matched);
            $report = ['invoice_id' => $definition->invoice->value, 'context_reference' => $definition->contextReference,
                'invoice_total_minor' => $total, 'successful_payment_total_minor' => $successfulTotal,
                'allocated_total_minor' => $allocatedTotal, 'recorded_invoice_state' => $currentState->value,
                'outcome' => $outcome->value, 'exceptions' => $exceptions, 'unresolved' => $unresolved,
                'observations' => $observations];
            $sourceFingerprint = hash('sha256', $this->encode([
                'invoice_revision' => $this->integerValue($this->rowValue($invoice, 'revision')),
                'payments' => array_map(fn (object $payment): array => [
                    'id' => $this->rowValue($payment, 'id'), 'revision' => $this->rowValue($payment, 'revision'),
                    'state' => $this->rowValue($payment, 'state'), 'amount_minor' => $this->rowValue($payment, 'amount_minor'),
                ], $payments->all()),
                'allocations' => array_map(fn (object $allocation): array => [
                    'id' => $this->rowValue($allocation, 'id'), 'payment_attempt_id' => $this->rowValue($allocation,
                        'payment_attempt_id'), 'amount_minor' => $this->rowValue($allocation, 'amount_minor'),
                ], $allocations->all()),
            ]));

            $this->lock('commercial-reconciliation:'.$definition->contextReference.':'.$definition->reconciliationReference);
            $existing = DB::table('commercial_payment_reconciliations')
                ->where('context_reference', $definition->contextReference)
                ->where('reconciliation_reference', $definition->reconciliationReference)->first();
            if ($existing !== null) {
                if ($this->stringValue($this->rowValue($existing, 'invoice_id'), 'Commercial reconciliation invoice')
                        !== $definition->invoice->value
                    || $this->stringValue($this->rowValue($existing, 'source_fingerprint'),
                        'Commercial reconciliation source') !== $sourceFingerprint) {
                    throw new InvalidArgumentException('Commercial reconciliation reference conflicts.');
                }

                return CanonicalIdentifier::fromString($this->stringValue($this->rowValue($existing, 'id'),
                    'Commercial reconciliation identity'));
            }
            $id = CanonicalIdentifier::generate();
            $report['reconciliation_id'] = $id->value;
            $this->authority->verify('commercial_payment_reconciliations.create', $actor, [], $report, $reason);
            DB::table('commercial_payment_reconciliations')->insert([
                'id' => $id->value, 'context_reference' => $definition->contextReference,
                'invoice_id' => $definition->invoice->value, 'reconciliation_reference' => $definition->reconciliationReference,
                'outcome' => $outcome->value, 'source_fingerprint' => $sourceFingerprint,
                'report' => $this->encode($report), 'actor_reference' => $actor->value, 'reason' => $reason,
                'created_at' => now(),
            ]);
            DB::table('commercial_payment_reconciliation_history')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'reconciliation_id' => $id->value,
                'outcome' => $outcome->value, 'source_fingerprint' => $sourceFingerprint,
                'report' => $this->encode($report), 'actor_reference' => $actor->value, 'reason' => $reason,
                'recorded_at' => now(),
            ]);

            return $id;
        }, 3);
    }

    /** @return array<string,mixed> */
    public function report(CanonicalIdentifier $reconciliation): array
    {
        $row = DB::table('commercial_payment_reconciliations')->where('id', $reconciliation->value)->first();
        if ($row === null) {
            throw new InvalidArgumentException('Commercial reconciliation is unavailable.');
        }
        $report = $this->rowValue($row, 'report');
        if (! is_string($report)) {
            throw new InvalidArgumentException('Commercial reconciliation report is unavailable.');
        }
        try {
            $decoded = json_decode($report, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial reconciliation report is unavailable.', previous: $exception);
        }

        return $this->associativeReport($decoded);
    }

    /** @return array<string,mixed> */
    private function associativeReport(mixed $value): array
    {
        if (! is_array($value)) {
            throw new InvalidArgumentException('Commercial reconciliation report is unavailable.');
        }

        $report = [];
        foreach ($value as $key => $item) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Commercial reconciliation report is unavailable.');
            }
            $report[$key] = $item;
        }

        return $report;
    }

    /** @param array<string,mixed> $value */
    private function encode(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial reconciliation report is unavailable.', previous: $exception);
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
            throw new InvalidArgumentException('Commercial reconciliation reason is unavailable.');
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

    private function safeAdd(int $left, int $right): int
    {
        if ($right > PHP_INT_MAX - $left) {
            throw new InvalidArgumentException('Commercial reconciliation amount exceeds supported precision.');
        }

        return $left + $right;
    }
}
