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
                    return CanonicalIdentifier::fromString($this->stringValue($this->rowValue($version, 'id'),
                        'Commercial catalogue version identity'));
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

    /** @param array<array-key,mixed> $definition */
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
            if ($catalogue === null || ! CommercialCatalogueRecordState::from(
                $this->stringValue($this->rowValue($catalogue, 'state'), 'Commercial catalogue state'),
            )->allowsVersionChange()) {
                throw new InvalidArgumentException('Commercial catalogue is unavailable for a new version.');
            }
            $catalogueId = $this->stringValue($this->rowValue($catalogue, 'id'), 'Commercial catalogue identity');
            $latest = DB::table('commercial_catalogue_versions')->where('catalogue_id', $catalogueId)->max('version');
            $version = $this->integerValue($latest) + 1;
            $contract = new CommercialCatalogueDefinition($recordType, $stableReference, $version, $definition);
            $latestVersion = DB::table('commercial_catalogue_versions')->where('catalogue_id', $catalogueId)
                ->orderByDesc('version')->first();
            if ($latestVersion === null) {
                throw new InvalidArgumentException('Commercial catalogue version is unavailable.');
            }
            $this->assertStableDefinitionIdentity($recordType, $this->decode(
                $this->stringValue($this->rowValue($latestVersion, 'definition'), 'Commercial catalogue definition'),
            ), $contract->definition);
            $id = CanonicalIdentifier::generate();
            $after = $this->versionSnapshot($catalogueId, $id->value, $contract, CommercialCatalogueVersionState::Draft);
            $this->authority->verify('commercial_catalogue_versions.create', $actor, [], $after, $reason);
            DB::table('commercial_catalogue_versions')->insert([
                'id' => $id->value, 'catalogue_id' => $catalogueId, 'version' => $version, 'revision' => 1,
                'state' => CommercialCatalogueVersionState::Draft->value, 'definition' => $contract->canonicalJson(),
                'actor_reference' => $actor->value, 'reason' => $reason, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->history($catalogueId, $id->value, 1, 'version_created', null,
                CommercialCatalogueVersionState::Draft, $actor, $reason, $after);

            return $id;
        }, 3);
    }

    public function copyDraft(
        CanonicalIdentifier $sourceCatalogue,
        string $newStableReference,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        return DB::transaction(function () use ($sourceCatalogue, $newStableReference, $actor, $reason): CanonicalIdentifier {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $source = DB::table('commercial_catalogues')->where('id', $sourceCatalogue->value)->lockForUpdate()->first();
            if ($source === null) {
                throw new InvalidArgumentException('Commercial catalogue source is unavailable for copying.');
            }
            $recordType = CommercialCatalogueRecordType::from($this->stringValue(
                $this->rowValue($source, 'record_type'), 'Commercial catalogue record type',
            ));
            if ($recordType === CommercialCatalogueRecordType::BasePlanFamily) {
                throw new InvalidArgumentException('Commercial base-plan families cannot be copied.');
            }
            $sourceId = $this->stringValue($this->rowValue($source, 'id'), 'Commercial catalogue identity');
            $sourceReference = $this->stringValue($this->rowValue($source, 'stable_reference'),
                'Commercial catalogue reference');
            $latest = DB::table('commercial_catalogue_versions')->where('catalogue_id', $sourceId)
                ->orderByDesc('version')->first();
            if ($latest === null) {
                throw new InvalidArgumentException('Commercial catalogue source version is unavailable for copying.');
            }
            $this->lockIdentity($recordType, $newStableReference);
            if (DB::table('commercial_catalogues')->where('record_type', $recordType->value)
                ->where('stable_reference', $newStableReference)->exists()) {
                throw new InvalidArgumentException('Commercial catalogue copy identity already exists.');
            }
            $definition = new CommercialCatalogueDefinition($recordType, $newStableReference, 1,
                $this->decode($this->stringValue($this->rowValue($latest, 'definition'),
                    'Commercial catalogue source definition')));

            return $this->insertNewCatalogue($definition, $actor, $reason, 'commercial_catalogues.copy');
        }, 3);
    }

    /** @param array<array-key,mixed> $definition */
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
            if ($row === null || $this->integerValue($this->rowValue($row, 'revision')) !== $expectedRevision
                || CommercialCatalogueVersionState::from(
                    $this->stringValue($this->rowValue($row, 'state'), 'Commercial catalogue version state'),
                ) !== CommercialCatalogueVersionState::Draft) {
                throw new InvalidArgumentException('Commercial catalogue version is unavailable for editing.');
            }
            $rowCatalogueId = $this->stringValue($this->rowValue($row, 'catalogue_id'), 'Commercial catalogue identity');
            $catalogue = DB::table('commercial_catalogues')->where('id', $rowCatalogueId)->lockForUpdate()->first();
            if ($catalogue === null || ! CommercialCatalogueRecordState::from(
                $this->stringValue($this->rowValue($catalogue, 'state'), 'Commercial catalogue state'),
            )->allowsVersionChange()) {
                throw new InvalidArgumentException('Commercial catalogue is unavailable for editing.');
            }
            $catalogueId = $this->stringValue($this->rowValue($catalogue, 'id'), 'Commercial catalogue identity');
            $catalogueReference = $this->stringValue($this->rowValue($catalogue, 'stable_reference'),
                'Commercial catalogue reference');
            $rowId = $this->stringValue($this->rowValue($row, 'id'), 'Commercial catalogue version identity');
            $rowVersion = $this->integerValue($this->rowValue($row, 'version'));
            $rowState = $this->stringValue($this->rowValue($row, 'state'), 'Commercial catalogue version state');
            $rowDefinition = $this->stringValue($this->rowValue($row, 'definition'), 'Commercial catalogue definition');
            $contract = new CommercialCatalogueDefinition(
                CommercialCatalogueRecordType::from($this->stringValue($this->rowValue($catalogue, 'record_type'),
                    'Commercial catalogue record type')),
                $catalogueReference, $rowVersion, $definition,
            );
            $this->assertStableDefinitionIdentity($contract->recordType, $this->decode($rowDefinition), $contract->definition);
            $next = $expectedRevision + 1;
            $after = $this->versionSnapshot($catalogueId, $rowId, $contract, CommercialCatalogueVersionState::Draft, $next);
            $before = $this->decodeSnapshot($rowDefinition, $row);
            $this->authority->verify('commercial_catalogue_versions.edit_draft', $actor, $before, $after, $reason);
            DB::table('commercial_catalogue_versions')->where('id', $rowId)->update([
                'revision' => $next, 'definition' => $contract->canonicalJson(),
                'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
            ]);
            $this->history($catalogueId, $rowId, $next, 'version_edited',
                CommercialCatalogueVersionState::from($rowState),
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
            if ($row === null || $this->integerValue($this->rowValue($row, 'revision')) !== $expectedRevision) {
                throw new InvalidArgumentException('Commercial catalogue version is unavailable for transition.');
            }
            $from = CommercialCatalogueVersionState::from(
                $this->stringValue($this->rowValue($row, 'state'), 'Commercial catalogue version state'),
            );
            if (! $from->allowsTransitionTo($target)) {
                throw new InvalidArgumentException('Commercial catalogue version transition is unavailable.');
            }
            $catalogueId = $this->stringValue($this->rowValue($row, 'catalogue_id'), 'Commercial catalogue identity');
            $catalogue = DB::table('commercial_catalogues')->where('id', $catalogueId)->lockForUpdate()->first();
            if ($catalogue === null) {
                throw new InvalidArgumentException('Commercial catalogue is unavailable for transition.');
            }
            if (CommercialCatalogueRecordState::from(
                $this->stringValue($this->rowValue($catalogue, 'state'), 'Commercial catalogue state'),
            ) === CommercialCatalogueRecordState::Archived) {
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
            $catalogueId = $this->stringValue($this->rowValue($catalogue, 'id'), 'Commercial catalogue identity');
            $rowId = $this->stringValue($this->rowValue($row, 'id'), 'Commercial catalogue version identity');
            $after = $this->versionSnapshot($catalogueId, $rowId, $definition, $target, $next);
            $before = $this->decodeSnapshot($this->stringValue($this->rowValue($row, 'definition'),
                'Commercial catalogue definition'), $row);
            $this->authority->verify('commercial_catalogue_versions.transition', $actor, $before, $after, $reason);
            DB::table('commercial_catalogue_versions')->where('id', $rowId)->update([
                'revision' => $next, 'state' => $target->value, 'actor_reference' => $actor->value,
                'reason' => $reason, 'updated_at' => now(),
            ]);
            $this->history($catalogueId, $rowId, $next, 'version_'.$target->value, $from,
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
            $from = CommercialCatalogueRecordState::from(
                $this->stringValue($this->rowValue($row, 'state'), 'Commercial catalogue state'),
            );
            if (! $from->allowsTransitionTo($target)) {
                throw new InvalidArgumentException('Commercial catalogue transition is unavailable.');
            }
            if ($target === CommercialCatalogueRecordState::Active
                && ! DB::table('commercial_catalogue_versions')->where('catalogue_id', $row->id)
                    ->where('state', CommercialCatalogueVersionState::Published->value)->exists()) {
                throw new InvalidArgumentException('An active commercial catalogue requires a published version.');
            }
            $rowId = $this->stringValue($this->rowValue($row, 'id'), 'Commercial catalogue identity');
            $recordType = $this->stringValue($this->rowValue($row, 'record_type'), 'Commercial catalogue record type');
            $stableReference = $this->stringValue($this->rowValue($row, 'stable_reference'),
                'Commercial catalogue reference');
            $rowState = $this->stringValue($this->rowValue($row, 'state'), 'Commercial catalogue state');
            $rowRevision = $this->integerValue($this->rowValue($row, 'revision'));
            $next = $rowRevision + 1;
            $after = ['id' => $rowId, 'record_type' => $recordType, 'stable_reference' => $stableReference,
                'state' => $target->value, 'revision' => $next];
            $before = ['id' => $rowId, 'record_type' => $recordType, 'stable_reference' => $stableReference,
                'state' => $rowState, 'revision' => $rowRevision];
            $this->authority->verify('commercial_catalogues.transition', $actor, $before, $after, $reason);
            DB::table('commercial_catalogues')->where('id', $rowId)->update([
                'revision' => $next, 'state' => $target->value, 'actor_reference' => $actor->value,
                'reason' => $reason, 'updated_at' => now(),
            ]);
            $this->history($rowId, null, $next, 'catalogue_'.$target->value, $from, null,
                $actor, $reason, $after);

            return $next;
        }, 3);
    }

    private function insertNewCatalogue(
        CommercialCatalogueDefinition $definition,
        CanonicalIdentifier $actor,
        string $reason,
        string $operation = 'commercial_catalogues.register',
    ): CanonicalIdentifier {
        $catalogueId = CanonicalIdentifier::generate();
        $versionId = CanonicalIdentifier::generate();
        $after = $this->versionSnapshot($catalogueId->value, $versionId->value, $definition, CommercialCatalogueVersionState::Draft);
        $this->authority->verify($operation, $actor, [], $after, $reason);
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

    /** @param array<string,mixed> $current
     * @param  array<string,mixed>  $candidate
     */
    private function assertStableDefinitionIdentity(
        CommercialCatalogueRecordType $recordType,
        array $current,
        array $candidate,
    ): void {
        if ($recordType === CommercialCatalogueRecordType::BasePlanFamily) {
            $currentFamily = CommercialBasePlanFamilyDefinition::fromArray($current)->family;
            $candidateFamily = CommercialBasePlanFamilyDefinition::fromArray($candidate)->family;
            if ($currentFamily !== $candidateFamily) {
                throw new InvalidArgumentException('Commercial base-plan family identity cannot change.');
            }
        }
        if ($recordType === CommercialCatalogueRecordType::Module) {
            $currentModule = CommercialModuleDefinition::fromArray($current)->moduleId->value;
            $candidateModule = CommercialModuleDefinition::fromArray($candidate)->moduleId->value;
            if ($currentModule !== $candidateModule) {
                throw new InvalidArgumentException('Commercial module identity cannot change.');
            }
        }
        if ($recordType === CommercialCatalogueRecordType::Product) {
            $currentFamily = CommercialProductDefinition::fromArray($current)->family;
            $candidateFamily = CommercialProductDefinition::fromArray($candidate)->family;
            if ($currentFamily !== $candidateFamily) {
                throw new InvalidArgumentException('Commercial product family identity cannot change.');
            }
        }
        if ($recordType === CommercialCatalogueRecordType::Capacity) {
            $currentKind = CommercialCapacityDefinition::fromArray($current)->kind;
            $candidateKind = CommercialCapacityDefinition::fromArray($candidate)->kind;
            if ($currentKind !== $candidateKind) {
                throw new InvalidArgumentException('Commercial capacity kind identity cannot change.');
            }
        }
        if ($recordType === CommercialCatalogueRecordType::PriceBook) {
            $currentPriceBook = CommercialPriceBookDefinition::fromArray($current);
            $candidatePriceBook = CommercialPriceBookDefinition::fromArray($candidate);
            if ($currentPriceBook->productReference !== $candidatePriceBook->productReference
                || $currentPriceBook->productVersion !== $candidatePriceBook->productVersion
                || $currentPriceBook->commercialContextReference !== $candidatePriceBook->commercialContextReference) {
                throw new InvalidArgumentException('Commercial price book identity cannot change.');
            }
        }
        if ($recordType === CommercialCatalogueRecordType::ProviderAgreement) {
            $currentAgreement = CommercialProviderAgreementDefinition::fromArray($current);
            $candidateAgreement = CommercialProviderAgreementDefinition::fromArray($candidate);
            if ($currentAgreement->providerReference !== $candidateAgreement->providerReference) {
                throw new InvalidArgumentException('Commercial provider agreement identity cannot change.');
            }
        }
        if ($recordType === CommercialCatalogueRecordType::AddonType
            && ($current['addon_type'] ?? null) !== ($candidate['addon_type'] ?? null)) {
            throw new InvalidArgumentException('Commercial add-on identity cannot change.');
        }
        if ($recordType === CommercialCatalogueRecordType::Entitlement) {
            $currentEntitlement = CommercialEntitlementDefinition::fromArray($current);
            $candidateEntitlement = CommercialEntitlementDefinition::fromArray($candidate);
            if ($currentEntitlement->valueType !== $candidateEntitlement->valueType
                || $currentEntitlement->unit !== $candidateEntitlement->unit
                || $currentEntitlement->context !== $candidateEntitlement->context
                || $currentEntitlement->composition !== $candidateEntitlement->composition) {
                throw new InvalidArgumentException('Commercial entitlement identity cannot change.');
            }
        }
    }

    /** @return array<string,mixed> */
    private function versionSnapshot(object|string $catalogueId, string $versionId, CommercialCatalogueDefinition $definition,
        CommercialCatalogueVersionState $state, int $revision = 1): array
    {
        return ['catalogue_id' => is_object($catalogueId) ? $this->stringValue($this->rowValue($catalogueId, 'id'),
            'Commercial catalogue identity') : $catalogueId, 'version_id' => $versionId,
            'record_type' => $definition->recordType->value, 'stable_reference' => $definition->stableReference,
            'version' => $definition->version, 'revision' => $revision, 'state' => $state->value,
            'definition' => $definition->definition];
    }

    private function definition(object $catalogue, object $version): CommercialCatalogueDefinition
    {
        return new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::from($this->stringValue($this->rowValue($catalogue, 'record_type'),
                'Commercial catalogue record type')),
            $this->stringValue($this->rowValue($catalogue, 'stable_reference'), 'Commercial catalogue reference'),
            $this->integerValue($this->rowValue($version, 'version')),
            $this->decode($this->stringValue($this->rowValue($version, 'definition'), 'Commercial catalogue definition')),
        );
    }

    /** @return array<string,mixed> */
    private function decodeSnapshot(string $definition, object $row): array
    {
        return ['version_id' => $this->rowValue($row, 'id'), 'version' => $this->rowValue($row, 'version'),
            'revision' => $this->rowValue($row, 'revision'), 'state' => $this->rowValue($row, 'state'),
            'definition' => $this->decode($definition)];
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

        $result = [];
        foreach ($decoded as $key => $item) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Commercial catalogue definition is unavailable.');
            }
            $result[$key] = $item;
        }

        return $result;
    }

    /** @param array<string,mixed> $snapshot */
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

    /** @param array<string,mixed> $value */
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

    private function stringValue(mixed $value, string $label): string
    {
        if (! is_string($value) || $value === '') {
            throw new InvalidArgumentException($label.' is unavailable.');
        }

        return $value;
    }

    private function rowValue(object $row, string $field): mixed
    {
        return get_object_vars($row)[$field] ?? null;
    }

    private function integerValue(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        return 0;
    }
}
