<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Storage\DatabaseObjectStorageMetadataRepository;
use App\Application\Storage\ObjectStorageAccessAuthorizer;
use App\Application\Storage\ObjectStorageAccessRequest;
use App\Application\Storage\ObjectStorageContentScanResult;
use App\Application\Storage\ObjectStorageContentScanState;
use App\Application\Storage\ObjectStorageFileName;
use App\Application\Storage\ObjectStorageLogicalReference;
use App\Application\Storage\ObjectStorageMetadataSnapshot;
use App\Application\Storage\ObjectStorageMetadataVersion;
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

    public function test_object_metadata_register_append_inspect_and_history_preserve_logical_bindings(): void
    {
        $reference = ObjectStorageReference::fromStrings('main.portal', 'object:01JSTORAGE');
        $context = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $repository = new DatabaseObjectStorageMetadataRepository(new class implements ObjectStorageAccessAuthorizer
        {
            public function authorize(ObjectStorageAccessRequest $request): void {}
        });
        $operation = CanonicalIdentifier::generate();

        $object = $repository->registerObject(
            $reference, ObjectStorageObjectKind::Original, 'main', $context, $actor,
            'register original object metadata',
        );
        $version = $repository->appendVersion(
            $reference,
            new ObjectStoragePutRequest(
                $reference, ObjectStorageObjectKind::Original, 128, str_repeat('b', 64),
                'object.v1', true, 'key:object-01',
            ),
            new ObjectStorageOperationResult(
                ObjectStorageOperationState::Committed, $reference, $operation,
                'version:01JSTORAGE', 'evidence:01JSTORAGE',
            ),
            new ObjectStorageContentScanResult(ObjectStorageContentScanState::Passed, 'scan:01JSTORAGE', 'clean'),
            ObjectStorageFileName::fromString('invoice.pdf'),
            $context, $actor, 'append original object version',
        );

        $snapshot = $repository->inspect($reference, $context, $actor, 'inspect original object metadata');
        $history = $repository->history($reference, $context, $actor, 'read original object history');

        self::assertSame($object->value, $snapshot->id->value);
        self::assertSame(1, $version);
        self::assertSame(1, $snapshot->currentVersion);
        self::assertSame('main.portal', $snapshot->logicalReference->scope);
        self::assertSame($reference->stableId, $snapshot->logicalReference->stableId);
        self::assertNotNull($snapshot->latestVersion);
        self::assertSame(ObjectStorageOperationState::Committed, $snapshot->latestVersion->operationState);
        self::assertNotNull($snapshot->latestVersion->fileName);
        self::assertSame('invoice.pdf', $snapshot->latestVersion->fileName->value);
        self::assertSame('version:01JSTORAGE', $snapshot->latestVersion->versionReference);
        self::assertSame('evidence:01JSTORAGE', $snapshot->latestVersion->evidenceReference);
        self::assertCount(1, $history);
        self::assertSame(128, $history[0]->contentLength);
        self::assertSame('evidence:01JSTORAGE', $history[0]->evidenceReference);
    }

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
            new ObjectStorageOperationResult(ObjectStorageOperationState::Committed, $otherReference, CanonicalIdentifier::generate()),
            new ObjectStorageContentScanResult(ObjectStorageContentScanState::Passed, 'scan:01JTEST', 'clean'),
            null,
            CanonicalIdentifier::generate(),
            CanonicalIdentifier::generate(),
            'append bound version',
        );
    }

    public function test_copy_like_storage_placements_require_logical_lineage(): void
    {
        $repository = new DatabaseObjectStorageMetadataRepository(new class implements ObjectStorageAccessAuthorizer
        {
            public function authorize(ObjectStorageAccessRequest $request): void {}
        });

        $this->expectExceptionMessage('logical lineage is required');

        $repository->registerObject(
            ObjectStorageReference::fromStrings('main.portal', 'archive:01JTEST'),
            ObjectStorageObjectKind::Archive,
            'main',
            CanonicalIdentifier::generate(),
            CanonicalIdentifier::generate(),
            'reject unbound archive placement',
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
            new ObjectStorageOperationResult(ObjectStorageOperationState::Committed, $reference, CanonicalIdentifier::generate()),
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
            new ObjectStorageOperationResult(ObjectStorageOperationState::Committed, $reference, CanonicalIdentifier::generate()),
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

    public function test_reconciliation_appends_evidence_and_snapshot_uses_latest_outcome(): void
    {
        $reference = ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST');
        $context = CanonicalIdentifier::generate();
        $object = $this->insertObject($reference, $context, 'original', 1);
        $operation = CanonicalIdentifier::generate();
        $this->insertVersion($object, $operation, 'uncertain');
        $repository = new DatabaseObjectStorageMetadataRepository(new class implements ObjectStorageAccessAuthorizer
        {
            public function authorize(ObjectStorageAccessRequest $request): void {}
        });

        $repository->reconcileVersion(
            $reference,
            1,
            new ObjectStorageOperationResult(
                ObjectStorageOperationState::Committed,
                $reference,
                $operation,
                'provider-version:01JTEST',
                'provider-evidence:01JTEST',
            ),
            $context,
            CanonicalIdentifier::generate(),
            'record reconciled provider outcome',
        );

        $snapshot = $repository->inspect(
            $reference,
            $context,
            CanonicalIdentifier::generate(),
            'inspect reconciled object',
        );

        self::assertNotNull($snapshot->latestVersion);
        self::assertSame(ObjectStorageOperationState::Committed, $snapshot->latestVersion->operationState);
        self::assertSame('provider-version:01JTEST', $snapshot->latestVersion->versionReference);
        self::assertSame('provider-evidence:01JTEST', $snapshot->latestVersion->evidenceReference);
    }

    public function test_reconciliation_cannot_rewrite_a_terminal_outcome(): void
    {
        $reference = ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST');
        $context = CanonicalIdentifier::generate();
        $object = $this->insertObject($reference, $context, 'original', 1);
        $operation = CanonicalIdentifier::generate();
        $this->insertVersion($object, $operation, 'committed');
        $repository = new DatabaseObjectStorageMetadataRepository(new class implements ObjectStorageAccessAuthorizer
        {
            public function authorize(ObjectStorageAccessRequest $request): void {}
        });

        $this->expectExceptionMessage('terminal outcome cannot be rewritten');

        $repository->reconcileVersion(
            $reference,
            1,
            new ObjectStorageOperationResult(ObjectStorageOperationState::Rejected, $reference, $operation),
            $context,
            CanonicalIdentifier::generate(),
            'reject terminal rewrite',
        );
    }

    public function test_reconciliation_requires_the_exact_operation_identity(): void
    {
        $reference = ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST');
        $context = CanonicalIdentifier::generate();
        $object = $this->insertObject($reference, $context, 'original', 1);
        $this->insertVersion($object, CanonicalIdentifier::generate(), 'uncertain');
        $repository = new DatabaseObjectStorageMetadataRepository(new class implements ObjectStorageAccessAuthorizer
        {
            public function authorize(ObjectStorageAccessRequest $request): void {}
        });

        $this->expectExceptionMessage('operation identity unavailable');

        $repository->reconcileVersion(
            $reference,
            1,
            new ObjectStorageOperationResult(
                ObjectStorageOperationState::Committed,
                $reference,
                CanonicalIdentifier::generate(),
            ),
            $context,
            CanonicalIdentifier::generate(),
            'reject wrong operation identity',
        );
    }

    public function test_metadata_snapshot_is_explicitly_non_serving(): void
    {
        $snapshot = new ObjectStorageMetadataSnapshot(
            CanonicalIdentifier::generate(),
            ObjectStorageReference::fromStrings('main.portal', 'object:01JTEST'),
            ObjectStorageLogicalReference::fromStrings('main.portal', 'logical:01JTEST'),
            ObjectStorageObjectKind::Original,
            'main',
            CanonicalIdentifier::generate(),
            1,
            new ObjectStorageMetadataVersion(
                CanonicalIdentifier::generate(),
                CanonicalIdentifier::generate(),
                1,
                null,
                12,
                str_repeat('a', 64),
                'object.v1',
                true,
                'key:object-01',
                ObjectStorageOperationState::Committed,
                ObjectStorageContentScanState::Passed,
                'version:01JTEST',
                'evidence:01JTEST',
            ),
        );

        self::assertSame('main.portal', $snapshot->reference->scope);
        self::assertNotNull($snapshot->latestVersion);
        self::assertSame(1, $snapshot->latestVersion->number);
        self::assertArrayNotHasKey('physicalLocator', get_object_vars($snapshot));
        self::assertArrayNotHasKey('payload', get_object_vars($snapshot->latestVersion));
    }

    private function insertObject(
        ObjectStorageReference $reference,
        CanonicalIdentifier $context,
        string $kind,
        int $currentVersion = 0,
    ): CanonicalIdentifier {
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

        return $id;
    }

    private function insertVersion(
        CanonicalIdentifier $object,
        CanonicalIdentifier $operation,
        string $state,
    ): void {
        DB::table('object_storage_versions')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'operation_id' => $operation->value,
            'object_id' => $object->value,
            'version' => 1,
            'file_name' => null,
            'content_length' => 12,
            'sha256' => str_repeat('a', 64),
            'format_version' => 'object.v1',
            'encrypted' => false,
            'encryption_key_reference' => null,
            'operation_state' => $state,
            'scan_state' => 'passed',
            'version_reference' => null,
            'evidence_reference' => 'scan:01JTEST',
            'created_at' => now(),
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
