<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Stage 01-B: a delegation is constrained by the delegator's own effective authority
 * (Master Decision §3.18), and an applicable Direct Deny overrides grants and delegations
 * (policy D1). So a stored issuer `portal_grants` row must not keep a delegation exercisable
 * when the issuer holds an applicable Direct Deny on `organization_users.manage`.
 */
final class DelegationDenyTest extends TestCase
{
    use RefreshDatabase;

    private string $portal;

    private string $organization;

    private string $shop;

    private string $tenant;

    private string $issuerId;

    private string $recipientId;

    private string $grantId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->portal = (string) Str::uuid7();
        DB::table('business_identities')->insert(['id' => $this->portal, 'kind' => 'Main Portal', 'professional_name' => 'MP']);
        DB::table('portal_installation')->where('id', 1)->update(['stage' => 'ready', 'portal_id' => $this->portal]);

        $this->organization = (string) Str::uuid7();
        DB::table('business_identities')->insert(['id' => $this->organization, 'kind' => 'Organization', 'professional_name' => 'Org']);
        $this->shop = (string) Str::uuid7();
        DB::table('business_identities')->insert(['id' => $this->shop, 'kind' => 'Shop', 'professional_name' => 'Shop', 'parent_id' => $this->organization]);
        $this->tenant = (string) Str::uuid7();
        DB::table('customer_tenants')->insert(['id' => $this->tenant, 'organization_id' => $this->organization, 'provider_id' => $this->portal]);

        $this->issuerId = (string) Str::uuid7();
        DB::table('users')->insert(['id' => $this->issuerId, 'code' => 'DC0001', 'email' => 'dc1@test.invalid', 'password' => 'unused']);
        DB::table('portal_grants')->insert(['user_id' => $this->issuerId, 'business_id' => $this->portal, 'permission' => 'organization_users.manage']);
        DB::table('entity_user_scopes')->insert(['user_id' => $this->issuerId, 'business_id' => $this->portal]);

        $this->recipientId = (string) Str::uuid7();
        DB::table('users')->insert(['id' => $this->recipientId, 'code' => 'DC0002', 'email' => 'dc2@test.invalid', 'password' => 'unused']);
        DB::table('customer_accounts')->insert(['user_id' => $this->recipientId, 'tenant_id' => $this->tenant, 'state' => 'Active']);
        DB::table('customer_business_associations')->insert(['user_id' => $this->recipientId, 'business_id' => $this->shop, 'active' => true]);
        DB::table('customer_business_scopes')->insert(['user_id' => $this->recipientId, 'business_id' => $this->shop]);

        $this->grantId = (string) Str::uuid7();
        DB::table('organization_access_delegations')->insert([
            'id' => $this->grantId, 'tenant_id' => $this->tenant, 'business_id' => $this->shop,
            'recipient_id' => $this->recipientId, 'granted_by' => $this->issuerId,
            'allowed_actions' => json_encode(['mapping.initiate'], JSON_THROW_ON_ERROR),
            'starts_at' => now()->subMinute(), 'ends_at' => now()->addHour(),
        ]);
    }

    /** The recipient exercises the delegated action through the access-delegation gate. */
    private function recipientSeesDelegation(): bool
    {
        $this->actingAs(User::findOrFail($this->recipientId));

        return $this->getJson('/api/v1/organization-access-delegations')->assertOk()->json('0.id') === $this->grantId;
    }

    public function test_delegation_exercisable_while_issuer_authority_is_effective(): void
    {
        $this->assertTrue($this->recipientSeesDelegation(), 'a live delegation must be exercisable before any deny');
    }

    public function test_issuer_deny_suppresses_the_delegation(): void
    {
        $this->assertTrue($this->recipientSeesDelegation(), 'delegation must be live before the issuer deny');

        DB::table('entity_permission_denies')->insert([
            'id' => (string) Str::uuid7(), 'business_id' => $this->portal, 'user_id' => $this->issuerId,
            'action' => 'organization_users.manage', 'reason' => 'issuer restricted',
            'created_by' => $this->issuerId,
        ]);

        $this->assertFalse($this->recipientSeesDelegation(), 'an issuer Direct Deny must suppress the delegation');
    }

    public function test_expired_issuer_deny_does_not_suppress_the_delegation(): void
    {
        DB::table('entity_permission_denies')->insert([
            'id' => (string) Str::uuid7(), 'business_id' => $this->portal, 'user_id' => $this->issuerId,
            'action' => 'organization_users.manage', 'reason' => 'expired',
            'created_by' => $this->issuerId, 'expires_at' => now()->subMinute(),
        ]);

        $this->assertTrue($this->recipientSeesDelegation(), 'an expired issuer deny must not suppress the delegation');
    }

    public function test_issuer_scope_removal_suppresses_delegation_without_revocation(): void
    {
        $this->assertTrue($this->recipientSeesDelegation());
        $scope = ['user_id' => $this->issuerId, 'business_id' => $this->portal];
        DB::table('entity_user_scopes')->where($scope)->delete();
        $this->assertFalse($this->recipientSeesDelegation());
        $this->assertNull(DB::table('organization_access_delegations')->where('id', $this->grantId)->value('revoked_at'));
        DB::table('entity_user_scopes')->insert($scope);
        $this->assertTrue($this->recipientSeesDelegation());
    }

    public function test_role_derived_issuer_authority_is_revalidated(): void
    {
        $role = (string) Str::uuid7();
        DB::table('organization_business_roles')->insert(['id' => $role, 'business_id' => $this->portal, 'name' => 'Delegation issuer']);
        DB::table('organization_role_permissions')->insert(['role_id' => $role, 'action' => 'organization_users.manage']);
        DB::table('organization_role_assignments')->insert(['role_id' => $role, 'user_id' => $this->issuerId]);
        DB::table('portal_grants')->where('user_id', $this->issuerId)->delete();
        $this->assertTrue($this->recipientSeesDelegation());
        DB::table('permission_definitions')->where('code', 'organization_users.manage')->update(['active' => false]);
        $this->assertFalse($this->recipientSeesDelegation());
        DB::table('permission_definitions')->where('code', 'organization_users.manage')->update(['active' => true]);
        $this->assertTrue($this->recipientSeesDelegation());
        DB::table('organization_role_assignments')->where('role_id', $role)->delete();
        $this->assertFalse($this->recipientSeesDelegation());
    }

}
