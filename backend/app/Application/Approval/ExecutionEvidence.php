<?php

declare(strict_types=1);

namespace App\Application\Approval;

use Carbon\CarbonImmutable;

/** Authoritative result of reconciliation; uncertain remains distinct from success and no-success. */
final readonly class ExecutionEvidence
{
    private function __construct(
        public string $outcome,
        public CarbonImmutable $effectiveAt,
        public ?CarbonImmutable $committedAt,
        public string $reference,
    ) {}

    public static function success(CarbonImmutable $effectiveAt, CarbonImmutable $committedAt, string $reference): self
    {
        return new self('success', $effectiveAt, $committedAt, $reference);
    }

    public static function noSuccess(CarbonImmutable $effectiveAt, string $reference): self
    {
        return new self('no_success', $effectiveAt, null, $reference);
    }

    public static function uncertain(CarbonImmutable $effectiveAt, string $reference): self
    {
        return new self('uncertain', $effectiveAt, null, $reference);
    }

    public static function unauthorizedMutation(CarbonImmutable $effectiveAt, string $reference): self
    {
        return new self('unauthorized_mutation', $effectiveAt, null, $reference);
    }

    public static function definitiveFailure(CarbonImmutable $effectiveAt, string $reference): self
    {
        return new self('definitive_failure', $effectiveAt, null, $reference);
    }
}
