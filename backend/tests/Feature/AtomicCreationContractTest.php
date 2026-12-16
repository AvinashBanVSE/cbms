<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\DomainTransactionBoundary;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Execution\TrustedContext;
use App\Application\Provisioning\AtomicCreationContract;
use App\Application\Provisioning\CreationCapacity;
use App\Application\Provisioning\CreationPlan;
use App\Application\Provisioning\CreationPrerequisites;
use App\Application\Provisioning\StructuralRecordValidator;
use App\Application\Provisioning\StructuralSnapshot;
use App\Domain\BusinessIdentity\BusinessKind;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class AtomicCreationContractTest extends TestCase
{
    use DatabaseTransactions;

    private function id(): CanonicalIdentifier
    {
        return CanonicalIdentifier::generate();
    }

    private function entity(CanonicalIdentifier $id, string $kind, ?CanonicalIdentifier $parent = null): void
    {
        $legal = $this->id();
        $professional = $this->id();
        DB::table('business_legal_identities')->insert([
            'id' => $legal->value, 'legal_name' => 'Qualified fixture', 'legal_form' => 'Company',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('business_professional_identities')->insert([
            'id' => $professional->value, 'trading_name' => 'Fixture business',
            'legal_identity_id' => $legal->value, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('business_entities')->insert([
            'id' => $id->value, 'kind' => $kind, 'parent_organization_id' => $parent?->value,
            'professional_identity_id' => $professional->value, 'state' => 'Draft', 'version' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($kind === 'organization') {
            DB::table('tenant_contexts')->insert([
                'id' => $this->id()->value, 'organization_id' => $id->value, 'created_at' => now(),
            ]);
            DB::table('service_provider_relationships')->insert([
                'organization_id' => $id->value, 'provider_kind' => 'main',
                'version' => 1, 'effective_at' => now(),
            ]);
        }
    }

    private function account(CanonicalIdentifier $business, string $kind): CanonicalIdentifier
    {
        $account = $this->id();
        DB::table('user_masters')->insert([
            'id' => $account->value, 'email' => $account->value.'@example.test',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table($kind === 'provider' ? 'provider_account_bindings' : 'customer_account_bindings')->insert([
            'user_id' => $account->value, $kind === 'provider' ? 'provider_id' : 'organization_id' => $business->value,
            'created_at' => now(),
        ]);
        DB::table('credential_identities')->insert(['user_id' => $account->value]);
        DB::table('administrative_designations')->insert([
            'id' => $this->id()->value, 'context_kind' => $kind === 'provider' ? 'provider' : 'customer',
            'business_id' => $business->value, 'account_id' => $account->value, 'created_at' => now(),
        ]);

        return $account;
    }

    private function actor(): TrustedContext
    {
        $account = $this->id();

        return TrustedContext::fromVerifiedFacts($account, $account, 'main', $this->id(), 'provisioning');
    }

    private function prerequisites(bool $failCommercial = false): FixtureCreationPrerequisites
    {
        return new FixtureCreationPrerequisites($failCommercial);
    }

    private function contract(CreationPrerequisites $gate): AtomicCreationContract
    {
        return new AtomicCreationContract(new DomainTransactionBoundary(new ExecutionTransaction(new EventRegistry)),
            new StructuralRecordValidator, $gate);
    }

    public function test_atomic_provider_creation_orders_commercial_before_first_account_and_replays(): void
    {
        $gate = $this->prerequisites();
        $business = $this->id();
        $plan = new CreationPlan($business, BusinessKind::Provider, null, null);
        $actor = $this->actor();
        $writeIdentity = function (string $attempt) use ($business, $gate): CanonicalIdentifier {
            $gate->steps[] = 'identity';
            $this->entity($business, 'provider');

            return $business;
        };
        $writeAccount = function (CanonicalIdentifier $target, string $attempt) use ($gate): CanonicalIdentifier {
            $gate->steps[] = 'account';

            return $this->account($target, 'provider');
        };
        $contract = $this->contract($gate);
        $result = $contract->assemble($plan, $actor, 'sub_portals.provision', 'request-1', str_repeat('a', 64), $writeIdentity, $writeAccount);
        $this->assertSame($business->value, $result->value);
        $this->assertSame(['current', 'identity', 'commercial', 'account', 'authority'], $gate->steps);
        $this->assertSame($business->value, $contract->assemble($plan, $actor, 'sub_portals.provision', 'request-1', str_repeat('a', 64),
            $writeIdentity, $writeAccount)->value);
        $this->assertSame(['current', 'identity', 'commercial', 'account', 'authority', 'current'], $gate->steps);
        $gate->authorized = false;
        try {
            $contract->assemble($plan, $actor, 'sub_portals.provision', 'request-1', str_repeat('a', 64), $writeIdentity, $writeAccount);
            $this->fail('A revoked creator received a committed business identity.');
        } catch (InvalidArgumentException $error) {
            $this->assertSame('Creator authority revoked.', $error->getMessage());
        }
        $this->assertSame(1, DB::table('mandatory_audit')->where('event', 'sub_portals.provision')->count());
        $this->assertSame(1, DB::table('business_entities')->where('id', $business->value)->count());
        $this->assertSame(0, DB::table('ownership_sets')->where('business_id', $business->value)->count());
    }

    public function test_missing_commercial_dependency_rolls_back_uncommitted_identity(): void
    {
        $gate = $this->prerequisites(true);
        $business = $this->id();
        try {
            $this->contract($gate)->assemble(new CreationPlan($business, BusinessKind::Organization, null, null),
                $this->actor(), 'organizations.provision', 'request-2', str_repeat('b', 64),
                function (string $attempt) use ($business): CanonicalIdentifier {
                    $this->entity($business, 'organization');

                    return $business;
                }, fn (CanonicalIdentifier $target, string $attempt): CanonicalIdentifier => $this->account($target, 'customer'));
            $this->fail('Incomplete business committed.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, DB::table('business_entities')->where('id', $business->value)->count());
            $this->assertSame(0, DB::table('execution_attempts')->where('request_key', 'request-2')->count());
        }
    }

    public function test_committed_replay_rejects_different_target_actor_context_and_parent_or_reuse(): void
    {
        $parent = $this->id();
        $this->entity($parent, 'organization');
        $account = $this->account($parent, 'customer');
        $unit = $this->id();
        $actor = $this->actor();
        $contract = $this->contract($this->prerequisites());
        $plan = new CreationPlan($unit, BusinessKind::Shop, $parent, $account);
        $identity = function (string $attempt) use ($unit, $parent): CanonicalIdentifier {
            $this->entity($unit, 'shop', $parent);

            return $unit;
        };
        $association = function (CanonicalIdentifier $target, string $attempt) use ($account): CanonicalIdentifier {
            DB::table('user_business_associations')->insert([
                'id' => $this->id()->value, 'user_id' => $account->value,
                'unit_id' => $target->value, 'created_at' => now(),
            ]);

            return $account;
        };
        $fingerprint = str_repeat('d', 64);
        $this->assertSame($unit->value, $contract->assemble($plan, $actor, 'shops.provision', 'exact-replay',
            $fingerprint, $identity, $association)->value);
        $this->assertSame($unit->value, $contract->assemble($plan, $actor, 'shops.provision', 'exact-replay',
            $fingerprint, $identity, $association)->value);

        $different = [
            [new CreationPlan($this->id(), BusinessKind::Shop, $parent, $account), $actor],
            [new CreationPlan($unit, BusinessKind::Distributor, $parent, $account), $actor],
            [new CreationPlan($unit, BusinessKind::Shop, $this->id(), $account), $actor],
            [new CreationPlan($unit, BusinessKind::Shop, $parent, $this->id()), $actor],
            [new CreationPlan($unit, BusinessKind::Shop, $parent, null), $actor],
            [$plan, TrustedContext::fromVerifiedFacts($this->id(), $actor->account, 'main', $actor->context, 'provisioning')],
            [$plan, TrustedContext::fromVerifiedFacts($actor->actor, $this->id(), 'main', $actor->context, 'provisioning')],
            [$plan, TrustedContext::fromVerifiedFacts($actor->actor, $actor->account, 'main', $this->id(), 'provisioning')],
        ];
        foreach ($different as [$replayPlan, $replayActor]) {
            try {
                $contract->assemble($replayPlan, $replayActor, 'shops.provision', 'exact-replay',
                    $fingerprint, $identity, $association);
                $this->fail('A different committed request replayed.');
            } catch (InvalidArgumentException) {
                $this->assertSame($unit->value, DB::table('execution_attempts')->where('request_key', 'exact-replay')->value('outcome_key'));
            }
        }
        $this->assertSame(1, DB::table('execution_attempts')->where('request_key', 'exact-replay')->count());
        $this->assertSame(1, DB::table('mandatory_audit')->where('event', 'shops.provision')->count());
    }

    public function test_exact_parent_existing_customer_reuse_and_no_unit_subscription(): void
    {
        $parent = $this->id();
        $this->entity($parent, 'organization');
        $account = $this->account($parent, 'customer');
        $unit = $this->id();
        $gate = $this->prerequisites();
        $plan = new CreationPlan($unit, BusinessKind::Shop, $parent, $account);
        $result = $this->contract($gate)->assemble($plan, $this->actor(), 'shops.provision', 'request-3', str_repeat('c', 64),
            function (string $attempt) use ($unit, $parent): CanonicalIdentifier {
                $this->entity($unit, 'shop', $parent);

                return $unit;
            }, function (CanonicalIdentifier $target, string $attempt) use ($account): CanonicalIdentifier {
                DB::table('user_business_associations')->insert([
                    'id' => $this->id()->value, 'user_id' => $account->value,
                    'unit_id' => $target->value, 'created_at' => now(),
                ]);

                return $account;
            });
        $this->assertSame($unit->value, $result->value);
        $this->assertSame(1, DB::table('user_masters')->where('id', $account->value)->count());
        $this->assertSame(0, DB::table('administrative_designations')->where('business_id', $unit->value)->count());
        $this->assertSame(0, DB::table('ownership_sets')->where('business_id', $unit->value)->count());
    }

    public function test_structural_snapshot_is_causal_and_stale_state_fails_closed(): void
    {
        $business = $this->id();
        $this->entity($business, 'provider');
        $account = $this->account($business, 'provider');
        $validator = new StructuralRecordValidator;
        $prior = $validator->business($business, $account);
        $operation = $this->id();
        DB::table('business_entities')->where('id', $business->value)->update([
            'state' => 'Pending Verification', 'version' => 2, 'lifecycle_operation_id' => $operation->value,
            'lifecycle_actor' => 'isolated-actor', 'lifecycle_reason' => 'Snapshot fixture',
            'lifecycle_effective_at' => now(),
        ]);
        $next = $validator->business($business, $account);
        $validator->assertCausalTransition($prior, $next, $operation);
        try {
            $validator->assertCausalTransition(new StructuralSnapshot($business, BusinessKind::Provider,
                $prior->state, $prior->version, $account, $this->id()), $next, $operation);
            $this->fail('Fabricated Parent snapshot accepted.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }
        $this->expectException(InvalidArgumentException::class);
        $validator->assertCurrent($prior);
    }

    public function test_lifecycle_evidence_cannot_be_rewritten_or_inserted_at_creation(): void
    {
        $business = $this->id();
        $this->entity($business, 'provider');
        try {
            DB::transaction(fn () => DB::table('business_entities')->where('id', $business->value)
                ->update(['lifecycle_actor' => 'fabricated']));
            $this->fail('Evidence changed without transition.');
        } catch (QueryException) {
            $this->assertNull(DB::table('business_entities')->where('id', $business->value)->value('lifecycle_actor'));
        }
        $professional = $this->id();
        $legal = $this->id();
        DB::table('business_legal_identities')->insert([
            'id' => $legal->value, 'legal_name' => 'Fixture legal identity', 'legal_form' => 'Company',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('business_professional_identities')->insert([
            'id' => $professional->value, 'trading_name' => 'Fixture', 'legal_identity_id' => $legal->value,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->expectException(QueryException::class);
        DB::table('business_entities')->insert([
            'id' => $this->id()->value, 'kind' => 'provider',
            'professional_identity_id' => $professional->value,
            'state' => 'Draft', 'version' => 1, 'lifecycle_actor' => 'fabricated',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_invalid_creation_shape_and_missing_credential_or_designation_fail(): void
    {
        try {
            new CreationPlan($this->id(), BusinessKind::Shop, null, null);
            $this->fail('Unit without Parent accepted.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }
        $business = $this->id();
        $this->entity($business, 'provider');
        $account = $this->id();
        DB::table('user_masters')->insert([
            'id' => $account->value, 'email' => 'incomplete@example.test',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('provider_account_bindings')->insert([
            'user_id' => $account->value, 'provider_id' => $business->value, 'created_at' => now(),
        ]);
        $validator = new StructuralRecordValidator;
        try {
            $validator->business($business, $account);
            $this->fail('Missing credential identity was accepted.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }
        DB::table('credential_identities')->insert(['user_id' => $account->value]);
        $this->expectException(InvalidArgumentException::class);
        $validator->business($business, $account);
    }

    public function test_protected_root_fixture_requires_exact_owner_account_and_credential_identity(): void
    {
        $target = $this->id();
        $portal = $this->id();
        $owner = $this->id();
        $set = $this->id();
        $account = $this->id();
        DB::table('installation_controls')->insert([
            'target_id' => $target->value, 'state' => 'uninitialized', 'generation' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('owner_masters')->insert([
            'id' => $owner->value, 'owner_type' => 'individual', 'official_name' => 'Fixture owner',
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ownership_sets')->insert([
            'id' => $set->value, 'business_type' => 'main', 'business_id' => $portal->value,
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ownership_links')->insert([
            'id' => $this->id()->value, 'set_id' => $set->value,
            'owner_id' => $owner->value, 'created_at' => now(),
        ]);
        DB::table('main_portal_identity')->insert([
            'slot' => 1, 'id' => $portal->value, 'target_id' => $target->value,
            'ownership_set_id' => $set->value, 'legal_name' => 'Fixture legal',
            'legal_form' => 'Company', 'created_at' => now(),
        ]);
        DB::table('main_portal_professional_identity')->insert([
            'id' => $this->id()->value, 'portal_id' => $portal->value,
            'trading_name' => 'Fixture trading', 'association_reference' => 'fixture', 'created_at' => now(),
        ]);
        DB::table('user_masters')->insert([
            'id' => $account->value, 'email' => 'root-fixture@example.test',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('main_account_bindings')->insert([
            'user_id' => $account->value, 'portal_id' => $portal->value, 'created_at' => now(),
        ]);
        DB::table('protected_root_identity')->insert([
            'slot' => 1, 'portal_id' => $portal->value, 'account_id' => $account->value,
            'role_id' => $this->id()->value, 'assignment_id' => $this->id()->value, 'created_at' => now(),
        ]);
        $validator = new StructuralRecordValidator;
        try {
            $validator->portal($portal, $account);
            $this->fail('Missing credential identity accepted.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }
        DB::table('credential_identities')->insert(['user_id' => $account->value]);
        $validator->portal($portal, $account);
        $this->expectException(InvalidArgumentException::class);
        $validator->portal($portal, $this->id());
    }
}

/** Synthetic contract participant; it is not a production authority, subscription or role adapter. */
final class FixtureCreationPrerequisites implements CreationPrerequisites
{
    /** @var list<string> */
    public array $steps = [];

    public bool $authorized = true;

    public function __construct(private readonly bool $failCommercial) {}

    public function assertCurrentCreator(TrustedContext $actor, CreationPlan $plan): void
    {
        $this->steps[] = 'current';
        if (! $this->authorized) {
            throw new InvalidArgumentException('Creator authority revoked.');
        }
    }

    public function assertCommercialBeforeAccount(CreationPlan $plan, CanonicalIdentifier $business, string $attempt): ?CreationCapacity
    {
        $this->steps[] = 'commercial';
        if ($this->failCommercial) {
            throw new InvalidArgumentException('Missing actual eligible Subscription.');
        }

        return null;
    }

    public function assertCompleteAuthorityAndCapacity(CreationPlan $plan, CanonicalIdentifier $business, CanonicalIdentifier $account, string $attempt): void
    {
        $this->steps[] = 'authority';
    }
}
