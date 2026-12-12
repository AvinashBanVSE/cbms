<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

use InvalidArgumentException;

/** One exact access tuple; it is resolved by the owning operation from trusted current facts. */
final readonly class ClearanceContext
{
    public function __construct(
        public string $business,
        public string $resource,
        public string $operation,
        public string $field,
        public string $target,
        public bool $eligible,
        public ?string $workingContext = null,
    ) {
        foreach ([$business, $resource, $operation, $field, $target] as $value) {
            if ($value === '') {
                throw new InvalidArgumentException('Incomplete clearance context.');
            }
        }
    }
}
