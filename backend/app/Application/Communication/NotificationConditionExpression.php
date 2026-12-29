<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/**
 * Validates the bounded, metadata-driven condition language used by notification
 * policy versions. It never evaluates code or resolves data.
 */
final class NotificationConditionExpression
{
    private const MAX_DEPTH = 8;

    private const MAX_NODES = 64;

    /** @param array<array-key,mixed> $condition */
    public static function validateShape(array $condition): void
    {
        $condition = self::map($condition);
        if (! is_string($condition['mode'] ?? null)
            || ! in_array($condition['mode'], ['unconditional', 'conditional'], true)
            || self::containsProtectedKey($condition)) {
            throw new InvalidArgumentException('Notification policy condition is unavailable.');
        }
        if ($condition['mode'] === 'unconditional') {
            if (count($condition) !== 1) {
                throw new InvalidArgumentException('Unconditional notification policy cannot contain an expression.');
            }

            return;
        }
        if (! isset($condition['expression']) || count($condition) !== 2
            || ! is_array($condition['expression']) || array_is_list($condition['expression'])) {
            throw new InvalidArgumentException('Conditional notification policy requires a registered expression.');
        }
        $expression = self::map($condition['expression']);
        if ($expression === []) {
            throw new InvalidArgumentException('Conditional notification policy requires a registered expression.');
        }
        $nodes = 0;
        self::validateNode($expression, 0, $nodes);
    }

    /**
     * Bind a shaped expression to the event's registered condition fields and
     * exact field types. This is validation only; it does not evaluate a policy.
     *
     * @param  array<array-key,mixed>  $condition
     */
    public static function validateAgainstEvent(
        array $condition,
        NotificationEventDefinitionContract $event,
        string $purpose,
    ): void {
        $condition = self::map($condition);
        self::validateShape($condition);
        if ($condition['mode'] === 'unconditional') {
            return;
        }
        $nodes = 0;
        self::validateRegisteredNode(self::map($condition['expression']), $event, $purpose, 0, $nodes);
    }

    /** @param array<string,mixed> $node */
    private static function validateNode(array $node, int $depth, int &$nodes): void
    {
        self::countNode($depth, $nodes, $node);
        $type = $node['type'] ?? null;
        if (! is_string($type)) {
            throw new InvalidArgumentException('Notification policy condition node is unavailable.');
        }
        match ($type) {
            'predicate' => self::validatePredicateShape($node),
            'group' => self::validateGroupShape($node, $depth, $nodes),
            'not' => self::validateNotShape($node, $depth, $nodes),
            default => throw new InvalidArgumentException('Notification policy condition node is unavailable.'),
        };
    }

    /** @param array<string,mixed> $node */
    private static function validateRegisteredNode(
        array $node,
        NotificationEventDefinitionContract $event,
        string $purpose,
        int $depth,
        int &$nodes,
    ): void {
        self::countNode($depth, $nodes, $node);
        $type = $node['type'] ?? null;
        if (! is_string($type)) {
            throw new InvalidArgumentException('Notification policy condition node is unavailable.');
        }
        match ($type) {
            'predicate' => self::validateRegisteredPredicate($node, $event, $purpose),
            'group' => self::validateRegisteredGroup($node, $event, $purpose, $depth, $nodes),
            'not' => self::validateRegisteredNot($node, $event, $purpose, $depth, $nodes),
            default => throw new InvalidArgumentException('Notification policy condition node is unavailable.'),
        };
    }

    /** @param array<string,mixed> $node */
    private static function validatePredicateShape(array $node): void
    {
        $field = $node['field'] ?? null;
        $operator = $node['operator'] ?? null;
        if (self::keys($node, ['type', 'field', 'operator', 'value'])
            && is_string($field) && preg_match('/^[a-z][a-z0-9_.]{0,99}$/D', $field) === 1
            && is_string($operator) && self::operator($operator)) {
            $hasValue = array_key_exists('value', $node);
            if (self::requiresValue($operator) !== $hasValue) {
                throw new InvalidArgumentException('Notification policy condition predicate is unavailable.');
            }
            if ($hasValue && ! is_scalar($node['value']) && ! is_array($node['value'])) {
                throw new InvalidArgumentException('Notification policy condition predicate is unavailable.');
            }

            return;
        }
        throw new InvalidArgumentException('Notification policy condition predicate is unavailable.');
    }

    /** @param array<string,mixed> $node */
    private static function validateRegisteredPredicate(
        array $node,
        NotificationEventDefinitionContract $event,
        string $purpose,
    ): void {
        self::validatePredicateShape($node);
        $field = self::stringValue($node['field'] ?? null);
        $operator = self::stringValue($node['operator'] ?? null);
        if (! in_array($field, $event->conditionFields, true) || ! isset($event->fields[$field])) {
            throw new InvalidArgumentException('Notification policy condition field is not registered.');
        }
        $definition = $event->fields[$field];
        if (! in_array($purpose, $definition['allowed_purposes'], true)
            || ! self::operatorSupportsType($operator, $definition['type'])) {
            throw new InvalidArgumentException('Notification policy condition field is incompatible.');
        }
        if (self::requiresValue($operator) && ! self::acceptsValue($operator, $definition['type'], $node['value'])) {
            throw new InvalidArgumentException('Notification policy condition value is incompatible.');
        }
    }

    /** @param array<string,mixed> $node */
    private static function validateGroupShape(array $node, int $depth, int &$nodes): void
    {
        if (self::keys($node, ['type', 'operator', 'children']) === false
            || ! is_string($node['operator'] ?? null) || ! in_array($node['operator'], ['AND', 'OR'], true)
            || ! is_array($node['children'] ?? null) || ! array_is_list($node['children'])
            || count($node['children']) < 2 || count($node['children']) > 32) {
            throw new InvalidArgumentException('Notification policy condition group is unavailable.');
        }
        foreach (self::list($node['children']) as $child) {
            if (! is_array($child) || array_is_list($child)) {
                throw new InvalidArgumentException('Notification policy condition group is unavailable.');
            }
            self::validateNode(self::map($child), $depth + 1, $nodes);
        }
    }

    /** @param array<string,mixed> $node */
    private static function validateNotShape(array $node, int $depth, int &$nodes): void
    {
        if (self::keys($node, ['type', 'child']) === false || ! is_array($node['child'] ?? null)
            || array_is_list($node['child'])) {
            throw new InvalidArgumentException('Notification policy NOT condition is unavailable.');
        }
        self::validateNode(self::map($node['child']), $depth + 1, $nodes);
    }

    /** @param array<string,mixed> $node */
    private static function validateRegisteredGroup(
        array $node,
        NotificationEventDefinitionContract $event,
        string $purpose,
        int $depth,
        int &$nodes,
    ): void {
        self::validateGroupShapeWithoutChildren($node);
        foreach (self::list($node['children']) as $child) {
            if (! is_array($child) || array_is_list($child)) {
                throw new InvalidArgumentException('Notification policy condition group is unavailable.');
            }
            self::validateRegisteredNode(self::map($child), $event, $purpose, $depth + 1, $nodes);
        }
    }

    /** @param array<string,mixed> $node */
    private static function validateRegisteredNot(
        array $node,
        NotificationEventDefinitionContract $event,
        string $purpose,
        int $depth,
        int &$nodes,
    ): void {
        self::validateNotShapeWithoutChild($node);
        self::validateRegisteredNode(self::map($node['child']), $event, $purpose, $depth + 1, $nodes);
    }

    /** @param array<string,mixed> $node */
    private static function validateGroupShapeWithoutChildren(array $node): void
    {
        if (self::keys($node, ['type', 'operator', 'children']) === false
            || ! is_string($node['operator'] ?? null)
            || ! in_array($node['operator'], ['AND', 'OR'], true)
            || ! is_array($node['children'] ?? null) || ! array_is_list($node['children'])
            || count($node['children']) < 2 || count($node['children']) > 32) {
            throw new InvalidArgumentException('Notification policy condition group is unavailable.');
        }
    }

    /** @param array<string,mixed> $node */
    private static function validateNotShapeWithoutChild(array $node): void
    {
        if (self::keys($node, ['type', 'child']) === false || ! is_array($node['child'] ?? null)
            || array_is_list($node['child'])) {
            throw new InvalidArgumentException('Notification policy NOT condition is unavailable.');
        }
    }

    /** @param array<string,mixed> $node */
    private static function countNode(int $depth, int &$nodes, array $node): void
    {
        if ($depth > self::MAX_DEPTH || ++$nodes > self::MAX_NODES || self::containsProtectedKey($node)) {
            throw new InvalidArgumentException('Notification policy condition exceeds its safe boundary.');
        }
    }

    /** @param array<string,mixed> $node */
    /** @param array<string,mixed> $node
     * @param  list<string>  $allowed
     */
    private static function keys(array $node, array $allowed): bool
    {
        return array_diff(array_keys($node), $allowed) === [];
    }

    private static function operator(string $operator): bool
    {
        return in_array($operator, ['equals', 'not_equals', 'in', 'not_in', 'greater_than',
            'greater_than_or_equal', 'less_than', 'less_than_or_equal', 'exists', 'is_null', 'is_missing'], true);
    }

    private static function requiresValue(string $operator): bool
    {
        return ! in_array($operator, ['exists', 'is_null', 'is_missing'], true);
    }

    private static function operatorSupportsType(string $operator, string $type): bool
    {
        if (in_array($operator, ['exists', 'is_null', 'is_missing'], true)) {
            return true;
        }
        if ($type === 'collection') {
            return false;
        }
        if (in_array($operator, ['greater_than', 'greater_than_or_equal', 'less_than', 'less_than_or_equal'], true)) {
            return in_array($type, ['integer', 'decimal', 'monetary', 'date', 'datetime', 'duration'], true);
        }

        return in_array($type, ['boolean', 'integer', 'decimal', 'monetary', 'text', 'enum', 'date',
            'datetime', 'duration', 'uuid', 'reference'], true);
    }

    private static function acceptsValue(string $operator, string $type, mixed $value): bool
    {
        if (in_array($operator, ['in', 'not_in'], true)) {
            if (! is_array($value) || ! array_is_list($value) || $value === []) {
                return false;
            }
            foreach ($value as $item) {
                if (! self::acceptsScalar($type, $item)) {
                    return false;
                }
            }

            return true;
        }

        return self::acceptsScalar($type, $value);
    }

    private static function acceptsScalar(string $type, mixed $value): bool
    {
        return match ($type) {
            'boolean' => is_bool($value),
            'integer', 'duration' => is_int($value),
            'decimal', 'monetary' => is_int($value) || (is_string($value)
                && preg_match('/^-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/D', $value) === 1),
            'text', 'enum', 'uuid', 'reference' => is_string($value),
            'date' => is_string($value) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value) === 1,
            'datetime' => is_string($value) && trim($value) !== '',
            default => false,
        };
    }

    /** @param array<array-key,mixed> $value */
    private static function containsProtectedKey(array $value): bool
    {
        $protected = ['access_key', 'api_key', 'authorization', 'bearer', 'client_secret', 'credential',
            'endpoint', 'password', 'private_key', 'secret', 'token', 'webhook'];
        foreach ($value as $key => $nested) {
            if (is_string($key) && in_array(strtolower($key), $protected, true)) {
                return true;
            }
            if (is_array($nested) && self::containsProtectedKey($nested)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string,mixed> */
    private static function map(mixed $value): array
    {
        if (! is_array($value) || array_is_list($value)) {
            throw new InvalidArgumentException('Notification policy condition map is unavailable.');
        }
        $result = [];
        foreach ($value as $key => $nested) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Notification policy condition map is unavailable.');
            }
            $result[$key] = $nested;
        }

        return $result;
    }

    /** @return list<mixed> */
    private static function list(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            throw new InvalidArgumentException('Notification policy condition list is unavailable.');
        }

        return $value;
    }

    private static function stringValue(mixed $value): string
    {
        if (! is_string($value)) {
            throw new InvalidArgumentException('Notification policy condition value is unavailable.');
        }

        return $value;
    }
}
