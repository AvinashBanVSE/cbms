<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\BusinessIdentity\BusinessIdentity;
use App\Domain\BusinessIdentity\BusinessKind;
use App\Domain\BusinessIdentity\BusinessState;
use App\Domain\BusinessIdentity\ServiceProviderReference;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class BusinessIdentityFoundationTest extends TestCase
{
    use DatabaseTransactions;

    private function id(): string
    {
        return CanonicalIdentifier::generate()->value;
    }

    private function professional(bool $legal = true, ?string $sharedLegal = null): string
    {
        $legalId = $sharedLegal;
        if ($legal && $legalId === null) {
            $legalId = $this->id();
            DB::table('business_legal_identities')->insert([
                'id' => $legalId, 'legal_name' => 'Verified legal name', 'legal_form' => 'Company',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $professional = $this->id();
        DB::table('business_professional_identities')->insert([
            'id' => $professional, 'trading_name' => 'Distinct trading name', 'legal_identity_id' => $legalId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $professional;
    }

    private function entity(string $kind, ?string $parent = null, bool $legal = true, ?string $sharedLegal = null): string
    {
        $id = $this->id();
        DB::table('business_entities')->insert([
            'id' => $id, 'kind' => $kind, 'parent_organization_id' => $parent,
            'professional_identity_id' => $this->professional($legal, $sharedLegal),
            'state' => 'Draft', 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function organization(?string $provider = null): string
    {
        $id = $this->entity('organization');
        DB::table('tenant_contexts')->insert(['id' => $this->id(), 'organization_id' => $id, 'created_at' => now()]);
        DB::table('service_provider_relationships')->insert([
            'organization_id' => $id, 'provider_kind' => $provider === null ? 'main' : 'sub',
            'sub_portal_id' => $provider, 'version' => 1, 'effective_at' => now(),
        ]);

        return $id;
    }

    private function transition(string $entity, string $next, int $version, ?string $operation = null): void
    {
        DB::table('business_entities')->where('id', $entity)->update([
            'state' => $next, 'version' => $version, 'lifecycle_operation_id' => $operation ?? $this->id(),
            'lifecycle_actor' => 'qualified-actor-reference', 'lifecycle_reason' => 'Test transition',
            'lifecycle_effective_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_typed_contexts_keep_provider_tenant_parent_and_legal_dimensions_separate(): void
    {
        $id = CanonicalIdentifier::generate();
        $provider = new ServiceProviderReference('main', null);
        $organization = new BusinessIdentity($id, BusinessKind::Organization, CanonicalIdentifier::generate(),
            CanonicalIdentifier::generate(), null, CanonicalIdentifier::generate(), $provider);
        $this->assertSame(BusinessKind::Organization, $organization->kind);
        $this->assertFalse(BusinessKind::Organization->isUnit());
        $this->assertTrue(BusinessKind::Shop->isUnit());
        $this->expectException(InvalidArgumentException::class);
        new BusinessIdentity($id, BusinessKind::Shop, CanonicalIdentifier::generate(), null, null, $id, null);
    }

    public function test_provider_reference_rejects_ambiguous_kind_or_target(): void
    {
        $this->assertSame('sub', (new ServiceProviderReference('sub', CanonicalIdentifier::generate()))->kind);
        $this->expectException(InvalidArgumentException::class);
        new ServiceProviderReference('main', CanonicalIdentifier::generate());
    }

    public function test_typed_lifecycle_matrix_and_context_boundaries(): void
    {
        $allowed = [
            'Draft' => ['Pending Verification', 'Active', 'Closed'],
            'Pending Verification' => ['Active', 'Closed'],
            'Active' => ['Suspended', 'Deactivated', 'Closed'],
            'Suspended' => ['Active', 'Deactivated', 'Closed'],
            'Deactivated' => ['Active', 'Closed'],
            'Closed' => [],
        ];
        foreach (BusinessState::cases() as $current) {
            foreach (BusinessState::cases() as $next) {
                $this->assertSame(in_array($next->value, $allowed[$current->value], true), $current->permits($next));
            }
        }
        $id = CanonicalIdentifier::generate();
        $unit = new BusinessIdentity($id, BusinessKind::Distributor, CanonicalIdentifier::generate(), null,
            CanonicalIdentifier::generate(), CanonicalIdentifier::generate(), null);
        $provider = new BusinessIdentity($id, BusinessKind::Provider, CanonicalIdentifier::generate(),
            CanonicalIdentifier::generate(), null, null, null);
        $this->assertTrue($unit->kind->isUnit());
        $this->assertNull($provider->tenantId);
    }

    public function test_typed_provider_cannot_be_a_tenant_or_customer_service_relation(): void
    {
        $id = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);
        new BusinessIdentity($id, BusinessKind::Provider, CanonicalIdentifier::generate(), $id,
            null, $id, new ServiceProviderReference('main', null));
    }

    public function test_unrecorded_ownership_does_not_block_complete_identity_foundation(): void
    {
        $provider = $this->entity('provider');
        $organization = $this->organization($provider);
        $distributor = $this->entity('distributor', $organization, false);
        $shop = $this->entity('shop', $organization, false);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $this->assertSame(0, DB::table('ownership_sets')->count());
        $this->assertSame(1, DB::table('tenant_contexts')->where('organization_id', $organization)->count());
        $this->assertSame($provider, DB::table('service_provider_relationships')->where('organization_id', $organization)->value('sub_portal_id'));
        $this->assertNotSame($distributor, $shop);
        $this->assertSame(2, DB::table('business_entities')->where('parent_organization_id', $organization)->count());
    }

    public function test_organization_requires_exact_tenant_and_provider_in_same_transaction(): void
    {
        $existingEntities = DB::table('business_entities')->count();
        try {
            DB::transaction(function (): void {
                $this->entity('organization');
                DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            });
            $this->fail('Incomplete Organization committed.');
        } catch (QueryException) {
            $this->assertSame($existingEntities, DB::table('business_entities')->count());
        }
        $organization = $this->organization();
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $this->assertNull(DB::table('service_provider_relationships')->where('organization_id', $organization)->value('sub_portal_id'));
    }

    public function test_units_require_existing_organization_and_cannot_be_reparented(): void
    {
        $existingEntities = DB::table('business_entities')->count();
        $provider = $this->entity('provider');
        try {
            DB::transaction(function () use ($provider): void {
                $this->entity('shop', $provider, false);
                DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            });
            $this->fail('Sub-Portal was accepted as Parent.');
        } catch (QueryException) {
            $this->assertSame($existingEntities + 1, DB::table('business_entities')->count());
        }
        $parent = $this->organization();
        $other = $this->organization();
        $shop = $this->entity('shop', $parent, false);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        try {
            DB::transaction(fn () => DB::table('business_entities')->where('id', $shop)->update(['parent_organization_id' => $other]));
            $this->fail('Unit moved to foreign Tenant.');
        } catch (QueryException) {
            $this->assertSame($parent, DB::table('business_entities')->where('id', $shop)->value('parent_organization_id'));
        }
    }

    public function test_required_legal_identity_and_explicit_shared_optional_legal_association(): void
    {
        $existingEntities = DB::table('business_entities')->count();
        try {
            DB::transaction(function (): void {
                $this->entity('provider', null, false);
                DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            });
            $this->fail('Provider without Legal Identity committed.');
        } catch (QueryException) {
            $this->assertSame($existingEntities, DB::table('business_entities')->count());
        }
        $parent = $this->organization();
        $shared = $this->id();
        DB::table('business_legal_identities')->insert([
            'id' => $shared, 'legal_name' => 'Shared legal person', 'legal_form' => 'Company',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $first = $this->entity('shop', $parent, true, $shared);
        $second = $this->entity('shop', $parent, true, $shared);
        $third = $this->entity('distributor', $parent, false);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $this->assertSame(2, DB::table('business_professional_identities')->where('legal_identity_id', $shared)->count());
        $this->assertCount(3, [$first, $second, $third]);
    }

    public function test_lifecycle_requires_allowed_transition_version_and_append_only_history(): void
    {
        $existingHistory = DB::table('business_lifecycle_history')->count();
        $provider = $this->entity('provider');
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $this->assertTrue(BusinessState::Draft->permits(BusinessState::Active));
        $this->assertFalse(BusinessState::Closed->permits(BusinessState::Active));
        try {
            DB::transaction(fn () => $this->transition($provider, 'Suspended', 2));
            $this->fail('Invalid Draft transition passed.');
        } catch (QueryException) {
            $this->assertSame($existingHistory, DB::table('business_lifecycle_history')->count());
        }
        $this->transition($provider, 'Active', 2);
        $this->transition($provider, 'Suspended', 3);
        $this->assertSame(2, DB::table('business_lifecycle_history')->where('business_id', $provider)->count());
        try {
            DB::transaction(fn () => $this->transition($provider, 'Closed', 3));
            $this->fail('Stale version passed.');
        } catch (QueryException) {
            $this->assertSame('Suspended', DB::table('business_entities')->where('id', $provider)->value('state'));
        }
        $this->expectException(QueryException::class);
        DB::table('business_lifecycle_history')->where('business_id', $provider)->delete();
    }

    public function test_provider_state_change_does_not_cascade_to_customer_and_parent_change_is_fenced(): void
    {
        $provider = $this->entity('provider');
        $organization = $this->organization($provider);
        $shop = $this->entity('shop', $organization, false);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $this->transition($provider, 'Active', 2);
        $this->transition($provider, 'Suspended', 3);
        $this->assertSame('Draft', DB::table('business_entities')->where('id', $organization)->value('state'));
        $this->assertSame('Draft', DB::table('business_entities')->where('id', $shop)->value('state'));
        try {
            DB::transaction(fn () => $this->transition($organization, 'Active', 2));
            $this->fail('Parent operation without a coordinated child boundary passed.');
        } catch (QueryException) {
            $this->assertSame(0, DB::table('business_lifecycle_history')->where('business_id', $organization)->count());
        }
    }

    public function test_foundation_relationship_cannot_be_deleted_or_silently_rebound(): void
    {
        $organization = $this->organization();
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        foreach (['tenant_contexts', 'service_provider_relationships'] as $table) {
            try {
                DB::transaction(fn () => DB::table($table)->where('organization_id', $organization)->delete());
                $this->fail('Required relationship was deleted.');
            } catch (QueryException) {
                $this->assertSame(1, DB::table($table)->where('organization_id', $organization)->count());
            }
        }
        $this->expectException(QueryException::class);
        DB::table('service_provider_relationships')->where('organization_id', $organization)->update(['version' => 2]);
    }

    public function test_tenant_tables_default_deny_non_owner_runtime_roles(): void
    {
        $tables = ['business_legal_identities', 'business_professional_identities', 'business_entities',
            'tenant_contexts', 'service_provider_relationships', 'business_lifecycle_history'];
        $enabled = DB::table('pg_class')->whereIn('relname', $tables)->where('relrowsecurity', true)->count();
        $this->assertSame(count($tables), $enabled);
        $this->assertSame(0, DB::table('pg_policies')->whereIn('tablename', $tables)->count());
    }

    public function test_ownership_targets_exact_independent_business_without_becoming_creation_prerequisite(): void
    {
        $organization = $this->organization();
        $shop = $this->entity('shop', $organization, false);
        $owner = $this->id();
        DB::table('owner_masters')->insert([
            'id' => $owner, 'owner_type' => 'individual', 'official_name' => 'Verified owner',
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $set = $this->id();
        DB::table('ownership_sets')->insert([
            'id' => $set, 'business_type' => 'shop', 'business_id' => $shop, 'version' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ownership_links')->insert([
            'id' => $this->id(), 'set_id' => $set, 'owner_id' => $owner, 'created_at' => now(),
        ]);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $this->assertSame(0, DB::table('ownership_sets')->where('business_id', $organization)->count());
        try {
            DB::transaction(fn () => DB::table('ownership_sets')->insert([
                'id' => $this->id(), 'business_type' => 'distributor', 'business_id' => $shop,
                'version' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]));
            $this->fail('Foreign entity kind was accepted as ownership target.');
        } catch (QueryException) {
            $this->assertSame(1, DB::table('ownership_sets')->count());
        }
        $this->expectException(QueryException::class);
        DB::table('ownership_sets')->where('id', $set)->update(['business_id' => $organization]);
    }

    public function test_business_identity_cannot_be_physically_deleted(): void
    {
        $organization = $this->organization();
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $this->expectException(QueryException::class);
        DB::table('business_entities')->where('id', $organization)->delete();
    }
}
