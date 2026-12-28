<?php

declare(strict_types=1);

namespace App\Application\Storage;

use InvalidArgumentException;

/** Canonical base filename; it is never a path, URL or executable locator. */
final readonly class ObjectStorageFileName
{
    private function __construct(public string $value) {}

    public static function fromString(string $value): self
    {
        if ($value === '' || $value !== trim($value) || strlen($value) > 255
            || str_contains($value, '/') || str_contains($value, '\\')
            || str_contains($value, "\0") || preg_match('/[\x00-\x1F\x7F]/', $value) === 1
            || $value === '.' || $value === '..') {
            throw new InvalidArgumentException('Object storage filename unavailable.');
        }

        return new self($value);
    }
}
