<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\AdministrativeLockout;
use App\Application\Authorization\RoleOwner;
use App\Shared\DataGovernance\DataElementRegistry;
use App\Shared\DataGovernance\EffectiveClassificationResolver;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Non-serving Organization-only strengthening/removal writer with versioned immutable history. */
final class OrganizationClassificationGovernance
{
    public function __construct(private readonly DataElementRegistry $elements) {}

    /** @throws JsonException */
    public function strengthen(
        RoleOwner $organization,
        string $elementIdentity,
        CanonicalIdentifier $targetBusiness,
        int $expectedVersion,
        CanonicalIdentifier $actor,
        string $reason,
        DataProtectionChangeAuthority $authority,
    ): int {
        return DB::transaction(function () use ($organization, $elementIdentity, $targetBusiness, $expectedVersion,
            $actor, $reason, $authority): int {
            $this->requireTransaction();
            AdministrativeLockout::serializeChange();
            $element = $this->elements->getByIdentity($elementIdentity);
            if ($organization->type !== 'organization' || ! $element->customerCustomizable
                || $element->baseline !== 'normal' || $element->nonDisclosable
                || (new EffectiveClassificationResolver)->resolve($element, $this->elements->resourceBoundary($element->resource)) !== 'normal'
                || $reason === '' || trim($reason) !== $reason || $expectedVersion < 0) {
                throw new InvalidArgumentException('Organization classification request is ineligible.');
            }
            $this->assertTarget($organization, $targetBusiness);
            $accounts = $this->affectedAccounts($organization, $targetBusiness);
            /** @var object{id: string, organization_id: string, target_business_id: string, element_identity: string,
             * resource_key: string, field_key: string, classification: string, state: string, version: int}|null $record
             */
            $record = DB::table('organization_data_classifications')
                ->where('organization_id', $organization->id->value)->where('element_identity', $elementIdentity)
                ->where('target_business_id', $targetBusiness->value)->lockForUpdate()->first();
            if (($record === null && $expectedVersion !== 0)
                || ($record !== null && ($record->version !== $expectedVersion || $record->state !== 'Removed'))) {
                throw new InvalidArgumentException('Classification request is stale or already active.');
            }
            $nextVersion = $expectedVersion + 1;
            $snapshot = ['organization_id' => $organization->id->value, 'target_business_id' => $targetBusiness->value,
                'element_identity' => $elementIdentity, 'resource_key' => $element->resource, 'field_key' => $element->field,
                'baseline' => $element->baseline, 'classification' => 'sensitive', 'state' => 'Active',
                'version' => $nextVersion, 'reason' => $reason];
            $authority->authorize(new DataProtectionChange('classifications.customize', $organization,
                $record === null ? $targetBusiness : CanonicalIdentifier::fromString($record->id),
                $record === null ? [] : [$this->encode($this->snapshot($record))],
                [$this->encode($snapshot)], $accounts, $actor, $reason, $targetBusiness));

            if ($record === null) {
                $id = CanonicalIdentifier::generate()->value;
                DB::table('organization_data_classifications')->insert([
                    'id' => $id, 'organization_id' => $organization->id->value,
                    'target_business_id' => $targetBusiness->value, 'element_identity' => $elementIdentity,
                    'resource_key' => $element->resource, 'field_key' => $element->field,
                    'classification' => 'sensitive', 'state' => 'Active', 'version' => $nextVersion,
                    'created_by' => $actor->value, 'updated_by' => $actor->value, 'reason' => $reason,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->appendHistory($id, $nextVersion, 'Strengthened', $actor, $reason, $snapshot);
            } else {
                $id = $record->id;
                $this->appendHistory($id, $nextVersion, 'Restored', $actor, $reason, $snapshot);
                DB::table('organization_data_classifications')->where('id', $id)->update([
                    'state' => 'Active', 'version' => $nextVersion, 'updated_by' => $actor->value,
                    'reason' => $reason, 'updated_at' => now(),
                ]);
            }

            return $nextVersion;
        }, 3);
    }

    /** @throws JsonException */
    public function remove(
        RoleOwner $organization,
        string $elementIdentity,
        CanonicalIdentifier $targetBusiness,
        int $expectedVersion,
        CanonicalIdentifier $actor,
        string $reason,
        DataProtectionChangeAuthority $authority,
    ): int {
        return DB::transaction(function () use ($organization, $elementIdentity, $targetBusiness, $expectedVersion,
            $actor, $reason, $authority): int {
            $this->requireTransaction();
            AdministrativeLockout::serializeChange();
            $element = $this->elements->getByIdentity($elementIdentity);
            if ($organization->type !== 'organization' || ! $element->customerCustomizable
                || $element->baseline !== 'normal' || $element->nonDisclosable
                || $reason === '' || trim($reason) !== $reason || $expectedVersion < 1) {
                throw new InvalidArgumentException('Organization classification removal is ineligible.');
            }
            $this->assertTarget($organization, $targetBusiness);
            $accounts = $this->affectedAccounts($organization, $targetBusiness);
            /** @var object{id: string, organization_id: string, target_business_id: string, element_identity: string,
             * resource_key: string, field_key: string, classification: string, state: string, version: int}|null $record
             */
            $record = DB::table('organization_data_classifications')->where('organization_id', $organization->id->value)
                ->where('target_business_id', $targetBusiness->value)->where('element_identity', $elementIdentity)
                ->lockForUpdate()->first();
            if ($record === null || $record->version !== $expectedVersion || $record->state !== 'Active') {
                throw new InvalidArgumentException('Classification configuration is unavailable or stale.');
            }
            $nextVersion = $expectedVersion + 1;
            $snapshot = [...$this->snapshot($record), 'state' => 'Removed', 'version' => $nextVersion, 'reason' => $reason];
            $authority->authorize(new DataProtectionChange('classifications.customize', $organization, CanonicalIdentifier::fromString($record->id),
                [$this->encode($this->snapshot($record))], [$this->encode($snapshot)], $accounts, $actor, $reason, $targetBusiness));
            $this->appendHistory($record->id, $nextVersion, 'Removed', $actor, $reason, $snapshot);
            DB::table('organization_data_classifications')->where('id', $record->id)->update([
                'state' => 'Removed', 'version' => $nextVersion, 'updated_by' => $actor->value,
                'reason' => $reason, 'updated_at' => now(),
            ]);

            return $nextVersion;
        }, 3);
    }

    /** @return list<array{version: int, event: string, recorded_at: string}> */
    public function history(RoleOwner $organization, CanonicalIdentifier $targetBusiness, string $elementIdentity,
        DataProtectionChangeAuthority $authority): array
    {
        return DB::transaction(function () use ($organization, $targetBusiness, $elementIdentity, $authority): array {
            DB::select("SELECT pg_advisory_xact_lock_shared(hashtextextended('cbms-independent-administrative-paths', 0))");
            $this->assertTarget($organization, $targetBusiness);
            $id = DB::table('organization_data_classifications')->where('organization_id', $organization->id->value)
                ->where('target_business_id', $targetBusiness->value)->where('element_identity', $elementIdentity)
                ->sharedLock()->value('id');
            $authority->authorize(new DataProtectionChange('classifications.view', $organization,
                $targetBusiness, [], [], [], targetBusiness: $targetBusiness));
            if (! is_string($id)) {
                return [];
            }
            (new SafeManagementProjection($this->elements))->requireFields('classification_history_projection',
                $id, ['version', 'event', 'recorded_at']);
            /** @var list<object{version: int, event: string, recorded_at: string}> $rows */
            $rows = DB::table('organization_data_classification_history')->where('configuration_id', $id)
                ->orderBy('version')->sharedLock()->get(['version', 'event', 'recorded_at'])->all();

            return array_map(static fn (object $row): array => ['version' => $row->version, 'event' => $row->event,
                'recorded_at' => $row->recorded_at], $rows);
        }, 3);
    }

    private function assertTarget(RoleOwner $organization, CanonicalIdentifier $target): void
    {
        if (! DB::table('business_entities')->where('id', $organization->id->value)
            ->where('kind', 'organization')->where('state', 'Active')->sharedLock()->exists()) {
            throw new InvalidArgumentException('Classification Organization is unavailable.');
        }
        $row = DB::table('business_entities')->where('id', $target->value)->where('state', 'Active')
            ->sharedLock()->first(['kind', 'parent_organization_id']);
        if ($row === null || ! (($row->kind === 'organization' && $target->value === $organization->id->value)
            || (in_array($row->kind, ['distributor', 'shop'], true)
                && $row->parent_organization_id === $organization->id->value))) {
            throw new InvalidArgumentException('Classification target is outside the exact Organization boundary.');
        }
    }

    /** @return list<string> */
    private function affectedAccounts(RoleOwner $organization, CanonicalIdentifier $target): array
    {
        if ($target->value === $organization->id->value) {
            /** @var list<string> $accounts */
            $accounts = DB::table('customer_account_bindings as binding')
                ->join('user_masters as user', 'user.id', '=', 'binding.user_id')
                ->where('binding.organization_id', $organization->id->value)->where('user.state', 'Active')
                ->orderBy('user.id')->lockForUpdate()->pluck('user.id')->all();
        } else {
            /** @var list<string> $accounts */
            $accounts = DB::table('user_business_associations as association')
                ->join('user_masters as user', 'user.id', '=', 'association.user_id')
                ->where('association.unit_id', $target->value)->whereNull('association.ended_at')
                ->where('user.state', 'Active')->orderBy('user.id')->lockForUpdate()->pluck('user.id')->all();
            /** @var list<string> $roleAccounts */
            $roleAccounts = DB::table('authorization_role_assignments as assignment')
                ->join('authorization_roles as role', 'role.id', '=', 'assignment.role_id')
                ->join('user_masters as user', 'user.id', '=', 'assignment.account_id')
                ->where('role.owner_id', $target->value)->where('role.owner_kind', 'unit')
                ->where('role.state', 'Active')->whereNull('assignment.ended_at')->where('user.state', 'Active')
                ->orderBy('user.id')->lockForUpdate()->pluck('user.id')->all();
            $accounts = [...$accounts, ...$roleAccounts];
        }

        $accounts = array_values(array_unique($accounts));
        sort($accounts);

        return $accounts;
    }

    /** @param object{id: string, organization_id: string, target_business_id: string, element_identity: string,
     * resource_key: string, field_key: string, classification: string, state: string, version: int} $record
     * @return array<string, string|int>
     */
    private function snapshot(object $record): array
    {
        return ['organization_id' => $record->organization_id, 'target_business_id' => $record->target_business_id,
            'element_identity' => $record->element_identity, 'resource_key' => $record->resource_key,
            'field_key' => $record->field_key, 'classification' => $record->classification,
            'state' => $record->state, 'version' => (int) $record->version];
    }

    /** @param array<string, mixed> $snapshot
     * @throws JsonException
     */
    private function appendHistory(string $id, int $version, string $event, CanonicalIdentifier $actor,
        string $reason, array $snapshot): void
    {
        DB::table('organization_data_classification_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'configuration_id' => $id, 'version' => $version,
            'event' => $event, 'actor_id' => $actor->value, 'reason' => $reason,
            'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'recorded_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $snapshot */
    private function encode(array $snapshot): string
    {
        try {
            return json_encode($snapshot, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Classification evidence cannot be encoded.', previous: $exception);
        }
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Classification governance requires its owning transaction.');
        }
    }
}
