<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

use InvalidArgumentException;

/** Composes independently authoritative boundaries by strongest protection. */
final class EffectiveClassificationResolver
{
    /** @param list<string|null> $applicableBoundaries */
    public function resolve(DataElement $element, array $applicableBoundaries = []): string
    {
        $boundaries = [];
        foreach ($applicableBoundaries as $boundary) {
            if ($boundary === null) {
                throw new InvalidArgumentException('Applicable classification boundary is unresolved.');
            }
            $boundaries[] = $boundary;
        }

        return $element->effective($boundaries);
    }
}
