<?php

declare(strict_types=1);

namespace App\Application\Approval;

use App\Application\Execution\AttemptReconciler;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\ExecutionTransaction;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Central Approval coordinator. Domain validation and mutation remain with the supplied operation contract.
 *
 * @phpstan-type RequestRow object{id:string, operation:string, state:string, execution_control:string, current_stage:int|null, target_reference:string, requester_reference:string, beneficiary_references:string, business_context:string, request_key:string, payload_hash:string, frozen_payload:string, valid_until:string, execution_attempt_id:?string}
 * @phpstan-type StageRow object{id:string, ordinal:int, required_count:int, status:string}
 * @phpstan-type CandidateRow object{id:string, stage_id:string, reviewer_reference:string, status:string}
 */
final class ApprovalService
{
    public function __construct(
        private readonly ApprovalPolicyResolver $policies,
        private readonly ExecutionTransaction $execution,
        private readonly AttemptReconciler $reconciler,
    ) {}

    /** @param iterable<ApprovalPolicy> $policies */
    public function submit(ApprovalRequestInput $input, ApprovalOperationContract $operation, iterable $policies): ApprovalSubmission
    {
        if ($input->context->operation !== $operation->identity()) {
            throw new InvalidArgumentException('Approval operation binding is unavailable.');
        }
        $operation->validateRequest($input->context, $input->payload);
        $resolution = $this->policies->resolve($input->context, $policies);
        if (! $resolution->required) {
            return ApprovalSubmission::noRequest($resolution, $input->context->protectedOwner);
        }
        if ($input->context->protectedOwner) {
            return ApprovalSubmission::noRequest($resolution, true);
        }

        $binding = $operation->reviewerBinding();
        /** @var list<ApprovalStage> $stages */
        $stages = $resolution->stages;
        /** @var array<string,list<array{kind:string,reference:string}>> $stageCandidates */
        $stageCandidates = [];
        foreach ($stages as $stage) {
            /** @var list<array{kind:string,reference:string}> $candidates */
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
            if (count($unique) < $stage->requiredCount) {
                throw new InvalidArgumentException('Approval quorum is not feasible.');
            }
            $stageCandidates[$stage->key] = array_values($unique);
        }

        $id = CanonicalIdentifier::generate()->value;
        $payloadHash = hash('sha256', json_encode($input->payload, JSON_THROW_ON_ERROR));
        DB::transaction(function () use ($input, $operation, $resolution, $stages, $stageCandidates, $id, $payloadHash): void {
            $now = now();
            $request = [
                'id' => $id, 'request_key' => $input->requestKey,
                'governing_entity' => $input->context->governingEntity !== '' ? $input->context->governingEntity : $input->context->businessContext,
                'account_context' => $input->context->accountContext, 'business_context' => $input->context->businessContext,
                'operation' => $operation->identity(), 'target_reference' => $input->context->targetReference,
                'requester_reference' => $input->context->actorReference,
                'beneficiary_references' => json_encode($input->context->beneficiaryReferences, JSON_THROW_ON_ERROR),
                'frozen_payload' => json_encode($input->payload, JSON_THROW_ON_ERROR), 'payload_hash' => $payloadHash,
                'frozen_requirements' => json_encode($this->frozenRequirements($resolution), JSON_THROW_ON_ERROR),
                'frozen_candidates' => json_encode($stageCandidates, JSON_THROW_ON_ERROR),
                'frozen_contract' => json_encode(['identity' => $operation->identity(), 'version' => $operation->version(), 'permission' => $operation->permissionReference()], JSON_THROW_ON_ERROR),
                'valid_from' => $input->validFrom, 'valid_until' => $input->validUntil, 'state' => ApprovalRequestState::PENDING->value,
                'execution_control' => ApprovalExecutionControl::READY->value,
                'current_stage' => 0, 'created_at' => $now, 'updated_at' => $now,
            ];
            DB::table('approval_requests')->insert($request);
            foreach ($stages as $stage) {
                $stageId = CanonicalIdentifier::generate()->value;
                DB::table('approval_request_stages')->insert([
                    'id' => $stageId, 'request_id' => $id, 'stage_key' => $stage->key, 'ordinal' => $stage->ordinal,
                    'required_count' => $stage->requiredCount, 'status' => 'pending',
                    'frozen_candidates' => json_encode($stageCandidates[$stage->key], JSON_THROW_ON_ERROR),
                ]);
                foreach ($stageCandidates[$stage->key] as $candidate) {
                    DB::table('approval_request_candidates')->insert([
                        'id' => CanonicalIdentifier::generate()->value, 'request_id' => $id, 'stage_id' => $stageId,
                        'reviewer_reference' => $candidate['reference'], 'reviewer_kind' => 'user', 'status' => 'frozen',
                    ]);
                }
            }
            $this->event($id, 'submitted', null, ApprovalRequestState::PENDING, $input->creatorReference, $now, ['policy_versions' => $this->frozenRequirements($resolution)]);
        }, 3);

        return ApprovalSubmission::request($id, $resolution);
    }

    public function decide(string $requestId, string $reviewerReference, ApprovalDecision $decision, ApprovalOperationContract $operation, ApprovalResolutionContext $context): ApprovalRequestState
    {
        return DB::transaction(function () use ($requestId, $reviewerReference, $decision, $operation, $context): ApprovalRequestState {
            /** @var RequestRow|null $request */
            $request = DB::table('approval_requests')->where('id', $requestId)->lockForUpdate()->first();
            if ($request === null || $request->operation !== $operation->identity() || $request->state !== ApprovalRequestState::PENDING->value
                || $request->execution_control !== ApprovalExecutionControl::READY->value) {
                throw new ApprovalSecureError;
            }
            $binding = $operation->reviewerBinding();
            $revalidation = $this->revalidateCandidatesAndVotes($request, $binding, $context);
            if ($revalidation !== null) {
                return $revalidation;
            }
            /** @var StageRow|null $stage */
            $stage = DB::table('approval_request_stages')->where('request_id', $requestId)->where('ordinal', $request->current_stage)->lockForUpdate()->first();
            if ($stage === null) {
                throw new ApprovalSecureError;
            }
            /** @var CandidateRow|null $candidate */
            $candidate = DB::table('approval_request_candidates')->where('stage_id', $stage->id)
                ->where('reviewer_reference', $reviewerReference)->where('status', 'frozen')->first();
            if ($candidate === null || $reviewerReference !== $context->actorReference
                || ! $binding->isEligible($reviewerReference, $context, $request->target_reference, $request->operation)
                || $reviewerReference === $request->requester_reference
                || in_array($reviewerReference, $this->decodeStringList($request->beneficiary_references), true)) {
                throw new ApprovalSecureError;
            }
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
            if ($decision === ApprovalDecision::REJECT) {
                $this->transitionRequest($request, ApprovalRequestState::REJECTED, $reviewerReference, 'rejected');

                return ApprovalRequestState::REJECTED;
            }
            $approvals = DB::table('approval_request_decisions')->where('stage_id', $stage->id)->where('decision', 'approve')->count();
            if ($approvals < $stage->required_count) {
                return ApprovalRequestState::PENDING;
            }
            DB::table('approval_request_stages')->where('id', $stage->id)->update(['status' => 'approved']);
            $next = DB::table('approval_request_stages')->where('request_id', $requestId)->where('ordinal', '>', $stage->ordinal)->orderBy('ordinal')->first();
            if ($next !== null) {
                DB::table('approval_requests')->where('id', $requestId)->update(['current_stage' => $next->ordinal, 'updated_at' => now()]);

                return ApprovalRequestState::PENDING;
            }
            $this->transitionRequest($request, ApprovalRequestState::APPROVED, $reviewerReference, 'quorum_reached');

            return ApprovalRequestState::APPROVED;
        }, 3);
    }

    public function withdraw(string $requestId, string $actorReference): void
    {
        $this->transitionById($requestId, ApprovalRequestState::WITHDRAWN, $actorReference, 'withdrawn');
    }

    public function expire(string $requestId, string $actorReference, ?CarbonImmutable $at = null): void
    {
        $this->transitionById($requestId, ApprovalRequestState::EXPIRED, $actorReference, 'expired', $at ?? CarbonImmutable::now());
    }

    public function invalidate(string $requestId, string $actorReference, string $reason = 'current_requirements_failed'): void
    {
        $this->transitionById($requestId, ApprovalRequestState::INVALIDATED, $actorReference, $reason);
    }

    /** Execute only an Approved request through the existing idempotency and audit envelope. */
    public function execute(string $requestId, ApprovalOperationContract $operation, ApprovalResolutionContext $context, bool $controlledRetry = false): string
    {
        /** @var RequestRow|null $request */
        $request = DB::table('approval_requests')->where('id', $requestId)->first();
        if ($request === null || $request->operation !== $operation->identity() || $request->state !== ApprovalRequestState::APPROVED->value
            || ! in_array($request->execution_control, [ApprovalExecutionControl::READY->value, ApprovalExecutionControl::RECONCILED->value], true)
            || CarbonImmutable::parse((string) $request->valid_until)->lessThanOrEqualTo(CarbonImmutable::now())) {
            throw new ApprovalSecureError;
        }
        $operation->revalidate($context, $this->decodePayload($request->frozen_payload));
        $binding = hash('sha256', 'approval-request:'.$requestId);
        try {
            return $this->execution->execute('Approval', $operation->identity(), $request->business_context, $request->request_key,
                $request->payload_hash, $context->actorReference, function (string $attemptId) use ($request, $operation, $context): ExecutionOutcome {
                    $payload = $this->decodePayload($request->frozen_payload);
                    $operation->revalidate($context, $payload);
                    $outcome = $operation->execute($context, $payload, $attemptId);
                    /** @var RequestRow|null $fresh */
                    $fresh = DB::table('approval_requests')->where('id', $request->id)->lockForUpdate()->first();
                    if ($fresh === null || $fresh->state !== ApprovalRequestState::APPROVED->value || $fresh->execution_control === ApprovalExecutionControl::INTEGRITY_INCIDENT->value) {
                        throw new InvalidArgumentException('Approval request is no longer executable.');
                    }
                    $this->transitionRequest($fresh, ApprovalRequestState::COMPLETED, $context->actorReference, 'completed', now(), ['attempt_id' => $attemptId]);

                    return new ExecutionOutcome($outcome->key, ['approval_request' => $request->id, 'attempt_id' => $attemptId]);
                }, $binding, $controlledRetry);
        } catch (UncertainExecution) {
            $attemptId = $this->reconciler->fence('Approval', $operation->identity(), $request->business_context, $request->request_key, $request->payload_hash, $binding);
            DB::table('approval_requests')->where('id', $requestId)->update([
                'execution_control' => ApprovalExecutionControl::UNCERTAIN->value, 'execution_attempt_id' => $attemptId, 'updated_at' => now(),
            ]);
            throw new ApprovalSecureError;
        }
    }

    /** Reconcile without performing a new mutation. Safe retry remains bound to this request. */
    public function reconcile(string $requestId, ApprovalOperationContract $operation, ApprovalResolutionContext $context, bool $retryPermitted = false): ExecutionEvidence
    {
        return DB::transaction(function () use ($requestId, $operation, $context, $retryPermitted): ExecutionEvidence {
            /** @var RequestRow|null $request */
            $request = DB::table('approval_requests')->where('id', $requestId)->lockForUpdate()->first();
            if ($request === null || $request->execution_control !== ApprovalExecutionControl::UNCERTAIN->value || $request->execution_attempt_id === null) {
                throw new ApprovalSecureError;
            }
            $payload = $this->decodePayload($request->frozen_payload);
            $evidence = $operation->authoritativeOutcome($context, $payload, $request->execution_attempt_id);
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
                if ($evidence->committedAt === null || $evidence->committedAt->greaterThan(CarbonImmutable::parse((string) $request->valid_until))) {
                    throw new ApprovalSecureError;
                }
                $this->reconciler->recordCommitted($request->execution_attempt_id, 'Approval', $operation->identity(), $context->actorReference, $request->business_context, 'reconciled:'.$evidence->reference);
                if (in_array($request->state, [ApprovalRequestState::APPROVED->value], true)) {
                    $this->transitionRequest($request, ApprovalRequestState::COMPLETED, $context->actorReference, 'reconciled_completed', $evidence->effectiveAt, ['reference' => $evidence->reference]);
                }

                return $evidence;
            }
            $this->reconciler->proveNoncommit($request->execution_attempt_id, static fn (): bool => false, hash('sha256', 'approval-request:'.$requestId));
            $current = ApprovalRequestState::from($request->state);
            if ($current === ApprovalRequestState::APPROVED && CarbonImmutable::now()->greaterThanOrEqualTo(CarbonImmutable::parse((string) $request->valid_until))) {
                $this->transitionRequest($request, ApprovalRequestState::EXPIRED, $context->actorReference, 'reconciled_expired', $evidence->effectiveAt);
            } elseif ($current === ApprovalRequestState::APPROVED && $evidence->outcome === 'no_success' && $retryPermitted) {
                DB::table('approval_requests')->where('id', $requestId)->update(['execution_control' => ApprovalExecutionControl::RECONCILED->value, 'updated_at' => now()]);
            } elseif ($current === ApprovalRequestState::APPROVED) {
                $this->transitionRequest($request, ApprovalRequestState::EXECUTION_FAILED, $context->actorReference, 'execution_failed', $evidence->effectiveAt);
            } else {
                DB::table('approval_requests')->where('id', $requestId)->update(['execution_control' => ApprovalExecutionControl::RECONCILED->value, 'updated_at' => now()]);
            }

            return $evidence;
        }, 3);
    }

    /** Execute a protected Owner's eligible operation without fabricating an Approval Request or vote. */
    public function executeProtectedOwner(ApprovalOperationContract $operation, ApprovalResolutionContext $context, string $key, string $fingerprint): string
    {
        if (! $context->protectedOwner || $context->operation !== $operation->identity()) {
            throw new ApprovalSecureError;
        }

        return $this->execution->execute('Approval', $operation->identity(), $context->businessContext, $key, $fingerprint,
            $context->actorReference, function (string $attemptId) use ($operation, $context): ExecutionOutcome {
                $operation->revalidate($context, []);
                $outcome = $operation->execute($context, [], $attemptId);

                return new ExecutionOutcome($outcome->key, ['protected_owner_direct_authority' => true, 'attempt_id' => $attemptId]);
            });
    }

    /** @return array<string,mixed> */
    private function frozenRequirements(ApprovalResolution $resolution): array
    {
        /** @var list<ApprovalPolicy> $policies */
        $policies = $resolution->policies;
        /** @var list<ApprovalStage> $stages */
        $stages = $resolution->stages;

        return ['policies' => array_map(static fn (ApprovalPolicy $policy): array => ['id' => $policy->id, 'version' => $policy->version], $policies),
            'stages' => array_map(static fn (ApprovalStage $stage): array => ['key' => $stage->key, 'ordinal' => $stage->ordinal, 'required_count' => $stage->requiredCount, 'mode' => $stage->mode], $stages)];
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
            $available = DB::table('approval_request_candidates')->where('stage_id', $stage->id)->where('status', 'frozen')->count();
            if ($approved + $available < $stage->required_count) {
                $this->transitionRequest($request, ApprovalRequestState::INVALIDATED, $context->actorReference, 'quorum_no_longer_feasible');

                return ApprovalRequestState::INVALIDATED;
            }
        }

        return null;
    }

    private function transitionById(string $id, ApprovalRequestState $to, string $actor, string $event, ?CarbonImmutable $at = null): void
    {
        DB::transaction(function () use ($id, $to, $actor, $event, $at): void {
            /** @var RequestRow|null $request */
            $request = DB::table('approval_requests')->where('id', $id)->lockForUpdate()->first();
            if ($request === null) {
                throw new ApprovalSecureError;
            }
            $this->transitionRequest($request, $to, $actor, $event, $at ?? CarbonImmutable::now());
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
