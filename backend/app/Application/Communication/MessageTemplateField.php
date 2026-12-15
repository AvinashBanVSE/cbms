<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/** A development-registered content field; it does not establish disclosure authority. */
final readonly class MessageTemplateField
{
    public function __construct(
        public string $identity,
        public string $type,
        public bool $required,
        public bool $sensitive = false,
        public bool $allowEmpty = false,
    ) {
        if (preg_match('/^[a-z][a-z0-9_.]{0,99}$/D', $identity) !== 1
            || ! in_array($type, ['boolean', 'integer', 'string'], true)) {
            throw new InvalidArgumentException('Message content field contract is unavailable.');
        }
    }

    public function accepts(mixed $value): bool
    {
        $accepted = match ($this->type) {
            'boolean' => is_bool($value),
            'integer' => is_int($value),
            'string' => is_string($value),
            default => false,
        };

        return $accepted && ! (is_string($value) && $value === '' && ! $this->allowEmpty);
    }

    public function render(mixed $value): string
    {
        if (! $this->accepts($value)) {
            throw new InvalidArgumentException('Message content field is invalid.');
        }

        return match ($this->type) {
            'boolean' => $value === true ? 'true' : 'false',
            'integer' => is_int($value) ? (string) $value : throw new InvalidArgumentException('Message content field is invalid.'),
            'string' => is_string($value) ? $value : throw new InvalidArgumentException('Message content field is invalid.'),
            default => throw new InvalidArgumentException('Message content field is invalid.'),
        };
    }
}
