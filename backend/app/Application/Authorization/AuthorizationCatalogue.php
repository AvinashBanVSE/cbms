<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Application\Execution\OperationRegistry;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Development synchronization and role selection read model. No runtime catalogue editor. */
final class AuthorizationCatalogue
{
    public function __construct(private readonly ?AdministrativePathGuard $lockout = null) {}

    public function synchronizeFoundation(OperationRegistry $operations): void
    {
        $definitions = FoundationAuthorization::register($operations);
        DB::transaction(function () use ($definitions): void {
            DB::select("SELECT pg_advisory_xact_lock(hashtextextended('authorization-catalogue', 0))");
            foreach ($definitions as $definition) {
                $resource = $this->registerKey('authorization_resources', $definition['resource']);
                $action = $this->registerKey('authorization_actions', $definition['action']);
                $category = $this->requireString(DB::table('authorization_categories')->where('code', $definition['category'])->value('id'));
                $types = $definition['types'];
                sort($types);
                /** @var object{resource_id: string, action_id: string, category_id: string, applicability: string}|null $existing */
                $existing = DB::table('authorization_permissions')->where('operation_key', $definition['key'])->first();
                if ($existing !== null) {
                    if ($existing->resource_id !== $resource || $existing->action_id !== $action || $existing->category_id !== $category
                        || $this->strings($existing->applicability) !== $types) {
                        throw new InvalidArgumentException('Catalogue identity requires authorized development reconciliation.');
                    }

                    continue;
                }
                DB::table('authorization_permissions')->insert([
                    'id' => CanonicalIdentifier::generate()->value, 'resource_id' => $resource, 'action_id' => $action,
                    'operation_key' => $definition['key'], 'category_id' => $category, 'label' => $definition['key'],
                    'applicability' => json_encode($types, JSON_THROW_ON_ERROR),
                ]);
            }
        }, 3);
    }

    /** @param list<string> $keys
     * @return list<string>
     */
    public function permissionIds(array $keys): array
    {
        $ids = [];
        foreach ($keys as $key) {
            $ids[] = $this->requireString(DB::table('authorization_permissions')->where('operation_key', $key)->value('id'));
        }

        return $ids;
    }

    /**
     * Mutation callers hold the role/template lock; lock the selected permissions in one stable order.
     *
     * @param  list<string>  $ids
     * @param  list<string>  $existing
     * @return list<string>
     */
    public function validateSelection(array $ids, string $ownerType, array $existing = [], bool $requireUnfrozen = false): array
    {
        if (count($ids) !== count(array_unique($ids))) {
            throw new InvalidArgumentException('Duplicate permission selection.');
        }
        $affected = array_unique([...$ids, ...$existing]);
        /** @var list<object{id: string, active: bool, assignable: bool, applicability: string}> $rows */
        $rows = DB::table('authorization_permissions')->whereIn('id', $affected)->orderBy('id')->lock('for share')->get()->all();
        if (count($rows) !== count($affected)) {
            throw new InvalidArgumentException('Permission selection unavailable.');
        }
        foreach ($rows as $row) {
            $kept = in_array($row->id, $ids, true);
            $already = in_array($row->id, $existing, true);
            if ((! $row->active && ($requireUnfrozen || $kept !== $already))
                || ($kept && (! in_array($ownerType, $this->strings($row->applicability), true) || (! $already && ! $row->assignable)))) {
                throw new InvalidArgumentException('Ineligible permission selection.');
            }
        }
        sort($ids);

        return $ids;
    }

    /**
     * Returns the current registered permission for exact target applicability and the emergency cutoff.
     * The central evaluator owns authorization and holds the owning transaction through execution.
     */
    public function availableOperation(string $key, string $targetKind): CanonicalIdentifier
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Operation availability requires the owning transaction.');
        }
        /** @var object{id: string, active: bool, applicability: string}|null $permission */
        $permission = DB::table('authorization_permissions')->where('operation_key', $key)->lock('for share')->first();
        if ($permission === null || ! $permission->active || ! in_array($targetKind, $this->strings($permission->applicability), true)) {
            throw new InvalidArgumentException('Operation unavailable.');
        }

        return CanonicalIdentifier::fromString($permission->id);
    }

    public function setActive(RoleOwner $main, string $key, bool $expected, bool $active, RoleChangeAuthority $authority): void
    {
        $this->govern($main, $key, $active ? 'unfreeze' : 'freeze', 'active', $expected, $active, $authority);
    }

    public function setAssignable(RoleOwner $main, string $key, bool $expected, bool $assignable, RoleChangeAuthority $authority): void
    {
        $this->govern($main, $key, 'set_assignability', 'assignable', $expected, $assignable, $authority);
    }

    public function changeLabel(RoleOwner $main, string $key, string $expected, string $label, RoleChangeAuthority $authority): void
    {
        if (trim($label) === '') {
            throw new InvalidArgumentException('Permission label unavailable.');
        }
        $this->govern($main, $key, 'label', 'label', $expected, trim($label), $authority);
    }

    private function govern(
        RoleOwner $main,
        string $key,
        string $action,
        string $column,
        string|bool $expected,
        string|bool $replacement,
        RoleChangeAuthority $authority,
    ): void {
        DB::transaction(function () use ($main, $key, $action, $column, $expected, $replacement, $authority): void {
            SecurityChangeFence::acquire();
            if ($main->type !== 'main' || ! DB::table('main_portal_identity')->where('id', $main->id->value)->exists()) {
                throw new InvalidArgumentException('Catalogue governance requires Main Portal authority.');
            }
            $query = DB::table('authorization_permissions')->where('operation_key', $key);
            $id = $this->requireString((clone $query)->lockForUpdate()->value('id'));
            if ($query->value($column) !== $expected || $expected === $replacement) {
                throw new InvalidArgumentException('Catalogue governance selection is stale.');
            }
            $authority->assertCurrent('permission_catalogue.'.$action, $main, CanonicalIdentifier::fromString($id), [$id], [$id], []);
            $query->update([$column => $replacement]);
            if ($column === 'active') {
                $this->lockout?->assertPreserved();
            }
        }, 3);
    }

    /** Only an authorized development reconciliation calls this operation. */
    public function reclassify(string $key, string $expected, string $replacement): void
    {
        DB::transaction(function () use ($key, $expected, $replacement): void {
            /** @var object{id: string, category_id: string}|null $permission */
            $permission = DB::table('authorization_permissions')->where('operation_key', $key)->lockForUpdate()->first();
            $old = $this->requireString(DB::table('authorization_categories')->where('code', $expected)->value('id'));
            $new = $this->requireString(DB::table('authorization_categories')->where('code', $replacement)->value('id'));
            if ($permission === null || $permission->category_id !== $old || $old === $new) {
                throw new InvalidArgumentException('Stale permission classification.');
            }
            DB::table('authorization_category_history')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'permission_id' => $permission->id,
                'previous_category_id' => $old, 'current_category_id' => $new, 'recorded_at' => now(),
            ]);
            DB::table('authorization_permissions')->where('id', $permission->id)->update(['category_id' => $new]);
        }, 3);
    }

    /** @return list<string> */
    public function strings(string $json): array
    {
        $items = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($items) || ! array_is_list($items)) {
            throw new InvalidArgumentException('Invalid catalogue list.');
        }

        return array_map($this->requireString(...), $items);
    }

    private function registerKey(string $table, string $key): string
    {
        $id = DB::table($table)->where('key', $key)->value('id');
        if ($id === null) {
            $id = CanonicalIdentifier::generate()->value;
            DB::table($table)->insert(['id' => $id, 'key' => $key]);
        }

        return $this->requireString($id);
    }

    private function requireString(mixed $value): string
    {
        return is_string($value) ? $value : throw new InvalidArgumentException('Unknown catalogue identity.');
    }
}
