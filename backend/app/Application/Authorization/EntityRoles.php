<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Application\DataProtection\ClearanceDependencyLifecycle;
use App\Application\DataProtection\ClearanceRoleReviews;
use App\Application\DataProtection\DataProtectionChange;
use App\Application\DataProtection\DataProtectionChangeAuthority;
use App\Application\Execution\TrustedContext;
use App\Application\Provisioning\CreationPlan;
use App\Application\Provisioning\StructuralRecordValidator;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Entity-owned ordinary Role writer. Authority, approval and lockout evaluation are explicit dependencies. */
final class EntityRoles
{
    public function __construct(
        private readonly AuthorizationCatalogue $catalogue,
        private readonly RoleTemplates $templates,
        private readonly RoleChangeAuthority $authority,
        private readonly ?AdministrativeLockout $lockout = null,
        private readonly ?DataProtectionChangeAuthority $clearanceAuthority = null,
    ) {}

    /** @param list<string> $permissionIds */
    public function create(
        RoleOwner $owner,
        string $name,
        string $description,
        array $permissionIds,
        ?TemplateSelection $template = null,
    ): CanonicalIdentifier {
        return DB::transaction(function () use ($owner, $name, $description, $permissionIds, $template): CanonicalIdentifier {
            SecurityChangeFence::acquire();
            $id = CanonicalIdentifier::generate();
            $requested = $template === null ? $permissionIds : $this->templates->forRole($owner, $template);
            if ($template !== null && $permissionIds !== []) {
                throw new InvalidArgumentException('Choose one exact role definition.');
            }
            $ids = $this->catalogue->validateSelection($requested, $owner->type);
            $name = $this->name($name);
            $this->authority->assertCurrent('roles.create', $owner, $id, [], $ids, []);

            return $this->insertRole($owner, $id, $name, $description, $ids, $template);
        }, 3);
    }

    /**
     * Exact Draft provisioning only. Ordinary assignment still requires an Active account.
     *
     * @return array<string,mixed>
     */
    public function establishInitial(TrustedContext $actor, CreationPlan $plan, CanonicalIdentifier $account, string $attempt): array
    {
        SecurityChangeFence::assertHeld();
        $template = $plan->profile ?? throw new InvalidArgumentException('Initial profile unavailable.');
        $selection = (new InitialRoleSelection(new StructuralRecordValidator, $this->templates, $this->catalogue))
            ->forCreation($actor, $plan, $account, $template);
        $owner = $selection['owner'];
        if (! $plan->permitsCreator($actor->kind, $actor->context)
            || ! DB::table('execution_attempts')->where('id', $attempt)->where('owner', 'business-identity')
                ->where('operation', $plan->operation())->where('context_key', $actor->context->value)
                ->where('request_binding', $plan->binding($actor))->where('status', 'pending')->exists()
            || DB::table('authorization_roles')->where('owner_id', $owner->id->value)->exists()) {
            throw new InvalidArgumentException('Initial authority unavailable.');
        }
        $name = FoundationAuthorization::profile($owner->type)['name'];
        $parentManaged = $selection['requires_parent_authority'] && ! $plan->localManagement;
        $permissions = $parentManaged ? $this->catalogue->permissionIds(['unit_identity.view']) : $selection['permissions'];
        if (array_diff($permissions, $selection['permissions']) !== []) {
            throw new InvalidArgumentException('Unit authority exceeds the selected profile.');
        }
        $role = $this->insertRole($owner, CanonicalIdentifier::generate(), $name, '', $permissions, $template);
        $assignment = CanonicalIdentifier::generate();
        DB::table('authorization_role_assignments')->insert([
            'id' => $assignment->value, 'role_id' => $role->value, 'account_id' => $account->value,
            'initial_attempt_id' => $attempt, 'created_at' => now(),
        ]);
        $scope = CanonicalIdentifier::generate();
        $dynamic = $owner->type === 'organization';
        DB::table('authorization_scope_mappings')->insert([
            'id' => $scope->value, 'account_id' => $account->value, 'context_id' => $owner->id->value,
            'target_id' => $owner->id->value, 'selector' => $dynamic ? 'Dynamic' : 'Self',
            'initial_assignment_id' => $dynamic ? $assignment->value : null, 'created_at' => now(),
        ]);
        $grants = [];
        foreach ($parentManaged ? [] : $permissions as $permission) {
            $grants[] = ['id' => CanonicalIdentifier::generate()->value, 'account_id' => $account->value,
                'context_id' => $owner->id->value, 'permission_id' => $permission, 'capability' => 'manage', 'created_at' => now()];
        }
        if ($grants !== []) {
            DB::table('authorization_direct_grants')->insert($grants);
        }

        return ['account' => $account->value, 'role' => $role->value, 'assignment' => $assignment->value,
            'profile' => $template->id->value, 'profile_version' => $template->version,
            'scope' => $scope->value, 'parent' => $plan->parent?->value, 'local_management' => $plan->localManagement, 'management_grants' => array_column($grants, 'id')];
    }

    /** @param list<string> $ids */
    private function insertRole(RoleOwner $owner, CanonicalIdentifier $id, string $name, string $description,
        array $ids, ?TemplateSelection $template): CanonicalIdentifier
    {
        DB::table('authorization_roles')->insert([
            'id' => $id->value, 'owner_kind' => $owner->type, 'owner_id' => $owner->id->value,
            'name' => $name, 'state' => 'Active', 'version' => 1,
        ]);
        $this->record($id, 1, $name, $description, 'Active', $ids, $template);

        return $id;
    }

    /** @param list<string> $permissionIds */
    public function revise(
        RoleOwner $owner,
        CanonicalIdentifier $role,
        int $expectedVersion,
        string $name,
        string $description,
        array $permissionIds,
        ?TemplateSelection $refreshFrom = null,
    ): int {
        return DB::transaction(function () use ($owner, $role, $expectedVersion, $name, $description, $permissionIds, $refreshFrom): int {
            SecurityChangeFence::acquire();
            $row = $this->lock($owner, $role, $expectedVersion);
            $previous = $this->version($role, $expectedVersion);
            $baseline = $this->catalogue->strings($previous->permission_ids);
            if ($refreshFrom !== null && $permissionIds !== []) {
                throw new InvalidArgumentException('Choose one reviewed role definition.');
            }
            $requested = $refreshFrom === null ? $permissionIds : $this->templates->forRole($owner, $refreshFrom);
            $ids = $this->catalogue->validateSelection($requested, $owner->type, $baseline);
            $this->authority->assertCurrent('roles.revise', $owner, $role, $baseline, $ids, $this->assignees($role));
            $name = $this->name($name);
            $next = $expectedVersion + 1;
            $this->record($role, $next, $name, $description, $row->state, $ids, $refreshFrom ?? $this->provenance($previous));
            DB::table('authorization_roles')->where('id', $role->value)->update(['name' => $name, 'version' => $next]);
            ClearanceRoleReviews::carryCurrent($role, $expectedVersion, $next);
            $this->lockout?->assertPreserved();

            return $next;
        }, 3);
    }

    public function deriveTemplate(RoleOwner $owner, CanonicalIdentifier $role, int $expectedVersion, string $name): TemplateSelection
    {
        return DB::transaction(function () use ($owner, $role, $expectedVersion, $name): TemplateSelection {
            SecurityChangeFence::acquire();
            $this->lock($owner, $role, $expectedVersion);
            $ids = $this->catalogue->strings($this->version($role, $expectedVersion)->permission_ids);
            $this->authority->assertCurrent('templates.from_role', $owner, $role, $ids, $ids, []);

            return $this->templates->create($owner, $name, $ids);
        }, 3);
    }

    /** @param list<string> $permissionIds */
    public function createWithTemplate(RoleOwner $owner, string $name, string $templateName, array $permissionIds): CanonicalIdentifier
    {
        return DB::transaction(function () use ($owner, $name, $templateName, $permissionIds): CanonicalIdentifier {
            SecurityChangeFence::acquire();
            $template = $this->templates->create($owner, $templateName, $permissionIds);
            $this->authority->assertCurrent('roles.create_with_template', $owner, $template->id, [], $permissionIds, []);

            return $this->create($owner, $name, '', [], $template);
        }, 3);
    }

    public function transition(RoleOwner $owner, CanonicalIdentifier $role, int $expectedVersion, string $state): int
    {
        return DB::transaction(function () use ($owner, $role, $expectedVersion, $state): int {
            SecurityChangeFence::acquire();
            $row = $this->lock($owner, $role, $expectedVersion);
            $operation = match ([$row->state, $state]) {
                ['Active', 'Inactive'] => 'roles.deactivate',
                ['Inactive', 'Active'] => 'roles.reactivate',
                ['Active', 'Archived'], ['Inactive', 'Archived'] => 'roles.archive',
                default => throw new InvalidArgumentException('Role lifecycle transition rejected.'),
            };
            $previous = $this->version($role, $expectedVersion);
            $ids = $this->catalogue->strings($previous->permission_ids);
            $this->catalogue->validateSelection($ids, $owner->type, $ids, requireUnfrozen: true);
            $this->authority->assertCurrent($operation, $owner, $role, $ids, $state === 'Archived' ? [] : $ids, $this->assignees($role));
            if ($state === 'Active') {
                $this->assertCurrentAssignments($owner, $role);
                ClearanceRoleReviews::reviewReactivation($owner, $role, $expectedVersion + 1, $this->clearanceAuthority);
            }
            if ($state === 'Archived') {
                DB::table('authorization_role_assignments')->where('role_id', $role->value)->whereNull('ended_at')->update(['ended_at' => now()]);
            }
            $next = $expectedVersion + 1;
            $this->record($role, $next, $row->name, $previous->description, $state, $ids, $this->provenance($previous));
            DB::table('authorization_roles')->where('id', $role->value)->update(['state' => $state, 'version' => $next]);
            if ($state === 'Archived') {
                ClearanceDependencyLifecycle::roleArchived($role, $next);
            }
            $this->lockout?->assertPreserved();

            return $next;
        }, 3);
    }

    public function assign(RoleOwner $owner, CanonicalIdentifier $role, int $expectedVersion, CanonicalIdentifier $account): CanonicalIdentifier
    {
        return DB::transaction(function () use ($owner, $role, $expectedVersion, $account): CanonicalIdentifier {
            SecurityChangeFence::acquire();
            $row = $this->lock($owner, $role, $expectedVersion);
            if ($row->state !== 'Active' || ! $this->eligibleAccount($owner, $account->value)) {
                throw new InvalidArgumentException('Role assignment is ineligible.');
            }
            $ids = $this->catalogue->strings($this->version($role, $expectedVersion)->permission_ids);
            $this->catalogue->validateSelection($ids, $owner->type);
            $this->authority->assertCurrent('assignments.grant', $owner, $role, [], $ids, [$account->value]);
            $clearanceGrants = ClearanceRoleReviews::activeGrants($role->value);
            if ($clearanceGrants !== []) {
                if ($this->clearanceAuthority === null) {
                    throw new InvalidArgumentException('Role clearance expansion requires its independent authority.');
                }
                $grantIds = array_map(static fn (object $grant): string => $grant->id, $clearanceGrants);
                $this->clearanceAuthority->authorize(new DataProtectionChange('clearances.expand', $owner, $role, [],
                    $grantIds, [$account->value]));
                if (DB::table('authorization_role_assignments')->where('role_id', $role->value)
                    ->where('account_id', $account->value)->whereNotNull('ended_at')->exists()) {
                    $this->clearanceAuthority->authorize(new DataProtectionChange('clearances.restore', $owner, $role, [],
                        $grantIds, [$account->value]));
                }
            }
            $assignment = CanonicalIdentifier::generate();
            DB::table('authorization_role_assignments')->insert([
                'id' => $assignment->value, 'role_id' => $role->value, 'account_id' => $account->value, 'created_at' => now(),
            ]);
            if ($clearanceGrants !== []) {
                ClearanceRoleReviews::record($role->value, $assignment->value, $expectedVersion, $clearanceGrants);
            }

            return $assignment;
        }, 3);
    }

    public function revoke(RoleOwner $owner, CanonicalIdentifier $role, int $expectedVersion, CanonicalIdentifier $assignment): void
    {
        DB::transaction(function () use ($owner, $role, $expectedVersion, $assignment): void {
            SecurityChangeFence::acquire();
            $this->lock($owner, $role, $expectedVersion);
            $query = DB::table('authorization_role_assignments')->where('id', $assignment->value)
                ->where('role_id', $role->value)->whereNull('ended_at');
            $account = (clone $query)->lockForUpdate()->value('account_id');
            if (! is_string($account)) {
                throw new InvalidArgumentException('Role assignment unavailable.');
            }
            $ids = $this->catalogue->strings($this->version($role, $expectedVersion)->permission_ids);
            $this->catalogue->validateSelection([], $owner->type, $ids, requireUnfrozen: true);
            $this->authority->assertCurrent('assignments.revoke', $owner, $role, $ids, [], [$account]);
            $query->update(['ended_at' => now()]);
            $this->lockout?->assertPreserved();
        }, 3);
    }

    /** @return object{name: string, state: string} */
    private function lock(RoleOwner $owner, CanonicalIdentifier $role, int $version): object
    {
        /** @var object{name: string, state: string, version: int}|null $row */
        $row = DB::table('authorization_roles')->where('id', $role->value)->where('owner_kind', $owner->type)
            ->where('owner_id', $owner->id->value)->lockForUpdate()->first();
        if ($row === null || $row->state === 'Archived' || $row->version !== $version) {
            throw new InvalidArgumentException('Role is unavailable or stale.');
        }

        return $row;
    }

    /** @return object{description: string, permission_ids: string, template_id: ?string, template_version: ?int} */
    private function version(CanonicalIdentifier $role, int $version): object
    {
        /** @var object{description: string, permission_ids: string, template_id: ?string, template_version: ?int}|null $row */
        $row = DB::table('authorization_role_versions')->where('role_id', $role->value)->where('version', $version)->first();

        return $row ?? throw new InvalidArgumentException('Role definition unavailable.');
    }

    /** @param object{template_id: ?string, template_version: ?int} $row */
    private function provenance(object $row): ?TemplateSelection
    {
        return $row->template_id === null || $row->template_version === null
            ? null : new TemplateSelection(CanonicalIdentifier::fromString($row->template_id), $row->template_version);
    }

    /** @return list<string> */
    private function assignees(CanonicalIdentifier $role): array
    {
        /** @var list<string> $ids */
        $ids = DB::table('authorization_role_assignments')->where('role_id', $role->value)->whereNull('ended_at')
            ->orderBy('account_id')->pluck('account_id')->all();

        return $ids;
    }

    private function assertCurrentAssignments(RoleOwner $owner, CanonicalIdentifier $role): void
    {
        foreach ($this->assignees($role) as $account) {
            if (! $this->eligibleAccount($owner, $account)) {
                throw new InvalidArgumentException('Role reactivation requires current account eligibility.');
            }
        }
    }

    private function eligibleAccount(RoleOwner $owner, string $account): bool
    {
        if (DB::table('user_masters')->where('id', $account)->lockForUpdate()->value('state') !== 'Active') {
            return false;
        }

        return match ($owner->type) {
            'main' => DB::table('main_account_bindings')->where('user_id', $account)->where('portal_id', $owner->id->value)->exists(),
            'provider' => DB::table('provider_account_bindings')->where('user_id', $account)->where('provider_id', $owner->id->value)->exists(),
            'organization' => DB::table('customer_account_bindings')->where('user_id', $account)->where('organization_id', $owner->id->value)->exists(),
            'distributor', 'shop' => DB::table('user_business_associations as association')
                ->join('business_entities as unit', 'unit.id', '=', 'association.unit_id')
                ->join('customer_account_bindings as binding', 'binding.organization_id', '=', 'unit.parent_organization_id')
                ->where('association.user_id', $account)->where('binding.user_id', $account)
                ->where('association.unit_id', $owner->id->value)->whereNull('association.ended_at')->whereNull('association.suspended_at')->exists(),
            default => false,
        };
    }

    private function name(string $name): string
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Role name unavailable.');
        }

        return trim($name);
    }

    /** @param list<string> $permissions */
    private function record(CanonicalIdentifier $id, int $version, string $name, string $description, string $state, array $permissions, ?TemplateSelection $template): void
    {
        DB::table('authorization_role_versions')->insert([
            'role_id' => $id->value, 'version' => $version, 'name' => $name, 'description' => $description, 'state' => $state,
            'template_id' => $template?->id->value, 'template_version' => $template?->version,
            'permission_ids' => json_encode($permissions, JSON_THROW_ON_ERROR), 'recorded_at' => now(),
        ]);
    }
}
