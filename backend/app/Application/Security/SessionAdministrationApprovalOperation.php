<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Approval\ApprovalConditionParameter;
use App\Application\Approval\ApprovalOperationContract;
use App\Application\Approval\ApprovalRequestState;
use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Approval\ApprovalSecureError;
use App\Application\Approval\AtomicNoncommitProbe;
use App\Application\Approval\DirectExecutionOutcome;
use App\Application\Approval\ExecutionEvidence;
use App\Application\Approval\ReviewerAuthorityBinding;
use App\Application\Authorization\RoleOwner;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** One exact Session intent bound to current requester authority and the existing security writer. */
final readonly class SessionAdministrationApprovalOperation implements ApprovalOperationContract, AtomicNoncommitProbe, DirectExecutionOutcome
{
    public function __construct(
        private SessionAdministrationIntent $intent,
        private CanonicalIdentifier $requester,
        private RoleOwner $workingContext,
        private SessionAdministrationApprovalContext $contexts,
        private SessionAdministrationReviewerBinding $reviewers,
        private AdministrativeSessionOperations $writer,
        private ?SessionAdministrationExecutionBinding $execution = null,
    ) {
        $reviewers->assertSelection($requester, $workingContext, $intent);
    }

    public function assertActive(SessionLedger $sessions): void
    {
        $this->intent->activeUntil($sessions);
    }

    public function identity(): string
    {
        return $this->intent->operation->value;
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
        return $this->reviewers;
    }

    /** @return array<string,ApprovalConditionParameter> */
    public function conditionParameters(): array
    {
        return $this->intent->operation->conditionParameters();
    }

    public function acquireEffectFence(): void
    {
        SecurityChangeFence::acquire();
    }

    public function currentRequesterContext(ApprovalResolutionContext $actorContext, string $requesterReference): ?ApprovalResolutionContext
    {
        SecurityChangeFence::assertHeld();
        if ($requesterReference !== $this->requester->value || ! $this->matchesBoundary($actorContext)) {
            return null;
        }
        try {
            $this->reviewers->assertRequesterClearance($this->requester);

            return $this->contexts->current($this->requester, $this->workingContext, $this->intent->operation,
                $this->intent->account, $this->intent->targets);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public function authorizeLifecycle(string $action, ApprovalResolutionContext $context, ApprovalRequestState $currentState): void
    {
        SecurityChangeFence::assertHeld();
        if (! in_array($action, ['withdrawal', 'expiry', 'invalidation', 'reconciliation'], true)
            || ! $this->matchesBoundary($context) || $context->actorReference !== $this->requester->value
            || $currentState->isTerminal()) {
            throw new ApprovalSecureError;
        }
        // Expiry and invalidation must remain possible after authority is lost.
        if (in_array($action, ['withdrawal', 'reconciliation'], true)
            && $this->currentRequesterContext($context, $this->requester->value) === null) {
            throw new ApprovalSecureError;
        }
    }

    /** @param array<string,mixed> $payload */
    public function validateRequest(ApprovalResolutionContext $context, array $payload): void
    {
        $this->assertCurrentRequest($context, $payload);
    }

    /** @param array<string,mixed> $payload
     * @return non-empty-list<string>
     */
    public function effectKeys(ApprovalResolutionContext $context, array $payload): array
    {
        $this->assertPayloadAndBoundary($context, $payload);

        return SessionAdministrationIntent::fromPayload($this->intent->operation, $payload)->effectKeys();
    }

    /** @param array<string,mixed> $payload */
    public function revalidate(ApprovalResolutionContext $context, array $payload): void
    {
        $this->assertCurrentRequest($context, $payload);
    }

    /** @param array<string,mixed> $payload */
    public function execute(ApprovalResolutionContext $context, array $payload, string $attemptId): ExecutionOutcome
    {
        $this->assertCurrentRequest($context, $payload);
        $binding = $this->execution;
        if ($binding === null || $binding->actor->account->value !== $this->requester->value) {
            throw new ApprovalSecureError;
        }
        $attemptId = $this->canonicalAttemptId($attemptId);
        $command = new SessionAdministrationCommand($this->intent->operation, $this->intent->account,
            $this->intent->targets, $this->intent->reason, self::securityRequestKey($attemptId),
            $binding->confirmation, $binding->freshProof, $binding->preview);
        $result = $this->writer->revoke($binding->actor, $binding->session, $binding->secret, $command, $binding);

        return new ExecutionOutcome($result->attempt->value, [
            'security_attempt' => $result->attempt->value,
            'target_count' => count($result->outcomes),
        ]);
    }

    /** @param Closure():string $work */
    public function authenticated(TrustedContext $actor, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, Closure $work): string
    {
        $binding = $this->execution;
        if ($binding === null || $binding->actor != $actor || $binding->session != $session || ! hash_equals($binding->secret, $secret)) {
            throw new ApprovalSecureError;
        }

        return $this->writer->authenticated($binding, $this->intent, $work);
    }

    /** @param array<string,mixed> $payload */
    public function authoritativeOutcome(ApprovalResolutionContext $context, array $payload, string $attemptId): ExecutionEvidence
    {
        SecurityChangeFence::assertHeld();
        $this->assertPayloadAndBoundary($context, $payload);
        $attemptId = $this->canonicalAttemptId($attemptId);
        /** @var object{status:string,completed_at:?string,outcome_key:?string}|null $outer */
        $outer = DB::table('execution_attempts')->where('id', $attemptId)->where('owner', 'Approval')
            ->where('operation', $this->identity())->where('context_key', $context->businessContext)->first(['status', 'completed_at', 'outcome_key']);
        $now = CarbonImmutable::now();
        if ($outer === null) {
            return ExecutionEvidence::uncertain($now, 'approval-attempt-unavailable');
        }
        /** @var object{id:string,status:string}|null $inner */
        $inner = DB::table('execution_attempts')->where('owner', 'security')->where('operation', $this->identity())
            ->where('context_key', $this->intent->account->value)->where('request_key', self::securityRequestKey($attemptId))->first(['id', 'status']);
        if ($outer->status === 'committed' && $outer->completed_at !== null && $inner !== null && $inner->status === 'committed'
            && $outer->outcome_key === $inner->id
            && DB::table('mandatory_audit')->where('attempt_id', $attemptId)->count() === 1
            && DB::table('mandatory_audit')->where('attempt_id', $inner->id)->count() === 1
            && DB::table('mandatory_audit')->where('attempt_id', $attemptId)->where('owner', 'Approval')
                ->where('actor_key', $this->requester->value)->where('event', $this->identity())
                ->where('context_key', $context->businessContext)->where('facts->target_count', count($this->intent->targets))
                ->where('facts->security_attempt', $inner->id)->exists()
            && DB::table('mandatory_audit')->where('attempt_id', $inner->id)->where('owner', 'security')
                ->where('actor_key', $this->requester->value)->where('event', $this->identity())
                ->where('context_key', $this->intent->account->value)
                ->where('facts->account', $this->intent->account->value)->where('facts->reason', $this->intent->reason)->exists()
            && $this->exactHistoryExists($inner->id)) {
            $committed = CarbonImmutable::parse($outer->completed_at);

            return ExecutionEvidence::success($committed, $committed, $inner->id);
        }
        if ($outer->status === 'uncertain' && $inner === null
            && ! DB::table('mandatory_audit')->where('attempt_id', $attemptId)->exists()
            && ! DB::table('durable_outbox')->where('attempt_id', $attemptId)->exists()) {
            return ExecutionEvidence::noSuccess($now, 'atomic-security-attempt-absent');
        }
        if ($outer->status === 'committed' || $inner?->status === 'committed') {
            return ExecutionEvidence::unauthorizedMutation($now, 'session-commit-evidence-mismatch');
        }

        return ExecutionEvidence::uncertain($now, 'session-effect-unresolved');
    }

    public function provesNoncommit(string $attemptId): bool
    {
        SecurityChangeFence::assertHeld();

        return ! DB::table('session_security_history')->where('attempt_id', $attemptId)->exists()
            && ! DB::table('mandatory_audit')->where('attempt_id', $attemptId)->exists()
            && ! DB::table('durable_outbox')->where('attempt_id', $attemptId)->exists();
    }

    /** @param array<string,mixed> $payload */
    public function directOutcome(ApprovalResolutionContext $context, array $payload, CanonicalIdentifier $attempt): ExecutionEvidence
    {
        SecurityChangeFence::assertHeld();
        $this->assertPayloadAndBoundary($context, $payload);
        $now = CarbonImmutable::now();
        $outer = DB::table('execution_attempts')->where('id', $attempt->value)->where('owner', 'Approval')
            ->where('operation', $this->identity())->where('context_key', $context->businessContext)
            ->where('status', 'uncertain')->first(['id']);
        if ($outer === null) {
            return ExecutionEvidence::uncertain($now, 'session-direct-attempt-unavailable');
        }
        $inner = DB::table('execution_attempts')->where('owner', 'security')->where('operation', $this->identity())
            ->where('context_key', $this->intent->account->value)->where('request_key', 'approval:'.$attempt->value)
            ->first(['id', 'status', 'completed_at', 'outcome_key']);
        if ($inner?->status === 'uncertain') {
            return ExecutionEvidence::uncertain($now, 'session-direct-inner-unresolved');
        }
        if ($inner?->status === 'committed' && is_string($inner->id) && is_string($inner->completed_at)
            && is_string($inner->outcome_key) && $inner->outcome_key === $inner->id
            && $this->exactHistoryExists($inner->id)) {
            $at = CarbonImmutable::parse($inner->completed_at);

            return ExecutionEvidence::success($at, $at, $inner->id);
        }
        if ($inner !== null || DB::table('mandatory_audit')->where('attempt_id', $attempt->value)->exists()
            || DB::table('durable_outbox')->where('attempt_id', $attempt->value)->exists()) {
            return ExecutionEvidence::unauthorizedMutation($now, 'session-direct-evidence-mismatch');
        }

        return ExecutionEvidence::noSuccess($now, 'session-direct-no-commit');
    }

    /** @param array<string,mixed> $payload */
    private function assertCurrentRequest(ApprovalResolutionContext $context, array $payload): void
    {
        SecurityChangeFence::assertHeld();
        $this->assertPayloadAndBoundary($context, $payload);
        if ($context->actorReference !== $this->requester->value) {
            throw new ApprovalSecureError;
        }
        $current = $this->currentRequesterContext($context, $context->actorReference);
        if ($current === null || $current->roleReferences !== $context->roleReferences
            || $current->facts !== $context->facts || $current->protectedOwner !== $context->protectedOwner) {
            throw new ApprovalSecureError;
        }
    }

    /** @param array<string,mixed> $payload */
    private function assertPayloadAndBoundary(ApprovalResolutionContext $context, array $payload): void
    {
        if (! $this->matchesBoundary($context)) {
            throw new ApprovalSecureError;
        }
        try {
            $this->intent->assertPayloadMatches($payload);
        } catch (InvalidArgumentException) {
            throw new ApprovalSecureError;
        }
    }

    private function matchesBoundary(ApprovalResolutionContext $context): bool
    {
        return $context->operation === $this->identity() && $context->targetReference === $this->intent->account->value
            && $context->accountContext === $this->workingContext->type
            && $context->businessContext === $this->workingContext->id->value
            && ($context->governingEntity ?: $context->businessContext) === $this->workingContext->id->value
            && $context->beneficiaryReferences === [$this->intent->account->value]
            && ($context->facts['target_count'] ?? null) === count($this->intent->targets);
    }

    private static function securityRequestKey(string $approvalAttempt): string
    {
        return 'approval:'.$approvalAttempt;
    }

    private function canonicalAttemptId(string $attemptId): string
    {
        try {
            return CanonicalIdentifier::fromString($attemptId)->value;
        } catch (InvalidArgumentException) {
            throw new ApprovalSecureError;
        }
    }

    private function exactHistoryExists(string $securityAttempt): bool
    {
        $history = DB::table('session_security_history')->where('attempt_id', $securityAttempt)->orderBy('session_id')->get();
        if ($history->count() !== count($this->intent->targets)) {
            return false;
        }
        $targets = [];
        $revoked = [];
        foreach ($this->intent->targets as $index => $target) {
            $row = $history->get($index);
            if ($row === null || $row->session_id !== $target->session->value || $row->account_id !== $this->intent->account->value
                || $row->operation !== $this->identity() || $row->reason !== $this->intent->reason
                || ! is_int($row->actual_generation) || $row->expected_generation !== $target->generation) {
                return false;
            }
            $targets[] = ['session' => $row->session_id, 'outcome' => $row->outcome,
                'expected_generation' => $target->generation, 'actual_generation' => $row->actual_generation];
            if ($row->outcome === 'revoked') {
                $revoked[] = $row->session_id;
            }
        }
        $events = DB::table('durable_outbox')->where('attempt_id', $securityAttempt);
        if ($events->count() !== count($revoked)) {
            return false;
        }
        $actual = $events->where('owner', 'security')->where('event', SessionAdministrationEventCapture::EVENT)
            ->where('payload->operation', $this->identity())->where('payload->account', $this->intent->account->value)
            ->selectRaw("payload->>'session' AS session_id")->orderBy('session_id')->pluck('session_id')->all();

        return $actual === $revoked && DB::table('mandatory_audit')->where('attempt_id', $securityAttempt)
            ->whereRaw("facts->'targets' = CAST(? AS jsonb)", [json_encode($targets, JSON_THROW_ON_ERROR)])->exists();
    }
}
