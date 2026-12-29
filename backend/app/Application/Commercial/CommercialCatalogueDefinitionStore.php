<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/**
 * Persists development-controlled commercial catalogue identities and
 * immutable version history. It does not publish a serving commercial term or
 * create a plan, price, trial or entitlement value by itself.
 */
final class CommercialCatalogueDefinitionStore
{
    public function __construct(private readonly AuthorityChangeGuard $authority) {}

    public function registerDraft(
        CommercialCatalogueDefinition $definition,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        return DB::transaction(function () use ($definition, $actor, $reason): CanonicalIdentifier {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $this->lockIdentity($definition->recordType, $definition->stableReference);
            $existing = DB::table('commercial_catalogues')
                ->where('record_type', $definition->recordType->value)
                ->where('stable_reference', $definition->stableReference)
                ->first();
            if ($existing !== null) {
                $version = DB::table('commercial_catalogue_versions')->where('catalogue_id', $existing->id)
                    ->where('version', $definition->version)->first();
                if ($version !== null && $version->definition === $definition->canonicalJson()
                    && $version->state === CommercialCatalogueVersionState::Draft->value) {
                    return CanonicalIdentifier::fromString((string) $version->id);
                }
                throw new InvalidArgumentException('Commercial catalogue definition already exists or conflicts.');
            }
            if ($definition->recordType === CommercialCatalogueRecordType::BasePlanFamily) {
                $this->lockBasePlanFamilies();
                $family = CommercialBasePlanFamilyDefinition::fromArray($definition->definition)->family;
                $alreadyRegistered = DB::table('commercial_catalogue_versions as versions')
                    ->join('commercial_catalogues as catalogues', 'catalogues.id', '=', 'versions.catalogue_id')
                    ->where('catalogues.record_type', CommercialCatalogueRecordType::BasePlanFamily->value)
                    ->whereRaw("versions.definition->>'family' = ?", [$family->value])
                    ->exists();
                if ($alreadyRegistered) {
                    throw new InvalidArgumentException('The commercial base-plan family is already registered.');
                }
            }
            if ($definition->version !== 1) {
                throw new InvalidArgumentException('The first commercial catalogue version must be 1.');
            }

            return $this->insertNewCatalogue($definition, $actor, $reason);
        }, 3);
    }

    public function registerNextDraftVersion(
        CommercialCatalogueRecordType $recordType,
        string $stableReference,
        array $definition,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        return DB::transaction(function () use ($recordType, $stableReference, $definition, $actor, $reason): CanonicalIdentifier {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $this->lockIdentity($recordType, $stableReference);
            $catalogue = DB::table('commercial_catalogues')
                ->where('record_type', $recordType->value)->where('stable_reference', $stableReference)
                ->lockForUpdate()->first();
            if ($catalogue === null || ! CommercialCatalogueRecordState::from((string) $catalogue->state)->allowsVersionChange()) {
                throw new InvalidArgumentException('Commercial catalogue is unavailable for a new version.');
            }
            $latest = DB::table('commercial_catalogue_versions')->where('catalogue_id', $catalogue->id)->max('version');
            $version = is_numeric($latest) ? ((int) $latest) + 1 : 1;
            $contract = new CommercialCatalogueDefinition($recordType, $stableReference, $version, $definition);
            $id = CanonicalIdentifier::generate();
            $after = $this->versionSnapshot($catalogue->id, $id->value, $contract, CommercialCatalogueVersionState::Draft);
            $this->authority->verify('commercial_catalogue_versions.create', $actor, [], $after, $reason);
            DB::table('commercial_catalogue_versions')->insert([
                'id' => $id->value, 'catalogue_id' => $catalogue->id, 'version' => $version, 'revision' => 1,
                'state' => CommercialCatalogueVersionState::Draft->value, 'definition' => $contract->canonicalJson(),
                'actor_reference' => $actor->value, 'reason' => $reason, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->history($catalogue->id, $id->value, 1, 'version_created', null,
                CommercialCatalogueVersionState::Draft, $actor, $reason, $after);

            return $id;
        }, 3);
    }

    public function editDraftVersion(
        CanonicalIdentifier $versionId,
        int $expectedRevision,
        array $definition,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use ($versionId, $expectedRevision, $definition, $actor, $reason): int {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $row = DB::table('commercial_catalogue_versions')->where('id', $versionId->value)->lockForUpdate()->first();
            if ($row === null || (int) $row->revision !== $expectedRevision
                || CommercialCatalogueVersionState::from((string) $row->state) !== CommercialCatalogueVersionState::Draft) {
                throw new InvalidArgumentException('Commercial catalogue version is unavailable for editing.');
            }
            $catalogue = DB::table('commercial_catalogues')->where('id', $row->catalogue_id)->lockForUpdate()->first();
            if ($catalogue === null || ! CommercialCatalogueRecordState::from((string) $catalogue->state)->allowsVersionChange()) {
                throw new InvalidArgumentException('Commercial catalogue is unavailable for editing.');
            }
            $contract = new CommercialCatalogueDefinition(
                CommercialCatalogueRecordType::from((string) $catalogue->record_type),
                (string) $catalogue->stable_reference, (int) $row->version, $definition,
            );
            $next = $expectedRevision + 1;
            $after = $this->versionSnapshot($catalogue->id, $row->id, $contract, CommercialCatalogueVersionState::Draft, $next);
            $before = $this->decodeSnapshot((string) $row->definition, $row);
            $this->authority->verify('commercial_catalogue_versions.edit_draft', $actor, $before, $after, $reason);
            DB::table('commercial_catalogue_versions')->where('id', $row->id)->update([
                'revision' => $next, 'definition' => $contract->canonicalJson(),
                'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
            ]);
            $this->history($catalogue->id, $row->id, $next, 'version_edited', $row->state,
                CommercialCatalogueVersionState::Draft, $actor, $reason, $after);

            return $next;
        }, 3);
    }

    public function transitionVersion(
        CanonicalIdentifier $versionId,
        int $expectedRevision,
        CommercialCatalogueVersionState $target,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use ($versionId, $expectedRevision, $target, $actor, $reason): int {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $row = DB::table('commercial_catalogue_versions')->where('id', $versionId->value)->lockForUpdate()->first();
            if ($row === null || (int) $row->revision !== $expectedRevision) {
                throw new InvalidArgumentException('Commercial catalogue version is unavailable for transition.');
            }
            $from = CommercialCatalogueVersionState::from((string) $row->state);
            if (! $from->allowsTransitionTo($target)) {
                throw new InvalidArgumentException('Commercial catalogue version transition is unavailable.');
            }
            $catalogue = DB::table('commercial_catalogues')->where('id', $row->catalogue_id)->lockForUpdate()->first();
            if ($catalogue === null) {
                throw new InvalidArgumentException('Commercial catalogue is unavailable for transition.');
            }
            if (CommercialCatalogueRecordState::from((string) $catalogue->state) === CommercialCatalogueRecordState::Archived) {
                throw new InvalidArgumentException('Archived commercial catalogue versions cannot transition.');
            }
            $definition = $this->definition($catalogue, $row);
            if ($target === CommercialCatalogueVersionState::Published
                && $definition->recordType === CommercialCatalogueRecordType::PriceBook) {
                $this->assertPriceBookProductExists($definition);
            }
            if ($target === CommercialCatalogueVersionState::Published
                && $definition->recordType === CommercialCatalogueRecordType::Product) {
                $this->assertProductReferencesExist($definition);
            }
            $next = $expectedRevision + 1;
            $after = $this->versionSnapshot($catalogue->id, $row->id, $definition, $target, $next);
            $before = $this->decodeSnapshot((string) $row->definition, $row);
            $this->authority->verify('commercial_catalogue_versions.transition', $actor, $before, $after, $reason);
            DB::table('commercial_catalogue_versions')->where('id', $row->id)->update([
                'revision' => $next, 'state' => $target->value, 'actor_reference' => $actor->value,
                'reason' => $reason, 'updated_at' => now(),
            ]);
            $this->history($catalogue->id, $row->id, $next, 'version_'.$target->value, $from,
                $target, $actor, $reason, $after);

            return $next;
        }, 3);
    }

    public function transitionCatalogue(
        CanonicalIdentifier $catalogueId,
        CommercialCatalogueRecordState $target,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use ($catalogueId, $target, $actor, $reason): int {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $row = DB::table('commercial_catalogues')->where('id', $catalogueId->value)->lockForUpdate()->first();
            if ($row === null) {
                throw new InvalidArgumentException('Commercial catalogue is unavailable for transition.');
            }
            $from = CommercialCatalogueRecordState::from((string) $row->state);
            if (! $from->allowsTransitionTo($target)) {
                throw new InvalidArgumentException('Commercial catalogue transition is unavailable.');
            }
            if ($target === CommercialCatalogueRecordState::Active
                && ! DB::table('commercial_catalogue_versions')->where('catalogue_id', $row->id)
                    ->where('state', CommercialCatalogueVersionState::Published->value)->exists()) {
                throw new InvalidArgumentException('An active commercial catalogue requires a published version.');
            }
            $next = ((int) $row->revision) + 1;
            $after = ['id' => $row->id, 'record_type' => $row->record_type, 'stable_reference' => $row->stable_reference,
                'state' => $target->value, 'revision' => $next];
            $before = ['id' => $row->id, 'record_type' => $row->record_type, 'stable_reference' => $row->stable_reference,
                'state' => $row->state, 'revision' => $row->revision];
            $this->authority->verify('commercial_catalogues.transition', $actor, $before, $after, $reason);
            DB::table('commercial_catalogues')->where('id', $row->id)->update([
                'revision' => $next, 'state' => $target->value, 'actor_reference' => $actor->value,
                'reason' => $reason, 'updated_at' => now(),
            ]);
            $this->history($row->id, null, $next, 'catalogue_'.$target->value, $from, null,
                $actor, $reason, $after);

            return $next;
        }, 3);
    }

    private function insertNewCatalogue(CommercialCatalogueDefinition $definition, CanonicalIdentifier $actor, string $reason): CanonicalIdentifier
    {
        $catalogueId = CanonicalIdentifier::generate();
        $versionId = CanonicalIdentifier::generate();
        $after = $this->versionSnapshot($catalogueId->value, $versionId->value, $definition, CommercialCatalogueVersionState::Draft);
        $this->authority->verify('commercial_catalogues.register', $actor, [], $after, $reason);
        DB::table('commercial_catalogues')->insert([
            'id' => $catalogueId->value, 'record_type' => $definition->recordType->value,
            'stable_reference' => $definition->stableReference, 'state' => CommercialCatalogueRecordState::Draft->value,
            'revision' => 1, 'actor_reference' => $actor->value, 'reason' => $reason,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('commercial_catalogue_versions')->insert([
            'id' => $versionId->value, 'catalogue_id' => $catalogueId->value, 'version' => $definition->version,
            'revision' => 1, 'state' => CommercialCatalogueVersionState::Draft->value,
            'definition' => $definition->canonicalJson(), 'actor_reference' => $actor->value,
            'reason' => $reason, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->history($catalogueId->value, $versionId->value, 1, 'registered', null,
            CommercialCatalogueVersionState::Draft, $actor, $reason, $after);

        return $versionId;
    }

    private function lockIdentity(CommercialCatalogueRecordType $type, string $reference): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['commercial-catalogue:'.$type->value.':'.$reference]);
    }

    private function lockBasePlanFamilies(): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['commercial-catalogue:base-plan-families']);
    }

    private function assertPriceBookProductExists(CommercialCatalogueDefinition $definition): void
    {
        $priceBook = CommercialPriceBookDefinition::fromArray($definition->definition);
        $exists = DB::table('commercial_catalogue_versions as versions')
            ->join('commercial_catalogues as catalogues', 'catalogues.id', '=', 'versions.catalogue_id')
            ->where('catalogues.record_type', CommercialCatalogueRecordType::Product->value)
            ->where('catalogues.stable_reference', $priceBook->productReference)
            ->where('versions.version', $priceBook->productVersion)
            ->exists();
        if (! $exists) {
            throw new InvalidArgumentException('Commercial price book product version is unavailable.');
        }
    }

    private function assertProductReferencesExist(CommercialCatalogueDefinition $definition): void
    {
        $product = CommercialProductDefinition::fromArray($definition->definition);
        $this->assertCatalogueReferencesExist(CommercialCatalogueRecordType::Module, $product->moduleReferences,
            'Commercial product module reference');
        $this->assertCatalogueReferencesExist(CommercialCatalogueRecordType::Entitlement, $product->entitlementReferences,
            'Commercial product entitlement reference');
        $this->assertCatalogueReferencesExist(CommercialCatalogueRecordType::Capacity, $product->capacityReferences,
            'Commercial product capacity reference');
    }

    /** @param list<string> $references */
    private function assertCatalogueReferencesExist(
        CommercialCatalogueRecordType $recordType,
        array $references,
        string $label,
    ): void {
        foreach ($references as $reference) {
            if (! DB::table('commercial_catalogues')->where('record_type', $recordType->value)
                ->where('stable_reference', $reference)->exists()) {
                throw new InvalidArgumentException($label.' is unavailable.');
            }
        }
    }

    /** @return array<string,mixed> */
    private function versionSnapshot(object|string $catalogueId, string $versionId, CommercialCatalogueDefinition $definition,
        CommercialCatalogueVersionState $state, int $revision = 1): array
    {
        return ['catalogue_id' => is_object($catalogueId) ? $catalogueId->id : $catalogueId, 'version_id' => $versionId,
            'record_type' => $definition->recordType->value, 'stable_reference' => $definition->stableReference,
            'version' => $definition->version, 'revision' => $revision, 'state' => $state->value,
            'definition' => $definition->definition];
    }

    private function definition(object $catalogue, object $version): CommercialCatalogueDefinition
    {
        return new CommercialCatalogueDefinition(CommercialCatalogueRecordType::from((string) $catalogue->record_type),
            (string) $catalogue->stable_reference, (int) $version->version, $this->decode((string) $version->definition));
    }

    /** @return array<string,mixed> */
    private function decodeSnapshot(string $definition, object $row): array
    {
        return ['version_id' => $row->id, 'version' => $row->version, 'revision' => $row->revision,
            'state' => $row->state, 'definition' => $this->decode($definition)];
    }

    /** @return array<string,mixed> */
    private function decode(string $value): array
    {
        try {
            $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial catalogue definition is unavailable.', previous: $exception);
        }
        if (! is_array($decoded) || array_is_list($decoded)) {
            throw new InvalidArgumentException('Commercial catalogue definition is unavailable.');
        }

        return $decoded;
    }

    private function history(string $catalogueId, ?string $versionId, int $revision, string $action,
        CommercialCatalogueRecordState|CommercialCatalogueVersionState|null $from,
        CommercialCatalogueRecordState|CommercialCatalogueVersionState|null $to,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        DB::table('commercial_catalogue_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'catalogue_id' => $catalogueId, 'version_id' => $versionId,
            'revision' => $revision, 'action' => $action, 'from_state' => $from?->value, 'to_state' => $to?->value,
            'actor_reference' => $actor->value, 'reason' => $reason, 'snapshot' => $this->json($snapshot),
            'recorded_at' => now(),
        ]);
    }

    private function json(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial catalogue history is unavailable.', previous: $exception);
        }
    }

    private function requireReason(string $reason): void
    {
        if (trim($reason) === '' || preg_match('/[\r\n\x00]/', $reason) === 1 || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Commercial catalogue reason is unavailable.');
        }
    }
}
