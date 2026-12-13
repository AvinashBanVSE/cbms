<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Approval\ApprovalStage;
use App\Application\Approval\ReviewerAuthorityBinding;

final class ApprovalBindingFake implements ReviewerAuthorityBinding
{
    public bool $eligible = true;

    /** @var list<string> */
    public array $ineligible = [];

    /** @var list<string> */
    public array $candidateReferences = ['reviewer-1', 'reviewer-2'];

    /** @var list<string> */
    public array $eligibleReferences = ['reviewer-1', 'reviewer-2'];

    /** @var array<string,list<string>> */
    public array $candidateReferencesByStage = [];

    public function resolveCandidates(ApprovalStage $stage, ApprovalResolutionContext $context): array
    {
        $references = $this->candidateReferencesByStage[$stage->key] ?? $this->candidateReferences;

        return array_map(static fn (string $reference): array => ['kind' => 'user', 'reference' => $reference], $references);
    }

    public function isEligible(string $reviewerReference, ApprovalResolutionContext $context, string $targetReference, string $operation): bool
    {
        return $this->eligible && ! in_array($reviewerReference, $this->ineligible, true)
            && in_array($reviewerReference, $this->eligibleReferences, true);
    }

    public function safeReviewerView(string $reviewerReference, ApprovalResolutionContext $context): array
    {
        return ['eligible' => $this->eligible];
    }
}
