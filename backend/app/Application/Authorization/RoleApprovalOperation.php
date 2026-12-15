<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Application\Approval\ApprovalConditionOperator;
use App\Application\Approval\ApprovalConditionParameter;
use App\Application\Approval\ApprovalConditionType;
use App\Application\Approval\ApprovalOperationContract;
use App\Application\Approval\ApprovalPolicyResolver;
use App\Application\Approval\ApprovalPolicyStore;
use App\Application\Approval\ApprovalRequestState;
use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Approval\ApprovalReviewerSelectors;
use App\Application\Approval\ApprovalSecureError;
use App\Application\Approval\ApprovalStage;
use App\Application\Approval\ExecutionEvidence;
use App\Application\Approval\ReviewerAuthorityBinding;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\TrustedContext;
use App\Application\Security\SessionAdministrationProof;
use App\Application\Security\SessionLedger;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** One authenticated transaction. Never register this stateful binding as a container singleton. */
final class RoleApprovalOperation implements ApprovalOperationContract, ReviewerAuthorityBinding, RoleChangeAuthority
{
    private readonly RoleOwner $working;

    private readonly RoleTemplates $templates;

    private readonly int $transaction;

    private bool $writing = false;

    /** @var list<array{operation:string,record:string,delegation:?string}> */
    private array $changes = [];

    public function __construct(
        private readonly CentralAuthorization $authorization,
        private readonly AuthorizationCatalogue $catalogue,
        private readonly AdministrativeLockout $lockout,
        private readonly RoleCommand $command,
        private readonly CanonicalIdentifier $requester,
        private readonly TrustedContext $actor,
        private readonly CanonicalIdentifier $session,
        #[SensitiveParameter] private readonly string $secret,
        private readonly ?string $requestId,
        SessionLedger $sessions,
        #[SensitiveParameter] SessionAdministrationProof $proof,
    ) {
        SecurityChangeFence::assertHeld();
        $this->authorization->assertAuthenticated($actor, $session, $secret);
        if (! $sessions->verifyCurrentFactors($actor->account, $session, $secret, $proof->password, $proof->mfaCode)) {
            throw new InvalidArgumentException('Role proof unavailable.');
        }
        $this->working = (new AuthorityScope)->resolve($actor->context);
        $this->transaction = $this->transactionId();
        $this->templates = new RoleTemplates($catalogue, $this);
    }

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

    public function conditionParameters(): array
    {
        $count = new ApprovalConditionParameter(ApprovalConditionType::INTEGER, [
            ApprovalConditionOperator::EQUALS, ApprovalConditionOperator::NOT_EQUALS,
            ApprovalConditionOperator::GREATER_THAN, ApprovalConditionOperator::GREATER_THAN_OR_EQUAL,
            ApprovalConditionOperator::LESS_THAN, ApprovalConditionOperator::LESS_THAN_OR_EQUAL,
        ]);

        return ['affected_accounts' => $count, 'permission_count' => $count];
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

    private function resolve(CanonicalIdentifier $account, bool $review): ApprovalResolutionContext
    {
        SecurityChangeFence::assertHeld();
        [$before, $after] = $this->command->selections($this->catalogue, $this->templates, false);
        $this->authorization->roleCandidate($account, $this->working, $this->command->owner, $this->identity(), $before, $after, $review);
        $beneficiaries = $this->command->beneficiaries();
        if ($review && ($account->value === $this->requester->value || in_array($account->value, $beneficiaries, true))) {
            throw new ApprovalSecureError;
        }
        /** @var list<string> $roles */
        $roles = DB::table('authorization_role_assignments as assignment')
            ->join('authorization_roles as role', 'role.id', '=', 'assignment.role_id')
            ->where('assignment.account_id', $account->value)->whereNull('assignment.ended_at')
            ->where('role.owner_kind', $this->working->type)->where('role.owner_id', $this->working->id->value)
            ->where('role.state', 'Active')->orderBy('role.id')->sharedLock()->pluck('role.id')->all();

        return ApprovalResolutionContext::fromVerifiedFacts($account->value, $this->working->type, $this->working->id->value,
            $this->identity(), $this->command->target(), $roles, $beneficiaries,
            ['affected_accounts' => count($beneficiaries), 'permission_count' => count(array_unique([...$before, ...$after]))],
            $this->working->type === 'main' && ProtectedRoleIdentity::current($this->working->id, $account) !== null, $this->working->id->value);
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

    private function matches(ApprovalResolutionContext $context): bool
    {
        return $context->operation === $this->identity() && $context->accountContext === $this->working->type
            && $context->businessContext === $this->working->id->value && $context->governingEntity === $context->businessContext
            && $context->targetReference === $this->command->target();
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

    public function revalidate(ApprovalResolutionContext $context, array $payload): void
    {
        $this->validateRequest($context, $payload);
        $this->command->selections($this->catalogue, $this->templates, true);
    }

    public function execute(ApprovalResolutionContext $context, array $payload, string $attemptId): ExecutionOutcome
    {
        $this->revalidate($context, $payload);
        if (! DB::table('execution_attempts')->where('id', $attemptId)->where('owner', 'Approval')
            ->where('operation', $this->identity())->where('context_key', $context->businessContext)->where('status', 'pending')->exists()) {
            throw new ApprovalSecureError;
        }
        $this->changes = [];
        $this->writing = true;
        try {
            $roles = new EntityRoles($this->catalogue, $this->templates, $this, $this->lockout);
            $result = $this->command->apply($roles, $this->templates);
            $this->lockout->assertPreserved();
        } finally {
            $this->writing = false;
        }

        return new ExecutionOutcome($result, ['role_changes' => $this->changes, 'owner' => $this->command->owner->id->value,
            'reason' => $this->command->reason, 'impact' => $context->facts, 'version' => $this->command->version,
            'command_hash' => hash('sha256', json_encode($this->command->payload(), JSON_THROW_ON_ERROR))]);
    }

    /** Nested creation must independently satisfy its own Permission and applicable policy. */
    public function assertCurrent(string $operation, RoleOwner $owner, CanonicalIdentifier $record, array $before, array $after, array $affectedAccounts): void
    {
        SecurityChangeFence::assertHeld();
        if (! $this->writing || $owner != $this->command->owner) {
            throw new ApprovalSecureError;
        }
        $delegation = $this->authorization->roleChange($this->actor, $this->session, $this->secret, $operation, $owner, $before, $after);
        $context = $this->context(false);
        if ($operation !== $this->identity()) {
            if (! in_array($operation, ['roles.create', 'templates.create'], true)
                || ! in_array($this->identity(), ['roles.create_with_template', 'templates.from_role'], true)) {
                throw new ApprovalSecureError;
            }
            $nested = ApprovalResolutionContext::fromVerifiedFacts($context->actorReference, $context->accountContext,
                $context->businessContext, $operation, $owner->id->value, $context->roleReferences, [],
                ['affected_accounts' => 0, 'permission_count' => count($after)], $context->protectedOwner, $context->governingEntity);
            ApprovalPolicyStore::lockApplicability($nested->accountContext, $nested->businessContext, $operation);
            if (! $context->protectedOwner && (new ApprovalPolicyResolver)->resolve($nested,
                (new ApprovalPolicyStore)->currentForContext($nested), $this->conditionParameters())->required) {
                throw new ApprovalSecureError;
            }
        } else {
            [$prior, $requested] = $this->command->selections($this->catalogue, $this->templates, true);
            if (($this->command->record !== null && $this->command->record->value !== $record->value)
                || $prior !== $before || $requested !== $after || $context->beneficiaryReferences !== $affectedAccounts) {
                throw new ApprovalSecureError;
            }
        }
        $this->changes[] = ['operation' => $operation, 'record' => $record->value, 'delegation' => $delegation];
    }

    public function authoritativeOutcome(ApprovalResolutionContext $context, array $payload, string $attemptId): ExecutionEvidence
    {
        $this->effectKeys($context, $payload);
        $now = CarbonImmutable::now();
        /** @var object{status:string,completed_at:?string,outcome_key:?string}|null $attempt */
        $attempt = DB::table('execution_attempts')->where('id', $attemptId)->where('owner', 'Approval')
            ->where('operation', $this->identity())->where('context_key', $context->businessContext)->first();
        if ($attempt === null || $attempt->status === 'uncertain') {
            return ExecutionEvidence::uncertain($now, 'role-outcome-unresolved');
        }
        $result = $attempt->outcome_key;
        if ($attempt->status !== 'committed' || $attempt->completed_at === null || $result === null
            || ! DB::table('mandatory_audit')->where('attempt_id', $attemptId)->where('owner', 'Approval')
                ->where('actor_key', $this->requester->value)->where('event', $this->identity())
                ->where('facts->command_hash', hash('sha256', json_encode($this->command->payload(), JSON_THROW_ON_ERROR)))->exists()
            || ! $this->command->historyExists($result)) {
            return ExecutionEvidence::unauthorizedMutation($now, 'role-evidence-mismatch');
        }
        $at = CarbonImmutable::parse($attempt->completed_at);

        return ExecutionEvidence::success($at, $at, $result);
    }
}
