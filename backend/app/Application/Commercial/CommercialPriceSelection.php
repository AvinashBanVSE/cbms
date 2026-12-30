<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use DateTimeImmutable;

final readonly class CommercialPriceSelection
{
    public function __construct(
        public string $productReference,
        public int $productVersion,
        public string $commercialContextReference,
        public string $priceReference,
        public string $currency,
        public int $amountMinor,
        public string $billingIntervalReference,
        public string $eligibilityReference,
        public DateTimeImmutable $validFrom,
        public DateTimeImmutable $validUntil,
        public string $priceBookReference,
        public int $priceBookVersion,
    ) {}
}
