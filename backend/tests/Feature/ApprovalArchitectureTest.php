<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Approval\ApprovalCondition;
use App\Application\Approval\ApprovalConditionOperator;
use App\Application\Approval\ApprovalConditionType;
use App\Application\Approval\ApprovalDecision;
use App\Application\Approval\ApprovalOperationContract;
use App\Application\Approval\ApprovalPolicy;
use App\Application\Approval\ApprovalPolicyLifecycle;
use App\Application\Approval\ApprovalPolicyResolver;
use App\Application\Approval\ApprovalPolicySource;
use App\Application\Approval\ApprovalPolicyState;
use App\Application\Approval\ApprovalPolicyStore;
use App\Application\Approval\ApprovalProjection;
use App\Application\Approval\ApprovalProjectionAccess;
use App\Application\Approval\ApprovalRequestInput;
use App\Application\Approval\ApprovalRequestLifecycle;
use App\Application\Approval\ApprovalRequestState;
use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Approval\ApprovalSecureError;
use App\Application\Approval\ApprovalService;
use App\Application\Approval\ApprovalStage;
use App\Application\Approval\ExecutionEvidence;
use App\Application\Approval\ReviewerAuthorityBinding;
use App\Application\Approval\UncertainExecution;
use App\Application\Execution\AttemptReconciler;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\ExecutionTransaction;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class ApprovalArchitectureTest extends TestCase
{
    use DatabaseTransactions;

    public function test_typed_conditions_are_server_evaluated_and_fail_closed(): void
    {
        $condition = new ApprovalCondition('risk', ApprovalConditionType::INTEGER, ApprovalConditionOperator::GREATER_THAN_OR_EQUAL, 10);
        $this->assertTrue($condition->matches(10));
        $this->assertFalse($condition->matches(9));
        $this->assertTrue((new ApprovalCondition('region', ApprovalConditionType::STRING, ApprovalConditionOperator::IN, ['IN']))->matches('IN'));
        $this->assertTrue((new ApprovalCondition('present', ApprovalConditionType::STRING, ApprovalConditionOperator::EXISTS, null))->matches('value'));
        $this->expectException(InvalidArgumentException::class);
        new ApprovalCondition('risk', ApprovalConditionType::INTEGER, ApprovalConditionOperator::EQUALS, '10');
    }

    public function test_policy_precedence_and_role_composition_are_deterministic(): void
    {
        $context = ApprovalResolutionContext::fromVerifiedFacts('user-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a', 'role-b'], facts: ['risk' => 12], governingEntity: 'business-1');
        $resolver = new ApprovalPolicyResolver;
        $roleA = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('a', 0, 1)]);
        $roleB = $this->policy(ApprovalPolicySource::ROLE, 'role-b', [$this->stage('b', 0, 1)]);
        $business = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('business', 0, 1)]);
        $result = $resolver->resolve($context, [$business, $roleB, $roleA]);
        $this->assertTrue($result->required);
        $this->assertCount(2, $result->policies);
        $this->assertCount(2, $result->stages);

        $noApproval = $this->policy(ApprovalPolicySource::USER, 'user-1', []);
        $result = $resolver->resolve($context, [$business, $roleA, $noApproval]);
        $this->assertTrue($result->configured);
        $this->assertFalse($result->required);
        $this->assertSame(ApprovalResolutionContext::class, $context::class);
    }

    public function test_same_source_overlap_and_invalid_condition_are_not_defaulted(): void
    {
        $context = ApprovalResolutionContext::fromVerifiedFacts('user-1', 'account-1', 'business-1', 'orders.change', 'target-1');
        $a = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('a', 0, 1)], ['scope' => 'all']);
        $b = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('b', 0, 2)], ['scope' => 'all']);
        try {
            (new ApprovalPolicyResolver)->resolve($context, [$a, $b]);
            $this->fail('Ambiguous policy was accepted.');
        } catch (InvalidArgumentException $error) {
            $this->assertSame('Ambiguous approval policy.', $error->getMessage());
        }
        $invalid = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('a', 0, 1)], [], [new ApprovalCondition('missing', ApprovalConditionType::STRING, ApprovalConditionOperator::EQUALS, 'yes')]);
        $this->expectException(InvalidArgumentException::class);
        (new ApprovalPolicyResolver)->resolve($context, [$invalid]);
    }

    public function test_policy_and_request_transition_matrices_are_exact(): void
    {
        $this->assertTrue(ApprovalPolicyLifecycle::canTransition(ApprovalPolicyState::ACTIVE, ApprovalPolicyState::INACTIVE));
        $this->assertTrue(ApprovalPolicyLifecycle::canTransition(ApprovalPolicyState::INACTIVE, ApprovalPolicyState::ACTIVE));
        $this->assertFalse(ApprovalPolicyLifecycle::canTransition(ApprovalPolicyState::ARCHIVED, ApprovalPolicyState::ACTIVE));
        $this->assertTrue(ApprovalRequestLifecycle::canTransition(ApprovalRequestState::PENDING, ApprovalRequestState::APPROVED));
        $this->assertTrue(ApprovalRequestLifecycle::canTransition(ApprovalRequestState::APPROVED, ApprovalRequestState::EXECUTION_FAILED));
        $this->assertFalse(ApprovalRequestLifecycle::canTransition(ApprovalRequestState::REJECTED, ApprovalRequestState::PENDING));
        $this->assertTrue(ApprovalRequestState::INVALIDATED->isTerminal());
    }

    public function test_terminal_request_controls_and_unconfigured_resolution_are_explicit(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $resolver = new ApprovalPolicyResolver;
        $this->assertFalse($resolver->resolve($context, [])->configured);
        $noApproval = $resolver->resolve($context, [$this->policy(ApprovalPolicySource::BUSINESS, null, [])]);
        $this->assertFalse($noApproval->required);

        $withdrawn = $service->submit(new ApprovalRequestInput(hash('sha256', 'withdrawn'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $service->withdraw($withdrawn->requestId, $operation, $context);
        $this->assertSame('withdrawn', DB::table('approval_requests')->where('id', $withdrawn->requestId)->value('state'));

        $expiredUntil = CarbonImmutable::now()->addHour();
        $expired = $service->submit(new ApprovalRequestInput(hash('sha256', 'expired'), $context, [], CarbonImmutable::now(), $expiredUntil, 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $service->expire($expired->requestId, $operation, $context, CarbonImmutable::parse((string) DB::table('approval_requests')->where('id', $expired->requestId)->value('valid_until')));
        $this->assertSame('expired', DB::table('approval_requests')->where('id', $expired->requestId)->value('state'));

        $invalidated = $service->submit(new ApprovalRequestInput(hash('sha256', 'invalidated'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $service->invalidate($invalidated->requestId, $operation, $context);
        $this->assertSame('invalidated', DB::table('approval_requests')->where('id', $invalidated->requestId)->value('state'));
    }

    public function test_store_preserves_policy_identity_history_and_archived_finality(): void
    {
        $policy = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('one', 0, 1)]);
        $store = new ApprovalPolicyStore;
        $store->create($policy, 'admin-1', 'create');
        $this->assertCount(1, $store->all());
        $store->transition($policy->id, ApprovalPolicyState::INACTIVE, 'admin-1', 'pause');
        $updated = new ApprovalPolicy($policy->id, $policy->governingEntity, $policy->accountContext, $policy->businessContext, $policy->source, null,
            $policy->operation, $policy->targetBoundary, [], [], 2, ApprovalPolicyState::INACTIVE, $policy->creatorReference);
        $store->modify($updated, 'admin-1', 'remove approval');
        $this->assertSame(2, $store->get($policy->id)->version);
        $this->assertSame(3, DB::table('approval_policy_history')->where('policy_id', $policy->id)->count());
        $store->transition($policy->id, ApprovalPolicyState::ARCHIVED, 'admin-1', 'retire');
        $this->expectException(InvalidArgumentException::class);
        $store->transition($policy->id, ApprovalPolicyState::ACTIVE, 'admin-1', 'revive');
    }

    public function test_rejection_and_authoritative_committed_reconciliation_are_recorded(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $submission = $service->submit(new ApprovalRequestInput(hash('sha256', 'rejected'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $this->assertSame(ApprovalRequestState::REJECTED, $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::REJECT, $operation, $reviewContext));

        $reconciler = new AttemptReconciler;
        $fingerprint = hash('sha256', 'reconciled');
        $attemptId = $reconciler->fence('Approval', 'orders.change', 'business-1', 'reconciled', $fingerprint, hash('sha256', 'binding'));
        $reconciler->recordCommitted($attemptId, 'Approval', 'orders.change', 'reviewer-1', 'business-1', 'reconciled-result');
        $this->assertSame('committed', DB::table('execution_attempts')->where('id', $attemptId)->value('status'));
    }

    public function test_no_approval_and_configured_owner_paths_create_no_request_or_vote(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $context = ApprovalResolutionContext::fromVerifiedFacts('owner-1', 'account-1', 'business-1', 'orders.change', 'target-1', protectedOwner: true);
        $input = new ApprovalRequestInput(hash('sha256', 'owner'), $context, ['amount' => 1], CarbonImmutable::now(), CarbonImmutable::now()->addMinute(), 'owner-1');
        $submission = $service->submit($input, $operation, [$this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('one', 0, 1)])]);
        $this->assertFalse($submission->requestCreated);
        $this->assertTrue($submission->directOwner);
        $this->assertSame(0, DB::table('approval_requests')->count());
        $this->assertSame('result', $service->executeProtectedOwner($operation, $context, 'owner-exec', hash('sha256', 'owner-payload')));
        $this->assertSame(1, DB::table('mandatory_audit')->whereJsonContains('facts', ['protected_owner_direct_authority' => true])->count());
    }

    public function test_request_freezes_candidates_enforces_quorum_rejection_and_no_self_review(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a'], beneficiaryReferences: ['beneficiary-1']);
        $submission = $service->submit(new ApprovalRequestInput(hash('sha256', 'request'), $context, ['x' => 'frozen'], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 2)])]);
        $this->assertTrue($submission->requestCreated);
        $this->assertSame(2, DB::table('approval_request_candidates')->where('request_id', $submission->requestId)->count());
        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $this->expectException(ApprovalSecureError::class);
        $service->decide($submission->requestId, 'requester-1', ApprovalDecision::APPROVE, $operation, $reviewContext);
    }

    public function test_request_reaches_approved_then_completed_through_authoritative_execution(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requestContext = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $submission = $service->submit(new ApprovalRequestInput(hash('sha256', 'complete'), $requestContext, ['x' => 1], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $this->assertSame(ApprovalRequestState::APPROVED, $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext));
        $this->assertSame('result', $service->execute($submission->requestId, $operation, $reviewContext));
        $this->assertSame('completed', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
        $this->expectException(ApprovalSecureError::class);
        $service->execute($submission->requestId, $operation, $reviewContext);
    }

    public function test_recorded_reviewer_loss_invalidates_and_unvoted_loss_is_excluded(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requestContext = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $submission = $service->submit(new ApprovalRequestInput(hash('sha256', 'loss'), $requestContext, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $operation->binding->eligible = false;
        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $this->assertSame(ApprovalRequestState::INVALIDATED, $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext));
        $this->assertSame('invalidated', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
    }

    public function test_uncertain_outcome_blocks_blind_retry_and_allows_original_bound_retry_after_noncommit(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requestContext = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $submission = $service->submit(new ApprovalRequestInput(hash('sha256', 'uncertain'), $requestContext, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext);
        $operation->mode = 'uncertain';
        try {
            $service->execute($submission->requestId, $operation, $reviewContext);
            $this->fail('Uncertain execution was claimed.');
        } catch (ApprovalSecureError) {
            $this->assertSame('uncertain', DB::table('approval_requests')->where('id', $submission->requestId)->value('execution_control'));
        }
        $operation->evidence = ExecutionEvidence::noSuccess(CarbonImmutable::now(), 'no-success');
        $service->reconcile($submission->requestId, $operation, $reviewContext, true);
        $operation->mode = 'success';
        $this->assertSame('result', $service->execute($submission->requestId, $operation, $reviewContext, true));
        $this->assertSame('completed', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
    }

    public function test_projection_and_secure_error_do_not_disclose_frozen_material(): void
    {
        $projection = new ApprovalProjection;
        $access = new ApprovalProjectionAccessFake;
        $summary = $projection->safeSummary(['id' => 'r', 'state' => 'pending', 'frozen_payload' => ['secret' => 'x']], $access);
        $this->assertArrayNotHasKey('frozen_payload', $summary);
        try {
            $access->history = false;
            $projection->safeHistory([], $access);
            $this->fail('Unauthorized history was disclosed.');
        } catch (ApprovalSecureError $error) {
            $this->assertSame('The approval operation is unavailable.', $error->getMessage());
        }
    }

    public function test_role_composition_qualifies_identical_local_stage_keys_and_ordinals(): void
    {
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a', 'role-b']);
        $stageA = $this->stage('review', 0, 1);
        $stageB = $this->stage('review', 0, 1);
        $policyA = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [$stageA]);
        $policyB = $this->policy(ApprovalPolicySource::ROLE, 'role-b', [$stageB]);
        $resolution = (new ApprovalPolicyResolver)->resolve($context, [$policyB, $policyA]);

        $this->assertCount(2, $resolution->stages);
        $this->assertSame(['review', 'review'], array_map(static fn (ApprovalStage $stage): string => $stage->key, $resolution->stages));
        $this->assertCount(2, array_unique(array_map(static fn (ApprovalStage $stage): string => $stage->qualifiedKey(), $resolution->stages)));
        $submission = $this->service()->submit(new ApprovalRequestInput(hash('sha256', 'qualified-stages'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), new ApprovalOperationFake, [$policyB, $policyA]);
        $this->assertSame(2, DB::table('approval_request_stages')->where('request_id', $submission->requestId)->count());
    }

    public function test_approved_stage_modes_and_reviewer_constraints_are_enforced_without_double_counting(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requester = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $reviewer = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);

        $oneOfTwo = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [new ApprovalStage('one-of-two', 0, 1, [['kind' => 'role', 'reference' => 'role-a']], 'one_of_two')]);
        $oneOfTwoSubmission = $service->submit(new ApprovalRequestInput(hash('sha256', 'one-of-two'), $requester, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$oneOfTwo]);
        $this->assertSame(ApprovalRequestState::APPROVED, $service->decide($oneOfTwoSubmission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewer));

        $allEligible = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [new ApprovalStage('all', 0, 2, [['kind' => 'role', 'reference' => 'role-a']], 'all_eligible')]);
        $allSubmission = $service->submit(new ApprovalRequestInput(hash('sha256', 'all-eligible'), $requester, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$allEligible]);
        $this->assertSame(ApprovalRequestState::PENDING, $service->decide($allSubmission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewer));
        $reviewerTwo = ApprovalResolutionContext::fromVerifiedFacts('reviewer-2', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $this->assertSame(ApprovalRequestState::APPROVED, $service->decide($allSubmission->requestId, 'reviewer-2', ApprovalDecision::APPROVE, $operation, $reviewerTwo));

        $same = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [
            new ApprovalStage('first', 0, 1, [['kind' => 'role', 'reference' => 'role-a']], 'sequential', 'same_across_stages'),
            new ApprovalStage('second', 1, 1, [['kind' => 'role', 'reference' => 'role-a']], 'sequential', 'same_across_stages'),
        ]);
        $sameSubmission = $service->submit(new ApprovalRequestInput(hash('sha256', 'same-reviewer'), $requester, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$same]);
        $this->assertSame(ApprovalRequestState::PENDING, $service->decide($sameSubmission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewer));
        $this->expectException(ApprovalSecureError::class);
        $service->decide($sameSubmission->requestId, 'reviewer-2', ApprovalDecision::APPROVE, $operation, $reviewerTwo);
    }

    public function test_validity_and_exact_context_boundaries_reject_early_expiry_and_wrong_operation(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $policy = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)]);
        $this->expectException(InvalidArgumentException::class);
        $service->submit(new ApprovalRequestInput(hash('sha256', 'early'), $context, [], CarbonImmutable::now()->addMinute(), CarbonImmutable::now()->addMinutes(2), 'requester-1'), $operation, [$policy]);
    }

    public function test_expiry_is_reconciled_at_the_validity_boundary_and_wrong_context_is_not_accepted(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $policy = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)]);
        $submission = $service->submit(new ApprovalRequestInput(hash('sha256', 'boundary'), $context, [], CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addMinute(), 'requester-1'), $operation, [$policy]);
        try {
            $wrongContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'different-target', ['role-a']);
            $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $wrongContext);
            $this->fail('Wrong target context was accepted.');
        } catch (ApprovalSecureError) {
            $this->assertTrue(true);
        }
        try {
            $wrongOperation = new ApprovalOperationFake;
            $wrongOperation->identityValue = 'orders.other';
            $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $wrongOperation, ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.other', 'target-1', ['role-a']));
            $this->fail('Wrong operation was accepted.');
        } catch (ApprovalSecureError) {
            $this->assertTrue(true);
        }
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinutes(2));
        try {
            $this->assertSame(ApprovalRequestState::EXPIRED, $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a'])));
            $this->assertSame('expired', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_execution_expiry_is_committed_before_secure_denial(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requestContext = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $until = CarbonImmutable::now()->addMinute();
        $submission = $service->submit(new ApprovalRequestInput(hash('sha256', 'execution-expiry'), $requestContext, [], CarbonImmutable::now(), $until, 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext);
        CarbonImmutable::setTestNow($until->addSecond());
        try {
            $service->execute($submission->requestId, $operation, $reviewContext);
            $this->fail('Expired execution was accepted.');
        } catch (ApprovalSecureError) {
            $this->assertSame('expired', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_execution_cutoff_is_rechecked_at_the_mutation_boundary(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requestContext = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $until = CarbonImmutable::now()->addMinute();
        $submission = $service->submit(new ApprovalRequestInput(hash('sha256', 'boundary-race'), $requestContext, [], CarbonImmutable::now(), $until, 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext);
        $operation->advanceAtRevalidate = $until->addSecond();
        try {
            $service->execute($submission->requestId, $operation, $reviewContext);
            $this->fail('The mutation-boundary cutoff was bypassed.');
        } catch (ApprovalSecureError) {
            $this->assertSame('expired', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
            $this->assertSame(0, $operation->calls);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_reconciliation_preserves_uncertainty_and_records_definitive_failure(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requestContext = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $policy = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)]);
        $uncertain = $service->submit(new ApprovalRequestInput(hash('sha256', 'reconcile-uncertain'), $requestContext, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$policy]);
        $service->decide($uncertain->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext);
        $operation->mode = 'uncertain';
        try {
            $service->execute($uncertain->requestId, $operation, $reviewContext);
        } catch (ApprovalSecureError) {
        }
        $operation->evidence = ExecutionEvidence::uncertain(CarbonImmutable::now(), 'still-uncertain');
        $this->assertSame('uncertain', $service->reconcile($uncertain->requestId, $operation, $reviewContext)->outcome);
        $this->assertSame('uncertain', DB::table('approval_requests')->where('id', $uncertain->requestId)->value('execution_control'));

        $failed = $service->submit(new ApprovalRequestInput(hash('sha256', 'reconcile-failed'), $requestContext, ['case' => 'failed'], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$policy]);
        $service->decide($failed->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext);
        $operation->evidence = ExecutionEvidence::definitiveFailure(CarbonImmutable::now(), 'failed');
        try {
            $service->execute($failed->requestId, $operation, $reviewContext);
        } catch (ApprovalSecureError) {
        }
        $this->assertSame('definitive_failure', $service->reconcile($failed->requestId, $operation, $reviewContext)->outcome);
        $this->assertSame('execution_failed', DB::table('approval_requests')->where('id', $failed->requestId)->value('state'));
    }

    public function test_terminal_evidence_order_is_authoritative_and_uncertainty_has_no_ninth_request_state(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requestContext = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $submission = $service->submit(new ApprovalRequestInput(hash('sha256', 'terminal-order'), $requestContext, [], CarbonImmutable::now()->subHour(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext);
        $operation->mode = 'uncertain';
        try {
            $service->execute($submission->requestId, $operation, $reviewContext);
        } catch (ApprovalSecureError) {
            // The request remains Approved while the terminal event is only evidence.
        }
        $service->withdraw($submission->requestId, $operation, $requestContext);
        $this->assertSame('approved', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
        $operation->evidence = ExecutionEvidence::noSuccess(CarbonImmutable::now(), 'authoritative-no-success');
        $service->reconcile($submission->requestId, $operation, $reviewContext);
        $this->assertSame('withdrawn', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
        $this->assertSame(1, DB::table('approval_request_terminal_events')->where('request_id', $submission->requestId)->count());
        $this->assertSame('uncertain', DB::table('approval_requests')->where('id', $submission->requestId)->value('execution_control'));
    }

    public function test_success_evidence_after_a_terminal_event_opens_an_integrity_incident(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requestContext = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $submission = $service->submit(new ApprovalRequestInput(hash('sha256', 'terminal-success'), $requestContext, [], CarbonImmutable::now()->subHour(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext);
        $operation->mode = 'uncertain';
        try {
            $service->execute($submission->requestId, $operation, $reviewContext);
        } catch (ApprovalSecureError) {
        }
        $service->withdraw($submission->requestId, $operation, $requestContext);
        $operation->evidence = ExecutionEvidence::success(CarbonImmutable::now(), CarbonImmutable::now()->addMinute(), 'late-commit');
        $service->reconcile($submission->requestId, $operation, $reviewContext);
        $this->assertSame('approved', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
        $this->assertSame('integrity_incident', DB::table('approval_requests')->where('id', $submission->requestId)->value('execution_control'));
        $this->assertSame(1, DB::table('approval_integrity_incidents')->where('request_id', $submission->requestId)->count());
    }

    public function test_unauthorized_mutation_evidence_opens_an_independent_integrity_incident(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requestContext = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $submission = $service->submit(new ApprovalRequestInput(hash('sha256', 'unauthorized-reconciliation'), $requestContext, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext);
        $operation->mode = 'uncertain';
        try {
            $service->execute($submission->requestId, $operation, $reviewContext);
        } catch (ApprovalSecureError) {
        }
        $operation->evidence = ExecutionEvidence::unauthorizedMutation(CarbonImmutable::now(), 'unauthorized-commit');
        $service->reconcile($submission->requestId, $operation, $reviewContext);
        $this->assertSame('approved', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
        $this->assertSame('integrity_incident', DB::table('approval_requests')->where('id', $submission->requestId)->value('execution_control'));
        $this->assertSame('unauthorized_mutation', DB::table('approval_integrity_incidents')->where('request_id', $submission->requestId)->value('kind'));
    }

    public function test_execution_fence_serializes_against_a_second_postgresql_connection(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requestContext = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $policy = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)]);
        $submission = $service->submit(new ApprovalRequestInput(hash('sha256', 'postgres-fence'), $requestContext, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$policy]);
        $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext);
        config(['database.connections.gf04c_second' => config('database.connections.pgsql')]);
        $second = DB::connection('gf04c_second');
        $second->beginTransaction();
        try {
            $second->select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['approval-policy:'.$policy->id]);
            DB::statement("SET LOCAL lock_timeout TO '100ms'");
            $service->execute($submission->requestId, $operation, $reviewContext);
            $this->fail('Execution bypassed the policy fence.');
        } catch (QueryException $error) {
            $this->assertSame('55P03', $error->getCode());
        } finally {
            $second->rollBack();
            DB::purge('gf04c_second');
        }
        $this->assertSame(0, $operation->calls);
    }

    public function test_relevant_policy_change_invalidates_only_affected_requests_and_preserves_revisions(): void
    {
        $store = new ApprovalPolicyStore;
        $policy = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('one', 0, 1)]);
        $unrelatedBase = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('one', 0, 1)]);
        $unrelated = new ApprovalPolicy($unrelatedBase->id, $unrelatedBase->governingEntity, $unrelatedBase->accountContext, $unrelatedBase->businessContext, $unrelatedBase->source, null, 'orders.other', $unrelatedBase->targetBoundary, [], $unrelatedBase->stages, 1, ApprovalPolicyState::ACTIVE, $unrelatedBase->creatorReference);
        $store->create($policy, 'admin-1', 'create');
        $store->create($unrelated, 'admin-1', 'create');
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1');
        $submission = $service->submit(new ApprovalRequestInput(hash('sha256', 'policy-revision'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, $store->all());
        $revisedUnrelated = new ApprovalPolicy($unrelated->id, $unrelated->governingEntity, $unrelated->accountContext, $unrelated->businessContext, $unrelated->source, null, $unrelated->operation, $unrelated->targetBoundary, [], $unrelated->stages, 2, ApprovalPolicyState::ACTIVE, $unrelated->creatorReference);
        $store->modify($revisedUnrelated, 'admin-1', 'unrelated');
        $this->assertSame('pending', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
        $revised = new ApprovalPolicy($policy->id, $policy->governingEntity, $policy->accountContext, $policy->businessContext, $policy->source, null, $policy->operation, $policy->targetBoundary, [], $policy->stages, 2, ApprovalPolicyState::ACTIVE, $policy->creatorReference);
        $store->modify($revised, 'admin-1', 'relevant');
        $this->assertSame('invalidated', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
        $this->assertSame(2, DB::table('approval_policy_revisions')->where('policy_id', $policy->id)->count());
    }

    public function test_equivalent_request_cannot_bypass_idempotency_with_a_new_request_key(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $policy = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)]);
        $from = CarbonImmutable::now();
        $until = $from->addHour();
        $service->submit(new ApprovalRequestInput(hash('sha256', 'equivalent-one'), $context, ['same' => true], $from, $until, 'requester-1'), $operation, [$policy]);
        $this->expectException(ApprovalSecureError::class);
        $service->submit(new ApprovalRequestInput(hash('sha256', 'equivalent-two'), $context, ['same' => true], $from, $until, 'requester-1'), $operation, [$policy]);
    }

    public function test_submission_revalidates_current_policy_revision_inside_applicability_fence(): void
    {
        $store = new ApprovalPolicyStore;
        $policy = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('one', 0, 1)]);
        $store->create($policy, 'admin-1', 'create');
        $revised = new ApprovalPolicy($policy->id, $policy->governingEntity, $policy->accountContext, $policy->businessContext,
            $policy->source, $policy->subjectReference, $policy->operation, $policy->targetBoundary,
            $policy->conditions, [new ApprovalStage('one', 0, 2, [['kind' => 'role', 'reference' => 'role-a']])],
            2, ApprovalPolicyState::ACTIVE, $policy->creatorReference);
        $store->modify($revised, 'admin-1', 'tighten');
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $this->expectException(ApprovalSecureError::class);
        $this->service()->submit(new ApprovalRequestInput(hash('sha256', 'stale-policy'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), new ApprovalOperationFake, [$policy]);
    }

    public function test_review_revalidates_a_newly_applicable_higher_precedence_policy(): void
    {
        $store = new ApprovalPolicyStore;
        $business = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('one', 0, 1)]);
        $store->create($business, 'admin-1', 'create');
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requester = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $submission = $service->submit(new ApprovalRequestInput(hash('sha256', 'higher-policy'), $requester, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, $store->all());
        $userPolicy = new ApprovalPolicy(CanonicalIdentifier::generate()->value, 'business-1', 'account-1', 'business-1', ApprovalPolicySource::USER,
            'requester-1', 'orders.change', [], [], [], 1, ApprovalPolicyState::ACTIVE, 'admin-1');
        $store->create($userPolicy, 'admin-1', 'new higher-precedence policy');
        $this->assertSame(ApprovalRequestState::INVALIDATED, $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation,
            ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a'])));
    }

    public function test_revalidation_does_not_double_count_a_voted_candidate(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requester = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $reviewer = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $policy = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [new ApprovalStage('two', 0, 2, [['kind' => 'role', 'reference' => 'role-a']])]);
        $submission = $service->submit(new ApprovalRequestInput(hash('sha256', 'double-count'), $requester, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$policy]);
        $this->assertSame(ApprovalRequestState::PENDING, $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewer));
        DB::table('approval_request_candidates')->where('request_id', $submission->requestId)->where('reviewer_reference', 'reviewer-2')->update(['status' => 'excluded', 'exclusion_reason' => 'lost']);
        $operation->binding->ineligible = ['reviewer-2'];
        $this->assertSame(ApprovalRequestState::INVALIDATED, $service->decide($submission->requestId, 'reviewer-2', ApprovalDecision::APPROVE, $operation,
            ApprovalResolutionContext::fromVerifiedFacts('reviewer-2', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a'])));
    }

    public function test_distinct_reviewer_quorum_rejects_an_infeasible_shared_pool(): void
    {
        $stageOne = new ApprovalStage('one', 0, 1, [['kind' => 'role', 'reference' => 'role-a']], 'sequential', 'distinct_across_request');
        $stageTwo = new ApprovalStage('two', 1, 1, [['kind' => 'role', 'reference' => 'role-a']], 'sequential', 'distinct_across_request');
        $policy = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [$stageOne, $stageTwo]);
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $operation = new ApprovalOperationFake;
        $operation->binding->candidateReferences = ['reviewer-1'];
        $this->expectException(InvalidArgumentException::class);
        $this->service()->submit(new ApprovalRequestInput(hash('sha256', 'distinct-infeasible'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$policy]);
    }

    public function test_lifecycle_requires_operation_specific_trusted_authorization_after_binding(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requester = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $submission = $service->submit(new ApprovalRequestInput(hash('sha256', 'lifecycle-authorization'), $requester, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $operation->deniedLifecycleActions = ['withdrawal'];

        $this->expectException(ApprovalSecureError::class);
        $service->withdraw($submission->requestId, $operation, $requester);
    }

    public function test_same_stage_and_mixed_reviewer_constraints_fail_closed_when_infeasible(): void
    {
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $operation = new ApprovalOperationFake;
        $operation->binding->candidateReferencesByStage = [
            'first' => ['reviewer-1'], 'second' => ['reviewer-1'], 'distinct' => ['reviewer-1'],
        ];
        $sameWithDifferentCounts = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [
            new ApprovalStage('first', 0, 1, [['kind' => 'role', 'reference' => 'role-a']], 'sequential', 'same_across_stages'),
            new ApprovalStage('second', 1, 2, [['kind' => 'role', 'reference' => 'role-a']], 'sequential', 'same_across_stages'),
        ]);
        try {
            $this->service()->submit(new ApprovalRequestInput(hash('sha256', 'same-count-mismatch'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$sameWithDifferentCounts]);
            $this->fail('Infeasible same-across-stages quorum was accepted.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $mixed = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [
            new ApprovalStage('first', 0, 1, [['kind' => 'role', 'reference' => 'role-a']], 'sequential', 'same_across_stages'),
            new ApprovalStage('second', 1, 1, [['kind' => 'role', 'reference' => 'role-a']], 'sequential', 'same_across_stages'),
            new ApprovalStage('distinct', 2, 1, [['kind' => 'role', 'reference' => 'role-a']], 'sequential', 'distinct_across_request'),
        ]);
        $this->expectException(InvalidArgumentException::class);
        $this->service()->submit(new ApprovalRequestInput(hash('sha256', 'mixed-infeasible'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$mixed]);
    }

    public function test_expiry_rejects_out_of_window_and_terminal_reentry(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $from = CarbonImmutable::now();
        $submission = $service->submit(new ApprovalRequestInput(hash('sha256', 'expiry-guards'), $context, [], $from, $from->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        try {
            $service->expire($submission->requestId, $operation, $context, $from->subSecond());
            $this->fail('Out-of-window expiry was accepted.');
        } catch (ApprovalSecureError) {
            self::assertTrue(true);
        }
        $service->withdraw($submission->requestId, $operation, $context);
        $this->expectException(ApprovalSecureError::class);
        $service->expire($submission->requestId, $operation, $context, $from);
    }

    private function service(): ApprovalService
    {
        return new ApprovalService(new ApprovalPolicyResolver, new ExecutionTransaction(new EventRegistry), new AttemptReconciler);
    }

    /** @param list<ApprovalStage> $stages @param array<string,mixed> $target @param list<ApprovalCondition> $conditions */
    private function policy(ApprovalPolicySource $source, ?string $subject, array $stages, array $target = [], array $conditions = []): ApprovalPolicy
    {
        return new ApprovalPolicy(CanonicalIdentifier::generate()->value, 'business-1', 'account-1', 'business-1', $source, $subject, 'orders.change', $target, $conditions, $stages, 1, ApprovalPolicyState::ACTIVE, 'creator-1');
    }

    private function stage(string $key, int $ordinal, int $required): ApprovalStage
    {
        return new ApprovalStage($key, $ordinal, $required, [['kind' => 'role', 'reference' => 'role-a']]);
    }
}

final class ApprovalProjectionAccessFake implements ApprovalProjectionAccess
{
    public bool $summary = true;

    public bool $history = true;

    public function mayViewSummary(array $request): bool
    {
        return $this->summary;
    }

    public function mayViewHistory(array $event): bool
    {
        return $this->history;
    }
}

final class ApprovalBindingFake implements ReviewerAuthorityBinding
{
    public bool $eligible = true;

    /** @var list<string> */
    public array $ineligible = [];

    /** @var list<string> */
    public array $candidateReferences = ['reviewer-1', 'reviewer-2'];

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
            && in_array($reviewerReference, ['reviewer-1', 'reviewer-2'], true);
    }

    public function safeReviewerView(string $reviewerReference, ApprovalResolutionContext $context): array
    {
        return ['eligible' => $this->eligible];
    }
}

final class ApprovalOperationFake implements ApprovalOperationContract
{
    public string $mode = 'success';

    public string $identityValue = 'orders.change';

    public int $calls = 0;

    public ApprovalBindingFake $binding;

    public ?ExecutionEvidence $evidence = null;

    public ?CarbonImmutable $advanceAtRevalidate = null;

    /** @var list<string> */
    public array $deniedLifecycleActions = [];

    public function __construct()
    {
        $this->binding = new ApprovalBindingFake;
    }

    public function identity(): string
    {
        return $this->identityValue;
    }

    public function version(): int
    {
        return 1;
    }

    public function permissionReference(): string
    {
        return 'orders.change.permission';
    }

    public function reviewerBinding(): ReviewerAuthorityBinding
    {
        return $this->binding;
    }

    public function authorizeLifecycle(string $action, ApprovalResolutionContext $context, ApprovalRequestState $currentState): void
    {
        if (in_array($action, $this->deniedLifecycleActions, true)) {
            throw new ApprovalSecureError;
        }
    }

    public function validateRequest(ApprovalResolutionContext $context, array $payload): void {}

    public function revalidate(ApprovalResolutionContext $context, array $payload): void
    {
        if ($this->advanceAtRevalidate !== null) {
            CarbonImmutable::setTestNow($this->advanceAtRevalidate);
        }
    }

    public function execute(ApprovalResolutionContext $context, array $payload, string $attemptId): ExecutionOutcome
    {
        $this->calls++;
        if ($this->mode === 'uncertain') {
            throw new UncertainExecution;
        }

        return new ExecutionOutcome('result', []);
    }

    public function authoritativeOutcome(ApprovalResolutionContext $context, array $payload, string $attemptId): ExecutionEvidence
    {
        return $this->evidence ?? ExecutionEvidence::noSuccess(CarbonImmutable::now(), 'no-success');
    }
}
