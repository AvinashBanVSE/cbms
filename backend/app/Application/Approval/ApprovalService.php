<?php

declare(strict_types=1);

namespace App\Application\Approval;

use App\Application\Execution\AttemptReconciler;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Security\SessionAdministrationIntent;
use App\Application\Security\SessionAdministrationOperation;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Central Approval coordinator. Domain validation and mutation remain with the supplied operation contract.
 *
 * @phpstan-type RequestRow object{id:string, operation:string, state:string, execution_control:string, current_stage:int, current_stage_key:string, target_reference:string, requester_reference:string, beneficiary_references:string, business_context:string, account_context:string, governing_entity:string, request_key:string, request_fingerprint:string, payload_hash:string, frozen_payload:string, frozen_contract:string, frozen_requirements:string, valid_from:string, valid_until:string, execution_attempt_id:?string}
 * @phpstan-type StageRow object{id:string, qualified_key:string, ordinal:int, required_count:int, status:string, mode:string, reviewer_constraint:string, stage_id:string}
 * @phpstan-type TerminalRow object{id:string, candidate_state:string, actor_reference:string, reason:string, effective_at:string}
 * @phpstan-type CandidateRow object{id:string, stage_id:string, reviewer_reference:string, status:string}
 */
final class ApprovalService
{
    public function __construct(
        private readonly ApprovalPolicyResolver $policies,
        private readonly ExecutionTransaction $execution,
        private readonly AttemptReconciler $reconciler,
        private readonly ApprovalOperationRegistry $operations = new ApprovalOperationRegistry,
    ) {}

    /** @param iterable<ApprovalPolicy> $policies */
    public function submit(ApprovalRequestInput $input, ApprovalOperationContract $operation, iterable $policies): ApprovalSubmission
    {
        if ($input->context->operation !== $operation->identity()) {
            throw new InvalidArgumentException('Approval operation binding is unavailable.');
        }
        if ($input->creatorReference !== $input->context->actorReference) {
            throw new ApprovalSecureError;
        }
        $this->assertRegisteredOperation($operation, $input->context);
        $this->assertValidityWindow($input->validFrom, $input->validUntil, CarbonImmutable::now());
        /** @var list<ApprovalPolicy> $suppliedPolicies */
        $suppliedPolicies = array_values(is_array($policies) ? $policies : iterator_to_array($policies));
        $operation->validateRequest($input->context, $input->payload);
        $effectKeys = $this->effectKeys($operation, $input->context, $input->payload);
        $parameters = $this->operations->conditionParameters($operation->identity());
        $resolution = $this->policies->resolve($input->context, $suppliedPolicies, $parameters);

        $binding = $resolution->required && ! $input->context->protectedOwner ? $operation->reviewerBinding() : null;
        /** @var list<ApprovalStage> $stages */
        $stages = $resolution->stages;
        /** @var array<string,list<array{kind:string,reference:string}>> $stageCandidates */
        $stageCandidates = [];
        foreach ($stages as $stage) {
            if ($input->context->protectedOwner) {
                break;
            }
            /** @var list<array{kind:string,reference:string}> $candidates */
            if ($binding === null) {
                throw new ApprovalSecureError;
            }
            $candidates = $binding->resolveCandidates($stage, $input->context);
            $unique = [];
            foreach ($candidates as $candidate) {
                if ($candidate['kind'] !== 'user' || $candidate['reference'] === '') {
                    throw new InvalidArgumentException('Reviewer binding did not resolve individual candidates.');
                }
                if ($candidate['reference'] === $input->context->actorReference
                    || in_array($candidate['reference'], $input->context->beneficiaryReferences, true)) {
                    continue;
                }
                $unique[$candidate['reference']] = ['kind' => 'user', 'reference' => $candidate['reference']];
            }
            $stage->validateCandidateCount(count($unique));
            $stageCandidates[$stage->qualifiedKey()] = array_values($unique);
        }
        if (! $input->context->protectedOwner) {
            $this->validateStageFeasibility($stages, $stageCandidates);
        }

        $id = CanonicalIdentifier::generate()->value;
        $payloadHash = hash('sha256', json_encode($input->payload, JSON_THROW_ON_ERROR));
        $requestFingerprint = $this->requestFingerprint($input, $operation, $payloadHash, $resolution, $effectKeys);
        $policySignature = $this->policySignature($resolution);
        try {
            /** @var ApprovalSubmission $submission */
            $submission = DB::transaction(function () use ($input, $operation, $parameters, $stages, $stageCandidates, $id, $payloadHash, $requestFingerprint, $policySignature, $effectKeys): ApprovalSubmission {
                // Every policy writer uses this same applicability fence. This makes the
                // resolution and the frozen evidence one serializable decision, including a
                // newly-created higher-precedence policy.
                $operation->acquireEffectFence();
                ApprovalPolicyStore::lockApplicability($input->context->accountContext, $input->context->businessContext, $input->context->operation);
                $this->lockEffectKeys($effectKeys);
                $current = $this->currentWriter($operation, $input->context);
                if ($current->roleReferences !== $input->context->roleReferences) {
                    throw new ApprovalSecureError;
                }
                $currentPolicies = (new ApprovalPolicyStore)->currentForContext($current);
                $currentResolution = $this->policies->resolve($current, $currentPolicies, $parameters);
                if ($this->policySignature($currentResolution) !== $policySignature) {
                    throw new ApprovalSecureError;
                }
                $this->assertNoUnresolvedIntent($operation, $input->context, $input->payload, null, $effectKeys);
                $resolution = $currentResolution;
                if (! $resolution->required || $input->context->protectedOwner) {
                    return ApprovalSubmission::noRequest($resolution, $input->context->protectedOwner);
                }
                $operation->validateRequest($input->context, $input->payload);
                $now = now();
                $governingEntity = $input->context->governingEntity !== ''
                    ? $input->context->governingEntity
                    : $input->context->businessContext;
                $request = [
                    'id' => $id, 'request_key' => $input->requestKey,
                    'governing_entity' => $governingEntity,
                    'account_context' => $input->context->accountContext, 'business_context' => $input->context->businessContext,
                    'operation' => $operation->identity(), 'target_reference' => $input->context->targetReference,
                    'requester_reference' => $input->context->actorReference,
                    'beneficiary_references' => json_encode($input->context->beneficiaryReferences, JSON_THROW_ON_ERROR),
                    'frozen_payload' => json_encode($input->payload, JSON_THROW_ON_ERROR), 'payload_hash' => $payloadHash,
                    'frozen_requirements' => json_encode($this->frozenRequirements($resolution), JSON_THROW_ON_ERROR),
                    'frozen_candidates' => json_encode($stageCandidates, JSON_THROW_ON_ERROR),
                    'frozen_contract' => json_encode(['identity' => $operation->identity(), 'version' => $operation->version(), 'permission' => $operation->permissionReference(),
                        'target' => $input->context->targetReference, 'account_context' => $input->context->accountContext,
                        'business_context' => $input->context->businessContext, 'governing_entity' => $governingEntity,
                        'role_references' => $input->context->roleReferences, 'effect_keys' => $effectKeys,
                        'request_key' => $input->requestKey, 'payload_hash' => $payloadHash, 'request_fingerprint' => $requestFingerprint,
                        'policy_signature' => $policySignature], JSON_THROW_ON_ERROR),
                    'request_fingerprint' => $requestFingerprint,
                    'valid_from' => $input->validFrom, 'valid_until' => $input->validUntil, 'state' => ApprovalRequestState::PENDING->value,
                    'execution_control' => ApprovalExecutionControl::READY->value,
                    'current_stage' => $stages[0]->ordinal, 'current_stage_key' => $stages[0]->qualifiedKey(), 'created_at' => $now, 'updated_at' => $now,
                ];
                DB::table('approval_requests')->insert($request);
                foreach ($stages as $stage) {
                    $stageId = CanonicalIdentifier::generate()->value;
                    DB::table('approval_request_stages')->insert([
                        'id' => $stageId, 'request_id' => $id, 'stage_key' => $stage->key, 'ordinal' => $stage->ordinal,
                        'policy_id' => $stage->policyId, 'policy_version' => $stage->policyVersion, 'qualified_key' => $stage->qualifiedKey(),
                        'required_count' => $stage->requiredCount, 'status' => 'pending',
                        'mode' => $stage->mode, 'reviewer_constraint' => $stage->reviewerConstraint,
                        'frozen_candidates' => json_encode($stageCandidates[$stage->qualifiedKey()], JSON_THROW_ON_ERROR),
                    ]);
                    foreach ($stageCandidates[$stage->qualifiedKey()] as $candidate) {
                        DB::table('approval_request_candidates')->insert([
                            'id' => CanonicalIdentifier::generate()->value, 'request_id' => $id, 'stage_id' => $stageId,
                            'reviewer_reference' => $candidate['reference'], 'reviewer_kind' => 'user', 'status' => 'frozen',
                        ]);
                    }
                }
                $this->event($id, 'submitted', null, ApprovalRequestState::PENDING, $input->creatorReference, $now, ['policy_versions' => $this->frozenRequirements($resolution)]);

                return ApprovalSubmission::request($id, $resolution);
            }, 3);
        } catch (QueryException) {
            throw new ApprovalSecureError;
        }

        return $submission;
    }

    public function decide(string $requestId, string $reviewerReference, ApprovalDecision $decision, ApprovalOperationContract $operation, ApprovalResolutionContext $context): ApprovalRequestState
    {
        $this->assertRegisteredOperation($operation, $context);

        return DB::transaction(function () use ($requestId, $reviewerReference, $decision, $operation, $context): ApprovalRequestState {
            $operation->acquireEffectFence();
            ApprovalPolicyStore::lockApplicability($context->accountContext, $context->businessContext, $context->operation);
            /** @var RequestRow|null $request */
            $request = DB::table('approval_requests')->where('id', $requestId)->lockForUpdate()->first();
            if ($request === null || $request->state !== ApprovalRequestState::PENDING->value
                || $request->execution_control !== ApprovalExecutionControl::READY->value) {
                throw new ApprovalSecureError;
            }
            $this->assertRequestBinding($request, $operation, $context);
            $now = CarbonImmutable::now();
            if (! $this->withinValidity($request, $now)) {
                if ($now->greaterThanOrEqualTo(CarbonImmutable::parse((string) $request->valid_until))) {
                    $effectiveAt = CarbonImmutable::parse((string) $request->valid_until);
                    $this->recordTerminalEvidence($request, ApprovalRequestState::EXPIRED, $context->actorReference, 'expired_at_decision', $effectiveAt);
                    $this->transitionRequest($request, ApprovalRequestState::EXPIRED, $context->actorReference, 'expired_at_decision', $effectiveAt);

                    return ApprovalRequestState::EXPIRED;
                }
                throw new ApprovalSecureError;
            }
            if (! $this->currentRequirementsMatch($request, $operation, $context)) {
                $this->recordTerminalEvidence($request, ApprovalRequestState::INVALIDATED, $context->actorReference, 'current_requirements_changed', $now);
                $this->transitionRequest($request, ApprovalRequestState::INVALIDATED, $context->actorReference, 'current_requirements_changed', $now);

                return ApprovalRequestState::INVALIDATED;
            }
            $binding = $operation->reviewerBinding();
            $revalidation = $this->revalidateCandidatesAndVotes($request, $binding, $context);
            if ($revalidation !== null) {
                return $revalidation;
            }
            /** @var StageRow|null $stage */
            $stage = DB::table('approval_request_stages')->where('request_id', $requestId)
                ->where('qualified_key', $request->current_stage_key)->lockForUpdate()->first();
            if ($stage === null) {
                throw new ApprovalSecureError;
            }
            /** @var StageRow $stage */
            /** @var CandidateRow|null $candidate */
            $candidate = DB::table('approval_request_candidates')->where('stage_id', $stage->id)
                ->where('reviewer_reference', $reviewerReference)->where('status', 'frozen')->first();
            if ($candidate === null || $reviewerReference !== $context->actorReference
                || ! $binding->isEligible($reviewerReference, $context, $request->target_reference, $request->operation)
                || $reviewerReference === $request->requester_reference
                || in_array($reviewerReference, $this->decodeStringList($request->beneficiary_references), true)) {
                throw new ApprovalSecureError;
            }
            $this->assertReviewerConstraint($requestId, $stage, $reviewerReference);
            try {
                DB::table('approval_request_decisions')->insert([
                    'id' => CanonicalIdentifier::generate()->value, 'request_id' => $requestId, 'stage_id' => $stage->id,
                    'reviewer_reference' => $reviewerReference, 'decision' => $decision->value,
                    'eligibility_fingerprint' => hash('sha256', $reviewerReference.'|'.$request->operation.'|'.$request->target_reference),
                    'facts' => json_encode(['operation' => $request->operation], JSON_THROW_ON_ERROR), 'recorded_at' => now(),
                ]);
            } catch (Throwable) {
                throw new ApprovalSecureError;
            }
            $this->event($requestId, 'decision_recorded', ApprovalRequestState::PENDING, ApprovalRequestState::PENDING,
                $reviewerReference, $now, ['stage' => $stage->qualified_key, 'decision' => $decision->value]);
            if ($decision === ApprovalDecision::REJECT) {
                $this->recordTerminalEvidence($request, ApprovalRequestState::REJECTED, $reviewerReference, 'rejected', $now);
                $this->transitionRequest($request, ApprovalRequestState::REJECTED, $reviewerReference, 'rejected');

                return ApprovalRequestState::REJECTED;
            }
            $approvals = DB::table('approval_request_decisions')->where('stage_id', $stage->id)->where('decision', 'approve')->count();
            $available = DB::table('approval_request_candidates')->where('stage_id', $stage->id)->where('status', 'frozen')->count();
            $stageComplete = $stage->mode === 'all_eligible'
                ? $approvals === $stage->required_count && $approvals === $available
                : $approvals >= $stage->required_count;
            if (! $stageComplete) {
                return ApprovalRequestState::PENDING;
            }
            DB::table('approval_request_stages')->where('id', $stage->id)->update(['status' => 'approved']);
            /** @var list<StageRow> $orderedStages */
            $orderedStages = DB::table('approval_request_stages')->where('request_id', $requestId)
                ->orderBy('ordinal')->orderBy('qualified_key')->get()->all();
            /** @var StageRow|null $next */
            $next = null;
            foreach ($orderedStages as $candidateStage) {
                if ($candidateStage->ordinal > $stage->ordinal
                    || ($candidateStage->ordinal === $stage->ordinal && $candidateStage->qualified_key > $stage->qualified_key)) {
                    $next = $candidateStage;
                    break;
                }
            }
            if ($next !== null) {
                DB::table('approval_requests')->where('id', $requestId)->update([
                    'current_stage' => $next->ordinal, 'current_stage_key' => $next->qualified_key, 'updated_at' => now(),
                ]);

                return ApprovalRequestState::PENDING;
            }
            $this->transitionRequest($request, ApprovalRequestState::APPROVED, $reviewerReference, 'quorum_reached');

            return ApprovalRequestState::APPROVED;
        }, 3);
    }

    public function withdraw(string $requestId, ApprovalOperationContract $operation, ApprovalResolutionContext $context): void
    {
        $this->assertRegisteredOperation($operation, $context);
        $this->transitionById($requestId, $operation, $context, ApprovalRequestState::WITHDRAWN, 'withdrawn');
    }

    public function expire(string $requestId, ApprovalOperationContract $operation, ApprovalResolutionContext $context, ?CarbonImmutable $at = null): void
    {
        $this->assertRegisteredOperation($operation, $context);
        $this->transitionById($requestId, $operation, $context, ApprovalRequestState::EXPIRED, 'expired', $at ?? CarbonImmutable::now());
    }

    public function invalidate(string $requestId, ApprovalOperationContract $operation, ApprovalResolutionContext $context, string $reason = 'current_requirements_failed'): void
    {
        $this->assertRegisteredOperation($operation, $context);
        $this->transitionById($requestId, $operation, $context, ApprovalRequestState::INVALIDATED, $reason);
    }

    /** Execute only an Approved request through the existing idempotency and audit envelope. */
    public function execute(string $requestId, ApprovalOperationContract $operation, ApprovalResolutionContext $context, bool $controlledRetry = false): string
    {
        $this->assertRegisteredOperation($operation, $context);
        /** @var RequestRow|null $request */
        $request = DB::table('approval_requests')->where('id', $requestId)->first();
        if ($request === null || $request->state !== ApprovalRequestState::APPROVED->value
            || ! in_array($request->execution_control, [ApprovalExecutionControl::READY->value, ApprovalExecutionControl::RECONCILED->value], true)) {
            throw new ApprovalSecureError;
        }
        $this->assertRequestBinding($request, $operation, $context);
        if (CarbonImmutable::now()->greaterThanOrEqualTo(CarbonImmutable::parse((string) $request->valid_until))) {
            $this->transitionById($requestId, $operation, $context, ApprovalRequestState::EXPIRED, 'expired_at_execution', CarbonImmutable::parse((string) $request->valid_until));
            throw new ApprovalSecureError;
        }
        if ($request->execution_control === ApprovalExecutionControl::RECONCILED->value
            && (! $controlledRetry || ! $this->retryIsAuthorisedByEvidence($request))) {
            throw new ApprovalSecureError;
        }
        $binding = hash('sha256', 'approval-request:'.$requestId);
        try {
            $outcome = DB::transaction(function () use ($requestId, $request, $operation, $context, $binding, $controlledRetry): ?string {
                // Match policy and lifecycle writers: applicability always precedes request locks.
                $operation->acquireEffectFence();
                ApprovalPolicyStore::lockApplicability($context->accountContext, $context->businessContext, $context->operation);
                $frozenPayload = $this->decodePayload($request->frozen_payload);
                $effectKeys = $this->effectKeys($operation, $context, $frozenPayload);
                $this->lockEffectKeys($effectKeys);
                $this->assertNoUnresolvedIntent($operation, $context, $frozenPayload, $request->requester_reference, $effectKeys);
                // Hold the lifecycle row lock outside the execution savepoint. If the
                // mutation response is uncertain, rollback and fencing stay serialized.
                /** @var RequestRow|null $locked */
                $locked = DB::table('approval_requests')->where('id', $requestId)->lockForUpdate()->first();
                if ($locked === null || $locked->state !== ApprovalRequestState::APPROVED->value
                    || $locked->execution_control !== $request->execution_control
                    || $locked->execution_attempt_id !== $request->execution_attempt_id) {
                    throw new ApprovalSecureError;
                }
                if ($locked->execution_control === ApprovalExecutionControl::RECONCILED->value) {
                    $this->boundAttempt($locked, ['aborted']);
                }
                try {
                    $result = $this->execution->execute('Approval', $operation->identity(), $request->business_context, $request->request_key,
                        $request->payload_hash, $context->actorReference, function (string $attemptId) use ($requestId, $operation, $context): ExecutionOutcome {
                            ApprovalPolicyStore::lockApplicability($context->accountContext, $context->businessContext, $context->operation);
                            $this->lockFrozenPolicies($requestId);
                            /** @var RequestRow|null $fresh */
                            $fresh = DB::table('approval_requests')->where('id', $requestId)->lockForUpdate()->first();
                            if ($fresh === null || $fresh->state !== ApprovalRequestState::APPROVED->value
                                || $fresh->execution_control === ApprovalExecutionControl::INTEGRITY_INCIDENT->value
                            || ! in_array($fresh->execution_control, [ApprovalExecutionControl::READY->value, ApprovalExecutionControl::RECONCILED->value], true)
                                || ($fresh->execution_control === ApprovalExecutionControl::RECONCILED->value && $fresh->execution_attempt_id === null)) {
                                throw new InvalidArgumentException('Approval request is no longer executable.');
                            }
                            $this->assertRequestBinding($fresh, $operation, $context);
                            if (! $this->currentRequirementsMatch($fresh, $operation, $context)
                                || ! $this->recordedReviewersRemainEligible($fresh, $operation, $context)) {
                                throw new CurrentApprovalRequirementsChanged;
                            }
                            if (! $this->withinValidity($fresh, CarbonImmutable::now())) {
                                if (CarbonImmutable::now()->greaterThanOrEqualTo(CarbonImmutable::parse((string) $fresh->valid_until))) {
                                    throw new ApprovalExecutionCutoff;
                                }
                                throw new InvalidArgumentException('Approval request is outside its validity window.');
                            }
                            if ($fresh->execution_control === ApprovalExecutionControl::RECONCILED->value
                                && DB::table('approval_request_terminal_events')->where('request_id', $requestId)->exists()) {
                                throw new InvalidArgumentException('Approval request has a terminal execution boundary.');
                            }
                            $payload = $this->decodePayload($fresh->frozen_payload);
                            $operation->revalidate($context, $payload);
                            // This lock and validation are held until the operation contract returns: withdrawal,
                            // expiry, invalidation and relevant policy changes serialize behind the mutation boundary.
                            if (CarbonImmutable::now()->greaterThanOrEqualTo(CarbonImmutable::parse((string) $fresh->valid_until))) {
                                throw new ApprovalExecutionCutoff;
                            }
                            $outcome = $operation->execute($context, $payload, $attemptId);
                            $this->assertRequestBinding($fresh, $operation, $context);
                            $this->transitionRequest($fresh, ApprovalRequestState::COMPLETED, $context->actorReference, 'completed', now(), ['attempt_id' => $attemptId]);

                            return new ExecutionOutcome($outcome->key, [
                                ...$outcome->auditFacts,
                                'approval_request' => $requestId, 'attempt_id' => $attemptId,
                            ]);
                        }, $binding, $controlledRetry);
                    // A long-running writer may cross the deadline while its effects are still reversible.
                    if (CarbonImmutable::now()->greaterThanOrEqualTo(CarbonImmutable::parse((string) $request->valid_until))) {
                        throw new ApprovalExecutionCutoff;
                    }

                    return $result;
                } catch (UncertainExecution) {
                    // A retry savepoint rollback restores the aborted row. Preserve the
                    // second unknown result on that same attempt and exhaust its retry.
                    if ($locked->execution_control === ApprovalExecutionControl::RECONCILED->value) {
                        DB::table('execution_attempts')->where('id', $locked->execution_attempt_id)
                            ->where('status', 'aborted')->update(['status' => 'uncertain', 'retry_count' => 1]);
                    }
                    $attemptId = $this->reconciler->fence('Approval', $operation->identity(), $request->business_context,
                        $request->request_key, $request->payload_hash, $binding, $effectKeys);
                    DB::table('approval_requests')->where('id', $requestId)->update([
                        'execution_control' => ApprovalExecutionControl::UNCERTAIN->value,
                        'execution_attempt_id' => $attemptId, 'updated_at' => now(),
                    ]);
                    DB::table('approval_execution_evidence')->insertOrIgnore([
                        'id' => CanonicalIdentifier::generate()->value, 'request_id' => $requestId, 'attempt_id' => $attemptId,
                        'outcome' => 'uncertain', 'reference' => $locked->execution_control === ApprovalExecutionControl::RECONCILED->value
                            ? 'retry-response-uncertain' : 'execution-response-uncertain', 'effective_at' => now(),
                        'committed_at' => null, 'recorded_at' => now(),
                        'facts' => json_encode(['operation' => $operation->identity()], JSON_THROW_ON_ERROR),
                    ]);

                    return null;
                }
            }, 3);
            if ($outcome === null) {
                throw new ApprovalSecureError;
            }

            return $outcome;
        } catch (ApprovalExecutionCutoff) {
            $this->transitionById($requestId, $operation, $context, ApprovalRequestState::EXPIRED, 'expired_at_execution', CarbonImmutable::parse((string) $request->valid_until));
            throw new ApprovalSecureError;
        } catch (CurrentApprovalRequirementsChanged) {
            $this->transitionById($requestId, $operation, $context, ApprovalRequestState::INVALIDATED, 'current_requirements_changed');
            throw new ApprovalSecureError;
        }
    }

    /** Reconcile without performing a new mutation. Safe retry remains bound to this request. */
    public function reconcile(string $requestId, ApprovalOperationContract $operation, ApprovalResolutionContext $context, bool $retryPermitted = false): ExecutionEvidence
    {
        $this->assertRegisteredOperation($operation, $context);

        return DB::transaction(function () use ($requestId, $operation, $context, $retryPermitted): ExecutionEvidence {
            $operation->acquireEffectFence();
            ApprovalPolicyStore::lockApplicability($context->accountContext, $context->businessContext, $context->operation);
            /** @var RequestRow|null $request */
            $request = DB::table('approval_requests')->where('id', $requestId)->lockForUpdate()->first();
            if ($request === null || $request->execution_control !== ApprovalExecutionControl::UNCERTAIN->value || $request->execution_attempt_id === null) {
                throw new ApprovalSecureError;
            }
            $this->assertRequestBinding($request, $operation, $context);
            $operation->authorizeLifecycle('reconciliation', $context, ApprovalRequestState::from((string) $request->state));
            $attemptId = $this->boundAttempt($request, ['uncertain', 'committed']);
            $payload = $this->decodePayload($request->frozen_payload);
            $requirementsChanged = ! $this->currentRequirementsMatch($request, $operation, $context)
                || ! $this->recordedReviewersRemainEligible($request, $operation, $context);
            $evidence = $operation->authoritativeOutcome($context, $payload, $attemptId);
            if ($retryPermitted && $evidence->outcome === 'uncertain' && $operation instanceof AtomicNoncommitProbe
                && DB::table('execution_attempts')->where('id', $attemptId)->where('status', 'uncertain')
                    ->whereNull('outcome_key')->whereNull('completed_at')->lockForUpdate()->first() !== null
                && ! DB::table('mandatory_audit')->where('attempt_id', $attemptId)->exists()
                && ! DB::table('durable_outbox')->where('attempt_id', $attemptId)->exists()
                && $operation->provesNoncommit($attemptId)) {
                $evidence = ExecutionEvidence::noSuccess(CarbonImmutable::now(), 'atomic-domain-noncommit');
            }
            $retryAuthorized = $retryPermitted && $evidence->outcome === 'no_success'
                && $request->state === ApprovalRequestState::APPROVED->value
                && ! $requirementsChanged
                && $this->withinValidity($request, CarbonImmutable::now())
                && ! DB::table('approval_request_terminal_events')->where('request_id', $request->id)->exists();
            $retryAuthorized = $retryAuthorized && DB::table('execution_attempts')->where('id', $attemptId)->where('retry_count', 0)->exists();
            $this->recordExecutionEvidence($request, $evidence, $retryAuthorized);
            if ($evidence->outcome === 'uncertain') {
                return $evidence;
            }
            if ($evidence->outcome === 'unauthorized_mutation') {
                $incident = CanonicalIdentifier::generate()->value;
                DB::table('approval_integrity_incidents')->insert([
                    'id' => $incident, 'request_id' => $requestId, 'attempt_id' => $request->execution_attempt_id,
                    'kind' => 'unauthorized_mutation', 'status' => 'open', 'evidence' => json_encode(['reference' => $evidence->reference], JSON_THROW_ON_ERROR),
                    'occurred_at' => $evidence->effectiveAt,
                ]);
                DB::table('approval_requests')->where('id', $requestId)->update(['execution_control' => ApprovalExecutionControl::INTEGRITY_INCIDENT->value, 'integrity_incident_id' => $incident, 'updated_at' => now()]);

                return $evidence;
            }
            if ($evidence->outcome === 'success') {
                // A current policy/reviewer change is prospective. It cannot undo a
                // proven authorized commit that occurred before that change.
                if ($evidence->committedAt === null || ! $this->withinValidity($request, $evidence->committedAt)
                    || $this->terminalEventBefore($request->id, $evidence->committedAt)) {
                    $this->recordIntegrityIncident($request, $evidence, 'success_outside_authorized_boundary');

                    return $evidence;
                }
                $this->reconciler->recordCommitted($attemptId, 'Approval', $operation->identity(), $context->actorReference, $request->business_context, 'reconciled:'.$evidence->reference);
                if (in_array($request->state, [ApprovalRequestState::APPROVED->value], true)) {
                    $this->transitionRequest($request, ApprovalRequestState::COMPLETED, $context->actorReference, 'reconciled_completed', $evidence->effectiveAt, ['reference' => $evidence->reference]);
                }

                return $evidence;
            }
            $this->reconciler->proveNoncommit($attemptId, static fn (): bool => false, hash('sha256', 'approval-request:'.$requestId));
            if ($evidence->outcome !== 'success' && CarbonImmutable::now()->greaterThanOrEqualTo(CarbonImmutable::parse((string) $request->valid_until))) {
                $this->recordTerminalEvidence($request, ApprovalRequestState::EXPIRED, $context->actorReference, 'reconciled_expired', CarbonImmutable::parse((string) $request->valid_until));
            }
            if ($evidence->outcome === 'definitive_failure') {
                // Definitive failure competes with expiry/withdrawal/invalidation by
                // authoritative effective time, not by whichever writer arrived first.
                $this->recordTerminalEvidence($request, ApprovalRequestState::EXECUTION_FAILED, $context->actorReference, 'execution_failed', $evidence->effectiveAt);
            }
            if ($requirementsChanged && ! DB::table('approval_request_terminal_events')->where('request_id', $request->id)
                ->where('candidate_state', ApprovalRequestState::INVALIDATED->value)->exists()) {
                // Neither the proof timestamp nor observation time establishes when authority was lost.
                // Preserve known terminal causes and block classification until authoritative ordering exists.
                $this->recordIntegrityIncident($request, $evidence, 'unverified_invalidation_order');

                return $evidence;
            }
            $terminal = $this->firstTerminalEvent($request->id);
            if ($terminal !== null) {
                $this->finalizeTerminalEvidence($request, $terminal);
            } elseif ($this->hasAmbiguousTerminalOrder($request->id)) {
                $this->recordTerminalOrderingIncident($request, $evidence);
            } elseif ($evidence->outcome === 'no_success') {
                // RECONCILED is an execution-control condition only; it is not a Request state.
                DB::table('approval_requests')->where('id', $requestId)->update(['execution_control' => ApprovalExecutionControl::RECONCILED->value, 'updated_at' => now()]);
            }

            return $evidence;
        }, 3);
    }

    /**
     * Execute an eligible direct operation when current policy requires no approval or protected Owner authority applies.
     *
     * @param  array<string,mixed>  $payload
     */
    public function executeDirect(ApprovalResolutionContext $context, string $key, array $payload, bool $controlledRetry = false): string
    {
        try {
            $operation = $this->operations->get($context->operation);
        } catch (InvalidArgumentException) {
            throw new ApprovalSecureError;
        }
        if ($context->operation !== $operation->identity()) {
            throw new ApprovalSecureError;
        }
        $this->assertRegisteredOperation($operation, $context);

        $effectKeys = $this->effectKeys($operation, $context, $payload);
        $fingerprint = $this->directIntentFingerprint($operation, $context, $payload);
        $requestBinding = hash('sha256', 'direct-attempt:'.$fingerprint);

        $outcome = DB::transaction(function () use ($operation, $context, $key, $payload, $fingerprint, $requestBinding, $effectKeys, $controlledRetry): ?string {
            $operation->acquireEffectFence();
            ApprovalPolicyStore::lockApplicability($context->accountContext, $context->businessContext, $context->operation);
            $this->lockEffectKeys($effectKeys);
            $this->assertNoUnresolvedIntent($operation, $context, $payload, null, $effectKeys);
            $current = $this->currentWriter($operation, $context);
            if (! $current->protectedOwner) {
                $currentPolicies = (new ApprovalPolicyStore)->currentForContext($current);
                if ($this->policies->resolve($current, $currentPolicies, $this->operations->conditionParameters($operation->identity()))->required) {
                    throw new ApprovalSecureError;
                }
            }
            $context = $current;

            $operation->validateRequest($context, $payload);
            if ($controlledRetry && ! DB::table('execution_attempts')->where('owner', 'Approval')
                ->where('operation', $operation->identity())->where('context_key', $context->businessContext)
                ->where('request_key', $key)->where('fingerprint', $fingerprint)->where('request_binding', $requestBinding)
                ->where('status', 'aborted')->where('retry_count', 0)->exists()) {
                throw new ApprovalSecureError;
            }

            try {
                return $this->execution->execute('Approval', $operation->identity(), $context->businessContext, $key, $fingerprint,
                    $context->actorReference, function (string $attemptId) use ($operation, $context, $payload): ExecutionOutcome {
                        $operation->revalidate($context, $payload);
                        $outcome = $operation->execute($context, $payload, $attemptId);

                        return new ExecutionOutcome($outcome->key, [
                            ...$outcome->auditFacts,
                            'protected_owner_direct_authority' => $context->protectedOwner,
                            'attempt_id' => $attemptId,
                        ]);
                    }, $requestBinding, controlledRetry: $controlledRetry);
            } catch (UncertainExecution) {
                $attemptId = $this->reconciler->fence('Approval', $operation->identity(), $context->businessContext, $key,
                    $fingerprint, $requestBinding, $effectKeys);
                if ($controlledRetry) {
                    DB::table('execution_attempts')->where('id', $attemptId)->where('status', 'aborted')
                        ->update(['status' => 'uncertain', 'retry_count' => 1]);
                }

                return null;
            }
        }, 3);
        if ($outcome === null) {
            throw new ApprovalSecureError;
        }

        return $outcome;
    }

    /**
     * Reconcile an uncertain direct attempt using the operation's authoritative domain evidence.
     * A successful result is recorded as committed; only proven noncommit permits controlled retry.
     *
     * @param  array<string,mixed>  $payload
     */
    public function reconcileDirect(string $key, ApprovalOperationContract $operation, ApprovalResolutionContext $context,
        array $payload, bool $retryPermitted = false): ExecutionEvidence
    {
        return DB::transaction(function () use ($key, $operation, $context, $payload, $retryPermitted): ExecutionEvidence {
            $this->assertRegisteredOperation($operation, $context);
            $operation->acquireEffectFence();
            ApprovalPolicyStore::lockApplicability($context->accountContext, $context->businessContext, $context->operation);
            $effectKeys = $this->effectKeys($operation, $context, $payload);
            $fingerprint = $this->directIntentFingerprint($operation, $context, $payload);
            $requestBinding = hash('sha256', 'direct-attempt:'.$fingerprint);
            $attempt = DB::table('execution_attempts')->where('owner', 'Approval')->where('operation', $operation->identity())
                ->where('context_key', $context->businessContext)->where('request_key', $key)
                ->where('fingerprint', $fingerprint)->where('status', 'uncertain')->lockForUpdate()->first();
            if ($attempt === null || ! is_string($attempt->id) || $attempt->request_binding !== $requestBinding
                || ! $operation instanceof DirectExecutionOutcome) {
                throw new ApprovalSecureError;
            }
            $current = $this->currentWriter($operation, $context);
            $operation->validateRequest($current, $payload);
            try {
                $attemptId = CanonicalIdentifier::fromString($attempt->id);
            } catch (InvalidArgumentException) {
                throw new ApprovalSecureError;
            }
            $evidence = $operation->directOutcome($current, $payload, $attemptId);
            if ($evidence->outcome === 'uncertain') {
                return $evidence;
            }
            if ($evidence->outcome === 'success') {
                if ($evidence->committedAt === null) {
                    throw new ApprovalSecureError;
                }
                $this->reconciler->recordCommitted($attempt->id, 'Approval', $operation->identity(),
                    $current->actorReference, $context->businessContext, 'reconciled:'.$evidence->reference);

                return $evidence;
            }
            if ($evidence->outcome === 'no_success' && $retryPermitted && $operation instanceof AtomicNoncommitProbe
                && $operation->provesNoncommit($attempt->id)) {
                $this->reconciler->proveNoncommit($attempt->id, static fn (): bool => false, $requestBinding);
                $this->lockEffectKeys($effectKeys);
            }

            return $evidence;
        }, 3);
    }

    /** @return array<string,mixed> */
    private function frozenRequirements(ApprovalResolution $resolution): array
    {
        /** @var list<ApprovalPolicy> $policies */
        $policies = $resolution->policies;
        /** @var list<ApprovalStage> $stages */
        $stages = $resolution->stages;

        return [
            'policies' => array_map(static fn (ApprovalPolicy $policy): array => [
                'id' => $policy->id, 'version' => $policy->version, 'state' => $policy->state->value,
                'governing_entity' => $policy->governingEntity, 'account_context' => $policy->accountContext,
                'business_context' => $policy->businessContext, 'source' => $policy->source->value,
                'subject_reference' => $policy->subjectReference, 'operation' => $policy->operation,
                'target_boundary' => $policy->targetBoundary, 'condition_joiner' => $policy->conditionJoiner,
                'conditions' => array_map(static fn (ApprovalCondition $condition): array => [
                    'key' => $condition->key, 'type' => $condition->type->value, 'operator' => $condition->operator->value,
                    'expected' => $condition->expected, 'joiner' => $condition->joiner,
                ], $policy->conditions), 'provenance' => $policy->provenance,
            ], $policies),
            'stages' => array_map(static fn (ApprovalStage $stage): array => [
                'policy_id' => $stage->policyId, 'policy_version' => $stage->policyVersion, 'qualified_key' => $stage->qualifiedKey(),
                'key' => $stage->key, 'ordinal' => $stage->ordinal, 'required_count' => $stage->requiredCount,
                'mode' => $stage->mode, 'reviewer_constraint' => $stage->reviewerConstraint,
                'reviewer_selectors' => $stage->reviewerSelectors,
            ], $stages),
        ];
    }

    /** @param array<string,mixed> $payload
     * @param  non-empty-list<string>  $effectKeys
     */
    private function assertNoUnresolvedIntent(ApprovalOperationContract $operation, ApprovalResolutionContext $context,
        array $payload, ?string $requester, array $effectKeys): void
    {
        $sessionOperation = SessionAdministrationOperation::tryFrom($operation->identity());
        if ($sessionOperation !== null) {
            $effect = SessionAdministrationIntent::fromPayload($sessionOperation, $payload);
            if ($effect->account->value !== $context->targetReference || $this->normalizeEffectKeys($effect->effectKeys()) !== $effectKeys) {
                throw new ApprovalSecureError;
            }
            $operations = array_map(static fn (SessionAdministrationOperation $value): string => $value->value, SessionAdministrationOperation::cases());
            $unresolvedRequests = DB::table('approval_requests')->whereIn('operation', $operations)
                ->where('target_reference', $context->targetReference)
                ->whereIn('execution_control', [ApprovalExecutionControl::UNCERTAIN->value, ApprovalExecutionControl::INTEGRITY_INCIDENT->value])
                ->orderBy('id')->lockForUpdate()->get(['operation', 'frozen_payload']);
            foreach ($unresolvedRequests as $request) {
                try {
                    if (! is_string($request->frozen_payload) || ! is_string($request->operation)) {
                        throw new ApprovalSecureError;
                    }
                    $frozen = SessionAdministrationIntent::fromPayload(SessionAdministrationOperation::from($request->operation), $this->decodePayload($request->frozen_payload));
                } catch (Throwable) {
                    throw new ApprovalSecureError;
                }
                if ($frozen->overlaps($effect)) {
                    throw new ApprovalSecureError;
                }
            }
            $this->assertNoUnresolvedEffectOverlap($effectKeys);

            return;
        }
        $this->assertNoUnresolvedEffectOverlap($effectKeys);
        $unresolved = DB::table('approval_requests')->where('operation', $context->operation)
            ->where('account_context', $context->accountContext)->where('business_context', $context->businessContext)
            ->where('requester_reference', $requester ?? $context->actorReference)->where('target_reference', $context->targetReference)
            ->whereIn('execution_control', [ApprovalExecutionControl::UNCERTAIN->value, ApprovalExecutionControl::INTEGRITY_INCIDENT->value])
            ->whereRaw('frozen_payload = CAST(? AS jsonb)', [json_encode($payload, JSON_THROW_ON_ERROR)])
            ->orderBy('id')->lockForUpdate()->first(['id']);
        $directFingerprint = $this->directIntentFingerprint($operation, $context, $payload, $requester);
        $unresolvedDirectAttempt = DB::table('execution_attempts')->where('owner', 'Approval')
            ->where('operation', $operation->identity())->where('context_key', $context->businessContext)
            ->where('fingerprint', $directFingerprint)->where('status', 'uncertain')->exists();
        if ($unresolved !== null || $unresolvedDirectAttempt) {
            throw new ApprovalSecureError;
        }
    }

    /** Direct owning writers must serialize against unresolved approved effects too.
     *
     * @param  non-empty-list<string>  $effects
     */
    public function assertEffectsAvailable(array $effects): void
    {
        $keys = $this->normalizeEffectKeys($effects);
        $this->lockEffectKeys($keys);
        $this->assertNoUnresolvedEffectOverlap($keys);
    }

    /** The owner has authenticated the requester and checked current disclosure authority. */
    public function replayCompleted(string $id, ApprovalOperationContract $operation, ApprovalResolutionContext $context): string
    {
        $this->assertRegisteredOperation($operation, $context);
        $operation->acquireEffectFence();
        ApprovalPolicyStore::lockApplicability($context->accountContext, $context->businessContext, $context->operation);
        /** @var RequestRow|null $request */
        $request = DB::table('approval_requests')->where('id', $id)->lockForUpdate()->first();
        if ($request === null || $request->state !== ApprovalRequestState::COMPLETED->value
            || $request->requester_reference !== $context->actorReference
            || $request->execution_control === ApprovalExecutionControl::INTEGRITY_INCIDENT->value) {
            throw new ApprovalSecureError;
        }
        $this->assertRequestBinding($request, $operation, $context);
        if (! $this->currentRequirementsMatch($request, $operation, $context)
            || ! $this->recordedReviewersRemainEligible($request, $operation, $context)) {
            throw new ApprovalSecureError;
        }
        $attempt = $this->boundAttempt($request, ['committed']);
        $evidence = $operation->authoritativeOutcome($context, $this->decodePayload($request->frozen_payload), $attempt);
        if ($evidence->outcome !== 'success') {
            throw new ApprovalSecureError;
        }

        return $evidence->reference;
    }

    /**
     * Resolve by the frozen request identity before trusting any mutable attempt link.
     *
     * @param  RequestRow  $request
     * @param  non-empty-list<string>  $states
     */
    private function boundAttempt(object $request, array $states): string
    {
        $attempt = DB::table('execution_attempts')->where('owner', 'Approval')->where('operation', $request->operation)
            ->where('context_key', $request->business_context)->where('request_key', $request->request_key)
            ->where('fingerprint', $request->payload_hash)->where('request_binding', hash('sha256', 'approval-request:'.$request->id))
            ->whereIn('status', $states)->lockForUpdate()->value('id');
        if (! is_string($attempt) || ($request->execution_attempt_id !== null && $attempt !== $request->execution_attempt_id)) {
            throw new ApprovalSecureError;
        }

        return $attempt;
    }

    /** @param non-empty-list<string> $effectKeys */
    private function assertNoUnresolvedEffectOverlap(array $effectKeys): void
    {
        $requests = DB::table('approval_requests')
            ->whereIn('execution_control', [ApprovalExecutionControl::UNCERTAIN->value, ApprovalExecutionControl::INTEGRITY_INCIDENT->value])
            ->orderBy('id')->lockForUpdate()->get(['operation', 'target_reference', 'frozen_payload', 'frozen_contract']);
        foreach ($requests as $request) {
            try {
                if (! is_string($request->frozen_contract) || ! is_string($request->operation)) {
                    throw new ApprovalSecureError;
                }
                /** @var array<string,mixed> $contract */
                $contract = json_decode($request->frozen_contract, true, flags: JSON_THROW_ON_ERROR);
                $sessionOperation = SessionAdministrationOperation::tryFrom($request->operation);
                if ($sessionOperation !== null) {
                    if (! is_string($request->frozen_payload)) {
                        throw new ApprovalSecureError;
                    }
                    $sessionEffect = SessionAdministrationIntent::fromPayload($sessionOperation, $this->decodePayload($request->frozen_payload));
                    if ($sessionEffect->account->value !== $request->target_reference) {
                        throw new ApprovalSecureError;
                    }
                    $priorKeys = $this->normalizeEffectKeys($sessionEffect->effectKeys());
                    if (! array_key_exists('effect_keys', $contract)
                        || $this->normalizeEffectKeys($contract['effect_keys']) !== $priorKeys) {
                        throw new ApprovalSecureError;
                    }
                } else {
                    if (! array_key_exists('effect_keys', $contract)) {
                        throw new ApprovalSecureError;
                    }
                    $priorKeys = $this->normalizeEffectKeys($contract['effect_keys']);
                }
            } catch (Throwable) {
                // Historical uncertainty without an exact footprint cannot prove disjointness.
                throw new ApprovalSecureError;
            }
            if (array_intersect($effectKeys, $priorKeys) !== []) {
                throw new ApprovalSecureError;
            }
        }
        // Direct domain writers retain their own attempt identity, but share the same effect locks.
        $attempts = DB::table('execution_attempts')->where('status', 'uncertain')
            ->where(fn (Builder $query) => $query->where('owner', 'Approval')->orWhereNotNull('effect_keys'))
            ->orderBy('id')->lockForUpdate()->get(['effect_keys']);
        foreach ($attempts as $attempt) {
            try {
                $priorKeys = $this->normalizeEffectKeys(is_string($attempt->effect_keys)
                    ? json_decode($attempt->effect_keys, true, flags: JSON_THROW_ON_ERROR) : null);
            } catch (Throwable) {
                throw new ApprovalSecureError;
            }
            if (array_intersect($effectKeys, $priorKeys) !== []) {
                throw new ApprovalSecureError;
            }
        }
    }

    /** @param array<string,mixed> $payload
     * @return non-empty-list<string>
     */
    private function effectKeys(ApprovalOperationContract $operation, ApprovalResolutionContext $context, array $payload): array
    {
        try {
            $keys = $operation->effectKeys($context, $this->canonicalEffectPayload($payload));
        } catch (Throwable) {
            throw new ApprovalSecureError;
        }

        return $this->normalizeEffectKeys($keys);
    }

    /** @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function canonicalEffectPayload(array $payload): array
    {
        $canonical = json_decode($this->canonicalJson($payload), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($canonical)) {
            throw new ApprovalSecureError;
        }

        /** @var array<string,mixed> $canonical */
        return $canonical;
    }

    /** @return non-empty-list<string> */
    private function normalizeEffectKeys(mixed $keys): array
    {
        if (! is_array($keys) || ! array_is_list($keys) || $keys === []) {
            throw new ApprovalSecureError;
        }
        foreach ($keys as $key) {
            if (! is_string($key) || preg_match('/^[a-f0-9]{64}$/D', $key) !== 1) {
                throw new ApprovalSecureError;
            }
        }
        if (count($keys) !== count(array_unique($keys))) {
            throw new ApprovalSecureError;
        }
        sort($keys, SORT_STRING);

        return $keys;
    }

    /** @param non-empty-list<string> $effectKeys */
    private function lockEffectKeys(array $effectKeys): void
    {
        foreach ($effectKeys as $effectKey) {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['approval-effect:'.$effectKey]);
        }
    }

    /** Re-read the writer under the effect and policy locks, including protected direct authority. */
    private function currentWriter(ApprovalOperationContract $operation, ApprovalResolutionContext $context): ApprovalResolutionContext
    {
        $current = $operation->currentRequesterContext($context, $context->actorReference);
        if ($current === null || $current->actorReference !== $context->actorReference
            || $current->accountContext !== $context->accountContext || $current->businessContext !== $context->businessContext
            || $current->operation !== $context->operation || $current->targetReference !== $context->targetReference
            || $current->beneficiaryReferences !== $context->beneficiaryReferences
            || $current->governingEntity !== ($context->governingEntity !== '' ? $context->governingEntity : $context->businessContext)
            || $current->protectedOwner !== $context->protectedOwner
            || $this->canonicalJson($current->facts) !== $this->canonicalJson($context->facts)) {
            throw new ApprovalSecureError;
        }

        return $current;
    }

    private function assertRegisteredOperation(ApprovalOperationContract $operation, ?ApprovalResolutionContext $context = null): void
    {
        try {
            $this->operations->assertRegistered($operation, $context);
        } catch (InvalidArgumentException) {
            throw new ApprovalSecureError;
        }
    }

    /** @param array<string,mixed> $payload */
    private function directIntentFingerprint(ApprovalOperationContract $operation, ApprovalResolutionContext $context,
        array $payload, ?string $requester = null): string
    {
        $governingEntity = $context->governingEntity !== '' ? $context->governingEntity : $context->businessContext;

        return hash('sha256', $this->canonicalJson([
            $operation->identity(), $operation->version(), $operation->permissionReference(),
            $requester ?? $context->actorReference, $context->accountContext, $context->businessContext,
            $governingEntity, $context->targetReference, $context->beneficiaryReferences, $payload,
        ]));
    }

    /** @param non-empty-list<string> $effectKeys */
    private function requestFingerprint(ApprovalRequestInput $input, ApprovalOperationContract $operation, string $payloadHash,
        ApprovalResolution $resolution, array $effectKeys): string
    {
        $governingEntity = $input->context->governingEntity !== ''
            ? $input->context->governingEntity
            : $input->context->businessContext;

        return hash('sha256', json_encode([
            'operation' => $operation->identity(), 'version' => $operation->version(), 'permission' => $operation->permissionReference(),
            'actor' => $input->context->actorReference, 'governing_entity' => $governingEntity,
            'account_context' => $input->context->accountContext, 'business_context' => $input->context->businessContext,
            'target' => $input->context->targetReference, 'roles' => $input->context->roleReferences,
            'beneficiaries' => $input->context->beneficiaryReferences, 'payload_hash' => $payloadHash, 'effect_keys' => $effectKeys,
            'policy_signature' => $this->policySignature($resolution),
        ], JSON_THROW_ON_ERROR));
    }

    private function policySignature(ApprovalResolution $resolution): string
    {
        return hash('sha256', $this->canonicalJson($this->frozenRequirements($resolution)));
    }

    private function assertValidityWindow(CarbonImmutable $from, CarbonImmutable $until, CarbonImmutable $at): void
    {
        if ($until->lessThanOrEqualTo($from) || $at->lessThan($from) || $at->greaterThanOrEqualTo($until)) {
            throw new InvalidArgumentException('Approval validity window is unavailable.');
        }
    }

    /** @param RequestRow $request */
    private function withinValidity(object $request, CarbonImmutable $at): bool
    {
        return ! $at->lessThan(CarbonImmutable::parse((string) $request->valid_from))
            && $at->lessThan(CarbonImmutable::parse((string) $request->valid_until));
    }

    /** @param RequestRow $request */
    private function assertRequestBinding(object $request, ApprovalOperationContract $operation, ApprovalResolutionContext $context): void
    {
        /** @var array<string,mixed> $contract */
        $contract = json_decode((string) $request->frozen_contract, true, flags: JSON_THROW_ON_ERROR);
        $effectKeys = $this->effectKeys($operation, $context, $this->decodePayload($request->frozen_payload));
        if (! array_key_exists('effect_keys', $contract)
            || $this->normalizeEffectKeys($contract['effect_keys']) !== $effectKeys) {
            throw new ApprovalSecureError;
        }
        $governingEntity = $context->governingEntity !== '' ? $context->governingEntity : $context->businessContext;
        $contractGoverningEntity = array_key_exists('governing_entity', $contract)
            && is_string($contract['governing_entity']) ? $contract['governing_entity'] : null;
        if (($contract['target'] ?? null) !== $request->target_reference
            || ($contract['account_context'] ?? null) !== $request->account_context
            || ($contract['business_context'] ?? null) !== $request->business_context
            || $contractGoverningEntity !== $request->governing_entity
            || $contractGoverningEntity !== $governingEntity) {
            throw new ApprovalSecureError;
        }
        $contractVersion = $contract['version'] ?? null;
        if (! is_int($contractVersion) && ! is_string($contractVersion)) {
            throw new ApprovalSecureError;
        }
        if (($contract['identity'] ?? null) !== $operation->identity() || (int) $contractVersion !== $operation->version()
            || ($contract['permission'] ?? null) !== $operation->permissionReference()
            || $context->operation !== $operation->identity() || $request->operation !== $operation->identity() || $request->target_reference !== $context->targetReference
            || $request->account_context !== $context->accountContext || $request->business_context !== $context->businessContext
            || $request->governing_entity !== ($context->governingEntity !== '' ? $context->governingEntity : $context->businessContext)
            || ($contract['payload_hash'] ?? null) !== $request->payload_hash
            || ($contract['request_key'] ?? null) !== $request->request_key
            || ($contract['request_fingerprint'] ?? null) !== $request->request_fingerprint
            || ($contract['policy_signature'] ?? null) !== $this->policySignatureFromStoredRequirements($request)) {
            throw new ApprovalSecureError;
        }
        $storedRoleReferences = $this->storedRoleReferences($request);
        if ($storedRoleReferences === null) {
            throw new ApprovalSecureError;
        }
        if (($contract['role_references'] ?? null) !== $storedRoleReferences) {
            throw new ApprovalSecureError;
        }
        $beneficiaries = $this->decodeStringList($request->beneficiary_references);
        if ($beneficiaries !== $context->beneficiaryReferences) {
            throw new ApprovalSecureError;
        }
    }

    /** @param RequestRow $request */
    private function policySignatureFromStoredRequirements(object $request): string
    {
        /** @var array<string,mixed> $requirements */
        $requirements = json_decode((string) $request->frozen_requirements, true, flags: JSON_THROW_ON_ERROR);

        return hash('sha256', $this->canonicalJson($requirements));
    }

    /** @param RequestRow $request */
    private function currentRequirementsMatch(object $request, ApprovalOperationContract $operation, ApprovalResolutionContext $context): bool
    {
        $storedRoleReferences = $this->storedRoleReferences($request);
        if ($storedRoleReferences === null) {
            return false;
        }
        $currentRequester = $operation->currentRequesterContext($context, $request->requester_reference);
        if ($currentRequester === null || $currentRequester->actorReference !== $request->requester_reference
            || $currentRequester->accountContext !== $request->account_context
            || $currentRequester->businessContext !== $request->business_context
            || $currentRequester->operation !== $request->operation
            || $currentRequester->targetReference !== $request->target_reference
            || $currentRequester->governingEntity !== $request->governing_entity
            || $currentRequester->beneficiaryReferences !== $this->decodeStringList($request->beneficiary_references)
            || $currentRequester->roleReferences !== $storedRoleReferences
            || $currentRequester->protectedOwner
            || $this->canonicalJson($currentRequester->facts) !== $this->canonicalJson($context->facts)) {
            return false;
        }
        $policyContext = ApprovalResolutionContext::fromVerifiedFacts(
            $request->requester_reference,
            $request->account_context,
            $request->business_context,
            $request->operation,
            $request->target_reference,
            $currentRequester->roleReferences,
            $this->decodeStringList($request->beneficiary_references),
            $currentRequester->facts,
            false,
            $request->governing_entity,
        );
        $current = (new ApprovalPolicyStore)->currentForContext($policyContext);
        if ($current === []) {
            // A request exists only because an authoritative current policy required
            // approval. Missing current policy evidence cannot turn it into No Approval.
            return false;
        }

        return $this->policySignature($this->policies->resolve($policyContext, $current,
            $this->operations->conditionParameters($operation->identity()))) === $this->policySignatureFromStoredRequirements($request);
    }

    /** @param RequestRow $request
     * @return list<string>|null
     */
    private function storedRoleReferences(object $request): ?array
    {
        try {
            /** @var array<string,mixed> $contract */
            $contract = json_decode((string) $request->frozen_contract, true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }
        $roles = $contract['role_references'] ?? null;
        if (! is_array($roles) || ! array_is_list($roles)) {
            return null;
        }
        foreach ($roles as $role) {
            if (! is_string($role) || $role === '') {
                return null;
            }
        }

        return $roles;
    }

    /** @param RequestRow $request */
    private function recordedReviewersRemainEligible(object $request, ApprovalOperationContract $operation, ApprovalResolutionContext $context): bool
    {
        $binding = $operation->reviewerBinding();
        /** @var list<object{reviewer_reference:string}> $decisions */
        $decisions = DB::table('approval_request_decisions')->where('request_id', $request->id)->get()->all();
        foreach ($decisions as $decision) {
            if (! $binding->isEligible((string) $decision->reviewer_reference, $context, $request->target_reference, $request->operation)
                || $decision->reviewer_reference === $request->requester_reference
                || in_array($decision->reviewer_reference, $this->decodeStringList($request->beneficiary_references), true)) {
                return false;
            }
        }

        return true;
    }

    /** @param RequestRow $request */
    private function retryIsAuthorisedByEvidence(object $request): bool
    {
        return DB::table('approval_execution_evidence')->where('request_id', $request->id)
            ->where('attempt_id', $request->execution_attempt_id)->where('outcome', 'no_success')
            ->whereRaw("facts->'retry_authorized' = 'true'::jsonb")->exists()
            && DB::table('execution_attempts')->where('id', $request->execution_attempt_id)->where('status', 'aborted')->where('retry_count', 0)->exists();
    }

    private function canonicalJson(mixed $value): string
    {
        if (! is_array($value)) {
            return json_encode($value, JSON_THROW_ON_ERROR);
        }
        if (array_is_list($value)) {
            return '['.implode(',', array_map(fn (mixed $item): string => $this->canonicalJson($item), $value)).']';
        }
        ksort($value);

        return '{'.implode(',', array_map(fn (string|int $key, mixed $item): string => json_encode((string) $key, JSON_THROW_ON_ERROR).':'.$this->canonicalJson($item), array_keys($value), array_values($value))).'}';
    }

    private function lockFrozenPolicies(string $requestId): void
    {
        /** @var RequestRow|null $request */
        $request = DB::table('approval_requests')->where('id', $requestId)->first();
        if ($request === null) {
            throw new ApprovalSecureError;
        }
        /** @var array{policies?:list<array{id:mixed}>} $requirements */
        $requirements = json_decode((string) $request->frozen_requirements, true, flags: JSON_THROW_ON_ERROR);
        foreach (($requirements['policies'] ?? []) as $policy) {
            if (is_string($policy['id'] ?? null)) {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['approval-policy:'.$policy['id']]);
            }
        }
    }

    /** @param StageRow $stage */
    private function assertReviewerConstraint(string $requestId, object $stage, string $reviewerReference): void
    {
        $prior = DB::table('approval_request_decisions as d')->join('approval_request_stages as s', 's.id', '=', 'd.stage_id')
            ->where('d.request_id', $requestId)->where('d.reviewer_reference', $reviewerReference)
            ->where('d.stage_id', '<>', $stage->id)->get(['s.reviewer_constraint']);
        if (($stage->reviewer_constraint === 'distinct_across_request'
                || $prior->contains('reviewer_constraint', 'distinct_across_request')) && $prior->isNotEmpty()) {
            throw new ApprovalSecureError;
        }
        /** @var list<object{id:string,required_count:int}> $sameStageRows */
        $sameStageRows = DB::table('approval_request_stages')->where('request_id', $requestId)
            ->where('reviewer_constraint', 'same_across_stages')->get(['id', 'required_count'])->all();
        $sameReviewers = DB::table('approval_request_decisions as d')->join('approval_request_stages as s', 's.id', '=', 'd.stage_id')
            ->where('d.request_id', $requestId)->where('s.reviewer_constraint', 'same_across_stages')
            ->distinct()->pluck('d.reviewer_reference')->all();
        if (($stage->reviewer_constraint === 'same_across_stages' || $sameReviewers !== []) && $sameStageRows !== []) {
            $required = $sameStageRows[0]->required_count;
            $completedSets = [];
            foreach ($sameStageRows as $sameStage) {
                $decisions = DB::table('approval_request_decisions')->where('stage_id', $sameStage->id)
                    ->orderBy('reviewer_reference')->pluck('reviewer_reference')->all();
                if (count($decisions) >= $sameStage->required_count) {
                    $completedSets[] = $decisions;
                }
            }
            if ($completedSets !== []) {
                $firstSet = $completedSets[0];
                foreach ($completedSets as $completedSet) {
                    if ($completedSet !== $firstSet) {
                        throw new ApprovalSecureError;
                    }
                }
                if (! in_array($reviewerReference, $firstSet, true)) {
                    throw new ApprovalSecureError;
                }
            } elseif (! in_array($reviewerReference, $sameReviewers, true)
                && count($sameReviewers) >= $required) {
                throw new ApprovalSecureError;
            }
        }
    }

    /** @param RequestRow $request */
    private function recordTerminalEvidence(object $request, ApprovalRequestState $candidate, string $actor, string $reason, \DateTimeInterface $effectiveAt): void
    {
        if (! in_array($candidate, [ApprovalRequestState::REJECTED, ApprovalRequestState::WITHDRAWN, ApprovalRequestState::EXPIRED, ApprovalRequestState::INVALIDATED, ApprovalRequestState::EXECUTION_FAILED], true)) {
            throw new InvalidArgumentException('Invalid approval terminal evidence.');
        }
        DB::table('approval_request_terminal_events')->insertOrIgnore([
            'id' => CanonicalIdentifier::generate()->value, 'request_id' => $request->id,
            'candidate_state' => $candidate->value, 'actor_reference' => $actor, 'reason' => $reason,
            'evidence' => json_encode(['request_state' => $request->state, 'execution_control' => $request->execution_control], JSON_THROW_ON_ERROR),
            'effective_at' => $effectiveAt, 'recorded_at' => now(),
        ]);
        $this->event($request->id, 'terminal_evidence_recorded', ApprovalRequestState::from($request->state), ApprovalRequestState::from($request->state),
            $actor, $effectiveAt, ['candidate_state' => $candidate->value, 'reason' => $reason]);
    }

    /** @param RequestRow $request */
    private function recordExecutionEvidence(object $request, ExecutionEvidence $evidence, bool $retryAuthorized): void
    {
        $attemptId = $request->execution_attempt_id;
        if (! is_string($attemptId) || $attemptId === '') {
            throw new ApprovalSecureError;
        }
        $retry = DB::table('execution_attempts')->where('id', $attemptId)->where('retry_count', 1)->exists();
        DB::table('approval_execution_evidence')->insertOrIgnore([
            'id' => CanonicalIdentifier::generate()->value, 'request_id' => $request->id, 'attempt_id' => $attemptId,
            'outcome' => $evidence->outcome, 'reference' => $retry ? 'retry:'.$evidence->reference : $evidence->reference, 'effective_at' => $evidence->effectiveAt,
            'committed_at' => $evidence->committedAt, 'recorded_at' => now(),
            'facts' => json_encode(['request_state' => $request->state, 'execution_control' => $request->execution_control,
                'retry_authorized' => $retryAuthorized], JSON_THROW_ON_ERROR),
        ]);
    }

    /** @param RequestRow $request */
    private function recordIntegrityIncident(object $request, ExecutionEvidence $evidence, string $kind): void
    {
        $incident = CanonicalIdentifier::generate()->value;
        DB::table('approval_integrity_incidents')->insert([
            'id' => $incident, 'request_id' => $request->id, 'attempt_id' => $request->execution_attempt_id,
            'kind' => $kind, 'status' => 'open', 'evidence' => json_encode(['reference' => $evidence->reference, 'outcome' => $evidence->outcome], JSON_THROW_ON_ERROR),
            'occurred_at' => $evidence->effectiveAt,
        ]);
        DB::table('approval_requests')->where('id', $request->id)->update([
            'execution_control' => ApprovalExecutionControl::INTEGRITY_INCIDENT->value, 'integrity_incident_id' => $incident, 'updated_at' => now(),
        ]);
    }

    private function terminalEventBefore(string $requestId, CarbonImmutable $at): bool
    {
        return DB::table('approval_request_terminal_events')->where('request_id', $requestId)->where('effective_at', '<=', $at)->exists();
    }

    private function firstTerminalEvent(string $requestId): ?object
    {
        /** @var TerminalRow|null $first */
        $first = DB::table('approval_request_terminal_events')->where('request_id', $requestId)
            ->orderBy('effective_at')->first();
        if ($first === null) {
            return null;
        }

        // Equal effective times do not establish an authoritative order. Do not
        // manufacture precedence between distinct terminal outcomes.
        $sameInstant = DB::table('approval_request_terminal_events')->where('request_id', $requestId)
            ->where('effective_at', $first->effective_at)->count();
        if ($sameInstant !== 1) {
            return null;
        }

        return $first;
    }

    private function hasAmbiguousTerminalOrder(string $requestId): bool
    {
        /** @var TerminalRow|null $first */
        $first = DB::table('approval_request_terminal_events')->where('request_id', $requestId)
            ->orderBy('effective_at')->first();
        if ($first === null) {
            return false;
        }

        return DB::table('approval_request_terminal_events')->where('request_id', $requestId)
            ->where('effective_at', $first->effective_at)->count() > 1;
    }

    /** @param RequestRow $request */
    private function recordTerminalOrderingIncident(object $request, ExecutionEvidence $evidence): void
    {
        $incident = CanonicalIdentifier::generate()->value;
        $events = DB::table('approval_request_terminal_events')->where('request_id', $request->id)
            ->orderBy('effective_at')->get(['candidate_state', 'effective_at']);
        DB::table('approval_integrity_incidents')->insert([
            'id' => $incident, 'request_id' => $request->id, 'attempt_id' => $request->execution_attempt_id,
            'kind' => 'ambiguous_terminal_order', 'status' => 'open',
            'evidence' => json_encode([
                'outcome' => $evidence->outcome, 'reference' => $evidence->reference,
                'terminal_events' => $events->map(static fn (object $event): array => [
                    'state' => $event->candidate_state, 'effective_at' => $event->effective_at,
                ])->all(),
            ], JSON_THROW_ON_ERROR),
            'occurred_at' => $evidence->effectiveAt,
        ]);
        DB::table('approval_requests')->where('id', $request->id)->update([
            'execution_control' => ApprovalExecutionControl::INTEGRITY_INCIDENT->value,
            'integrity_incident_id' => $incident, 'updated_at' => now(),
        ]);
    }

    /** @param RequestRow $request @param TerminalRow|null $terminal */
    private function finalizeTerminalEvidence(object $request, ?object $terminal): void
    {
        if ($terminal === null || $request->state !== ApprovalRequestState::APPROVED->value) {
            return;
        }
        /** @var RequestRow $request */
        /** @var TerminalRow $terminal */
        $to = ApprovalRequestState::from((string) $terminal->candidate_state);
        $this->transitionRequest($request, $to, (string) $terminal->actor_reference, (string) $terminal->reason,
            CarbonImmutable::parse((string) $terminal->effective_at), ['terminal_event_id' => $terminal->id]);
    }

    /** @param RequestRow $request */
    private function revalidateCandidatesAndVotes(object $request, ReviewerAuthorityBinding $binding, ApprovalResolutionContext $context): ?ApprovalRequestState
    {
        $beneficiaries = $this->decodeStringList($request->beneficiary_references);
        /** @var list<CandidateRow> $candidates */
        $candidates = DB::table('approval_request_candidates')->where('request_id', $request->id)->get()->all();
        foreach ($candidates as $candidate) {
            $hasVote = $this->voteExists($candidate->stage_id, $candidate->reviewer_reference);
            $eligible = (bool) ($binding->isEligible($candidate->reviewer_reference, $context, $request->target_reference, $request->operation)
                && $candidate->reviewer_reference !== $request->requester_reference && ! in_array($candidate->reviewer_reference, $beneficiaries, true));
            if ($eligible) {
                continue;
            }
            if ($hasVote) {
                $now = CarbonImmutable::now();
                $this->recordTerminalEvidence($request, ApprovalRequestState::INVALIDATED, $context->actorReference, 'recorded_reviewer_lost_eligibility', $now);
                $this->transitionRequest($request, ApprovalRequestState::INVALIDATED, $context->actorReference, 'recorded_reviewer_lost_eligibility');

                return ApprovalRequestState::INVALIDATED;
            }
            if ($candidate->status === 'frozen') {
                DB::table('approval_request_candidates')->where('id', $candidate->id)->update(['status' => 'excluded', 'exclusion_reason' => 'current_eligibility_lost', 'excluded_at' => now()]);
            }
        }
        /** @var list<StageRow> $pendingStages */
        $pendingStages = DB::table('approval_request_stages')->where('request_id', $request->id)->where('status', 'pending')->get()->all();
        foreach ($pendingStages as $stage) {
            $approved = DB::table('approval_request_decisions')->where('stage_id', $stage->id)->where('decision', 'approve')->count();
            $voted = DB::table('approval_request_decisions')->where('stage_id', $stage->id)->pluck('reviewer_reference')->all();
            $unvoted = DB::table('approval_request_candidates')->where('stage_id', $stage->id)->where('status', 'frozen')
                ->whereNotIn('reviewer_reference', $voted === [] ? [''] : $voted)->count();
            // A frozen candidate who already approved is not an additional future vote.
            // Count only approved votes plus genuinely unvoted, still-frozen candidates.
            if ($approved + $unvoted < $stage->required_count) {
                $now = CarbonImmutable::now();
                $this->recordTerminalEvidence($request, ApprovalRequestState::INVALIDATED, $context->actorReference, 'quorum_no_longer_feasible', $now);
                $this->transitionRequest($request, ApprovalRequestState::INVALIDATED, $context->actorReference, 'quorum_no_longer_feasible');

                return ApprovalRequestState::INVALIDATED;
            }
        }

        if (! $this->requestReviewerConstraintsRemainFeasible($request)) {
            $now = CarbonImmutable::now();
            $this->recordTerminalEvidence($request, ApprovalRequestState::INVALIDATED, $context->actorReference, 'reviewer_quorum_no_longer_feasible', $now);
            $this->transitionRequest($request, ApprovalRequestState::INVALIDATED, $context->actorReference, 'reviewer_quorum_no_longer_feasible');

            return ApprovalRequestState::INVALIDATED;
        }

        return null;
    }

    /**
     * @param  list<ApprovalStage>  $stages
     * @param  array<string,list<array{kind:string,reference:string}>>  $candidates
     */
    private function validateStageFeasibility(array $stages, array $candidates): void
    {
        $distinctStages = array_values(array_filter($stages, static fn (ApprovalStage $stage): bool => $stage->reviewerConstraint === 'distinct_across_request'));
        if ($distinctStages !== []) {
            /** @var list<list<array{kind:string,reference:string}>> $slots */
            $slots = [];
            foreach ($distinctStages as $stage) {
                $count = $stage->mode === 'all_eligible' ? count($candidates[$stage->qualifiedKey()]) : $stage->requiredCount;
                for ($index = 0; $index < $count; $index++) {
                    $slots[] = $candidates[$stage->qualifiedKey()];
                }
            }
            if (! $this->canAssignDistinct($slots, [])) {
                throw new InvalidArgumentException('Approval reviewer quorum is not feasible.');
            }
        }
        $sameStages = array_values(array_filter($stages, static fn (ApprovalStage $stage): bool => $stage->reviewerConstraint === 'same_across_stages'));
        if ($sameStages !== []) {
            $common = array_map(static fn (array $candidate): string => $candidate['reference'], $candidates[$sameStages[0]->qualifiedKey()]);
            $required = $sameStages[0]->requiredCount;
            foreach (array_slice($sameStages, 1) as $stage) {
                $refs = array_map(static fn (array $candidate): string => $candidate['reference'], $candidates[$stage->qualifiedKey()]);
                $common = array_values(array_intersect($common, $refs));
                if ($required !== $stage->requiredCount) {
                    throw new InvalidArgumentException('Same-across-stages quorum is not feasible.');
                }
            }
            /** @var list<list<string>> $distinctSlots */
            $distinctSlots = [];
            foreach ($distinctStages as $stage) {
                $count = $stage->mode === 'all_eligible' ? count($candidates[$stage->qualifiedKey()]) : $stage->requiredCount;
                for ($index = 0; $index < $count; $index++) {
                    $distinctSlots[] = array_map(static fn (array $candidate): string => $candidate['reference'], $candidates[$stage->qualifiedKey()]);
                }
            }
            if (count($common) < $required || ! $this->canChooseSharedReviewers($common, $required, $distinctSlots, [])) {
                throw new InvalidArgumentException('Approval reviewer quorum is not feasible.');
            }
        }
    }

    /**
     * @param  list<string>  $common
     * @param  list<list<string>>  $distinctSlots
     * @param  list<string>  $shared
     */
    private function canChooseSharedReviewers(array $common, int $needed, array $distinctSlots, array $shared): bool
    {
        if ($needed === 0) {
            /** @var list<list<array{kind:string,reference:string}>> $slots */
            $slots = [];
            foreach ($distinctSlots as $slot) {
                $slots[] = array_map(static fn (string $reference): array => ['kind' => 'user', 'reference' => $reference], $slot);
            }

            return $this->canAssignDistinct($slots, $shared);
        }
        foreach ($common as $index => $reference) {
            if ($this->canChooseSharedReviewers(array_slice($common, $index + 1), $needed - 1, $distinctSlots, [...$shared, $reference])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<list<array{kind:string,reference:string}>>  $slots
     * @param  list<string>  $used
     */
    private function canAssignDistinct(array $slots, array $used): bool
    {
        if ($slots === []) {
            return true;
        }
        $options = array_values(array_filter($slots[0], static fn (array $candidate): bool => ! in_array($candidate['reference'], $used, true)));
        foreach ($options as $candidate) {
            if ($this->canAssignDistinct(array_slice($slots, 1), [...$used, $candidate['reference']])) {
                return true;
            }
        }

        return false;
    }

    /** @param RequestRow $request */
    private function requestReviewerConstraintsRemainFeasible(object $request): bool
    {
        /** @var list<object{id:string,required_count:int,reviewer_constraint:string}> $stages */
        $stages = DB::table('approval_request_stages')->where('request_id', $request->id)->orderBy('ordinal')->get()->all();
        /** @var list<list<string>> $slots */
        $slots = [];
        /** @var list<list<string>> $same */
        $same = [];
        /** @var list<string> $sameVoters */
        $sameVoters = [];
        /** @var list<string> $distinctVoters */
        $distinctVoters = [];
        $sameRequired = null;
        foreach ($stages as $stage) {
            /** @var list<string> $candidates */
            $candidates = DB::table('approval_request_candidates')->where('stage_id', $stage->id)->where('status', 'frozen')->pluck('reviewer_reference')->all();
            /** @var list<object{reviewer_reference:string,decision:string}> $decisions */
            $decisions = DB::table('approval_request_decisions')->where('stage_id', $stage->id)->get()->all();
            $approved = count(array_filter($decisions, static fn (object $decision): bool => $decision->decision === 'approve'));
            $voted = array_map(static fn (object $decision): string => $decision->reviewer_reference, $decisions);
            if ($stage->reviewer_constraint === 'distinct_across_request') {
                if (array_intersect($distinctVoters, $voted) !== []) {
                    return false;
                }
                $distinctVoters = array_values(array_unique([...$distinctVoters, ...$voted]));
                $needed = max(0, $stage->required_count - $approved);
                $remaining = array_values(array_diff($candidates, $voted, $distinctVoters));
                for ($index = 0; $index < $needed; $index++) {
                    $slots[] = $remaining;
                }
            }
            if ($stage->reviewer_constraint === 'same_across_stages') {
                $same[] = $candidates;
                $sameRequired = $sameRequired ?? (int) $stage->required_count;
                if ($sameRequired !== (int) $stage->required_count) {
                    return false;
                }
                foreach ($decisions as $decision) {
                    $sameVoters[] = $decision->reviewer_reference;
                }
            }
        }
        $sameVoters = array_values(array_unique($sameVoters));
        if (array_intersect($sameVoters, $distinctVoters) !== []) {
            return false;
        }
        $slots = array_map(static fn (array $slot): array => array_values(array_diff($slot, $distinctVoters)), $slots);
        if ($same !== []) {
            $common = array_shift($same);
            foreach ($same as $refs) {
                $common = array_values(array_intersect($common, $refs));
            }
            if (count($sameVoters) > (int) $sameRequired || array_diff($sameVoters, $common) !== []) {
                return false;
            }
            $available = array_values(array_diff($common, $distinctVoters, $sameVoters));

            return $this->canChooseSharedReviewers($available, (int) $sameRequired - count($sameVoters), $slots, $sameVoters);
        }

        return $this->canChooseSharedReviewers([], 0, $slots, []);
    }

    private function transitionById(string $id, ApprovalOperationContract $operation, ApprovalResolutionContext $context, ApprovalRequestState $to, string $event, ?CarbonImmutable $at = null): void
    {
        DB::transaction(function () use ($id, $operation, $to, $context, $event, $at): void {
            $operation->acquireEffectFence();
            ApprovalPolicyStore::lockApplicability($context->accountContext, $context->businessContext, $context->operation);
            /** @var RequestRow|null $request */
            $request = DB::table('approval_requests')->where('id', $id)->lockForUpdate()->first();
            if ($request === null) {
                throw new ApprovalSecureError;
            }
            $this->assertRequestBinding($request, $operation, $context);
            $action = match ($to) {
                ApprovalRequestState::WITHDRAWN => 'withdrawal',
                ApprovalRequestState::EXPIRED => 'expiry',
                ApprovalRequestState::INVALIDATED => 'invalidation',
                default => throw new ApprovalSecureError,
            };
            $operation->authorizeLifecycle($action, $context, ApprovalRequestState::from((string) $request->state));
            $observedAt = CarbonImmutable::now();
            $effectiveAt = $at ?? $observedAt;
            if ($to === ApprovalRequestState::EXPIRED) {
                $validUntil = CarbonImmutable::parse((string) $request->valid_until);
                if ($effectiveAt->lessThan($validUntil) || $observedAt->lessThan($validUntil)) {
                    throw new ApprovalSecureError;
                }
                // Delayed processing records the authoritative deadline, not the
                // worker's observation time or caller-supplied later timestamp.
                $effectiveAt = $validUntil;
            }
            $current = ApprovalRequestState::from((string) $request->state);
            if ($current->isTerminal()) {
                throw new ApprovalSecureError;
            }
            if ($request->execution_control === ApprovalExecutionControl::UNCERTAIN->value) {
                $this->recordTerminalEvidence($request, $to, $context->actorReference, $event, $effectiveAt);

                return;
            }
            $this->recordTerminalEvidence($request, $to, $context->actorReference, $event, $effectiveAt);
            /** @var TerminalRow|null $terminal */
            $terminal = $this->firstTerminalEvent($request->id);
            if ($terminal !== null && $terminal->candidate_state === $to->value) {
                $this->transitionRequest($request, $to, $context->actorReference, $event, $effectiveAt);
            }
        }, 3);
    }

    /**
     * @param  RequestRow  $request
     * @param  array<string,mixed>  $facts
     */
    private function transitionRequest(object $request, ApprovalRequestState $to, string $actor, string $event, ?\DateTimeInterface $at = null, array $facts = []): void
    {
        $from = ApprovalRequestState::from($request->state);
        ApprovalRequestLifecycle::transition($from, $to);
        $updates = ['state' => $to->value, 'updated_at' => $at ?? now()];
        if ($to === ApprovalRequestState::APPROVED) {
            $updates['approved_at'] = $at ?? now();
        }
        if ($to === ApprovalRequestState::COMPLETED) {
            $updates['completed_at'] = $at ?? now();
            $updates['execution_control'] = ApprovalExecutionControl::RECONCILED->value;
        }
        DB::table('approval_requests')->where('id', $request->id)->update($updates);
        $this->event($request->id, $event, $from, $to, $actor, $at ?? CarbonImmutable::now(), $facts);
    }

    /** @param array<string,mixed> $facts */
    private function event(string $requestId, string $event, ?ApprovalRequestState $from, ?ApprovalRequestState $to, string $actor, \DateTimeInterface $at, array $facts): void
    {
        DB::table('approval_request_events')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'request_id' => $requestId, 'event' => $event,
            'from_state' => $from?->value, 'to_state' => $to?->value, 'actor_reference' => $actor,
            'facts' => json_encode($facts, JSON_THROW_ON_ERROR), 'effective_at' => $at,
        ]);
    }

    /** @return array<string,mixed> */
    private function decodePayload(string $encoded): array
    {
        /** @var array<string,mixed> $payload */
        $payload = json_decode($encoded, true, flags: JSON_THROW_ON_ERROR);

        return $payload;
    }

    /** @return list<string> */
    private function decodeStringList(string $encoded): array
    {
        /** @var list<string> $values */
        $values = json_decode($encoded, true, flags: JSON_THROW_ON_ERROR);

        return $values;
    }

    private function voteExists(string $stageId, string $reviewerReference): bool
    {
        return DB::table('approval_request_decisions')->where('stage_id', $stageId)
            ->where('reviewer_reference', $reviewerReference)->count() > 0;
    }
}
