<?php

declare(strict_types=1);

namespace App\Application\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/** Explicit countable or customer-wait interval used by the versioned SLA calendar calculation. */
final readonly class SupportSlaInterval
{
    public CarbonImmutable $start;

    public CarbonImmutable $end;

    public function __construct(DateTimeInterface $start, DateTimeInterface $end)
    {
        $this->start = CarbonImmutable::instance($start)->utc();
        $this->end = CarbonImmutable::instance($end)->utc();
        if ($this->end->lessThanOrEqualTo($this->start)) {
            throw new InvalidArgumentException('Support SLA interval is unavailable.');
        }
    }

    public function intersection(self $other): ?self
    {
        $start = $this->start->greaterThan($other->start) ? $this->start : $other->start;
        $end = $this->end->lessThan($other->end) ? $this->end : $other->end;
        if ($end->lessThanOrEqualTo($start)) {
            return null;
        }

        return new self($start, $end);
    }

    public function seconds(): int
    {
        return (int) $this->start->diffInSeconds($this->end);
    }
}
