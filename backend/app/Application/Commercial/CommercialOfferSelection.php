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

    /**
     * Return the immutable commercial boundary that may be persisted with an
     * order or subscription. Secrets and executable policy rules are excluded.
     *
     * @return array<string,mixed>
     */
    public function snapshot(): array
    {
        return [
            'product_reference' => $this->price->productReference,
            'product_version' => $this->price->productVersion,
            'commercial_context_reference' => $this->price->commercialContextReference,
            'price_reference' => $this->price->priceReference,
            'currency' => $this->price->currency,
            'amount_minor' => $this->price->amountMinor,
            'billing_interval_reference' => $this->price->billingIntervalReference,
            'eligibility_reference' => $this->price->eligibilityReference,
            'price_book_reference' => $this->price->priceBookReference,
            'price_book_version' => $this->price->priceBookVersion,
            'provider_agreement_reference' => $this->agreement->agreementReference,
            'provider_agreement_version' => $this->agreement->agreementVersion,
            'provider_agreement' => $this->agreement->definition->toArray(),
            'policy_reference' => $this->policyReference,
            'policy_version' => $this->policyVersion,
            'policy' => $this->policy->toArray(),
            'term_reference' => $this->termReference,
        ];
    }
}
