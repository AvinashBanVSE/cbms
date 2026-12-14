<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Approval\ApprovalCondition;
use App\Application\Approval\ApprovalConditionOperator;
use App\Application\Approval\ApprovalConditionParameter;
use App\Application\Approval\ApprovalConditionType;
use App\Application\Approval\ApprovalOperationRegistry;
use App\Application\Approval\ApprovalPolicy;
use App\Application\Approval\ApprovalPolicyResolver;
use App\Application\Approval\ApprovalPolicySource;
use App\Application\Approval\ApprovalPolicyState;
use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Approval\ApprovalStage;
use App\Application\Security\SessionAdministrationOperation;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Tests\Support\ApprovalOperationFake;

final class ApprovalParameterRegistrationTest extends TestCase
{
    public function test_resolver_uses_a_frozen_exact_operation_registration(): void
    {
        $parameter = new ApprovalConditionParameter(ApprovalConditionType::ENUM,
            [ApprovalConditionOperator::EQUALS, ApprovalConditionOperator::IN], ['normal', 'sensitive']);
        $operation = new ApprovalOperationFake;
        $operation->conditionParameterDefinitions = ['category' => $parameter];
        $registry = new ApprovalOperationRegistry;
        $registry->register($operation);
        $operation->conditionParameterDefinitions = [];

        self::assertTrue((new ApprovalPolicyResolver)->resolve($this->context(), [$this->policy()],
            $registry->conditionParameters('orders.change'))->required);
        self::assertSame([], $registry->conditionParameters('orders.other'));
    }

    public function test_resolver_rejects_missing_or_incompatible_registered_parameters(): void
    {
        $resolver = new ApprovalPolicyResolver;
        $context = $this->context();
        $policy = $this->policy();
        foreach ([
            [],
            ['category' => new ApprovalConditionParameter(ApprovalConditionType::STRING, [ApprovalConditionOperator::EQUALS])],
            ['category' => new ApprovalConditionParameter(ApprovalConditionType::ENUM, [ApprovalConditionOperator::IN], ['normal', 'sensitive'])],
            ['category' => new ApprovalConditionParameter(ApprovalConditionType::ENUM, [ApprovalConditionOperator::EQUALS], ['normal'])],
        ] as $parameters) {
            try {
                $resolver->resolve($context, [$policy], $parameters);
                self::fail('Unregistered or incompatible condition semantics were accepted.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function test_session_revocation_conditions_use_the_registered_exact_selection_count(): void
    {
        foreach (SessionAdministrationOperation::cases() as $operation) {
            $policy = new ApprovalPolicy('session-policy', 'business-1', 'account-1', 'business-1', ApprovalPolicySource::BUSINESS,
                null, $operation->value, [], [new ApprovalCondition('target_count', ApprovalConditionType::INTEGER,
                    ApprovalConditionOperator::GREATER_THAN, 1)],
                [new ApprovalStage('one', 0, 1, [['kind' => 'role', 'reference' => 'reviewer-role']])],
                1, ApprovalPolicyState::ACTIVE, 'creator-1');
            $count = $operation->bulk() ? 2 : 1;
            $context = ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1',
                $operation->value, 'target-1', facts: $operation->conditionFacts($count));
            self::assertSame($operation->bulk(), (new ApprovalPolicyResolver)->resolve($context, [$policy],
                $operation->conditionParameters())->required);
            foreach ([[], ['target_count' => (string) $count], ['target_count' => null]] as $facts) {
                try {
                    (new ApprovalPolicyResolver)->resolve(ApprovalResolutionContext::fromVerifiedFacts(
                        'requester-1', 'account-1', 'business-1', $operation->value, 'target-1', facts: $facts),
                        [$policy], $operation->conditionParameters());
                    self::fail('Invalid required session facts resolved approval.');
                } catch (InvalidArgumentException) {
                    self::addToAssertionCount(1);
                }
            }
        }
    }

    private function context(): ApprovalResolutionContext
    {
        return ApprovalResolutionContext::fromVerifiedFacts('requester-1', 'account-1', 'business-1',
            'orders.change', 'target-1', facts: ['category' => 'sensitive']);
    }

    private function policy(): ApprovalPolicy
    {
        return new ApprovalPolicy('policy-1', 'business-1', 'account-1', 'business-1', ApprovalPolicySource::BUSINESS,
            null, 'orders.change', [], [new ApprovalCondition('category', ApprovalConditionType::ENUM,
                ApprovalConditionOperator::EQUALS, 'sensitive')],
            [new ApprovalStage('one', 0, 1, [['kind' => 'role', 'reference' => 'reviewer-role']])],
            1, ApprovalPolicyState::ACTIVE, 'creator-1');
    }
}
