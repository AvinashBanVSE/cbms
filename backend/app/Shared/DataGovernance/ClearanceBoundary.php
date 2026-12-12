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

    /** @return array<string, mixed> */
    public function snapshot(): array
    {
        return ['business' => $this->business, 'resource' => $this->resource, 'selector' => $this->selector,
            'elements' => $this->elements, 'operations' => $this->operations, 'targets' => $this->targets,
            'starts_at' => $this->startsAt->format('Y-m-d\TH:i:s.uP'), 'ends_at' => $this->endsAt?->format('Y-m-d\TH:i:s.uP')];
    }

    public static function fromJson(string $json): self
    {
        $value = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($value)) {
            throw new InvalidArgumentException('Invalid persisted ceiling.');
        }
        foreach (['business', 'resource', 'selector', 'starts_at'] as $key) {
            if (! isset($value[$key]) || ! is_string($value[$key])) {
                throw new InvalidArgumentException('Incomplete persisted ceiling.');
            }
        }
        foreach (['elements', 'operations', 'targets'] as $key) {
            if (! isset($value[$key]) || ! is_array($value[$key]) || ! array_is_list($value[$key])) {
                throw new InvalidArgumentException('Invalid ceiling selection.');
            }
            foreach ($value[$key] as $entry) {
                if (! is_string($entry)) {
                    throw new InvalidArgumentException('Invalid ceiling selection identity.');
                }
            }
        }
        if (! array_key_exists('ends_at', $value) || ($value['ends_at'] !== null && ! is_string($value['ends_at']))) {
            throw new InvalidArgumentException('Invalid ceiling validity.');
        }

        return new self($value['business'], $value['resource'], $value['selector'], $value['elements'],
            $value['operations'], $value['targets'], new DateTimeImmutable($value['starts_at']),
            $value['ends_at'] === null ? null : new DateTimeImmutable($value['ends_at']));
    }

    /** Dynamic coverage requires the same explicit anchor and independently registered eligibility. */
    public function contains(self $proposed): bool
    {
        return $this->business === $proposed->business && $this->resource === $proposed->resource
            && ($proposed->selector !== 'ExplicitDynamicEligible' || $this->selector === 'ExplicitDynamicEligible')
            && (($this->selector === 'ExplicitDynamicEligible' && $proposed->selector === 'ExplicitDynamicEligible')
                || array_diff($proposed->elements, $this->elements) === [])
            && array_diff($proposed->operations, $this->operations) === []
            && array_diff($proposed->targets, $this->targets) === []
            && $proposed->startsAt >= $this->startsAt
            && ($this->endsAt === null || ($proposed->endsAt !== null && $proposed->endsAt <= $this->endsAt));
    }
}
