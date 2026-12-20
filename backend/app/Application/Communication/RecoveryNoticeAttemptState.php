<?php

declare(strict_types=1);

namespace App\Application\Communication;

enum RecoveryNoticeAttemptState: string
{
    case Prepared = 'prepared';
    case Dispatching = 'dispatching';
    case AwaitingEvidence = 'awaiting_evidence';
    case Closed = 'closed';
    case Cancelled = 'cancelled';
}
