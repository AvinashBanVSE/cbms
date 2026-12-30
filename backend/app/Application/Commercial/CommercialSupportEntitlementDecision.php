<?php

declare(strict_types=1);

namespace App\Application\Commercial;

/**
 * Derived premium-support applicability. This is not a Permission, Scope,
 * Clearance, Delegation or Approval and cannot grant access by itself.
 */
final readonly class CommercialSupportEntitlementDecision
{
    public function __construct(
        public bool $allowed,
        public CommercialEntitlementEligibility $eligibility,
    ) {}
}
