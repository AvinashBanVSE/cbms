<?php

declare(strict_types=1);

namespace App\Application\Communication;

enum RecoveryNoticeDeliveryState: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case AwaitingEvidence = 'awaiting_evidence';
    case Completed = 'completed';
    case Suppressed = 'suppressed';
    case Failed = 'failed';
}
