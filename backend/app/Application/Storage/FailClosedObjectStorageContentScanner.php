<?php

declare(strict_types=1);

namespace App\Application\Storage;

use InvalidArgumentException;

/** No object becomes available until an independently qualified scanner is bound. */
final class FailClosedObjectStorageContentScanner implements ObjectStorageContentScanner
{
    public function scan(
        ObjectStorageReference $reference,
        ObjectStorageFileName $fileName,
        string $declaredMediaType,
        int $contentLength,
        string $sha256,
    ): ObjectStorageContentScanResult {
        throw new InvalidArgumentException('Object storage content validation unavailable.');
    }
}
