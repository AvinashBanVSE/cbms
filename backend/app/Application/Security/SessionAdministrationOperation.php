<?php

declare(strict_types=1);

namespace App\Application\Security;

/** Administrative operations are separate from holder logout and restricted admission flows. */
enum SessionAdministrationOperation: string
{
    case RevokeSelected = 'sessions.revoke_other';
    case BulkRevoke = 'sessions.bulk_revoke';

    public function subscriptionEntitlement(): SessionAdministrationSubscriptionEntitlement
    {
        return SessionAdministrationSubscriptionEntitlement::NotApplicable;
    }

    public function bulk(): bool
    {
        return $this === self::BulkRevoke;
    }
}
