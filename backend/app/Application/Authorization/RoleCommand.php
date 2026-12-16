<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Application\DataProtection\ClearanceRoleReviews;
use App\Application\DataProtection\DataProtectionChange;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Immutable Role, assignment or Template intent. Capture impact from locked owner records, never from input. */
final readonly class RoleCommand
{
    /** @var list<string> */
    public array $permissions;

    /** @param list<string> $permissions */
    public function __construct(
        public string $operation,
        public RoleOwner $owner,
        public string $reason,
        public ?CanonicalIdentifier $record = null,
        public int $version = 0,
        public string $name = '',
        public string $description = '',
        array $permissions = [],
        public ?CanonicalIdentifier $subject = null,
        public ?TemplateSelection $source = null,
        public string $templateName = '',
        public ?string $globalEligibility = null,
    ) {
        $create = in_array($operation, ['roles.create', 'templates.create', 'roles.create_with_template'], true);
        $definition = $create || in_array($operation, ['roles.revise', 'templates.revise'], true);
        $assignment = in_array($operation, ['assignments.grant', 'assignments.revoke'], true);
        if (! in_array($operation, FoundationAuthorization::ROLE_OPERATIONS, true) || trim($reason) === ''
            || ($create ? $record !== null || $version !== 0 : $record === null || $version < 1)
            || ($assignment !== ($subject !== null))
            || (($definition || $operation === 'templates.from_role') !== (trim($name) !== ''))
            || (! $definition && ($permissions !== [] || $description !== ''))
            || ($operation === 'roles.create_with_template' && $description !== '')
            || (($operation === 'roles.create_with_template') !== (trim($templateName) !== ''))
            || ($globalEligibility !== null && ($operation !== 'templates.create' || $owner->type !== 'main'))
            || ($operation === 'templates.prefer' && $source === null)
            || ($source !== null && ! in_array($operation, ['roles.create', 'roles.revise', 'templates.create', 'templates.revise', 'templates.prefer'], true))
            || ($source !== null && str_starts_with($operation, 'roles.') && $permissions !== [])) {
            throw new InvalidArgumentException('Invalid Role command.');
        }
        foreach ($permissions as $permission) {
            CanonicalIdentifier::fromString($permission);
        }
        sort($permissions, SORT_STRING);
        $this->permissions = $permissions;
    }

    /** @return list<string> Creation checks in the order of the owning writers. */
    public function nestedCreations(): array
    {
        return match ($this->operation) {
            'roles.create_with_template' => ['templates.create', 'roles.create'],
            'templates.from_role' => ['templates.create'],
            default => [],
        };
    }

    public function target(?string $operation = null): string
    {
        if (in_array($operation, $this->nestedCreations(), true)) {
            return $this->owner->id->value;
        }

        return ($this->record ?? $this->owner->id)->value;
    }

    /** @return array<string,mixed> */
    public function payload(): array
    {
        return ['operation' => $this->operation, 'owner' => $this->owner->id->value, 'kind' => $this->owner->type,
            'record' => $this->record?->value, 'version' => $this->version, 'name' => $this->name,
            'description' => $this->description, 'permissions' => $this->permissions, 'subject' => $this->subject?->value,
            'source' => $this->source?->id->value, 'source_version' => $this->source?->version,
            'template_name' => $this->templateName, 'eligibility' => $this->globalEligibility, 'reason' => $this->reason,
            'clearance_sources' => $this->clearanceSources()];
    }

    /** Current grant versions are part of the frozen intent, not an authority supplied by the caller.
     * @return list<array{id:string,version:int}>
     */
    private function clearanceSources(): array
    {
        if (! in_array($this->operation, ['assignments.grant', 'roles.reactivate'], true) || $this->record === null) {
            return [];
        }
        SecurityChangeFence::assertHeld();

        return array_map(static fn (object $grant): array => ['id' => $grant->id, 'version' => $grant->version],
            ClearanceRoleReviews::activeGrants($this->record->value));
    }

    /** Exact independent management operations required by the owning Role writer.
     * @return list<DataProtectionChange>
     */
    public function clearanceChanges(): array
    {
        $sources = $this->clearanceSources();
        if ($sources === []) {
            return [];
        }
        $role = $this->record ?? throw new InvalidArgumentException('Missing Role.');
        $grants = array_column($sources, 'id');
        $accounts = $this->beneficiaries();
        $changes = [];
        if ($this->operation === 'assignments.grant') {
            $changes[] = new DataProtectionChange('clearances.expand', $this->owner, $role, [], $grants, $accounts);
        }
        if ($this->operation === 'roles.reactivate' || DB::table('authorization_role_assignments')
            ->where('role_id', $role->value)->where('account_id', $this->subject?->value)->whereNotNull('ended_at')->exists()) {
            $changes[] = new DataProtectionChange('clearances.restore', $this->owner, $role, [], $grants, $accounts);
        }

        return $changes;
    }

    /** @return list<string> */
    public function beneficiaries(): array
    {
        SecurityChangeFence::assertHeld();
        if ($this->operation === 'assignments.grant') {
            $account = $this->subject ?? throw new InvalidArgumentException('Missing assignment account.');
            $scope = new AuthorityScope;
            $home = $scope->accountContext($account);
            if ($home->id->value !== $this->owner->id->value
                && (! $scope->isDirectChild($home, $this->owner) || ! $scope->associated($account, $this->owner))) {
                throw new InvalidArgumentException('Assignment account outside the Role owner.');
            }

            return [$account->value];
        }
        $query = DB::table('authorization_role_assignments')->where('role_id', $this->target());
        if ($this->operation === 'assignments.revoke') {
            $account = $query->where('id', $this->subject?->value)->sharedLock()->value('account_id');

            return is_string($account) ? [$account] : throw new InvalidArgumentException('Assignment unavailable.');
        }
        if (! in_array($this->operation, ['roles.revise', 'roles.deactivate', 'roles.reactivate', 'roles.archive'], true)) {
            return [];
        }
        /** @var list<string> $accounts */
        $accounts = $query->whereNull('ended_at')->orderBy('account_id')->sharedLock()->pluck('account_id')->all();

        return $accounts;
    }

    /** @return array{list<string>,list<string>} */
    public function selections(AuthorizationCatalogue $catalogue, RoleTemplates $templates, bool $current): array
    {
        SecurityChangeFence::assertHeld();
        $prior = [];
        $kind = $this->globalEligibility ?? $this->owner->type;
        if ($this->record !== null) {
            $template = in_array($this->operation, ['templates.revise', 'templates.archive', 'templates.prefer'], true);
            $type = $template ? 'template' : 'role';
            /** @var object{owner_id:string,owner_kind:string,version:int,eligible_kind?:string,archived_at?:?string,state?:string}|null $record */
            $record = DB::table('authorization_'.$type.'s')->where('id', $this->record->value)->sharedLock()->first();
            if ($record === null || ($this->operation !== 'templates.prefer'
                && ($record->owner_id !== $this->owner->id->value || $record->owner_kind !== $this->owner->type))
                || ($current && ($record->version !== $this->version
                    || ($template ? ($record->archived_at ?? null) !== null : ($record->state ?? null) === 'Archived')))) {
                throw new InvalidArgumentException('Role definition unavailable.');
            }
            if ($this->operation === 'templates.prefer') {
                $templates->forRole($this->owner, new TemplateSelection($this->record, $this->version));
                $templates->forRole($this->owner, $this->source ?? throw new InvalidArgumentException('Missing global template.'));
            }
            if ($template && isset($record->eligible_kind)) {
                $kind = $record->eligible_kind;
            }
            $permissions = DB::table('authorization_'.$type.'_versions')->where($type.'_id', $this->record->value)
                ->where('version', $this->version)->value('permission_ids');
            $prior = is_string($permissions) ? $catalogue->strings($permissions) : throw new InvalidArgumentException('Missing Role version.');
        }
        $requested = $this->permissions;
        if ($this->source !== null && str_starts_with($this->operation, 'roles.')) {
            $requested = $templates->forRole($this->owner, $this->source);
        }
        [$before, $after] = match ($this->operation) {
            'assignments.grant', 'templates.prefer' => [[], $prior],
            'roles.deactivate', 'roles.reactivate', 'templates.from_role' => [$prior, $prior],
            'roles.archive', 'templates.archive', 'assignments.revoke' => [$prior, []],
            default => [$prior, $requested],
        };

        return [$before, $catalogue->validateSelection($after, $kind, $before, true)];
    }

    /** @return non-empty-list<string> */
    public function effects(): array
    {
        $prefix = $this->owner->id->value.':';
        $keys = [];
        if ($this->record !== null) {
            $keys[] = hash('sha256', $prefix.'record:'.$this->record->value);
        } else {
            $keys[] = hash('sha256', $prefix.($this->operation === 'templates.create' ? 'template:' : 'role:').mb_strtolower(trim($this->name)));
        }
        if (in_array($this->operation, ['templates.from_role', 'roles.create_with_template'], true)) {
            $keys[] = hash('sha256', $prefix.'template:'.mb_strtolower(trim($this->templateName ?: $this->name)));
        }
        if ($this->operation === 'templates.prefer') {
            $keys[] = hash('sha256', $prefix.'preference:'.$this->source?->id->value);
        }

        return $keys;
    }

    public function historyExists(string $result): bool
    {
        SecurityChangeFence::assertHeld();
        if (str_starts_with($this->operation, 'assignments.')) {
            $query = DB::table('authorization_role_assignments')->where('id', $result)->where('role_id', $this->target());

            return $this->operation === 'assignments.grant'
                ? $query->where('account_id', $this->subject?->value)->exists()
                : $result === $this->subject?->value && $query->whereNotNull('ended_at')->exists();
        }
        if ($this->operation === 'templates.prefer') {
            return DB::table('authorization_template_choices')->where('owner_id', $this->owner->id->value)
                ->where('global_template_id', $this->source?->id->value)->where('selected_template_id', $result)->exists();
        }
        if ($this->operation === 'templates.archive') {
            return $result === $this->target() && DB::table('authorization_templates')->where('id', $result)
                ->where('version', $this->version)->where('owner_id', $this->owner->id->value)->whereNotNull('archived_at')->exists();
        }
        $type = str_starts_with($this->operation, 'templates.') ? 'template' : 'role';
        $version = $this->operation === 'templates.from_role' ? 1 : $this->version + 1;
        $history = DB::table('authorization_'.$type.'_versions')->where($type.'_id', $result)->where('version', $version);
        if ($this->operation === 'roles.create_with_template') {
            $template = (clone $history)->value('template_id');
            if (! is_string($template) || ! DB::table('authorization_template_versions')
                ->where('template_id', $template)->where('version', 1)->where('name', $this->templateName)->exists()) {
                return false;
            }
        }

        return ($version === 1 || $result === $this->target()) && $history->exists()
            && DB::table('authorization_'.$type.'s')->where('id', $result)->where('owner_id', $this->owner->id->value)->exists();
    }

    /** Invoke only the owning domain writers, with no caller-supplied callback. */
    public function apply(EntityRoles $roles, RoleTemplates $templates): string
    {
        SecurityChangeFence::assertHeld();
        $owner = $this->owner;
        if ($this->operation === 'roles.create') {
            return $roles->create($owner, $this->name, $this->description, $this->permissions, $this->source)->value;
        }
        if ($this->operation === 'roles.create_with_template') {
            return $roles->createWithTemplate($owner, $this->name, $this->templateName, $this->permissions)->value;
        }
        if ($this->operation === 'templates.create') {
            return $templates->create($owner, $this->name, $this->permissions, $this->source, $this->globalEligibility, $this->description)->id->value;
        }
        $id = $this->record ?? throw new InvalidArgumentException('Missing Role target.');
        $selection = new TemplateSelection($id, $this->version);
        switch ($this->operation) {
            case 'roles.revise':
                $roles->revise($owner, $id, $this->version, $this->name, $this->description, $this->permissions, $this->source);
                break;
            case 'roles.archive':
            case 'roles.reactivate':
            case 'roles.deactivate':
                $roles->transition($owner, $id, $this->version, match ($this->operation) {
                    'roles.archive' => 'Archived',
                    'roles.reactivate' => 'Active',
                    default => 'Inactive',
                });
                break;
            case 'assignments.grant':
                return $roles->assign($owner, $id, $this->version, $this->subject ?? throw new InvalidArgumentException('Missing account.'))->value;
            case 'assignments.revoke':
                $assignment = $this->subject ?? throw new InvalidArgumentException('Missing assignment.');
                $roles->revoke($owner, $id, $this->version, $assignment);

                return $assignment->value;
            case 'templates.from_role':
                return $roles->deriveTemplate($owner, $id, $this->version, $this->name)->id->value;
            case 'templates.revise':
                $templates->revise($owner, $selection, $this->name, $this->permissions, $this->description, $this->source);
                break;
            case 'templates.archive':
                $templates->archive($owner, $selection);
                break;
            case 'templates.prefer':
                $templates->prefer($owner, $this->source ?? throw new InvalidArgumentException('Missing global template.'), $selection);
                break;
            default:
                throw new InvalidArgumentException('Unknown Role action.');
        }

        return $id->value;
    }
}
