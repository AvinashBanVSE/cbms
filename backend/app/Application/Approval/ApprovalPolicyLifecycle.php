<?php

declare(strict_types=1);

namespace App\Application\Approval;

use InvalidArgumentException;

/** Exact three-state policy transition matrix; archived is terminal. */
final class ApprovalPolicyLifecycle
{
    public static function canTransition(ApprovalPolicyState $from, ApprovalPolicyState $to): bool
    {
        return match ($from) {
            ApprovalPolicyState::ACTIVE => $to === ApprovalPolicyState::INACTIVE || $to === ApprovalPolicyState::ARCHIVED,
            ApprovalPolicyState::INACTIVE => $to === ApprovalPolicyState::ACTIVE || $to === ApprovalPolicyState::ARCHIVED,
            ApprovalPolicyState::ARCHIVED => false,
        };
    }

    public static function transition(ApprovalPolicyState $from, ApprovalPolicyState $to): ApprovalPolicyState
    {
        if (! self::canTransition($from, $to)) {
            throw new InvalidArgumentException('Approval policy transition is unavailable.');
        }

        return $to;
    }

    public static function canResolve(ApprovalPolicyState $state): bool
    {
        return $state === ApprovalPolicyState::ACTIVE;
    }

    public static function canModify(ApprovalPolicyState $state): bool
    {
        return in_array($state, [ApprovalPolicyState::ACTIVE, ApprovalPolicyState::INACTIVE], true);
    }

    public static function canView(ApprovalPolicyState $state): bool
    {
        return true;
    }
}
