<?php

declare(strict_types=1);

namespace App\Application\Storage;

use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Durable provider-neutral metadata persistence. The access authorizer is
 * checked before every write; the default composition remains fail-closed.
 */
final readonly class DatabaseObjectStorageMetadataRepository implements ObjectStorageMetadataRepository
{
    public function __construct(private ObjectStorageAccessAuthorizer $access) {}

    public function reconcileVersion(
        ObjectStorageReference $reference,
        int $version,
        ObjectStorageOperationResult $result,
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        if ($version < 1) {
            throw new InvalidArgumentException('Object storage version unavailable.');
        }
        if ($result->reference->key() !== $reference->key()) {
            throw new InvalidArgumentException('Object storage operation reference mismatch.');
        }
        $this->assertReason($reason);
        $this->access->authorize(new ObjectStorageAccessRequest(
            $reference, $actor, $context, 'storage.metadata.reconcile'));

        DB::transaction(function () use ($reference, $version, $result, $context, $actor, $reason): void {
            /** @var object{id:string}|null $object */
            $object = DB::table('object_storage_objects')
                ->where('scope', $reference->scope)
                ->where('stable_reference', $reference->stableId)
                ->where('context_id', $context->value)
                ->lockForUpdate()
                ->first(['id']);
            if ($object === null) {
                throw new InvalidArgumentException('Object storage metadata is unavailable.');
            }

            $storedVersion = DB::table('object_storage_versions')
                ->where('object_id', DatabaseRow::string($object, 'id'))
                ->where('version', $version)
                ->lockForUpdate()
                ->first(['id', 'operation_id', 'operation_state']);
            if ($storedVersion === null || DatabaseRow::nullableString($storedVersion, 'operation_id') === null
                || DatabaseRow::nullableString($storedVersion, 'operation_id') !== $result->operationId->value) {
                throw new InvalidArgumentException('Object storage operation identity unavailable.');
            }

            $storedVersionId = DatabaseRow::string($storedVersion, 'id');
            $latest = $this->latestReconciliation($storedVersionId);
            $currentState = $latest === null
                ? DatabaseRow::string($storedVersion, 'operation_state')
                : DatabaseRow::string($latest, 'operation_state');
            if ($currentState !== ObjectStorageOperationState::Uncertain->value
                && $currentState !== $result->state->value) {
                throw new InvalidArgumentException('Object storage terminal outcome cannot be rewritten.');
            }

            DB::table('object_storage_operation_reconciliations')->insert([
                'id' => CanonicalIdentifier::generate()->value,
                'version_id' => $storedVersionId,
                'operation_id' => $result->operationId->value,
                'operation_state' => $result->state->value,
                'version_reference' => $result->versionReference,
                'evidence_reference' => $result->evidenceReference,
                'actor_id' => $actor->value,
                'context_id' => $context->value,
                'reason' => $reason,
                'created_at' => now(),
            ]);
        }, 3);
    }

    /** @return list<ObjectStorageMetadataVersion> */
    public function history(
        ObjectStorageReference $reference,
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
    ): array {
        $this->assertReason($reason);
        $this->access->authorize(new ObjectStorageAccessRequest(
            $reference, $actor, $context, 'storage.metadata.history'));

        $object = DB::table('object_storage_objects')
            ->where('scope', $reference->scope)
            ->where('stable_reference', $reference->stableId)
            ->where('context_id', $context->value)
            ->first(['id', 'current_version']);
        if ($object === null) {
            throw new InvalidArgumentException('Object storage metadata is unavailable.');
        }

        $versions = DB::table('object_storage_versions')
            ->where('object_id', DatabaseRow::string($object, 'id'))
            ->orderBy('version')
            ->get()
            ->all();

        $currentVersion = DatabaseRow::integer($object, 'current_version');
        $latestVersion = $versions === [] ? 0 : DatabaseRow::integer($versions[count($versions) - 1], 'version');
        if ($latestVersion !== $currentVersion) {
            throw new InvalidArgumentException('Object storage version history integrity unavailable.');
        }

        return array_values(array_map(
            fn (object $version): ObjectStorageMetadataVersion => $this->versionSnapshot(
                $version, $this->latestReconciliation(DatabaseRow::string($version, 'id'))),
            $versions,
        ));
    }

    public function inspect(
        ObjectStorageReference $reference,
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
    ): ObjectStorageMetadataSnapshot {
        $this->assertReason($reason);
        $this->access->authorize(new ObjectStorageAccessRequest(
            $reference, $actor, $context, 'storage.metadata.inspect'));

        $object = DB::table('object_storage_objects')
            ->where('scope', $reference->scope)
            ->where('stable_reference', $reference->stableId)
            ->where('context_id', $context->value)
            ->first();
        if ($object === null) {
            throw new InvalidArgumentException('Object storage metadata is unavailable.');
        }
        $logicalScope = DatabaseRow::nullableString($object, 'logical_scope');
        $logicalReference = DatabaseRow::nullableString($object, 'logical_reference');
        if (($logicalScope === null || $logicalReference === null)
            && DatabaseRow::string($object, 'kind') === ObjectStorageObjectKind::Original->value) {
            $logicalScope = DatabaseRow::string($object, 'scope');
            $logicalReference = DatabaseRow::string($object, 'stable_reference');
        }
        if ($logicalScope === null || $logicalReference === null) {
            throw new InvalidArgumentException('Object storage logical attribution unavailable.');
        }

        $version = DB::table('object_storage_versions')
            ->where('object_id', DatabaseRow::string($object, 'id'))
            ->where('version', DatabaseRow::integer($object, 'current_version'))
            ->first();
        if (DatabaseRow::integer($object, 'current_version') > 0 && $version === null) {
            throw new InvalidArgumentException('Object storage current version integrity unavailable.');
        }

        return new ObjectStorageMetadataSnapshot(
            CanonicalIdentifier::fromString(DatabaseRow::string($object, 'id')),
            ObjectStorageReference::fromStrings(DatabaseRow::string($object, 'scope'), DatabaseRow::string($object, 'stable_reference')),
            ObjectStorageLogicalReference::fromStrings($logicalScope, $logicalReference),
            ObjectStorageObjectKind::from(DatabaseRow::string($object, 'kind')),
            DatabaseRow::string($object, 'context_kind'),
            CanonicalIdentifier::fromString(DatabaseRow::string($object, 'context_id')),
            DatabaseRow::integer($object, 'current_version'),
            $version === null ? null : $this->versionSnapshot($version, $this->latestReconciliation(DatabaseRow::string($version, 'id'))),
        );
    }

    public function registerObject(
        ObjectStorageReference $reference,
        ObjectStorageObjectKind $kind,
        string $contextKind,
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
        ?ObjectStorageLogicalReference $logicalReference = null,
    ): CanonicalIdentifier {
        $this->assertContext($contextKind);
        $this->assertReason($reason);
        if ($logicalReference === null && in_array($kind, [
            ObjectStorageObjectKind::Replica,
            ObjectStorageObjectKind::Archive,
            ObjectStorageObjectKind::Migrated,
        ], true)) {
            throw new InvalidArgumentException('Object storage logical lineage is required for this placement.');
        }
        $this->access->authorize(new ObjectStorageAccessRequest($reference, $actor, $context, 'storage.metadata.register'));
        $logicalReference ??= ObjectStorageLogicalReference::fromReference($reference);

        return DB::transaction(function () use ($reference, $logicalReference, $kind, $contextKind, $context): CanonicalIdentifier {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['object-storage:'.$reference->key()]);
            if (DB::table('object_storage_objects')->where('scope', $reference->scope)
                ->where('stable_reference', $reference->stableId)->exists()) {
                throw new InvalidArgumentException('Object storage metadata already exists.');
            }
            $id = CanonicalIdentifier::generate();
            DB::table('object_storage_objects')->insert([
                'id' => $id->value,
                'scope' => $reference->scope,
                'stable_reference' => $reference->stableId,
                'logical_scope' => $logicalReference->scope,
                'logical_reference' => $logicalReference->stableId,
                'kind' => $kind->value,
                'context_kind' => $contextKind,
                'context_id' => $context->value,
                'current_version' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $id;
        }, 3);
    }

    public function appendVersion(
        ObjectStorageReference $reference,
        ObjectStoragePutRequest $request,
        ObjectStorageOperationResult $operation,
        ObjectStorageContentScanResult $scan,
        ?ObjectStorageFileName $fileName,
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        if ($request->reference->key() !== $reference->key()) {
            throw new InvalidArgumentException('Object storage version reference mismatch.');
        }
        if ($operation->reference->key() !== $reference->key()) {
            throw new InvalidArgumentException('Object storage operation reference mismatch.');
        }
        $this->assertReason($reason);
        $this->access->authorize(new ObjectStorageAccessRequest(
            $reference, $actor, $context, 'storage.metadata.append_version'));

        return DB::transaction(function () use ($reference, $request, $operation, $scan, $fileName, $context): int {
            $object = DB::table('object_storage_objects')->where('scope', $reference->scope)
                ->where('stable_reference', $reference->stableId)
                ->where('context_id', $context->value)
                ->lockForUpdate()->first();
            if ($object === null) {
                throw new InvalidArgumentException('Object storage metadata is unavailable.');
            }
            if (DatabaseRow::string($object, 'kind') !== $request->kind->value) {
                throw new InvalidArgumentException('Object storage object kind mismatch.');
            }
            $version = DatabaseRow::integer($object, 'current_version') + 1;
            $id = CanonicalIdentifier::generate();
            DB::table('object_storage_versions')->insert([
                'id' => $id->value,
                'operation_id' => $operation->operationId->value,
                'object_id' => DatabaseRow::string($object, 'id'),
                'version' => $version,
                'file_name' => $fileName?->value,
                'content_length' => $request->contentLength,
                'sha256' => $request->sha256,
                'format_version' => $request->formatVersion,
                'encrypted' => $request->encrypted,
                'encryption_key_reference' => $request->encryptionKeyReference,
                'operation_state' => $operation->state->value,
                'scan_state' => $scan->state->value,
                'version_reference' => $operation->versionReference,
                'evidence_reference' => $operation->evidenceReference ?? $scan->evidenceReference,
                'created_at' => now(),
            ]);
            DB::table('object_storage_objects')->where('id', DatabaseRow::string($object, 'id'))->update([
                'current_version' => $version,
                'updated_at' => now(),
            ]);

            return $version;
        }, 3);
    }

    private function assertContext(string $contextKind): void
    {
        if (! in_array($contextKind, ['main', 'provider', 'organization', 'unit'], true)) {
            throw new InvalidArgumentException('Object storage context unavailable.');
        }
    }

    private function assertReason(string $reason): void
    {
        if ($reason === '' || $reason !== trim($reason) || strlen($reason) > 500) {
            throw new InvalidArgumentException('Object storage operation reason unavailable.');
        }
    }

    private function latestReconciliation(string $versionId): ?object
    {
        return DB::table('object_storage_operation_reconciliations')
            ->where('version_id', $versionId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first(['operation_state', 'version_reference', 'evidence_reference']);
    }

    private function versionSnapshot(object $version, ?object $reconciliation = null): ObjectStorageMetadataVersion
    {
        $operationId = DatabaseRow::nullableString($version, 'operation_id');
        $fileName = DatabaseRow::nullableString($version, 'file_name');
        $versionReference = $reconciliation === null
            ? DatabaseRow::nullableString($version, 'version_reference')
            : DatabaseRow::nullableString($reconciliation, 'version_reference');
        $evidenceReference = $reconciliation === null
            ? DatabaseRow::nullableString($version, 'evidence_reference')
            : DatabaseRow::nullableString($reconciliation, 'evidence_reference');

        return new ObjectStorageMetadataVersion(
            CanonicalIdentifier::fromString(DatabaseRow::string($version, 'id')),
            $operationId === null ? null : CanonicalIdentifier::fromString($operationId),
            DatabaseRow::integer($version, 'version'),
            $fileName === null ? null : ObjectStorageFileName::fromString($fileName),
            DatabaseRow::integer($version, 'content_length'),
            DatabaseRow::string($version, 'sha256'),
            DatabaseRow::string($version, 'format_version'),
            DatabaseRow::boolean($version, 'encrypted'),
            DatabaseRow::nullableString($version, 'encryption_key_reference'),
            ObjectStorageOperationState::from($reconciliation === null
                ? DatabaseRow::string($version, 'operation_state')
                : DatabaseRow::string($reconciliation, 'operation_state')),
            ObjectStorageContentScanState::from(DatabaseRow::string($version, 'scan_state')),
            $versionReference,
            $evidenceReference,
        );
    }
}
