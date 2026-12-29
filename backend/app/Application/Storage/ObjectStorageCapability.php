<?php

declare(strict_types=1);

/**
 * Capabilities an object-storage adapter must declare before a caller can use
 * the corresponding operation. A capability is not evidence that the adapter
 * or destination has been qualified for live use.
 */

namespace App\Application\Storage;

enum ObjectStorageCapability: string
{
    case Create = 'create';
    case Retrieve = 'retrieve';
    case VersionIdentification = 'version_identification';
    case Integrity = 'integrity';
    case Encryption = 'encryption';
    case LifecycleRestrictions = 'lifecycle_restrictions';
    case RetentionHold = 'retention_hold';
    case Delete = 'delete';
    case OutcomeReconciliation = 'outcome_reconciliation';
}
