<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use InvalidArgumentException;

final readonly class CommercialPayoutDefinition
{
    /** @var list<array{obligation_reference:string,amount_minor:int}> */
    public array $allocations;

    /** @param array<array-key,mixed> $allocations */
    public function __construct(
        public string $contextReference,
        public string $beneficiaryReference,
        public string $methodReference,
        public string $currency,
        array $allocations,
        public string $idempotencyKey,
    ) {
        self::reference($contextReference, 'Commercial payout context');
        self::reference($beneficiaryReference, 'Commercial payout beneficiary');
        self::reference($methodReference, 'Commercial payout method');
        self::reference($idempotencyKey, 'Commercial payout idempotency key');
        if ($currency !== 'INR' || ! array_is_list($allocations) || $allocations === []) {
            throw new InvalidArgumentException('Commercial payout definition is unavailable.');
        }
        $normalized = [];
        $references = [];
        foreach ($allocations as $allocation) {
            if (! is_array($allocation) || array_diff(array_keys($allocation), ['obligation_reference', 'amount_minor']) !== []
                || count($allocation) !== 2 || ! is_string($allocation['obligation_reference'] ?? null)
                || ! is_int($allocation['amount_minor'] ?? null)) {
                throw new InvalidArgumentException('Commercial payout allocation is unavailable.');
            }
            self::reference($allocation['obligation_reference'], 'Commercial payout obligation');
            if ($allocation['amount_minor'] < 1 || in_array($allocation['obligation_reference'], $references, true)) {
                throw new InvalidArgumentException('Commercial payout allocation is unavailable.');
            }
            $references[] = $allocation['obligation_reference'];
            $normalized[] = [
                'obligation_reference' => $allocation['obligation_reference'],
                'amount_minor' => $allocation['amount_minor'],
            ];
        }
        usort($normalized, static fn (array $left, array $right): int => $left['obligation_reference'] <=> $right['obligation_reference']);
        $this->allocations = $normalized;
    }

    public function totalMinor(): int
    {
        $total = 0;
        foreach ($this->allocations as $allocation) {
            if ($allocation['amount_minor'] > PHP_INT_MAX - $total) {
                throw new InvalidArgumentException('Commercial payout amount exceeds supported precision.');
            }
            $total += $allocation['amount_minor'];
        }

        return $total;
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
