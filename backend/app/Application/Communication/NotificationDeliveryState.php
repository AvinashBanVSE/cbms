<?php

declare(strict_types=1);

namespace App\Application\Communication;

enum NotificationDeliveryState: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case AwaitingEvidence = 'awaiting_evidence';
    case Completed = 'completed';
    case Suppressed = 'suppressed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case Failed = 'failed';

    public function allowsTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Pending => [self::Processing, self::Suppressed, self::Cancelled, self::Expired],
            self::Processing => [self::Pending, self::AwaitingEvidence, self::Completed,
                self::Suppressed, self::Cancelled, self::Expired, self::Failed],
            self::AwaitingEvidence => [self::Pending, self::Completed, self::Suppressed,
                self::Cancelled, self::Expired, self::Failed],
            self::Completed, self::Suppressed, self::Cancelled, self::Expired, self::Failed => [],
        }, true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Completed, self::Suppressed, self::Cancelled, self::Expired, self::Failed], true);
    }

    public function allowsClaim(): bool
    {
        return $this === self::Pending;
    }

    public function allowsDispatchPreparation(): bool
    {
        return $this === self::Processing;
    }
}
