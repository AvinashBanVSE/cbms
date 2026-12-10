<?php

declare(strict_types=1);

namespace App\Domain\BusinessIdentity;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Typed identity metadata; no account, Owner or permission is derived here. */
final readonly class BusinessIdentity
{
    public function __construct(
        public CanonicalIdentifier $id,
        public BusinessKind $kind,
        public CanonicalIdentifier $professionalIdentityId,
        public ?CanonicalIdentifier $legalIdentityId,
        public ?CanonicalIdentifier $parentOrganizationId,
        public ?CanonicalIdentifier $tenantId,
        public ?ServiceProviderReference $provider,
    ) {
        if ($kind->isUnit()) {
            if ($parentOrganizationId === null || $tenantId === null || $provider !== null) {
                throw new InvalidArgumentException('A terminal unit requires an exact Parent and Tenant.');
            }

            return;
        }
        if ($parentOrganizationId !== null || $legalIdentityId === null) {
            throw new InvalidArgumentException('Provider and Organization require their own legal identity.');
        }
        if ($kind === BusinessKind::Organization && ($tenantId === null || $provider === null)) {
            throw new InvalidArgumentException('Organization requires a Tenant and independent Provider relationship.');
        }
        if ($kind === BusinessKind::Provider && ($tenantId !== null || $provider !== null)) {
            throw new InvalidArgumentException('Sub-Portal is not a Customer Tenant.');
        }
    }
}
