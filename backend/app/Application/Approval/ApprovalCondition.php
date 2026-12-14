<?php

declare(strict_types=1);

namespace App\Application\Approval;

use App\Shared\Identity\CanonicalIdentifier;
use DateTimeImmutable;
use InvalidArgumentException;

/** A development-registered, typed predicate; expected values are configuration, never executable code. */
final readonly class ApprovalCondition
{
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
        if (in_array($operator, [ApprovalConditionOperator::GREATER_THAN, ApprovalConditionOperator::GREATER_THAN_OR_EQUAL,
            ApprovalConditionOperator::LESS_THAN, ApprovalConditionOperator::LESS_THAN_OR_EQUAL], true)
            && ! in_array($type, [ApprovalConditionType::INTEGER, ApprovalConditionType::DATE], true)) {
            throw new InvalidArgumentException('Unsupported approval condition operator.');
        }
        if ($operator === ApprovalConditionOperator::EXISTS && $expected !== null) {
            throw new InvalidArgumentException('Existence condition must not configure a value.');
        }
        $this->assertType($expected, $type, $operator);
    }

    public function matches(mixed $actual): bool
    {
        if ($this->operator === ApprovalConditionOperator::EXISTS) {
            if ($actual === null) {
                return false;
            }
            $this->assertType($actual, $this->type, ApprovalConditionOperator::EQUALS);

            return true;
        }
        $this->assertType($actual, $this->type, ApprovalConditionOperator::EQUALS);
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

    private function canonicalIdentifier(string $value): bool
    {
        try {
            CanonicalIdentifier::fromString($value);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    private function assertType(mixed $value, ApprovalConditionType $type, ApprovalConditionOperator $operator): void
    {
        if ($operator === ApprovalConditionOperator::EXISTS) {
            return;
        }
        $values = in_array($operator, [ApprovalConditionOperator::IN, ApprovalConditionOperator::NOT_IN], true)
            ? (is_array($value) ? $value : throw new InvalidArgumentException('Invalid approval condition set.'))
            : [$value];
        if ($values === [] || ! array_is_list($values)) {
            throw new InvalidArgumentException('Invalid approval condition set.');
        }
        foreach ($values as $item) {
            $valid = match ($type) {
                ApprovalConditionType::STRING, ApprovalConditionType::ENUM => is_string($item),
                ApprovalConditionType::DATE => is_string($item)
                    && ($date = DateTimeImmutable::createFromFormat('!Y-m-d', $item)) !== false && $date->format('Y-m-d') === $item,
                ApprovalConditionType::INTEGER => is_int($item),
                ApprovalConditionType::BOOLEAN => is_bool($item),
                ApprovalConditionType::UUID => is_string($item) && $this->canonicalIdentifier($item),
            };
            if (! $valid) {
                throw new InvalidArgumentException('Approval condition type mismatch.');
            }
        }
    }
}
