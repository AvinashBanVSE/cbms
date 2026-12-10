<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\DomainTransactionBoundary;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Installation\InstallationInput;
use App\Application\Installation\ProtectedInstallationBoundary;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class ProtectedInstallationFoundationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_temporary_formatter_diff_diagnostic(): void
    {
        $path = 'database/migrations/2026_12_11_000001_create_protected_installation_foundation.php';
        (new Process([PHP_BINARY, 'vendor/bin/pint', $path], base_path()))->mustRun();
        $diff = new Process(['git', 'diff', '--', 'backend/'.$path], dirname(base_path()));
        $diff->mustRun();
        $this->assertSame('', $diff->getOutput());
    }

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

    private function boundary(): ProtectedInstallationBoundary
    {
        return new ProtectedInstallationBoundary(new DomainTransactionBoundary(new ExecutionTransaction(new EventRegistry)));
    }

    public function test_no_public_or_ordinary_installation_or_recovery_before_commit(): void
    {
        $boundary = $this->boundary();
        foreach (['api', 'web', 'job', 'unauthenticated-console'] as $entry) {
            try {
                $boundary->assertConsoleEntry($entry);
                $this->fail('Unsafe entry was admitted.');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
        $boundary->assertConsoleEntry('authenticated-authorized-console');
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
            'Trading name', [$owner], CanonicalIdentifier::generate(), 'owner@example.test', 'both_required');
        $this->assertSame($target, $input->target);
        $this->assertSame([$owner], $input->owners);
        $this->expectException(InvalidArgumentException::class);
        new InstallationInput($target, $ingress, 'authorized-console', 'Legal name', 'Private Limited',
            'Trading name', [$owner, $owner], CanonicalIdentifier::generate(), 'owner@example.test', 'both_required');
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
            $this->assertSame('uninitialized', DB::table('installation_controls')->value('state'));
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
            $this->assertSame(1, DB::table('deployment_secrets')->count());
        }
        DB::table('deployment_secrets')->where('id', $id)->update(['state' => 'revoked']);
        $this->expectException(QueryException::class);
        DB::table('deployment_secrets')->where('id', $id)->update(['state' => 'issued']);
    }
}
