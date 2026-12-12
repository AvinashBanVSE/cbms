<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

/** Resolved result contains the complete matching independent sources for safe administration. */
final readonly class EffectiveClearance
{
    /** @param list<string> $grantIds */
    public function __construct(public bool $eligible, public bool $sensitive, public array $grantIds = []) {}
}
