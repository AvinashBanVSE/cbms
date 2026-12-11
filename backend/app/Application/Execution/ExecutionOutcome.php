<?php

declare(strict_types=1);

namespace App\Application\Execution;

/** Outcome and nonsecret owning evidence committed by the execution envelope. */
final readonly class ExecutionOutcome
{
    /** @param array<string, mixed> $auditFacts */
    public function __construct(public string $key, public array $auditFacts) {}
}
