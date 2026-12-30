<?php

declare(strict_types=1);

namespace App\Application\Commercial;

final readonly class CommercialSettlementBalance
{
    public function __construct(
        public string $contextReference,
        public string $obligationReference,
        public int $amountMinor,
        public int $reservedMinor,
        public int $settledMinor,
        public int $outstandingMinor,
        public string $currency,
    ) {}

    public function status(): string
    {
        if ($this->settledMinor === 0) {
            return 'unsettled';
        }
        if ($this->outstandingMinor === 0) {
            return 'fully_settled';
        }

        return 'partially_settled';
    }
}
