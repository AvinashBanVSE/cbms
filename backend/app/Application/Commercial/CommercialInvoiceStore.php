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

/** Persists independent commercial invoice records and their bounded lifecycle. */
final readonly class CommercialInvoiceStore
{
    public function __construct(private AuthorityChangeGuard $authority) {}

    public function createDraft(
        CommercialInvoiceDefinition $definition,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->requireReason($reason);

        return DB::transaction(function () use ($definition, $actor, $reason): CanonicalIdentifier {
            SecurityChangeFence::acquire();
            $this->assertAccountContext($definition->commercialAccountReference, $definition->contextReference);
            $this->lock('commercial-invoice:'.$definition->commercialAccountReference.':'.$definition->canonicalSnapshot());
            $id = CanonicalIdentifier::generate();
            $snapshot = $definition->canonicalSnapshot();
            $after = ['invoice_id' => $id->value, 'state' => CommercialInvoiceState::Draft->value,
                'total_minor' => $definition->totalMinor(), 'snapshot' => $snapshot];
            $this->authority->verify('commercial_invoices.create', $actor, [], $after, $reason);
            DB::table('commercial_invoices')->insert([
                'id' => $id->value, 'context_reference' => $definition->contextReference,
                'commercial_account_reference' => $definition->commercialAccountReference,
                'currency' => $definition->currency, 'due_at' => $definition->dueAt,
                'total_minor' => $definition->totalMinor(), 'state' => CommercialInvoiceState::Draft->value,
                'revision' => 1, 'snapshot' => $snapshot, 'actor_reference' => $actor->value,
                'reason' => $reason, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($definition->lines as $line) {
                DB::table('commercial_invoice_lines')->insert([
                    'id' => CanonicalIdentifier::generate()->value, 'invoice_id' => $id->value,
                    'line_reference' => $line['line_reference'], 'source_reference' => $line['source_reference'],
                    'product_reference' => $line['product_reference'], 'product_version' => $line['product_version'],
                    'price_reference' => $line['price_reference'], 'quantity' => $line['quantity'],
                    'amount_minor' => $line['amount_minor'], 'snapshot' => json_encode($line, JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ]);
            }
            $this->history($id->value, 1, CommercialInvoiceState::Draft, $actor, $reason, $snapshot);

            return $id;
        }, 3);
    }

    public function issue(CanonicalIdentifier $invoice, int $expectedRevision, CanonicalIdentifier $actor, string $reason): int
    {
        return $this->transition($invoice, $expectedRevision, CommercialInvoiceState::Open, $actor, $reason);
    }

    public function markPastDue(CanonicalIdentifier $invoice, int $expectedRevision,
        CanonicalIdentifier $actor, string $reason): int
    {
        return DB::transaction(function () use ($invoice, $expectedRevision, $actor, $reason): int {
            $row = $this->lockInvoice($invoice, $expectedRevision);
            $state = CommercialInvoiceState::from($this->stringValue($this->rowValue($row, 'state'),
                'Commercial invoice state'));
            if ($state !== CommercialInvoiceState::Open
                || CarbonImmutable::now()->lt(CarbonImmutable::parse($this->stringValue($this->rowValue($row,
                    'due_at'), 'Commercial invoice due time')))) {
                throw new InvalidArgumentException('Commercial invoice is not past due.');
            }

            return $this->applyTransition($row, $expectedRevision, $state, CommercialInvoiceState::PastDue,
                $actor, $reason);
        }, 3);
    }

    public function void(CanonicalIdentifier $invoice, int $expectedRevision,
        CommercialInvoiceGovernanceEvidence $evidence, CanonicalIdentifier $actor, string $reason): int
    {
        return $this->governedTransition($invoice, $expectedRevision, CommercialInvoiceState::Void,
            $evidence, $actor, $reason, [CommercialInvoiceState::Draft, CommercialInvoiceState::Open,
                CommercialInvoiceState::PastDue]);
    }

    public function markUncollectible(CanonicalIdentifier $invoice, int $expectedRevision,
        CommercialInvoiceGovernanceEvidence $evidence, CanonicalIdentifier $actor, string $reason): int
    {
        return $this->governedTransition($invoice, $expectedRevision, CommercialInvoiceState::Uncollectible,
            $evidence, $actor, $reason, [CommercialInvoiceState::Open, CommercialInvoiceState::PartiallyPaid,
                CommercialInvoiceState::PastDue]);
    }

    public function reopenUncollectible(CanonicalIdentifier $invoice, int $expectedRevision,
        CommercialInvoiceGovernanceEvidence $evidence, CanonicalIdentifier $actor, string $reason): int
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($invoice, $expectedRevision, $evidence, $actor, $reason): int {
            $row = $this->lockInvoice($invoice, $expectedRevision);
            if ($this->stringValue($this->rowValue($row, 'state'), 'Commercial invoice state')
                !== CommercialInvoiceState::Uncollectible->value) {
                throw new InvalidArgumentException('Commercial invoice is not eligible for recovery.');
            }
            $allocated = $this->integerValue(DB::table('commercial_payment_allocations')
                ->where('invoice_id', $invoice->value)->sum('amount_minor'));
            $total = $this->integerValue($this->rowValue($row, 'total_minor'));
            if ($allocated >= $total) {
                throw new InvalidArgumentException('Commercial invoice recovery cannot bypass paid state.');
            }
            $dueAt = $this->stringValue($this->rowValue($row, 'due_at'), 'Commercial invoice due time');
            $target = CarbonImmutable::now()->gte(CarbonImmutable::parse($dueAt))
                ? CommercialInvoiceState::PastDue
                : ($allocated > 0 ? CommercialInvoiceState::PartiallyPaid : CommercialInvoiceState::Open);

            return $this->applyGovernedTransition($row, $expectedRevision, $target, $evidence, $actor, $reason);
        }, 3);
    }

    /** @return array<string,mixed> */
    public function snapshot(CanonicalIdentifier $invoice): array
    {
        $row = DB::table('commercial_invoices')->where('id', $invoice->value)->first();
        if ($row === null) {
            throw new InvalidArgumentException('Commercial invoice is unavailable.');
        }

        return ['invoice_id' => $this->stringValue($this->rowValue($row, 'id'), 'Commercial invoice identity'),
            'context_reference' => $this->stringValue($this->rowValue($row, 'context_reference'),
                'Commercial invoice context'), 'commercial_account_reference' => $this->stringValue(
                    $this->rowValue($row, 'commercial_account_reference'), 'Commercial invoice account'),
            'currency' => $this->stringValue($this->rowValue($row, 'currency'), 'Commercial invoice currency'),
            'total_minor' => $this->integerValue($this->rowValue($row, 'total_minor')),
            'state' => $this->stringValue($this->rowValue($row, 'state'), 'Commercial invoice state'),
            'revision' => $this->integerValue($this->rowValue($row, 'revision'))];
    }

    private function transition(CanonicalIdentifier $invoice, int $expectedRevision, CommercialInvoiceState $target,
        CanonicalIdentifier $actor, string $reason): int
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($invoice, $expectedRevision, $target, $actor, $reason): int {
            $row = $this->lockInvoice($invoice, $expectedRevision);
            $from = CommercialInvoiceState::from($this->stringValue($this->rowValue($row, 'state'),
                'Commercial invoice state'));
            if ($from !== CommercialInvoiceState::Draft || $target !== CommercialInvoiceState::Open) {
                throw new InvalidArgumentException('Commercial invoice transition is unavailable.');
            }

            return $this->applyTransition($row, $expectedRevision, $from, $target, $actor, $reason);
        }, 3);
    }

    /** @param list<CommercialInvoiceState> $allowedFrom */
    private function governedTransition(CanonicalIdentifier $invoice, int $expectedRevision,
        CommercialInvoiceState $target, CommercialInvoiceGovernanceEvidence $evidence,
        CanonicalIdentifier $actor, string $reason, array $allowedFrom): int
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($invoice, $expectedRevision, $target, $evidence, $actor, $reason,
            $allowedFrom): int {
            $row = $this->lockInvoice($invoice, $expectedRevision);
            $from = CommercialInvoiceState::from($this->stringValue($this->rowValue($row, 'state'),
                'Commercial invoice state'));
            if (! in_array($from, $allowedFrom, true)) {
                throw new InvalidArgumentException('Commercial invoice transition is unavailable.');
            }

            return $this->applyGovernedTransition($row, $expectedRevision, $target, $evidence, $actor, $reason);
        }, 3);
    }

    private function applyGovernedTransition(object $row, int $expectedRevision, CommercialInvoiceState $target,
        CommercialInvoiceGovernanceEvidence $evidence, CanonicalIdentifier $actor, string $reason): int
    {
        SecurityChangeFence::acquire();
        $id = $this->stringValue($this->rowValue($row, 'id'), 'Commercial invoice identity');
        $from = CommercialInvoiceState::from($this->stringValue($this->rowValue($row, 'state'),
            'Commercial invoice state'));
        $next = $expectedRevision + 1;
        $after = ['invoice_id' => $id, 'from_state' => $from->value, 'to_state' => $target->value,
            'evidence_reference' => $evidence->reference, 'revision' => $next];
        $this->authority->verify('commercial_invoices.governed_transition', $actor,
            ['invoice_id' => $id, 'state' => $from->value, 'revision' => $expectedRevision], $after, $reason);
        DB::table('commercial_invoices')->where('id', $id)->update([
            'state' => $target->value, 'revision' => $next, 'actor_reference' => $actor->value,
            'reason' => $reason, 'updated_at' => now(),
        ]);
        $this->history($id, $next, $target, $actor, $reason, $after);

        return $next;
    }

    private function applyTransition(object $row, int $expectedRevision, CommercialInvoiceState $from,
        CommercialInvoiceState $target, CanonicalIdentifier $actor, string $reason): int
    {
        SecurityChangeFence::acquire();
        $id = $this->stringValue($this->rowValue($row, 'id'), 'Commercial invoice identity');
        $next = $expectedRevision + 1;
        $after = ['invoice_id' => $id, 'from_state' => $from->value, 'to_state' => $target->value, 'revision' => $next];
        $this->authority->verify('commercial_invoices.transition', $actor,
            ['invoice_id' => $id, 'state' => $from->value, 'revision' => $expectedRevision], $after, $reason);
        DB::table('commercial_invoices')->where('id', $id)->update([
            'state' => $target->value, 'revision' => $next, 'actor_reference' => $actor->value,
            'reason' => $reason, 'updated_at' => now(),
        ]);
        $this->history($id, $next, $target, $actor, $reason, $after);

        return $next;
    }

    private function lockInvoice(CanonicalIdentifier $invoice, int $expectedRevision): object
    {
        SecurityChangeFence::acquire();
        $row = DB::table('commercial_invoices')->where('id', $invoice->value)->lockForUpdate()->first();
        if ($row === null || $this->integerValue($this->rowValue($row, 'revision')) !== $expectedRevision) {
            throw new InvalidArgumentException('Commercial invoice is unavailable for transition.');
        }

        return $row;
    }

    private function assertAccountContext(string $accountReference, string $contextReference): void
    {
        $row = DB::table('commercial_accounts')->where('stable_reference', $accountReference)->first();
        if ($row === null || $this->stringValue($this->rowValue($row, 'provider_context_reference'),
            'Commercial account provider context') !== $contextReference) {
            throw new InvalidArgumentException('Commercial invoice account context is unavailable.');
        }
    }

    private function history(string $invoiceId, int $revision, CommercialInvoiceState $state,
        CanonicalIdentifier $actor, string $reason, mixed $snapshot): void
    {
        try {
            $encoded = is_string($snapshot) ? $snapshot
                : json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial invoice history is unavailable.', previous: $exception);
        }
        DB::table('commercial_invoice_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'invoice_id' => $invoiceId, 'revision' => $revision,
            'state' => $state->value, 'actor_reference' => $actor->value, 'reason' => $reason,
            'snapshot' => $encoded, 'recorded_at' => now(),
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
            throw new InvalidArgumentException('Commercial invoice reason is unavailable.');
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
