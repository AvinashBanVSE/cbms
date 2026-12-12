<?php

declare(strict_types=1);

namespace App\Application\Approval;

/** GF-04D supplies concrete current reviewer and operation bindings; this contract supplies no authority itself. */
interface ReviewerAuthorityBinding
{
    /** @return list<array{kind:string,reference:string}> */
    public function resolveCandidates(ApprovalStage $stage, ApprovalResolutionContext $context): array;

    public function isEligible(string $reviewerReference, ApprovalResolutionContext $context, string $targetReference, string $operation): bool;

    /** @return array<string,mixed> */
    public function safeReviewerView(string $reviewerReference, ApprovalResolutionContext $context): array;
}
