<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use InvalidArgumentException;

/**
 * Typed, development-defined entitlement metadata. It carries no runtime
 * value, permission, scope or executable calculation.
 */
final readonly class CommercialEntitlementDefinition
{
    public function __construct(
        public string $valueType,
        public string $unit,
        public string $context,
        public CommercialEntitlementComposition $composition,
    ) {
        if (! in_array($valueType, ['boolean', 'integer', 'decimal', 'string'], true)) {
            throw new InvalidArgumentException('Commercial entitlement value type is unavailable.');
        }
        self::identifier($unit, 'Commercial entitlement unit');
        self::identifier($context, 'Commercial entitlement context');
    }

    /** @param array<string,mixed> $value */
    public static function fromArray(array $value): self
    {
        if (array_is_list($value)
            || array_diff(array_keys($value), ['value_type', 'unit', 'context', 'composition']) !== []
            || count($value) !== 4) {
            throw new InvalidArgumentException('Commercial entitlement definition is unavailable.');
        }

        return new self(
            self::string($value['value_type'] ?? null),
            self::string($value['unit'] ?? null),
            self::string($value['context'] ?? null),
            CommercialEntitlementComposition::tryFrom(self::string($value['composition'] ?? null))
                ?? throw new InvalidArgumentException('Commercial entitlement composition is unavailable.'),
        );
    }

    /** @return array{value_type:string,unit:string,context:string,composition:string} */
    public function toArray(): array
    {
        return [
            'value_type' => $this->valueType,
            'unit' => $this->unit,
            'context' => $this->context,
            'composition' => $this->composition->value,
        ];
    }

    private static function string(mixed $value): string
    {
        if (! is_string($value)) {
            throw new InvalidArgumentException('Commercial entitlement definition is unavailable.');
        }

        return $value;
    }

    private static function identifier(string $value, string $label): void
    {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $value) !== 1) {
            throw new InvalidArgumentException($label.' is unavailable.');
        }
    }
}
