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
        );
    }

    private function input(CanonicalIdentifier $target): InstallationInput
    {
        return new InstallationInput(
            $target,
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4),
            'authorized-console',
            'Legal name',
            'Private Limited',
            'Trading name',
            'verified-association',
            [CanonicalIdentifier::generate()],
            CanonicalIdentifier::generate(),
            'owner@example.test',
            'both_required',
        );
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

    public function test_staging_rejects_a_prospective_operator_that_differs_from_the_verified_operator(): void
    {
        $target = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($target, 'operator-1', 'authorized isolated test', 'request-1', $key);
        $verification = $this->attempt()->verify($target, 'operator-1', $attempt->secret, $key);

        try {
            $input = new InstallationInput(
                $target,
                CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4),
                'operator-2',
                'Legal name',
                'Private Limited',
                'Trading name',
                'verified-association',
                [CanonicalIdentifier::generate()],
                CanonicalIdentifier::generate(),
                'owner@example.test',
                'both_required',
            );
            $this->staging()->prepare($input, $verification);
            self::fail('Staging accepted an operator different from the verified operator.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Installation staging operator binding mismatch.', $exception->getMessage());
        }

        $validPlan = $this->staging()->prepare($this->input($target), $verification);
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
