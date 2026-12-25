<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Approval\ApprovalCondition;
use App\Application\Approval\ApprovalConditionOperator;
use App\Application\Approval\ApprovalConditionParameter;
use App\Application\Approval\ApprovalConditionType;
use App\Application\Approval\ApprovalDecision;
use App\Application\Approval\ApprovalOperationContract;
use App\Application\Approval\ApprovalOperationRegistry;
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
use App\Application\Approval\ApprovalSubmission;
use App\Application\Approval\ExecutionEvidence;
use App\Application\Execution\AttemptReconciler;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Execution\OperationRegistry;
use App\Application\Security\SessionAdministrationOperation;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Tests\Support\ApprovalOperationFake;
use Tests\TestCase;

final class ApprovalArchitectureTest extends TestCase
{
    /** @var list<resource> */
    private array $concurrencyProcesses = [];

    /** @var list<string> */
    private array $concurrencyDirectories = [];

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        foreach ($this->concurrencyProcesses as $process) {
            if (is_resource($process)) {
                proc_terminate($process, 9);
                proc_close($process);
            }
        }
        foreach ($this->concurrencyDirectories as $directory) {
            if (is_dir($directory)) {
                $this->removeConcurrencyBarrier($directory);
            }
        }
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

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

    public function test_invalid_actual_condition_facts_cannot_resolve_to_no_approval(): void
    {
        foreach ([ApprovalConditionOperator::EQUALS, ApprovalConditionOperator::NOT_EQUALS,
            ApprovalConditionOperator::GREATER_THAN, ApprovalConditionOperator::IN, ApprovalConditionOperator::NOT_IN] as $operator) {
            $condition = new ApprovalCondition('risk', ApprovalConditionType::INTEGER, $operator,
                in_array($operator, [ApprovalConditionOperator::IN, ApprovalConditionOperator::NOT_IN], true) ? [10] : 10);
            $policy = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('one', 0, 1)], conditions: [$condition]);
            $definition = new ApprovalConditionParameter(ApprovalConditionType::INTEGER, [$operator]);
            foreach (['10', null, true, [], 10.0] as $invalid) {
                $context = ApprovalResolutionContext::fromVerifiedFacts('user-1', 'account-1', 'business-1',
                    'orders.change', 'target-1', facts: ['risk' => $invalid]);
                try {
                    (new ApprovalPolicyResolver)->resolve($context, [$policy], ['risk' => $definition]);
                    self::fail('Invalid mandatory facts resolved without rejection.');
                } catch (InvalidArgumentException $exception) {
                    self::assertSame('Approval condition type mismatch.', $exception->getMessage());
                }
            }
        }
    }

    public function test_date_uuid_and_operator_condition_validation_rejects_invalid_semantics(): void
    {
        $date = new ApprovalCondition('day', ApprovalConditionType::DATE, ApprovalConditionOperator::EQUALS, '2024-02-29');
        self::assertTrue($date->matches('2024-02-29'));
        $identifier = CanonicalIdentifier::generate()->value;
        $uuid = new ApprovalCondition('target', ApprovalConditionType::UUID, ApprovalConditionOperator::EQUALS, $identifier);
        self::assertTrue($uuid->matches($identifier));
        foreach ([[$date, '2025-02-29'], [$date, 'not-a-date'], [$uuid, str_repeat('-', 36)]] as [$condition, $actual]) {
            try {
                $condition->matches($actual);
                self::fail('Invalid actual semantic value was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Approval condition type mismatch.', $exception->getMessage());
            }
        }
        $this->expectException(InvalidArgumentException::class);
        new ApprovalCondition('enabled', ApprovalConditionType::BOOLEAN, ApprovalConditionOperator::GREATER_THAN, false);
    }

    public function test_persisted_enum_conditions_require_exact_registered_domains(): void
    {
        $condition = new ApprovalCondition('category', ApprovalConditionType::ENUM, ApprovalConditionOperator::EQUALS, 'sensitive');
        $policy = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('one', 0, 1)], conditions: [$condition]);
        $store = new ApprovalPolicyStore;
        $store->create($policy, 'manager-1', 'Registered enum condition');
        $stored = $store->get($policy->id);
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1',
            'orders.change', 'target-1', facts: ['category' => 'sensitive']);
        $definition = new ApprovalConditionParameter(ApprovalConditionType::ENUM,
            [ApprovalConditionOperator::EQUALS, ApprovalConditionOperator::IN], ['normal', 'sensitive']);
        $operation = new ApprovalOperationFake;
        $operation->conditionParameterDefinitions = ['category' => $definition];
        $registry = new ApprovalOperationRegistry;
        $registry->register($operation);
        $operation->conditionParameterDefinitions = [];
        self::assertSame($definition, $registry->conditionParameters('orders.change')['category']);
        $resolver = new ApprovalPolicyResolver;
        self::assertTrue($resolver->resolve($context, [$stored], $registry->conditionParameters('orders.change'))->required);

        $otherOperation = new ApprovalOperationFake;
        $otherOperation->identityValue = 'orders.other';
        $otherOperation->conditionParameterDefinitions = ['category' => $definition];
        $otherRegistry = new ApprovalOperationRegistry;
        $otherRegistry->register($otherOperation);
        $narrowOperation = new ApprovalOperationFake;
        $narrowOperation->conditionParameterDefinitions = ['category' => new ApprovalConditionParameter(
            ApprovalConditionType::ENUM, [ApprovalConditionOperator::EQUALS], ['normal'])];
        $narrowRegistry = new ApprovalOperationRegistry;
        $narrowRegistry->register($narrowOperation);
        foreach ([$otherRegistry, $narrowRegistry, new ApprovalOperationRegistry] as $invalidRegistry) {
            try {
                $resolver->resolve($context, [$stored], $invalidRegistry->conditionParameters('orders.change'));
                self::fail('An unavailable or incompatible enum domain was accepted.');
            } catch (InvalidArgumentException) {
                self::assertSame(1, $store->get($policy->id)->version);
            }
        }
        $invalid = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1',
            'orders.change', 'target-1', facts: ['category' => 'unregistered']);
        $this->expectException(InvalidArgumentException::class);
        $resolver->resolve($invalid, [$stored], $registry->conditionParameters('orders.change'));
    }

    public function test_empty_enum_domains_and_empty_condition_sets_are_rejected(): void
    {
        try {
            new ApprovalConditionParameter(ApprovalConditionType::ENUM, [ApprovalConditionOperator::EQUALS], []);
            self::fail('Empty enum domain was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Invalid registered approval condition parameter.', $exception->getMessage());
        }
        $this->expectException(InvalidArgumentException::class);
        new ApprovalCondition('risk', ApprovalConditionType::INTEGER, ApprovalConditionOperator::NOT_IN, []);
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
        $a = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('a', 0, 1)], ['target' => 'target-1']);
        $b = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('b', 0, 2)], ['target' => 'target-1']);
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

    public function test_equivalent_same_subject_policies_are_rejected_but_independent_roles_compose(): void
    {
        $context = ApprovalResolutionContext::fromVerifiedFacts('user-1', 'account-1', 'business-1',
            'orders.change', 'target-1', ['role-a', 'role-b']);
        $resolver = new ApprovalPolicyResolver;
        $first = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)]);
        $independent = $this->policy(ApprovalPolicySource::ROLE, 'role-b', [$this->stage('one', 0, 1)]);
        self::assertCount(2, $resolver->resolve($context, [$first, $independent])->policies);

        foreach ([ApprovalPolicySource::ROLE, ApprovalPolicySource::BUSINESS] as $source) {
            $subject = $source === ApprovalPolicySource::ROLE ? 'role-a' : null;
            $policies = [
                $this->policy($source, $subject, [$this->stage('one', 0, 1)]),
                $this->policy($source, $subject, [$this->stage('one', 0, 1)]),
            ];
            try {
                $resolver->resolve($context, $policies);
                self::fail('Equivalent duplicate policies were accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Equivalent duplicate approval policy.', $exception->getMessage());
            }
        }
    }

    public function test_policy_target_boundary_rejects_unregistered_dimensions_and_wildcard_values(): void
    {
        $stage = $this->stage('one', 0, 1);
        foreach ([['scope' => 'all'], ['target' => null], ['target' => '']] as $boundary) {
            try {
                $this->policy(ApprovalPolicySource::BUSINESS, null, [$stage], $boundary);
                self::fail('Unregistered or wildcard target boundary was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Approval policy target boundary is unavailable.', $exception->getMessage());
            }
        }

        $targeted = $this->policy(ApprovalPolicySource::BUSINESS, null, [$stage], ['target' => 'target-1']);
        $matching = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1',
            'orders.change', 'target-1');
        $different = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1',
            'orders.change', 'target-2');
        self::assertTrue($targeted->matches($matching));
        self::assertFalse($targeted->matches($different));
    }

    public function test_policy_creation_rejects_equivalent_duplicates_without_writing_evidence(): void
    {
        $store = new ApprovalPolicyStore;
        $first = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)]);
        $duplicate = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)]);
        $independent = $this->policy(ApprovalPolicySource::ROLE, 'role-b', [$this->stage('one', 0, 1)]);
        $store->create($first, 'manager-1', 'Original');
        $store->create($independent, 'manager-1', 'Independent role');

        try {
            $store->create($duplicate, 'manager-1', 'Duplicate');
            self::fail('Duplicate policy was persisted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Equivalent duplicate approval policy.', $exception->getMessage());
        }
        self::assertFalse(DB::table('approval_policies')->where('id', $duplicate->id)->exists());
        self::assertFalse(DB::table('approval_policy_history')->where('policy_id', $duplicate->id)->exists());
        self::assertFalse(DB::table('approval_policy_revisions')->where('policy_id', $duplicate->id)->exists());
        self::assertSame(1, $store->get($first->id)->version);
        self::assertSame(1, $store->get($independent->id)->version);
    }

    public function test_duplicate_policy_modification_preserves_original_revision_and_history(): void
    {
        $store = new ApprovalPolicyStore;
        $first = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('one', 0, 1)]);
        $second = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('two', 0, 2)]);
        $store->create($first, 'manager-1', 'First policy');
        $store->create($second, 'manager-1', 'Different policy');
        $history = DB::table('approval_policy_history')->where('policy_id', $second->id)->get()->all();
        $duplicate = new ApprovalPolicy($second->id, $second->governingEntity, $second->accountContext,
            $second->businessContext, $second->source, $second->subjectReference, $second->operation,
            $first->targetBoundary, $first->conditions, $first->stages, 2, $second->state, $second->creatorReference);

        try {
            $store->modify($duplicate, 'manager-1', 'Duplicate existing policy');
            self::fail('Equivalent modification was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Equivalent duplicate approval policy.', $exception->getMessage());
        }

        self::assertSame(1, $store->get($second->id)->version);
        self::assertSame('two', $store->get($second->id)->stages[0]->key);
        self::assertEquals($history, DB::table('approval_policy_history')->where('policy_id', $second->id)->get()->all());
        self::assertFalse(DB::table('approval_policy_revisions')->where('policy_id', $second->id)->where('version', 2)->exists());
    }

    public function test_unresolved_intent_blocks_new_keys_after_policy_revision_and_direct_execution(): void
    {
        $operation = new ApprovalOperationFake;
        $service = $this->service($operation);
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1',
            'orders.change', 'target-1', governingEntity: 'business-1');
        $policy = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('one', 0, 1)]);
        $payload = ['amount' => 10];
        $input = new ApprovalRequestInput(hash('sha256', 'original-intent'), $context, $payload,
            CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1');
        $submission = $this->submitWithCurrentPolicies($service, $input, $operation, [$policy]);
        $reviewer = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1',
            'orders.change', 'target-1', governingEntity: 'business-1');
        $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewer);
        $operation->mode = 'uncertain';
        try {
            $service->execute($submission->requestId, $operation, $reviewer);
            self::fail('Uncertain execution was reported as success.');
        } catch (ApprovalSecureError) {
            self::assertSame('uncertain', DB::table('approval_requests')->where('id', $submission->requestId)->value('execution_control'));
        }
        $operation->mode = 'success';
        $revised = new ApprovalPolicy($policy->id, $policy->governingEntity, $policy->accountContext,
            $policy->businessContext, $policy->source, null, $policy->operation, [], [], [], 2,
            ApprovalPolicyState::ACTIVE, $policy->creatorReference);
        (new ApprovalPolicyStore)->modify($revised, 'manager-1', 'No approval now required');

        foreach (['submit', 'direct'] as $path) {
            try {
                if ($path === 'submit') {
                    $service->submit(new ApprovalRequestInput(hash('sha256', 'new-intent-key'), $context, $payload,
                        CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$revised]);
                } else {
                    $service->executeDirect($context, 'new-direct-key', $payload);
                }
                self::fail('Unresolved original execution was bypassed.');
            } catch (ApprovalSecureError) {
                self::assertSame(1, $operation->calls);
            }
        }

        self::assertSame('result', $service->executeDirect($context, 'distinct-intent', ['amount' => 11]));
        self::assertSame(2, $operation->calls);
    }

    public function test_uncertain_direct_attempt_is_durable_and_blocks_equivalent_direct_or_approval_intent(): void
    {
        $operationIdentity = 'orders.direct.intent.'.str_replace('-', '', CanonicalIdentifier::generate()->value);
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1',
            $operationIdentity, 'target-1', governingEntity: 'business-1');
        $operation = new ApprovalOperationFake;
        $operation->identityValue = $operationIdentity;
        $service = $this->service($operation);
        $payload = ['amount' => 29];
        $operation->mode = 'uncertain';
        try {
            $service->executeDirect($context, 'uncertain-direct-intent', $payload);
            self::fail('Uncertain direct execution was reported as success.');
        } catch (ApprovalSecureError) {
            self::assertSame(1, $operation->calls);
        }

        self::assertSame('uncertain', DB::table('execution_attempts')->where('owner', 'Approval')
            ->where('operation', $operationIdentity)->where('request_key', 'uncertain-direct-intent')->value('status'));
        $operation->mode = 'success';
        try {
            $service->executeDirect($context, 'new-direct-intent-key', $payload);
            self::fail('Equivalent direct intent bypassed the uncertain attempt fence.');
        } catch (ApprovalSecureError) {
            self::assertSame(0, DB::table('execution_attempts')->where('owner', 'Approval')
                ->where('operation', $operationIdentity)->where('request_key', 'new-direct-intent-key')->count());
        }

        try {
            $service->submit(new ApprovalRequestInput(hash('sha256', 'same-direct-intent'), $context, $payload,
                CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, []);
            self::fail('Approval submission bypassed the uncertain direct intent.');
        } catch (ApprovalSecureError) {
            self::assertSame(0, DB::table('approval_requests')->where('operation', $operationIdentity)->count());
        }

        self::assertSame('result', $service->executeDirect($context, 'distinct-direct-intent-key', ['amount' => 30]));
        self::assertSame(2, $operation->calls);
    }

    public function test_uncertain_direct_attempt_can_reconcile_authoritative_noncommit(): void
    {
        $operation = new ApprovalOperationFake;
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1',
            'orders.change', 'target-1', governingEntity: 'business-1');
        $service = $this->service($operation);
        $payload = ['amount' => 31];
        try {
            $service->executeDirect($context, 'direct-reconcile', $payload, controlledRetry: true);
            self::fail('Controlled retry created a new direct attempt.');
        } catch (ApprovalSecureError) {
            self::addToAssertionCount(1);
        }
        $operation->mode = 'uncertain';
        try {
            $service->executeDirect($context, 'direct-reconcile', $payload);
            self::fail('Uncertain direct execution was reported as committed.');
        } catch (ApprovalSecureError) {
            self::addToAssertionCount(1);
        }

        $attempt = DB::table('execution_attempts')->where('owner', 'Approval')->where('operation', 'orders.change')
            ->where('request_key', 'direct-reconcile')->sole();
        $validAttemptId = $attempt->id;
        $malformedAttemptId = CanonicalIdentifier::generate()->value;
        $malformedAttemptId[14] = '4';
        DB::table('execution_attempts')->where('id', $validAttemptId)->update(['id' => $malformedAttemptId]);
        try {
            $service->reconcileDirect('direct-reconcile', $operation, $context, $payload);
            self::fail('Malformed persisted direct-attempt ID was not rejected.');
        } catch (ApprovalSecureError) {
            self::addToAssertionCount(1);
        } finally {
            DB::table('execution_attempts')->where('id', $malformedAttemptId)->update(['id' => $validAttemptId]);
        }

        $operation->mode = 'success';
        $evidence = $service->reconcileDirect('direct-reconcile', $operation, $context, $payload, retryPermitted: true);
        self::assertSame('no_success', $evidence->outcome);
        self::assertDatabaseHas('execution_attempts', [
            'owner' => 'Approval', 'operation' => 'orders.change', 'request_key' => 'direct-reconcile', 'status' => 'aborted',
        ]);
        self::assertSame('result', $service->executeDirect($context, 'direct-reconcile', $payload, controlledRetry: true));
    }

    public function test_session_uncertainty_fences_same_effect_across_reason_requester_and_request_key(): void
    {
        $account = CanonicalIdentifier::generate()->value;
        $session = CanonicalIdentifier::generate()->value;
        $operation = new ApprovalOperationFake;
        $operation->identityValue = 'sessions.revoke_other';
        $service = $this->service($operation);
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1',
            $operation->identity(), $account, governingEntity: 'business-1');
        $payload = ['account' => $account, 'targets' => [['session' => $session, 'generation' => 1]], 'reason' => 'First reason'];
        $operation->mode = 'uncertain';
        try {
            $service->executeDirect($context, 'first-session-attempt', $payload);
            self::fail('Uncertain execution was reported as success.');
        } catch (ApprovalSecureError) {
            self::assertSame(1, $operation->calls);
        }

        $operation->mode = 'success';
        $changed = [...$payload, 'reason' => 'Different audit reason'];
        $otherActor = ApprovalResolutionContext::fromVerifiedFacts('requester-2', 'account-1', 'business-1',
            $operation->identity(), $account, governingEntity: 'business-1');
        foreach ([$context, $otherActor] as $actor) {
            try {
                $service->executeDirect($actor, 'changed-session-attempt-'.$actor->actorReference, $changed);
                self::fail('Equivalent session revocation bypassed uncertain execution.');
            } catch (ApprovalSecureError) {
                self::assertSame(1, $operation->calls);
            }
        }
        try {
            $service->submit(new ApprovalRequestInput(hash('sha256', 'changed-session-request'), $otherActor, $changed,
                CarbonImmutable::now(), CarbonImmutable::now()->addHour(), $otherActor->actorReference), $operation, []);
            self::fail('Equivalent session submission bypassed uncertain execution.');
        } catch (ApprovalSecureError) {
            self::assertSame(0, DB::table('approval_requests')->where('operation', $operation->identity())->count());
        }

        self::assertSame('result', $service->executeDirect($context, 'distinct-session-generation',
            [...$changed, 'targets' => [['session' => $session, 'generation' => 2]]]));
        self::assertSame(2, $operation->calls);
    }

    public function test_uncertain_session_effects_fence_overlapping_single_and_bulk_selections_across_contexts(): void
    {
        $account = CanonicalIdentifier::generate()->value;
        $first = CanonicalIdentifier::generate()->value;
        $second = CanonicalIdentifier::generate()->value;
        $third = CanonicalIdentifier::generate()->value;
        foreach (['sessions.revoke_other', 'sessions.bulk_revoke'] as $uncertainOperation) {
            DB::beginTransaction();
            try {
                $operation = new ApprovalOperationFake;
                $operation->identityValue = $uncertainOperation;
                $service = $this->service($operation);
                $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1',
                    $uncertainOperation, $account, governingEntity: 'business-1');
                $payload = ['account' => $account, 'targets' => [['session' => $first, 'generation' => 1]], 'reason' => 'Initial'];
                if ($uncertainOperation === 'sessions.bulk_revoke') {
                    $payload['targets'][] = ['session' => $second, 'generation' => 1];
                }
                $operation->mode = 'uncertain';
                try {
                    $service->executeDirect($context, 'uncertain-overlap', $payload);
                    self::fail('Uncertainty was reported as success.');
                } catch (ApprovalSecureError) {
                    self::assertSame(1, $operation->calls);
                }
                $attempt = DB::table('execution_attempts')->where('request_key', 'uncertain-overlap')->first();
                self::assertNotNull($attempt);
                self::assertNotNull($attempt->effect_keys);
                try {
                    DB::transaction(fn () => DB::table('execution_attempts')->where('id', $attempt->id)
                        ->update(['effect_keys' => json_encode([str_repeat('0', 64)], JSON_THROW_ON_ERROR)]));
                    self::fail('Effect evidence changed.');
                } catch (QueryException) {
                    self::addToAssertionCount(1);
                }
                foreach (['sessions.revoke_other', 'sessions.bulk_revoke'] as $nextOperation) {
                    $next = new ApprovalOperationFake;
                    $next->identityValue = $nextOperation;
                    $nextService = $this->service($next);
                    $other = ApprovalResolutionContext::fromVerifiedFacts('requester-2', 'other-account-context', 'other-business',
                        $nextOperation, $account, governingEntity: 'other-business');
                    $overlap = ['account' => $account, 'targets' => [['session' => $first, 'generation' => 1]], 'reason' => 'Changed reason'];
                    if ($nextOperation === 'sessions.bulk_revoke') {
                        $overlap['targets'][] = ['session' => $third, 'generation' => 1];
                    }
                    foreach (['direct', 'submission'] as $path) {
                        try {
                            if ($path === 'direct') {
                                $nextService->executeDirect($other, 'changed-key', $overlap);
                            } else {
                                $nextService->submit(new ApprovalRequestInput(hash('sha256', 'overlap'), $other, $overlap,
                                    CarbonImmutable::now(), CarbonImmutable::now()->addHour(), $other->actorReference), $next, []);
                            }
                            self::fail('An overlapping Session effect escaped uncertainty.');
                        } catch (ApprovalSecureError) {
                            self::assertSame(0, $next->calls);
                        }
                    }
                    self::assertSame('result', $nextService->executeDirect($other, 'disjoint-key',
                        [...$overlap, 'targets' => [['session' => $third, 'generation' => 2]]]));
                }
            } finally {
                DB::rollBack();
            }
        }
    }

    public function test_uncertain_effects_fence_overlapping_registered_operations(): void
    {
        $sharedEffect = hash('sha256', 'same-domain-effect');
        $first = new ApprovalOperationFake;
        $first->identityValue = 'configuration.change';
        $first->effectKeyValues = [$sharedEffect];
        $first->mode = 'uncertain';
        $context = ApprovalResolutionContext::fromVerifiedFacts('manager-1', 'account-a', 'business-a',
            'configuration.change', 'setting-a', governingEntity: 'business-a');
        $service = $this->service($first);

        try {
            $service->executeDirect($context, 'uncertain-configuration', ['revision' => 4]);
            self::fail('Uncertain configuration execution was reported as success.');
        } catch (ApprovalSecureError) {
            self::assertSame(1, $first->calls);
        }

        $attempt = DB::table('execution_attempts')->where('operation', 'configuration.change')
            ->where('request_key', 'uncertain-configuration')->first();
        self::assertNotNull($attempt);
        self::assertSame([$sharedEffect], json_decode((string) $attempt->effect_keys, true, flags: JSON_THROW_ON_ERROR));

        $overlap = new ApprovalOperationFake;
        $overlap->identityValue = 'roles.revise';
        $overlap->effectKeyValues = [$sharedEffect];
        $overlapContext = ApprovalResolutionContext::fromVerifiedFacts('manager-2', 'account-b', 'business-b',
            'roles.revise', 'role-b', governingEntity: 'business-b');
        try {
            $this->service($overlap)->executeDirect($overlapContext, 'different-command', ['version' => 2]);
            self::fail('A cross-operation overlapping effect escaped the uncertainty fence.');
        } catch (ApprovalSecureError) {
            self::assertSame(0, $overlap->calls);
        }

        $disjoint = new ApprovalOperationFake;
        $disjoint->identityValue = 'roles.revise';
        $disjoint->effectKeyValues = [hash('sha256', 'different-domain-effect')];
        $disjointContext = ApprovalResolutionContext::fromVerifiedFacts('manager-2', 'account-b', 'business-b',
            'roles.revise', 'role-c', governingEntity: 'business-b');
        self::assertSame('result', $this->service($disjoint)->executeDirect($disjointContext, 'disjoint-command', ['version' => 2]));
        self::assertSame(1, $disjoint->calls);
    }

    public function test_approval_request_freezes_its_registered_effect_keys(): void
    {
        $operation = new ApprovalOperationFake;
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1',
            'orders.change', 'target-1', ['role-a']);
        $payload = ['record' => 'record-1', 'change' => 'value'];
        $submission = $this->submitWithCurrentPolicies($this->service($operation), new ApprovalRequestInput(
            hash('sha256', 'frozen-effect-keys'), $context, $payload, CarbonImmutable::now(),
            CarbonImmutable::now()->addHour(), 'requester-1'), $operation,
            [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('review', 0, 1)])]);
        $frozen = DB::table('approval_requests')->where('id', $submission->requestId)->value('frozen_contract');
        self::assertIsString($frozen);
        $contract = json_decode($frozen, true, flags: JSON_THROW_ON_ERROR);
        $canonicalPayload = $payload;
        ksort($canonicalPayload);
        self::assertSame($operation->effectKeys($context, $canonicalPayload), $contract['effect_keys']);

        try {
            DB::transaction(fn () => DB::table('approval_requests')->where('id', $submission->requestId)->update([
                'frozen_contract' => json_encode([...$contract, 'effect_keys' => [str_repeat('0', 64)]], JSON_THROW_ON_ERROR),
            ]));
            self::fail('Frozen Approval effect identities were changed.');
        } catch (QueryException) {
            self::addToAssertionCount(1);
        }
    }

    public function test_approval_request_binding_rejects_missing_frozen_effect_keys(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requester = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1',
            'orders.change', 'target-1', ['role-a']);
        $reviewer = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1',
            'orders.change', 'target-1', ['role-a']);
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(
            hash('sha256', 'missing-frozen-effect-keys'), $requester, [], CarbonImmutable::now(),
            CarbonImmutable::now()->addHour(), 'requester-1'), $operation,
            [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('review', 0, 1)])]);
        $stored = DB::table('approval_requests')->where('id', $submission->requestId)->first();
        self::assertNotNull($stored);
        $contract = json_decode((string) $stored->frozen_contract, true, flags: JSON_THROW_ON_ERROR);
        unset($contract['effect_keys']);
        $clone = get_object_vars($stored);
        $clone['id'] = CanonicalIdentifier::generate()->value;
        $clone['request_key'] = hash('sha256', 'malformed-frozen-effect-keys');
        $clone['request_fingerprint'] = hash('sha256', 'malformed-frozen-effect-fingerprint');
        $contract['request_key'] = $clone['request_key'];
        $contract['request_fingerprint'] = $clone['request_fingerprint'];
        $clone['frozen_contract'] = json_encode($contract, JSON_THROW_ON_ERROR);
        $clone['created_at'] = now();
        $clone['updated_at'] = now();
        DB::table('approval_requests')->insert($clone);

        $this->expectException(ApprovalSecureError::class);
        $service->decide($clone['id'], 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewer);
    }

    public function test_approval_request_binding_rejects_frozen_context_drift(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requester = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1',
            'orders.change', 'target-1', ['role-a']);
        $reviewer = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1',
            'orders.change', 'target-1', ['role-a']);
        $policy = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('review', 0, 1)]);
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(
            hash('sha256', 'frozen-context-drift'), $requester, [], CarbonImmutable::now(),
            CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$policy]);
        $stored = DB::table('approval_requests')->where('id', $submission->requestId)->first();
        self::assertNotNull($stored);
        $contract = json_decode((string) $stored->frozen_contract, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('business-1', $contract['governing_entity']);
        self::assertSame(hash('sha256', json_encode([
            'operation' => 'orders.change', 'version' => 1, 'permission' => 'orders.change.permission',
            'actor' => 'requester-1', 'governing_entity' => 'business-1', 'account_context' => 'account-1',
            'business_context' => 'business-1', 'target' => 'target-1', 'roles' => ['role-a'], 'beneficiaries' => [],
            'payload_hash' => $stored->payload_hash, 'effect_keys' => $contract['effect_keys'],
            'policy_signature' => $contract['policy_signature'],
        ], JSON_THROW_ON_ERROR)), $stored->request_fingerprint);
        $clone = get_object_vars($stored);
        $clone['id'] = CanonicalIdentifier::generate()->value;
        $clone['request_key'] = hash('sha256', 'malformed-frozen-context');
        $clone['request_fingerprint'] = hash('sha256', 'malformed-frozen-context-fingerprint');
        $contract['request_key'] = $clone['request_key'];
        $contract['request_fingerprint'] = $clone['request_fingerprint'];
        $contract['target'] = 'different-target';
        $clone['frozen_contract'] = json_encode($contract, JSON_THROW_ON_ERROR);
        $clone['created_at'] = now();
        $clone['updated_at'] = now();
        DB::table('approval_requests')->insert($clone);

        $this->expectException(ApprovalSecureError::class);
        $service->decide($clone['id'], 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewer);
    }

    public function test_effect_identity_survives_postgresql_jsonb_object_key_canonicalization(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1',
            'orders.change', 'target-1', ['role-a']);
        $payload = ['nested' => ['z' => 'last', 'a' => 'first']];
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(
            hash('sha256', 'jsonb-effect-key-order'), $context, $payload, CarbonImmutable::now(),
            CarbonImmutable::now()->addHour(), 'requester-1'), $operation,
            [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('review', 0, 1)])]);

        $storedPayload = DB::table('approval_requests')->where('id', $submission->requestId)->value('frozen_payload');
        self::assertIsString($storedPayload);
        $decodedPayload = json_decode($storedPayload, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($decodedPayload);
        $nestedPayload = $decodedPayload['nested'] ?? null;
        self::assertIsArray($nestedPayload);
        self::assertSame(['a', 'z'], array_keys($nestedPayload));

        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1',
            'orders.change', 'target-1', ['role-a']);
        self::assertSame(ApprovalRequestState::APPROVED,
            $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext));
    }

    public function test_independent_processes_fence_overlapping_session_effects(): void
    {
        $account = CanonicalIdentifier::generate()->value;
        $session = CanonicalIdentifier::generate()->value;
        $payload = ['account' => $account, 'targets' => [['session' => $session, 'generation' => 1]], 'reason' => 'First process'];
        $firstRequestKey = 'session-first-key-'.$account;
        $secondRequestKey = 'session-second-key-'.$account;
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }

        $barrier = $this->concurrencyBarrier();
        try {
            $first = $this->startConcurrencyWorker('direct', CanonicalIdentifier::generate()->value, $barrier, 'session-first', [
                'GF04C_OPERATION' => SessionAdministrationOperation::RevokeSelected->value,
                'GF04C_WORKER_LABEL' => 'session-first', 'GF04C_HOLD_EXECUTION' => '1',
                'GF04C_SESSION_EFFECT' => '1', 'GF04C_SESSION_PAYLOAD' => base64_encode(json_encode($payload, JSON_THROW_ON_ERROR)),
                'GF04C_SESSION_REQUEST_KEY' => $firstRequestKey, 'GF04C_EXECUTION_MODE' => 'uncertain',
            ]);
            $this->waitForBarrier($barrier, 'mutation-ready');

            $second = $this->startConcurrencyWorker('direct', CanonicalIdentifier::generate()->value, $barrier, 'session-second', [
                'GF04C_OPERATION' => SessionAdministrationOperation::RevokeSelected->value,
                'GF04C_WORKER_LABEL' => 'session-second', 'GF04C_SESSION_EFFECT' => '1',
                'GF04C_SESSION_PAYLOAD' => base64_encode(json_encode([
                    ...$payload, 'reason' => 'Second process',
                ], JSON_THROW_ON_ERROR)), 'GF04C_SESSION_REQUEST_KEY' => $secondRequestKey,
            ]);
            $this->waitForPostgresLock($barrier, 'session-second');
            self::assertNotSame(
                trim((string) file_get_contents($barrier.'/pid-session-first')),
                trim((string) file_get_contents($barrier.'/pid-session-second')),
            );
            file_put_contents($barrier.'/release', 'go', LOCK_EX);

            self::assertSame('denied', $this->finishConcurrencyWorker($first, $barrier, 'session-first'));
            $attempt = DB::table('execution_attempts')->where('owner', 'Approval')->where('request_key', $firstRequestKey)->first();
            self::assertNotNull($attempt);
            self::assertSame('uncertain', $attempt->status);
            self::assertSame([hash('sha256', json_encode(['session-revocation', $account, $session, 1], JSON_THROW_ON_ERROR))],
                json_decode((string) $attempt->effect_keys, true, 512, JSON_THROW_ON_ERROR));
            self::assertSame('denied', $this->finishConcurrencyWorker($second, $barrier, 'session-second'));
            self::assertSame(0, DB::table('execution_attempts')->where('owner', 'Approval')->where('request_key', $secondRequestKey)->count());
        } finally {
            if (is_dir($barrier)) {
                $this->removeConcurrencyBarrier($barrier);
            }
        }
    }

    public function test_independent_processes_fence_cross_operation_uncertainty_by_effect_key(): void
    {
        $contextSuffix = bin2hex(random_bytes(8));
        $accountContext = 'account-concurrency-'.$contextSuffix;
        $businessContext = 'business-concurrency-'.$contextSuffix;
        $firstRequestKey = 'generic-first-key-'.bin2hex(random_bytes(8));
        $secondRequestKey = 'generic-second-key-'.bin2hex(random_bytes(8));
        $effectKey = hash('sha256', 'shared-role-configuration-effect:'.$firstRequestKey);
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }
        $requestEventsBefore = DB::table('approval_request_events')->count();

        $barrier = $this->concurrencyBarrier();
        try {
            $first = $this->startConcurrencyWorker('direct', CanonicalIdentifier::generate()->value, $barrier, 'generic-first', [
                'GF04C_OPERATION' => 'configuration.change', 'GF04C_WORKER_LABEL' => 'generic-first',
                'GF04C_EFFECT_KEY' => $effectKey, 'GF04C_HOLD_EXECUTION' => '1', 'GF04C_EXECUTION_MODE' => 'uncertain',
                'GF04C_SESSION_REQUEST_KEY' => $firstRequestKey, 'GF04C_ACCOUNT_CONTEXT' => $accountContext,
                'GF04C_BUSINESS_CONTEXT' => $businessContext,
            ]);
            $this->waitForWorkerBarrier($first, $barrier, 'generic-first', 'gf04c-generic-first', 'mutation-ready');

            $second = $this->startConcurrencyWorker('direct', CanonicalIdentifier::generate()->value, $barrier, 'generic-second', [
                'GF04C_OPERATION' => 'roles.revise', 'GF04C_WORKER_LABEL' => 'generic-second',
                'GF04C_EFFECT_KEY' => $effectKey, 'GF04C_SESSION_REQUEST_KEY' => $secondRequestKey,
                'GF04C_ACCOUNT_CONTEXT' => $accountContext, 'GF04C_BUSINESS_CONTEXT' => $businessContext,
            ]);
            $this->waitForPostgresLock($barrier, 'generic-second');
            self::assertNotSame(
                trim((string) file_get_contents($barrier.'/pid-generic-first')),
                trim((string) file_get_contents($barrier.'/pid-generic-second')),
            );
            file_put_contents($barrier.'/release', 'go', LOCK_EX);

            self::assertSame('denied', $this->finishConcurrencyWorker($first, $barrier, 'generic-first'));
            $attempt = DB::table('execution_attempts')->where('owner', 'Approval')->where('request_key', $firstRequestKey)->first();
            self::assertNotNull($attempt);
            self::assertSame('uncertain', $attempt->status);
            self::assertSame([$effectKey], json_decode((string) $attempt->effect_keys, true, flags: JSON_THROW_ON_ERROR));
            self::assertSame('denied', $this->finishConcurrencyWorker($second, $barrier, 'generic-second'));
            self::assertSame(0, DB::table('execution_attempts')->where('owner', 'Approval')->where('request_key', $secondRequestKey)->count());
            self::assertSame($requestEventsBefore, DB::table('approval_request_events')->count());
        } finally {
            if (is_dir($barrier)) {
                $this->removeConcurrencyBarrier($barrier);
            }
        }
    }

    public function test_session_direct_idempotency_keeps_reason_and_actor_separate_from_effect_identity(): void
    {
        $operation = new ApprovalOperationFake;
        $operation->identityValue = 'sessions.revoke_other';
        $service = $this->service($operation);
        $account = CanonicalIdentifier::generate()->value;
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1',
            $operation->identity(), $account, governingEntity: 'business-1');
        $payload = ['account' => $account, 'targets' => [['session' => CanonicalIdentifier::generate()->value, 'generation' => 1]], 'reason' => 'Exact reason'];
        self::assertSame('result', $service->executeDirect($context, 'exact-key', $payload));
        self::assertSame('result', $service->executeDirect($context, 'exact-key', $payload));
        self::assertSame(1, $operation->calls);
        try {
            $service->executeDirect($context, 'exact-key', [...$payload, 'reason' => 'Changed reason']);
            self::fail('Changed immutable request replayed a prior result.');
        } catch (InvalidArgumentException) {
            self::assertSame(1, $operation->calls);
        }
    }

    public function test_session_approval_submission_requires_frozen_operation_registration(): void
    {
        $operation = new ApprovalOperationFake;
        $operation->identityValue = 'sessions.revoke_other';
        $account = CanonicalIdentifier::generate()->value;
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1',
            $operation->identity(), $account, governingEntity: 'business-1');
        $payload = ['account' => $account, 'targets' => [[
            'session' => CanonicalIdentifier::generate()->value, 'generation' => 1,
        ]], 'reason' => 'Suspected compromise'];
        $input = new ApprovalRequestInput(hash('sha256', 'registered-session-operation'), $context, $payload,
            CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1');

        try {
            $this->service()->submit($input, $operation, []);
            self::fail('An unregistered session operation was accepted.');
        } catch (ApprovalSecureError) {
            self::assertSame(0, DB::table('approval_requests')->where('operation', $operation->identity())->count());
        }

        $service = $this->service($operation);
        $operation->conditionParameterDefinitions = SessionAdministrationOperation::RevokeSelected->conditionParameters();
        try {
            $service->submit($input, $operation, []);
            self::fail('Changed session condition registration was accepted.');
        } catch (ApprovalSecureError) {
            self::assertSame(0, DB::table('approval_requests')->where('operation', $operation->identity())->count());
        }

        $qualified = new ApprovalOperationFake;
        $qualified->identityValue = 'sessions.revoke_other';
        $qualified->conditionParameterDefinitions = SessionAdministrationOperation::RevokeSelected->conditionParameters();
        $qualifiedService = $this->service($qualified);
        $qualified->conditionParameterDefinitions = SessionAdministrationOperation::RevokeSelected->conditionParameters();
        self::assertNull($qualifiedService->submit($input, $qualified, [])->requestId);
    }

    public function test_common_approval_submission_requires_frozen_registration_for_every_operation(): void
    {
        $operation = new ApprovalOperationFake;
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1',
            'orders.change', 'target-1');
        $input = new ApprovalRequestInput(hash('sha256', 'registered-common-operation'), $context, [],
            CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1');

        try {
            $this->unregisteredService()->submit($input, $operation, []);
            self::fail('An unregistered non-Session operation was accepted.');
        } catch (ApprovalSecureError) {
            self::assertSame(0, DB::table('approval_requests')->where('operation', 'orders.change')->count());
        }

        $service = $this->service($operation);
        $operation->conditionParameterDefinitions = [
            'risk' => new ApprovalConditionParameter(ApprovalConditionType::INTEGER,
                [ApprovalConditionOperator::EQUALS]),
        ];
        try {
            $service->submit($input, $operation, []);
            self::fail('A runtime operation changed its frozen registered parameters.');
        } catch (ApprovalSecureError) {
            self::assertSame(0, DB::table('approval_requests')->where('operation', 'orders.change')->count());
        }
    }

    public function test_unresolved_intent_blocks_execution_of_a_preexisting_equivalent_approved_request(): void
    {
        $operation = new ApprovalOperationFake;
        $service = $this->service($operation);
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1',
            'orders.change', 'target-1', governingEntity: 'business-1');
        $reviewer = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1',
            'orders.change', 'target-1', governingEntity: 'business-1');
        $secondContext = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1',
            'orders.change', 'target-1', ['role-b'], governingEntity: 'business-1');
        $policy = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('one', 0, 1)]);
        $payload = ['amount' => 17];
        $validFrom = CarbonImmutable::now();
        $validUntil = $validFrom->addHour();
        $first = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(
            hash('sha256', 'unresolved-equivalent-first'), $context, $payload, $validFrom, $validUntil, 'requester-1'), $operation, [$policy]);
        $second = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(
            hash('sha256', 'unresolved-equivalent-second'), $secondContext, $payload, $validFrom, $validUntil, 'requester-1'), $operation, [$policy]);
        self::assertTrue($first->requestCreated);
        self::assertTrue($second->requestCreated);
        self::assertIsString($first->requestId);
        self::assertIsString($second->requestId);
        $firstId = $first->requestId;
        $secondId = $second->requestId;
        self::assertNotSame($firstId, $secondId);

        $service->decide($firstId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewer);
        $service->decide($secondId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewer);
        $operation->mode = 'uncertain';
        try {
            $service->execute($firstId, $operation, $reviewer);
            self::fail('Uncertain equivalent request execution was reported as success.');
        } catch (ApprovalSecureError) {
            self::assertSame('uncertain', DB::table('approval_requests')->where('id', $firstId)->value('execution_control'));
        }

        $operation->mode = 'success';
        try {
            $service->execute($secondId, $operation, $reviewer);
            self::fail('A pre-existing equivalent Approved request bypassed unresolved intent.');
        } catch (ApprovalSecureError) {
            self::assertSame('ready', DB::table('approval_requests')->where('id', $secondId)->value('execution_control'));
        }

        self::assertSame(1, $operation->calls);
        self::assertSame(0, DB::table('execution_attempts')->where('owner', 'Approval')
            ->where('request_key', DB::table('approval_requests')->where('id', $secondId)->value('request_key'))->count());
    }

    public function test_independent_submission_waits_for_intent_fence_then_observes_uncertain_execution(): void
    {
        $operationIdentity = 'orders.intent.concurrent.'.str_replace('-', '', CanonicalIdentifier::generate()->value);
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-concurrency', 'business-concurrency',
            $operationIdentity, 'target-concurrency', ['role-a']);
        $reviewer = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-concurrency', 'business-concurrency',
            $operationIdentity, 'target-concurrency', ['role-a']);
        $payload = ['race' => 'gf04c-intent-second'];
        $operation = new ApprovalOperationFake;
        $operation->identityValue = $operationIdentity;
        $service = $this->service($operation);
        $policy = new ApprovalPolicy(CanonicalIdentifier::generate()->value, 'business-concurrency', 'account-concurrency',
            'business-concurrency', ApprovalPolicySource::BUSINESS, null, $operationIdentity, [], [], [$this->stage('one', 0, 1)],
            1, ApprovalPolicyState::ACTIVE, 'fixture-admin');
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(
            hash('sha256', random_bytes(16)), $context, $payload, CarbonImmutable::now()->subMinute(),
            CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$policy]);
        self::assertIsString($submission->requestId);
        $requestId = $submission->requestId;
        $service->decide($requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewer);
        $operation->mode = 'uncertain';
        try {
            $service->execute($requestId, $operation, $reviewer);
            self::fail('Uncertain execution was reported as success.');
        } catch (ApprovalSecureError) {
            self::assertSame('uncertain', DB::table('approval_requests')->where('id', $requestId)->value('execution_control'));
        }

        // Publish the unresolved intent, then hold its applicability fence while an
        // independent process attempts the exact same request context and payload.
        DB::commit();
        DB::beginTransaction();
        ApprovalPolicyStore::lockApplicability('account-concurrency', 'business-concurrency', $operationIdentity);
        $barrier = $this->concurrencyBarrier();
        $worker = $this->startConcurrencyWorker('submit', $requestId, $barrier, 'intent-second', [
            'GF04C_OPERATION' => $operationIdentity,
        ]);
        $this->waitForPostgresLock($barrier, 'submit');
        DB::commit();
        DB::beginTransaction();

        self::assertSame('denied', $this->finishConcurrencyWorker($worker, $barrier, 'intent-second'));
        self::assertSame('uncertain', DB::table('approval_requests')->where('id', $requestId)->value('execution_control'));
        self::assertSame(1, DB::table('approval_requests')->where('operation', $operationIdentity)
            ->where('requester_reference', 'requester-1')->where('target_reference', 'target-concurrency')->count());
        self::assertSame(1, $operation->calls);
        $this->removeConcurrencyBarrier($barrier);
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

        $withdrawn = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'withdrawn'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $service->withdraw($withdrawn->requestId, $operation, $context);
        $this->assertSame('withdrawn', DB::table('approval_requests')->where('id', $withdrawn->requestId)->value('state'));

        DB::rollBack();
        DB::beginTransaction();

        $expiredUntil = CarbonImmutable::now()->addHour();
        $expired = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'expired'), $context, [], CarbonImmutable::now(), $expiredUntil, 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        CarbonImmutable::setTestNow($expiredUntil->addSecond());
        try {
            $service->expire($expired->requestId, $operation, $context, CarbonImmutable::parse((string) DB::table('approval_requests')->where('id', $expired->requestId)->value('valid_until')));
        } finally {
            CarbonImmutable::setTestNow();
        }
        $this->assertSame('expired', DB::table('approval_requests')->where('id', $expired->requestId)->value('state'));

        DB::rollBack();
        DB::beginTransaction();

        $invalidated = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'invalidated'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $service->invalidate($invalidated->requestId, $operation, $context);
        $this->assertSame('invalidated', DB::table('approval_requests')->where('id', $invalidated->requestId)->value('state'));
    }

    public function test_store_preserves_policy_identity_history_and_archived_finality(): void
    {
        $initialPolicyCount = DB::table('approval_policies')->count();
        $policy = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('one', 0, 1)]);
        $store = new ApprovalPolicyStore;
        $store->create($policy, 'admin-1', 'create');
        $this->assertCount($initialPolicyCount + 1, $store->all());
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
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'rejected'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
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
        $initialRequestCount = DB::table('approval_requests')->count();
        $operation = new ApprovalOperationFake;
        $service = $this->service($operation);
        $operation->currentProtectedOwner = true;
        $context = ApprovalResolutionContext::fromVerifiedFacts('owner-1', 'account-1', 'business-1', 'orders.change', 'target-1', protectedOwner: true);
        $input = new ApprovalRequestInput(hash('sha256', 'owner'), $context, ['amount' => 1], CarbonImmutable::now(), CarbonImmutable::now()->addMinute(), 'owner-1');
        $submission = $this->submitWithCurrentPolicies($service, $input, $operation, [$this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('one', 0, 1)])]);
        $this->assertFalse($submission->requestCreated);
        $this->assertTrue($submission->directOwner);
        $this->assertSame($initialRequestCount, DB::table('approval_requests')->count());
        $this->assertSame('result', $service->executeDirect($context, 'owner-exec', $input->payload));
        $this->assertSame($input->payload, $operation->executedPayload);
        $this->assertSame('result', $service->executeDirect($context, 'owner-exec', $input->payload));
        $this->assertSame(1, $operation->calls);
        $this->assertSame(1, DB::table('mandatory_audit')->whereJsonContains('facts', ['protected_owner_direct_authority' => true])->count());
    }

    public function test_current_writer_must_confirm_protected_authority_and_exact_facts_even_without_a_policy(): void
    {
        $operation = new ApprovalOperationFake;
        $operation->conditionParameterDefinitions = ['risk' => new ApprovalConditionParameter(ApprovalConditionType::INTEGER,
            [ApprovalConditionOperator::EQUALS])];
        $service = $this->service($operation);
        foreach ([true, false] as $protected) {
            $context = ApprovalResolutionContext::fromVerifiedFacts('writer', 'account-1', 'business-1', 'orders.change',
                'target-1', facts: ['risk' => 2], protectedOwner: $protected, governingEntity: 'business-1');
            $input = new ApprovalRequestInput(hash('sha256', 'stale-writer'), $context, [], CarbonImmutable::now(),
                CarbonImmutable::now()->addMinute(), 'writer');
            foreach ([[! $protected, ['risk' => 2]], [$protected, []], [$protected, ['risk' => 3]]] as [$owner, $facts]) {
                $operation->currentProtectedOwner = $owner;
                $operation->currentFacts = $facts;
                foreach ([fn () => $service->submit($input, $operation, []),
                    fn () => $service->executeDirect($context, $input->requestKey, [])] as $write) {
                    try {
                        $write();
                        self::fail('Stale authority or condition evidence was accepted.');
                    } catch (ApprovalSecureError) {
                        self::assertSame(0, $operation->calls);
                    }
                }
            }
            self::assertDatabaseMissing('execution_attempts', ['request_key' => $input->requestKey]);
            self::assertDatabaseMissing('approval_requests', ['request_key' => $input->requestKey]);
        }
    }

    public function test_ordinary_direct_execution_observes_current_policy_without_an_approval_floor(): void
    {
        $operation = new ApprovalOperationFake;
        $service = $this->service($operation);
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', governingEntity: 'business-1');
        $payload = ['amount' => 1];

        self::assertSame('result', $service->executeDirect($context, 'ordinary-direct', $payload));

        $operation->currentRequesterRoles = ['current-role'];
        $policy = $this->policy(ApprovalPolicySource::ROLE, 'current-role', [$this->stage('one', 0, 1)]);
        (new ApprovalPolicyStore)->create($policy, 'manager-1', 'Require human approval');
        try {
            $service->executeDirect($context, 'ordinary-after-policy-change', $payload);
            self::fail('A currently configured approval requirement was bypassed.');
        } catch (ApprovalSecureError) {
            self::assertSame(1, $operation->calls);
        }

        self::assertFalse(DB::table('execution_attempts')->where('request_key', 'ordinary-after-policy-change')->exists());
    }

    public function test_direct_execution_validates_current_requester_and_replays_equivalent_commands(): void
    {
        $operation = new ApprovalOperationFake;
        $service = $this->service($operation);
        $operation->currentRequesterRoles = ['current-role'];
        $operation->requiredValidationRoles = ['current-role'];
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1',
            'orders.change', 'target-1', ['stale-role'], governingEntity: 'business-1');

        self::assertSame('result', $service->executeDirect($context, 'exact-command', [
            'amount' => 1, 'details' => ['first' => true, 'second' => false],
        ]));
        self::assertSame('result', $service->executeDirect($context, 'exact-command', [
            'details' => ['second' => false, 'first' => true], 'amount' => 1,
        ]));
        self::assertSame(1, $operation->calls);

        $operation->currentRequesterRoles = ['revoked-role'];
        $this->expectException(ApprovalSecureError::class);
        $service->executeDirect($context, 'exact-command', [
            'amount' => 1, 'details' => ['first' => true, 'second' => false],
        ]);
    }

    public function test_registered_approval_operation_requires_canonical_operation_catalogue(): void
    {
        $operation = new ApprovalOperationFake;
        $operation->identityValue = 'orders.change';
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'main', 'main',
            'orders.change', 'target-1', governingEntity: 'main');
        $registry = new ApprovalOperationRegistry(app(OperationRegistry::class));
        $registry->register($operation);
        $this->expectException(ApprovalSecureError::class);
        (new ApprovalService(new ApprovalPolicyResolver, new ExecutionTransaction(new EventRegistry),
            new AttemptReconciler, $registry))->executeDirect($context, 'canonical-binding', []);
    }

    public function test_protected_owner_cannot_replay_an_attempt_with_a_different_target_or_payload(): void
    {
        $operation = new ApprovalOperationFake;
        $service = $this->service($operation);
        $operation->currentProtectedOwner = true;
        $context = ApprovalResolutionContext::fromVerifiedFacts('owner-1', 'account-1', 'business-1', 'orders.change', 'target-1', protectedOwner: true);
        $otherTarget = ApprovalResolutionContext::fromVerifiedFacts('owner-1', 'account-1', 'business-1', 'orders.change', 'target-2', protectedOwner: true);
        $service->executeDirect($context, 'owner-replay', ['amount' => 1]);

        foreach ([[$otherTarget, ['amount' => 1]], [$context, ['amount' => 2]]] as [$attemptContext, $payload]) {
            try {
                $service->executeDirect($attemptContext, 'owner-replay', $payload);
                self::fail('A committed attempt was replayed for a different command.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Attempt conflict or uncertain outcome.', $exception->getMessage());
            }
        }

        self::assertSame(1, $operation->calls);
    }

    public function test_direct_execution_rejects_unregistered_operation_even_for_protected_owner(): void
    {
        $context = ApprovalResolutionContext::fromVerifiedFacts('owner-1', 'account-1', 'business-1',
            'orders.change', 'target-1', protectedOwner: true);

        $this->expectException(ApprovalSecureError::class);
        $this->unregisteredService()->executeDirect($context, 'unregistered', []);
    }

    public function test_request_freezes_candidates_enforces_quorum_rejection_and_no_self_review(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a'], beneficiaryReferences: ['beneficiary-1']);
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'request'), $context, ['x' => 'frozen'], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 2)])]);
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
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'complete'), $requestContext, ['x' => 1], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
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
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'loss'), $requestContext, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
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
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'uncertain'), $requestContext, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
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
        $request = fn () => DB::table('approval_requests')->where('id', $submission->requestId);
        $original = $request()->value('execution_attempt_id');
        self::assertIsString($original);
        $other = (new AttemptReconciler)->fence('Approval', 'orders.change', 'business-1', hash('sha256', 'another-key'),
            $request()->value('payload_hash'), hash('sha256', 'approval-request:'.$submission->requestId));
        self::assertNotSame($original, $other);
        $request()->update(['execution_attempt_id' => $other]);
        try {
            $service->reconcile($submission->requestId, $operation, $reviewContext, true);
            self::fail('Substituted execution attempt was reconciled.');
        } catch (ApprovalSecureError) {
            self::assertSame('uncertain', $request()->value('execution_control'));
            self::assertSame(2, DB::table('execution_attempts')->whereIn('id', [$original, $other])->where('status', 'uncertain')->count());
            self::assertDatabaseMissing('approval_execution_evidence', ['request_id' => $submission->requestId, 'attempt_id' => $other]);
        }
        $request()->update(['execution_attempt_id' => $original]);
        (new AttemptReconciler)->proveNoncommit($other, static fn (): bool => false, hash('sha256', 'approval-request:'.$submission->requestId));
        $service->reconcile($submission->requestId, $operation, $reviewContext, true);
        $operation->mode = 'success';
        $this->assertSame('result', $service->execute($submission->requestId, $operation, $reviewContext, true));
        $this->assertSame('completed', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
    }

    public function test_an_uncertain_controlled_retry_stays_fenced_and_cannot_retry_again(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $id = $this->submitWithCurrentPolicies($service,
            new ApprovalRequestInput(hash('sha256', 'second-unknown'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'),
            $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])])->requestId;
        self::assertNotNull($id);
        $review = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $service->decide($id, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $review);
        $operation->mode = 'uncertain';
        foreach ([false, true] as $retry) {
            try {
                $service->execute($id, $operation, $review, $retry);
                self::fail('Unknown outcome reported success.');
            } catch (ApprovalSecureError) {
                $attempt = DB::table('approval_requests')->where('id', $id)->value('execution_attempt_id');
                self::assertDatabaseHas('execution_attempts', ['id' => $attempt, 'status' => 'uncertain', 'retry_count' => (int) $retry]);
            }
            $operation->evidence = ExecutionEvidence::noSuccess(CarbonImmutable::now(), 'atomic-noncommit');
            self::assertSame('no_success', $service->reconcile($id, $operation, $review, true)->outcome);
        }
        self::assertSame(4, DB::table('approval_execution_evidence')->where('request_id', $id)->count());
        $operation->mode = 'success';
        $this->expectException(ApprovalSecureError::class);
        $service->execute($id, $operation, $review, true);
    }

    public function test_nonretry_reconciliation_does_not_authorize_a_controlled_retry(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requestContext = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $submission = $this->submitWithCurrentPolicies($service,
            new ApprovalRequestInput(hash('sha256', 'nonretry-reconcile'), $requestContext, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'),
            $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext);
        $operation->mode = 'uncertain';
        try {
            $service->execute($submission->requestId, $operation, $reviewContext);
            $this->fail('Uncertain execution was claimed.');
        } catch (ApprovalSecureError) {
            $this->assertSame('uncertain', DB::table('approval_requests')->where('id', $submission->requestId)->value('execution_control'));
        }
        $operation->evidence = ExecutionEvidence::noSuccess(CarbonImmutable::now(), 'verified-noncommit');
        $evidence = $service->reconcile($submission->requestId, $operation, $reviewContext, false);
        $this->assertSame('no_success', $evidence->outcome);
        $this->assertSame('reconciled', DB::table('approval_requests')->where('id', $submission->requestId)->value('execution_control'));
        $this->expectException(ApprovalSecureError::class);
        $service->execute($submission->requestId, $operation, $reviewContext, true);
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
        $submission = $this->submitWithCurrentPolicies($this->service(), new ApprovalRequestInput(hash('sha256', 'qualified-stages'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), new ApprovalOperationFake, [$policyB, $policyA]);
        $this->assertSame(2, DB::table('approval_request_stages')->where('request_id', $submission->requestId)->count());
    }

    public function test_approved_stage_modes_and_reviewer_constraints_are_enforced_without_double_counting(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requester = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $reviewer = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);

        $oneOfTwo = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [new ApprovalStage('one-of-two', 0, 1, [['kind' => 'role', 'reference' => 'role-a']], 'one_of_two')]);
        $oneOfTwoSubmission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'one-of-two'), $requester, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$oneOfTwo]);
        $this->assertSame(ApprovalRequestState::APPROVED, $service->decide($oneOfTwoSubmission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewer));

        DB::rollBack();
        DB::beginTransaction();

        $allEligible = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [new ApprovalStage('all', 0, 2, [['kind' => 'role', 'reference' => 'role-a']], 'all_eligible')]);
        $allSubmission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'all-eligible'), $requester, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$allEligible]);
        $this->assertSame(ApprovalRequestState::PENDING, $service->decide($allSubmission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewer));
        $reviewerTwo = ApprovalResolutionContext::fromVerifiedFacts('reviewer-2', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $this->assertSame(ApprovalRequestState::APPROVED, $service->decide($allSubmission->requestId, 'reviewer-2', ApprovalDecision::APPROVE, $operation, $reviewerTwo));

        DB::rollBack();
        DB::beginTransaction();

        $same = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [
            new ApprovalStage('first', 0, 1, [['kind' => 'role', 'reference' => 'role-a']], 'sequential', 'same_across_stages'),
            new ApprovalStage('second', 1, 1, [['kind' => 'role', 'reference' => 'role-a']], 'sequential', 'same_across_stages'),
        ]);
        $sameSubmission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'same-reviewer'), $requester, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$same]);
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
        $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'early'), $context, [], CarbonImmutable::now()->addMinute(), CarbonImmutable::now()->addMinutes(2), 'requester-1'), $operation, [$policy]);
    }

    public function test_expiry_is_reconciled_at_the_validity_boundary_and_wrong_context_is_not_accepted(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $policy = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)]);
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'boundary'), $context, [], CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addMinute(), 'requester-1'), $operation, [$policy]);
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
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'execution-expiry'), $requestContext, [], CarbonImmutable::now(), $until, 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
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
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'boundary-race'), $requestContext, [], CarbonImmutable::now(), $until, 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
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
        $uncertain = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'reconcile-uncertain'), $requestContext, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$policy]);
        $service->decide($uncertain->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext);
        $operation->mode = 'uncertain';
        try {
            $service->execute($uncertain->requestId, $operation, $reviewContext);
        } catch (ApprovalSecureError) {
        }
        $operation->evidence = ExecutionEvidence::uncertain(CarbonImmutable::now(), 'still-uncertain');
        $this->assertSame('uncertain', $service->reconcile($uncertain->requestId, $operation, $reviewContext)->outcome);
        $this->assertSame('uncertain', DB::table('approval_requests')->where('id', $uncertain->requestId)->value('execution_control'));

        $failed = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'reconcile-failed'), $requestContext, ['case' => 'failed'], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$policy]);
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
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'terminal-order'), $requestContext, [], CarbonImmutable::now()->subHour(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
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

    public function test_equal_effective_time_terminal_events_open_incident_without_fabricating_order(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requestContext = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'terminal-tie'), $requestContext, [],
            CarbonImmutable::now()->subHour(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation,
            [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext);
        $operation->mode = 'uncertain';
        try {
            $service->execute($submission->requestId, $operation, $reviewContext);
        } catch (ApprovalSecureError) {
        }

        $tie = CarbonImmutable::now();
        CarbonImmutable::setTestNow($tie);
        try {
            $service->withdraw($submission->requestId, $operation, $requestContext);
            $service->invalidate($submission->requestId, $operation, $requestContext, 'same_time_authority_loss');
        } finally {
            CarbonImmutable::setTestNow();
        }
        $operation->evidence = ExecutionEvidence::noSuccess($tie->addSecond(), 'reconciled-no-success');
        $service->reconcile($submission->requestId, $operation, $reviewContext);

        self::assertSame('approved', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
        self::assertSame('integrity_incident', DB::table('approval_requests')->where('id', $submission->requestId)->value('execution_control'));
        self::assertSame('ambiguous_terminal_order', DB::table('approval_integrity_incidents')->where('request_id', $submission->requestId)->value('kind'));
        self::assertSame(2, DB::table('approval_request_terminal_events')->where('request_id', $submission->requestId)->count());
    }

    public function test_success_evidence_after_a_terminal_event_opens_an_integrity_incident(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requestContext = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'terminal-success'), $requestContext, [], CarbonImmutable::now()->subHour(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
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
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'unauthorized-reconciliation'), $requestContext, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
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
        $operation = new ApprovalOperationFake;
        $requestContext = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.fence', 'target-1', ['role-a']);
        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.fence', 'target-1', ['role-a']);
        $operation->identityValue = 'orders.fence';
        $service = $this->service($operation);
        $policy = new ApprovalPolicy(CanonicalIdentifier::generate()->value, 'business-1', 'account-1', 'business-1',
            ApprovalPolicySource::ROLE, 'role-a', 'orders.fence', [], [], [$this->stage('one', 0, 1)], 1,
            ApprovalPolicyState::ACTIVE, 'fixture-admin');
        foreach ((new ApprovalPolicyStore)->all() as $existing) {
            if ($existing->operation === 'orders.fence') {
                $policy = $existing;
                break;
            }
        }
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'postgres-fence-'.bin2hex(random_bytes(8))), $requestContext, ['nonce' => bin2hex(random_bytes(8))], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$policy]);
        $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext);
        self::assertSame(1, DB::transactionLevel());
        DB::commit();
        DB::beginTransaction();
        config(['database.connections.gf04c_second' => config('database.connections.pgsql')]);
        $second = DB::connection('gf04c_second');
        $second->beginTransaction();
        $second->statement("SET LOCAL lock_timeout TO '2s'");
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

    public function test_independent_postgresql_processes_serialize_execution_and_withdrawal_in_both_orders(): void
    {
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-concurrency', 'business-concurrency', 'orders.concurrent', 'target-concurrency', ['role-a']);
        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-concurrency', 'business-concurrency', 'orders.concurrent', 'target-concurrency', ['role-a']);

        foreach (['withdraw' => 'withdrawn', 'invalidate' => 'invalidated', 'expire' => 'expired', 'policy' => 'invalidated'] as $action => $terminalState) {
            self::assertSame(1, DB::transactionLevel());
            $first = $this->createApprovedConcurrencyRequest('race-execute-first-'.$action, $context, $reviewContext);
            DB::commit();
            DB::beginTransaction();
            $barrier = $this->concurrencyBarrier();
            $execute = $this->startConcurrencyWorker('execute', $first, $barrier, 'execute-first', ['GF04C_HOLD_EXECUTION' => '1']);
            $this->waitForBarrier($barrier, 'mutation-ready');
            $withdraw = $this->startConcurrencyWorker($action, $first, $barrier, 'withdraw-behind-execute');
            $this->waitForPostgresLock($barrier, $action);
            self::assertNotSame(file_get_contents($barrier.'/pid-execute'), file_get_contents($barrier.'/pid-'.$action));
            file_put_contents($barrier.'/release', 'go', LOCK_EX);
            self::assertSame('executed', $this->finishConcurrencyWorker($execute, $barrier, 'execute-first'));
            self::assertSame($action === 'policy' ? 'policy_changed' : 'denied', $this->finishConcurrencyWorker($withdraw, $barrier, 'withdraw-behind-execute'));
            self::assertSame('completed', DB::table('approval_requests')->where('id', $first)->value('state'));
            self::assertSame(1, DB::table('approval_request_events')->where('request_id', $first)->where('event', 'concurrency_effect')->count());
            self::assertSame(1, DB::table('business_legal_identities')->where('legal_name', 'GF-04C concurrency '.$first)->count());
            $firstKey = DB::table('approval_requests')->where('id', $first)->value('request_key');
            $firstAttempt = DB::table('execution_attempts')->where('owner', 'Approval')->where('request_key', $firstKey)->first();
            self::assertSame('committed', $firstAttempt->status);
            self::assertSame(1, DB::table('mandatory_audit')->where('attempt_id', $firstAttempt->id)->count());
            $this->removeConcurrencyBarrier($barrier);

            $second = $this->createApprovedConcurrencyRequest('race-terminal-first-'.$action, $context, $reviewContext);
            DB::commit();
            DB::beginTransaction();
            $barrier = $this->concurrencyBarrier();
            $withdraw = $this->startConcurrencyWorker($action, $second, $barrier, 'withdraw-first', ['GF04C_HOLD_LIFECYCLE' => '1']);
            $this->waitForBarrier($barrier, 'lifecycle-locked');
            $execute = $this->startConcurrencyWorker('execute', $second, $barrier, 'execute-behind-withdraw');
            $this->waitForPostgresLock($barrier, 'execute');
            file_put_contents($barrier.'/release', 'go', LOCK_EX);
            self::assertSame($action === 'policy' ? 'policy_changed' : $terminalState, $this->finishConcurrencyWorker($withdraw, $barrier, 'withdraw-first'));
            self::assertSame('denied', $this->finishConcurrencyWorker($execute, $barrier, 'execute-behind-withdraw'));
            self::assertSame($terminalState, DB::table('approval_requests')->where('id', $second)->value('state'));
            self::assertSame(0, DB::table('approval_request_events')->where('request_id', $second)->where('event', 'concurrency_effect')->count());
            self::assertSame(0, DB::table('business_legal_identities')->where('legal_name', 'GF-04C concurrency '.$second)->count());
            $secondKey = DB::table('approval_requests')->where('id', $second)->value('request_key');
            self::assertSame(0, DB::table('execution_attempts')->where('owner', 'Approval')->where('request_key', $secondKey)->count());
            $this->removeConcurrencyBarrier($barrier);
        }
    }

    public function test_independent_mutation_rollback_and_uncertainty_preserve_fencing_and_terminal_evidence(): void
    {
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-concurrency', 'business-concurrency', 'orders.concurrent', 'target-concurrency', ['role-a']);
        $reviewer = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-concurrency', 'business-concurrency', 'orders.concurrent', 'target-concurrency', ['role-a']);
        foreach (['rollback', 'uncertain'] as $mode) {
            self::assertSame(1, DB::transactionLevel());
            $request = $this->createApprovedConcurrencyRequest('rollback-fence-'.$mode, $context, $reviewer);
            DB::commit();
            DB::beginTransaction();
            $barrier = $this->concurrencyBarrier();
            $execute = $this->startConcurrencyWorker('execute', $request, $barrier, 'rollback-execute', ['GF04C_HOLD_EXECUTION' => '1', 'GF04C_EXECUTION_MODE' => $mode]);
            $this->waitForBarrier($barrier, 'mutation-ready');
            $withdraw = $this->startConcurrencyWorker('withdraw', $request, $barrier, 'rollback-withdraw');
            $this->waitForPostgresLock($barrier, 'withdraw');
            file_put_contents($barrier.'/release', 'go', LOCK_EX);
            self::assertSame($mode === 'rollback' ? 'rolled_back' : 'denied', $this->finishConcurrencyWorker($execute, $barrier, 'rollback-execute'));
            self::assertSame('withdrawn', $this->finishConcurrencyWorker($withdraw, $barrier, 'rollback-withdraw'));
            self::assertSame(0, DB::table('business_legal_identities')->where('legal_name', 'GF-04C concurrency '.$request)->count());
            self::assertSame(0, DB::table('approval_request_events')->where('request_id', $request)->where('event', 'concurrency_effect')->count());
            $row = DB::table('approval_requests')->where('id', $request)->first();
            self::assertSame($mode === 'rollback' ? 'withdrawn' : 'approved', $row->state);
            self::assertSame(1, DB::table('approval_request_terminal_events')->where('request_id', $request)->where('candidate_state', 'withdrawn')->count());
            $attempts = DB::table('execution_attempts')->where('owner', 'Approval')->where('request_key', $row->request_key);
            self::assertSame($mode === 'rollback' ? 0 : 1, $attempts->count());
            if ($mode === 'uncertain') {
                self::assertSame('uncertain', $row->execution_control);
                self::assertSame('uncertain', $attempts->value('status'));
                self::assertSame(0, DB::table('mandatory_audit')->where('attempt_id', $row->execution_attempt_id)->count());
                $operation = new ApprovalOperationFake;
                $operation->identityValue = 'orders.concurrent';
                try {
                    $this->service($operation)->execute($request, $operation, $reviewer);
                    self::fail('Uncertain mutation was retried.');
                } catch (ApprovalSecureError) {
                    self::assertSame(0, $operation->calls);
                }
                $operation->evidence = ExecutionEvidence::noSuccess(CarbonImmutable::now(), 'independent-rollback-proof');
                $this->service($operation)->reconcile($request, $operation, $reviewer);
                self::assertSame('withdrawn', DB::table('approval_requests')->where('id', $request)->value('state'));
                DB::commit();
                DB::beginTransaction();
            }
            $this->removeConcurrencyBarrier($barrier);
        }
    }

    public function test_independent_reviewers_serialize_final_quorum_and_rejection_in_both_orders(): void
    {
        foreach (['approve' => 'approved', 'reject' => 'rejected'] as $firstAction => $expected) {
            $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-concurrency', 'business-concurrency', 'orders.review.concurrent', 'target-concurrency', ['role-a']);
            $reviewer = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-concurrency', 'business-concurrency', 'orders.review.concurrent', 'target-concurrency', ['role-a']);
            $operation = new ApprovalOperationFake;
            $operation->identityValue = 'orders.review.concurrent';
            $policy = null;
            foreach ((new ApprovalPolicyStore)->all() as $existing) {
                if ($existing->operation === 'orders.review.concurrent') {
                    $policy = $existing;
                    break;
                }
            }
            $policy ??= new ApprovalPolicy(CanonicalIdentifier::generate()->value, 'business-concurrency', 'account-concurrency', 'business-concurrency',
                ApprovalPolicySource::ROLE, 'role-a', 'orders.review.concurrent', [], [], [$this->stage('two', 0, 2)], 1,
                ApprovalPolicyState::ACTIVE, 'fixture-admin');
            $submission = $this->submitWithCurrentPolicies($this->service($operation), new ApprovalRequestInput(hash('sha256', random_bytes(16)), $context, ['nonce' => bin2hex(random_bytes(8))], CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$policy]);
            $this->service($operation)->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewer);
            DB::commit();
            DB::beginTransaction();
            $barrier = $this->concurrencyBarrier();
            $secondAction = $firstAction === 'approve' ? 'reject' : 'approve';
            $extra = ['GF04C_OPERATION' => 'orders.review.concurrent', 'GF04C_REVIEWER' => 'reviewer-2'];
            $first = $this->startConcurrencyWorker($firstAction, $submission->requestId, $barrier, 'review-first', [...$extra, 'GF04C_HOLD_REVIEW' => '1']);
            $this->waitForBarrier($barrier, 'review-locked');
            $second = $this->startConcurrencyWorker($secondAction, $submission->requestId, $barrier, 'review-second', $extra);
            $this->waitForPostgresLock($barrier, $secondAction);
            self::assertNotSame(file_get_contents($barrier.'/pid-'.$firstAction), file_get_contents($barrier.'/pid-'.$secondAction));
            file_put_contents($barrier.'/release', 'go', LOCK_EX);
            self::assertSame($expected, $this->finishConcurrencyWorker($first, $barrier, 'review-first'));
            self::assertSame('denied', $this->finishConcurrencyWorker($second, $barrier, 'review-second'));
            self::assertSame($expected, DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
            self::assertSame(2, DB::table('approval_request_decisions')->where('request_id', $submission->requestId)->count());
            self::assertSame(1, DB::table('approval_request_decisions')->where('request_id', $submission->requestId)->where('reviewer_reference', 'reviewer-2')->count());
            self::assertSame(2, DB::table('approval_request_events')->where('request_id', $submission->requestId)->where('event', 'decision_recorded')->count());
            self::assertSame(0, DB::table('execution_attempts')->where('request_key', DB::table('approval_requests')->where('id', $submission->requestId)->value('request_key'))->count());
            $this->removeConcurrencyBarrier($barrier);
        }
    }

    public function test_independent_submission_and_review_serialize_with_current_policy_changes_in_both_orders(): void
    {
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-concurrency', 'business-concurrency', 'orders.concurrent', 'target-concurrency', ['role-a']);
        $reviewer = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-concurrency', 'business-concurrency', 'orders.concurrent', 'target-concurrency', ['role-a']);
        foreach (['submit', 'approve'] as $action) {
            foreach ([true, false] as $operationFirst) {
                $request = $this->createApprovedConcurrencyRequest('policy-race-'.$action, $context, $reviewer, false);
                $initialCount = DB::table('approval_requests')->count();
                DB::commit();
                DB::beginTransaction();
                $barrier = $this->concurrencyBarrier();
                $firstAction = $operationFirst ? $action : 'policy';
                $secondAction = $operationFirst ? 'policy' : $action;
                $hold = $operationFirst ? ($action === 'submit' ? 'GF04C_HOLD_SUBMISSION' : 'GF04C_HOLD_REVIEW') : 'GF04C_HOLD_LIFECYCLE';
                $first = $this->startConcurrencyWorker($firstAction, $request, $barrier, 'policy-first', [$hold => '1']);
                $this->waitForBarrier($barrier, $operationFirst ? ($action === 'submit' ? 'submission-locked' : 'review-locked') : 'lifecycle-locked');
                $second = $this->startConcurrencyWorker($secondAction, $request, $barrier, 'policy-second');
                $this->waitForPostgresLock($barrier, $secondAction);
                self::assertNotSame(file_get_contents($barrier.'/pid-'.$firstAction), file_get_contents($barrier.'/pid-'.$secondAction));
                file_put_contents($barrier.'/release', 'go', LOCK_EX);
                self::assertSame($operationFirst ? ($action === 'submit' ? 'submitted' : 'approved') : 'policy_changed', $this->finishConcurrencyWorker($first, $barrier, 'policy-first'));
                self::assertSame($operationFirst ? 'policy_changed' : 'denied', $this->finishConcurrencyWorker($second, $barrier, 'policy-second'));
                self::assertSame('invalidated', DB::table('approval_requests')->where('id', $request)->value('state'));
                self::assertSame($action === 'approve' && $operationFirst ? 1 : 0, DB::table('approval_request_decisions')->where('request_id', $request)->count());
                self::assertSame($initialCount + ($action === 'submit' && $operationFirst ? 1 : 0), DB::table('approval_requests')->count());
                if ($action === 'submit' && $operationFirst) {
                    $submitted = file_get_contents($barrier.'/submission-id');
                    self::assertSame('invalidated', DB::table('approval_requests')->where('id', $submitted)->value('state'));
                    self::assertSame(1, DB::table('approval_request_events')->where('request_id', $submitted)->where('event', 'submitted')->count());
                }
                self::assertSame(0, DB::table('execution_attempts')->where('request_key', DB::table('approval_requests')->where('id', $request)->value('request_key'))->count());
                $this->removeConcurrencyBarrier($barrier);
            }
        }
    }

    public function test_unrelated_policy_writer_does_not_lock_an_executing_request(): void
    {
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-concurrency', 'business-concurrency', 'orders.concurrent', 'target-concurrency', ['role-a']);
        $reviewer = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-concurrency', 'business-concurrency', 'orders.concurrent', 'target-concurrency', ['role-a']);
        $request = $this->createApprovedConcurrencyRequest('unrelated-policy-contention', $context, $reviewer);
        $unrelated = new ApprovalPolicy(CanonicalIdentifier::generate()->value, 'business-concurrency', 'account-concurrency', 'business-concurrency',
            ApprovalPolicySource::ROLE, 'role-a', 'orders.unrelated.'.bin2hex(random_bytes(8)), [], [], [$this->stage('one', 0, 1)], 1,
            ApprovalPolicyState::ACTIVE, 'fixture-admin');
        (new ApprovalPolicyStore)->create($unrelated, 'fixture-admin', 'Unrelated policy contention fixture');
        DB::commit();
        DB::beginTransaction();
        $barrier = $this->concurrencyBarrier();
        $execute = $this->startConcurrencyWorker('execute', $request, $barrier, 'unrelated-execute', ['GF04C_HOLD_EXECUTION' => '1']);
        $this->waitForBarrier($barrier, 'mutation-ready');
        $policy = $this->startConcurrencyWorker('policy', $request, $barrier, 'unrelated-policy', ['GF04C_POLICY_ID' => $unrelated->id]);
        self::assertSame('policy_changed', $this->finishConcurrencyWorker($policy, $barrier, 'unrelated-policy'));
        self::assertSame('inactive', DB::table('approval_policies')->where('id', $unrelated->id)->value('state'));
        self::assertSame('approved', DB::table('approval_requests')->where('id', $request)->value('state'));
        self::assertSame(0, DB::table('approval_request_terminal_events')->where('request_id', $request)->count());
        file_put_contents($barrier.'/release', 'go', LOCK_EX);
        self::assertSame('executed', $this->finishConcurrencyWorker($execute, $barrier, 'unrelated-execute'));
        self::assertSame('completed', DB::table('approval_requests')->where('id', $request)->value('state'));
        $this->removeConcurrencyBarrier($barrier);
    }

    public function test_unknown_authority_loss_time_blocks_classification_without_fabricated_order(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requester = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $reviewer = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $base = CarbonImmutable::now();
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'observed-invalidation-order'), $requester, [], $base->subMinute(), $base->addHour(), 'requester-1'), $operation,
            [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewer);
        $operation->mode = 'uncertain';
        try {
            $service->execute($submission->requestId, $operation, $reviewer);
        } catch (ApprovalSecureError) {
        }
        $operation->currentRequesterRoles = [];
        $operation->evidence = ExecutionEvidence::definitiveFailure($base->addSecond(), 'earlier-authoritative-failure');
        CarbonImmutable::setTestNow($base->addMinute());
        try {
            $service->reconcile($submission->requestId, $operation, $reviewer);
            self::assertSame('approved', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
            self::assertSame('integrity_incident', DB::table('approval_requests')->where('id', $submission->requestId)->value('execution_control'));
            self::assertSame(0, DB::table('approval_request_terminal_events')->where('request_id', $submission->requestId)->where('candidate_state', 'invalidated')->count());
            self::assertSame(1, DB::table('approval_request_terminal_events')->where('request_id', $submission->requestId)->where('candidate_state', 'execution_failed')->count());
            self::assertSame('unverified_invalidation_order', DB::table('approval_integrity_incidents')->where('request_id', $submission->requestId)->value('kind'));
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    private function createApprovedConcurrencyRequest(string $key, ApprovalResolutionContext $requestContext, ApprovalResolutionContext $reviewContext, bool $approve = true): string
    {
        $operation = new ApprovalOperationFake;
        $operation->identityValue = 'orders.concurrent';
        $policy = new ApprovalPolicy(CanonicalIdentifier::generate()->value, 'business-concurrency', 'account-concurrency', 'business-concurrency',
            ApprovalPolicySource::ROLE, 'role-a', 'orders.concurrent', [], [], [$this->stage('one', 0, 1)], 1,
            ApprovalPolicyState::ACTIVE, 'fixture-admin');
        foreach ((new ApprovalPolicyStore)->all() as $existing) {
            if ($existing->operation === 'orders.concurrent' && $existing->state !== ApprovalPolicyState::ARCHIVED) {
                if ($existing->state === ApprovalPolicyState::INACTIVE) {
                    (new ApprovalPolicyStore)->transition($existing->id, ApprovalPolicyState::ACTIVE, 'fixture-admin', 'Next independent race scenario');
                }
                $policy = (new ApprovalPolicyStore)->get($existing->id);
                break;
            }
        }
        $submission = $this->submitWithCurrentPolicies($this->service($operation), new ApprovalRequestInput(hash('sha256', $key.bin2hex(random_bytes(8))), $requestContext, ['scenario' => $key, 'nonce' => bin2hex(random_bytes(8))],
            CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addHour(), 'requester-1'),
            $operation, [$policy]);
        if ($approve) {
            $this->service($operation)->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext);
        }

        return $submission->requestId;
    }

    private function concurrencyBarrier(): string
    {
        $path = sys_get_temp_dir().'/gf04c-'.bin2hex(random_bytes(8));
        if (! mkdir($path, 0700)) {
            throw new RuntimeException('Concurrency barrier could not be created.');
        }

        $this->concurrencyDirectories[] = $path;

        return $path;
    }

    /** @param array<string,string> $extra */
    private function startConcurrencyWorker(string $action, string $requestId, string $barrier, string $name, array $extra = []): array
    {
        $config = config('database.connections.pgsql');
        $environment = array_merge(getenv() ?: [], [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_HOST' => (string) $config['host'],
            'DB_PORT' => (string) $config['port'], 'DB_DATABASE' => (string) $config['database'],
            'DB_USERNAME' => (string) $config['username'], 'DB_PASSWORD' => (string) $config['password'],
            'CBMS_TEST_DB_MODE' => 'fixture', 'GF04C_ACTION' => $action, 'GF04C_REQUEST_ID' => $requestId,
            'GF04C_BARRIER_DIR' => $barrier, 'GF04C_APP_NAME' => 'gf04c-'.$name, 'GF04C_OPERATION' => 'orders.concurrent',
        ], $extra);
        $pipes = [];
        $process = proc_open([PHP_BINARY, __DIR__.'/../Support/approval-concurrency-worker.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2), $environment);
        if (! is_resource($process)) {
            throw new RuntimeException('PostgreSQL concurrency worker failed to start.');
        }
        $this->concurrencyProcesses[] = $process;
        fclose($pipes[0]);

        return [$process, $pipes];
    }

    private function waitForBarrier(string $barrier, string $name): void
    {
        $deadline = microtime(true) + 15;
        while (! is_file($barrier.'/'.$name)) {
            if (microtime(true) >= $deadline) {
                throw new RuntimeException("PostgreSQL concurrency barrier {$name} timed out.");
            }
            usleep(10_000);
        }
    }

    /** @param array{0:resource,1:array{0:resource,1:resource,2:resource}} $worker */
    private function waitForWorkerBarrier(array $worker, string $barrier, string $workerLabel, string $applicationName, string $name): void
    {
        $deadline = microtime(true) + 15;
        $resultPath = $barrier.'/result-'.$applicationName;
        while (! is_file($barrier.'/'.$name)) {
            $status = proc_get_status($worker[0]);
            if (is_file($resultPath) || ! $status['running']) {
                $result = is_file($resultPath) ? trim((string) file_get_contents($resultPath)) : 'no result recorded';
                $stdout = stream_get_contents($worker[1][1]);
                $stderr = stream_get_contents($worker[1][2]);
                fclose($worker[1][1]);
                fclose($worker[1][2]);
                proc_close($worker[0]);

                throw new RuntimeException('PostgreSQL concurrency worker '.$workerLabel.' completed before barrier '.$name
                    .' (result: '.$result.'; exit: '.($status['exitcode'] ?? 'unknown').'; output: '
                    .trim((string) $stderr.' '.(string) $stdout).').');
            }
            if (microtime(true) >= $deadline) {
                $pidPath = $barrier.'/pid-'.$workerLabel;
                $pid = is_file($pidPath) ? (int) file_get_contents($pidPath) : 0;
                $activity = $pid > 0 ? DB::selectOne(
                    'SELECT application_name, state, wait_event_type, wait_event FROM pg_stat_activity WHERE pid = ?', [$pid]) : null;
                $blockers = $pid > 0 ? DB::select(
                    'SELECT pid, application_name, state, wait_event_type, wait_event FROM pg_stat_activity WHERE pid = ANY(pg_blocking_pids(?))', [$pid]) : [];

                throw new RuntimeException('PostgreSQL concurrency barrier '.$name.' timed out for '.$workerLabel
                    .' (activity: '.json_encode($activity, JSON_THROW_ON_ERROR).'; blockers: '
                    .json_encode($blockers, JSON_THROW_ON_ERROR).').');
            }
            usleep(10_000);
        }
    }

    private function waitForPostgresLock(string $barrier, string $action): void
    {
        $this->waitForBarrier($barrier, 'attempting-'.$action);
        $this->waitForBarrier($barrier, 'pid-'.$action);
        $pid = (int) file_get_contents($barrier.'/pid-'.$action);
        $deadline = microtime(true) + 15;
        do {
            $waiting = DB::selectOne('SELECT EXISTS (SELECT 1 FROM pg_locks WHERE pid = ? AND NOT granted) AS waiting', [$pid]);
            if ($waiting !== null && in_array($waiting->waiting, [true, 't', 1, '1'], true)) {
                return;
            }
            usleep(10_000);
        } while (microtime(true) < $deadline);
        throw new RuntimeException('Independent PostgreSQL worker never entered a database lock wait.');
    }

    private function finishConcurrencyWorker(array $worker, string $barrier, string $name): string
    {
        [$process, $pipes] = $worker;
        $deadline = microtime(true) + 15;
        do {
            $status = proc_get_status($process);
            if (! $status['running']) {
                break;
            }
            usleep(10_000);
        } while (microtime(true) < $deadline);
        if (($status['running'] ?? false) === true) {
            proc_terminate($process);
            throw new RuntimeException('PostgreSQL concurrency worker did not finish.');
        }
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        if (($status['exitcode'] ?? 1) !== 0) {
            throw new RuntimeException('PostgreSQL concurrency worker failed: '.trim((string) $stderr.' '.(string) $stdout));
        }
        $resultPath = $barrier.'/result-gf04c-'.$name;
        $result = is_file($resultPath) ? trim((string) file_get_contents($resultPath)) : '';
        if (! in_array($result, ['executed', 'withdrawn', 'invalidated', 'expired', 'policy_changed', 'rolled_back', 'approved', 'pending', 'rejected', 'submitted', 'denied'], true)) {
            $files = array_map(static fn (string $path): string => basename($path), glob($barrier.'/*') ?: []);
            throw new RuntimeException('PostgreSQL concurrency worker returned no recognized result for '.$name.': '.$result
                .' (barrier files: '.implode(',', $files).'; output: '.trim((string) $stderr.' '.(string) $stdout).')');
        }

        return $result;
    }

    private function removeConcurrencyBarrier(string $barrier): void
    {
        foreach (glob($barrier.'/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($barrier);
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
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'policy-revision'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, $store->all());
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
        $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'equivalent-one'), $context, ['same' => true], $from, $until, 'requester-1'), $operation, [$policy]);
        $this->expectException(ApprovalSecureError::class);
        $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'equivalent-two'), $context, ['same' => true], $from, $until, 'requester-1'), $operation, [$policy]);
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
        $this->submitWithCurrentPolicies($this->service(), new ApprovalRequestInput(hash('sha256', 'stale-policy'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), new ApprovalOperationFake, [$policy]);
    }

    public function test_unpersisted_caller_policy_cannot_authorize_approval_or_no_approval(): void
    {
        $initialRequestCount = DB::table('approval_requests')->count();
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $required = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)]);
        $explicitNoApproval = $this->policy(ApprovalPolicySource::USER, 'requester-1', []);

        foreach ([$required, $explicitNoApproval] as $unpersistedPolicy) {
            try {
                $service->submit(new ApprovalRequestInput(hash('sha256', 'unpersisted-'.$unpersistedPolicy->id), $context, [],
                    CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$unpersistedPolicy]);
                self::fail('Caller-provided policy was accepted without matching current database policy evidence.');
            } catch (ApprovalSecureError) {
                self::assertSame($initialRequestCount, DB::table('approval_requests')->count());
            }
        }
    }

    public function test_review_revalidates_a_newly_applicable_higher_precedence_policy(): void
    {
        $store = new ApprovalPolicyStore;
        $business = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('one', 0, 1)]);
        $store->create($business, 'admin-1', 'create');
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requester = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'higher-policy'), $requester, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, $store->all());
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
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'double-count'), $requester, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$policy]);
        $this->assertSame(ApprovalRequestState::PENDING, $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewer));
        DB::table('approval_request_candidates')->where('request_id', $submission->requestId)->where('reviewer_reference', 'reviewer-2')->update(['status' => 'excluded', 'exclusion_reason' => 'lost']);
        $operation->binding->ineligible = ['reviewer-2'];
        $this->assertSame(ApprovalRequestState::INVALIDATED, $service->decide($submission->requestId, 'reviewer-2', ApprovalDecision::APPROVE, $operation,
            ApprovalResolutionContext::fromVerifiedFacts('reviewer-2', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a'])));
    }

    public function test_current_requester_policy_evidence_is_required_and_frozen_roles_are_not_fallback(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requestContext = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $policy = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)]);
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'current-requester-role-loss'), $requestContext, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$policy]);
        $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext);
        $operation->currentRequesterRoles = [];
        try {
            $service->execute($submission->requestId, $operation, $reviewContext);
            $this->fail('Frozen requester roles replaced authoritative current role evidence.');
        } catch (ApprovalSecureError) {
            self::assertSame('invalidated', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
            self::assertSame(0, $operation->calls);
        }

        $operation->currentRequesterRoles = ['role-a'];
        $missing = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'missing-requester-context'), $requestContext, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$policy]);
        $service->decide($missing->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext);
        $operation->currentRequesterEvidenceAvailable = false;
        try {
            $service->execute($missing->requestId, $operation, $reviewContext);
            $this->fail('Execution accepted unavailable current requester-policy evidence.');
        } catch (ApprovalSecureError) {
            self::assertSame('invalidated', DB::table('approval_requests')->where('id', $missing->requestId)->value('state'));
            self::assertSame(0, $operation->calls);
        }
    }

    public function test_review_invalidates_when_current_requester_roles_change_under_business_policy(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requestContext = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $businessPolicy = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('one', 0, 1)]);
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(
            hash('sha256', 'business-policy-role-change'), $requestContext, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'),
            $operation, [$businessPolicy]);

        $operation->currentRequesterRoles = ['role-b'];
        self::assertSame(ApprovalRequestState::INVALIDATED,
            $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext));
        self::assertSame(0, $operation->calls);
    }

    public function test_review_invalidates_when_current_requester_becomes_protected_owner(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requestContext = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $businessPolicy = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('one', 0, 1)]);
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(
            hash('sha256', 'business-policy-owner-change'), $requestContext, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'),
            $operation, [$businessPolicy]);

        $operation->currentProtectedOwner = true;
        self::assertSame(ApprovalRequestState::INVALIDATED,
            $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext));
        self::assertSame(0, $operation->calls);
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
        $this->submitWithCurrentPolicies($this->service(), new ApprovalRequestInput(hash('sha256', 'distinct-infeasible'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$policy]);
    }

    public function test_lifecycle_requires_operation_specific_trusted_authorization_after_binding(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requester = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'lifecycle-authorization'), $requester, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $operation->deniedLifecycleActions = ['withdrawal'];

        $this->expectException(ApprovalSecureError::class);
        $service->withdraw($submission->requestId, $operation, $requester);
    }

    public function test_lifecycle_rejects_actor_substitution_wrong_context_and_unbound_operation(): void
    {
        $service = $this->service();
        $requester = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $reviewer = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $operation = new ApprovalOperationFake;
        $operation->authorizedLifecycleActorsByAction = ['withdrawal' => ['requester-1']];
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'lifecycle-actor-substitution'), $requester, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'),
            $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        foreach ([$reviewer,
            ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'different-account', 'business-1', 'orders.change', 'target-1', ['role-a']),
            ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'different-business', 'orders.change', 'target-1', ['role-a']),
            ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'different-target', ['role-a']),
        ] as $wrongContext) {
            try {
                $service->withdraw($submission->requestId, $operation, $wrongContext);
                $this->fail('A substituted actor or mismatched request context was authorized.');
            } catch (ApprovalSecureError) {
                self::assertSame('pending', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
                self::assertSame(0, DB::table('approval_request_terminal_events')->where('request_id', $submission->requestId)->count());
            }
        }
        $wrongOperation = new ApprovalOperationFake;
        $wrongOperation->identityValue = 'orders.other';
        try {
            $service->withdraw($submission->requestId, $wrongOperation, $requester);
            $this->fail('A different operation identity was bound to the request.');
        } catch (ApprovalSecureError) {
            self::assertSame('pending', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
        }
        $service->withdraw($submission->requestId, $operation, $requester);
        self::assertSame('withdrawn', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
    }

    public function test_every_lifecycle_path_rejects_substituted_or_stale_authority_without_evidence_changes(): void
    {
        $service = $this->service();
        $requester = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $reviewer = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $operation = new ApprovalOperationFake;
        $until = CarbonImmutable::now()->addHour();
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'all-lifecycle-denials'), $requester, [], CarbonImmutable::now(), $until, 'requester-1'), $operation,
            [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewer);
        $operation->mode = 'uncertain';
        try {
            $service->execute($submission->requestId, $operation, $reviewer);
        } catch (ApprovalSecureError) {
        }
        $actions = ['withdrawal', 'expiry', 'invalidation', 'reconciliation'];
        foreach ($actions as $action) {
            $operation->authorizedLifecycleActorsByAction[$action] = ['requester-1'];
        }
        $contexts = [
            $reviewer,
            ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'wrong-account', 'business-1', 'orders.change', 'target-1', ['role-a']),
            ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'wrong-business', 'orders.change', 'target-1', ['role-a']),
            ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.other', 'target-1', ['role-a']),
            ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'wrong-target', ['role-a']),
        ];
        CarbonImmutable::setTestNow($until->addSecond());
        try {
            foreach ($actions as $action) {
                foreach ([...$contexts, $requester] as $context) {
                    $operation->deniedLifecycleActions = $context === $requester ? [$action] : [];
                    $before = DB::table('approval_requests')->where('id', $submission->requestId)->first();
                    $events = DB::table('approval_request_events')->where('request_id', $submission->requestId)->get()->all();
                    $evidence = DB::table('approval_execution_evidence')->where('request_id', $submission->requestId)->get()->all();
                    try {
                        match ($action) {
                            'withdrawal' => $service->withdraw($submission->requestId, $operation, $context),
                            'expiry' => $service->expire($submission->requestId, $operation, $context),
                            'invalidation' => $service->invalidate($submission->requestId, $operation, $context),
                            'reconciliation' => $service->reconcile($submission->requestId, $operation, $context),
                        };
                        self::fail('Substituted or stale lifecycle authority was accepted.');
                    } catch (ApprovalSecureError $error) {
                        self::assertSame('The approval operation is unavailable.', $error->getMessage());
                        self::assertEquals($before, DB::table('approval_requests')->where('id', $submission->requestId)->first());
                        self::assertEquals($events, DB::table('approval_request_events')->where('request_id', $submission->requestId)->get()->all());
                        self::assertEquals($evidence, DB::table('approval_execution_evidence')->where('request_id', $submission->requestId)->get()->all());
                        self::assertSame(0, DB::table('approval_request_terminal_events')->where('request_id', $submission->requestId)->count());
                    }
                }
            }
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_every_beneficiary_self_reviewer_duplicate_and_new_member_are_excluded_from_frozen_quorum(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $operation->binding->candidateReferences = ['requester-1', 'beneficiary-1', 'beneficiary-2', 'reviewer-1', 'reviewer-2'];
        $operation->binding->eligibleReferences = [...$operation->binding->candidateReferences, 'new-reviewer'];
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a'], beneficiaryReferences: ['beneficiary-1', 'beneficiary-2']);
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'segregation-complete'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation,
            [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('two', 0, 2)])]);
        self::assertSame(['reviewer-1', 'reviewer-2'], DB::table('approval_request_candidates')->where('request_id', $submission->requestId)->orderBy('reviewer_reference')->pluck('reviewer_reference')->all());
        $operation->binding->candidateReferences[] = 'new-reviewer';
        foreach (['requester-1', 'beneficiary-1', 'beneficiary-2', 'new-reviewer'] as $actor) {
            try {
                $service->decide($submission->requestId, $actor, ApprovalDecision::APPROVE, $operation,
                    ApprovalResolutionContext::fromVerifiedFacts($actor, 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a'], beneficiaryReferences: ['beneficiary-1', 'beneficiary-2']));
                self::fail('An excluded or newly added reviewer voted.');
            } catch (ApprovalSecureError) {
                self::assertSame(0, DB::table('approval_request_decisions')->where('request_id', $submission->requestId)->count());
            }
        }
        $reviewer = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a'], beneficiaryReferences: ['beneficiary-1', 'beneficiary-2']);
        self::assertSame(ApprovalRequestState::PENDING, $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewer));
        try {
            $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewer);
            self::fail('Duplicate reviewer decision was counted.');
        } catch (ApprovalSecureError) {
            self::assertSame(1, DB::table('approval_request_decisions')->where('request_id', $submission->requestId)->count());
        }
        self::assertSame(ApprovalRequestState::APPROVED, $service->decide($submission->requestId, 'reviewer-2', ApprovalDecision::APPROVE, $operation,
            ApprovalResolutionContext::fromVerifiedFacts('reviewer-2', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a'], beneficiaryReferences: ['beneficiary-1', 'beneficiary-2'])));
        self::assertSame(2, DB::table('approval_request_decisions')->where('request_id', $submission->requestId)->count());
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
            $this->submitWithCurrentPolicies($this->service(), new ApprovalRequestInput(hash('sha256', 'same-count-mismatch'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$sameWithDifferentCounts]);
            $this->fail('Infeasible same-across-stages quorum was accepted.');
        } catch (InvalidArgumentException $error) {
            self::assertSame('Approval stage quorum is not feasible.', $error->getMessage());
        }

        DB::rollBack();
        DB::beginTransaction();

        $mixed = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [
            new ApprovalStage('first', 0, 1, [['kind' => 'role', 'reference' => 'role-a']], 'sequential', 'same_across_stages'),
            new ApprovalStage('second', 1, 1, [['kind' => 'role', 'reference' => 'role-a']], 'sequential', 'same_across_stages'),
            new ApprovalStage('distinct', 2, 1, [['kind' => 'role', 'reference' => 'role-a']], 'sequential', 'distinct_across_request'),
        ]);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Approval reviewer quorum is not feasible.');
        $this->submitWithCurrentPolicies($this->service(), new ApprovalRequestInput(hash('sha256', 'mixed-infeasible'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$mixed]);
    }

    public function test_equal_multi_reviewer_same_stage_quorums_and_asymmetric_distinct_rules_are_consistent(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $operation->binding->candidateReferences = ['reviewer-1', 'reviewer-2'];
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $reviewerOne = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $reviewerTwo = ApprovalResolutionContext::fromVerifiedFacts('reviewer-2', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        DB::rollBack();
        DB::beginTransaction();

        $same = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [
            new ApprovalStage('first', 0, 2, [['kind' => 'role', 'reference' => 'role-a']], 'multiple', 'same_across_stages'),
            new ApprovalStage('second', 1, 2, [['kind' => 'role', 'reference' => 'role-a']], 'multiple', 'same_across_stages'),
        ]);
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'same-reviewer-multiple'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$same]);
        $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewerOne);
        $service->decide($submission->requestId, 'reviewer-2', ApprovalDecision::APPROVE, $operation, $reviewerTwo);
        $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewerOne);
        self::assertSame(ApprovalRequestState::APPROVED, $service->decide($submission->requestId, 'reviewer-2', ApprovalDecision::APPROVE, $operation, $reviewerTwo));

        DB::rollBack();
        DB::beginTransaction();

        $asymmetric = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [
            new ApprovalStage('ordinary', 0, 1, [['kind' => 'role', 'reference' => 'role-a']]),
            new ApprovalStage('strict', 1, 1, [['kind' => 'role', 'reference' => 'role-a']], 'sequential', 'distinct_across_request'),
        ]);
        $second = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'distinct-symmetric-enforcement'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$asymmetric]);
        $service->decide($second->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewerOne);
        $this->expectException(ApprovalSecureError::class);
        $service->decide($second->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewerOne);
    }

    public function test_mixed_same_and_distinct_constraints_accept_only_disjoint_feasible_pools(): void
    {
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $operation = new ApprovalOperationFake;
        $operation->binding->candidateReferencesByStage = ['shared' => ['reviewer-1'], 'separate' => ['reviewer-1', 'reviewer-2']];
        $feasible = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [
            new ApprovalStage('shared', 0, 1, [['kind' => 'role', 'reference' => 'role-a']], 'sequential', 'same_across_stages'),
            new ApprovalStage('shared-again', 1, 1, [['kind' => 'role', 'reference' => 'role-a']], 'sequential', 'same_across_stages'),
            new ApprovalStage('separate', 2, 1, [['kind' => 'role', 'reference' => 'role-a']], 'sequential', 'distinct_across_request'),
        ]);
        $submission = $this->submitWithCurrentPolicies($this->service(), new ApprovalRequestInput(hash('sha256', 'mixed-feasible'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$feasible]);
        self::assertTrue($submission->requestCreated);

        DB::rollBack();
        DB::beginTransaction();

        $operation->binding->candidateReferencesByStage['separate'] = ['reviewer-1'];
        $impossible = $this->policy(ApprovalPolicySource::ROLE, 'role-a', [
            new ApprovalStage('shared', 0, 1, [['kind' => 'role', 'reference' => 'role-a']], 'sequential', 'same_across_stages'),
            new ApprovalStage('shared-again', 1, 1, [['kind' => 'role', 'reference' => 'role-a']], 'sequential', 'same_across_stages'),
            new ApprovalStage('separate', 2, 1, [['kind' => 'role', 'reference' => 'role-a']], 'sequential', 'distinct_across_request'),
        ]);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Approval reviewer quorum is not feasible.');
        $this->submitWithCurrentPolicies($this->service(), new ApprovalRequestInput(hash('sha256', 'mixed-impossible-after-change'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation, [$impossible]);
    }

    public function test_expiry_rejects_out_of_window_and_terminal_reentry(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $from = CarbonImmutable::now();
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'expiry-guards'), $context, [], $from, $from->addHour(), 'requester-1'), $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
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

    public function test_delayed_expiry_uses_the_authoritative_deadline_and_rejects_early_processing(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $from = CarbonImmutable::now();
        $until = $from->addMinute();
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'delayed-expiry'), $context, [], $from, $until, 'requester-1'),
            $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);

        try {
            $service->expire($submission->requestId, $operation, $context, $until->addDay());
            $this->fail('A future timestamp fabricated an expiry before the validity deadline.');
        } catch (ApprovalSecureError) {
            self::assertSame('pending', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
        }

        CarbonImmutable::setTestNow($until->addHours(2));
        try {
            $service->expire($submission->requestId, $operation, $context, CarbonImmutable::now());
            self::assertSame('expired', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
            self::assertEquals($until->getTimestamp(), CarbonImmutable::parse((string) DB::table('approval_request_events')
                ->where('request_id', $submission->requestId)->where('event', 'expired')->value('effective_at'))->getTimestamp());
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_reconciliation_records_all_terminal_causes_and_selects_effective_order(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $requestContext = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $reviewContext = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $start = CarbonImmutable::now();
        $deadline = $start->addMinute();
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'independent-terminal-causes'), $requestContext, [], $start, $deadline, 'requester-1'),
            $operation, [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewContext);
        $operation->mode = 'uncertain';
        try {
            $service->execute($submission->requestId, $operation, $reviewContext);
        } catch (ApprovalSecureError) {
        }

        CarbonImmutable::setTestNow($deadline->addMinute());
        try {
            $service->withdraw($submission->requestId, $operation, $requestContext);
            $service->expire($submission->requestId, $operation, $requestContext, CarbonImmutable::now());
            $operation->evidence = ExecutionEvidence::definitiveFailure(CarbonImmutable::now()->addSecond(), 'failure-after-deadline');
            $service->reconcile($submission->requestId, $operation, $reviewContext);
        } finally {
            CarbonImmutable::setTestNow();
        }

        $events = DB::table('approval_request_terminal_events')->where('request_id', $submission->requestId)->orderBy('effective_at')->get();
        self::assertSame(['expired', 'withdrawn', 'execution_failed'], $events->pluck('candidate_state')->sortBy(fn (string $state): int => match ($state) {
            'expired' => 0, 'withdrawn' => 1, default => 2,
        })->values()->all());
        self::assertSame('expired', DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
    }

    public function test_terminal_causes_choose_authoritative_effective_order_for_every_terminal_kind(): void
    {
        foreach ([
            ['withdrawn', 5, 10, 40],
            ['invalidated', 10, 5, 40],
            ['expired', 40, 50, 60],
            ['execution_failed', 10, 20, 5],
        ] as [$expected, $withdrawAt, $invalidateAt, $failureAt]) {
            DB::rollBack();
            DB::beginTransaction();
            $base = CarbonImmutable::now();
            $requester = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
            $reviewer = ApprovalResolutionContext::fromVerifiedFacts('reviewer-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
            $service = $this->service();
            $operation = new ApprovalOperationFake;
            $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'terminal-matrix-'.$expected), $requester, [], $base->subMinute(), $base->addSeconds(30), 'requester-1'), $operation,
                [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
            $service->decide($submission->requestId, 'reviewer-1', ApprovalDecision::APPROVE, $operation, $reviewer);
            $operation->mode = 'uncertain';
            try {
                $service->execute($submission->requestId, $operation, $reviewer);
            } catch (ApprovalSecureError) {
            }
            try {
                CarbonImmutable::setTestNow($base->addSeconds(70));
                $service->expire($submission->requestId, $operation, $requester);
                CarbonImmutable::setTestNow($base->addSeconds($invalidateAt));
                $service->invalidate($submission->requestId, $operation, $requester);
                CarbonImmutable::setTestNow($base->addSeconds($withdrawAt));
                $service->withdraw($submission->requestId, $operation, $requester);
                CarbonImmutable::setTestNow($base->addSeconds(80));
                $operation->evidence = ExecutionEvidence::definitiveFailure($base->addSeconds($failureAt), 'ordered-failure-proof');
                $service->reconcile($submission->requestId, $operation, $reviewer);
                self::assertSame($expected, DB::table('approval_requests')->where('id', $submission->requestId)->value('state'));
                self::assertSame(4, DB::table('approval_request_terminal_events')->where('request_id', $submission->requestId)->count());
                self::assertSame(1, $operation->calls);
            } finally {
                CarbonImmutable::setTestNow();
            }
        }
    }

    public function test_canonical_schema_rejects_missing_or_invented_stage_identity_and_modes(): void
    {
        $service = $this->service();
        $operation = new ApprovalOperationFake;
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1', ['role-a']);
        $submission = $this->submitWithCurrentPolicies($service, new ApprovalRequestInput(hash('sha256', 'canonical-schema'), $context, [], CarbonImmutable::now(), CarbonImmutable::now()->addHour(), 'requester-1'), $operation,
            [$this->policy(ApprovalPolicySource::ROLE, 'role-a', [$this->stage('one', 0, 1)])]);
        $stage = (array) DB::table('approval_request_stages')->where('request_id', $submission->requestId)->first();
        foreach (['policy_id', 'policy_version', 'qualified_key', 'mode', 'reviewer_constraint'] as $field) {
            try {
                DB::transaction(function () use ($stage, $field): void {
                    DB::table('approval_request_stages')->insert([...$stage, 'id' => CanonicalIdentifier::generate()->value, $field => null]);
                });
                self::fail('Canonical stage accepted missing '.$field);
            } catch (QueryException $error) {
                self::assertSame('23502', $error->getCode());
            }
        }
        foreach (['mode' => 'unknown', 'reviewer_constraint' => 'unknown', 'qualified_key' => 'unqualified', 'ordinal' => -1, 'required_count' => 0, 'stage_key' => ''] as $field => $value) {
            try {
                DB::transaction(function () use ($stage, $field, $value): void {
                    DB::table('approval_request_stages')->insert([...$stage, 'id' => CanonicalIdentifier::generate()->value, $field => $value]);
                });
                self::fail('Canonical stage accepted unsupported '.$field);
            } catch (QueryException $error) {
                self::assertSame('23514', $error->getCode());
            }
        }
        foreach (['{}', '{"condition_joiner":"invalid"}'] as $configuration) {
            try {
                DB::transaction(function () use ($stage, $configuration): void {
                    DB::table('approval_policies')->where('id', $stage['policy_id'])->update(['configuration' => $configuration]);
                });
                self::fail('Missing or invalid canonical condition configuration was accepted.');
            } catch (QueryException $error) {
                self::assertSame('23514', $error->getCode());
            }
        }
        $request = (array) DB::table('approval_requests')->where('id', $submission->requestId)->first();
        foreach (['request_fingerprint', 'current_stage_key'] as $field) {
            try {
                DB::transaction(function () use ($request, $field): void {
                    DB::table('approval_requests')->insert([...$request, 'id' => CanonicalIdentifier::generate()->value, 'request_key' => hash('sha256', random_bytes(16)), $field => null]);
                });
                self::fail('Canonical request accepted missing '.$field);
            } catch (QueryException $error) {
                self::assertSame('23502', $error->getCode());
            }
        }
        try {
            DB::transaction(function () use ($stage, $submission): void {
                DB::table('approval_request_candidates')->insert([
                    'id' => CanonicalIdentifier::generate()->value, 'request_id' => $submission->requestId,
                    'stage_id' => $stage['id'], 'reviewer_reference' => 'unresolved-role', 'reviewer_kind' => 'role', 'status' => 'frozen',
                ]);
            });
            self::fail('Canonical candidate accepted an unresolved Role instead of an individual.');
        } catch (QueryException $error) {
            self::assertSame('23514', $error->getCode());
        }
        self::assertSame(1, DB::table('approval_request_stages')->where('request_id', $submission->requestId)->count());
    }

    public function test_missing_canonical_revision_is_denied_without_reconstructing_history(): void
    {
        $store = new ApprovalPolicyStore;
        $policy = $this->policy(ApprovalPolicySource::BUSINESS, null, [$this->stage('one', 0, 1)]);
        $store->create($policy, 'fixture-admin', 'Canonical revision fixture');
        $missingId = CanonicalIdentifier::generate()->value;
        $row = (array) DB::table('approval_policies')->where('id', $policy->id)->first();
        DB::table('approval_policies')->insert([...$row, 'id' => $missingId]);
        $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1', 'orders.change', 'target-1');
        foreach (['resolve', 'transition'] as $action) {
            try {
                if ($action === 'resolve') {
                    $store->currentForContext($context);
                } else {
                    $store->transition($missingId, ApprovalPolicyState::INACTIVE, 'fixture-admin', 'Missing revision');
                }
                self::fail('Missing authoritative revision was accepted.');
            } catch (InvalidArgumentException $error) {
                self::assertSame('Authoritative approval revision is unavailable.', $error->getMessage());
                self::assertSame(0, DB::table('approval_policy_revisions')->where('policy_id', $missingId)->count());
                self::assertSame(0, DB::table('approval_policy_history')->where('policy_id', $missingId)->count());
                self::assertSame('active', DB::table('approval_policies')->where('id', $missingId)->value('state'));
            }
        }
    }

    private function service(?ApprovalOperationContract $operation = null): ApprovalService
    {
        $registry = new ApprovalOperationRegistry;
        $registry->register($operation ?? new ApprovalOperationFake);

        return new ApprovalService(new ApprovalPolicyResolver, new ExecutionTransaction(new EventRegistry), new AttemptReconciler, $registry);
    }

    private function unregisteredService(): ApprovalService
    {
        return new ApprovalService(new ApprovalPolicyResolver, new ExecutionTransaction(new EventRegistry),
            new AttemptReconciler, new ApprovalOperationRegistry);
    }

    /** @param list<ApprovalPolicy> $policies */
    private function submitWithCurrentPolicies(ApprovalService $service, ApprovalRequestInput $input,
        ApprovalOperationContract $operation, array $policies): ApprovalSubmission
    {
        $store = new ApprovalPolicyStore;
        foreach ($policies as $policy) {
            if (! DB::table('approval_policies')->where('id', $policy->id)->exists()) {
                $store->create($policy, $policy->creatorReference, 'Persisted authoritative approval fixture');
            }
        }

        return $service->submit($input, $operation, $policies);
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
