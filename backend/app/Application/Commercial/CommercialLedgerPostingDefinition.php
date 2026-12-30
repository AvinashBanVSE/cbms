<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use InvalidArgumentException;

/**
 * Immutable source-event posting contract. It contains no pricing or tax
 * calculation and cannot be posted unless its debit and credit lines balance.
 */
final readonly class CommercialLedgerPostingDefinition
{
    /** @var list<array{line_reference:string,account_reference:string,side:string,amount_minor:int}> */
    public array $entries;

    /** @param array<array-key,mixed> $entries */
    public function __construct(
        public string $contextReference,
        public string $periodReference,
        public string $sourceEventReference,
        public string $idempotencyKey,
        array $entries,
    ) {
        self::reference($contextReference, 'Commercial ledger context');
        self::reference($periodReference, 'Commercial ledger period');
        self::reference($sourceEventReference, 'Commercial ledger source event');
        self::reference($idempotencyKey, 'Commercial ledger idempotency key');
        if (! array_is_list($entries) || count($entries) < 2) {
            throw new InvalidArgumentException('Commercial ledger entries are unavailable.');
        }
        $normalized = [];
        $lineReferences = [];
        foreach ($entries as $entry) {
            if (! is_array($entry) || array_is_list($entry)
                || array_diff(array_keys($entry), ['line_reference', 'account_reference', 'side', 'amount_minor']) !== []
                || count($entry) !== 4 || ! is_string($entry['line_reference'] ?? null)
                || ! is_string($entry['account_reference'] ?? null) || ! is_string($entry['side'] ?? null)
                || ! is_int($entry['amount_minor'] ?? null)) {
                throw new InvalidArgumentException('Commercial ledger entry is unavailable.');
            }
            self::reference($entry['line_reference'], 'Commercial ledger line');
            self::reference($entry['account_reference'], 'Commercial ledger account');
            if (CommercialLedgerEntrySide::tryFrom($entry['side']) === null || $entry['amount_minor'] < 1) {
                throw new InvalidArgumentException('Commercial ledger entry is unavailable.');
            }
            if (in_array($entry['line_reference'], $lineReferences, true)) {
                throw new InvalidArgumentException('Commercial ledger line identity is duplicated.');
            }
            $lineReferences[] = $entry['line_reference'];
            $normalized[] = [
                'line_reference' => $entry['line_reference'],
                'account_reference' => $entry['account_reference'],
                'side' => $entry['side'],
                'amount_minor' => $entry['amount_minor'],
            ];
        }

        $this->assertBalanced($normalized);
        $this->entries = $normalized;
    }

    /** @return array{context_reference:string,period_reference:string,source_event_reference:string,idempotency_key:string,entries:list<array{line_reference:string,account_reference:string,side:string,amount_minor:int}>} */
    public function toArray(): array
    {
        return [
            'context_reference' => $this->contextReference,
            'period_reference' => $this->periodReference,
            'source_event_reference' => $this->sourceEventReference,
            'idempotency_key' => $this->idempotencyKey,
            'entries' => $this->entries,
        ];
    }

    /** @param list<array{line_reference:string,account_reference:string,side:string,amount_minor:int}> $entries */
    private function assertBalanced(array $entries): void
    {
        $debit = 0;
        $credit = 0;
        foreach ($entries as $entry) {
            if ($entry['side'] === CommercialLedgerEntrySide::Debit->value) {
                if (PHP_INT_MAX - $debit < $entry['amount_minor']) {
                    throw new InvalidArgumentException('Commercial ledger total is unavailable.');
                }
                $debit += $entry['amount_minor'];
            } else {
                if (PHP_INT_MAX - $credit < $entry['amount_minor']) {
                    throw new InvalidArgumentException('Commercial ledger total is unavailable.');
                }
                $credit += $entry['amount_minor'];
            }
        }
        if ($debit !== $credit) {
            throw new InvalidArgumentException('Commercial ledger posting is not balanced.');
        }
    }

    private static function reference(string $value, string $label): void
    {
        if ($value === '' || trim($value) !== $value || mb_strlen($value) > 150
            || preg_match('/[\r\n\x00]/', $value) === 1
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{1,149}$/D', $value) !== 1) {
            throw new InvalidArgumentException($label.' is unavailable.');
        }
    }
}
