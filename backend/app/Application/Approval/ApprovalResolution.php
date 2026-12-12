<?php

declare(strict_types=1);

namespace App\Application\Approval;

use InvalidArgumentException;

/** Deterministic result of central policy resolution; it never represents Permission or execution authority. */
final readonly class ApprovalResolution
{
    /**
     * @param  list<ApprovalPolicy>  $policies
     * @param  list<ApprovalStage>  $stages
     */
    public function __construct(
        public bool $configured,
        public bool $required,
        public array $policies,
        public array $stages,
    ) {
        if ($required && $stages === []) {
            throw new InvalidArgumentException('Approval resolution has no stage.');
        }
        if (! $required && $stages !== []) {
            throw new InvalidArgumentException('No Approval resolution has stages.');
        }
    }

    public static function notConfigured(): self
    {
        return new self(false, false, [], []);
    }

    public static function noApproval(ApprovalPolicy $policy): self
    {
        return new self(true, false, [$policy], []);
    }
}
