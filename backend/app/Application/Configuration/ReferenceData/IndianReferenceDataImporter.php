<?php

declare(strict_types=1);

namespace App\Application\Configuration\ReferenceData;

use InvalidArgumentException;

/**
 * Validates untrusted rows into an immutable shared-reference import batch.
 * It intentionally has no persistence side effect and loads no real dataset.
 *
 * @see Documentation/Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md §6B.2
 * @see Documentation/Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md §6B.3(D)-(E)
 * @see Documentation/Normative/Master/CBM_MASTER_BUSINESS_AND_ARCHITECTURE_DECISIONS..md §6B.7
 */
final class IndianReferenceDataImporter
{
    /**
     * @param  array<array-key,mixed>  $rows
     */
    public function import(
        string $dataset,
        int $version,
        string $sourceReference,
        string $sourceDigest,
        array $rows,
    ): ReferenceDataImportBatch {
        if (! array_is_list($rows) || $rows === []) {
            throw new InvalidArgumentException('Reference-data import rows are unavailable.');
        }

        $records = [];
        foreach ($rows as $row) {
            if (! is_array($row) || array_is_list($row) || ! isset($row['code'], $row['label'])
                || ! is_string($row['code']) || ! is_string($row['label'])
                || (array_key_exists('parent_code', $row)
                    && $row['parent_code'] !== null && ! is_string($row['parent_code']))
                || array_diff(array_keys($row), ['code', 'label', 'parent_code']) !== []) {
                throw new InvalidArgumentException('Reference-data import row is unavailable.');
            }
            $parentCode = $row['parent_code'] ?? null;
            if ($parentCode !== null && ! is_string($parentCode)) {
                throw new InvalidArgumentException('Reference-data import row is unavailable.');
            }
            $records[] = new ReferenceDataImportRecord(
                $dataset,
                $row['code'],
                $row['label'],
                $parentCode,
            );
        }

        return new ReferenceDataImportBatch($dataset, $version, $sourceReference, $sourceDigest, $records);
    }
}
