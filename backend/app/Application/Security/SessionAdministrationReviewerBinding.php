<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Approval\ApprovalSecureError;
use App\Application\Approval\ApprovalStage;
use App\Application\Approval\ReviewerAuthorityBinding;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Authorization\RoleOwner;
use App\Application\DataProtection\DataProtectionAccess;
use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use InvalidArgumentException;
use SensitiveParameter;

/** Exact request/selection binding; the owning operation must fence before invoking the central Approval lifecycle. */
final readonly class SessionAdministrationReviewerBinding implements ReviewerAuthorityBinding
{
    /** @var array<string,int> */
    private array $generations;

    /** @param non-empty-list<SessionAdministrationTarget> $targets */
    public function __construct(
        private SessionAdministrationReviewerCandidates $candidates,
        private DataProtectionAccess $protection,
        private CentralAuthorization $authorization,
        private RoleOwner $reviewContext,
        private ApprovalResolutionContext $request,
        private SessionAdministrationOperation $operation,
        private CanonicalIdentifier $account,
        array $targets,
    ) {
        $operation->conditionFacts(count($targets));
        CanonicalIdentifier::fromString($request->actorReference);
        foreach ($request->beneficiaryReferences as $beneficiary) {
            CanonicalIdentifier::fromString($beneficiary);
        }
        $generations = [];
        foreach ($targets as $target) {
            if (isset($generations[$target->session->value])) {
                throw new InvalidArgumentException('Invalid reviewer target binding.');
            }
            $generations[$target->session->value] = $target->generation;
        }
        $this->generations = $generations;
        if (! $this->matches($request)) {
            throw new InvalidArgumentException('Invalid reviewer request binding.');
        }
    }

    public function assertSelection(CanonicalIdentifier $requester, RoleOwner $working, SessionAdministrationIntent $intent): void
    {
        $generations = [];
        foreach ($intent->targets as $target) {
            $generations[$target->session->value] = $target->generation;
        }
        if ($this->reviewContext != $working || $this->request->actorReference !== $requester->value
            || $this->request->businessContext !== $working->id->value || $this->request->accountContext !== $working->type
            || $this->operation !== $intent->operation || $this->account != $intent->account
            || $this->generations !== $generations || $this->request->beneficiaryReferences !== [$intent->account->value]) {
            throw new ApprovalSecureError;
        }
    }

    public function assertRequesterClearance(CanonicalIdentifier $requester): void
    {
        $this->protection->assertSessionCandidateClearance($requester, $this->reviewContext, $this->operation, $this->account, $this->selection());
    }

    public function resolveCandidates(ApprovalStage $stage, ApprovalResolutionContext $context): array
    {
        SecurityChangeFence::assertHeld();
        if (! $this->matches($context)) {
            throw new ApprovalSecureError;
        }
        $eligible = [];
        foreach ($this->candidates->resolve($stage, $this->reviewContext, $this->operation, $this->account, $this->selection()) as $candidate) {
            if ($this->isEligible($candidate['reference'], $context, $context->targetReference, $context->operation)) {
                $eligible[] = $candidate;
            }
        }

        return $eligible;
    }

    public function isEligible(string $reviewerReference, ApprovalResolutionContext $context, string $targetReference, string $operation): bool
    {
        SecurityChangeFence::assertHeld();
        if (! $this->matches($context) || $targetReference !== $this->account->value || $operation !== $this->operation->value
            || $reviewerReference === $this->request->actorReference
            || in_array($reviewerReference, $this->request->beneficiaryReferences, true)) {
            return false;
        }
        try {
            $this->projection(CanonicalIdentifier::fromString($reviewerReference));

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    public function safeReviewerView(string $reviewerReference, ApprovalResolutionContext $context): array
    {
        if (! $this->isEligible($reviewerReference, $context, $context->targetReference, $context->operation)) {
            throw new ApprovalSecureError;
        }

        return ['operation' => $this->operation->value, 'targets' => $this->projection(CanonicalIdentifier::fromString($reviewerReference))];
    }

    /** Authenticated decision admission remains distinct from offline candidate eligibility and from recording a vote. */
    public function authorizeDecision(TrustedContext $reviewer, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, ApprovalResolutionContext $context): void
    {
        SecurityChangeFence::assertHeld();
        if ($reviewer->context != $this->reviewContext->id || $reviewer->account->value !== $context->actorReference || ! $this->isEligible($reviewer->account->value,
            $context, $context->targetReference, $context->operation)) {
            throw new ApprovalSecureError;
        }
        $this->authorization->sessionRecords($reviewer, $session, $secret, $this->operation->reviewPermission(), $this->account, $this->selection());
    }

    private function matches(ApprovalResolutionContext $context): bool
    {
        $beneficiaries = $context->beneficiaryReferences;
        $expected = $this->request->beneficiaryReferences;
        sort($beneficiaries, SORT_STRING);
        sort($expected, SORT_STRING);

        return $context->operation === $this->operation->value && $context->targetReference === $this->account->value
            && $context->accountContext === $this->request->accountContext && $context->businessContext === $this->request->businessContext
            && ($context->governingEntity ?: $context->businessContext) === ($this->request->governingEntity ?: $this->request->businessContext)
            && ($context->facts['target_count'] ?? null) === count($this->generations)
            && $beneficiaries === $expected;
    }

    /** @return list<CanonicalIdentifier> */
    private function selection(): array
    {
        return array_map(static fn (string $id): CanonicalIdentifier => CanonicalIdentifier::fromString($id), array_keys($this->generations));
    }

    /** @return list<array{id: string, state: string, generation: int}> */
    private function projection(CanonicalIdentifier $reviewer): array
    {
        $projection = $this->protection->sessionReviewProjection($reviewer, $this->reviewContext, $this->operation, $this->account, $this->selection());
        foreach ($projection as $row) {
            if ($row['generation'] !== $this->generations[$row['id']]) {
                throw new InvalidArgumentException('Reviewer target generation changed.');
            }
        }

        return $projection;
    }
}
