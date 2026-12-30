<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\RoleOwner;
use App\Application\Configuration\SecuritySettings;
use App\Application\Configuration\SessionSettings;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionTransaction;
use App\Shared\Configuration\TypedConfiguration;
use App\Shared\Identity\CanonicalIdentifier;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SessionSettingsTest extends TestCase
{
    use DatabaseTransactions;

    private const string KEY = 'session.web_limit';

    public function test_non_session_security_revisions_resolve_exact_scope_and_preserve_history(): void
    {
        $main = $this->portal();
        $organization = $this->business('organization')->id;
        $store = app(SecuritySettings::class);
        $this->securityAppend($store, 'password.minimum', $main, 0, 10, false);
        $this->securityAppend($store, 'password.minimum', $organization, 0, 12, true);
        $this->assertSame(12, $store->read('password.minimum', $organization)['setting']->value);
        $this->securityAppend($store, 'password.minimum', $main, 1, 15, false);
        $resolved = $store->read('password.minimum', $organization);
        $this->assertSame(15, $resolved['setting']->value);
        $this->assertSame([$main->value => 2, $organization->value => 1], $resolved['revisions']);
        $this->securityAppend($store, 'password.minimum', $organization, 1, 12, false);
        $this->assertSame(15, $store->read('password.minimum', $organization)['setting']->value);
        $this->assertSame([12, 12], DB::table('security_setting_revisions')
            ->where('scope_id', $organization->value)->orderBy('revision')
            ->get(['local_value'])->map(fn (object $row): int => json_decode($row->local_value, true, 512, JSON_THROW_ON_ERROR))->all());
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    public function test_non_session_security_rejects_unqualified_and_stale_writes(): void
    {
        $main = $this->portal();
        $organization = $this->business('organization')->id;
        $store = app(SecuritySettings::class);
        $this->rejected(fn () => $store->read('password.minimum', $main), 'Missing security governance.');
        $this->securityAppend($store, 'password.minimum', $main, 0, null, false);
        $this->rejected(fn () => $this->securityAppend($store, 'password.minimum', $main, 0, 9, false), 'Stale configuration revision.');
        $this->rejected(fn () => $this->securityAppend($store, 'password.minimum', $organization, 0, 9, false), 'Ineligible configuration override.');
        $this->rejected(fn () => $this->securityAppend($store, 'password.minimum', $organization, 0, 7, true), 'Invalid setting value.');
        $this->rejected(fn () => $store->read('session.web_limit', $main), 'Setting is outside the non-session security store.');
        $this->assertSame(1, DB::table('security_setting_revisions')->count());
    }

    public function test_non_session_policy_rejects_incompatible_password_and_identifier_settings(): void
    {
        $main = $this->portal();
        $store = app(SecuritySettings::class);
        foreach (app(TypedConfiguration::class)->definitions() as $definition) {
            if ($definition->owner === 'security' && ! str_starts_with($definition->key, 'session.')) {
                $this->securityAppend($store, $definition->key, $main, 0, null, false);
            }
        }
        $this->assertSame(8, $store->readPolicy($main)['password.minimum']);
        $this->rejected(function () use ($store, $main): void {
            DB::transaction(function () use ($store, $main): void {
                $this->securityAppend($store, 'password.minimum', $main, 1, 200, false);
                $store->readPolicy($main);
            });
        }, 'Invalid effective password policy.');
        $this->assertSame(1, $store->current('password.minimum', new RoleOwner('main', $main))->revision);
        $this->securityAppend($store, 'login.email_enabled', $main, 1, false, false);
        $this->rejected(fn () => $store->readPolicy($main), 'No enabled login identifier.');
    }

    public function test_security_settings_exposes_effective_policy_contracts_without_recomputing_rules(): void
    {
        $main = $this->portal();
        $store = app(SecuritySettings::class);
        foreach (app(TypedConfiguration::class)->definitions() as $definition) {
            if ($definition->owner === 'security' && ! str_starts_with($definition->key, 'session.')) {
                $this->securityAppend($store, $definition->key, $main, 0, null, false);
            }
        }

        $ordinary = $store->passwordPolicy($main);
        $protected = $store->passwordPolicy($main, protectedOwner: true);
        self::assertGreaterThanOrEqual(8, $ordinary->minimum);
        self::assertGreaterThanOrEqual(15, $protected->minimum);
        self::assertTrue($protected->protectedOwner);
        self::assertSame([
            'email' => true, 'mobile' => false, 'username' => false,
        ], $store->loginOptions($main));
        self::assertIsBool($store->mandatoryMfa($main));
        self::assertIsInt($store->minutes($main));
        self::assertIsInt($store->temporaryPasswordMinutes($main));
        self::assertArrayHasKey('provenance', $store->policy($main));
        self::assertSame(['attempts' => 5, 'windowSeconds' => 60], $store->limits($main));
        $store->assertAffectedPolicies(new RoleOwner('main', $main));
    }

    private function securityAppend(SecuritySettings $store, string $key, CanonicalIdentifier $scope, int $revision, bool|int|string|null $value, bool $eligible): void
    {
        $operation = new ExecutionTransaction(new EventRegistry);
        $operation->execute('security', 'fixture-security-setting', $scope->value, $this->id(), str_repeat('a', 64), 'fixture',
            fn (string $attempt): string => (string) $store->append($key, $scope, $revision, $value, $eligible, CanonicalIdentifier::fromString($attempt)));
    }

    public function test_exact_scope_history_recomputes_stricter_bounds_without_overwriting_local_values(): void
    {
        $main = $this->portal();
        $provider = $this->business('provider');
        $organization = $this->business('organization', provider: $provider);
        $unit = $this->business('shop', $organization);
        $sibling = $this->business('distributor', $organization);
        $store = app(SessionSettings::class);

        $this->append($store, $main, 0, null, false, 9);
        $this->assertSame(3, $store->read(self::KEY, $main)['setting']->value);
        $this->append($store, $main, 1, 7, false, 9);
        $this->append($store, $provider->id, 0, 1, true);
        $this->append($store, $unit->id, 0, 4, true);
        $this->assertSame(7, $store->read(self::KEY, $organization->id)['setting']->value);
        $this->assertSame(7, $store->read(self::KEY, $sibling->id)['setting']->value);
        $this->assertSame($unit->id->value, $store->read(self::KEY, $unit->id)['sourceScope']);

        $this->append($store, $organization->id, 0, 2, true);
        $tightened = $store->read(self::KEY, $unit->id);
        $this->assertSame(2, $tightened['setting']->value);
        $this->assertSame($organization->id->value, $tightened['sourceScope']);
        $this->assertSame([$main->value => 2, $organization->id->value => 1, $unit->id->value => 1], $tightened['revisions']);

        $this->append($store, $organization->id, 1, 2, false);
        $this->assertSame(4, $store->read(self::KEY, $unit->id)['setting']->value);
        $this->append($store, $unit->id, 1, null, true);
        $this->assertSame(7, $store->read(self::KEY, $unit->id)['setting']->value);
        $this->assertSame([4, null], DB::table('session_setting_revisions')->where('scope_id', $unit->id->value)
            ->orderBy('revision')->pluck('local_value')->all());
        $this->assertSame(7, DB::table('session_setting_revisions as setting')
            ->join('mandatory_audit as audit', 'audit.attempt_id', '=', 'setting.attempt_id')->count());
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    public function test_write_validation_rejects_stale_ineligible_and_out_of_bound_values(): void
    {
        $initialSecurityAudits = DB::table('mandatory_audit')->where('owner', 'security')->count();
        $main = $this->portal();
        $organization = $this->business('organization')->id;
        $store = app(SessionSettings::class);

        $this->rejected(fn () => $store->read('platform.currency', $main), 'Setting is outside the session policy store.');
        $this->rejected(fn () => $store->read(self::KEY, $main), 'Missing locked configuration bound.');
        $this->rejected(fn () => $store->append(self::KEY, $main, 0, 5, false, 6, CanonicalIdentifier::generate()), 'Missing owning configuration attempt.');
        $this->rejected(fn () => $this->append($store, $main, 0, 7, false, 6), 'Invalid security policy bound.');
        $this->rejected(fn () => $this->append($store, $main, 0, 3, true, 6), 'Invalid Main Portal bounds.');
        $this->append($store, $main, 0, 5, false, 6);
        $this->rejected(fn () => $this->append($store, $main, 0, 4, false, 6), 'Stale configuration revision.');
        $this->rejected(fn () => $this->append($store, $organization, 0, 4, false), 'Invalid local override.');
        $this->rejected(fn () => $this->append($store, $organization, 0, 6, true), 'Invalid security policy bound.');
        $this->assertSame(1, DB::table('session_setting_revisions')->count());
        $this->assertSame($initialSecurityAudits + 1, DB::table('mandatory_audit')->where('owner', 'security')->count());
    }

    public function test_history_is_append_only_and_has_row_level_security(): void
    {
        $main = $this->portal();
        $store = app(SessionSettings::class);
        $this->append($store, $main, 0, 5, false, 6);

        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        foreach ([
            'UPDATE session_setting_revisions SET local_value = 4',
            'DELETE FROM session_setting_revisions',
            'TRUNCATE session_setting_revisions',
        ] as $sql) {
            try {
                DB::transaction(fn () => DB::statement($sql));
                $this->fail('History mutation succeeded.');
            } catch (QueryException $error) {
                $this->assertSame('P0001', $error->getCode());
            }
        }
        $this->assertSame(5, $store->read(self::KEY, $main)['setting']->value);
        $this->assertTrue((bool) DB::table('pg_class')->where('relname', 'session_setting_revisions')->value('relrowsecurity'));
    }

    public function test_database_rejects_missing_audit_wrong_scope_and_revision_gaps(): void
    {
        $main = $this->portal();
        $other = $this->business('organization')->id;
        foreach ([
            [$main->value, 1, 'P0001'],
            [$other->value, 1, '23503'],
            [$main->value, 2, '23503'],
        ] as [$attemptScope, $revision, $expected]) {
            try {
                DB::transaction(function () use ($main, $attemptScope, $revision): void {
                    $attempt = $this->id();
                    DB::table('execution_attempts')->insert([
                        'id' => $attempt, 'owner' => 'security', 'operation' => 'fixture',
                        'context_key' => $attemptScope, 'request_key' => $attempt, 'fingerprint' => str_repeat('a', 64),
                        'status' => 'pending', 'created_at' => now(),
                    ]);
                    DB::table('session_setting_revisions')->insert([
                        'scope_id' => $main->value, 'scope_kind' => 'main', 'setting_key' => self::KEY,
                        'revision' => $revision, 'definition_version' => 1, 'local_value' => 3, 'locked_maximum' => 6,
                        'override_eligible' => false, 'attempt_id' => $attempt, 'recorded_at' => now(),
                    ]);
                    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
                });
                $this->fail('Invalid history was accepted.');
            } catch (QueryException $error) {
                $this->assertSame($expected, $error->getCode());
            }
        }
        $this->assertSame(0, DB::table('session_setting_revisions')->count());
    }

    public function test_governing_revision_fences_concurrent_reads(): void
    {
        $main = $this->portal();
        $store = app(SessionSettings::class);
        config(['database.connections.gf04a_second' => config('database.connections.pgsql')]);
        $second = DB::connection('gf04a_second');
        $second->beginTransaction();
        try {
            $this->assertNotSame(DB::scalar('SELECT pg_backend_pid()'), $second->scalar('SELECT pg_backend_pid()'));
            $second->select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['session-setting:'.self::KEY]);
            try {
                DB::transaction(function () use ($store, $main): void {
                    DB::statement("SET LOCAL lock_timeout TO '100ms'");
                    $store->read(self::KEY, $main);
                });
                $this->fail('Read bypassed the governing revision fence.');
            } catch (QueryException $error) {
                $this->assertSame('55P03', $error->getCode());
            }
        } finally {
            $second->rollBack();
            DB::purge('gf04a_second');
        }
        $this->append($store, $main, 0, 5, false, 6);
        $this->assertSame(5, $store->read(self::KEY, $main)['setting']->value);
    }

    public function test_policy_fence_blocks_a_write_to_another_setting_on_a_second_connection(): void
    {
        $initialSecurityAttempts = DB::table('execution_attempts')->where('owner', 'security')->count();
        $main = $this->portal();
        $store = app(SessionSettings::class);
        config(['database.connections.gf04a_second' => config('database.connections.pgsql')]);
        $second = DB::connection('gf04a_second');
        $second->beginTransaction();
        try {
            $this->assertNotSame(DB::scalar('SELECT pg_backend_pid()'), $second->scalar('SELECT pg_backend_pid()'));
            $second->select("SELECT pg_advisory_xact_lock(hashtextextended('cbms-independent-administrative-paths', 0))");
            try {
                DB::transaction(function () use ($store, $main): void {
                    DB::statement("SET LOCAL lock_timeout TO '100ms'");
                    $this->append($store, $main, 0, 20, false, 30, 'session.idle_minutes');
                });
                $this->fail('An independent setting write bypassed the policy fence.');
            } catch (QueryException $error) {
                $this->assertSame('55P03', $error->getCode());
            }
        } finally {
            $second->rollBack();
            DB::purge('gf04a_second');
        }
        $this->assertSame($initialSecurityAttempts, DB::table('execution_attempts')->where('owner', 'security')->count());
        $this->assertSame(0, DB::table('session_setting_revisions')->count());
        $this->append($store, $main, 0, 20, false, 30, 'session.idle_minutes');
        $this->assertSame(20, $store->read('session.idle_minutes', $main)['setting']->value);
    }

    public function test_policy_fence_rejects_a_transaction_with_a_retained_snapshot(): void
    {
        config(['database.connections.gf04a_snapshot' => config('database.connections.pgsql')]);
        try {
            DB::usingConnection('gf04a_snapshot', function (): void {
                DB::transaction(function (): void {
                    DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                    $this->rejected(SessionSettings::serializePolicy(...), 'Configuration requires a current PostgreSQL snapshot.');
                });
            });
        } finally {
            DB::purge('gf04a_snapshot');
        }
    }

    private function rejected(Closure $request, string $message): void
    {
        try {
            $request();
            $this->fail('Invalid setting was accepted.');
        } catch (InvalidArgumentException $error) {
            $this->assertSame($message, $error->getMessage());
        }
    }

    private function append(SessionSettings $store, CanonicalIdentifier $scope, int $revision, ?int $value, bool $eligible, ?int $max = null, string $key = self::KEY): void
    {
        $operation = new ExecutionTransaction(new EventRegistry);
        $operation->execute('security', 'fixture-session-setting', $scope->value, $this->id(), str_repeat('a', 64), 'fixture',
            fn (string $attempt): string => (string) $store->append($key, $scope, $revision, $value, $eligible, $max, CanonicalIdentifier::fromString($attempt)));
    }

    private function id(): string
    {
        return CanonicalIdentifier::generate()->value;
    }

    private function portal(): CanonicalIdentifier
    {
        $target = $this->id();
        $portal = $this->id();
        $owner = $this->id();
        $set = $this->id();
        $account = $this->id();
        DB::table('installation_controls')->insert(['target_id' => $target, 'state' => 'uninitialized', 'generation' => 1]);
        DB::table('owner_masters')->insert([
            'id' => $owner, 'owner_type' => 'individual', 'official_name' => 'Verified owner',
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ownership_sets')->insert([
            'id' => $set, 'business_type' => 'main', 'business_id' => $portal,
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ownership_links')->insert(['id' => $this->id(), 'set_id' => $set, 'owner_id' => $owner, 'created_at' => now()]);
        DB::table('main_portal_identity')->insert([
            'slot' => 1, 'id' => $portal, 'target_id' => $target, 'ownership_set_id' => $set,
            'legal_name' => 'Actual legal name', 'legal_form' => 'Private Limited',
            'created_at' => now(),
        ]);
        DB::table('main_portal_professional_identity')->insert([
            'id' => $this->id(), 'portal_id' => $portal, 'trading_name' => 'Actual trading name',
            'association_reference' => 'verified-association', 'created_at' => now(),
        ]);
        DB::table('user_masters')->insert([
            'id' => $account, 'email' => 'owner@example.test', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('main_account_bindings')->insert([
            'user_id' => $account, 'portal_id' => $portal, 'created_at' => now(),
        ]);
        DB::table('protected_root_identity')->insert([
            'slot' => 1, 'portal_id' => $portal, 'account_id' => $account,
            'role_id' => $this->id(), 'assignment_id' => $this->id(), 'created_at' => now(),
        ]);
        $issued = now();
        DB::table('installation_controls')->where('target_id', $target)->update(['state' => 'preparing', 'generation' => 2]);
        DB::table('deployment_secrets')->insert([
            'id' => $this->id(), 'target_id' => $target, 'generation' => 2,
            'operator_reference' => 'authorized-console', 'verifier_reference' => 'protected-reference',
            'state' => 'issued', 'issued_at' => $issued, 'expires_at' => $issued->copy()->addMinutes(15),
        ]);
        DB::table('deployment_secrets')->where('target_id', $target)->update(['state' => 'consumed', 'consumed_at' => now()]);
        DB::table('installation_controls')->where('target_id', $target)->update(['state' => 'installed', 'installed_at' => now()]);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        DB::statement('SET CONSTRAINTS ALL DEFERRED');

        return CanonicalIdentifier::fromString($portal);
    }

    private function business(string $kind, ?RoleOwner $parent = null, ?RoleOwner $provider = null): RoleOwner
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
        DB::table('business_entities')->where('id', $owner->id->value)->update([
            'state' => 'Active', 'version' => 2, 'lifecycle_operation_id' => CanonicalIdentifier::generate()->value,
            'lifecycle_actor' => 'Fixture', 'lifecycle_reason' => 'Fixture activation', 'lifecycle_effective_at' => now(),
        ]);

        return $owner;
    }
}
