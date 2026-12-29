<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Storage\DatabaseObjectStorageLogicalDatabaseUsageReader;
use App\Application\Storage\ObjectStorageLogicalDatabaseUsageEvidence;
use App\Application\Storage\ObjectStorageLogicalDatabaseUsageEvidenceProvider;
use App\Application\Storage\ObjectStorageUsageAccessAuthorizer;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DatabaseObjectStorageLogicalDatabaseUsageReaderTest extends TestCase
{
    public function test_returns_only_exact_context_bound_logical_measurement_evidence(): void
    {
        $context = CanonicalIdentifier::generate();
        $reader = new DatabaseObjectStorageLogicalDatabaseUsageReader(
            new class($context) implements ObjectStorageLogicalDatabaseUsageEvidenceProvider
            {
                public function __construct(private readonly CanonicalIdentifier $context) {}

                public function evidenceForContext(CanonicalIdentifier $context, CanonicalIdentifier $actor, string $reason): ObjectStorageLogicalDatabaseUsageEvidence
                {
                    return new ObjectStorageLogicalDatabaseUsageEvidence(
                        $this->context, CanonicalIdentifier::generate(), 'logical-db.policy', 1, 4096,
                        'isolated.logical-db.source', CanonicalIdentifier::generate(), CarbonImmutable::now(),
                    );
                }
            },
            new class implements ObjectStorageUsageAccessAuthorizer
            {
                public function authorize(CanonicalIdentifier $context, CanonicalIdentifier $actor, string $reason): void {}
            },
        );

        self::assertSame(4096, $reader->forContext($context, CanonicalIdentifier::generate(), 'read logical database evidence'));
    }

    public function test_mismatched_context_evidence_fails_closed(): void
    {
        $reader = new DatabaseObjectStorageLogicalDatabaseUsageReader(
            new class implements ObjectStorageLogicalDatabaseUsageEvidenceProvider
            {
                public function evidenceForContext(CanonicalIdentifier $context, CanonicalIdentifier $actor, string $reason): ObjectStorageLogicalDatabaseUsageEvidence
                {
                    return new ObjectStorageLogicalDatabaseUsageEvidence(
                        CanonicalIdentifier::generate(), CanonicalIdentifier::generate(), 'logical-db.policy', 1, 4096,
                        'isolated.logical-db.source', CanonicalIdentifier::generate(), CarbonImmutable::now(),
                    );
                }
            },
            new class implements ObjectStorageUsageAccessAuthorizer
            {
                public function authorize(CanonicalIdentifier $context, CanonicalIdentifier $actor, string $reason): void {}
            },
        );

        $this->expectExceptionMessage('measurement context mismatch');
        $reader->forContext(CanonicalIdentifier::generate(), CanonicalIdentifier::generate(), 'reject foreign evidence');
    }

    public function test_invalid_measurement_policy_or_negative_bytes_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ObjectStorageLogicalDatabaseUsageEvidence(
            CanonicalIdentifier::generate(), CanonicalIdentifier::generate(), 'invalid policy!', 0, -1,
            'source', CanonicalIdentifier::generate(), CarbonImmutable::now(),
        );
    }
}
