<?php

declare(strict_types=1);

namespace App\Application\Approval;

use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

trait GovernanceBinding
{
    private function transactionId(): int
    {
        SecurityChangeFence::assertHeld();
        $id = DB::scalar('SELECT txid_current()');

        return is_numeric($id) ? (int) $id : throw new ApprovalSecureError;
    }

    public function identity(): string
    {
        return $this->command->operation;
    }

    public function permissionReference(): string
    {
        return $this->identity();
    }

    public function version(): int
    {
        return 1;
    }

    public function reviewerBinding(): ReviewerAuthorityBinding
    {
        return $this;
    }

    public function acquireEffectFence(): void
    {
        SecurityChangeFence::acquire();
    }

    public function context(bool $review): ApprovalResolutionContext
    {
        if ($this->transaction !== $this->transactionId()
            || $review === ($this->actor->account->value === $this->requester->value)) {
            throw new ApprovalSecureError;
        }

        return $this->resolve($this->actor->account, $review);
    }

    public function currentRequesterContext(ApprovalResolutionContext $actorContext, string $requesterReference): ?ApprovalResolutionContext
    {
        if ($requesterReference !== $this->requester->value || ! $this->matches($actorContext)) {
            return null;
        }
        try {
            return $this->resolve($this->requester, false);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private function bindingTarget(): string
    {
        return $this->command->target();
    }

    private function matches(ApprovalResolutionContext $context): bool
    {
        return $context->operation === $this->identity() && $context->accountContext === $this->working->type
            && $context->businessContext === $this->working->id->value && $context->governingEntity === $context->businessContext
            && $context->targetReference === $this->bindingTarget();
    }

    public function resolveCandidates(ApprovalStage $stage, ApprovalResolutionContext $context): array
    {
        $eligible = [];
        foreach ((new ApprovalReviewerSelectors)->resolve($stage, $this->working) as $candidate) {
            if ($this->isEligible($candidate['reference'], $context, $context->targetReference, $context->operation)) {
                $eligible[] = $candidate;
            }
        }

        return $eligible;
    }

    public function isEligible(string $reviewerReference, ApprovalResolutionContext $context, string $targetReference, string $operation): bool
    {
        if (! $this->matches($context) || $targetReference !== $context->targetReference || $operation !== $this->identity()) {
            return false;
        }
        try {
            $candidate = $this->resolve(CanonicalIdentifier::fromString($reviewerReference), true);

            return $candidate->beneficiaryReferences === $context->beneficiaryReferences && $candidate->facts === $context->facts;
        } catch (InvalidArgumentException|ApprovalSecureError) {
            return false;
        }
    }

    public function safeReviewerView(string $reviewerReference, ApprovalResolutionContext $context): array
    {
        if ($reviewerReference !== $this->actor->account->value || $this->requestId === null
            || ! $this->isEligible($reviewerReference, $context, $context->targetReference, $context->operation)
            || ! DB::table('approval_request_candidates')->where('request_id', $this->requestId)
                ->where('reviewer_reference', $reviewerReference)->where('status', 'frozen')->exists()) {
            throw new ApprovalSecureError;
        }

        return ['operation' => $this->identity(), 'target' => $context->targetReference, 'impact' => $context->facts];
    }

    public function authorizeLifecycle(string $action, ApprovalResolutionContext $context, ApprovalRequestState $currentState): void
    {
        if ($currentState->isTerminal() || ! $this->matches($context) || $context->actorReference !== $this->requester->value
            || ! in_array($action, ['expiry', 'withdrawal', 'invalidation', 'reconciliation'], true)) {
            throw new ApprovalSecureError;
        }
    }

    public function validateRequest(ApprovalResolutionContext $context, array $payload): void
    {
        $this->effectKeys($context, $payload);
        if ($this->context(false) != $context) {
            throw new ApprovalSecureError;
        }
    }

    public function effectKeys(ApprovalResolutionContext $context, array $payload): array
    {
        $expected = $this->command->payload();
        ksort($expected);
        ksort($payload);
        if (! $this->matches($context) || $payload !== $expected) {
            throw new ApprovalSecureError;
        }

        return $this->command->effects();
    }

    public function authoritativeOutcome(ApprovalResolutionContext $context, array $payload, string $attemptId): ExecutionEvidence
    {
        $this->effectKeys($context, $payload);
        $now = CarbonImmutable::now();
        /** @var object{status:string,completed_at:?string,outcome_key:?string}|null $attempt */
        $attempt = DB::table('execution_attempts')->where('id', $attemptId)->where('owner', 'Approval')
            ->where('operation', $this->identity())->where('context_key', $context->businessContext)->first();
        if ($attempt === null || $attempt->status === 'uncertain') {
            return ExecutionEvidence::uncertain($now, 'governance-outcome-unresolved');
        }
        $result = $attempt->outcome_key;
        $audits = DB::table('mandatory_audit')->where('attempt_id', $attemptId)->get();
        $audit = $audits->count() === 1 ? $audits->first() : null;
        $facts = $audit !== null && is_string($audit->facts) ? json_decode($audit->facts, true) : null;
        if ($attempt->status !== 'committed' || $attempt->completed_at === null || $result === null
            || $audit === null || $audit->owner !== 'Approval' || $audit->actor_key !== $this->requester->value
            || $audit->event !== $this->identity() || ! is_array($facts)
            || ($facts['command_hash'] ?? null) !== hash('sha256', json_encode($this->command->payload(), JSON_THROW_ON_ERROR))
            || ! $this->hasHistory($result)) {
            return ExecutionEvidence::unauthorizedMutation($now, 'governance-evidence-mismatch');
        }
        $at = CarbonImmutable::parse($attempt->completed_at);

        return ExecutionEvidence::success($at, $at, $result);
    }
}
