<?php

declare(strict_types=1);

namespace App\Application\Commercial;

final readonly class CommercialOfferSelection
{
    public function __construct(
        public CommercialPriceSelection $price,
        public CommercialProviderAgreementSelection $agreement,
        public string $policyReference,
        public int $policyVersion,
        public CommercialPolicyDefinition $policy,
        public string $termReference,
    ) {}
}
