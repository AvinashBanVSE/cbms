<?php

declare(strict_types=1);

namespace App\Application\Approval;

/** Explicit No Approval result versus an Approval Request identity. */
final readonly class ApprovalSubmission
{
    private function __construct(public bool $requestCreated, public ?string $requestId, public ApprovalResolution $resolution, public bool $directOwner) {}

    public static function noRequest(ApprovalResolution $resolution, bool $directOwner = false): self
    {
        return new self(false, null, $resolution, $directOwner);
    }

    public static function request(string $id, ApprovalResolution $resolution): self
    {
        return new self(true, $id, $resolution, false);
    }
}
