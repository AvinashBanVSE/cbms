<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Authorization\CustomerPermissionGrants;
use App\Authorization\EffectiveGrants;
use App\Authorization\MainPortalAccess;
use App\Authorization\OrganizationBusinessRoles;
use App\Authorization\OrganizationOnboardingAccess;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Stage 01-B: an applicable Direct Deny must be honoured by EVERY effective-authority consumer,
 * not only the central evaluator. These tests pin the "grant present, deny present, access denied"
 * behaviour for each consumer that previously read raw grants and so bypassed the deny overlay.
 */
final class GrantResolverBypassTest extends TestCase
{
    use RefreshDatabase;

    private string $portal;

    private string $organization;

    private string $tenant;

    private string $userId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->portal = (string) Str::uuid7();
        DB::table('business_identities')->insert(['id' => $this->portal, 'kind' => 'Main Portal', 'professional_name' => 'MP']);
        DB::table('portal_installation')->where('id', 1)->update(['stage' => 'ready', 'portal_id' => $this->portal]);

        $this->organization = (string) Str::uuid7();
        DB::table('business_identities')->insert(['id' => $this->organization, 'kind' => 'Organization', 'professional_name' => 'Org']);
        $this->tenant = (string) Str::uuid7();
        DB::table('customer_tenants')->insert(['id' => $this->tenant, 'organization_id' => $this->organization, 'provider_id' => $this->portal]);

        $this->userId = (string) Str::uuid7();
        DB::table('users')->insert(['id' => $this->userId, 'code' => 'XB0001', 'email' => 'xb@test.invalid', 'password' => 'unused']);
        DB::table('customer_accounts')->insert(['user_id' => $this->userId, 'tenant_id' => $this->tenant, 'state' => 'Active']);
        DB::table('customer_business_associations')->insert(['user_id' => $this->userId, 'business_id' => $this->organization, 'active' => true]);
        DB::table('customer_business_scopes')->insert(['user_id' => $this->userId, 'business_id' => $this->organization]);
    }

    private function deny(string $action): void
    {
        DB::table('entity_permission_denies')->insert([
            'id' => (string) Str::uuid7(), 'business_id' => $this->organization, 'user_id' => $this->userId,
            'action' => $action, 'reason' => 'stage01b', 'created_by' => $this->userId,
        ]);
    }

    /** Both effective-authority resolvers must agree: grant resolves before a deny, suppressed after. */
    private function assertDenySuppresses(string $action): void
    {
        $this->assertNotEmpty($this->customerGrantProbe()($action), 'positive grant resolvable before a deny (customer authority)');
        $this->assertNotEmpty($this->resolverProbe()($action), 'positive grant resolvable before a deny (resolver)');
        $this->deny($action);
        $this->assertSame([], $this->customerGrantProbe()($action), 'an applicable deny must suppress the effective grant (customer authority)');
        $this->assertSame([], $this->resolverProbe()($action), 'an applicable deny must suppress the effective grant (resolver)');
    }

    /** The action the user effectively holds, from the shared deny-overlaid resolver. */
    private function resolverProbe(): callable
    {
        return fn (string $action): array => DB::query()
            ->fromSub(EffectiveGrants::for($this->userId, $this->organization), 'grant')
            ->where('grant.action', $action)->pluck('action')->all();
    }

    /** The actions reachable through `CustomerPermissionGrants::forUser` (effective-authority consumers). */
    private function customerGrantProbe(): callable
    {
        return fn (string $action): array => CustomerPermissionGrants::forUser($this->userId)
            ->where('action', $action)->pluck('action')->all();
    }

    public function test_direct_grant_subject_to_deny_is_suppressed(): void
    {
        DB::table('customer_permissions')->insert(['user_id' => $this->userId, 'business_id' => $this->organization, 'action' => 'clients.activate']);
        $this->assertDenySuppresses('clients.activate');
    }

    public function test_governed_role_grant_subject_to_deny_is_suppressed(): void
    {
        $role = (string) Str::uuid7();
        DB::table('organization_business_roles')->insert(['id' => $role, 'business_id' => $this->organization, 'name' => 'Worker', 'version' => 1]);
        DB::table('organization_role_permissions')->insert(['role_id' => $role, 'action' => 'clients.activate']);
        DB::table('organization_role_assignments')->insert(['role_id' => $role, 'user_id' => $this->userId]);
        $this->assertDenySuppresses('clients.activate');
    }

    public function test_role_with_default_version_cannot_bypass_deny(): void
    {
        $role = (string) Str::uuid7();
        DB::table('organization_business_roles')->insert(['id' => $role, 'business_id' => $this->organization, 'name' => 'Default version role']);
        DB::table('organization_role_permissions')->insert(['role_id' => $role, 'action' => 'clients.activate']);
        DB::table('organization_role_assignments')->insert(['role_id' => $role, 'user_id' => $this->userId]);
        $this->assertDenySuppresses('clients.activate');
    }

    public function test_combined_direct_and_role_grants_cannot_bypass_deny(): void
    {
        DB::table('customer_permissions')->insert(['user_id' => $this->userId, 'business_id' => $this->organization, 'action' => 'clients.activate']);
        $role = (string) Str::uuid7();
        DB::table('organization_business_roles')->insert(['id' => $role, 'business_id' => $this->organization, 'name' => 'Default version role']);
        DB::table('organization_role_permissions')->insert(['role_id' => $role, 'action' => 'clients.activate']);
        DB::table('organization_role_assignments')->insert(['role_id' => $role, 'user_id' => $this->userId]);
        $this->assertDenySuppresses('clients.activate');
    }

    /** The onboarding context is an effective-authority path built on CustomerPermissionGrants. */
    public function test_onboarding_context_respects_deny(): void
    {
        DB::table('customer_permissions')->insert(['user_id' => $this->userId, 'business_id' => $this->organization, 'action' => 'organization_users.provision']);
        $this->actingAs(User::findOrFail($this->userId));
        $access = new OrganizationOnboardingAccess(new MainPortalAccess);
        $this->assertNotNull($access->contextFor($this->userId), 'granted provision must resolve a context');

        $this->deny('organization_users.provision');
        $this->assertNull($access->contextFor($this->userId), 'an applicable deny must remove the effective onboarding authority');
    }

    /** Administrative inspection of stored grants stays a raw read (no deny overlay by design). */
    public function test_administrative_raw_grant_inspection_is_unaffected(): void
    {
        DB::table('customer_permissions')->insert(['user_id' => $this->userId, 'business_id' => $this->organization, 'action' => 'clients.activate']);
        $this->deny('clients.activate');

        // Raw source reads (administration/audit) still observe the stored grant.
        $stored = DB::table('customer_permissions')->where(['user_id' => $this->userId, 'business_id' => $this->organization, 'action' => 'clients.activate'])->exists();
        $this->assertTrue($stored, 'raw grant inspection must still see the stored grant');
        $roles = OrganizationBusinessRoles::permissionsFor($this->userId)->pluck('action')->all();
        $this->assertIsArray($roles, 'role grant query remains available for administration');
    }
}
