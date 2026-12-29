<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\NotificationConditionEvaluationResult;
use App\Application\Communication\NotificationConditionEvaluator;
use App\Application\Communication\NotificationEventDefinitionContract;
use PHPUnit\Framework\TestCase;

final class NotificationConditionEvaluatorTest extends TestCase
{
    public function test_evaluator_preserves_boolean_zero_null_and_missing_distinctions(): void
    {
        $event = $this->event();
        $evaluator = new NotificationConditionEvaluator;
        $expression = static function (string $field, string $operator, mixed $value = null): array {
            $predicate = [
                'type' => 'predicate', 'field' => $field, 'operator' => $operator,
                'value' => $value,
            ];
            if (in_array($operator, ['is_missing', 'is_null'], true)) {
                unset($predicate['value']);
            }

            return ['mode' => 'conditional', 'expression' => $predicate];
        };

        self::assertSame(NotificationConditionEvaluationResult::Matched,
            $evaluator->evaluate($expression('enabled', 'equals', false), $event, 'account.security', ['enabled' => false]));
        self::assertSame(NotificationConditionEvaluationResult::Matched,
            $evaluator->evaluate($expression('count', 'equals', 0), $event, 'account.security', ['count' => 0]));
        self::assertSame(NotificationConditionEvaluationResult::Matched,
            $evaluator->evaluate($expression('owner_name', 'is_null'), $event, 'account.security', ['owner_name' => null]));
        self::assertSame(NotificationConditionEvaluationResult::Matched,
            $evaluator->evaluate($expression('owner_name', 'is_missing'), $event, 'account.security', []));
    }

    public function test_evaluator_returns_indeterminate_for_missing_comparison_and_preserves_unknown_through_not(): void
    {
        $condition = ['mode' => 'conditional', 'expression' => [
            'type' => 'not', 'child' => [
                'type' => 'predicate', 'field' => 'count', 'operator' => 'greater_than', 'value' => 0,
            ],
        ]];

        self::assertSame(NotificationConditionEvaluationResult::Indeterminate,
            (new NotificationConditionEvaluator)->evaluate($condition, $this->event(), 'account.security', []));
    }

    public function test_evaluator_uses_exact_decimal_ordering_and_nested_logical_groups(): void
    {
        $condition = ['mode' => 'conditional', 'expression' => [
            'type' => 'group', 'operator' => 'AND', 'children' => [
                ['type' => 'predicate', 'field' => 'amount', 'operator' => 'greater_than', 'value' => '10.20'],
                ['type' => 'not', 'child' => [
                    'type' => 'predicate', 'field' => 'enabled', 'operator' => 'equals', 'value' => true,
                ]],
            ],
        ]];

        self::assertSame(NotificationConditionEvaluationResult::Matched,
            (new NotificationConditionEvaluator)->evaluate($condition, $this->event(), 'account.security', [
                'amount' => '10.2001', 'enabled' => false,
            ]));
    }

    public function test_evaluator_covers_registered_comparison_families_and_or_resolution(): void
    {
        $evaluator = new NotificationConditionEvaluator;
        $evaluate = static function (string $field, string $operator, mixed $value = null): array {
            $predicate = ['type' => 'predicate', 'field' => $field, 'operator' => $operator];
            if (! in_array($operator, ['exists', 'is_null', 'is_missing'], true)) {
                $predicate['value'] = $value;
            }

            return ['mode' => 'conditional', 'expression' => $predicate];
        };

        self::assertSame(NotificationConditionEvaluationResult::Matched,
            $evaluator->evaluate($evaluate('count', 'in', [1, 2, 3]), $this->event(), 'account.security', ['count' => 2]));
        self::assertSame(NotificationConditionEvaluationResult::Matched,
            $evaluator->evaluate($evaluate('count', 'not_in', [1, 3]), $this->event(), 'account.security', ['count' => 2]));
        self::assertSame(NotificationConditionEvaluationResult::Matched,
            $evaluator->evaluate($evaluate('enabled', 'not_equals', false), $this->event(), 'account.security', ['enabled' => true]));
        self::assertSame(NotificationConditionEvaluationResult::Matched,
            $evaluator->evaluate($evaluate('count', 'greater_than_or_equal', 2), $this->event(), 'account.security', ['count' => 2]));
        self::assertSame(NotificationConditionEvaluationResult::Matched,
            $evaluator->evaluate($evaluate('count', 'less_than', 3), $this->event(), 'account.security', ['count' => 2]));
        self::assertSame(NotificationConditionEvaluationResult::Matched,
            $evaluator->evaluate($evaluate('owner_name', 'exists'), $this->event(), 'account.security', ['owner_name' => 'Owner']));

        $or = ['mode' => 'conditional', 'expression' => [
            'type' => 'group', 'operator' => 'OR', 'children' => [
                ['type' => 'predicate', 'field' => 'count', 'operator' => 'equals', 'value' => 9],
                ['type' => 'predicate', 'field' => 'enabled', 'operator' => 'equals', 'value' => true],
            ],
        ]];
        self::assertSame(NotificationConditionEvaluationResult::Matched,
            $evaluator->evaluate($or, $this->event(), 'account.security', ['count' => 2, 'enabled' => true]));
        self::assertSame(NotificationConditionEvaluationResult::Matched,
            $evaluator->evaluate(['mode' => 'unconditional'], $this->event(), 'account.security', []));
    }

    private function event(): NotificationEventDefinitionContract
    {
        return new NotificationEventDefinitionContract('accounts', 'accounts.owner', ['main'], [
            'enabled' => ['type' => 'boolean', 'classification' => 'normal', 'source' => 'accounts',
                'allowed_purposes' => ['account.security'], 'required' => false],
            'count' => ['type' => 'integer', 'classification' => 'normal', 'source' => 'accounts',
                'allowed_purposes' => ['account.security'], 'required' => false],
            'amount' => ['type' => 'monetary', 'classification' => 'normal', 'source' => 'accounts',
                'allowed_purposes' => ['account.security'], 'required' => false],
            'owner_name' => ['type' => 'text', 'classification' => 'normal', 'source' => 'accounts',
                'allowed_purposes' => ['account.security'], 'required' => false],
        ], ['enabled', 'count', 'amount', 'owner_name'], ['designated_administrator'], [], [],
            ['account.security'], 'normal');
    }
}
