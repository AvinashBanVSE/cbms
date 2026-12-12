<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

use DateTimeImmutable;
use InvalidArgumentException;

/** One complete ceiling or proposed grant boundary; dimensions never join across sources. */
final readonly class ClearanceBoundary
{
    /** @param list<string> $elements Stable semantic element identities.
     * @param  list<string>  $operations
     * @param  list<string>  $targets
     */
    public function __construct(
        public string $business,
        public string $resource,
        public string $selector,
        public array $elements,
        public array $operations,
        public array $targets,
        public DateTimeImmutable $startsAt,
        public ?DateTimeImmutable $endsAt,
    ) {
        if ($business === '' || $resource === '' || ! in_array($selector,
            ['Selected', 'CurrentEligibleSnapshot', 'ExplicitDynamicEligible'], true)
            || $elements === [] || $operations === [] || $targets === []
            || ($endsAt !== null && $endsAt <= $startsAt)) {
            throw new InvalidArgumentException('Incomplete Clearance boundary.');
        }
        foreach ([$elements, $operations, $targets] as $dimension) {
            if (count(array_unique($dimension)) !== count($dimension)) {
                throw new InvalidArgumentException('Clearance boundary contains duplicate selections.');
            }
            foreach ($dimension as $value) {
                if ($value === '' || trim($value) !== $value || $value === '*') {
                    throw new InvalidArgumentException('Clearance boundary requires explicit canonical selections.');
                }
            }
        }
    }

    /** Dynamic coverage requires the same explicit anchor and independently registered eligibility. */
    public function contains(self $proposed): bool
    {
        return $this->business === $proposed->business && $this->resource === $proposed->resource
            && ($proposed->selector !== 'ExplicitDynamicEligible' || $this->selector === 'ExplicitDynamicEligible')
            && array_diff($proposed->elements, $this->elements) === []
            && array_diff($proposed->operations, $this->operations) === []
            && array_diff($proposed->targets, $this->targets) === []
            && $proposed->startsAt >= $this->startsAt
            && ($this->endsAt === null || ($proposed->endsAt !== null && $proposed->endsAt <= $this->endsAt));
    }
}
