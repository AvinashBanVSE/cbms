<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Authorization\CustomerPermissionGrants;
use App\Authorization\EffectiveGrants;
use App\Authorization\EntityRoleAccess;
use App\Authorization\OrganizationAccessDelegation;
use App\Authorization\PermissionCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Stage 01-C regression: a positive grant from ANY source (direct `customer_permissions`, Main
 * Portal `portal_grants`, role) cannot bypass the mandatory authorization
 * boundaries — independent scope, membership/association and account eligibility. The action-level
 * evaluator fails closed through `EntityRoleAccess::eligible()`; these tests pin the query-level
 * discovery paths to the same boundaries so removing a scope row has the same effect at both levels
 * and across every grant source, and that the Main Portal/platform separation still holds.
 */
final class MandatoryBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private string $portal;

    private string $organization;

    private string $shop;

    private string $tenantId;

    private string $userId;

    private EntityRoleAccess $access;

    protected function setUp(): void
    {
        parent::setUp();

        $this->portal = (string) Str::uuid7();
        DB::table('business_identities')->insert(['id' => $this->portal, 'kind' => 'Main Portal', 'professional_name' => 'MP']);
        DB::table('portal_installation')->where('id', 1)->update(['portal_id' => $this->portal, 'stage' => 'ready']);

        $this->organization = (string) Str::uuid7();
        DB::table('business_identities')->insert(['id' => $this->organization, 'kind' => 'Organization', 'professional_name' => 'Org']);

        $this->shop = (string) Str::uuid7();
        DB::table('business_identities')->insert(['id' => $this->shop, 'kind' => 'Shop', 'professional_name' => 'Shop', 'parent_id' => $this->organization]);

        $this->tenantId = (string) Str::uuid7();
        DB::table('customer_tenants')->insert(['id' => $this->tenantId, 'organization_id' => $this->organization, 'provider_id' => $this->portal]);

        $this->userId = (string) Str::uuid7();
        DB::table('users')->insert(['id' => $this->userId, 'code' => 'MB0001', 'email' => 'mb1@test.invalid', 'password' => 'unused']);
        DB::table('customer_accounts')->insert(['user_id' => $this->userId, 'tenant_id' => $this->tenantId, 'state' => 'Active']);
        DB::table('customer_business_associations')->insert(['user_id' => $this->userId, 'business_id' => $this->organization, 'active' => true]);
        DB::table('customer_business_scopes')->insert(['user_id' => $this->userId, 'business_id' => $this->organization]);

        $this->access = new EntityRoleAccess;
    }

    /** The action the user effectively holds for one business, from the shared deny-overlaid resolver. */
    private function held(string $business, string $action): bool
    {
        return DB::query()->fromSub(EffectiveGrants::for($this->userId, $business), 'grant')
            ->where('grant.action', $action)->exists();
    }

    /**
     * The scope-aware customer discovery path (CustomerPermissionGrants::forUser), the one the
     * client-activation consumer uses. Both this projection and the effective-grant query must
     * apply the same principal-specific mandatory boundary.
     */
    private function customerHeld(string $business, string $action): bool
    {
        return DB::query()->fromSub(CustomerPermissionGrants::forUser($this->userId), 'grant')
            ->where('grant.business_id', $business)
            ->where('grant.action', $action)->exists();
    }

    /** The client-activation effective-authority path (query level, through CustomerPermissionGrants). */
    private function canActivate(): bool
    {
        return DB::table('customer_accounts as account')
            ->join('customer_tenants as tenant', 'tenant.id', '=', 'account.tenant_id')
            ->join('business_identities as organization', 'organization.id', '=', 'tenant.organization_id')
            ->join('customer_business_associations as association', function ($join): void {
                $join->on('association.user_id', '=', 'account.user_id')
                    ->on('association.business_id', '=', 'organization.id');
            })->join('customer_business_scopes as scope', function ($join): void {
                $join->on('scope.user_id', '=', 'account.user_id')
                    ->on('scope.business_id', '=', 'organization.id');
            })->joinSub(CustomerPermissionGrants::forUser($this->userId), 'permission', function ($join): void {
                $join->on('permission.user_id', '=', 'account.user_id')
                    ->on('permission.business_id', '=', 'tenant.organization_id')
                    ->where('permission.action', 'clients.activate');
            })->where('account.state', 'Active')->where('association.active', true)->exists();
    }

    private function directGrant(string $business, string $action = 'clients.activate'): void
    {
        DB::table('customer_permissions')->insert(['user_id' => $this->userId, 'business_id' => $business, 'action' => $action]);
    }

    private function roleGrant(bool $explicitVersion, string $business, string $action = 'clients.activate'): void
    {
        $role = (string) Str::uuid7();
        DB::table('organization_business_roles')->insert([
            'id' => $role, 'business_id' => $business, 'name' => $explicitVersion ? 'Role' : 'Default version role',
            ...($explicitVersion ? ['version' => 1] : []),
        ]);
        DB::table('organization_role_permissions')->insert(['role_id' => $role, 'action' => $action]);
        DB::table('organization_role_assignments')->insert(['role_id' => $role, 'user_id' => $this->userId]);
    }

    private function removeScope(string $business): void
    {
        DB::table('customer_business_scopes')->where(['user_id' => $this->userId, 'business_id' => $business])->delete();
    }

    public function test_direct_grant_with_all_boundaries_is_effective(): void
    {
        $this->directGrant($this->organization);

        $this->assertTrue($this->access->allows($this->userId, $this->organization, 'clients.activate'));
        $this->assertTrue($this->canActivate());
        $this->assertTrue($this->held($this->organization, 'clients.activate'));
    }

    public function test_governed_role_with_all_boundaries_is_effective(): void
    {
        $this->roleGrant(true, $this->organization);

        $this->assertTrue($this->access->allows($this->userId, $this->organization, 'clients.activate'));
        $this->assertTrue($this->canActivate());
    }

    public function test_default_version_role_with_all_boundaries_is_effective(): void
    {
        $this->roleGrant(false, $this->organization);

        $this->assertTrue($this->access->allows($this->userId, $this->organization, 'clients.activate'));
        $this->assertTrue($this->canActivate());
    }

    public function test_missing_scope_cannot_be_bypassed_through_a_direct_grant(): void
    {
        $this->directGrant($this->organization, 'clients.activate');
        $this->directGrant($this->shop, 'mapping.initiate');
        DB::table('customer_business_associations')->insert(['user_id' => $this->userId, 'business_id' => $this->shop, 'active' => true]);

        $this->assertTrue($this->access->allows($this->userId, $this->organization, 'clients.activate'));
        $this->assertFalse($this->access->eligible($this->userId, $this->shop));
        $this->assertFalse($this->access->allows($this->userId, $this->shop, 'mapping.initiate'));
        $this->assertFalse($this->customerHeld($this->shop, 'mapping.initiate'));
        $this->assertFalse($this->held($this->shop, 'mapping.initiate'));

        DB::table('customer_business_scopes')->insert(['user_id' => $this->userId, 'business_id' => $this->shop]);
        $this->assertTrue($this->access->allows($this->userId, $this->shop, 'mapping.initiate'));
        $this->assertTrue($this->held($this->shop, 'mapping.initiate'));

    }

    public function test_removing_required_scope_revokes_direct_grant_at_both_levels(): void
    {
        $this->directGrant($this->organization);
        $this->assertTrue($this->canActivate());

        $this->removeScope($this->organization);

        $this->assertFalse($this->canActivate(), 'scope removal blocks the direct-grant activation path');
        $this->assertFalse($this->access->allows($this->userId, $this->organization, 'clients.activate'));
        $this->assertFalse($this->customerHeld($this->organization, 'clients.activate'), 'scope removal empties the scoped customer resolver');
    }

    public function test_removing_required_scope_revokes_governed_role_grant_at_both_levels(): void
    {
        $this->roleGrant(true, $this->organization);
        $this->assertTrue($this->canActivate());

        $this->removeScope($this->organization);

        $this->assertFalse($this->canActivate(), 'scope removal blocks the governed-role activation path');
        $this->assertFalse($this->access->allows($this->userId, $this->organization, 'clients.activate'));
    }

    public function test_removing_required_scope_revokes_non_governed_role_grant_at_both_levels(): void
    {
        $this->roleGrant(false, $this->organization);
        $this->assertTrue($this->canActivate());

        $this->removeScope($this->organization);

        $this->assertFalse($this->canActivate(), 'scope removal blocks the default-version role activation path');
        $this->assertFalse($this->access->allows($this->userId, $this->organization, 'clients.activate'));
    }

    public function test_combined_direct_and_role_grants_cannot_bypass_scope(): void
    {
        $this->directGrant($this->organization);
        $this->roleGrant(true, $this->organization);
        $this->assertTrue($this->canActivate());

        $this->removeScope($this->organization);

        $this->assertFalse($this->canActivate(), 'two grant sources cannot outvote a missing mandatory scope');
        $this->assertFalse($this->access->allows($this->userId, $this->organization, 'clients.activate'));
    }

    public function test_inactive_account_cannot_be_bypassed_through_direct_grant(): void
    {
        $this->directGrant($this->organization);
        $this->assertTrue($this->canActivate());

        DB::table('customer_accounts')->where('user_id', $this->userId)->update(['state' => 'Suspended']);

        $this->assertFalse($this->canActivate(), 'an inactive account blocks the direct-grant path');
        $this->assertFalse($this->access->allows($this->userId, $this->organization, 'clients.activate'));
        $this->assertFalse($this->customerHeld($this->organization, 'clients.activate'), 'an inactive account empties the scoped customer resolver');
    }

    public function test_lapsed_association_cannot_be_bypassed_through_direct_grant(): void
    {
        $this->directGrant($this->organization);
        $this->assertTrue($this->canActivate());

        DB::table('customer_business_associations')->where(['user_id' => $this->userId, 'business_id' => $this->organization])->update(['active' => false]);

        $this->assertFalse($this->canActivate(), 'a lapsed association blocks the direct-grant path');
        $this->assertFalse($this->access->allows($this->userId, $this->organization, 'clients.activate'));
    }

    public function test_main_portal_grant_is_unusable_when_the_user_also_holds_a_customer_account(): void
    {
        DB::table('portal_grants')->insert(['user_id' => $this->userId, 'business_id' => $this->portal, 'permission' => 'audit_trail.view']);
        DB::table('entity_user_scopes')->insert(['user_id' => $this->userId, 'business_id' => $this->portal]);

        // The same user holds a customer account (setUp), so the Main Portal grant is unusable at
        // both the action level and the discovery list (approved platform/customer separation).
        $this->assertFalse($this->access->allows($this->userId, $this->portal, 'audit_trail.view'));
        $this->assertSame([], DB::query()->fromSub(EffectiveGrants::for($this->userId, $this->portal), 'grant')->pluck('action')->all());
        $this->assertFalse($this->access->portal($this->userId), 'portal() already excludes customer accounts');
    }

    public function test_separate_portal_operator_keeps_authority_and_admin_flag(): void
    {
        $operator = (string) Str::uuid7();
        DB::table('users')->insert(['id' => $operator, 'code' => 'MB0002', 'email' => 'mb2@test.invalid', 'password' => 'unused']);
        DB::table('portal_grants')->insert(['user_id' => $operator, 'business_id' => $this->portal, 'permission' => 'organization_users.manage']);
        DB::table('entity_user_scopes')->insert(['user_id' => $operator, 'business_id' => $this->portal]);

        // A clean platform operator (no customer/provider account): the portal grant is effective and
        // portal() — the administrative migration authority — recognises them.
        $this->assertTrue($this->access->allows($operator, $this->portal, 'organization_users.manage'));
        $this->assertTrue($this->access->portal($operator));
    }

    public function test_bootstrap_provisioned_operator_records_and_keeps_scope(): void
    {
        // InstallationController bootstrap creates both portal_grants and an entity_user_scopes row
        // for the first owner, so portal authority stays effective under consistent enforcement.
        $owner = (string) Str::uuid7();
        DB::table('users')->insert(['id' => $owner, 'code' => 'MB0004', 'email' => 'mb4@test.invalid', 'password' => 'unused']);
        DB::table('entity_user_scopes')->insert(['user_id' => $owner, 'business_id' => $this->portal]);
        foreach (array_keys(PermissionCatalogue::mainPortal()) as $permission) {
            DB::table('portal_grants')->insert(['user_id' => $owner, 'business_id' => $this->portal, 'permission' => $permission]);
        }

        $this->assertTrue($this->access->allows($owner, $this->portal, 'audit_trail.view'));
        $this->assertTrue($this->access->portal($owner));
    }

    public function test_delegation_is_suppressed_when_the_issuer_holds_an_applicable_deny(): void
    {
        // Stage 01-B pinned the deny gate on the delegation issuer; retained as a cross-stage guard
        // so a Stage 01-C change cannot silently undo the deny suppression of a delegation.
        $issuer = (string) Str::uuid7();
        DB::table('users')->insert(['id' => $issuer, 'code' => 'MB0003', 'email' => 'mb3@test.invalid', 'password' => 'unused']);
        DB::table('portal_grants')->insert(['user_id' => $issuer, 'business_id' => $this->portal, 'permission' => 'organization_users.manage']);
        DB::table('entity_user_scopes')->insert(['user_id' => $issuer, 'business_id' => $this->portal]);

        // activeAssignments also requires recipient association/scope on the delegated business and
        // a business that is a child of the recipient's tenant Organization, so grant on the Shop.
        DB::table('customer_business_associations')->insert(['user_id' => $this->userId, 'business_id' => $this->shop, 'active' => true]);
        DB::table('customer_business_scopes')->insert(['user_id' => $this->userId, 'business_id' => $this->shop]);

        DB::table('organization_access_delegations')->insert([
            'id' => (string) Str::uuid7(), 'tenant_id' => $this->tenantId, 'business_id' => $this->shop,
            'recipient_id' => $this->userId, 'granted_by' => $issuer,
            'allowed_actions' => json_encode(['mapping.initiate']),
            'starts_at' => now()->subMinute(), 'ends_at' => now()->addHour(),
        ]);

        $active = fn (): int => DB::query()->fromSub(app(OrganizationAccessDelegation::class)->activeAssignments($this->userId), 'g')->count();
        $this->assertSame(1, $active(), 'a valid issuer delegation is exercisable');

        DB::table('entity_permission_denies')->insert([
            'id' => (string) Str::uuid7(), 'business_id' => $this->portal, 'user_id' => $issuer,
            'action' => 'organization_users.manage', 'reason' => 'suspended', 'created_by' => $issuer,
        ]);
        $this->assertSame(0, $active(), 'an issuer deny suppresses the delegation it authorized');
    }
}
