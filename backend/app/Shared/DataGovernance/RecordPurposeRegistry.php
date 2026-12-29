<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

use InvalidArgumentException;

/** Metadata only: registration never grants read, disposal or archive authority. */
final class RecordPurposeRegistry
{
    /** @var array<string, RecordPurpose> */
    private array $purposes = [];

    /** @var array<string, string> */
    private array $tableOwners = [];

    public function register(RecordPurpose $purpose): void
    {
        if (isset($this->purposes[$purpose->code]) || $purpose->storage === ''
            || $purpose->access === '' || $purpose->acceptance === '' || $purpose->tables === []) {
            throw new InvalidArgumentException('Duplicate record purpose.');
        }
        foreach ($purpose->tables as $table) {
            if (isset($this->tableOwners[$table])
                && ! (str_starts_with($this->tableOwners[$table], 'storage.')
                    && str_starts_with($purpose->code, 'storage.'))) {
                throw new InvalidArgumentException('Duplicate record purpose table.');
            }
        }
        $this->purposes[$purpose->code] = $purpose;
        foreach ($purpose->tables as $table) {
            $this->tableOwners[$table] = $purpose->code;
        }
    }

    public function get(string $code, string $context): RecordPurpose
    {
        $purpose = $this->purposes[$code] ?? throw new InvalidArgumentException('Unknown record purpose.');
        if (! in_array($context, $purpose->contexts, true)) {
            throw new InvalidArgumentException('Inapplicable record purpose.');
        }

        return $purpose;
    }

    /** @return list<RecordPurpose> */
    public function all(): array
    {
        return array_values($this->purposes);
    }

    /** @return list<string> */
    public function tables(): array
    {
        return array_keys($this->tableOwners);
    }
}
