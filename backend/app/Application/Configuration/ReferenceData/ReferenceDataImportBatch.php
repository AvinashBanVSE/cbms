<?php

declare(strict_types=1);

namespace App\Application\Configuration\ReferenceData;

use InvalidArgumentException;
use JsonException;

/**
 * Immutable, provenance-bound import material for shared Indian reference data.
 * No record is persisted or made authoritative by constructing this value.
 *
 * @see Documentation/Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md §6B.5
 * @see Documentation/Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md §6B.7
 */
final readonly class ReferenceDataImportBatch
{
    /** @var list<ReferenceDataImportRecord> */
    public array $records;

    /** @param array<array-key,mixed> $records */
    public function __construct(
        public string $dataset,
        public int $version,
        public string $sourceReference,
        public string $sourceDigest,
        array $records,
    ) {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $dataset) !== 1 || $version < 1
            || $sourceReference === '' || trim($sourceReference) !== $sourceReference
            || mb_strlen($sourceReference) > 250 || preg_match('/[\r\n\x00]/', $sourceReference) === 1
            || preg_match('/^[a-f0-9]{64}$/D', $sourceDigest) !== 1
            || ! array_is_list($records) || $records === []) {
            throw new InvalidArgumentException('Reference-data import batch is unavailable.');
        }

        $codes = [];
        /** @var list<ReferenceDataImportRecord> $validatedRecords */
        $validatedRecords = [];
        foreach ($records as $record) {
            if (! $record instanceof ReferenceDataImportRecord || $record->dataset !== $dataset
                || isset($codes[$record->code])) {
                throw new InvalidArgumentException('Reference-data import batch is unavailable.');
            }
            $codes[$record->code] = true;
            $validatedRecords[] = $record;
        }
        $this->assertNoParentCycle($validatedRecords);
        $this->records = $validatedRecords;
    }

    /** @return list<array{dataset:string,code:string,label:string,parent_code:?string}> */
    public function recordsAsArray(): array
    {
        return array_map(static fn (ReferenceDataImportRecord $record): array => $record->toArray(), $this->records);
    }

    /** @return array{dataset:string,version:int,source_reference:string,source_digest:string,records:list<array{dataset:string,code:string,label:string,parent_code:?string}>} */
    public function toArray(): array
    {
        return [
            'dataset' => $this->dataset,
            'version' => $this->version,
            'source_reference' => $this->sourceReference,
            'source_digest' => $this->sourceDigest,
            'records' => $this->recordsAsArray(),
        ];
    }

    public function canonicalJson(): string
    {
        $records = $this->recordsAsArray();
        usort($records, static fn (array $left, array $right): int => $left['code'] <=> $right['code']);
        try {
            return json_encode([
                'dataset' => $this->dataset,
                'version' => $this->version,
                'source_reference' => $this->sourceReference,
                'source_digest' => $this->sourceDigest,
                'records' => $records,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Reference-data import batch is unavailable.', previous: $exception);
        }
    }

    public function canonicalDigest(): string
    {
        return hash('sha256', $this->canonicalJson());
    }

    /** @param list<ReferenceDataImportRecord> $records */
    private function assertNoParentCycle(array $records): void
    {
        /** @var array<string,?string> $parents */
        $parents = [];
        foreach ($records as $record) {
            $parents[$record->code] = $record->parentCode;
        }
        foreach ($parents as $code => $_parent) {
            $visited = [];
            $current = $code;
            while (array_key_exists($current, $parents)) {
                if (isset($visited[$current])) {
                    throw new InvalidArgumentException('Reference-data import contains a parent cycle.');
                }
                $visited[$current] = true;
                $parent = $parents[$current];
                if ($parent === null) {
                    break;
                }
                $current = $parent;
            }
        }
    }
}
