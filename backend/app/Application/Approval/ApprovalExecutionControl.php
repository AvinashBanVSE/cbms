<?php

declare(strict_types=1);

namespace App\Application\Approval;

enum ApprovalExecutionControl: string
{
    case READY = 'ready';
    case UNCERTAIN = 'uncertain';
    case INTEGRITY_INCIDENT = 'integrity_incident';
    case RECONCILED = 'reconciled';
}
