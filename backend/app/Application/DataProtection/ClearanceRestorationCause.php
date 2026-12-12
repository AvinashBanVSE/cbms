<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

enum ClearanceRestorationCause: string
{
    case ExplicitClearanceSuspension = 'explicit_clearance_suspension';
    case AccountRestored = 'account_restored';
    case RoleReactivated = 'role_reactivated';
    case RoleAssignmentRestored = 'role_assignment_restored';
    case ScopeRegranted = 'scope_regranted';
    case TargetRestored = 'target_restored';
    case PermissionRestored = 'permission_restored';
    case BusinessRestored = 'business_restored';
    case PermissionFreezeReactivated = 'permission_freeze_reactivated';

    public function requiresDurableReview(): bool
    {
        return $this !== self::ExplicitClearanceSuspension;
    }
}
