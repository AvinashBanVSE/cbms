<?php

declare(strict_types=1);

namespace App\Application\Storage;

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

            /** @var object{id:string,operation_id:?string,operation_state:string}|null $storedVersion */
            $storedVersion = DB::table('object_storage_versions')
                ->where('object_id', $object->id)
                ->where('version', $version)
                ->lockForUpdate()
                ->first(['id', 'operation_id', 'operation_state']);
            if ($storedVersion === null || $storedVersion->operation_id === null
                || $storedVersion->operation_id !== $result->operationId->value) {
                throw new InvalidArgumentException('Object storage operation identity unavailable.');
            }

            $latest = $this->latestReconciliation($storedVersion->id);
            $currentState = $latest?->operation_state ?? $storedVersion->operation_state;
            if ($currentState !== ObjectStorageOperationState::Uncertain->value
                && $currentState !== $result->state->value) {
                throw new InvalidArgumentException('Object storage terminal outcome cannot be rewritten.');
            }

            DB::table('object_storage_operation_reconciliations')->insert([
                'id' => CanonicalIdentifier::generate()->value,
                'version_id' => $storedVersion->id,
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

        /** @var object{id:string,current_version:int|string}|null $object */
        $object = DB::table('object_storage_objects')
            ->where('scope', $reference->scope)
            ->where('stable_reference', $reference->stableId)
            ->where('context_id', $context->value)
            ->first(['id', 'current_version']);
        if ($object === null) {
            throw new InvalidArgumentException('Object storage metadata is unavailable.');
        }

        /** @var list<object{id:string,operation_id:?string,version:int|string,file_name:?string,content_length:int|string,sha256:string,format_version:string,encrypted:bool|int,encryption_key_reference:?string,operation_state:string,scan_state:string,version_reference:?string,evidence_reference:?string}> $versions */
        $versions = DB::table('object_storage_versions')
            ->where('object_id', $object->id)
            ->orderBy('version')
            ->get()
            ->all();

        $currentVersion = (int) $object->current_version;
        $latestVersion = $versions === [] ? 0 : (int) $versions[count($versions) - 1]->version;
        if ($latestVersion !== $currentVersion) {
            throw new InvalidArgumentException('Object storage version history integrity unavailable.');
        }

        return array_map(
            fn (object $version): ObjectStorageMetadataVersion => $this->versionSnapshot(
                $version, $this->latestReconciliation($version->id)),
            $versions,
        );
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

        /** @var object{id:string,scope:string,stable_reference:string,logical_scope:?string,logical_reference:?string,kind:string,context_kind:string,context_id:string,current_version:int|string}|null $object */
        $object = DB::table('object_storage_objects')
            ->where('scope', $reference->scope)
            ->where('stable_reference', $reference->stableId)
            ->where('context_id', $context->value)
            ->first();
        if ($object === null) {
            throw new InvalidArgumentException('Object storage metadata is unavailable.');
        }
        if ($object->logical_scope === null || $object->logical_reference === null) {
            throw new InvalidArgumentException('Object storage logical attribution unavailable.');
        }

        /** @var object{id:string,operation_id:?string,version:int|string,file_name:?string,content_length:int|string,sha256:string,format_version:string,encrypted:bool|int,encryption_key_reference:?string,operation_state:string,scan_state:string,version_reference:?string,evidence_reference:?string}|null $version */
        $version = DB::table('object_storage_versions')
            ->where('object_id', $object->id)
            ->where('version', (int) $object->current_version)
            ->first();
        if ((int) $object->current_version > 0 && $version === null) {
            throw new InvalidArgumentException('Object storage current version integrity unavailable.');
        }

        return new ObjectStorageMetadataSnapshot(
            CanonicalIdentifier::fromString((string) $object->id),
            ObjectStorageReference::fromStrings($object->scope, $object->stable_reference),
            ObjectStorageLogicalReference::fromStrings($object->logical_scope, $object->logical_reference),
            ObjectStorageObjectKind::from($object->kind),
            $object->context_kind,
            CanonicalIdentifier::fromString($object->context_id),
            (int) $object->current_version,
            $version === null ? null : $this->versionSnapshot($version, $this->latestReconciliation($version->id)),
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
            /** @var object{id:string,current_version:int|string,kind:string}|null $object */
            $object = DB::table('object_storage_objects')->where('scope', $reference->scope)
                ->where('stable_reference', $reference->stableId)
                ->where('context_id', $context->value)
                ->lockForUpdate()->first();
            if ($object === null) {
                throw new InvalidArgumentException('Object storage metadata is unavailable.');
            }
            if ($object->kind !== $request->kind->value) {
                throw new InvalidArgumentException('Object storage object kind mismatch.');
            }
            $version = ((int) $object->current_version) + 1;
            $id = CanonicalIdentifier::generate();
            DB::table('object_storage_versions')->insert([
                'id' => $id->value,
                'operation_id' => $operation->operationId->value,
                'object_id' => $object->id,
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
            DB::table('object_storage_objects')->where('id', $object->id)->update([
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

    /** @return object{operation_state:string,version_reference:?string,evidence_reference:?string}|null */
    private function latestReconciliation(string $versionId): ?object
    {
        return DB::table('object_storage_operation_reconciliations')
            ->where('version_id', $versionId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first(['operation_state', 'version_reference', 'evidence_reference']);
    }

    /** @param object{id:string,operation_id:?string,version:int|string,file_name:?string,content_length:int|string,sha256:string,format_version:string,encrypted:bool|int,encryption_key_reference:?string,operation_state:string,scan_state:string,version_reference:?string,evidence_reference:?string} $version */
    /** @param object{operation_state:string,version_reference:?string,evidence_reference:?string}|null $reconciliation */
    private function versionSnapshot(object $version, ?object $reconciliation = null): ObjectStorageMetadataVersion
    {
        return new ObjectStorageMetadataVersion(
            CanonicalIdentifier::fromString((string) $version->id),
            $version->operation_id === null ? null : CanonicalIdentifier::fromString($version->operation_id),
            (int) $version->version,
            $version->file_name === null ? null : ObjectStorageFileName::fromString($version->file_name),
            (int) $version->content_length,
            $version->sha256,
            $version->format_version,
            (bool) $version->encrypted,
            $version->encryption_key_reference,
            ObjectStorageOperationState::from($reconciliation?->operation_state ?? $version->operation_state),
            ObjectStorageContentScanState::from($version->scan_state),
            $reconciliation?->version_reference ?? $version->version_reference,
            $reconciliation?->evidence_reference ?? $version->evidence_reference,
        );
    }
}
