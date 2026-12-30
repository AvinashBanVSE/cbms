<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use DateTimeImmutable;

final readonly class CommercialProviderAgreementSelection
{
    public function __construct(
        public string $agreementReference,
        public int $agreementVersion,
        public CommercialProviderAgreementDefinition $definition,
        public DateTimeImmutable $effectiveFrom,
        public ?DateTimeImmutable $effectiveUntil,
    ) {}
}
