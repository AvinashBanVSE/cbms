<?php

declare(strict_types=1);

namespace App\Application\Installation;

/** Exact protected-console purposes; arbitrary caller-supplied purpose strings are not admissible. */
enum ProtectedConsolePurpose: string
{
    case MainPortalInstallation = 'main-portal-installation';
    case ExistingOwnerRecovery = 'existing-owner-recovery';
    case ProtectedOwnerCodeHandover = 'protected-owner-code-handover';
    case EmergencySessionRevocation = 'emergency-session-revocation';
    case MainPortalSetupOverview = 'main-portal-setup-overview';
}
