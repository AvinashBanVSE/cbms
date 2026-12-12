<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

use InvalidArgumentException;

/** Exact Organization-owned additional protection for one stable element and explicit target. */
final readonly class OrganizationDataClassification
{
    public function __construct(
        public string $organization,
        public string $elementIdentity,
        public string $targetBusiness,
        public string $classification,
        public int $version,
        public string $state,
    ) {
        if ($organization === '' || $elementIdentity === '' || $targetBusiness === ''
            || $classification !== 'sensitive' || $version < 1
            || ! in_array($state, ['Active', 'Removed'], true)) {
            throw new InvalidArgumentException('Invalid Organization data-classification configuration.');
        }
    }
}
