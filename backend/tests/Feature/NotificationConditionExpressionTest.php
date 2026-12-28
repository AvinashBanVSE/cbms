<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\NotificationConditionExpression;
use App\Application\Communication\NotificationEventDefinitionContract;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class NotificationConditionExpressionTest extends TestCase
{
    public function test_registered_nested_expression_is_shape_and_type_safe(): void
    {
        $expression = [
            'mode' => 'conditional',
            'expression' => [
                'type' => 'group', 'operator' => 'AND', 'children' => [
                    ['type' => 'predicate', 'field' => 'account_name', 'operator' => 'equals', 'value' => 'Example'],
                    ['type' => 'not', 'child' => [
                        'type' => 'predicate', 'field' => 'owner_id', 'operator' => 'is_missing',
                    ]],
                ],
            ],
        ];

        NotificationConditionExpression::validateAgainstEvent($expression, $this->event(), 'account.security');
        self::assertTrue(true);
    }

    public function test_unregistered_field_and_unsupported_operator_are_rejected(): void
    {
        $unregistered = ['mode' => 'conditional', 'expression' => [
            'type' => 'predicate', 'field' => 'not_registered', 'operator' => 'equals', 'value' => 'x',
        ]];
        try {
            NotificationConditionExpression::validateAgainstEvent($unregistered, $this->event(), 'account.security');
            self::fail('An unregistered condition field was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification policy condition field is not registered.', $exception->getMessage());
        }

        $unsupported = ['mode' => 'conditional', 'expression' => [
            'type' => 'predicate', 'field' => 'account_name', 'operator' => 'greater_than', 'value' => 'x',
        ]];
        try {
            NotificationConditionExpression::validateAgainstEvent($unsupported, $this->event(), 'account.security');
            self::fail('An incompatible condition operator was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification policy condition field is incompatible.', $exception->getMessage());
        }
    }

    public function test_condition_expression_rejects_arbitrary_nodes_and_unbounded_nesting(): void
    {
        try {
            NotificationConditionExpression::validateShape(['mode' => 'conditional', 'expression' => [
                'type' => 'execute', 'code' => 'return true;',
            ]]);
            self::fail('An executable condition node was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification policy condition node is unavailable.', $exception->getMessage());
        }

        $node = ['type' => 'predicate', 'field' => 'account_name', 'operator' => 'exists'];
        for ($depth = 0; $depth < 9; $depth++) {
            $node = ['type' => 'not', 'child' => $node];
        }
        try {
            NotificationConditionExpression::validateShape(['mode' => 'conditional', 'expression' => $node]);
            self::fail('An over-depth condition expression was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification policy condition exceeds its safe boundary.', $exception->getMessage());
        }
    }

    private function event(): NotificationEventDefinitionContract
    {
        return new NotificationEventDefinitionContract('accounts', 'accounts.owner', ['main'], [
            'owner_id' => ['type' => 'uuid', 'classification' => 'sensitive', 'source' => 'accounts',
                'allowed_purposes' => ['account.security'], 'required' => true],
            'account_name' => ['type' => 'text', 'classification' => 'normal', 'source' => 'accounts',
                'allowed_purposes' => ['account.security'], 'required' => false],
        ], ['owner_id', 'account_name'], ['designated_administrator'], ['account_name'], ['security-notification'],
            ['account.security'], 'sensitive');
    }
}
