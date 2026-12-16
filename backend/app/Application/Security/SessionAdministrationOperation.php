<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Approval\ApprovalConditionOperator;
use App\Application\Approval\ApprovalConditionParameter;
use App\Application\Approval\ApprovalConditionType;
use InvalidArgumentException;

/** Administrative operations are separate from holder logout and restricted admission flows. */
enum SessionAdministrationOperation: string
{
    case RevokeSelected = 'sessions.revoke_other';
    case BulkRevoke = 'sessions.bulk_revoke';

    private const MAX_BULK_TARGETS = 16;

    public function reviewPermission(): string
    {
        return match ($this) {
            self::RevokeSelected => 'sessions.review_revoke_other',
            self::BulkRevoke => 'sessions.review_bulk_revoke',
        };
    }

    public static function fromReviewPermission(string $permission): ?self
    {
        return match ($permission) {
            'sessions.review_revoke_other' => self::RevokeSelected,
            'sessions.review_bulk_revoke' => self::BulkRevoke,
            default => null,
        };
    }

    /** @return array<string,ApprovalConditionParameter> Development-owned facts; no caller-defined parameters. */
    public function conditionParameters(): array
    {
        return ['target_count' => new ApprovalConditionParameter(ApprovalConditionType::INTEGER, [
            ApprovalConditionOperator::EQUALS, ApprovalConditionOperator::NOT_EQUALS,
            ApprovalConditionOperator::IN, ApprovalConditionOperator::NOT_IN,
            ApprovalConditionOperator::GREATER_THAN, ApprovalConditionOperator::GREATER_THAN_OR_EQUAL,
            ApprovalConditionOperator::LESS_THAN, ApprovalConditionOperator::LESS_THAN_OR_EQUAL,
        ])];
    }

    /**
     * Called by the writer only after exact authorized target records are locked and resolved.
     *
     * @return array{target_count: int}
     */
    public function conditionFacts(int $verifiedTargetCount): array
    {
        if ($verifiedTargetCount < 1 || $verifiedTargetCount > self::MAX_BULK_TARGETS || (! $this->bulk() && $verifiedTargetCount !== 1)) {
            throw new InvalidArgumentException('Session administration facts unavailable.');
        }

        return ['target_count' => $verifiedTargetCount];
    }

    public function subscriptionEntitlement(): SessionAdministrationSubscriptionEntitlement
    {
        return SessionAdministrationSubscriptionEntitlement::NotApplicable;
    }

    public function bulk(): bool
    {
        return $this === self::BulkRevoke;
    }
}
