<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Authorization\AuthorizationEvaluator;
use App\Authorization\CustomerBusinessAccess;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Stage 01-A: an applicable Direct Deny is scoped to its own Business Entity, so it must not
 * suppress the same action in unrelated entities during cross-entity discovery.
 *
 * Regression guard for the resolver's deny overlay: the deny must be correlated to the grant's
 * own entity in BOTH the action-level path (one entity) and the cross-entity list path (all
 * entities), so A/B/C stay consistent.
 */
final class CrossEntityDenyIsolationTest extends TestCase
{
    use RefreshDatabase;

    private string $portal;

    private string $organization;

    private string $tenant;

    private string $userId;

    private AuthorizationEvaluator $evaluator;

    private CustomerBusinessAccess $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->evaluator = new AuthorizationEvaluator;
        $this->customer = new CustomerBusinessAccess;

        $this->portal = (string) Str::uuid7();
        DB::table('business_identities')->insert(['id' => $this->portal, 'kind' => 'Main Portal', 'professional_name' => 'MP']);
        DB::table('portal_installation')->where('id', 1)->update(['stage' => 'ready', 'portal_id' => $this->portal]);

        $this->organization = (string) Str::uuid7();
        DB::table('business_identities')->insert(['id' => $this->organization, 'kind' => 'Organization', 'professional_name' => 'Org']);
        $this->tenant = (string) Str::uuid7();
        DB::table('customer_tenants')->insert(['id' => $this->tenant, 'organization_id' => $this->organization, 'provider_id' => $this->portal]);

        $this->userId = (string) Str::uuid7();
        DB::table('users')->insert(['id' => $this->userId, 'code' => 'XA0001', 'email' => 'xa@test.invalid', 'password' => 'unused']);
        DB::table('customer_accounts')->insert(['user_id' => $this->userId, 'tenant_id' => $this->tenant, 'state' => 'Active']);
    }

    /** @return array{string, string, string} Shop A, B, C ids under one tenant. */
    private function shops(): array
    {
        $shops = [];
        foreach (['A', 'B', 'C'] as $label) {
            $id = (string) Str::uuid7();
            DB::table('business_identities')->insert(['id' => $id, 'kind' => 'Shop', 'professional_name' => 'Shop '.$label, 'parent_id' => $this->organization]);
            DB::table('customer_business_associations')->insert(['user_id' => $this->userId, 'business_id' => $id, 'active' => true]);
            DB::table('customer_business_scopes')->insert(['user_id' => $this->userId, 'business_id' => $id]);
            $shops[$label] = $id;
        }

        return [$shops['A'], $shops['B'], $shops['C']];
    }

    private function directGrant(string $shop): void
    {
        DB::table('customer_permissions')->insert(['user_id' => $this->userId, 'business_id' => $shop, 'action' => 'mapping.initiate']);
    }

    private function roleGrant(string $shop): void
    {
        $role = (string) Str::uuid7();
        DB::table('organization_business_roles')->insert(['id' => $role, 'business_id' => $shop, 'name' => 'Worker', 'version' => 1]);
        DB::table('organization_role_permissions')->insert(['role_id' => $role, 'action' => 'mapping.initiate']);
        DB::table('organization_role_assignments')->insert(['role_id' => $role, 'user_id' => $this->userId]);
    }

    private function deny(string $shop): void
    {
        DB::table('entity_permission_denies')->insert([
            'id' => (string) Str::uuid7(), 'business_id' => $shop, 'user_id' => $this->userId,
            'action' => 'mapping.initiate', 'reason' => 'shop a blocked', 'created_by' => $this->userId,
        ]);
    }

    /** Effective permission per shop from the cross-entity discovery path. @return array<string,bool> */
    private function discovery(): array
    {
        $this->actingAs(User::findOrFail($this->userId));
        $rows = $this->customer->mappingContexts();
        $effective = [];
        foreach ($rows as $row) {
            if ($row->action === 'mapping.initiate') {
                $effective[(string) $row->id] = (string) $row->id;
            }
        }

        return $effective;
    }

    public function test_deny_in_shop_a_does_not_suppress_b_and_c_direct_grants(): void
    {
        [$a, $b, $c] = $this->shops();
        foreach ([$a, $b, $c] as $shop) {
            $this->directGrant($shop);
        }
        $this->deny($a);

        // Action-level (per-entity) path: only Shop A denied.
        $this->assertFalse($this->evaluator->decide($this->userId, $a)->allows('mapping.initiate'), 'Shop A denied');
        $this->assertTrue($this->evaluator->decide($this->userId, $b)->allows('mapping.initiate'), 'Shop B allowed');
        $this->assertTrue($this->evaluator->decide($this->userId, $c)->allows('mapping.initiate'), 'Shop C allowed');

        // Cross-entity discovery path must agree with the per-entity results.
        $discovery = $this->discovery();
        $this->assertArrayNotHasKey($a, $discovery, 'Shop A absent from discovery');
        $this->assertSame($b, $discovery[$b] ?? null, 'Shop B present in discovery');
        $this->assertSame($c, $discovery[$c] ?? null, 'Shop C present in discovery');
    }

    public function test_deny_in_shop_a_does_not_suppress_b_and_c_role_grants(): void
    {
        [$a, $b, $c] = $this->shops();
        foreach ([$a, $b, $c] as $shop) {
            $this->roleGrant($shop);
        }
        $this->deny($a);

        $this->assertFalse($this->evaluator->decide($this->userId, $a)->allows('mapping.initiate'));
        $this->assertTrue($this->evaluator->decide($this->userId, $b)->allows('mapping.initiate'));
        $this->assertTrue($this->evaluator->decide($this->userId, $c)->allows('mapping.initiate'));

        $discovery = $this->discovery();
        $this->assertArrayNotHasKey($a, $discovery);
        $this->assertSame($b, $discovery[$b] ?? null);
        $this->assertSame($c, $discovery[$c] ?? null);
    }

    public function test_deny_in_shop_a_does_not_suppress_b_and_c_combined_grants(): void
    {
        [$a, $b, $c] = $this->shops();
        foreach ([$a, $b, $c] as $shop) {
            $this->directGrant($shop);
            $this->roleGrant($shop);
        }
        $this->deny($a);

        $this->assertFalse($this->evaluator->decide($this->userId, $a)->allows('mapping.initiate'));
        $this->assertTrue($this->evaluator->decide($this->userId, $b)->allows('mapping.initiate'));
        $this->assertTrue($this->evaluator->decide($this->userId, $c)->allows('mapping.initiate'));

        $discovery = $this->discovery();
        $this->assertArrayNotHasKey($a, $discovery);
        $this->assertSame($b, $discovery[$b] ?? null);
        $this->assertSame($c, $discovery[$c] ?? null);
    }

    public function test_expired_deny_does_not_suppress_any_shop(): void
    {
        [$a, $b, $c] = $this->shops();
        foreach ([$a, $b, $c] as $shop) {
            $this->directGrant($shop);
        }
        $this->deny($a);
        DB::table('entity_permission_denies')->where('business_id', $a)->update(['expires_at' => now()->subMinute()]);

        $this->assertTrue($this->evaluator->decide($this->userId, $a)->allows('mapping.initiate'));
        $discovery = $this->discovery();
        $this->assertSame($a, $discovery[$a] ?? null);
        $this->assertSame($b, $discovery[$b] ?? null);
        $this->assertSame($c, $discovery[$c] ?? null);
    }
}
