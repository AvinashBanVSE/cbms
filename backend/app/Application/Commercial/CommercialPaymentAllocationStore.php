<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Atomically allocates one authoritative successful payment to its invoice. */
final readonly class CommercialPaymentAllocationStore
{
    public function __construct(private AuthorityChangeGuard $authority) {}

    public function allocate(
        CanonicalIdentifier $attempt,
        CanonicalIdentifier $invoice,
        int $amountMinor,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->requireReason($reason);
        if ($amountMinor < 1) {
            throw new InvalidArgumentException('Commercial payment allocation amount is unavailable.');
        }

        return DB::transaction(function () use ($attempt, $invoice, $amountMinor, $actor, $reason): CanonicalIdentifier {
            SecurityChangeFence::acquire();
            $attemptRow = DB::table('commercial_payment_attempts')->where('id', $attempt->value)
                ->lockForUpdate()->first();
            $invoiceRow = DB::table('commercial_invoices')->where('id', $invoice->value)->lockForUpdate()->first();
            if ($attemptRow === null || $invoiceRow === null
                || $this->stringValue($this->rowValue($attemptRow, 'state'), 'Commercial payment state')
                    !== CommercialPaymentAttemptState::Successful->value
                || $this->stringValue($this->rowValue($attemptRow, 'invoice_id'), 'Commercial payment invoice')
                    !== $invoice->value) {
                throw new InvalidArgumentException('Commercial payment allocation is unavailable.');
            }
            if (DB::table('commercial_payment_allocations')->where('payment_attempt_id', $attempt->value)->exists()) {
                throw new InvalidArgumentException('Commercial payment attempt is already allocated.');
            }
            if ($amountMinor > $this->integerValue($this->rowValue($attemptRow, 'amount_minor'))
                || ! in_array($this->stringValue($this->rowValue($invoiceRow, 'state'), 'Commercial invoice state'),
                    [CommercialInvoiceState::Open->value, CommercialInvoiceState::PastDue->value,
                        CommercialInvoiceState::PartiallyPaid->value], true)) {
                throw new InvalidArgumentException('Commercial payment allocation is unavailable.');
            }
            $allocated = $this->integerValue(DB::table('commercial_payment_allocations')
                ->where('invoice_id', $invoice->value)->sum('amount_minor'));
            $total = $this->integerValue($this->rowValue($invoiceRow, 'total_minor'));
            if ($amountMinor > PHP_INT_MAX - $allocated || $allocated + $amountMinor > $total) {
                throw new InvalidArgumentException('Commercial invoice allocation exceeds its payable total.');
            }

            $id = CanonicalIdentifier::generate();
            $nextState = $allocated + $amountMinor === $total
                ? CommercialInvoiceState::Paid : CommercialInvoiceState::PartiallyPaid;
            $snapshot = ['allocation_id' => $id->value, 'payment_attempt_id' => $attempt->value,
                'invoice_id' => $invoice->value, 'amount_minor' => $amountMinor, 'state' => $nextState->value];
            $this->authority->verify('commercial_payment_allocations.create', $actor, [], $snapshot, $reason);
            DB::table('commercial_payment_allocations')->insert([
                'id' => $id->value, 'payment_attempt_id' => $attempt->value, 'invoice_id' => $invoice->value,
                'amount_minor' => $amountMinor, 'actor_reference' => $actor->value, 'reason' => $reason,
                'created_at' => now(),
            ]);
            DB::table('commercial_invoice_allocations_history')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'invoice_id' => $invoice->value,
                'allocation_id' => $id->value, 'state' => $nextState->value, 'actor_reference' => $actor->value,
                'reason' => $reason, 'snapshot' => $this->encode($snapshot), 'recorded_at' => now(),
            ]);
            $revision = $this->integerValue($this->rowValue($invoiceRow, 'revision')) + 1;
            DB::table('commercial_invoices')->where('id', $invoice->value)->update([
                'state' => $nextState->value, 'revision' => $revision, 'actor_reference' => $actor->value,
                'reason' => $reason, 'updated_at' => now(),
            ]);
            DB::table('commercial_invoice_history')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'invoice_id' => $invoice->value,
                'revision' => $revision, 'state' => $nextState->value, 'actor_reference' => $actor->value,
                'reason' => $reason, 'snapshot' => $this->encode($snapshot), 'recorded_at' => now(),
            ]);

            return $id;
        }, 3);
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500
            || preg_match('/[\r\n\x00]/', $reason) === 1) {
            throw new InvalidArgumentException('Commercial payment allocation reason is unavailable.');
        }
    }

    /** @param array<string,mixed> $value */
    private function encode(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial payment allocation snapshot is unavailable.', previous: $exception);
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
