<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

use InvalidArgumentException;

/** Development-owned semantic catalogue. Technical column names are deliberately not identities. */
final class DataElementRegistry
{
    /** @var array<string, DataElement> */
    private array $elements = [];

    public function register(DataElement $element): void
    {
        $key = $element->resource.'.'.$element->field;
        if (isset($this->elements[$key])) {
            throw new InvalidArgumentException('Data element identity already registered.');
        }
        $this->elements[$key] = $element;
    }

    public function get(string $resource, string $field): DataElement
    {
        return $this->elements[$resource.'.'.$field]
            ?? throw new InvalidArgumentException('Data element is unclassified.');
    }

    /** @return list<DataElement> */
    public function all(): array
    {
        return array_values($this->elements);
    }
}
