<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/** Evaluates only the registered, side-effect-free notification condition language. */
final class NotificationConditionEvaluator
{
    /** @param array<string,mixed> $condition
     * @param  array<string,mixed>  $facts
     */
    public function evaluate(
        array $condition,
        NotificationEventDefinitionContract $event,
        string $purpose,
        array $facts,
    ): NotificationConditionEvaluationResult {
        $condition = self::map($condition);
        NotificationConditionExpression::validateAgainstEvent($condition, $event, $purpose);
        $event->validateConditionFacts($purpose, $facts);
        if ($condition['mode'] === 'unconditional') {
            return NotificationConditionEvaluationResult::Matched;
        }

        return $this->evaluateNode(self::map($condition['expression']), $facts, $event);
    }

    /** @param array<string,mixed> $node
     * @param  array<string,mixed>  $facts
     */
    private function evaluateNode(
        array $node,
        array $facts,
        NotificationEventDefinitionContract $event,
    ): NotificationConditionEvaluationResult {
        $type = self::stringValue($node['type'] ?? null);

        return match ($type) {
            'predicate' => $this->evaluatePredicate($node, $facts, $event),
            'group' => $this->evaluateGroup($node, $facts, $event),
            'not' => $this->negate($this->evaluateNode(self::map($node['child'] ?? null), $facts, $event)),
            default => throw new InvalidArgumentException('Notification policy condition node is unavailable.'),
        };
    }

    /** @param array<string,mixed> $node
     * @param  array<string,mixed>  $facts
     */
    private function evaluatePredicate(
        array $node,
        array $facts,
        NotificationEventDefinitionContract $event,
    ): NotificationConditionEvaluationResult {
        $field = self::stringValue($node['field'] ?? null);
        $operator = self::stringValue($node['operator'] ?? null);
        $present = array_key_exists($field, $facts);
        if ($operator === 'is_missing') {
            return $present ? NotificationConditionEvaluationResult::NotMatched : NotificationConditionEvaluationResult::Matched;
        }
        if (! $present) {
            return NotificationConditionEvaluationResult::Indeterminate;
        }
        $actual = $facts[$field];
        if ($operator === 'is_null') {
            return $actual === null ? NotificationConditionEvaluationResult::Matched : NotificationConditionEvaluationResult::NotMatched;
        }
        if ($operator === 'exists') {
            return $actual === null ? NotificationConditionEvaluationResult::NotMatched : NotificationConditionEvaluationResult::Matched;
        }
        if ($actual === null) {
            return NotificationConditionEvaluationResult::Indeterminate;
        }
        $type = $event->fields[$field]['type'];
        $expected = $node['value'];
        $comparison = $this->compare($actual, $expected, $type, $operator);

        return $comparison
            ? NotificationConditionEvaluationResult::Matched
            : NotificationConditionEvaluationResult::NotMatched;
    }

    /** @param array<string,mixed> $node
     * @param  array<string,mixed>  $facts
     */
    private function evaluateGroup(
        array $node,
        array $facts,
        NotificationEventDefinitionContract $event,
    ): NotificationConditionEvaluationResult {
        $results = [];
        foreach (self::maps($node['children'] ?? null) as $child) {
            $results[] = $this->evaluateNode($child, $facts, $event);
        }
        if ($node['operator'] === 'AND') {
            if (in_array(NotificationConditionEvaluationResult::NotMatched, $results, true)) {
                return NotificationConditionEvaluationResult::NotMatched;
            }
            if (in_array(NotificationConditionEvaluationResult::Indeterminate, $results, true)) {
                return NotificationConditionEvaluationResult::Indeterminate;
            }

            return NotificationConditionEvaluationResult::Matched;
        }
        if (in_array(NotificationConditionEvaluationResult::Matched, $results, true)) {
            return NotificationConditionEvaluationResult::Matched;
        }
        if (in_array(NotificationConditionEvaluationResult::Indeterminate, $results, true)) {
            return NotificationConditionEvaluationResult::Indeterminate;
        }

        return NotificationConditionEvaluationResult::NotMatched;
    }

    private function negate(NotificationConditionEvaluationResult $result): NotificationConditionEvaluationResult
    {
        return match ($result) {
            NotificationConditionEvaluationResult::Matched => NotificationConditionEvaluationResult::NotMatched,
            NotificationConditionEvaluationResult::NotMatched => NotificationConditionEvaluationResult::Matched,
            NotificationConditionEvaluationResult::Indeterminate => NotificationConditionEvaluationResult::Indeterminate,
        };
    }

    private function compare(mixed $actual, mixed $expected, string $type, string $operator): bool
    {
        if (in_array($operator, ['in', 'not_in'], true)) {
            $matched = false;
            foreach (self::list($expected) as $candidate) {
                if ($this->sameValue($actual, $candidate, $type)) {
                    $matched = true;
                    break;
                }
            }

            return $operator === 'in' ? $matched : ! $matched;
        }
        if (in_array($operator, ['equals', 'not_equals'], true)) {
            $same = $this->sameValue($actual, $expected, $type);

            return $operator === 'equals' ? $same : ! $same;
        }
        $comparison = $this->orderedCompare($actual, $expected, $type);

        return match ($operator) {
            'greater_than' => $comparison > 0,
            'greater_than_or_equal' => $comparison >= 0,
            'less_than' => $comparison < 0,
            'less_than_or_equal' => $comparison <= 0,
            default => throw new InvalidArgumentException('Notification policy condition operator is unavailable.'),
        };
    }

    private function sameValue(mixed $actual, mixed $expected, string $type): bool
    {
        if (in_array($type, ['decimal', 'monetary'], true)) {
            return $this->decimalCompare(self::decimalString($actual), self::decimalString($expected)) === 0;
        }

        return $actual === $expected;
    }

    private function orderedCompare(mixed $actual, mixed $expected, string $type): int
    {
        if (in_array($type, ['decimal', 'monetary'], true)) {
            return $this->decimalCompare(self::decimalString($actual), self::decimalString($expected));
        }

        return $actual <=> $expected;
    }

    private function decimalCompare(string $left, string $right): int
    {
        [$leftNegative, $leftInteger, $leftFraction] = $this->decimalParts($left);
        [$rightNegative, $rightInteger, $rightFraction] = $this->decimalParts($right);
        if ($leftNegative !== $rightNegative) {
            return $leftNegative ? -1 : 1;
        }
        $sign = $leftNegative ? -1 : 1;
        $leftInteger = ltrim($leftInteger, '0') ?: '0';
        $rightInteger = ltrim($rightInteger, '0') ?: '0';
        $comparison = strlen($leftInteger) <=> strlen($rightInteger);
        if ($comparison === 0) {
            $comparison = strcmp($leftInteger, $rightInteger);
        }
        if ($comparison === 0) {
            $length = max(strlen($leftFraction), strlen($rightFraction));
            $comparison = strcmp(str_pad($leftFraction, $length, '0'), str_pad($rightFraction, $length, '0'));
        }

        return $comparison * $sign;
    }

    /** @return array{bool,string,string} */
    private function decimalParts(string $value): array
    {
        $negative = str_starts_with($value, '-');
        $normalized = $negative ? substr($value, 1) : $value;
        [$integer, $fraction] = array_pad(explode('.', $normalized, 2), 2, '');

        return [$negative && $integer !== '0' && trim($fraction, '0') !== '', $integer, rtrim($fraction, '0')];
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

    /** @return list<array<string,mixed>> */
    private static function maps(mixed $value): array
    {
        $items = self::list($value);
        $result = [];
        foreach ($items as $item) {
            $result[] = self::map($item);
        }

        return $result;
    }

    private static function stringValue(mixed $value): string
    {
        if (! is_string($value)) {
            throw new InvalidArgumentException('Notification policy condition value is unavailable.');
        }

        return $value;
    }

    private static function decimalString(mixed $value): string
    {
        if (is_int($value) || is_string($value)) {
            return (string) $value;
        }

        throw new InvalidArgumentException('Notification policy condition decimal is unavailable.');
    }
}
