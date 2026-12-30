<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Storage\FailClosedObjectStorageAccessAuthorizer;
use App\Application\Storage\FailClosedObjectStorageAdapter;
use App\Application\Storage\FailClosedObjectStorageContentScanner;
use App\Application\Storage\FailClosedObjectStorageMetadataRepository;
use App\Application\Storage\FailClosedObjectStorageUsageReader;
use App\Application\Storage\ObjectStorageAccessAuthorizer;
use App\Application\Storage\ObjectStorageAccessRequest;
use App\Application\Storage\ObjectStorageAdapterDefinition;
use App\Application\Storage\ObjectStorageCapability;
use App\Application\Storage\ObjectStorageCapabilityGuard;
use App\Application\Storage\ObjectStorageContentScanner;
use App\Application\Storage\ObjectStorageContentScanResult;
use App\Application\Storage\ObjectStorageContentScanState;
use App\Application\Storage\ObjectStorageFileName;
use App\Application\Storage\ObjectStorageLogicalReference;
use App\Application\Storage\ObjectStorageMetadataRepository;
use App\Application\Storage\ObjectStorageObjectKind;
use App\Application\Storage\ObjectStorageOperationResult;
use App\Application\Storage\ObjectStorageOperationState;
use App\Application\Storage\ObjectStoragePutRequest;
use App\Application\Storage\ObjectStorageReference;
use App\Application\Storage\ObjectStorageUsageReader;
use App\Application\Storage\ObjectStorageUsageSnapshot;
use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ObjectStorageContractTest extends TestCase
{
    public function test_reference_is_scoped_and_contains_no_physical_locator(): void
    {
        $reference = ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST');

        self::assertSame('main.portal', $reference->scope);
        self::assertSame('object:01JTEST', $reference->stableId);
        self::assertSame('main.portal:object:01JTEST', $reference->key());
    }

    public function test_reference_rejects_paths_and_urls(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ObjectStorageReference::fromStrings('main.portal', '../private/object');
    }

    public function test_logical_reference_is_distinct_from_a_physical_placement_reference(): void
    {
        $placement = ObjectStorageReference::fromStrings('main.portal', 'placement:01JTEST');
        $logical = ObjectStorageLogicalReference::fromStrings('main.portal', 'logical:01JTEST');

        self::assertNotSame($placement->key(), $logical->key());
        self::assertSame('main.portal:logical:01JTEST', $logical->key());
    }

    public function test_put_metadata_requires_digest_and_protected_key_reference_when_encrypted(): void
    {
        $reference = ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST');

        $request = new ObjectStoragePutRequest(
            $reference,
            ObjectStorageObjectKind::Archive,
            12,
            str_repeat('a', 64),
            'archive.v1',
            true,
            'key:archive-01',
        );

        self::assertSame(ObjectStorageObjectKind::Archive, $request->kind);
        self::assertTrue($request->encrypted);
    }

    public function test_encrypted_put_without_key_reference_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ObjectStoragePutRequest(
            ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST'),
            ObjectStorageObjectKind::Original,
            12,
            str_repeat('a', 64),
            'object.v1',
            true,
        );
    }

    public function test_adapter_definition_rejects_duplicate_capabilities(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ObjectStorageAdapterDefinition('test.adapter', 1, [
            ObjectStorageCapability::Create,
            ObjectStorageCapability::Create,
        ]);
    }

    public function test_capability_guard_rejects_an_unsupported_operation(): void
    {
        $definition = new ObjectStorageAdapterDefinition('test.adapter', 1, [
            ObjectStorageCapability::Create,
            ObjectStorageCapability::Integrity,
        ]);

        $this->expectException(InvalidArgumentException::class);

        (new ObjectStorageCapabilityGuard)->require($definition, [ObjectStorageCapability::Retrieve]);
    }

    public function test_capability_guard_rejects_empty_and_associative_requirements(): void
    {
        $definition = new ObjectStorageAdapterDefinition('test.adapter', 1, [ObjectStorageCapability::Create]);

        foreach ([[], ['retrieve' => ObjectStorageCapability::Retrieve]] as $required) {
            try {
                (new ObjectStorageCapabilityGuard)->require($definition, $required);
                self::fail('An invalid object-storage capability requirement was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Object storage capability requirement unavailable.', $exception->getMessage());
            }
        }
    }

    public function test_scan_result_rejects_invalid_evidence_and_reason_references(): void
    {
        foreach ([
            ['scan reference', 'clean'],
            ['scan:01JTEST', 'Not-valid'],
        ] as [$evidenceReference, $reasonCode]) {
            try {
                new ObjectStorageContentScanResult(ObjectStorageContentScanState::Passed, $evidenceReference, $reasonCode);
                self::fail('An invalid object-storage scan result was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Object storage scan result unavailable.', $exception->getMessage());
            }
        }
    }

    public function test_operation_result_preserves_uncertain_provider_outcome_without_locator(): void
    {
        $result = new ObjectStorageOperationResult(
            ObjectStorageOperationState::Uncertain,
            ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST'),
            CanonicalIdentifier::generate(),
            evidenceReference: 'storage-attempt:01JTEST',
        );

        self::assertSame(ObjectStorageOperationState::Uncertain, $result->state);
        self::assertNull($result->versionReference);
        self::assertSame('storage-attempt:01JTEST', $result->evidenceReference);
    }

    public function test_default_adapter_fails_closed_for_storage_operations(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new FailClosedObjectStorageAdapter)->inspect(
            ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST'));
    }

    public function test_filename_rejects_paths_and_control_characters(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ObjectStorageFileName::fromString('../payload.php');
    }

    public function test_default_content_scanner_is_fail_closed(): void
    {
        $scanner = new FailClosedObjectStorageContentScanner;
        self::assertInstanceOf(ObjectStorageContentScanner::class, $scanner);
        $this->expectException(InvalidArgumentException::class);

        $scanner->scan(
            ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST'),
            ObjectStorageFileName::fromString('payload.txt'),
            'text/plain',
            12,
            str_repeat('a', 64),
        );
    }

    public function test_access_request_requires_a_registered_purpose(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ObjectStorageAccessRequest(
            ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST'),
            CanonicalIdentifier::generate(),
            CanonicalIdentifier::generate(),
            'invalid purpose',
        );
    }

    public function test_default_access_authorizer_is_fail_closed(): void
    {
        $authorizer = new FailClosedObjectStorageAccessAuthorizer;
        self::assertInstanceOf(ObjectStorageAccessAuthorizer::class, $authorizer);
        $this->expectException(InvalidArgumentException::class);

        $authorizer->authorize(new ObjectStorageAccessRequest(
            ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST'),
            CanonicalIdentifier::generate(),
            CanonicalIdentifier::generate(),
            'archive.retrieve',
        ));
    }

    public function test_default_metadata_repository_is_fail_closed(): void
    {
        $repository = new FailClosedObjectStorageMetadataRepository;
        self::assertInstanceOf(ObjectStorageMetadataRepository::class, $repository);
        $this->expectException(InvalidArgumentException::class);

        $repository->registerObject(
            ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST'),
            ObjectStorageObjectKind::Original,
            'main',
            CanonicalIdentifier::generate(),
            CanonicalIdentifier::generate(),
            'register test object',
        );
    }

    public function test_default_metadata_repository_is_fail_closed_for_inspection(): void
    {
        $repository = new FailClosedObjectStorageMetadataRepository;

        $this->expectException(InvalidArgumentException::class);

        $repository->inspect(
            ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST'),
            CanonicalIdentifier::generate(),
            CanonicalIdentifier::generate(),
            'inspect test object',
        );
    }

    public function test_default_metadata_repository_is_fail_closed_for_history(): void
    {
        $repository = new FailClosedObjectStorageMetadataRepository;

        $this->expectException(InvalidArgumentException::class);

        $repository->history(
            ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST'),
            CanonicalIdentifier::generate(),
            CanonicalIdentifier::generate(),
            'inspect object history',
        );
    }

    public function test_logical_usage_snapshot_excludes_provider_overhead_and_rejects_overflow(): void
    {
        $snapshot = new ObjectStorageUsageSnapshot(12, 30);

        self::assertSame(42, $snapshot->totalLogicalBytes());

        $this->expectException(InvalidArgumentException::class);

        new ObjectStorageUsageSnapshot(-1, 0);
    }

    public function test_logical_usage_total_rejects_integer_overflow(): void
    {
        $snapshot = new ObjectStorageUsageSnapshot(PHP_INT_MAX, 1);

        $this->expectException(InvalidArgumentException::class);

        $snapshot->totalLogicalBytes();
    }

    public function test_default_logical_usage_reader_fails_closed_before_attribution_is_qualified(): void
    {
        $reader = new FailClosedObjectStorageUsageReader;
        self::assertInstanceOf(ObjectStorageUsageReader::class, $reader);

        $this->expectException(InvalidArgumentException::class);

        $reader->forContext(
            CanonicalIdentifier::generate(),
            CanonicalIdentifier::generate(),
            'read logical storage usage',
        );
    }
}
