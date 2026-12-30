<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use InvalidArgumentException;

final readonly class CommercialSettlementObligationDefinition
{
    public function __construct(
        public string $contextReference,
        public string $obligationReference,
        public string $beneficiaryReference,
        public int $amountMinor,
        public string $currency,
    ) {
        self::reference($contextReference, 'Commercial settlement context');
        self::reference($obligationReference, 'Commercial settlement obligation');
        self::reference($beneficiaryReference, 'Commercial settlement beneficiary');
        if ($amountMinor < 1 || $currency !== 'INR') {
            throw new InvalidArgumentException('Commercial settlement obligation amount or currency is unavailable.');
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
