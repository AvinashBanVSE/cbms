<?php

declare(strict_types=1);

namespace App\Shared\Identity;

use Illuminate\Support\Str;
use InvalidArgumentException;

/** UUID v7 identity; a valid identifier is never proof of access to its target. */
final readonly class CanonicalIdentifier
{
    private function __construct(public string $value)
    {
    }

    public static function fromString(string $value): self
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Invalid canonical identifier.');
        }

        return new self($value);
    }

    public static function generate(): self
    {
        return self::fromString((string) Str::uuid7());
    }
}
