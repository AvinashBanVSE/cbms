<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

use InvalidArgumentException;

/** Development-owned semantic catalogue. Technical column names are deliberately not identities. */
final class DataElementRegistry
{
    /** @var array<string, DataElement> */
    private array $elements = [];

    /** @var array<string, DataElement> */
    private array $identities = [];

    public function register(DataElement $element): void
    {
        $key = $element->resource.'.'.$element->field;
        if (isset($this->elements[$key]) || isset($this->identities[$element->identity])) {
            throw new InvalidArgumentException('Data element identity already registered.');
        }
        $this->elements[$key] = $element;
        $this->identities[$element->identity] = $element;
    }

    public function getByIdentity(string $identity): DataElement
    {
        return $this->identities[$identity]
            ?? throw new InvalidArgumentException('Data element identity is unregistered.');
    }

    public function get(string $resource, string $field): DataElement
    {
        return $this->elements[$resource.'.'.$field]
            ?? throw new InvalidArgumentException('Data element is unclassified.');
    }

    /** @return list<string> Stable IDs of explicitly eligible elements for one registered Resource/Operation. */
    public function clearanceSelection(string $resource, string $operation): array
    {
        $ids = [];
        foreach ($this->elements as $element) {
            if ($element->resource === $resource && ! $element->nonDisclosable
                && in_array($operation, $element->clearanceOperations, true)) {
                $ids[] = $element->identity;
            }
        }
        sort($ids);

        return $ids;
    }

    /** @return list<DataElement> */
    public function all(): array
    {
        return array_values($this->elements);
    }
}
