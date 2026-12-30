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
        self::addToAssertionCount(1);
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

    public function test_condition_shape_rejects_invalid_maps_predicates_groups_and_protected_values(): void
    {
        $invalid = [
            'list condition' => [['mode', 'unconditional']],
            'unknown mode' => ['mode' => 'unknown'],
            'protected key' => ['mode' => 'unconditional', 'token' => 'never persist'],
            'unconditional expression' => ['mode' => 'unconditional', 'expression' => []],
            'missing expression' => ['mode' => 'conditional'],
            'predicate missing value' => ['mode' => 'conditional', 'expression' => [
                'type' => 'predicate', 'field' => 'account_name', 'operator' => 'equals',
            ]],
            'predicate unexpected value' => ['mode' => 'conditional', 'expression' => [
                'type' => 'predicate', 'field' => 'account_name', 'operator' => 'exists', 'value' => true,
            ]],
            'group with too few children' => ['mode' => 'conditional', 'expression' => [
                'type' => 'group', 'operator' => 'AND', 'children' => [
                    ['type' => 'predicate', 'field' => 'account_name', 'operator' => 'exists'],
                ],
            ]],
            'not with a list child' => ['mode' => 'conditional', 'expression' => [
                'type' => 'not', 'child' => [['type' => 'predicate']],
            ]],
        ];

        foreach ($invalid as $label => $condition) {
            try {
                NotificationConditionExpression::validateShape($condition);
                self::fail('Invalid condition was accepted: '.$label);
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function test_registered_condition_values_and_purposes_are_type_bound(): void
    {
        $cases = [
            ['owner_id' => 123],
            ['account_name' => ['not', 'scalar']],
        ];

        foreach ($cases as $values) {
            $field = array_key_first($values);
            $value = $values[$field];
            try {
                NotificationConditionExpression::validateAgainstEvent([
                    'mode' => 'conditional', 'expression' => [
                        'type' => 'predicate', 'field' => $field, 'operator' => 'equals', 'value' => $value,
                    ],
                ], $this->event(), 'account.security');
                self::fail('Incompatible condition value was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Notification policy condition value is incompatible.', $exception->getMessage());
            }
        }

        $this->expectExceptionMessage('Notification policy condition field is incompatible.');
        NotificationConditionExpression::validateAgainstEvent([
            'mode' => 'conditional', 'expression' => [
                'type' => 'predicate', 'field' => 'account_name', 'operator' => 'equals', 'value' => 'x',
            ],
        ], $this->event(), 'account.recovery');
    }

    public function test_shape_validation_rejects_empty_expressions_and_malformed_registered_nodes(): void
    {
        $cases = [
            ['mode' => 'conditional', 'expression' => []],
            ['mode' => 'conditional', 'expression' => ['type' => 7]],
            ['mode' => 'conditional', 'expression' => [
                'type' => 'predicate', 'field' => 'account_name', 'operator' => 'exists', 'value' => ['secret'],
            ]],
            ['mode' => 'conditional', 'expression' => [
                'type' => 'group', 'operator' => 'AND', 'children' => [
                    ['type' => 'predicate', 'field' => 'account_name', 'operator' => 'exists'],
                    ['type' => 'predicate'],
                ],
            ]],
            ['mode' => 'conditional', 'expression' => [
                'type' => 'not', 'child' => ['type' => 'predicate'], 'extra' => true,
            ]],
        ];

        foreach ($cases as $condition) {
            try {
                NotificationConditionExpression::validateShape($condition);
                self::fail('Malformed notification condition was accepted.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function test_registered_groups_reject_invalid_children_and_unregistered_node_types(): void
    {
        $invalid = [
            ['type' => 'group', 'operator' => 'AND', 'children' => [
                ['type' => 'predicate', 'field' => 'account_name', 'operator' => 'exists'],
                ['type' => ['invalid']],
            ]],
            ['type' => 'not', 'child' => ['type' => 'execute']],
        ];

        foreach ($invalid as $node) {
            try {
                NotificationConditionExpression::validateAgainstEvent([
                    'mode' => 'conditional', 'expression' => $node,
                ], $this->event(), 'account.security');
                self::fail('Malformed registered notification condition was accepted.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function test_registered_operators_accept_their_authorized_field_types(): void
    {
        $event = new NotificationEventDefinitionContract('accounts', 'accounts.owner', ['main'], [
            'enabled' => ['type' => 'boolean', 'classification' => 'normal', 'source' => 'accounts',
                'allowed_purposes' => ['account.security'], 'required' => true],
            'attempts' => ['type' => 'integer', 'classification' => 'normal', 'source' => 'accounts',
                'allowed_purposes' => ['account.security'], 'required' => true],
            'score' => ['type' => 'decimal', 'classification' => 'normal', 'source' => 'accounts',
                'allowed_purposes' => ['account.security'], 'required' => false],
            'registered_on' => ['type' => 'date', 'classification' => 'normal', 'source' => 'accounts',
                'allowed_purposes' => ['account.security'], 'required' => false],
            'observed_at' => ['type' => 'datetime', 'classification' => 'normal', 'source' => 'accounts',
                'allowed_purposes' => ['account.security'], 'required' => false],
            'labels' => ['type' => 'collection', 'classification' => 'normal', 'source' => 'accounts',
                'allowed_purposes' => ['account.security'], 'required' => false],
        ], ['enabled', 'attempts', 'score', 'registered_on', 'observed_at', 'labels'],
            ['designated_administrator'], ['labels'], ['security-notification'], ['account.security'], 'normal');

        $cases = [
            ['field' => 'enabled', 'operator' => 'equals', 'value' => true],
            ['field' => 'attempts', 'operator' => 'greater_than_or_equal', 'value' => 2],
            ['field' => 'score', 'operator' => 'in', 'value' => ['0.5', '1.25']],
            ['field' => 'registered_on', 'operator' => 'less_than', 'value' => '2027-01-01'],
            ['field' => 'observed_at', 'operator' => 'not_equals', 'value' => '2027-01-01T00:00:00Z'],
            ['field' => 'labels', 'operator' => 'exists'],
            ['field' => 'enabled', 'operator' => 'is_null'],
            ['field' => 'attempts', 'operator' => 'not_in', 'value' => [0, 1]],
        ];

        foreach ($cases as $predicate) {
            NotificationConditionExpression::validateAgainstEvent([
                'mode' => 'conditional', 'expression' => ['type' => 'predicate', ...$predicate],
            ], $event, 'account.security');
            self::addToAssertionCount(1);
        }
    }

    public function test_condition_contract_rejects_nested_protected_values_invalid_lists_and_collection_ordering(): void
    {
        $cases = [
            ['mode' => 'conditional', 'expression' => [
                'type' => 'predicate', 'field' => 'account_name', 'operator' => 'equals',
                'value' => (object) ['not' => 'a scalar'],
            ]],
            ['mode' => 'conditional', 'expression' => [
                'type' => 'group', 'operator' => 'AND', 'children' => [
                    ['type' => 'predicate', 'field' => 'account_name', 'operator' => 'exists'],
                    [['type' => 'predicate']],
                ],
            ]],
            [0 => 'non-string map key', 'mode' => 'unconditional'],
            ['mode' => 'conditional', 'expression' => [
                'type' => 'predicate', 'field' => 'account_name', 'operator' => 'equals',
                'value' => ['secret' => 'do-not-store'],
            ]],
        ];

        foreach ($cases as $condition) {
            try {
                NotificationConditionExpression::validateShape($condition);
                self::fail('An unsafe condition shape was accepted.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }

        $collectionEvent = new NotificationEventDefinitionContract('accounts', 'accounts.owner', ['main'], [
            'labels' => ['type' => 'collection', 'classification' => 'normal', 'source' => 'accounts',
                'allowed_purposes' => ['account.security'], 'required' => false],
        ], ['labels'], [], [], [], ['account.security'], 'normal');
        $this->expectExceptionMessage('Notification policy condition field is incompatible.');
        NotificationConditionExpression::validateAgainstEvent([
            'mode' => 'conditional', 'expression' => [
                'type' => 'predicate', 'field' => 'labels', 'operator' => 'greater_than', 'value' => 1,
            ],
        ], $collectionEvent, 'account.security');
    }

    public function test_in_operator_rejects_empty_and_incompatible_member_lists(): void
    {
        foreach ([[], [[]]] as $value) {
            try {
                NotificationConditionExpression::validateAgainstEvent([
                    'mode' => 'conditional', 'expression' => [
                        'type' => 'predicate', 'field' => 'account_name', 'operator' => 'in', 'value' => $value,
                    ],
                ], $this->event(), 'account.security');
                self::fail('An invalid membership condition was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Notification policy condition value is incompatible.', $exception->getMessage());
            }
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
