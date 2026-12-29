<?php

declare(strict_types=1);

namespace App\Shared\Database;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Typed access to rows returned by the query builder.
 *
 * Query-builder rows are runtime stdClass values whose properties are not
 * visible to static analysis.  This boundary validates the actual column
 * shape before application code consumes a value.
 */
final class DatabaseRow
{
    public static function value(object $row, string $column): mixed
    {
        $values = get_object_vars($row);
        if (! array_key_exists($column, $values)) {
            throw new InvalidArgumentException("Database row column {$column} is unavailable.");
        }

        return $values[$column];
    }

    public static function string(object $row, string $column): string
    {
        $value = self::value($row, $column);
        if (! is_string($value) || $value === '') {
            throw new InvalidArgumentException("Database row column {$column} is not a non-empty string.");
        }

        return $value;
    }

    public static function nullableString(object $row, string $column): ?string
    {
        $value = self::value($row, $column);
        if ($value !== null && ! is_string($value)) {
            throw new InvalidArgumentException("Database row column {$column} is not a string or null.");
        }

        return $value;
    }

    public static function integer(object $row, string $column): int
    {
        return self::integerValue(self::value($row, $column), $column);
    }

    public static function integerValue(mixed $value, string $label): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^-?[0-9]+$/D', $value) === 1) {
            return (int) $value;
        }

        throw new InvalidArgumentException("Database value {$label} is not an integer.");
    }

    public static function nullableInteger(object $row, string $column): ?int
    {
        $value = self::value($row, $column);
        if ($value === null) {
            return null;
        }
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^-?[0-9]+$/D', $value) === 1) {
            return (int) $value;
        }

        throw new InvalidArgumentException("Database row column {$column} is not an integer or null.");
    }

    public static function boolean(object $row, string $column): bool
    {
        $value = self::value($row, $column);
        if (is_bool($value)) {
            return $value;
        }
        if ($value === 0 || $value === '0') {
            return false;
        }
        if ($value === 1 || $value === '1') {
            return true;
        }

        throw new InvalidArgumentException("Database row column {$column} is not a boolean.");
    }

    /** Compare persisted timestamps at the precision used by the query builder. */
    public static function sameTimestamp(string $stored, DateTimeInterface $expected): bool
    {
        try {
            return CarbonImmutable::parse($stored)->setMicrosecond(0)->equalTo(
                CarbonImmutable::instance($expected)->setMicrosecond(0),
            );
        } catch (\Throwable) {
            return false;
        }
    }
}
