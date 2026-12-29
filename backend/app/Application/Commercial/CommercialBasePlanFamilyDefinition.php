<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use InvalidArgumentException;

/** Typed identity for one of the two supported base-plan families. */
final readonly class CommercialBasePlanFamilyDefinition
{
    public function __construct(public CommercialSubscriptionFamily $family) {}

    /** @param array<string,mixed> $value */
    public static function fromArray(array $value): self
    {
        if (array_is_list($value) || array_diff(array_keys($value), ['family']) !== []
            || count($value) !== 1 || ! is_string($value['family'] ?? null)) {
            throw new InvalidArgumentException('Commercial base-plan family definition is unavailable.');
        }
        $family = CommercialSubscriptionFamily::tryFrom($value['family']);
        if ($family === null) {
            throw new InvalidArgumentException('Commercial base-plan family is unavailable.');
        }

        return new self($family);
    }

    /** @return array{family:string} */
    public function toArray(): array
    {
        return ['family' => $this->family->value];
    }
}
