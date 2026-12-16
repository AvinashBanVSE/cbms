<?php

declare(strict_types=1);

namespace App\Application\Configuration;

use App\Application\Approval\ApprovalOperationContract;
use App\Application\Approval\ApprovalRequestState;
use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Approval\ApprovalReviewerSelectors;
use App\Application\Approval\ApprovalSecureError;
use App\Application\Approval\ApprovalStage;
use App\Application\Approval\ExecutionEvidence;
use App\Application\Approval\ReviewerAuthorityBinding;
use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Authorization\RoleOwner;
use App\Application\DataProtection\DataProtectionAccess;
use App\Application\Execution\ExecutionOutcome;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Request-local coordinator adapter. Only the authenticated execution path supplies a writer. */
final readonly class ConfigurationApprovalOperation implements ApprovalOperationContract, ReviewerAuthorityBinding
{
    private RoleOwner $working;

    /** @param  (Closure(string): string)|null  $write */
    public function __construct(
        private CentralAuthorization $authorization,
        private DataProtectionAccess $protection,
        private ConfigurationCommand $command,
        private CanonicalIdentifier $requester,
        CanonicalIdentifier $context,
        private ?string $requestId,
        private ?Closure $write = null,
    ) {
        SecurityChangeFence::assertHeld();
        $this->working = (new AuthorityScope)->resolve($context);
    }

    public function identity(): string
    {
        return $this->command->change->operation->value;
    }

    public function version(): int
    {
        return 1;
    }

    public function permissionReference(): string
    {
        return $this->identity();
    }

    public function reviewerBinding(): ReviewerAuthorityBinding
    {
        return $this;
    }

    public function conditionParameters(): array
    {
        return ConfigurationCommand::parameters();
    }

    public function acquireEffectFence(): void
    {
        SessionSettings::serializePolicy();
    }

    public function context(CanonicalIdentifier $account, bool $review): ApprovalResolutionContext
    {
        SecurityChangeFence::assertHeld();
        if ($review === ($account->value === $this->requester->value)) {
            throw new ApprovalSecureError;
        }
        $operation = $this->command->change->operation;
        $target = $this->command->target;
        $grant = $this->authorization->policyCandidate($account, $this->working, $target, $operation, $review);
        $this->protection->assertPolicyFields($account, $this->working->id, $target, $operation, $grant, $review);

        return DatabaseConfigurationSafeguards::approvalContext($account, $this->working->id, $this->command, $grant);
    }

    public function currentRequesterContext(ApprovalResolutionContext $actorContext, string $requesterReference): ?ApprovalResolutionContext
    {
        if ($requesterReference !== $this->requester->value || ! $this->matches($actorContext)) {
            return null;
        }
        try {
            return $this->context($this->requester, false);
        } catch (InvalidArgumentException) {
            return null;
        }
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
        SecurityChangeFence::assertHeld();
        if (! $this->matches($context) || $operation !== $this->identity() || $targetReference !== $context->targetReference
            || $reviewerReference === $this->requester->value || in_array($reviewerReference, $context->beneficiaryReferences, true)) {
            return false;
        }
        try {
            $account = CanonicalIdentifier::fromString($reviewerReference);
            $change = $this->command->change;
            $grant = $this->authorization->policyCandidate($account, $this->working, $this->command->target, $change->operation, true);
            $this->protection->assertPolicyFields($account, $this->working->id, $this->command->target, $change->operation, $grant, true);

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

        return ['operation' => $this->identity(), 'values' => $this->command->change->values];
    }

    public function authorizeLifecycle(string $action, ApprovalResolutionContext $context, ApprovalRequestState $currentState): void
    {
        if ($currentState->isTerminal() || ! in_array($action, ['expiry', 'withdrawal', 'invalidation', 'reconciliation'], true)
            || ! $this->matches($context) || $context->actorReference !== $this->requester->value) {
            throw new ApprovalSecureError;
        }
    }

    public function validateRequest(ApprovalResolutionContext $context, array $payload): void
    {
        $this->effectKeys($context, $payload);
        if ($this->currentRequesterContext($context, $context->actorReference) != $context) {
            throw new ApprovalSecureError;
        }
        $this->command->assertCurrent();
    }

    public function effectKeys(ApprovalResolutionContext $context, array $payload): array
    {
        SecurityChangeFence::assertHeld();
        $expected = $this->command->payload();
        ksort($payload);
        ksort($expected);
        foreach (['values', 'revisions'] as $key) {
            if (! is_array($payload[$key] ?? null)) {
                throw new ApprovalSecureError;
            }
            ksort($payload[$key]);
        }
        if ($payload !== $expected || ! $this->matches($context)) {
            throw new ApprovalSecureError;
        }

        return $this->command->effects();
    }

    public function revalidate(ApprovalResolutionContext $context, array $payload): void
    {
        $this->validateRequest($context, $payload);
    }

    public function execute(ApprovalResolutionContext $context, array $payload, string $attemptId): ExecutionOutcome
    {
        $this->revalidate($context, $payload);
        if ($this->write === null || $this->requestId === null) {
            throw new ApprovalSecureError;
        }

        return new ExecutionOutcome(($this->write)('approval:'.$attemptId), ['configuration_approval' => $this->requestId]);
    }

    public function authoritativeOutcome(ApprovalResolutionContext $context, array $payload, string $attemptId): ExecutionEvidence
    {
        $this->effectKeys($context, $payload);
        $now = CarbonImmutable::now();
        /** @var object{status:string,completed_at:?string,outcome_key:?string}|null $outer */
        $outer = DB::table('execution_attempts')->where('id', $attemptId)->where('owner', 'Approval')
            ->where('operation', $this->identity())->where('context_key', $this->working->id->value)
            ->where('request_binding', hash('sha256', 'approval-request:'.$this->requestId))->first();
        /** @var object{id:string,status:string,outcome_key:?string,fingerprint:string}|null $inner */
        $inner = DB::table('execution_attempts')->where('owner', 'security')->where('operation', $this->identity())
            ->where('context_key', $this->command->target->id->value)->where('request_key', 'approval:'.$attemptId)->first();
        if ($outer === null || $this->requestId === null) {
            return ExecutionEvidence::uncertain($now, 'configuration-attempt-unavailable');
        }
        if ($outer->status === 'uncertain' && $inner === null) {
            return ExecutionEvidence::noSuccess($now, 'atomic-configuration-attempt-absent');
        }
        if ($outer->status === 'committed' && is_string($outer->completed_at) && $inner !== null && $inner->status === 'committed'
            && $outer->outcome_key === $inner->id && $inner->outcome_key === $inner->id
            && $inner->fingerprint === $this->command->fingerprint
            && DB::table('mandatory_audit')->where('attempt_id', $attemptId)->count() === 1
            && DB::table('mandatory_audit')->where('attempt_id', $attemptId)->where('owner', 'Approval')
                ->where('actor_key', $this->requester->value)->where('event', $this->identity())
                ->where('facts->approval_request', $this->requestId)->where('facts->attempt_id', $attemptId)->exists()) {
            try {
                $this->command->assertCommitted($inner->id, $this->requester->value, $this->working->id->value, $this->requestId);
            } catch (InvalidArgumentException) {
                return ExecutionEvidence::unauthorizedMutation($now, 'configuration-audit-evidence-mismatch');
            }
            $at = CarbonImmutable::parse($outer->completed_at);

            return ExecutionEvidence::success($at, $at, $inner->id);
        }

        return ExecutionEvidence::unauthorizedMutation($now, 'configuration-evidence-mismatch');
    }

    private function matches(ApprovalResolutionContext $context): bool
    {
        return $context->operation === $this->identity() && $context->accountContext === $this->working->type
            && $context->businessContext === $this->working->id->value && $context->governingEntity === $context->businessContext
            && $context->targetReference === $this->command->target->id->value
            && $context->beneficiaryReferences === [$context->targetReference]
            && $context->facts === ['setting_count' => count($this->command->change->values)];
    }
}
