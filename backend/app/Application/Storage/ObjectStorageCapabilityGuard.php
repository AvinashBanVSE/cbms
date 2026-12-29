<?php

declare(strict_types=1);

namespace App\Application\Storage;

use InvalidArgumentException;

/** Central fail-closed gate for unsupported storage operations. */
final class ObjectStorageCapabilityGuard
{
    /**
     * @param  list<ObjectStorageCapability>  $required
     */
    public function require(ObjectStorageAdapterDefinition $definition, array $required): void
    {
        if ($required === [] || ! array_is_list($required)) {
            throw new InvalidArgumentException('Object storage capability requirement unavailable.');
        }
        foreach ($required as $capability) {
            if (! $capability instanceof ObjectStorageCapability
                || ! $definition->supports($capability)) {
                throw new InvalidArgumentException('Required object storage capability unavailable.');
            }
        }
    }
}
