<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use InvalidArgumentException;

/**
 * Typed capacity catalogue identity. It binds later measurement and
 * reservation implementations without assigning a limit or granting access.
 */
final readonly class CommercialCapacityDefinition
{
    /** @var list<string> */
    public array $restrictionReferences;

    /** @param list<string> $restrictionReferences */
    public function __construct(
        public CommercialCapacityKind $kind,
        public string $measurementReference,
        public string $reservationReference,
        array $restrictionReferences,
    ) {
        self::identifier($measurementReference, 'Commercial capacity measurement reference');
        self::identifier($reservationReference, 'Commercial capacity reservation reference');
        $this->restrictionReferences = self::references($restrictionReferences);
    }

    /** @param array<string,mixed> $value */
    public static function fromArray(array $value): self
    {
        $keys = ['kind', 'measurement_reference', 'reservation_reference', 'restriction_references'];
        if (array_is_list($value) || array_diff(array_keys($value), $keys) !== [] || count($value) !== count($keys)
            || ! is_string($value['kind'] ?? null) || ! is_string($value['measurement_reference'] ?? null)
            || ! is_string($value['reservation_reference'] ?? null) || ! is_array($value['restriction_references'] ?? null)) {
            throw new InvalidArgumentException('Commercial capacity definition is unavailable.');
        }
        $kind = CommercialCapacityKind::tryFrom($value['kind']);
        if ($kind === null) {
            throw new InvalidArgumentException('Commercial capacity kind is unavailable.');
        }

        return new self($kind, $value['measurement_reference'], $value['reservation_reference'],
            $value['restriction_references']);
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'measurement_reference' => $this->measurementReference,
            'reservation_reference' => $this->reservationReference,
            'restriction_references' => $this->restrictionReferences,
        ];
    }

    private static function identifier(string $value, string $label): void
    {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $value) !== 1) {
            throw new InvalidArgumentException($label.' is unavailable.');
        }
    }

    /** @param array<array-key,mixed> $values
     * @return list<string>
     */
    private static function references(array $values): array
    {
        if (! array_is_list($values)) {
            throw new InvalidArgumentException('Commercial capacity restrictions are unavailable.');
        }
        $result = [];
        foreach ($values as $value) {
            if (! is_string($value)) {
                throw new InvalidArgumentException('Commercial capacity restrictions are unavailable.');
            }
            self::identifier($value, 'Commercial capacity restriction reference');
            $result[] = $value;
        }
        $result = array_values(array_unique($result));
        sort($result);

        return $result;
    }
}
