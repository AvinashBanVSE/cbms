<?php

declare(strict_types=1);

namespace App\Application\Storage;

use InvalidArgumentException;

/**
 * Logical, customer-attributable usage only. Provider overhead, replicas,
 * queues, backups and other infrastructure metrics are deliberately absent.
 */
final readonly class ObjectStorageUsageSnapshot
{
    public function __construct(
        public int $logicalFileBytes,
        public int $logicalDatabaseBytes,
    ) {
        if ($logicalFileBytes < 0 || $logicalDatabaseBytes < 0) {
            throw new InvalidArgumentException('Object storage usage unavailable.');
        }
    }

    public function totalLogicalBytes(): int
    {
        if (PHP_INT_MAX - $this->logicalFileBytes < $this->logicalDatabaseBytes) {
            throw new InvalidArgumentException('Object storage usage exceeds the supported range.');
        }

        return $this->logicalFileBytes + $this->logicalDatabaseBytes;
    }
}
