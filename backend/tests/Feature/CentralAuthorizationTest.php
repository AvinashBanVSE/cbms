<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\AuthorizationCatalogue;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Authorization\EntityRoles;
use App\Application\Authorization\EvaluatedRoleChangeAuthority;
use App\Application\Authorization\FoundationAuthorization;
use App\Application\Authorization\RoleChangeAuthority;
use App\Application\Authorization\RoleOwner;
use App\Application\Authorization\RoleTemplates;
use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\OperationRegistry;
use App\Application\Execution\RegisteredOperation;
use App\Application\Execution\TrustedContext;
use App\Application\Provisioning\CreationPlan;
use App\Application\Security\DeliveredOtp;
use App\Application\Security\RestrictedProofs;
use App\Application\Security\SecretVerifier;
use App\Application\Security\SessionBinding;
use App\Application\Security\SessionBindingProvider;
use App\Application\Security\SessionLedger;
use App\Application\Security\TotpAuthenticator;
use App\Domain\BusinessIdentity\BusinessKind;
use App\Shared\Configuration\TypedConfiguration;
use App\Shared\Identity\CanonicalIdentifier;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class CentralAuthorizationTest extends TestCase implements RoleChangeAuthority, SessionBindingProvider
{
    use DatabaseTransactions;

    private const SECRET = 'fixture-session-secret';

    private CentralAuthorization $evaluator;

    private AuthorizationCatalogue $catalogue;

    private OperationRegistry $registry;

    private AuthorityScope $scope;

    private SecretVerifier $verifier;

    private bool $currentHost = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = new OperationRegistry(new TypedConfiguration);
        $this->catalogue = new AuthorizationCatalogue;
        $this->catalogue->synchronizeFoundation($this->registry);
        $this->scope = new AuthorityScope;
        $this->verifier = new SecretVerifier;
        $proofs = new RestrictedProofs($this->verifier, new DeliveredOtp($this->verifier));
        $ledger = new SessionLedger($this->verifier, new TotpAuthenticator($proofs, $this->verifier), $this);
        $this->evaluator = new CentralAuthorization($this->registry, $this->catalogue, $this->scope, $ledger);
    }

    public function current(CanonicalIdentifier $account, string $kind, string $business): ?SessionBinding
    {
        return $this->currentHost
            ? new SessionBinding('web', null, null, CanonicalIngress::fromVerifiedMapping('fixture.example.test', 'fixture.example.test', 'platform', 1))
            : null;
    }

    public function assertCurrent(string $operation, RoleOwner $owner, CanonicalIdentifier $record, array $before, array $after, array $affectedAccounts): void {}

    public function test_scope_grants_context_and_current_session_are_independent(): void
    {
        $org = $this->business('organization');
        $foreign = $this->business('organization');
        $child = $this->business('shop', $org);
        [$actor, $session] = $this->account($org);
        $op = 'accounts.create';
        $authorize = fn (RoleOwner $target) => $this->evaluator->business($actor, $session, self::SECRET, $op, $target->id);

        $this->deny(fn () => $authorize($org));
        $this->scopeRow($actor, $org, 'Self');
        $this->deny(fn () => $authorize($org));
        $grant = $this->grant($actor, $op);
        self::assertNull($authorize($org));
        $this->scopeRow($actor, $foreign, 'Selected');
        $this->deny(fn () => $authorize($foreign));
        $this->scopeRow($actor, $child, 'Snapshot');
        $this->deny(fn () => $authorize($child));
        $this->associate($actor, $child);
        self::assertNull($authorize($child));
        $freshChild = $this->business('distributor', $org);
        $this->associate($actor, $freshChild);
        $this->deny(fn () => $authorize($freshChild));

        $unit = TrustedContext::fromVerifiedFacts($actor->account, $actor->account, 'unit', $child->id, 'operate');
        $this->scopeRow($unit, $child, 'Self');
        $this->deny(fn () => $this->evaluator->business($unit, $session, self::SECRET, $op, $child->id));
        $this->grant($unit, $op);
        self::assertNull($this->evaluator->business($unit, $session, self::SECRET, $op, $child->id));
        $this->deny(fn () => $this->evaluator->business($unit, $session, self::SECRET, $op, $org->id));
        $this->deny(fn () => $this->evaluator->business($actor, $session, 'wrong secret', $op, $org->id));
        $this->deny(fn () => $this->evaluator->business($actor, $session, self::SECRET, 'sessions.logout_current', $org->id));
        $this->deny(fn () => $this->evaluator->business($actor, $session, self::SECRET, 'unknown.operation', $org->id));
        $forged = TrustedContext::fromVerifiedFacts($foreign->id, $actor->account, 'organization', $org->id, 'operate');
        $this->deny(fn () => $this->evaluator->business($forged, $session, self::SECRET, $op, $org->id));

        $permissions = DB::table('authorization_permissions')->where('operation_key', $op);
        $permissions->update(['assignable' => false]);
        self::assertNull($authorize($org));
        $permissions->update(['active' => false]);
        $this->deny(fn () => $authorize($org));
        $permissions->update(['active' => true]);
        DB::table('authorization_direct_grants')->where('id', $grant)->update(['ended_at' => now()->addSecond()]);
        $this->deny(fn () => $authorize($org));

        $this->grant($actor, $op);
        $this->currentHost = false;
        $this->deny(fn () => $authorize($org));
        $this->currentHost = true;
        $this->travel(31)->minutes();
        $this->deny(fn () => $authorize($org));
    }

    public function test_role_versions_ceiling_and_explicit_initial_future_children(): void
    {
        $main = $this->portal();
        $org = $this->business('organization');
        [$actor, $session] = $this->account($org);
        $this->scopeRow($actor, $org, 'Self');
        $templates = new RoleTemplates($this->catalogue, $this);
        $roles = new EntityRoles($this->catalogue, $templates, $this);
        $template = $templates->publishInitialProfile($main, 'organization');
        $permissions = $this->catalogue->permissionIds(FoundationAuthorization::profile('organization')['permissions']);
        $role = $roles->create($org, 'Local Administrator', '', [], $template);
        $assignment = $roles->assign($org, $role, 1, $actor->account);
        $this->scopeRow($actor, $org, 'Dynamic', $assignment);
        $child = $this->business('distributor', $org);
        $check = fn () => $this->evaluator->business($actor, $session, self::SECRET, 'roles.create', $child->id);
        $this->deny($check);
        $this->associate($actor, $child);
        self::assertNull($check());
        $this->deny(fn () => $this->evaluator->grantCeiling($actor, $session, self::SECRET, $org->id, $permissions));
        $id = $this->grant($actor, 'roles.create', 'manage');
        $managed = $this->catalogue->permissionIds(['roles.create']);
        $this->evaluator->grantCeiling($actor, $session, self::SECRET, $org->id, $managed);
        DB::table('authorization_direct_grants')->where('id', $id)->update(['ended_at' => now()->addSecond()]);
        $this->deny(fn () => $this->evaluator->grantCeiling($actor, $session, self::SECRET, $org->id, $managed));

        $version = $roles->revise($org, $role, 1, 'Local Administrator', '', []);
        $this->deny($check);
        $this->grant($actor, 'roles.create');
        self::assertNull($check());
        $roles->revoke($org, $role, $version, $assignment);
        self::assertNull($check());
        $this->scopeRow($actor, $child, 'Selected', excluded: true);
        $this->deny($check);
    }

    public function test_role_writer_revalidates_operation_and_independent_management_ceiling(): void
    {
        $org = $this->business('organization');
        [$actor, $session] = $this->account($org);
        $authority = new EvaluatedRoleChangeAuthority($this->evaluator, $actor, $session, self::SECRET, $this);
        $roles = new EntityRoles($this->catalogue, new RoleTemplates($this->catalogue, $authority), $authority);
        $selected = $this->catalogue->permissionIds(['accounts.create']);
        $create = fn () => $roles->create($org, 'Bounded role', '', $selected);
        $this->scopeRow($actor, $org, 'Self');
        $this->deny($create);
        $this->grant($actor, 'roles.create');
        $this->grant($actor, 'accounts.create');
        $this->deny($create);
        $this->grant($actor, 'accounts.create', 'manage');
        $created = $create();
        self::assertSame('Bounded role', DB::table('authorization_roles')->where('id', $created->value)->value('name'));
    }

    public function test_session_selection_validates_exact_record_and_complete_affected_scope(): void
    {
        $org = $this->business('organization');
        [$actor, $session] = $this->account($org);
        [$subject, $record] = $this->account($org);
        [$other, $wrong] = $this->account($this->business('organization'));
        $unit = $this->business('shop', $org);
        $this->associate($subject, $unit);
        $this->scopeRow($actor, $org, 'Self');
        $this->grant($actor, 'sessions.revoke_other');
        $this->grant($actor, 'accounts.lifecycle');
        $lifecycle = fn () => $this->evaluator->accountLifecycle($actor, $session, self::SECRET, $subject->account);
        $this->deny($lifecycle);
        $this->deny(fn () => $this->evaluator->business($actor, $session, self::SECRET, 'accounts.lifecycle', $org->id));
        $check = fn (array $ids) => $this->evaluator->sessionRecords($actor, $session, self::SECRET, 'sessions.revoke_other', $subject->account, $ids);
        $this->deny(fn () => $check([$record]));
        $this->scopeRow($actor, $unit, 'Selected');
        $this->associate($actor, $unit);
        self::assertNull($check([$record]));
        self::assertNull($lifecycle());
        $this->deny(fn () => $check([$wrong]));
        $this->deny(fn () => $check([$record, $wrong]));
        $this->deny(fn () => $check([$record, $record]));
        $this->deny(fn () => $this->evaluator->sessionRecords($actor, $session, self::SECRET, 'sessions.revoke_other', $other->account, [$wrong]));
        $this->deny(fn () => $this->evaluator->business($actor, $session, self::SECRET, 'sessions.revoke_other', $org->id));
        $this->deny(fn () => $this->evaluator->sessionRecords($actor, $session, self::SECRET, 'security_history.export_other', $subject->account, [$record]));

        $unitActor = TrustedContext::fromVerifiedFacts($actor->account, $actor->account, 'unit', $unit->id, 'operate');
        $this->scopeRow($unitActor, $unit, 'Self');
        $this->grant($unitActor, 'sessions.revoke_other');
        $this->deny(fn () => $this->evaluator->sessionRecords($unitActor, $session, self::SECRET, 'sessions.revoke_other', $subject->account, [$record]));
        self::assertSame('Active', DB::table('normal_sessions')->where('id', $record->value)->value('state'));
    }

    public function test_provider_relationship_fences_customer_internal_authority(): void
    {
        $provider = $this->business('provider');
        $customer = $this->business('organization', provider: $provider);
        $peer = $this->business('provider');
        [$actor, $session] = $this->account($provider);
        self::assertTrue($this->scope->available($provider, $customer));
        self::assertFalse($this->scope->available($peer, $customer));
        $this->scopeRow($actor, $provider, 'Self');
        $this->scopeRow($actor, $customer, 'Selected');
        $this->grant($actor, 'accounts.create');
        self::assertNull($this->evaluator->business($actor, $session, self::SECRET, 'accounts.create', $provider->id));
        $this->deny(fn () => $this->evaluator->business($actor, $session, self::SECRET, 'accounts.create', $customer->id));

        $draft = $this->business('organization', provider: $provider, active: false);
        $new = $this->pendingAccount($draft);
        $this->grant($actor, 'organizations.provision');
        $creator = TrustedContext::fromVerifiedFacts($actor->account, $actor->account, 'provider', $provider->id, 'provisioning');
        $plan = new CreationPlan($draft->id, BusinessKind::Organization, null, null);
        self::assertNull($this->evaluator->provisioning($creator, $session, self::SECRET, $plan, $new));
        $this->deny(fn () => $this->evaluator->provisioning($actor, $session, self::SECRET, $plan, $new));
        $this->deny(fn () => $this->evaluator->provisioning($creator, $session, self::SECRET, $plan, $actor->account));
        $this->deny(fn () => $this->evaluator->business($actor, $session, self::SECRET, 'organizations.provision', $provider->id));
    }

    public function test_protected_authority_uses_exact_installed_identity_and_global_freeze(): void
    {
        $main = $this->portal();
        [$root, $session] = $this->account($main, mfa: true);
        [$ordinary, $ordinarySession] = $this->account($main);
        $org = $this->business('organization');
        $rootRole = $this->installRoot($main, $root);
        $this->scopeRow($ordinary, $main, 'Self');
        $templates = new RoleTemplates($this->catalogue, $this);
        $roles = new EntityRoles($this->catalogue, $templates, $this);
        $label = $roles->create($main, 'Super Administrator', '', []);
        $roles->assign($main, $label, 1, $ordinary->account);
        $authorize = fn () => $this->evaluator->business($root, $session, self::SECRET, 'organization_identity.update', $org->id);
        self::assertEquals($rootRole, $authorize()?->role);
        $this->deny(fn () => $this->evaluator->business($ordinary, $ordinarySession, self::SECRET, 'organization_identity.update', $org->id));
        $this->deny(fn () => $this->evaluator->business($root, $session, self::SECRET, 'organization_identity.update', CanonicalIdentifier::generate()));
        DB::table('authorization_permissions')->where('operation_key', 'organization_identity.update')->update(['active' => false]);
        $this->deny($authorize);
        self::assertEquals($rootRole, $this->evaluator->business($root, $session, self::SECRET, 'permission_catalogue.unfreeze', $main->id)?->role);
        $this->registry->register(new RegisteredOperation('future.apply', 'Authorization', 'fixture', ['organization']));
        $this->deny(fn () => $this->evaluator->business($root, $session, self::SECRET, 'future.apply', $org->id));
    }

    public function test_authority_reads_are_serialized_against_a_competing_postgresql_writer(): void
    {
        config(['database.connections.gf03c_second' => config('database.connections.pgsql')]);
        $second = DB::connection('gf03c_second');
        $second->beginTransaction();
        try {
            self::assertNotSame(DB::scalar('SELECT pg_backend_pid()'), $second->scalar('SELECT pg_backend_pid()'));
            $second->statement('LOCK TABLE authorization_scope_mappings IN EXCLUSIVE MODE');
            $org = $this->business('organization');
            [$actor, $session] = $this->account($org);
            try {
                DB::transaction(function () use ($actor, $session, $org): void {
                    DB::statement("SET LOCAL lock_timeout TO '100ms'");
                    $this->evaluator->business($actor, $session, self::SECRET, 'accounts.create', $org->id);
                });
                self::fail('The decision bypassed a competing scope writer.');
            } catch (QueryException $error) {
                self::assertSame('55P03', $error->getCode());
            }
        } finally {
            $second->rollBack();
            DB::purge('gf03c_second');
        }
        $this->scopeRow($actor, $org, 'Self');
        $this->grant($actor, 'accounts.create');
        self::assertNull($this->evaluator->business($actor, $session, self::SECRET, 'accounts.create', $org->id));
        $tables = ['authorization_scope_mappings', 'authorization_direct_grants'];
        self::assertSame(2, DB::table('pg_class')->whereIn('relname', $tables)->where('relrowsecurity', true)->count());
        self::assertSame(0, DB::table('pg_policies')->whereIn('tablename', $tables)->count());
    }

    private function pendingAccount(RoleOwner $draft): CanonicalIdentifier
    {
        $account = CanonicalIdentifier::generate();
        DB::table('user_masters')->insert(['id' => $account->value, 'email' => $account->value.'@example.test']);
        DB::table('customer_account_bindings')->insert(['user_id' => $account->value, 'organization_id' => $draft->id->value, 'created_at' => now()]);
        DB::table('credential_identities')->insert(['user_id' => $account->value]);
        DB::table('administrative_designations')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'context_kind' => 'customer', 'business_id' => $draft->id->value,
            'account_id' => $account->value, 'created_at' => now(),
        ]);

        return $account;
    }

    private function business(string $kind, ?RoleOwner $parent = null, ?RoleOwner $provider = null, bool $active = true): RoleOwner
    {
        $owner = new RoleOwner($kind, CanonicalIdentifier::generate());
        $professional = CanonicalIdentifier::generate()->value;
        $legal = CanonicalIdentifier::generate()->value;
        DB::table('business_legal_identities')->insert(['id' => $legal, 'legal_name' => 'Fixture', 'legal_form' => 'Company']);
        DB::table('business_professional_identities')->insert(['id' => $professional, 'legal_identity_id' => $legal, 'trading_name' => 'Fixture']);
        DB::table('business_entities')->insert([
            'id' => $owner->id->value, 'kind' => $kind, 'parent_organization_id' => $parent?->id->value,
            'professional_identity_id' => $professional, 'state' => 'Draft', 'version' => 1,
        ]);
        if ($kind === 'organization') {
            DB::table('tenant_contexts')->insert(['id' => CanonicalIdentifier::generate()->value, 'organization_id' => $owner->id->value, 'created_at' => now()]);
            DB::table('service_provider_relationships')->insert([
                'organization_id' => $owner->id->value, 'provider_kind' => $provider === null ? 'main' : 'sub',
                'sub_portal_id' => $provider?->id->value, 'version' => 1, 'effective_at' => now(),
            ]);
        }
        if ($active) {
            DB::table('business_entities')->where('id', $owner->id->value)->update([
                'state' => 'Active', 'version' => 2, 'lifecycle_operation_id' => CanonicalIdentifier::generate()->value,
                'lifecycle_actor' => 'Fixture', 'lifecycle_reason' => 'Fixture activation', 'lifecycle_effective_at' => now(),
            ]);
        }

        return $owner;
    }

    /** @return array{TrustedContext, CanonicalIdentifier} */
    private function account(RoleOwner $owner, bool $mfa = false): array
    {
        $account = CanonicalIdentifier::generate();
        $identity = CanonicalIdentifier::generate()->value;
        $session = CanonicalIdentifier::generate();
        $op = CanonicalIdentifier::generate()->value;
        $now = now();
        $kind = $owner->type === 'organization' ? 'customer' : $owner->type;
        [$table, $column] = match ($kind) {
            'main' => ['main_account_bindings', 'portal_id'],
            'provider' => ['provider_account_bindings', 'provider_id'],
            default => ['customer_account_bindings', 'organization_id'],
        };
        DB::table('user_masters')->insert(['id' => $account->value, 'email' => $account->value.'@example.test']);
        DB::table($table)->insert(['user_id' => $account->value, $column => $owner->id->value, 'created_at' => $now]);
        DB::table('credential_identities')->insert(['user_id' => $account->value]);
        DB::table('user_account_history')->insert([
            'operation_id' => $op, 'user_id' => $account->value, 'prior_state' => 'Pending Verification', 'next_state' => 'Active',
            'version' => 2, 'actor_reference' => 'Fixture', 'reason' => 'Fixture activation', 'effective_at' => $now, 'recorded_at' => $now,
        ]);
        DB::table('user_masters')->where('id', $account->value)->update([
            'state' => 'Active', 'version' => 2, 'email_verified' => true, 'lifecycle_operation_id' => $op,
            'lifecycle_actor' => 'Fixture', 'lifecycle_reason' => 'Fixture activation', 'lifecycle_at' => $now,
        ]);
        DB::table('account_session_identities')->insert([
            'id' => $identity, 'user_id' => $account->value, 'context_kind' => $kind, 'business_id' => $owner->id->value, 'created_at' => $now,
        ]);
        DB::table('normal_sessions')->insert([
            'id' => $session->value, 'identity_id' => $identity, 'client' => 'web', 'host_key' => 'fixture.example.test', 'host_generation' => 1,
            'secret_verifier' => $this->verifier->digest($session->value, self::SECRET), 'state' => 'Active', 'mfa_proved' => $mfa,
            'credential_generation' => 1, 'authenticated_at' => $now, 'last_activity_at' => $now,
            'idle_deadline' => $now->copy()->addMinutes(30), 'absolute_deadline' => $now->copy()->addHours(12),
        ]);

        return [TrustedContext::fromVerifiedFacts($account, $account, $owner->type, $owner->id, 'operate'), $session];
    }

    private function portal(): RoleOwner
    {
        $portal = new RoleOwner('main', CanonicalIdentifier::generate());
        $target = CanonicalIdentifier::generate()->value;
        $owner = CanonicalIdentifier::generate()->value;
        $set = CanonicalIdentifier::generate()->value;
        DB::table('installation_controls')->insert(['target_id' => $target, 'state' => 'uninitialized', 'generation' => 1]);
        DB::table('owner_masters')->insert(['id' => $owner, 'owner_type' => 'individual', 'official_name' => 'Fixture', 'version' => 1]);
        DB::table('ownership_sets')->insert([
            'id' => $set, 'business_type' => 'main', 'business_id' => $portal->id->value, 'version' => 1,
        ]);
        DB::table('ownership_links')->insert(['id' => CanonicalIdentifier::generate()->value, 'set_id' => $set, 'owner_id' => $owner, 'created_at' => now()]);
        DB::table('main_portal_identity')->insert([
            'slot' => 1, 'id' => $portal->id->value, 'target_id' => $target, 'ownership_set_id' => $set,
            'legal_name' => 'Fixture', 'legal_form' => 'Company', 'created_at' => now(),
        ]);
        DB::table('main_portal_professional_identity')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'portal_id' => $portal->id->value,
            'trading_name' => 'Fixture', 'association_reference' => 'Fixture', 'created_at' => now(),
        ]);

        return $portal;
    }

    private function installRoot(RoleOwner $portal, TrustedContext $root): CanonicalIdentifier
    {
        $target = DB::table('main_portal_identity')->where('id', $portal->id->value)->value('target_id');
        $role = CanonicalIdentifier::generate();
        DB::table('protected_root_identity')->insert([
            'slot' => 1, 'portal_id' => $portal->id->value, 'account_id' => $root->account->value,
            'role_id' => $role->value, 'assignment_id' => CanonicalIdentifier::generate()->value, 'created_at' => now(),
        ]);
        DB::table('installation_controls')->where('target_id', $target)->update(['state' => 'preparing', 'generation' => 2]);
        $now = now();
        DB::table('deployment_secrets')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'target_id' => $target, 'generation' => 2,
            'operator_reference' => 'Fixture', 'verifier_reference' => 'Fixture', 'state' => 'issued',
            'issued_at' => $now, 'expires_at' => $now->copy()->addMinutes(15),
        ]);
        DB::table('deployment_secrets')->where('target_id', $target)->update(['state' => 'consumed', 'consumed_at' => now()]);
        DB::table('installation_controls')->where('target_id', $target)->update(['state' => 'installed', 'installed_at' => now()]);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        DB::statement('SET CONSTRAINTS ALL DEFERRED');

        return $role;
    }

    private function scopeRow(TrustedContext $actor, RoleOwner $target, string $selector, ?CanonicalIdentifier $assignment = null, bool $excluded = false): void
    {
        DB::table('authorization_scope_mappings')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'account_id' => $actor->account->value,
            'context_id' => $actor->context->value, 'target_id' => $target->id->value, 'selector' => $selector,
            'initial_assignment_id' => $assignment?->value, 'excluded' => $excluded, 'created_at' => now(),
        ]);
    }

    private function grant(TrustedContext $actor, string $key, string $capability = 'use'): string
    {
        [$permission] = $this->catalogue->permissionIds([$key]);
        $id = CanonicalIdentifier::generate()->value;
        DB::table('authorization_direct_grants')->insert([
            'id' => $id, 'account_id' => $actor->account->value, 'context_id' => $actor->context->value,
            'permission_id' => $permission, 'capability' => $capability, 'created_at' => now(),
        ]);

        return $id;
    }

    private function associate(TrustedContext $actor, RoleOwner $unit): void
    {
        DB::table('user_business_associations')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'user_id' => $actor->account->value,
            'unit_id' => $unit->id->value, 'created_at' => now(),
        ]);
    }

    private function deny(Closure $attempt): void
    {
        try {
            $attempt();
            self::fail('An unauthorized operation was admitted.');
        } catch (InvalidArgumentException $exception) {
            self::assertNotSame('', $exception->getMessage());
        }
    }
}
