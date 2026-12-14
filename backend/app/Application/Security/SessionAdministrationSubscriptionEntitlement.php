<?php

declare(strict_types=1);

namespace App\Application\Security;

/** Commercial subscription entitlement does not apply to these core account-security operations. */
enum SessionAdministrationSubscriptionEntitlement: string
{
    case NotApplicable = 'not_applicable';
}
