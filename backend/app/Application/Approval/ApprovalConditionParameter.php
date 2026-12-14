<?php

declare(strict_types=1);

namespace App\Application\Approval;

use InvalidArgumentException;

/** Server-owned semantic definition for one condition parameter of a registered operation. */
final readonly class ApprovalConditionParameter
{
    /** @param list<ApprovalConditionOperator> $operators
     * @param  list<string>  $enumValues
     */
    public function __construct(
        public ApprovalConditionType $type,
        public array $operators,
        public array $enumValues = [],
    ) {
        if ($operators === [] || count(array_unique($operators, SORT_REGULAR)) !== count($operators)) {
            throw new InvalidArgumentException('Invalid registered approval condition parameter.');
        }
        foreach ($operators as $operator) {
            if (in_array($operator, [ApprovalConditionOperator::GREATER_THAN, ApprovalConditionOperator::GREATER_THAN_OR_EQUAL,
                ApprovalConditionOperator::LESS_THAN, ApprovalConditionOperator::LESS_THAN_OR_EQUAL], true)
                && ! in_array($type, [ApprovalConditionType::INTEGER, ApprovalConditionType::DATE], true)) {
                throw new InvalidArgumentException('Invalid registered approval condition parameter.');
            }
        }
        if (($type === ApprovalConditionType::ENUM) !== ($enumValues !== [])
            || count(array_unique($enumValues)) !== count($enumValues)) {
            throw new InvalidArgumentException('Invalid registered approval condition parameter.');
        }
        foreach ($enumValues as $value) {
            if ($value === '') {
                throw new InvalidArgumentException('Invalid registered approval condition parameter.');
            }
        }
    }
}
