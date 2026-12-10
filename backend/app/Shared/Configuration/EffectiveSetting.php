<?php

declare(strict_types=1);

namespace App\Shared\Configuration;

use InvalidArgumentException;

/** Immutable resolved value; the source and effective version travel with it. */
final readonly class EffectiveSetting
{
    public function __construct(
        public string $key,
        public bool|int|string $value,
        public string $source,
        public int $definitionVersion,
        public int $valueVersion,
    ) {
        if ($key === '' || ! in_array($source, ['default', 'inherited', 'override'], true)
            || $definitionVersion < 1 || $valueVersion < 1) {
            throw new InvalidArgumentException('Invalid effective setting.');
        }
    }
}
