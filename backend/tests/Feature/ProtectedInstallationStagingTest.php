<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\DomainTransactionBoundary;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Installation\HmacDeploymentSecretVerifier;
use App\Application\Installation\InstallationInput;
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
}
