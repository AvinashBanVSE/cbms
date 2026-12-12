<?php

declare(strict_types=1);

namespace App\Application\Approval;

enum ApprovalRequestState: string
{
    case PENDING = 'pending';
    case APPROVED = 'approved';
    case COMPLETED = 'completed';
    case REJECTED = 'rejected';
    case WITHDRAWN = 'withdrawn';
    case EXPIRED = 'expired';
    case INVALIDATED = 'invalidated';
    case EXECUTION_FAILED = 'execution_failed';

    public function isTerminal(): bool
    {
        return in_array($this, [self::COMPLETED, self::REJECTED, self::WITHDRAWN, self::EXPIRED, self::INVALIDATED, self::EXECUTION_FAILED], true);
    }
}
