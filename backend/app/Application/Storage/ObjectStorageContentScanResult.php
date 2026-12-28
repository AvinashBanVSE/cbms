<?php

declare(strict_types=1);

namespace App\Application\Storage;

use InvalidArgumentException;

/** Non-secret scanner outcome; raw content and scanner payloads are excluded. */
final readonly class ObjectStorageContentScanResult
{
    public function __construct(
        public ObjectStorageContentScanState $state,
        public string $evidenceReference,
        public string $reasonCode,
    ) {
        if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $evidenceReference) !== 1
            || preg_match('/^[a-z][a-z0-9_.-]{1,99}$/D', $reasonCode) !== 1) {
            throw new InvalidArgumentException('Object storage scan result unavailable.');
        }
    }
}
