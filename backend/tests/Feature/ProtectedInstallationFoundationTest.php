<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\ProtectedRoleIdentity;
use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\DomainTransactionBoundary;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Installation\DeploymentSecretVerifier;
use App\Application\Installation\HmacDeploymentSecretVerifier;
use App\Application\Installation\InstallationInput;
use App\Application\Installation\ProtectedConsoleAuthority;
use App\Application\Installation\ProtectedConsolePurpose;
use App\Application\Installation\ProtectedInstallationBoundary;
use App\Application\Installation\ProtectedOwnerHandover;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class ProtectedInstallationFoundationTest extends TestCase
{
    use DatabaseTransactions;

    private function id(): string
    {
        return CanonicalIdentifier::generate()->value;
    }

    private function control(string $target): void
    {
        DB::table('installation_controls')->insert([
            'target_id' => $target, 'state' => 'uninitialized', 'generation' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function boundary(bool $authorized = true): ProtectedInstallationBoundary
    {
        $console = new class($authorized) implements ProtectedConsoleAuthority
        {
            public function __construct(private readonly bool $authorized) {}

            public function assertAuthorized(CanonicalIdentifier $target, ProtectedConsolePurpose $purpose): void
            {
                if (! $this->authorized || ! in_array($purpose, [ProtectedConsolePurpose::ExistingOwnerRecovery, ProtectedConsolePurpose::ProtectedOwnerCodeHandover,
                    ProtectedConsolePurpose::EmergencySessionRevocation], true)) {
                    throw new InvalidArgumentException('Unauthorized console.');
                }
            }
        };

        return new ProtectedInstallationBoundary(new DomainTransactionBoundary(new ExecutionTransaction(new EventRegistry)), $console);
    }

    public function test_no_public_or_ordinary_installation_or_recovery_before_commit(): void
    {
        $boundary = $this->boundary();
        try {
            $this->boundary(false)->existingOwnerRecovery(CanonicalIdentifier::generate());
            $this->fail('Unauthorized console was admitted.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, DB::table('protected_root_identity')->count());
        }
        try {
            $boundary->existingOwnerRecovery(CanonicalIdentifier::generate());
            $this->fail('Recovery created an owner.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, DB::table('protected_root_identity')->count());
        }
        $this->expectException(InvalidArgumentException::class);
        $boundary->finalize();
    }

    public function test_installation_input_requires_real_identity_and_distinct_proof_mode(): void
    {
        $target = CanonicalIdentifier::generate();
        $owner = CanonicalIdentifier::generate();
        $ingress = CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 1);
        $input = new InstallationInput($target, $ingress, 'authorized-console', 'Legal name', 'Private Limited',
            'Trading name', 'verified-association', [$owner], CanonicalIdentifier::generate(), 'owner@example.test', 'both_required');
        $this->assertSame($target, $input->target);
        $this->assertSame([$owner], $input->owners);
        $this->expectException(InvalidArgumentException::class);
        new InstallationInput($target, $ingress, 'authorized-console', 'Legal name', 'Private Limited',
            'Trading name', 'verified-association', [$owner, $owner], CanonicalIdentifier::generate(), 'owner@example.test', 'both_required');
    }

    public function test_installation_input_rejects_values_that_cannot_fit_the_persisted_identity_contract(): void
    {
        $target = CanonicalIdentifier::generate();
        $owner = CanonicalIdentifier::generate();
        $ingress = CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 1);

        foreach ([
            ['operator', str_repeat('a', 151), 'Legal name', 'Private Limited', 'Trading name', 'verified-association', 'owner@example.test'],
            ['legal name', 'authorized-console', str_repeat('a', 256), 'Private Limited', 'Trading name', 'verified-association', 'owner@example.test'],
            ['legal form', 'authorized-console', 'Legal name', str_repeat('a', 101), 'Trading name', 'verified-association', 'owner@example.test'],
            ['professional name', 'authorized-console', 'Legal name', 'Private Limited', str_repeat('a', 256), 'verified-association', 'owner@example.test'],
            ['association', 'authorized-console', 'Legal name', 'Private Limited', 'Trading name', str_repeat('a', 151), 'owner@example.test'],
            ['email', 'authorized-console', 'Legal name', 'Private Limited', 'Trading name', 'verified-association', str_repeat('a', 250).'@example.test'],
        ] as [$field, $operator, $legalName, $legalForm, $professionalName, $association, $email]) {
            try {
                new InstallationInput($target, $ingress, $operator, $legalName, $legalForm,
                    $professionalName, $association, [$owner], CanonicalIdentifier::generate(), $email, 'both_required');
                self::fail("Oversized {$field} was accepted.");
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Incomplete installation input.', $exception->getMessage());
            }
        }

        $this->expectException(InvalidArgumentException::class);
        new InstallationInput($target, $ingress, 'authorized-console', 'Legal name', 'Private Limited',
            'Trading name', 'verified-association', [$owner], CanonicalIdentifier::generate(), ' owner@example.test', 'both_required');
    }

    public function test_recorded_owner_set_requires_at_least_one_owner_at_commit(): void
    {
        try {
            DB::transaction(function (): void {
                DB::table('ownership_sets')->insert([
                    'id' => $this->id(), 'business_type' => 'main', 'business_id' => $this->id(),
                    'version' => 1, 'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            });
            $this->fail('Empty recorded set committed.');
        } catch (QueryException) {
            $this->assertSame(0, DB::table('ownership_sets')->count());
        }
    }

    public function test_valid_owner_set_is_independent_and_last_link_cannot_be_removed(): void
    {
        $owner = $this->id();
        $set = $this->id();
        DB::table('owner_masters')->insert([
            'id' => $owner, 'owner_type' => 'individual', 'official_name' => 'Real Owner',
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ownership_sets')->insert([
            'id' => $set, 'business_type' => 'main', 'business_id' => $this->id(),
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ownership_links')->insert([
            'id' => $this->id(), 'set_id' => $set, 'owner_id' => $owner, 'created_at' => now(),
        ]);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $this->assertSame(1, DB::table('ownership_links')->count());
        try {
            DB::transaction(function () use ($set): void {
                DB::table('ownership_links')->where('set_id', $set)->delete();
                DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            });
            $this->fail('Last recorded owner was removed.');
        } catch (QueryException) {
            $this->assertSame(1, DB::table('ownership_links')->count());
        }
    }

    public function test_installation_transition_and_incomplete_installation_fail_closed(): void
    {
        $target = $this->id();
        $this->control($target);
        try {
            DB::transaction(function () use ($target): void {
                DB::table('installation_controls')->where('target_id', $target)->update([
                    'state' => 'installed', 'installed_at' => now(),
                ]);
            });
            $this->fail('Skipped preparation was accepted.');
        } catch (QueryException) {
            $this->assertSame('uninitialized', DB::table('installation_controls')->where('target_id', $target)->value('state'));
        }
        DB::table('installation_controls')->where('target_id', $target)->update(['state' => 'preparing', 'generation' => 2]);
        try {
            DB::transaction(function () use ($target): void {
                DB::table('installation_controls')->where('target_id', $target)->update([
                    'state' => 'installed', 'installed_at' => now(),
                ]);
                DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            });
            $this->fail('Incomplete installation committed.');
        } catch (QueryException) {
            $this->assertSame('preparing', DB::table('installation_controls')->value('state'));
        }
    }

    public function test_deployment_secret_is_bounded_single_use_and_terminal(): void
    {
        $target = $this->id();
        $this->control($target);
        $id = $this->id();
        $issued = now();
        DB::table('deployment_secrets')->insert([
            'id' => $id, 'target_id' => $target, 'generation' => 1, 'operator_reference' => 'authorized-operator',
            'verifier_reference' => 'protected-verifier-reference', 'state' => 'issued',
            'issued_at' => $issued, 'expires_at' => $issued->copy()->addMinutes(15),
        ]);
        try {
            DB::transaction(function () use ($target): void {
                $secondIssued = now();
                DB::table('deployment_secrets')->insert([
                    'id' => $this->id(), 'target_id' => $target, 'generation' => 1, 'operator_reference' => 'other',
                    'verifier_reference' => 'other-reference', 'state' => 'issued',
                    'issued_at' => $secondIssued, 'expires_at' => $secondIssued->copy()->addMinutes(15),
                ]);
            });
            $this->fail('Second effective secret was accepted.');
        } catch (QueryException) {
            $this->assertSame(1, DB::table('deployment_secrets')->where('target_id', $target)->count());
        }
        DB::table('deployment_secrets')->where('id', $id)->update(['state' => 'revoked']);
        DB::table('deployment_secrets')->where('id', $id)->update(['verifier_reference' => null]);
        $this->assertNull(DB::table('deployment_secrets')->where('id', $id)->value('verifier_reference'));
        $this->expectException(QueryException::class);
        DB::table('deployment_secrets')->where('id', $id)->update(['state' => 'issued']);
    }

    public function test_deployment_secret_verifier_is_keyed_one_way_and_fails_closed(): void
    {
        $verifier = app(DeploymentSecretVerifier::class);
        $this->assertInstanceOf(HmacDeploymentSecretVerifier::class, $verifier);
        $secret = random_bytes(32);
        $protectedKey = random_bytes(32);
        $stored = $verifier->issueVerifier($secret, $protectedKey);

        $this->assertSame(64, strlen($stored));
        $this->assertNotSame($secret, $stored);
        $this->assertTrue($verifier->matches($secret, $protectedKey, $stored));
        $this->assertFalse($verifier->matches(random_bytes(32), $protectedKey, $stored));
        $this->assertFalse($verifier->matches($secret, random_bytes(32), $stored));
        $this->assertFalse($verifier->matches($secret, $protectedKey, str_repeat('0', 64)));
        $this->assertFalse($verifier->matches($secret, $protectedKey, 'invalid-verifier'));

        try {
            $verifier->issueVerifier('', $protectedKey);
            $this->fail('An empty deployment secret was accepted.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        try {
            $verifier->issueVerifier($secret, '');
            $this->fail('An empty protected verifier key was accepted.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_owner_id_cannot_change_and_link_removal_preserves_independent_history(): void
    {
        $ownerA = $this->id();
        $ownerB = $this->id();
        $set = $this->id();
        foreach ([$ownerA, $ownerB] as $owner) {
            DB::table('owner_masters')->insert([
                'id' => $owner, 'owner_type' => 'individual', 'official_name' => 'Verified name',
                'version' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('ownership_sets')->insert([
            'id' => $set, 'business_type' => 'main', 'business_id' => $this->id(),
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $linkA = $this->id();
        foreach ([[$linkA, $ownerA], [$this->id(), $ownerB]] as [$link, $owner]) {
            DB::table('ownership_links')->insert(['id' => $link, 'set_id' => $set, 'owner_id' => $owner, 'created_at' => now()]);
        }
        try {
            DB::transaction(fn () => DB::table('ownership_links')->where('id', $linkA)->delete());
            $this->fail('Unrecorded removal succeeded.');
        } catch (QueryException) {
            $this->assertSame(2, DB::table('ownership_links')->count());
        }
        DB::table('ownership_change_history')->insert([
            'id' => $this->id(), 'link_id' => $linkA, 'set_id' => $set, 'owner_id' => $ownerA,
            'action' => 'removed', 'operation_reference' => 'authorized-operation',
            'actor_reference' => 'verified-main-actor', 'recorded_at' => now(),
        ]);
        DB::table('ownership_links')->where('id', $linkA)->delete();
        $this->assertSame($ownerB, DB::table('ownership_links')->value('owner_id'));
        try {
            DB::transaction(fn () => DB::table('owner_masters')->where('id', $ownerA)->update(['id' => $this->id()]));
            $this->fail('Owner ID changed.');
        } catch (QueryException) {
            $this->assertSame(1, DB::table('ownership_change_history')->count());
        }
        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::table('ownership_change_history')->update(['action' => 'added']));
    }

    public function test_isolated_atomic_installed_fixture_has_one_immutable_root_and_recovery_reference(): void
    {
        $target = $this->id();
        $portal = $this->id();
        $owner = $this->id();
        $set = $this->id();
        $account = $this->id();
        $this->control($target);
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
        $this->assertSame($account, $this->boundary()->existingOwnerRecovery(CanonicalIdentifier::fromString($target))->value);
        $handover = new class implements ProtectedOwnerHandover
        {
            public int $recorded = 0;

            public function assertVerifiedSubject(CanonicalIdentifier $target, CanonicalIdentifier $account): void {}

            public function recordAuthorizedDisclosure(CanonicalIdentifier $target, CanonicalIdentifier $account): void
            {
                $this->recorded++;
            }
        };
        $targetId = CanonicalIdentifier::fromString($target);
        $accountId = CanonicalIdentifier::fromString($account);
        $portalId = CanonicalIdentifier::fromString($portal);
        $identity = ProtectedRoleIdentity::current($portalId, $accountId);
        $this->assertNotNull($identity);
        $this->assertSame(DB::table('protected_root_identity')->value('role_id'), $identity->role->value);
        $this->assertSame(DB::table('protected_root_identity')->value('assignment_id'), $identity->assignment->value);
        $this->assertNull(ProtectedRoleIdentity::current($portalId, CanonicalIdentifier::generate()));
        try {
            DB::transaction(fn () => DB::table('authorization_roles')->insert([
                'id' => $identity->role->value, 'owner_kind' => 'main', 'owner_id' => $portal,
                'name' => 'Ordinary Role', 'state' => 'Active', 'version' => 1,
            ]));
            $this->fail('The protected identity entered ordinary Role governance.');
        } catch (QueryException $error) {
            $this->assertStringContainsString('Protected role cannot enter ordinary governance', $error->getMessage());
        }
        $expectedCode = DB::table('user_masters')->where('id', $account)->value('user_code');
        $this->assertSame($expectedCode, $this->boundary()->committedOwnerCode($targetId, $accountId, $handover));
        $this->assertSame($expectedCode, $this->boundary()->committedOwnerCode($targetId, $accountId, $handover));
        try {
            $this->boundary()->committedOwnerCode($targetId, CanonicalIdentifier::generate(), $handover);
            $this->fail('Wrong subject received the protected code.');
        } catch (InvalidArgumentException $error) {
            $this->assertSame('Handover unavailable.', $error->getMessage());
        }
        $this->assertSame(2, $handover->recorded);
        try {
            DB::transaction(fn () => DB::table('protected_root_identity')->update(['account_id' => $this->id()]));
            $this->fail('Protected root was reassigned.');
        } catch (QueryException) {
            $this->assertSame($account, DB::table('protected_root_identity')->value('account_id'));
        }
        try {
            DB::transaction(fn () => DB::table('main_portal_identity')->where('id', $portal)->update(['ownership_set_id' => $this->id()]));
            $this->fail('Protected portal ownership was rebound.');
        } catch (QueryException) {
            $this->assertSame($set, DB::table('main_portal_identity')->value('ownership_set_id'));
        }
        try {
            DB::transaction(fn () => DB::table('main_portal_professional_identity')->where('portal_id', $portal)->delete());
            $this->fail('Installed professional identity was removed.');
        } catch (QueryException) {
            $this->assertSame(1, DB::table('main_portal_professional_identity')->count());
        }
        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::table('installation_controls')->where('target_id', $target)->update(['state' => 'uninitialized', 'installed_at' => null]));
    }
}
