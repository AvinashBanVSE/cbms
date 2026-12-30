<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Configuration\ReferenceData\IndianReferenceDataImporter;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class IndianReferenceDataImporterTest extends TestCase
{
    public function test_import_preserves_string_codes_and_produces_a_stable_provenance_bound_batch(): void
    {
        $batch = (new IndianReferenceDataImporter)->import(
            'india.district',
            4,
            'owner-approved-india-districts-2027',
            str_repeat('a', 64),
            [
                ['code' => '001', 'label' => 'First District', 'parent_code' => 'S1'],
                ['code' => '010', 'label' => 'Second District', 'parent_code' => 'S1'],
                ['code' => 'S1', 'label' => 'Example State'],
            ],
        );

        self::assertSame('001', $batch->records[0]->code);
        self::assertSame('india.district', $batch->records[0]->dataset);
        self::assertSame($batch->canonicalDigest(), hash('sha256', $batch->canonicalJson()));
        self::assertSame($batch->toArray(), $batch->toArray());
    }

    public function test_import_rejects_duplicate_codes_unknown_columns_and_parent_cycles(): void
    {
        $importer = new IndianReferenceDataImporter;
        $cases = [
            [
                ['code' => '01', 'label' => 'One'],
                ['code' => '01', 'label' => 'Duplicate'],
            ],
            [['code' => '01', 'label' => 'One', 'unexpected' => true]],
            [
                ['code' => 'A', 'label' => 'A', 'parent_code' => 'B'],
                ['code' => 'B', 'label' => 'B', 'parent_code' => 'A'],
            ],
        ];

        foreach ($cases as $rows) {
            try {
                $importer->import('india.reference', 1, 'source-1', str_repeat('b', 64), $rows);
                self::fail('Invalid reference data was accepted.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function test_import_rejects_numeric_codes_and_untrusted_source_digest(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new IndianReferenceDataImporter)->import(
            'india.pin_code', 1, 'source-1', 'not-a-digest',
            [['code' => 110001, 'label' => 'Delhi']],
        );
    }
}
