<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Storage\DatabaseObjectStorageLogicalFileUsageReader;
use App\Application\Storage\ObjectStorageUsageAccessAuthorizer;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class DatabaseObjectStorageLogicalFileUsageReaderTest extends TestCase
{
    use DatabaseTransactions;

    public function test_current_committed_versions_are_counted_once_per_logical_identity(): void
    {
        $context = CanonicalIdentifier::generate();
        $this->insertObject('object:original', 'original', $context, 'document:01', 2, 12);
        $this->insertObject('object:replica', 'replica', $context, 'document:01', 1, 12);
        $this->insertObject('object:other', 'original', $context, 'document:02', 1, 30);

        $reader = new DatabaseObjectStorageLogicalFileUsageReader(new class implements ObjectStorageUsageAccessAuthorizer
        {
            public function authorize(CanonicalIdentifier $context, CanonicalIdentifier $actor, string $reason): void {}
        });

        self::assertSame(42, $reader->forContext(
            $context,
            CanonicalIdentifier::generate(),
            'calculate logical file usage',
        ));
    }

    public function test_usage_requires_current_version_to_be_committed_and_scanned(): void
    {
        $context = CanonicalIdentifier::generate();
        $this->insertObject('object:uncertain', 'original', $context, 'document:01', 1, 12, 'uncertain');

        $reader = new DatabaseObjectStorageLogicalFileUsageReader(new class implements ObjectStorageUsageAccessAuthorizer
        {
            public function authorize(CanonicalIdentifier $context, CanonicalIdentifier $actor, string $reason): void {}
        });

        $this->expectExceptionMessage('logical file evidence unavailable');

        $reader->forContext($context, CanonicalIdentifier::generate(), 'reject uncertain usage');
    }

    public function test_conflicting_duplicate_logical_sizes_fail_closed(): void
    {
        $context = CanonicalIdentifier::generate();
        $this->insertObject('object:first', 'original', $context, 'document:01', 1, 12);
        $this->insertObject('object:second', 'replica', $context, 'document:01', 1, 13);

        $reader = new DatabaseObjectStorageLogicalFileUsageReader(new class implements ObjectStorageUsageAccessAuthorizer
        {
            public function authorize(CanonicalIdentifier $context, CanonicalIdentifier $actor, string $reason): void {}
        });

        $this->expectExceptionMessage('duplicate logical size conflict');

        $reader->forContext($context, CanonicalIdentifier::generate(), 'reject conflicting attribution');
    }

    public function test_missing_logical_attribution_fails_closed_for_stored_object(): void
    {
        $context = CanonicalIdentifier::generate();
        $objectId = CanonicalIdentifier::generate();
        DB::table('object_storage_objects')->insert([
            'id' => $objectId->value,
            'scope' => 'main.portal',
            'stable_reference' => 'object:unbound',
            'logical_scope' => null,
            'logical_reference' => null,
            'kind' => 'original',
            'context_kind' => 'main',
            'context_id' => $context->value,
            'current_version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('object_storage_versions')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'object_id' => $objectId->value,
            'version' => 1,
            'content_length' => 12,
            'sha256' => str_repeat('a', 64),
            'format_version' => 'object.v1',
            'encrypted' => true,
            'encryption_key_reference' => 'key:object-01',
            'operation_state' => 'committed',
            'scan_state' => 'passed',
            'version_reference' => null,
            'evidence_reference' => null,
            'created_at' => now(),
        ]);

        $reader = new DatabaseObjectStorageLogicalFileUsageReader(new class implements ObjectStorageUsageAccessAuthorizer
        {
            public function authorize(CanonicalIdentifier $context, CanonicalIdentifier $actor, string $reason): void {}
        });

        $this->expectExceptionMessage('logical file attribution unavailable');

        $reader->forContext($context, CanonicalIdentifier::generate(), 'reject unbound usage');
    }

    private function insertObject(
        string $reference,
        string $kind,
        CanonicalIdentifier $context,
        string $logicalReference,
        int $version,
        int $bytes,
        string $operationState = 'committed',
    ): void {
        $objectId = CanonicalIdentifier::generate();
        DB::table('object_storage_objects')->insert([
            'id' => $objectId->value,
            'scope' => 'main.portal',
            'stable_reference' => $reference,
            'logical_scope' => 'main.portal',
            'logical_reference' => $logicalReference,
            'kind' => $kind,
            'context_kind' => 'main',
            'context_id' => $context->value,
            'current_version' => $version,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('object_storage_versions')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'object_id' => $objectId->value,
            'version' => $version,
            'content_length' => $bytes,
            'sha256' => str_repeat('a', 64),
            'format_version' => 'object.v1',
            'encrypted' => true,
            'encryption_key_reference' => 'key:object-01',
            'operation_state' => $operationState,
            'scan_state' => 'passed',
            'version_reference' => null,
            'evidence_reference' => null,
            'created_at' => now(),
        ]);
    }
}
