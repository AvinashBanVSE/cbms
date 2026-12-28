<?php

declare(strict_types=1);

namespace App\Application\Storage;

/**
 * Provider-neutral content-validation boundary. Implementations must inspect
 * actual content, type, size, filename and malware evidence; client flags are
 * not accepted as scan results.
 */
interface ObjectStorageContentScanner
{
    public function scan(
        ObjectStorageReference $reference,
        ObjectStorageFileName $fileName,
        string $declaredMediaType,
        int $contentLength,
        string $sha256,
    ): ObjectStorageContentScanResult;
}
