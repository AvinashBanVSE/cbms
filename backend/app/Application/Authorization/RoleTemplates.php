<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Versioned templates only. No operation here creates an account, assignment or Role. */
final class RoleTemplates
{
    public function __construct(private readonly AuthorizationCatalogue $catalogue, private readonly RoleChangeAuthority $authority) {}

    /** Requires the actual Main Portal and caller authority. Not an installation seed. */
    public function publishInitialProfile(RoleOwner $main, string $eligibleType): TemplateSelection
    {
        if ($main->type !== 'main') {
            throw new InvalidArgumentException('Global templates require Main Portal ownership.');
        }
        $profile = FoundationAuthorization::profile($eligibleType);

        return DB::transaction(function () use ($main, $eligibleType, $profile): TemplateSelection {
            SecurityChangeFence::acquire();
            DB::select("SELECT pg_advisory_xact_lock(hashtextextended('authorization-initial-profiles', 0))");
            if (DB::table('authorization_initial_profiles')->where('entity_kind', $eligibleType)->exists()) {
                throw new InvalidArgumentException('Initial profile is already defined.');
            }
            $selection = $this->create($main, $profile['name'], $this->catalogue->permissionIds($profile['permissions']),
                globalEligibility: $eligibleType);
            DB::table('authorization_initial_profiles')->insert([
                'entity_kind' => $eligibleType, 'template_id' => $selection->id->value,
            ]);

            return $selection;
        }, 3);
    }

    /** @param list<string> $permissions */
    public function create(
        RoleOwner $owner,
        string $name,
        array $permissions,
        ?TemplateSelection $globalSource = null,
        ?string $globalEligibility = null,
        string $description = '',
    ): TemplateSelection {
        return DB::transaction(function () use ($owner, $name, $permissions, $globalSource, $globalEligibility, $description): TemplateSelection {
            SecurityChangeFence::acquire();
            if (trim($name) === '' || ($globalEligibility !== null && ($owner->type !== 'main' || $globalSource !== null))) {
                throw new InvalidArgumentException('Template creation is ineligible.');
            }
            if ($globalSource !== null) {
                $source = $this->locked($globalSource->id);
                if ($source->kind !== 'global' || $source->version !== $globalSource->version || $source->archived_at !== null
                    || $source->eligible_kind !== $owner->type) {
                    throw new InvalidArgumentException('Global template source is ineligible.');
                }
                $this->catalogue->validateSelection($this->history($globalSource), $owner->type, requireUnfrozen: true);
            }
            $type = $globalEligibility ?? $owner->type;
            $ids = $this->catalogue->validateSelection($permissions, $type);
            $id = CanonicalIdentifier::generate();
            $this->authority->assertCurrent('templates.create', $owner, $id, [], $ids, []);
            DB::table('authorization_templates')->insert([
                'id' => $id->value, 'owner_kind' => $owner->type, 'owner_id' => $owner->id->value,
                'kind' => $globalEligibility !== null ? 'global' : ($globalSource === null ? 'local' : 'override'),
                'eligible_kind' => $type, 'source_id' => $globalSource?->id->value, 'source_version' => $globalSource?->version,
                'version' => 1,
            ]);
            $selection = new TemplateSelection($id, 1);
            $this->record($selection, $name, $description, $ids, $globalSource?->version);

            return $selection;
        }, 3);
    }

    /** @param list<string> $permissions */
    public function revise(
        RoleOwner $owner,
        TemplateSelection $current,
        string $name,
        array $permissions,
        string $description = '',
        ?TemplateSelection $refreshedGlobal = null,
    ): TemplateSelection {
        return DB::transaction(function () use ($owner, $current, $name, $permissions, $description, $refreshedGlobal): TemplateSelection {
            SecurityChangeFence::acquire();
            $row = $this->owned($owner, $current);
            if (trim($name) === '') {
                throw new InvalidArgumentException('Template name unavailable.');
            }
            $previous = $this->history($current);
            $sourceVersion = $row->source_version;
            if ($refreshedGlobal !== null) {
                $expected = $this->refreshSelection($owner, $current, $refreshedGlobal);
                $reviewed = $permissions;
                sort($reviewed);
                if ($reviewed !== $expected) {
                    throw new InvalidArgumentException('Template refresh requires the reviewed selection.');
                }
                $sourceVersion = $refreshedGlobal->version;
            }
            $ids = $this->catalogue->validateSelection($permissions, $row->eligible_kind, $previous);
            if (DB::table('authorization_initial_profiles')->where('template_id', $current->id->value)->exists()) {
                $defined = $this->catalogue->permissionIds(FoundationAuthorization::profile($row->eligible_kind)['permissions']);
                sort($defined);
                if ($ids !== $defined) {
                    throw new InvalidArgumentException('Initial profile must preserve its approved administrative capabilities.');
                }
            }
            $this->authority->assertCurrent('templates.revise', $owner, $current->id, $previous, $ids, []);
            $next = new TemplateSelection($current->id, $current->version + 1);
            $this->record($next, $name, $description, $ids, $sourceVersion);
            DB::table('authorization_templates')->where('id', $current->id->value)->update([
                'version' => $next->version, 'source_version' => $sourceVersion,
            ]);

            return $next;
        }, 3);
    }

    /** @return list<string> Exact three-way set comparison preserves intentional local changes. */
    public function refreshSelection(RoleOwner $owner, TemplateSelection $local, TemplateSelection $latest): array
    {
        return DB::transaction(function () use ($owner, $local, $latest): array {
            $override = $this->owned($owner, $local);
            $global = $this->locked($latest->id);
            if ($override->kind !== 'override' || $override->source_id !== $latest->id->value
                || $override->source_version === null || $global->archived_at !== null || $global->version !== $latest->version) {
                throw new InvalidArgumentException('Template refresh source unavailable.');
            }
            $original = $this->history(new TemplateSelection($latest->id, $override->source_version));
            $current = $this->history($local);
            $incoming = $this->history($latest);
            $this->catalogue->validateSelection($current, $owner->type, $current, requireUnfrozen: true);
            $this->catalogue->validateSelection($incoming, $owner->type, $original, requireUnfrozen: true);
            $selection = array_values(array_unique([
                ...array_diff($incoming, array_diff($original, $current)),
                ...array_diff($current, $original),
            ]));
            sort($selection);

            return $selection;
        }, 3);
    }

    public function archive(RoleOwner $owner, TemplateSelection $selection): void
    {
        DB::transaction(function () use ($owner, $selection): void {
            SecurityChangeFence::acquire();
            $this->owned($owner, $selection);
            $prior = $this->history($selection);
            $this->catalogue->validateSelection([], $owner->type, $prior, requireUnfrozen: true);
            $this->authority->assertCurrent('templates.archive', $owner, $selection->id, $prior, [], []);
            DB::table('authorization_templates')->where('id', $selection->id->value)->update(['archived_at' => now()]);
        }, 3);
    }

    public function prefer(RoleOwner $owner, TemplateSelection $global, TemplateSelection $selected): void
    {
        DB::transaction(function () use ($owner, $global, $selected): void {
            SecurityChangeFence::acquire();
            $source = $this->locked($global->id);
            $choice = $this->locked($selected->id);
            if ($source->kind !== 'global' || $source->eligible_kind !== $owner->type || $source->version !== $global->version
                || $source->archived_at !== null || $choice->version !== $selected->version || $choice->archived_at !== null
                || ($selected->id->value !== $global->id->value && ($choice->kind !== 'override' || $choice->source_id !== $global->id->value
                    || $choice->owner_id !== $owner->id->value || $choice->owner_kind !== $owner->type))) {
                throw new InvalidArgumentException('Template preference unavailable.');
            }
            $ids = $this->history($selected);
            $this->catalogue->validateSelection($ids, $owner->type, $ids, requireUnfrozen: true);
            $this->authority->assertCurrent('templates.prefer', $owner, $selected->id, [], $ids, []);
            DB::table('authorization_template_choices')->upsert([
                'owner_kind' => $owner->type, 'owner_id' => $owner->id->value,
                'global_template_id' => $global->id->value, 'selected_template_id' => $selected->id->value,
            ], ['owner_kind', 'owner_id', 'global_template_id'], ['selected_template_id']);
        }, 3);
    }

    /** @return list<string> Snapshot for explicit role creation/refresh while holding the owner transaction. */
    public function forRole(RoleOwner $owner, TemplateSelection $selection): array
    {
        $template = $this->locked($selection->id);
        if ($template->archived_at !== null || $template->version !== $selection->version || $template->eligible_kind !== $owner->type
            || ($template->kind !== 'global' && ($template->owner_kind !== $owner->type || $template->owner_id !== $owner->id->value))) {
            throw new InvalidArgumentException('Role template unavailable.');
        }

        return $this->history($selection);
    }

    /** @return object{owner_kind: string, owner_id: string, kind: string, eligible_kind: string, source_id: ?string, source_version: ?int, archived_at: ?string, version: int} */
    private function locked(CanonicalIdentifier $id): object
    {
        /** @var object{owner_kind: string, owner_id: string, kind: string, eligible_kind: string, source_id: ?string, source_version: ?int, archived_at: ?string, version: int}|null $row */
        $row = DB::table('authorization_templates')->where('id', $id->value)->lockForUpdate()->first();

        return $row ?? throw new InvalidArgumentException('Template unavailable.');
    }

    /** @return object{eligible_kind: string, kind: string, source_id: ?string, source_version: ?int} */
    private function owned(RoleOwner $owner, TemplateSelection $selection): object
    {
        $row = $this->locked($selection->id);
        if ($row->owner_kind !== $owner->type || $row->owner_id !== $owner->id->value
            || $row->version !== $selection->version || $row->archived_at !== null) {
            throw new InvalidArgumentException('Template unavailable.');
        }

        return $row;
    }

    /** @return list<string> */
    private function history(TemplateSelection $selection): array
    {
        $json = DB::table('authorization_template_versions')->where('template_id', $selection->id->value)
            ->where('version', $selection->version)->value('permission_ids');

        return is_string($json) ? $this->catalogue->strings($json) : throw new InvalidArgumentException('Template version unavailable.');
    }

    /** @param list<string> $permissions */
    private function record(TemplateSelection $selection, string $name, string $description, array $permissions, ?int $sourceVersion): void
    {
        DB::table('authorization_template_versions')->insert([
            'template_id' => $selection->id->value, 'version' => $selection->version,
            'name' => $name, 'description' => $description, 'source_version' => $sourceVersion,
            'permission_ids' => json_encode($permissions, JSON_THROW_ON_ERROR), 'recorded_at' => now(),
        ]);
    }
}
