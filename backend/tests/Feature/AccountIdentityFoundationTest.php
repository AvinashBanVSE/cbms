<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\AccountIdentity\AccountContext;
use App\Domain\AccountIdentity\AccountIdentity;
use App\Domain\AccountIdentity\AccountState;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class AccountIdentityFoundationTest extends TestCase
{
    use DatabaseTransactions;

    private function id(): string
    {
        return CanonicalIdentifier::generate()->value;
    }

    private function entity(string $kind, ?string $parent = null): string
    {
        $professional = $this->id();
        DB::table('business_professional_identities')->insert([
            'id' => $professional, 'trading_name' => 'Isolated fixture', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $id = $this->id();
        DB::table('business_entities')->insert([
            'id' => $id, 'kind' => $kind, 'parent_organization_id' => $parent,
            'professional_identity_id' => $professional, 'state' => 'Draft', 'version' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($kind === 'organization') {
            DB::table('tenant_contexts')->insert(['id' => $this->id(), 'organization_id' => $id, 'created_at' => now()]);
            DB::table('service_provider_relationships')->insert([
                'organization_id' => $id, 'provider_kind' => 'main', 'version' => 1, 'effective_at' => now(),
            ]);
        }

        return $id;
    }

    private function user(string $email): string
    {
        $id = $this->id();
        DB::table('user_masters')->insert(['id' => $id, 'email' => $email, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function bind(string $user, string $business, string $kind = 'customer'): void
    {
        $table = $kind === 'provider' ? 'provider_account_bindings' : 'customer_account_bindings';
        $column = $kind === 'provider' ? 'provider_id' : 'organization_id';
        DB::table($table)->insert(['user_id' => $user, $column => $business, 'created_at' => now()]);
    }

    public function test_user_codes_are_system_allocated_unique_immutable_and_not_reused(): void
    {
        $organization = $this->entity('organization');
        $a = $this->user('one@example.test');
        $b = $this->user('two@example.test');
        $this->bind($a, $organization);
        $this->bind($b, $organization);
        $first = DB::table('user_masters')->where('id', $a)->value('user_code');
        $second = DB::table('user_masters')->where('id', $b)->value('user_code');
        $this->assertMatchesRegularExpression('/^[A-Z]{2}[0-9]{4}$/', $first);
        $this->assertNotSame($first, $second);
        $this->expectException(QueryException::class);
        DB::table('user_masters')->where('id', $a)->update(['user_code' => $second]);
    }

    public function test_unbound_and_contradictory_contexts_fail_at_commit(): void
    {
        try {
            DB::transaction(function (): void {
                $this->user('unbound@example.test');
                DB::statement('SET CONSTRAINTS account_binding_required IMMEDIATE');
            });
            $this->fail('Unbound identity committed.');
        } catch (QueryException) {
            $this->assertSame(0, DB::table('user_masters')->where('email', 'unbound@example.test')->count());
        }
        $provider = $this->entity('provider');
        $organization = $this->entity('organization');
        $user = $this->user('bound@example.test');
        $this->bind($user, $organization);
        $this->expectException(QueryException::class);
        $this->bind($user, $provider, 'provider');
    }

    public function test_contact_normalization_reserved_names_and_wrong_entity_kind_are_rejected(): void
    {
        $organization = $this->entity('organization');
        $first = $this->user('first@example.test');
        $this->bind($first, $organization);
        DB::table('reserved_usernames')->insert(['name' => 'admin']);
        foreach ([
            fn () => $this->user('FIRST@example.test'),
            fn () => $this->user('malformed-address'),
            fn () => DB::table('user_masters')->where('id', $first)->update(['username' => 'ADMIN']),
            fn () => $this->bind($this->user('other@example.test'), $organization, 'provider'),
        ] as $invalid) {
            try {
                DB::transaction($invalid);
                $this->fail('Invalid identity was admitted.');
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_unit_association_requires_same_parent_customer_and_reuse_does_not_create_account(): void
    {
        $parent = $this->entity('organization');
        $foreign = $this->entity('organization');
        $unit = $this->entity('shop', $parent);
        $holder = $this->user('holder@example.test');
        $this->bind($holder, $parent);
        DB::table('user_business_associations')->insert([
            'id' => $this->id(), 'user_id' => $holder, 'unit_id' => $unit, 'created_at' => now(),
        ]);
        $this->assertSame(1, DB::table('user_masters')->where('id', $holder)->count());
        $outsider = $this->user('outsider@example.test');
        $this->bind($outsider, $foreign);
        $this->expectException(QueryException::class);
        DB::table('user_business_associations')->insert([
            'id' => $this->id(), 'user_id' => $outsider, 'unit_id' => $unit, 'created_at' => now(),
        ]);
    }

    public function test_designation_session_and_credential_records_preserve_exact_context(): void
    {
        $provider = $this->entity('provider');
        $organization = $this->entity('organization');
        $user = $this->user('provider@example.test');
        $this->bind($user, $provider, 'provider');
        DB::table('administrative_designations')->insert([
            'id' => $this->id(), 'context_kind' => 'provider', 'business_id' => $provider,
            'account_id' => $user, 'created_at' => now(),
        ]);
        DB::table('credential_identities')->insert(['user_id' => $user]);
        DB::table('account_session_identities')->insert([
            'id' => $this->id(), 'user_id' => $user, 'context_kind' => 'provider',
            'business_id' => $provider, 'created_at' => now(),
        ]);
        $this->assertSame(1, DB::table('credential_identities')->where('user_id', $user)->count());
        foreach (['administrative_designations', 'account_session_identities'] as $table) {
            try {
                DB::transaction(function () use ($table, $user, $organization): void {
                    $record = [
                        'id' => $this->id(), 'context_kind' => 'customer',
                        'business_id' => $organization, 'created_at' => now(),
                    ];
                    $record[$table === 'administrative_designations' ? 'account_id' : 'user_id'] = $user;
                    DB::table($table)->insert($record);
                });
                $this->fail('Foreign context accepted.');
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_account_state_matrix_and_identity_shape_are_typed(): void
    {
        $states = AccountState::cases();
        $this->assertSame(15, array_sum(array_map(
            static fn (AccountState $state): int => count(array_filter($states,
                static fn (AccountState $next): bool => $state->mayTransitionTo($next))), $states
        )));
        $this->assertFalse(AccountState::Terminated->mayTransitionTo(AccountState::Active));
        $this->assertSame(AccountContext::Customer, (new AccountIdentity(
            CanonicalIdentifier::generate(), AccountContext::Customer, CanonicalIdentifier::generate(),
            'AA0000', AccountState::PendingVerification
        ))->context);
        $this->expectException(InvalidArgumentException::class);
        new AccountIdentity(CanonicalIdentifier::generate(), AccountContext::Main,
            CanonicalIdentifier::generate(), 'invalid', AccountState::Active);
    }

    public function test_lifecycle_requires_evidence_version_and_terminal_preservation(): void
    {
        $organization = $this->entity('organization');
        $user = $this->user('lifecycle@example.test');
        $this->bind($user, $organization);
        try {
            DB::transaction(fn () => DB::table('user_masters')->where('id', $user)->update(['state' => 'Active']));
            $this->fail('Unverified lifecycle transition was accepted.');
        } catch (QueryException) {
            $this->assertSame('Pending Verification', DB::table('user_masters')->where('id', $user)->value('state'));
        }
        try {
            DB::transaction(function () use ($user): void {
                DB::table('user_masters')->where('id', $user)->update([
                    'state' => 'Terminated', 'version' => 2, 'lifecycle_operation_id' => $this->id(),
                    'lifecycle_actor' => 'isolated-test-actor', 'lifecycle_reason' => 'Missing history',
                    'lifecycle_at' => now(),
                ]);
                DB::statement('SET CONSTRAINTS account_history_required IMMEDIATE');
            });
            $this->fail('Transition without independent history committed.');
        } catch (QueryException) {
            $this->assertSame('Pending Verification', DB::table('user_masters')->where('id', $user)->value('state'));
        }
        $operation = $this->id();
        $effective = now();
        DB::table('user_account_history')->insert([
            'operation_id' => $operation, 'user_id' => $user, 'prior_state' => 'Pending Verification',
            'next_state' => 'Terminated', 'version' => 2, 'actor_reference' => 'isolated-test-actor',
            'reason' => 'Test terminal state', 'effective_at' => $effective, 'recorded_at' => now(),
        ]);
        DB::table('user_masters')->where('id', $user)->update([
            'state' => 'Terminated', 'version' => 2, 'lifecycle_operation_id' => $operation,
            'lifecycle_actor' => 'isolated-test-actor', 'lifecycle_reason' => 'Test terminal state',
            'lifecycle_at' => $effective,
        ]);
        DB::statement('SET CONSTRAINTS account_history_required IMMEDIATE');
        $this->assertSame(1, DB::table('user_account_history')->where('user_id', $user)->count());
        $this->expectException(QueryException::class);
        DB::table('user_masters')->where('id', $user)->update([
            'state' => 'Active', 'version' => 3, 'lifecycle_operation_id' => $this->id(),
            'lifecycle_actor' => 'isolated-test-actor', 'lifecycle_reason' => 'Forbidden revival',
            'lifecycle_at' => now(),
        ]);
    }

    public function test_required_designation_blocks_termination_before_replacement(): void
    {
        $provider = $this->entity('provider');
        $first = $this->user('designated@example.test');
        $this->bind($first, $provider, 'provider');
        DB::table('administrative_designations')->insert([
            'id' => $this->id(), 'context_kind' => 'provider', 'business_id' => $provider,
            'account_id' => $first, 'created_at' => now(),
        ]);
        $this->expectException(QueryException::class);
        DB::table('user_masters')->where('id', $first)->update([
            'state' => 'Terminated', 'version' => 2, 'lifecycle_operation_id' => $this->id(),
            'lifecycle_actor' => 'isolated-test-actor', 'lifecycle_reason' => 'Attempted termination',
            'lifecycle_at' => now(),
        ]);
    }

    public function test_code_cannot_be_nulled_and_column_is_nonnullable(): void
    {
        $organization = $this->entity('organization');
        $user = $this->user('code-null@example.test');
        $this->bind($user, $organization);
        $column = DB::selectOne("SELECT is_nullable FROM information_schema.columns WHERE table_name = 'user_masters' AND column_name = 'user_code'");
        $this->assertSame('NO', $column->is_nullable);
        $this->expectException(QueryException::class);
        DB::table('user_masters')->where('id', $user)->update(['user_code' => null]);
    }

    public function test_verified_email_is_required_even_when_username_is_enabled(): void
    {
        $organization = $this->entity('organization');
        $user = $this->user('verified@example.test');
        $this->bind($user, $organization);
        DB::table('user_masters')->where('id', $user)->update([
            'email_verified' => true, 'email_login_enabled' => false,
            'username' => 'verified_user', 'username_login_enabled' => true,
        ]);
        $operation = $this->id();
        $effective = now();
        DB::table('user_account_history')->insert([
            'operation_id' => $operation, 'user_id' => $user, 'prior_state' => 'Pending Verification',
            'next_state' => 'Active', 'version' => 2, 'actor_reference' => 'isolated-test-actor',
            'reason' => 'Verified fixture', 'effective_at' => $effective, 'recorded_at' => now(),
        ]);
        DB::table('user_masters')->where('id', $user)->update([
            'state' => 'Active', 'version' => 2, 'lifecycle_operation_id' => $operation,
            'lifecycle_actor' => 'isolated-test-actor', 'lifecycle_reason' => 'Verified fixture',
            'lifecycle_at' => $effective,
        ]);
        DB::statement('SET CONSTRAINTS account_history_required IMMEDIATE');
        $this->expectException(QueryException::class);
        DB::table('user_masters')->where('id', $user)->update(['email_verified' => false]);
    }

    public function test_initial_designation_rejects_terminated_exact_account(): void
    {
        $provider = $this->entity('provider');
        $user = $this->user('terminal@example.test');
        $this->bind($user, $provider, 'provider');
        $operation = $this->id();
        $effective = now();
        DB::table('user_account_history')->insert([
            'operation_id' => $operation, 'user_id' => $user, 'prior_state' => 'Pending Verification',
            'next_state' => 'Terminated', 'version' => 2, 'actor_reference' => 'isolated-test-actor',
            'reason' => 'Terminal fixture', 'effective_at' => $effective, 'recorded_at' => now(),
        ]);
        DB::table('user_masters')->where('id', $user)->update([
            'state' => 'Terminated', 'version' => 2, 'lifecycle_operation_id' => $operation,
            'lifecycle_actor' => 'isolated-test-actor', 'lifecycle_reason' => 'Terminal fixture',
            'lifecycle_at' => $effective,
        ]);
        DB::statement('SET CONSTRAINTS account_history_required IMMEDIATE');
        $this->expectException(QueryException::class);
        DB::table('administrative_designations')->insert([
            'id' => $this->id(), 'context_kind' => 'provider', 'business_id' => $provider,
            'account_id' => $user, 'created_at' => now(),
        ]);
    }

    public function test_lifecycle_evidence_cannot_change_without_state_transition(): void
    {
        $organization = $this->entity('organization');
        $user = $this->user('evidence@example.test');
        $this->bind($user, $organization);
        $operation = $this->id();
        $effective = now();
        DB::table('user_account_history')->insert([
            'operation_id' => $operation, 'user_id' => $user, 'prior_state' => 'Pending Verification',
            'next_state' => 'Terminated', 'version' => 2, 'actor_reference' => 'isolated-test-actor',
            'reason' => 'Evidence fixture', 'effective_at' => $effective, 'recorded_at' => now(),
        ]);
        DB::table('user_masters')->where('id', $user)->update([
            'state' => 'Terminated', 'version' => 2, 'lifecycle_operation_id' => $operation,
            'lifecycle_actor' => 'isolated-test-actor', 'lifecycle_reason' => 'Evidence fixture',
            'lifecycle_at' => $effective,
        ]);
        DB::statement('SET CONSTRAINTS account_history_required IMMEDIATE');
        foreach (['lifecycle_actor' => 'altered actor', 'lifecycle_reason' => 'altered reason', 'lifecycle_at' => now()->addMinute()] as $field => $value) {
            try {
                DB::transaction(fn () => DB::table('user_masters')->where('id', $user)->update([$field => $value]));
                $this->fail('Transition evidence changed without a state change.');
            } catch (QueryException) {
                $this->assertSame('Evidence fixture', DB::table('user_masters')->where('id', $user)->value('lifecycle_reason'));
            }
        }
    }

    public function test_initial_identity_cannot_fabricate_lifecycle_evidence(): void
    {
        $this->expectException(QueryException::class);
        DB::table('user_masters')->insert([
            'id' => $this->id(), 'email' => 'fabricated@example.test',
            'lifecycle_actor' => 'fabricated actor', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
