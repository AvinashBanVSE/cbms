<?php

declare(strict_types=1);

namespace App\Application\Approval;

use InvalidArgumentException;

/** A development-registered, typed predicate; expected values are configuration, never executable code. */
final readonly class ApprovalCondition
{
    /** @param mixed $expected */
    public function __construct(
        public string $key,
        public ApprovalConditionType $type,
        public ApprovalConditionOperator $operator,
        public mixed $expected,
        public string $joiner = 'AND',
    ) {
        if ($key === '' || ! in_array($joiner, ['AND', 'OR'], true)) {
            throw new InvalidArgumentException('Invalid approval condition.');
        }
        $this->assertType($expected, $type, $operator);
    }

    /** @param mixed $actual */
    public function matches(mixed $actual): bool
    {
        if ($this->operator === ApprovalConditionOperator::EXISTS) {
            return $actual !== null;
        }
        $expected = $this->expected;
        if (in_array($this->operator, [ApprovalConditionOperator::IN, ApprovalConditionOperator::NOT_IN], true)) {
            if (! is_array($expected)) {
                throw new InvalidArgumentException('Invalid approval condition set.');
            }
            $matched = in_array($actual, $expected, true);

            return $this->operator === ApprovalConditionOperator::IN ? $matched : ! $matched;
        }

        switch ($this->operator) {
            case ApprovalConditionOperator::EQUALS:
                return $actual === $expected;
            case ApprovalConditionOperator::NOT_EQUALS:
                return $actual !== $expected;
            case ApprovalConditionOperator::GREATER_THAN:
                return $actual > $expected;
            case ApprovalConditionOperator::GREATER_THAN_OR_EQUAL:
                return $actual >= $expected;
            case ApprovalConditionOperator::LESS_THAN:
                return $actual < $expected;
            case ApprovalConditionOperator::LESS_THAN_OR_EQUAL:
                return $actual <= $expected;
            default:
                return false;
        }
    }

    /** @param mixed $value */
    private function assertType(mixed $value, ApprovalConditionType $type, ApprovalConditionOperator $operator): void
    {
        if ($operator === ApprovalConditionOperator::EXISTS) {
            return;
        }
        $values = in_array($operator, [ApprovalConditionOperator::IN, ApprovalConditionOperator::NOT_IN], true)
            ? (is_array($value) ? $value : throw new InvalidArgumentException('Invalid approval condition set.'))
            : [$value];
        foreach ($values as $item) {
            $valid = match ($type) {
                ApprovalConditionType::STRING, ApprovalConditionType::ENUM, ApprovalConditionType::DATE => is_string($item),
                ApprovalConditionType::INTEGER => is_int($item),
                ApprovalConditionType::BOOLEAN => is_bool($item),
                ApprovalConditionType::UUID => is_string($item) && preg_match('/^[0-9a-f-]{36}$/D', $item) === 1,
            };
            if (! $valid) {
                throw new InvalidArgumentException('Approval condition type mismatch.');
            }
        }
    }
}
