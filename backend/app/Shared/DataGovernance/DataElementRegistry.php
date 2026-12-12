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

    /** @var array<string, string> Development-owned Resource minimums. */
    private array $resources = [];

    /** @var array<string, array<string, string>> Exact Record minimums; never inherited by peers. */
    private array $records = [];

    public function registerResource(string $resource, string $classification): void
    {
        if (preg_match('/^[a-z][a-z0-9_.]*$/D', $resource) !== 1
            || ! in_array($classification, ['normal', 'sensitive'], true) || isset($this->resources[$resource])) {
            throw new InvalidArgumentException('Invalid or duplicate Resource classification.');
        }
        $this->resources[$resource] = $classification;
    }

    public function registerRecord(string $resource, string $record, string $classification): void
    {
        if (! isset($this->resources[$resource]) || trim($record) === ''
            || ! in_array($classification, ['normal', 'sensitive'], true)
            || isset($this->records[$resource][$record])) {
            throw new InvalidArgumentException('Invalid or duplicate Record classification.');
        }
        $this->records[$resource][$record] = $classification;
    }

    /** @return list<string> */
    public function boundaries(string $resource, ?string $record = null): array
    {
        $resourceBoundary = $this->resources[$resource]
            ?? throw new InvalidArgumentException('Resource classification is unregistered.');
        if ($record === null && isset($this->records[$resource])) {
            throw new InvalidArgumentException('Record classification requires an exact Record.');
        }
        if ($record !== null && trim($record) === '') {
            throw new InvalidArgumentException('Record identity is invalid.');
        }

        return $record === null || ! isset($this->records[$resource][$record])
            ? [$resourceBoundary] : [$resourceBoundary, $this->records[$resource][$record]];
    }

    /** @return list<string> Resource-only boundary for a Resource-wide policy change. */
    public function resourceBoundary(string $resource): array
    {
        return [$this->resources[$resource]
            ?? throw new InvalidArgumentException('Resource classification is unregistered.')];
    }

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
