<?php

declare(strict_types=1);

namespace App\Application\Approval;

use InvalidArgumentException;

/** Exact eight-state request transition graph; execution uncertainty is not a request state. */
final class ApprovalRequestLifecycle
{
    public static function canTransition(ApprovalRequestState $from, ApprovalRequestState $to): bool
    {
        return match ($from) {
            ApprovalRequestState::PENDING => $to === ApprovalRequestState::APPROVED || $to === ApprovalRequestState::REJECTED
                || $to === ApprovalRequestState::WITHDRAWN || $to === ApprovalRequestState::EXPIRED || $to === ApprovalRequestState::INVALIDATED,
            ApprovalRequestState::APPROVED => $to === ApprovalRequestState::COMPLETED || $to === ApprovalRequestState::WITHDRAWN
                || $to === ApprovalRequestState::EXPIRED || $to === ApprovalRequestState::INVALIDATED || $to === ApprovalRequestState::EXECUTION_FAILED,
            default => false,
        };
    }

    public static function transition(ApprovalRequestState $from, ApprovalRequestState $to): ApprovalRequestState
    {
        if (! self::canTransition($from, $to)) {
            throw new InvalidArgumentException('Approval request transition is unavailable.');
        }

        return $to;
    }

    public static function canDecide(ApprovalRequestState $state): bool
    {
        return $state === ApprovalRequestState::PENDING;
    }

    public static function canWithdraw(ApprovalRequestState $state): bool
    {
        return in_array($state, [ApprovalRequestState::PENDING, ApprovalRequestState::APPROVED], true);
    }

    public static function canExecute(ApprovalRequestState $state): bool
    {
        return $state === ApprovalRequestState::APPROVED;
    }

    public static function canView(ApprovalRequestState $state): bool
    {
        return true;
    }
}
