<?php

declare(strict_types=1);

namespace App\Application\Approval;

enum ApprovalDecision: string
{
    case APPROVE = 'approve';
    case REJECT = 'reject';
}
