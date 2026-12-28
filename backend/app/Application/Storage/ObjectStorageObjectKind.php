<?php

declare(strict_types=1);

namespace App\Application\Storage;

/**
 * Logical placement kinds from the storage governance contract. These are not
 * physical paths and do not grant access to an object.
 */
enum ObjectStorageObjectKind: string
{
    case Original = 'original';
    case Replica = 'replica';
    case Temporary = 'temporary';
    case Archive = 'archive';
    case Migrated = 'migrated';
}
