<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;

/** Applies the central entitlement resolver to the premium-support boundary. */
final readonly class CommercialSupportEntitlementResolver
{
    public function __construct(private CommercialEntitlementEligibilityResolver $eligibility = new CommercialEntitlementEligibilityResolver) {}

    public function resolve(
        CanonicalIdentifier $subscription,
        string $entitlementReference,
        ?CarbonImmutable $at = null,
    ): CommercialSupportEntitlementDecision {
        $eligibility = $this->eligibility->resolve($subscription, $entitlementReference, $at);

        return new CommercialSupportEntitlementDecision(
            $eligibility->state === CommercialEntitlementEligibilityState::Effective,
            $eligibility,
        );
    }
}
