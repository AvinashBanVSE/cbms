<?php

declare(strict_types=1);

namespace App\Shared\Configuration;

use InvalidArgumentException;

/** Definition metadata registered by the owning domain, never a user-defined executable setting. */
final readonly class SettingDefinition
{
    /**
     * @param  list<string>  $contexts
     * @param  list<bool|int|string>  $allowedValues
     */
    public function __construct(
        public string $key,
        public string $owner,
        public string $source,
        public string $type,
        public bool|int|string $default,
        public array $contexts,
        public bool $inheritable,
        public bool $overridable,
        public int $version,
        public ?int $minimum = null,
        public ?int $maximum = null,
        public string $initialCategory = 'approved-default',
        public string $authority = 'owning-domain',
        public string $acceptance = '',
        public array $allowedValues = [],
    ) {
        if (preg_match('/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)+$/D', $key) !== 1
            || $owner === '' || $source === '' || $version < 1
            || ! in_array($type, ['bool', 'int', 'string'], true)
            || $contexts === [] || count($contexts) !== count(array_unique($contexts))
            || array_diff($contexts, ['main', 'provider', 'organization', 'unit']) !== []
            || ! in_array($initialCategory, ['fixed', 'system-created', 'development-registered', 'approved-default', 'explicit', 'conditional', 'optional'], true)
            || $authority === ''
            || ($type !== 'int' && ($minimum !== null || $maximum !== null))
            || ($minimum !== null && $maximum !== null && $minimum > $maximum)) {
            throw new InvalidArgumentException('Invalid setting definition.');
        }

        $this->validate($default);
    }

    public function validate(mixed $value): bool|int|string
    {
        $valid = match ($this->type) {
            'bool' => is_bool($value),
            'int' => is_int($value) && ($this->minimum === null || $value >= $this->minimum)
                && ($this->maximum === null || $value <= $this->maximum),
            'string' => is_string($value),
            default => false,
        };

        if (! $valid || ($this->allowedValues !== [] && ! in_array($value, $this->allowedValues, true))) {
            throw new InvalidArgumentException('Invalid setting value.');
        }

        /** @var bool|int|string $value */
        return $value;
    }
}
