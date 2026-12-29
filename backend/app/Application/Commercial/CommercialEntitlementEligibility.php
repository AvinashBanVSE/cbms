<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/**
 * Derived commercial eligibility for one typed entitlement reference.
 *
 * This is not a Permission, Scope, Clearance, Delegation or Approval. It
 * carries catalogue identity only; entitlement values, usage and overrides
 * remain separate governed contracts.
 */
final readonly class CommercialEntitlementEligibility
{
    /** @param list<string> $sources */
    public function __construct(
        public string $entitlementReference,
        public CommercialEntitlementEligibilityState $state,
        public ?CommercialEntitlementDefinition $definition,
        public CanonicalIdentifier $subscription,
        public array $sources,
        public string $reason,
    ) {}

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'entitlement_reference' => $this->entitlementReference,
            'state' => $this->state->value,
            'definition' => $this->definition?->toArray(),
            'subscription' => $this->subscription->value,
            'sources' => $this->sources,
            'reason' => $this->reason,
        ];
    }
}
