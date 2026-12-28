<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Storage\DatabaseObjectStorageUsageReader;
use App\Application\Storage\FailClosedObjectStorageLogicalDatabaseUsageReader;
use App\Application\Storage\ObjectStorageLogicalDatabaseUsageReader;
use App\Application\Storage\ObjectStorageLogicalFileUsageReader;
use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DatabaseObjectStorageUsageReaderTest extends TestCase
{
    public function test_combined_usage_requires_independent_file_and_database_attribution(): void
    {
        $context = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $reader = new DatabaseObjectStorageUsageReader(
            new class implements ObjectStorageLogicalFileUsageReader
            {
                public function forContext(CanonicalIdentifier $context, CanonicalIdentifier $actor, string $reason): int
                {
                    return 12;
                }
            },
            new class implements ObjectStorageLogicalDatabaseUsageReader
            {
                public function forContext(CanonicalIdentifier $context, CanonicalIdentifier $actor, string $reason): int
                {
                    return 30;
                }
            },
        );

        $snapshot = $reader->forContext($context, $actor, 'read attributable storage usage');

        self::assertSame(12, $snapshot->logicalFileBytes);
        self::assertSame(30, $snapshot->logicalDatabaseBytes);
        self::assertSame(42, $snapshot->totalLogicalBytes());
    }

    public function test_default_database_attribution_keeps_combined_usage_fail_closed(): void
    {
        $reader = new DatabaseObjectStorageUsageReader(
            new class implements ObjectStorageLogicalFileUsageReader
            {
                public function forContext(CanonicalIdentifier $context, CanonicalIdentifier $actor, string $reason): int
                {
                    return 12;
                }
            },
            new FailClosedObjectStorageLogicalDatabaseUsageReader(),
        );

        $this->expectException(InvalidArgumentException::class);
        $reader->forContext(CanonicalIdentifier::generate(), CanonicalIdentifier::generate(),
            'read unavailable database usage');
    }
}
