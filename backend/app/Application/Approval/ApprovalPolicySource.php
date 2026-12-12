<?php

declare(strict_types=1);

namespace App\Application\Approval;

enum ApprovalPolicySource: string
{
    case USER = 'user';
    case ROLE = 'role';
    case BUSINESS = 'business';
    case INHERITED = 'inherited';
}
