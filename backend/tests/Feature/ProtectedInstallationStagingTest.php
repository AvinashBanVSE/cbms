<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\DomainTransactionBoundary;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Installation\HmacDeploymentSecretVerifier;
use App\Application\Installation\InstallationInput;
use App\Application\Installation\InstallationSecretVerification;
use App\Application\Installation\InstallationStagingPlan;
use App\Application\Installation\ProtectedConsoleAuthority;
use App\Application\Installation\ProtectedConsolePurpose;
use App\Application\Installation\ProtectedInstallationAttempt;
use App\Application\Installation\ProtectedInstallationStaging;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class ProtectedInstallationStagingTest extends TestCase
{
    use DatabaseTransactions;

    private function authority(): ProtectedConsoleAuthority
    {
        return new class implements ProtectedConsoleAuthority
        {
            public function assertAuthorized(CanonicalIdentifier $target, ProtectedConsolePurpose $purpose): void
            {
                if ($purpose !== ProtectedConsolePurpose::MainPortalInstallation) {
                    throw new InvalidArgumentException('Protected installation authority unavailable.');
                }
            }
        };
    }

    private function attempt(): ProtectedInstallationAttempt
    {
        $transactions = new DomainTransactionBoundary(new ExecutionTransaction(new EventRegistry));

        return new ProtectedInstallationAttempt($transactions, new ExecutionTransaction(new EventRegistry), $this->authority(), new HmacDeploymentSecretVerifier);
    }

    private function staging(): ProtectedInstallationStaging
    {
        return new ProtectedInstallationStaging(
            new DomainTransactionBoundary(new ExecutionTransaction(new EventRegistry)), $this->authority(),
            new ExecutionTransaction(new EventRegistry),
        );
    }

    private function input(CanonicalIdentifier $target): InstallationInput
    {
        $owner = CanonicalIdentifier::generate();
        DB::table('owner_masters')->insert([
            'id' => $owner->value,
            'owner_type' => 'individual',
            'official_name' => 'Synthetic isolated owner',
            'version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return new InstallationInput(
            $target,
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4),
            'authorized-console',
            'Legal name',
            'Private Limited',
            'Trading name',
            'verified-association',
            [$owner],
            CanonicalIdentifier::generate(),
            'owner@example.test',
            'both_required',
        );
    }

    public function test_staging_rejects_an_owner_reference_without_a_canonical_owner_record(): void
    {
        $target = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($target, 'operator-1', 'authorized isolated test', 'request-owner-gap', $key);
        $verification = $this->attempt()->verify($target, 'operator-1', $attempt->secret, $key);
        $owner = CanonicalIdentifier::generate();
        $input = new InstallationInput(
            $target,
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4),
            'authorized-console', 'Legal name', 'Private Limited', 'Trading name', 'verified-association',
            [$owner], CanonicalIdentifier::generate(), 'owner@example.test', 'both_required',
        );

        $this->expectExceptionMessage('Installation staging prerequisites are unavailable.');
        $this->staging()->prepare($input, $verification);
    }

    public function test_rejected_staging_records_secret_free_audit_without_changing_the_attempt(): void
    {
        $target = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($target, 'operator-1', 'authorized isolated test', 'request-audit', $key);
        $verification = $this->attempt()->verify($target, 'operator-1', $attempt->secret, $key);
        $owner = CanonicalIdentifier::generate();
        $input = new InstallationInput(
            $target,
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4),
            'authorized-console', 'Legal name', 'Private Limited', 'Trading name', 'verified-association',
            [$owner], CanonicalIdentifier::generate(), 'owner@example.test', 'both_required',
        );

        try {
            $this->staging()->prepare($input, $verification);
            self::fail('Rejected staging was admitted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Installation staging prerequisites are unavailable.', $exception->getMessage());
        }

        $audit = DB::table('mandatory_audit')->where('context_key', $target->value)
            ->where('event', 'installation.stage')->latest('occurred_at')->first();
        self::assertNotNull($audit);
        $facts = json_decode((string) $audit->facts, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('unavailable', $facts['outcome']);
        self::assertSame('preparing', $facts['state']);
        self::assertArrayNotHasKey('secret', $facts);
        self::assertArrayNotHasKey('verifier_key', $facts);
        self::assertSame('preparing', DB::table('installation_controls')->where('target_id', $target->value)->value('state'));
        self::assertSame('issued', DB::table('deployment_secrets')->where('id', $attempt->secretId)->value('state'));
    }

    public function test_repeated_identical_staging_returns_the_same_plan_without_duplicate_audit(): void
    {
        $target = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($target, 'operator-1', 'authorized isolated test', 'request-replay', $key);
        $verification = $this->attempt()->verify($target, 'operator-1', $attempt->secret, $key);
        $input = $this->input($target);

        $first = $this->staging()->prepare($input, $verification);
        $second = $this->staging()->prepare($input, $verification);

        self::assertSame($first->inputFingerprint, $second->inputFingerprint);
        self::assertSame($first->secretId, $second->secretId);
        self::assertSame(1, DB::table('mandatory_audit')->where('context_key', $target->value)
            ->where('event', 'installation.stage')->count());
    }

    public function test_staging_rejects_a_target_that_already_has_a_main_portal_identity(): void
    {
        $target = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($target, 'operator-1', 'authorized isolated test', 'request-portal-gap', $key);
        $verification = $this->attempt()->verify($target, 'operator-1', $attempt->secret, $key);
        $input = $this->input($target);
        $portal = CanonicalIdentifier::generate();
        $ownership = CanonicalIdentifier::generate();
        DB::table('ownership_sets')->insert([
            'id' => $ownership->value, 'business_type' => 'main', 'business_id' => $portal->value,
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ownership_links')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'set_id' => $ownership->value,
            'owner_id' => $input->owners[0]->value, 'created_at' => now(),
        ]);
        DB::table('main_portal_identity')->insert([
            'slot' => 1, 'id' => $portal->value, 'target_id' => $target->value,
            'ownership_set_id' => $ownership->value, 'legal_name' => 'Existing Legal',
            'legal_form' => 'Private Limited', 'created_at' => now(),
        ]);

        $this->expectExceptionMessage('Installation staging prerequisites are unavailable.');
        $this->staging()->prepare($input, $verification);
    }

    public function test_staging_rejects_a_new_target_when_the_main_portal_singleton_already_exists(): void
    {
        $existingTarget = CanonicalIdentifier::generate();
        $existingAttempt = $this->attempt()->begin(
            $existingTarget, 'operator-1', 'authorized isolated test', 'request-existing-portal', random_bytes(32),
        );
        $existingInput = $this->input($existingTarget);
        $newTarget = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($newTarget, 'operator-2', 'authorized isolated test', 'request-new-target', $key);
        $verification = $this->attempt()->verify($newTarget, 'operator-2', $attempt->secret, $key);
        $portal = CanonicalIdentifier::generate();
        $ownership = CanonicalIdentifier::generate();
        DB::table('ownership_sets')->insert([
            'id' => $ownership->value, 'business_type' => 'main', 'business_id' => $portal->value,
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ownership_links')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'set_id' => $ownership->value,
            'owner_id' => $existingInput->owners[0]->value, 'created_at' => now(),
        ]);
        DB::table('main_portal_identity')->insert([
            'slot' => 1, 'id' => $portal->value, 'target_id' => $existingTarget->value,
            'ownership_set_id' => $ownership->value, 'legal_name' => 'Existing Legal',
            'legal_form' => 'Private Limited', 'created_at' => now(),
        ]);

        $this->expectExceptionMessage('Installation staging prerequisites are unavailable.');
        $this->staging()->prepare($this->input($newTarget), $verification);
    }

    public function test_staging_rejects_reusing_an_existing_user_account_as_the_initial_owner_subject(): void
    {
        $target = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($target, 'operator-1', 'authorized isolated test', 'request-existing-account', $key);
        $verification = $this->attempt()->verify($target, 'operator-1', $attempt->secret, $key);
        $input = $this->input($target);

        DB::table('user_masters')->insert([
            'id' => $input->accountSubject->value,
            'email' => 'existing-owner@example.test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectExceptionMessage('Installation staging prerequisites are unavailable.');
        $this->staging()->prepare($input, $verification);
    }

    public function test_staging_rejects_a_duplicate_owner_email_before_returning_a_plan(): void
    {
        $target = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($target, 'operator-1', 'authorized isolated test', 'request-duplicate-email', $key);
        $verification = $this->attempt()->verify($target, 'operator-1', $attempt->secret, $key);
        $input = $this->input($target);

        DB::table('user_masters')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'email' => strtoupper($input->email),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectExceptionMessage('Installation staging prerequisites are unavailable.');
        $this->staging()->prepare($input, $verification);
    }

    public function test_staging_binds_canonical_input_to_one_verified_attempt_without_installing(): void
    {
        $target = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($target, 'operator-1', 'authorized isolated test', 'request-1', $key);
        $verification = $this->attempt()->verify($target, 'operator-1', $attempt->secret, $key);

        $plan = $this->staging()->prepare($this->input($target), $verification);

        $this->assertSame($target->value, $plan->target->value);
        $this->assertSame($verification->secretId, $plan->secretId);
        $this->assertSame($verification->generation, $plan->generation);
        $this->assertSame('cbmsys.in', $plan->ingress->host);
        $this->assertSame(64, strlen($plan->inputFingerprint));
        $this->assertSame(0, DB::table('main_portal_identity')->count());
        $this->assertSame('preparing', DB::table('installation_controls')->where('target_id', $target->value)->value('state'));
    }

    public function test_staging_rejects_mismatched_or_expired_proof(): void
    {
        $target = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($target, 'operator-1', 'authorized isolated test', 'request-1', $key, 1);
        $verification = $this->attempt()->verify($target, 'operator-1', $attempt->secret, $key);

        try {
            $this->staging()->prepare($this->input(CanonicalIdentifier::generate()), $verification);
            self::fail('A target-mismatched staging proof must be rejected.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        CarbonImmutable::setTestNow($attempt->expiresAt->addSecond());
        try {
            $this->staging()->prepare($this->input($target), $verification);
            self::fail('An expired staging proof must be rejected.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_staging_preserves_verified_operator_separately_from_authorization_reference(): void
    {
        $target = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($target, 'operator-1', 'authorized isolated test', 'request-1', $key);
        $verification = $this->attempt()->verify($target, 'operator-1', $attempt->secret, $key);

        $validPlan = $this->staging()->prepare($this->input($target), $verification);
        self::assertSame('operator-1', $validPlan->operatorReference);
        self::assertSame('authorized-console', $validPlan->operatorAuthorization);
        $mismatchedVerification = new InstallationSecretVerification(
            $target,
            $verification->secretId,
            $verification->generation,
            'operator-2',
        );
        try {
            $this->staging()->reconcile($validPlan, $mismatchedVerification);
            self::fail('Reconciliation accepted a verification for a different operator.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Installation staging reconciliation binding mismatch.', $exception->getMessage());
        }
    }

    public function test_reconciliation_rechecks_exact_plan_integrity_without_installing(): void
    {
        $target = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($target, 'operator-1', 'authorized isolated test', 'request-1', $key);
        $verification = $this->attempt()->verify($target, 'operator-1', $attempt->secret, $key);
        $plan = $this->staging()->prepare($this->input($target), $verification);

        $reconciled = $this->staging()->reconcile($plan, $verification);

        $this->assertSame($plan->target->value, $reconciled->target->value);
        $this->assertSame($plan->secretId, $reconciled->secretId);
        $this->assertSame($plan->generation, $reconciled->generation);
        $this->assertSame($plan->inputFingerprint, $reconciled->inputFingerprint);
        $this->assertSame(0, DB::table('main_portal_identity')->count());
        $this->assertSame('preparing', DB::table('installation_controls')->where('target_id', $target->value)->value('state'));
    }

    public function test_reconciliation_rejects_a_new_target_after_the_main_portal_singleton_is_created(): void
    {
        $target = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($target, 'operator-1', 'authorized isolated test', 'request-reconcile', $key);
        $verification = $this->attempt()->verify($target, 'operator-1', $attempt->secret, $key);
        $plan = $this->staging()->prepare($this->input($target), $verification);

        $existingTarget = CanonicalIdentifier::generate();
        $this->attempt()->begin(
            $existingTarget, 'operator-2', 'authorized isolated test', 'request-existing-reconcile', random_bytes(32),
        );
        $existingInput = $this->input($existingTarget);
        $portal = CanonicalIdentifier::generate();
        $ownership = CanonicalIdentifier::generate();
        DB::table('ownership_sets')->insert([
            'id' => $ownership->value, 'business_type' => 'main', 'business_id' => $portal->value,
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ownership_links')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'set_id' => $ownership->value,
            'owner_id' => $existingInput->owners[0]->value, 'created_at' => now(),
        ]);
        DB::table('main_portal_identity')->insert([
            'slot' => 1, 'id' => $portal->value, 'target_id' => $existingTarget->value,
            'ownership_set_id' => $ownership->value, 'legal_name' => 'Existing Legal',
            'legal_form' => 'Private Limited', 'created_at' => now(),
        ]);

        $this->expectExceptionMessage('Installation staging reconciliation prerequisites are unavailable.');
        $this->staging()->reconcile($plan, $verification);
    }

    public function test_reconciliation_rejects_an_account_subject_created_after_staging(): void
    {
        $target = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($target, 'operator-1', 'authorized isolated test', 'request-reconcile-account', $key);
        $verification = $this->attempt()->verify($target, 'operator-1', $attempt->secret, $key);
        $input = $this->input($target);
        $plan = $this->staging()->prepare($input, $verification);

        DB::table('user_masters')->insert([
            'id' => $input->accountSubject->value,
            'email' => 'created-after-staging@example.test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectExceptionMessage('Installation staging reconciliation prerequisites are unavailable.');
        $this->staging()->reconcile($plan, $verification);
    }

    public function test_reconciliation_rejects_an_owner_email_collision_created_after_staging(): void
    {
        $target = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($target, 'operator-1', 'authorized isolated test', 'request-reconcile-email', $key);
        $verification = $this->attempt()->verify($target, 'operator-1', $attempt->secret, $key);
        $input = $this->input($target);
        $plan = $this->staging()->prepare($input, $verification);

        DB::table('user_masters')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'email' => strtoupper($input->email),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectExceptionMessage('Installation staging reconciliation prerequisites are unavailable.');
        $this->staging()->reconcile($plan, $verification);
    }

    public function test_rejected_reconciliation_records_secret_free_audit_without_installing(): void
    {
        $target = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($target, 'operator-1', 'authorized isolated test', 'request-reconcile-audit', $key);
        $verification = $this->attempt()->verify($target, 'operator-1', $attempt->secret, $key);
        $plan = $this->staging()->prepare($this->input($target), $verification);
        $this->attempt()->abort($target, 'operator-1', 'test cleanup', 'abort-reconcile-audit');

        try {
            $this->staging()->reconcile($plan, $verification);
            self::fail('Rejected reconciliation was admitted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Installation staging reconciliation prerequisites are unavailable.', $exception->getMessage());
        }

        $audit = DB::table('mandatory_audit')->where('context_key', $target->value)
            ->where('event', 'installation.stage-reconcile')->latest('occurred_at')->first();
        self::assertNotNull($audit);
        $facts = json_decode((string) $audit->facts, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('unavailable', $facts['outcome']);
        self::assertArrayNotHasKey('secret', $facts);
        self::assertArrayNotHasKey('verifier_key', $facts);
        self::assertSame(0, DB::table('main_portal_identity')->count());
    }

    public function test_reconciliation_rejects_tampered_or_stale_plan(): void
    {
        $target = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($target, 'operator-1', 'authorized isolated test', 'request-1', $key);
        $verification = $this->attempt()->verify($target, 'operator-1', $attempt->secret, $key);
        $plan = $this->staging()->prepare($this->input($target), $verification);

        $tampered = new InstallationStagingPlan(
            $plan->target,
            $plan->secretId,
            $plan->generation,
            $plan->operatorReference,
            $plan->ingress,
            $plan->operatorAuthorization,
            'Tampered name',
            $plan->legalForm,
            $plan->professionalName,
            $plan->professionalAssociationReference,
            $plan->owners,
            $plan->accountSubject,
            $plan->email,
            $plan->credentialMode,
            $plan->inputFingerprint,
        );

        try {
            $this->staging()->reconcile($tampered, $verification);
            self::fail('A tampered staging plan must be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Installation staging plan integrity is unavailable.', $exception->getMessage());
        }

        $this->attempt()->abort($target, 'operator-1', 'test cleanup', 'abort-request-1');
        try {
            $this->staging()->reconcile($plan, $verification);
            self::fail('A stale staging plan must be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Installation staging reconciliation prerequisites are unavailable.', $exception->getMessage());
        }
    }
}
