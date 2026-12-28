<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Storage\DatabaseObjectStorageMetadataRepository;
use App\Application\Storage\ObjectStorageAccessAuthorizer;
use App\Application\Storage\ObjectStorageAccessRequest;
use App\Application\Storage\ObjectStorageContentScanResult;
use App\Application\Storage\ObjectStorageContentScanState;
use App\Application\Storage\ObjectStorageMetadataVersion;
use App\Application\Storage\ObjectStorageMetadataSnapshot;
use App\Application\Storage\ObjectStorageObjectKind;
use App\Application\Storage\ObjectStorageOperationResult;
use App\Application\Storage\ObjectStorageOperationState;
use App\Application\Storage\ObjectStoragePutRequest;
use App\Application\Storage\ObjectStorageReference;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class ObjectStorageMetadataRepositoryTest extends TestCase
{
    use DatabaseTransactions;

    public function test_metadata_inspection_requires_authorization_before_database_access(): void
    {
        $repository = new DatabaseObjectStorageMetadataRepository(new class implements ObjectStorageAccessAuthorizer
        {
            public function authorize(ObjectStorageAccessRequest $request): void
            {
                throw new InvalidArgumentException('inspection denied');
            }
        });

        $this->expectExceptionMessage('inspection denied');

        $repository->inspect(
            ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST'),
            CanonicalIdentifier::generate(),
            CanonicalIdentifier::generate(),
            'inspect protected metadata',
        );
    }

    public function test_metadata_history_requires_authorization_before_database_access(): void
    {
        $repository = new DatabaseObjectStorageMetadataRepository(new class implements ObjectStorageAccessAuthorizer
        {
            public function authorize(ObjectStorageAccessRequest $request): void
            {
                throw new InvalidArgumentException('history denied');
            }
        });

        $this->expectExceptionMessage('history denied');

        $repository->history(
            ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST'),
            CanonicalIdentifier::generate(),
            CanonicalIdentifier::generate(),
            'inspect protected history',
        );
    }

    public function test_version_persistence_rejects_operation_evidence_for_another_object(): void
    {
        $reference = ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST');
        $otherReference = ObjectStorageReference::fromStrings('main.portal', 'object:01JOTHER');
        $repository = new DatabaseObjectStorageMetadataRepository(new class implements ObjectStorageAccessAuthorizer
        {
            public function authorize(ObjectStorageAccessRequest $request): void {}
        });

        $this->expectExceptionMessage('operation reference mismatch');

        $repository->appendVersion(
            $reference,
            new ObjectStoragePutRequest(
                $reference,
                ObjectStorageObjectKind::Original,
                12,
                str_repeat('a', 64),
                'object.v1',
                true,
                'key:object-01',
            ),
            new ObjectStorageOperationResult(ObjectStorageOperationState::Committed, $otherReference),
            new ObjectStorageContentScanResult(ObjectStorageContentScanState::Passed, 'scan:01JTEST', 'clean'),
            null,
            CanonicalIdentifier::generate(),
            CanonicalIdentifier::generate(),
            'append bound version',
        );
    }

    public function test_version_persistence_is_context_scoped_and_kind_bound(): void
    {
        $reference = ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST');
        $targetContext = CanonicalIdentifier::generate();
        $otherContext = CanonicalIdentifier::generate();
        $this->insertObject($reference, $targetContext, 'original');
        $repository = new DatabaseObjectStorageMetadataRepository(new class implements ObjectStorageAccessAuthorizer
        {
            public function authorize(ObjectStorageAccessRequest $request): void {}
        });

        $this->expectExceptionMessage('Object storage metadata is unavailable.');

        $repository->appendVersion(
            $reference,
            $this->putRequest($reference, ObjectStorageObjectKind::Original),
            new ObjectStorageOperationResult(ObjectStorageOperationState::Committed, $reference),
            new ObjectStorageContentScanResult(ObjectStorageContentScanState::Passed, 'scan:01JTEST', 'clean'),
            null,
            $otherContext,
            CanonicalIdentifier::generate(),
            'reject wrong context',
        );
    }

    public function test_version_persistence_rejects_a_kind_change_for_an_existing_object(): void
    {
        $reference = ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST');
        $context = CanonicalIdentifier::generate();
        $this->insertObject($reference, $context, 'original');
        $repository = new DatabaseObjectStorageMetadataRepository(new class implements ObjectStorageAccessAuthorizer
        {
            public function authorize(ObjectStorageAccessRequest $request): void {}
        });

        $this->expectExceptionMessage('Object storage object kind mismatch.');

        $repository->appendVersion(
            $reference,
            $this->putRequest($reference, ObjectStorageObjectKind::Archive),
            new ObjectStorageOperationResult(ObjectStorageOperationState::Committed, $reference),
            new ObjectStorageContentScanResult(ObjectStorageContentScanState::Passed, 'scan:01JTEST', 'clean'),
            null,
            $context,
            CanonicalIdentifier::generate(),
            'reject kind change',
        );
    }

    public function test_history_fails_closed_when_the_current_version_ledger_is_inconsistent(): void
    {
        $reference = ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST');
        $context = CanonicalIdentifier::generate();
        $this->insertObject($reference, $context, 'original', 1);
        $repository = new DatabaseObjectStorageMetadataRepository(new class implements ObjectStorageAccessAuthorizer
        {
            public function authorize(ObjectStorageAccessRequest $request): void {}
        });

        $this->expectExceptionMessage('version history integrity unavailable');

        $repository->history(
            $reference,
            $context,
            CanonicalIdentifier::generate(),
            'reject inconsistent version ledger',
        );
    }

    public function test_metadata_snapshot_is_explicitly_non_serving(): void
    {
        $snapshot = new ObjectStorageMetadataSnapshot(
            CanonicalIdentifier::generate(),
            ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST'),
            \App\Application\Storage\ObjectStorageObjectKind::Original,
            'main',
            CanonicalIdentifier::generate(),
            1,
            new ObjectStorageMetadataVersion(
                CanonicalIdentifier::generate(),
                1,
                null,
                12,
                str_repeat('a', 64),
                'object.v1',
                true,
                'key:object-01',
                \App\Application\Storage\ObjectStorageOperationState::Committed,
                \App\Application\Storage\ObjectStorageContentScanState::Passed,
                'version:01JTEST',
                'evidence:01JTEST',
            ),
        );

        self::assertSame('main.portal', $snapshot->reference->scope);
        self::assertSame(1, $snapshot->latestVersion?->number);
        self::assertFalse(property_exists($snapshot, 'physicalLocator'));
        self::assertFalse(property_exists(ObjectStorageMetadataVersion::class, 'payload'));
    }

    private function insertObject(
        ObjectStorageReference $reference,
        CanonicalIdentifier $context,
        string $kind,
        int $currentVersion = 0,
    ): void {
        $id = CanonicalIdentifier::generate();
        $now = now();
        DB::table('object_storage_objects')->insert([
            'id' => $id->value,
            'scope' => $reference->scope,
            'stable_reference' => $reference->stableId,
            'kind' => $kind,
            'context_kind' => 'main',
            'context_id' => $context->value,
            'current_version' => $currentVersion,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function putRequest(ObjectStorageReference $reference, ObjectStorageObjectKind $kind): ObjectStoragePutRequest
    {
        return new ObjectStoragePutRequest(
            $reference,
            $kind,
            12,
            str_repeat('a', 64),
            'object.v1',
            true,
            'key:object-01',
        );
    }
}
