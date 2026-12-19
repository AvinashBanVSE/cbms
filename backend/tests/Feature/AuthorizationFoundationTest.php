<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorizationCatalogue;
use App\Application\Authorization\EntityRoles;
use App\Application\Authorization\FoundationAuthorization;
use App\Application\Authorization\InitialRoleSelection;
use App\Application\Authorization\RoleChangeAuthority;
use App\Application\Authorization\RoleOwner;
use App\Application\Authorization\RoleTemplates;
use App\Application\DataProtection\DatabaseClearanceResolver;
use App\Application\DataProtection\DataProtectionChange;
use App\Application\DataProtection\DataProtectionChangeAuthority;
use App\Application\DataProtection\SensitiveClearanceGovernance;
use App\Application\Execution\OperationRegistry;
use App\Application\Execution\TrustedContext;
use App\Application\Provisioning\CreationPlan;
use App\Application\Provisioning\StructuralRecordValidator;
use App\Application\Security\SessionAdministrationOperation;
use App\Domain\BusinessIdentity\BusinessKind;
use App\Shared\Configuration\TypedConfiguration;
use App\Shared\DataGovernance\ClearanceContext;
use App\Shared\DataGovernance\FoundationDataElements;
use App\Shared\DataGovernance\SensitiveClearanceGrant;
use App\Shared\Identity\CanonicalIdentifier;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class AuthorizationFoundationTest extends TestCase implements DataProtectionChangeAuthority, RoleChangeAuthority
{
    use DatabaseTransactions;

    private AuthorizationCatalogue $catalogue;

    private RoleTemplates $templates;

    private EntityRoles $roles;

    /** @var list<array{string, list<string>}> */
    private array $decisions = [];

    private bool $deny = false;

    public function authorize(DataProtectionChange $change): void
    {
        $this->assertCurrent($change->operation, $change->owner, $change->record, $change->before,
            $change->after, $change->affectedAccounts);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->catalogue = new AuthorizationCatalogue;
        $this->catalogue->synchronizeFoundation(new OperationRegistry(new TypedConfiguration));
        $this->templates = new RoleTemplates($this->catalogue, $this);
        $this->roles = new EntityRoles($this->catalogue, $this->templates, $this, clearanceAuthority: $this);
    }

    public function assertCurrent(string $operation, RoleOwner $owner, CanonicalIdentifier $record, array $before, array $after, array $affectedAccounts): void
    {
        if ($this->deny) {
            throw new InvalidArgumentException('Test authority rejected the mutation.');
        }
        $this->decisions[] = [$operation, $affectedAccounts];
    }

    public function test_only_explicit_operation_bindings_are_registered_and_classification_preserves_identity(): void
    {
        $count = DB::table('authorization_permissions')->count();
        $registry = new OperationRegistry(new TypedConfiguration);
        $this->catalogue->synchronizeFoundation($registry);
        self::assertSame($count, DB::table('authorization_permissions')->count());
        self::assertSame('own-account-security', $registry->get('sessions.logout_all', 'unit')->authoritySource);
        self::assertSame('protected-owner-console', $registry->get('sessions.protected_emergency_revoke', 'main')->authoritySource);
        $this->rejected(fn () => $registry->get('organizations.provision', 'unit'));
        $this->rejected(fn () => $registry->get('shops.revoke_other', 'organization'));
        $this->rejected(fn () => $this->catalogue->permissionIds(['sessions.logout_all']));
        [$policy, $revoke] = $this->catalogue->permissionIds(['session_policy.view', 'sessions.revoke_other']);
        $class = fn (string $id): mixed => DB::table('authorization_permissions as permission')
            ->join('authorization_categories as category', 'category.id', '=', 'permission.category_id')
            ->where('permission.id', $id)->value('category.code');
        self::assertSame('Normal', $class($policy));
        self::assertSame('Sensitive', $class($revoke));
        $this->catalogue->reclassify('session_policy.view', 'Normal', 'Sensitive');
        self::assertSame('Sensitive', $class($policy));
        self::assertSame([$policy], $this->catalogue->permissionIds(['session_policy.view']));
        self::assertSame(1, DB::table('authorization_category_history')->where('permission_id', $policy)->count());
        $this->rejected(fn () => $this->catalogue->reclassify('session_policy.view', 'Normal', 'Sensitive'));
        $this->rejected(fn () => $this->catalogue->synchronizeFoundation(new OperationRegistry(new TypedConfiguration)));
        $this->rejected(fn () => $this->catalogue->strings('{}x'), \JsonException::class);
        $this->rejected(fn () => $this->catalogue->strings('{"key":"value"}'));
        self::assertSame(0, DB::table('authorization_roles')->count());
        self::assertSame(0, DB::table('authorization_templates')->count());
    }

    public function test_session_review_permissions_are_registered_separately_and_never_auto_granted(): void
    {
        $registry = new OperationRegistry(new TypedConfiguration);
        $this->catalogue->synchronizeFoundation($registry);
        foreach (SessionAdministrationOperation::cases() as $operation) {
            $key = $operation->reviewPermission();
            self::assertSame($operation, SessionAdministrationOperation::fromReviewPermission($key));
            self::assertNull(SessionAdministrationOperation::fromReviewPermission($operation->value));
            self::assertNotSame($operation->value, $key);
            foreach (['main', 'provider', 'organization', 'unit'] as $context) {
                self::assertSame('session', $registry->get($key, $context)->recordFamily);
            }
            [$review] = $this->catalogue->permissionIds([$key]);
            [$execute] = $this->catalogue->permissionIds([$operation->value]);
            self::assertNotSame($review, $execute);
            self::assertSame(0, DB::table('authorization_direct_grants')->where('permission_id', $review)->count());
            self::assertSame(0, DB::table('authorization_delegation_eligibility')->where('permission_id', $review)->count());
            foreach (['provider', 'organization', 'distributor', 'shop'] as $entity) {
                self::assertNotContains($key, FoundationAuthorization::profile($entity)['permissions']);
            }
        }
    }

    public function test_group_twelve_channel_catalogue_bindings_are_main_only_sensitive_and_not_auto_granted(): void
    {
        $registry = new OperationRegistry(new TypedConfiguration);
        $this->catalogue->synchronizeFoundation($registry);
        $bindings = [
            'channel_catalogue.metadata_edit' => 'G12.H002',
            'channel_contract_versions.create_edit' => 'G12.H003',
            'channel_contract_versions.validate' => 'G12.H004',
            'channel_contract_versions.publish' => 'G12.H005',
            'channel_contract_versions.discard' => 'G12.H006',
            'channel_contract_versions.select_effective' => 'G12.H007',
            'channel_catalogue.activate' => 'G12.H008',
            'channel_catalogue.deactivate' => 'G12.H009',
            'channel_catalogue.archive' => 'G12.H010',
            'channel_catalogue.view_history' => 'G12.H011',
        ];
        $keys = array_keys($bindings);
        $permissions = $this->catalogue->permissionIds($keys);
        self::assertCount(10, $permissions);

        foreach ($bindings as $key => $requirement) {
            $operation = $registry->get($key, 'main');
            self::assertSame('Communication', $operation->owner);
            self::assertSame('Group 12 §16.6 '.$requirement.'; Group 06 §§1–2', $operation->source);
            self::assertNull($operation->recordFamily);
            $this->rejected(fn () => $registry->get($key, 'provider'));
            $this->rejected(fn () => $registry->get($key, 'organization'));
            $this->rejected(fn () => $registry->get($key, 'unit'));

            $definition = DB::table('authorization_permissions as permission')
                ->join('authorization_resources as resource', 'resource.id', '=', 'permission.resource_id')
                ->join('authorization_actions as action', 'action.id', '=', 'permission.action_id')
                ->join('authorization_categories as category', 'category.id', '=', 'permission.category_id')
                ->where('permission.operation_key', $key)
                ->first(['resource.key as resource', 'action.key as action', 'category.code as category', 'permission.applicability']);
            self::assertNotNull($definition);
            [$resource, $action] = explode('.', $key, 2);
            self::assertSame($resource, $definition->resource);
            self::assertSame($action, $definition->action);
            self::assertSame('Sensitive', $definition->category);
            self::assertSame('["main"]', $definition->applicability);
        }

        self::assertSame(0, DB::table('authorization_direct_grants')->whereIn('permission_id', $permissions)->count());
        foreach (['provider', 'organization', 'distributor', 'shop'] as $type) {
            self::assertSame([], array_values(array_intersect($keys, FoundationAuthorization::profile($type)['permissions'])));
        }

        $this->rejected(fn () => $registry->get('channel_catalogue.register', 'main'));
        $this->rejected(fn () => $registry->get('channel_dispatch.plan', 'main'));
        $this->rejected(fn () => $registry->get('channel_callbacks.reconcile', 'main'));
    }

    public function test_group_twelve_message_template_operations_are_main_only_sensitive_and_not_auto_granted(): void
    {
        $registry = new OperationRegistry(new TypedConfiguration);
        $this->catalogue->synchronizeFoundation($registry);
        $keys = [
            'message_templates.register', 'message_templates.edit_draft', 'message_templates.activate',
            'message_templates.deactivate', 'message_templates.archive', 'message_templates.view_history',
            'message_template_variants.create_draft', 'message_template_variants.edit_draft',
            'message_template_variants.discard_draft', 'message_template_variants.view_history',
        ];
        $permissions = $this->catalogue->permissionIds($keys);
        self::assertCount(count($keys), $permissions);
        foreach ($keys as $key) {
            $operation = $registry->get($key, 'main');
            self::assertSame('Communication', $operation->owner);
            self::assertSame(['main'], $operation->contexts);
            self::assertNull($operation->recordFamily);
            self::assertStringContainsString('Group 12', $operation->source);
            $category = DB::table('authorization_permissions as permission')
                ->join('authorization_categories as category', 'category.id', '=', 'permission.category_id')
                ->where('permission.operation_key', $key)->value('category.code');
            self::assertSame('Sensitive', $category);
            foreach (['provider', 'organization', 'unit'] as $context) {
                $this->rejected(fn () => $registry->get($key, $context));
            }
        }
        self::assertSame(0, DB::table('authorization_direct_grants')->whereIn('permission_id', $permissions)->count());
        foreach (['provider', 'organization', 'distributor', 'shop'] as $type) {
            self::assertSame([], array_values(array_intersect($keys, FoundationAuthorization::profile($type)['permissions'])));
        }
    }

    public function test_provider_configuration_lifecycle_operations_are_registered_without_default_grants(): void
    {
        $registry = new OperationRegistry(new TypedConfiguration);
        $this->catalogue->synchronizeFoundation($registry);
        $keys = [
            'provider_configuration.configure_draft',
            'provider_configuration.qualify',
            'provider_configuration.activate',
            'provider_configuration.deactivate',
            'provider_configuration.archive',
        ];
        $permissions = $this->catalogue->permissionIds($keys);
        self::assertCount(count($keys), $permissions);

        foreach ($keys as $key) {
            $operation = $registry->get($key, 'main');
            self::assertSame('Communication', $operation->owner);
            $expectedSource = $key === 'provider_configuration.qualify'
                ? 'Group 12 §8.2 CPR.R014; Group 06 §§1–2'
                : match ($key) {
                    'provider_configuration.configure_draft' => 'Group 12 §8.2 CPR.R002,R008–R012; Group 06 §§1–2',
                    'provider_configuration.activate' => 'Group 12 §8.2 CPR.R008,R010; Group 06 §§1–2',
                    'provider_configuration.deactivate' => 'Group 12 §8.2 CPR.R008,R011; Group 06 §§1–2',
                    default => 'Group 12 §8.2 CPR.R008,R012; Group 06 §§1–2',
                };
            self::assertSame($expectedSource, $operation->source);
            self::assertNull($operation->recordFamily);
            foreach (['provider', 'organization', 'unit'] as $context) {
                self::assertSame('Communication', $registry->get($key, $context)->owner);
            }

            $definition = DB::table('authorization_permissions as permission')
                ->join('authorization_categories as category', 'category.id', '=', 'permission.category_id')
                ->where('permission.operation_key', $key)
                ->first(['category.code as category', 'permission.applicability']);
            self::assertNotNull($definition);
            self::assertSame('Sensitive', $definition->category);
            $applicability = json_decode($definition->applicability, true, flags: JSON_THROW_ON_ERROR);
            self::assertIsArray($applicability);
            self::assertTrue(array_is_list($applicability));
            self::assertEqualsCanonicalizing(
                ['main', 'provider', 'organization', 'distributor', 'shop'],
                $applicability,
            );
        }

        self::assertSame(0, DB::table('authorization_direct_grants')->whereIn('permission_id', $permissions)->count());
        foreach (['provider', 'organization', 'distributor', 'shop'] as $context) {
            self::assertSame([], array_values(array_intersect($keys, FoundationAuthorization::profile($context)['permissions'])));
        }
    }

    public function test_application_composition_registers_security_and_communication_operations_without_grants(): void
    {
        $keys = [
            'sessions.revoke_other', 'sessions.bulk_revoke',
            'sessions.review_revoke_other', 'sessions.review_bulk_revoke',
            'session_policy.configure', 'security_policy.configure',
            'channel_catalogue.activate', 'channel_catalogue.deactivate',
            'provider_configuration.configure_draft', 'provider_configuration.activate',
            'message_templates.activate',
        ];
        $permissions = $this->catalogue->permissionIds($keys);
        $existingGrants = DB::table('authorization_direct_grants')->whereIn('permission_id', $permissions)->count();
        $operations = app(OperationRegistry::class);

        self::assertSame('Authorization', $operations->get('sessions.revoke_other', 'main')->owner);
        self::assertSame('session', $operations->get('sessions.revoke_other', 'main')->recordFamily);
        self::assertSame('Security', $operations->get(SessionAdministrationOperation::RevokeSelected->reviewPermission(), 'main')->owner);
        self::assertSame('Security', $operations->get(SessionAdministrationOperation::BulkRevoke->reviewPermission(), 'main')->owner);
        self::assertSame('security', $operations->get('session_policy.configure', 'main')->owner);
        self::assertSame('security', $operations->get('security_policy.configure', 'main')->owner);
        self::assertSame(['main'], $operations->get('channel_catalogue.activate', 'main')->contexts);
        self::assertSame('Communication', $operations->get('provider_configuration.activate', 'unit')->owner);
        $this->rejected(fn () => $operations->get('channel_catalogue.activate', 'provider'));
        self::assertSame($existingGrants, DB::table('authorization_direct_grants')->whereIn('permission_id', $permissions)->count());
    }

    public function test_four_initial_profiles_use_only_eligible_permissions_and_never_inherit_supreme_authority(): void
    {
        foreach (['provider', 'organization', 'distributor', 'shop'] as $type) {
            $profile = FoundationAuthorization::profile($type);
            $ids = $this->catalogue->permissionIds($profile['permissions']);
            sort($ids);
            self::assertSame($ids, $this->catalogue->validateSelection($ids, $type));
            self::assertSame(1, $profile['version']);
            self::assertSame(in_array($type, ['distributor', 'shop'], true), $profile['requires_parent_authority']);
            self::assertNotContains('permission_catalogue.unfreeze', $profile['permissions']);
            self::assertNotContains('sub_portals.provision', $profile['permissions']);
        }
        $this->rejected(fn () => FoundationAuthorization::profile('main'));
        $this->rejected(fn () => new RoleOwner('customer', CanonicalIdentifier::generate()));
        $this->rejected(fn () => $this->templates->publishInitialProfile($this->organization(), 'shop'));
    }

    public function test_exact_assignment_lifecycle_honors_freeze_assignability_approval_and_history(): void
    {
        $owner = $this->organization();
        $other = $this->organization();
        $account = $this->account($owner);
        $wrong = $this->account($other);
        [$id, $mainOnly] = $this->catalogue->permissionIds(['roles.revise', 'permission_catalogue.freeze']);
        $this->rejected(fn () => $this->roles->create($owner, 'Inapplicable', '', [$mainOnly]));
        $this->rejected(fn () => $this->roles->create($owner, 'Duplicate', '', [$id, $id]));
        $this->rejected(fn () => $this->roles->create($owner, 'Unknown', '', [CanonicalIdentifier::generate()->value]));
        $this->rejected(fn () => $this->roles->create($owner, ' ', '', []));
        $role = $this->roles->create($owner, ' Support ', 'first', [$id]);
        $this->rejected(fn () => $this->roles->create($owner, 'support', '', []), QueryException::class);
        $this->rejected(fn () => $this->roles->assign($owner, $role, 1, $wrong));
        $this->rejected(fn () => $this->roles->assign($other, $role, 1, $wrong));
        $assignment = $this->roles->assign($owner, $role, 1, $account);
        self::assertSame(['assignments.grant', [$account->value]], end($this->decisions));
        $this->rejected(fn () => $this->roles->assign($owner, $role, 1, $account), QueryException::class);
        $this->deny = true;
        $this->rejected(fn () => $this->roles->revise($owner, $role, 1, 'Changed', '', [$id]));
        $this->deny = false;
        self::assertSame(1, DB::table('authorization_roles')->where('id', $role->value)->value('version'));
        DB::table('authorization_permissions')->where('id', $id)->update(['active' => false, 'assignable' => false]);
        $this->rejected(fn () => $this->roles->revoke($owner, $role, 1, $assignment));
        $this->rejected(fn () => $this->roles->transition($owner, $role, 1, 'Inactive'));
        $this->rejected(fn () => $this->roles->revise($owner, $role, 1, 'Support', '', []));
        DB::table('authorization_permissions')->where('id', $id)->update(['active' => true]);
        self::assertSame(2, $this->roles->revise($owner, $role, 1, 'Support', 'second', [$id]));
        self::assertSame(['roles.revise', [$account->value]], end($this->decisions));
        $another = $this->account($owner);
        $this->rejected(fn () => $this->roles->assign($owner, $role, 2, $another));
        $this->rejected(fn () => DB::table('authorization_role_assignments')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'role_id' => $role->value,
            'account_id' => $another->value, 'created_at' => now(),
        ]), QueryException::class);
        $this->rejected(fn () => $this->roles->transition($owner, $role, 1, 'Inactive'));
        self::assertSame(3, $this->roles->transition($owner, $role, 2, 'Inactive'));
        $this->rejected(fn () => $this->roles->transition($owner, $role, 3, 'Inactive'));
        $this->rejected(fn () => $this->roles->assign($owner, $role, 3, $account));
        self::assertSame(4, $this->roles->transition($owner, $role, 3, 'Active'));
        $this->roles->revoke($owner, $role, 4, $assignment);
        $this->rejected(fn () => $this->roles->revoke($owner, $role, 4, $assignment));
        DB::table('authorization_permissions')->where('id', $id)->update(['assignable' => true]);
        $nextAssignment = $this->roles->assign($owner, $role, 4, $account);
        self::assertSame(5, $this->roles->transition($owner, $role, 4, 'Archived'));
        self::assertNotNull(DB::table('authorization_role_assignments')->where('id', $nextAssignment->value)->value('ended_at'));
        self::assertSame(5, DB::table('authorization_role_versions')->where('role_id', $role->value)->count());
        $this->rejected(fn () => $this->roles->transition($owner, $role, 5, 'Active'));
        self::assertNotSame($role->value, $this->roles->create($owner, 'Support', '', [])->value);
    }

    public function test_template_refresh_preserves_local_differences_and_existing_role_snapshot(): void
    {
        $main = $this->main();
        $owner = $this->organization();
        $other = $this->organization();
        [$a,$b,$c,$d] = $this->catalogue->permissionIds(['roles.create', 'roles.revise', 'roles.archive', 'roles.reactivate']);
        $global = $this->templates->create($main, 'Global baseline', [$a, $b], globalEligibility: 'organization');
        $override = $this->templates->create($owner, 'Independent override', [$a, $c], $global);
        $local = $this->templates->create($owner, 'Local only', [$b]);
        $this->templates->prefer($owner, $global, $override);
        $this->rejected(fn () => $this->templates->prefer($other, $global, $override));
        $this->rejected(fn () => $this->templates->prefer($owner, $global, $local));
        $this->rejected(fn () => $this->roles->create($other, 'Foreign', '', [], $override));
        $this->rejected(fn () => $this->roles->create($owner, 'Ambiguous', '', [$a], $override));
        $role = $this->roles->create($owner, 'Snapshot', '', [], $override);
        $next = $this->templates->revise($main, $global, 'Global v2', [$a, $b, $d]);
        $this->rejected(fn () => $this->templates->create($owner, 'Stale source', [], $global));
        $this->rejected(fn () => $this->templates->revise($owner, $override, 'Wrong merge', [$d], refreshedGlobal: $next));
        $expected = [$a, $c, $d];
        sort($expected);
        self::assertSame($expected, $this->templates->refreshSelection($owner, $override, $next));
        $revision = $this->templates->revise($owner, $override, 'Reviewed', $expected, refreshedGlobal: $next);
        $this->rejected(fn () => $this->templates->revise($owner, $override, 'Stale', []));
        $this->rejected(fn () => $this->templates->revise($owner, $revision, ' ', []));
        self::assertSame(1, DB::table('authorization_role_versions')->where('role_id', $role->value)->value('template_version'));
        $this->rejected(fn () => $this->roles->revise($owner, $role, 1, 'Ambiguous', '', [$a], $revision));
        self::assertSame(2, $this->roles->revise($owner, $role, 1, 'Refresh', '', [], $revision));
        $this->templates->archive($main, $next);
        $this->rejected(fn () => $this->templates->refreshSelection($owner, $revision, $next));
        $this->rejected(fn () => $this->roles->create($owner, 'Archived source', '', [], $next));
        $this->templates->archive($owner, $revision);
        self::assertSame(2, DB::table('authorization_role_versions')->where('role_id', $role->value)->count());
        self::assertSame(0, DB::table('authorization_role_assignments')->count());
    }

    public function test_role_clearance_requires_expansion_and_fresh_review_after_role_reactivation(): void
    {
        $owner = $this->organization();
        DB::table('business_entities')->where('id', $owner->id->value)->update([
            'state' => 'Active', 'version' => 2, 'lifecycle_operation_id' => CanonicalIdentifier::generate()->value,
            'lifecycle_actor' => 'Fixture', 'lifecycle_reason' => 'Fixture activation', 'lifecycle_effective_at' => now(),
        ]);
        $actor = $this->account($owner);
        $target = $this->account($owner);
        $role = $this->roles->create($owner, 'Sensitive reviewer', '', []);
        $assignment = $this->roles->assign($owner, $role, 1, $target);
        $grantId = CanonicalIdentifier::generate();
        $grant = new SensitiveClearanceGrant($grantId->value, 'role', $role->value, $owner->id->value,
            'normal_sessions', 'sessions.view_other', 'state', $target->value, 'Active', new \DateTimeImmutable, null);
        $governance = new SensitiveClearanceGovernance(FoundationDataElements::registry());
        $governance->grant($owner, $grant, $actor, 'Reviewed exact beneficiaries', $this);
        $originalReviews = DB::table('sensitive_clearance_role_reviews')->where('grant_id', $grantId->value)->get()->all();
        $secondId = CanonicalIdentifier::generate();
        $secondGrant = new SensitiveClearanceGrant($secondId->value, 'role', $role->value, $owner->id->value,
            'normal_sessions', 'sessions.view_other', 'client', $target->value, 'Active', new \DateTimeImmutable, null);
        $governance->grant($owner, $secondGrant, $actor, 'Reviewed additional field', $this);
        self::assertEquals($originalReviews, DB::table('sensitive_clearance_role_reviews')
            ->where('grant_id', $grantId->value)->get()->all());
        self::assertSame(1, DB::table('sensitive_clearance_role_reviews')->where('grant_id', $secondId->value)
            ->where('assignment_id', $assignment->value)->count());
        $permissionOnly = new class($this) implements RoleChangeAuthority
        {
            public function __construct(private RoleChangeAuthority $delegate) {}

            public function assertCurrent(string $operation, RoleOwner $owner, CanonicalIdentifier $record,
                array $before, array $after, array $affectedAccounts): void
            {
                $this->delegate->assertCurrent($operation, $owner, $record, $before, $after, $affectedAccounts);
            }
        };
        $unqualified = new EntityRoles($this->catalogue, $this->templates, $permissionOnly);
        $additionalAccount = $this->account($owner);
        $this->rejected(fn () => $unqualified->assign($owner, $role, 1, $additionalAccount));
        self::assertFalse(DB::table('authorization_role_assignments')->where('role_id', $role->value)
            ->where('account_id', $additionalAccount->value)->exists());
        $resolver = new DatabaseClearanceResolver;
        $context = new ClearanceContext($owner->id->value, 'normal_sessions', 'sessions.view_other', 'state', $target->value, true);
        self::assertTrue($resolver->resolve($context, $target->value, new \DateTimeImmutable)->sensitive);
        self::assertContains('clearances.grant', array_column($this->decisions, 0));
        self::assertContains('clearances.expand', array_column($this->decisions, 0));

        $nextGrantVersion = $governance->modify($owner, $grantId, 1,
            ['ends_at' => (new \DateTimeImmutable('+1 day'))], $actor, 'Bound grant validity change', $this);
        self::assertSame(2, $nextGrantVersion);
        self::assertSame(2, DB::table('sensitive_clearance_history')->where('grant_id', $grantId->value)->max('version'));
        self::assertSame(1, DB::table('sensitive_clearance_role_reviews')->where('grant_id', $grantId->value)
            ->where('grant_version', 2)->count());
        self::assertContains('clearances.modify', array_column($this->decisions, 0));
        self::assertTrue($resolver->resolve($context, $target->value, new \DateTimeImmutable)->sensitive);

        $this->roles->transition($owner, $role, 1, 'Inactive');
        self::assertFalse($resolver->resolve($context, $target->value, new \DateTimeImmutable)->sensitive);
        $this->roles->transition($owner, $role, 2, 'Active');
        self::assertTrue($resolver->resolve($context, $target->value, new \DateTimeImmutable)->sensitive);
        self::assertContains('clearances.restore', array_column($this->decisions, 0));

        $this->roles->revoke($owner, $role, 3, $assignment);
        self::assertFalse($resolver->resolve($context, $target->value, new \DateTimeImmutable)->sensitive);
        $nextAssignment = $this->roles->assign($owner, $role, 3, $target);
        self::assertTrue($resolver->resolve($context, $target->value, new \DateTimeImmutable)->sensitive);
        self::assertNotSame($assignment->value, $nextAssignment->value);
        self::assertContains('clearances.expand', array_column($this->decisions, 0));
        self::assertSame(4, $this->roles->revise($owner, $role, 3, 'Renamed reviewer', '', []));
        self::assertTrue($resolver->resolve($context, $target->value, new \DateTimeImmutable)->sensitive);
        $this->roles->transition($owner, $role, 4, 'Archived');
        self::assertDatabaseHas('sensitive_clearance_grants', ['id' => $grantId->value, 'state' => 'Terminated']);
        self::assertDatabaseHas('sensitive_clearance_history', ['grant_id' => $grantId->value, 'event' => 'Terminated']);
    }

    public function test_profile_publication_and_exact_unit_reuse_do_not_grant_authority(): void
    {
        $main = $this->main();
        $parent = $this->organization();
        $account = $this->account($parent);
        DB::table('credential_identities')->insert(['user_id' => $account->value]);
        $unit = CanonicalIdentifier::generate();
        $professional = CanonicalIdentifier::generate()->value;
        DB::table('business_professional_identities')->insert([
            'id' => $professional, 'trading_name' => 'Unit', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('business_entities')->insert([
            'id' => $unit->value, 'kind' => 'shop', 'professional_identity_id' => $professional,
            'parent_organization_id' => $parent->id->value, 'state' => 'Draft', 'version' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $association = CanonicalIdentifier::generate()->value;
        DB::table('user_business_associations')->insert([
            'id' => $association, 'user_id' => $account->value, 'unit_id' => $unit->value, 'created_at' => now(),
        ]);
        foreach (['provider', 'organization', 'distributor'] as $type) {
            $this->templates->publishInitialProfile($main, $type);
        }
        $profile = $this->templates->publishInitialProfile($main, 'shop');
        $this->rejected(fn () => $this->templates->publishInitialProfile($main, 'shop'));
        $actor = TrustedContext::fromVerifiedFacts($account, $account, 'organization', $parent->id, 'provisioning');
        $plan = new CreationPlan($unit, BusinessKind::Shop, $parent->id, $account);
        $selector = new InitialRoleSelection(new StructuralRecordValidator, $this->templates, $this->catalogue);
        $selection = $selector->forCreation($actor, $plan, $account, $profile);
        self::assertSame('exact-shop', $selection['scope']);
        self::assertTrue($selection['requires_parent_authority']);
        self::assertSame($unit->value, $selection['owner']->id->value);
        self::assertSame($account->value, $selection['account']->value);
        self::assertSame(4, DB::table('authorization_initial_profiles')->count());
        self::assertSame(0, DB::table('authorization_roles')->count());
        self::assertSame(0, DB::table('authorization_role_assignments')->count());
        $asNew = new CreationPlan($unit, BusinessKind::Shop, $parent->id, null);
        $this->rejected(fn () => $selector->forCreation($actor, $asNew, $account, $profile));
        $wrong = TrustedContext::fromVerifiedFacts($account, $account, 'organization', $this->organization()->id, 'provisioning');
        $this->rejected(fn () => $selector->forCreation($wrong, $plan, $account, $profile));
        $copy = $this->templates->create($main, 'Unapproved', $selection['permissions'], globalEligibility: 'shop');
        $this->rejected(fn () => $selector->forCreation($actor, $plan, $account, $copy));
        $this->rejected(fn () => $this->templates->revise($main, $profile, 'Truncated', []));
        $next = $this->templates->revise($main, $profile, 'Reviewed', $selection['permissions']);
        $this->rejected(fn () => $selector->forCreation($actor, $plan, $account, $profile));
        self::assertSame($selection['permissions'], $selector->forCreation($actor, $plan, $account, $next)['permissions']);
        $owner = new RoleOwner('shop', $unit);
        $role = $this->roles->create($owner, 'Exact Shop', '', []);
        $assignment = $this->roles->assign($owner, $role, 1, $account);
        DB::table('user_business_associations')->where('id', $association)->update(['ended_at' => now()]);
        self::assertSame(2, $this->roles->transition($owner, $role, 1, 'Inactive'));
        $this->rejected(fn () => $this->roles->transition($owner, $role, 2, 'Active'));
        $this->roles->revoke($owner, $role, 2, $assignment);
        self::assertSame(3, $this->roles->transition($owner, $role, 2, 'Active'));
    }

    public function test_main_governance_and_atomic_template_derivation_preserve_separate_records(): void
    {
        $main = $this->main();
        $owner = $this->organization();
        $key = 'roles.revise';
        [$id] = $this->catalogue->permissionIds([$key]);
        $this->rejected(fn () => $this->catalogue->setActive($owner, $key, true, false, $this));
        $this->catalogue->changeLabel($main, $key, $key, 'Revise ordinary Role', $this);
        $this->rejected(fn () => $this->catalogue->changeLabel($main, $key, $key, 'Stale label', $this));
        $this->rejected(fn () => $this->catalogue->changeLabel($main, $key, $key, ' ', $this));
        $role = $this->roles->createWithTemplate($owner, 'Existing', 'Original', [$id]);
        $derived = $this->roles->deriveTemplate($owner, $role, 1, 'Derived');
        self::assertSame([$id], $this->templates->forRole($owner, $derived));
        $this->rejected(fn () => $this->roles->createWithTemplate($owner, 'Existing', 'Roll back', [$id]), QueryException::class);
        self::assertSame(2, DB::table('authorization_templates')->count());
        self::assertSame($id, $this->catalogue->availableOperation($key, 'shop')->value);
        $this->rejected(fn () => $this->catalogue->availableOperation('sub_portals.provision', 'shop'));
        $this->catalogue->setActive($main, $key, true, false, $this);
        $this->rejected(fn () => $this->catalogue->availableOperation($key, 'shop'));
        self::assertSame('permission_catalogue.freeze', end($this->decisions)[0]);
        $this->rejected(fn () => $this->templates->archive($owner, $derived));
        $this->catalogue->setAssignable($main, $key, true, false, $this);
        $this->catalogue->setActive($main, $key, false, true, $this);
        self::assertSame($id, $this->catalogue->availableOperation($key, 'shop')->value);
        $this->rejected(fn () => $this->roles->deriveTemplate($owner, $role, 1, 'New prohibited grant'));
        $this->templates->archive($owner, $derived);
        self::assertSame(1, DB::table('authorization_roles')->count());
        self::assertSame(0, DB::table('authorization_role_assignments')->count());
    }

    public function test_postgresql_serializes_concurrent_catalogue_synchronization(): void
    {
        $first = DB::connection();
        $configuration = $first->getConfig();
        $configuration['name'] = 'authorization-contention';
        $second = DB::build($configuration);
        try {
            self::assertNotSame($first->scalar('SELECT pg_backend_pid()'), $second->scalar('SELECT pg_backend_pid()'));
            self::assertSame($first->scalar('SELECT current_database()'), $second->scalar('SELECT current_database()'));
            $lock = "hashtextextended('authorization-catalogue', 0)";
            self::assertFalse($second->scalar("SELECT pg_try_advisory_xact_lock($lock)"));
            $different = "hashtextextended('authorization-initial-profiles', 0)";
            self::assertTrue($second->scalar("SELECT pg_try_advisory_xact_lock($different)"));
            $role = $this->roles->create($this->organization(), 'Contended identity', '', []);
            self::assertFalse($second->scalar('SELECT pg_try_advisory_xact_lock(hashtextextended(?, 0))', ['authorization:role:'.$role->value]));
            self::assertTrue($second->scalar('SELECT pg_try_advisory_xact_lock(hashtextextended(?, 0))', ['authorization:assignment:'.$role->value]));
        } finally {
            DB::purge('authorization-contention');
        }
    }

    private function organization(): RoleOwner
    {
        $entity = CanonicalIdentifier::generate();
        $professional = CanonicalIdentifier::generate()->value;
        $legal = CanonicalIdentifier::generate()->value;
        DB::table('business_legal_identities')->insert([
            'id' => $legal, 'legal_name' => 'Test company', 'legal_form' => 'Company',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('business_professional_identities')->insert([
            'id' => $professional, 'legal_identity_id' => $legal, 'trading_name' => 'Test company',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('business_entities')->insert([
            'id' => $entity->value, 'kind' => 'organization', 'professional_identity_id' => $professional,
            'created_at' => now(), 'updated_at' => now(), 'state' => 'Draft', 'version' => 1,
        ]);
        DB::table('tenant_contexts')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'organization_id' => $entity->value, 'created_at' => now(),
        ]);
        DB::table('service_provider_relationships')->insert([
            'organization_id' => $entity->value, 'provider_kind' => 'main', 'version' => 1, 'effective_at' => now(),
        ]);

        return new RoleOwner('organization', $entity);
    }

    private function main(): RoleOwner
    {
        $target = CanonicalIdentifier::generate()->value;
        $portal = CanonicalIdentifier::generate();
        $set = CanonicalIdentifier::generate()->value;
        DB::table('installation_controls')->insert(['target_id' => $target, 'state' => 'uninitialized', 'generation' => 1]);
        DB::table('ownership_sets')->insert([
            'id' => $set, 'business_type' => 'main', 'business_id' => $portal->value,
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('main_portal_identity')->insert([
            'slot' => 1, 'id' => $portal->value, 'target_id' => $target, 'ownership_set_id' => $set,
            'legal_name' => 'Portal', 'legal_form' => 'Company', 'created_at' => now(),
        ]);

        return new RoleOwner('main', $portal);
    }

    private function account(RoleOwner $owner): CanonicalIdentifier
    {
        $account = CanonicalIdentifier::generate();
        $operation = CanonicalIdentifier::generate()->value;
        DB::table('user_masters')->insert([
            'id' => $account->value, 'email' => $account->value.'@example.test', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('customer_account_bindings')->insert([
            'user_id' => $account->value, 'organization_id' => $owner->id->value, 'created_at' => now(),
        ]);
        DB::table('user_account_history')->insert([
            'operation_id' => $operation, 'user_id' => $account->value, 'prior_state' => 'Pending Verification',
            'next_state' => 'Active', 'version' => 2, 'actor_reference' => 'test',
            'reason' => 'Verified fixture', 'effective_at' => now(), 'recorded_at' => now(),
        ]);
        DB::table('user_masters')->where('id', $account->value)->update([
            'state' => 'Active', 'email_verified' => true, 'version' => 2, 'lifecycle_operation_id' => $operation,
            'lifecycle_actor' => 'test', 'lifecycle_reason' => 'Verified fixture', 'lifecycle_at' => now(),
        ]);

        return $account;
    }

    /** @param class-string<\Throwable> $type */
    private function rejected(Closure $operation, string $type = InvalidArgumentException::class): void
    {
        try {
            DB::transaction($operation);
            self::fail('The operation should have been rejected.');
        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error);
        }
    }
}
