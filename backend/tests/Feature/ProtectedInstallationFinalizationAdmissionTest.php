<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\DomainTransactionBoundary;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Installation\HmacDeploymentSecretVerifier;
use App\Application\Installation\InstallationFinalizationAdmission;
use App\Application\Installation\InstallationInput;
use App\Application\Installation\InstallationReadinessEvidenceState;
use App\Application\Installation\InstallationStagingPlan;
use App\Application\Installation\InstallationStagingReconciliation;
use App\Application\Installation\ProtectedConsoleAuthority;
use App\Application\Installation\ProtectedConsolePurpose;
use App\Application\Installation\ProtectedInstallationAttempt;
use App\Application\Installation\ProtectedInstallationFinalizationAdmission;
use App\Application\Installation\ProtectedInstallationFinalizationReadiness;
use App\Application\Installation\ProtectedInstallationReadinessEvidence;
use App\Application\Installation\ProtectedInstallationReadinessEvidenceProvider;
use App\Application\Installation\ProtectedInstallationStaging;
use App\Application\Installation\ValidatingProtectedInstallationFinalizationReadiness;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class ProtectedInstallationFinalizationAdmissionTest extends TestCase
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
        return new ProtectedInstallationAttempt(
            new DomainTransactionBoundary(new ExecutionTransaction(new EventRegistry)),
            new ExecutionTransaction(new EventRegistry),
            $this->authority(),
            new HmacDeploymentSecretVerifier,
        );
    }

    private function staging(): ProtectedInstallationStaging
    {
        return new ProtectedInstallationStaging(
            new DomainTransactionBoundary(new ExecutionTransaction(new EventRegistry)),
            $this->authority(),
            new ExecutionTransaction(new EventRegistry),
        );
    }

    /** @return array{0: InstallationInput, 1: string} */
    private function input(CanonicalIdentifier $target): array
    {
        $owner = CanonicalIdentifier::generate();
        DB::table('owner_masters')->insert([
            'id' => $owner->value, 'owner_type' => 'individual', 'official_name' => 'Synthetic isolated owner',
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $account = CanonicalIdentifier::generate();

        return [new InstallationInput(
            $target,
            CanonicalIngress::fromVerifiedMapping('cbmsys.in', 'cbmsys.in', 'platform', 4),
            'authorized-console', 'Legal name', 'Private Limited', 'Trading name', 'verified-association',
            [$owner], $account, 'owner@example.test', 'both_required',
        ), $account->value];
    }

    private function admission(ProtectedInstallationFinalizationReadiness $readiness): ProtectedInstallationFinalizationAdmission
    {
        return new ProtectedInstallationFinalizationAdmission(
            new DomainTransactionBoundary(new ExecutionTransaction(new EventRegistry)),
            $this->authority(),
            new ExecutionTransaction(new EventRegistry),
            $readiness,
        );
    }

    /** @return array{0: InstallationStagingPlan, 1: InstallationStagingReconciliation} */
    private function stagedPlan(): array
    {
        $target = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($target, 'operator-1', 'authorized isolated test', 'request-readiness-validator', $key);
        $verification = $this->attempt()->verify($target, 'operator-1', $attempt->secret, $key);
        [$input] = $this->input($target);
        $plan = $this->staging()->prepare($input, $verification);

        return [$plan, $this->staging()->reconcile($plan, $verification)];
    }

    private function evidence(
        InstallationStagingPlan $plan,
        InstallationStagingReconciliation $reconciliation,
        ?InstallationReadinessEvidenceState $database = null,
        ?CanonicalIdentifier $target = null,
        ?string $operatorReference = null,
    ): ProtectedInstallationReadinessEvidence {
        return new ProtectedInstallationReadinessEvidence(
            $target ?? $plan->target,
            $plan->generation,
            $operatorReference ?? $plan->operatorReference,
            $plan->ingress,
            $plan->owners,
            $plan->accountSubject,
            $plan->email,
            $plan->credentialMode,
            $database ?? InstallationReadinessEvidenceState::Verified,
            InstallationReadinessEvidenceState::Verified,
            InstallationReadinessEvidenceState::Verified,
            InstallationReadinessEvidenceState::Verified,
            InstallationReadinessEvidenceState::Verified,
            InstallationReadinessEvidenceState::Verified,
            InstallationReadinessEvidenceState::Verified,
            InstallationReadinessEvidenceState::Verified,
            InstallationReadinessEvidenceState::Verified,
            InstallationReadinessEvidenceState::Verified,
            InstallationReadinessEvidenceState::Verified,
            CarbonImmutable::now()->addMinutes(5),
            'isolated-db-readiness-v1',
            'isolated-secret-manager-v1',
            'isolated-provider-route-v1',
            'isolated-sender-v1',
            'isolated-config-v1',
            'protected-installation-owner-verification',
        );
    }

    private function validatingReadiness(
        ProtectedInstallationReadinessEvidence $evidence,
        ?Closure $beforeReturn = null,
    ): ProtectedInstallationFinalizationReadiness {
        $provider = new class($evidence, $beforeReturn) implements ProtectedInstallationReadinessEvidenceProvider
        {
            public function __construct(
                private readonly ProtectedInstallationReadinessEvidence $evidence,
                private readonly ?Closure $beforeReturn,
            ) {}

            public function collect(
                InstallationStagingPlan $plan,
                InstallationStagingReconciliation $reconciliation,
            ): ProtectedInstallationReadinessEvidence {
                if ($this->beforeReturn !== null) {
                    ($this->beforeReturn)();
                }

                return $this->evidence;
            }
        };

        return new ValidatingProtectedInstallationFinalizationReadiness($provider);
    }

    public function test_admits_only_the_exact_reconciled_attempt_without_installing_or_serving(): void
    {
        $target = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($target, 'operator-1', 'authorized isolated test', 'request-finalize', $key);
        $verification = $this->attempt()->verify($target, 'operator-1', $attempt->secret, $key);
        [$input] = $this->input($target);
        $plan = $this->staging()->prepare($input, $verification);
        $reconciliation = $this->staging()->reconcile($plan, $verification);
        $readiness = new class implements ProtectedInstallationFinalizationReadiness
        {
            public int $calls = 0;

            public function assertReady(
                InstallationStagingPlan $plan,
                InstallationStagingReconciliation $reconciliation,
            ): void {
                $this->calls++;
            }
        };

        $admission = $this->admission($readiness)->admit(
            $plan, $reconciliation, 'Confirm exact protected installation target', 'finalization-request-1',
        );

        self::assertInstanceOf(InstallationFinalizationAdmission::class, $admission);
        self::assertSame($target->value, $admission->target->value);
        self::assertSame($plan->secretId, $admission->secretId);
        self::assertSame($plan->inputFingerprint, $admission->inputFingerprint);
        self::assertSame(1, $readiness->calls);
        self::assertSame('preparing', DB::table('installation_controls')->where('target_id', $target->value)->value('state'));
        self::assertSame('issued', DB::table('deployment_secrets')->where('id', $plan->secretId)->value('state'));
        self::assertSame(0, DB::table('main_portal_identity')->count());
        self::assertSame(1, DB::table('mandatory_audit')->where('event', 'installation.finalization-admit')->count());
        $facts = json_decode((string) DB::table('mandatory_audit')->where('event', 'installation.finalization-admit')->value('facts'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(false, $facts['serving']);
        self::assertArrayNotHasKey('confirmation', $facts);
    }

    public function test_identical_admission_replays_its_non_secret_evidence_without_a_second_audit(): void
    {
        $target = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($target, 'operator-1', 'authorized isolated test', 'request-replay', $key);
        $verification = $this->attempt()->verify($target, 'operator-1', $attempt->secret, $key);
        [$input] = $this->input($target);
        $plan = $this->staging()->prepare($input, $verification);
        $reconciliation = $this->staging()->reconcile($plan, $verification);
        $readiness = new class implements ProtectedInstallationFinalizationReadiness
        {
            public int $calls = 0;

            public function assertReady(
                InstallationStagingPlan $plan,
                InstallationStagingReconciliation $reconciliation,
            ): void {
                $this->calls++;
            }
        };
        $service = $this->admission($readiness);

        $first = $service->admit($plan, $reconciliation, 'Confirm exact protected installation target', 'finalization-request-replay');
        $second = $service->admit($plan, $reconciliation, 'Confirm exact protected installation target', 'finalization-request-replay');

        self::assertSame($first->confirmationFingerprint, $second->confirmationFingerprint);
        self::assertSame($first->inputFingerprint, $second->inputFingerprint);
        self::assertSame(1, $readiness->calls);
        self::assertSame(1, DB::table('mandatory_audit')->where('event', 'installation.finalization-admit')->count());
    }

    public function test_mismatched_reconciliation_never_reaches_the_readiness_provider(): void
    {
        $target = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($target, 'operator-1', 'authorized isolated test', 'request-binding', $key);
        $verification = $this->attempt()->verify($target, 'operator-1', $attempt->secret, $key);
        [$input] = $this->input($target);
        $plan = $this->staging()->prepare($input, $verification);
        $reconciliation = new InstallationStagingReconciliation(
            CanonicalIdentifier::generate(), $plan->secretId, $plan->generation, $plan->inputFingerprint, now()->toImmutable(),
        );
        $readiness = new class implements ProtectedInstallationFinalizationReadiness
        {
            public function assertReady(
                InstallationStagingPlan $plan,
                InstallationStagingReconciliation $reconciliation,
            ): void {
                throw new InvalidArgumentException('Readiness must not be reached.');
            }
        };

        $this->expectExceptionMessage('Installation finalization binding mismatch.');
        $this->admission($readiness)->admit($plan, $reconciliation, 'Confirm exact protected installation target', 'finalization-request-binding');
    }

    public function test_readiness_failure_keeps_the_secret_issued_and_does_not_create_installation_records(): void
    {
        $target = CanonicalIdentifier::generate();
        $key = random_bytes(32);
        $attempt = $this->attempt()->begin($target, 'operator-1', 'authorized isolated test', 'request-readiness', $key);
        $verification = $this->attempt()->verify($target, 'operator-1', $attempt->secret, $key);
        [$input] = $this->input($target);
        $plan = $this->staging()->prepare($input, $verification);
        $reconciliation = $this->staging()->reconcile($plan, $verification);
        $readiness = new class implements ProtectedInstallationFinalizationReadiness
        {
            public function assertReady(
                InstallationStagingPlan $plan,
                InstallationStagingReconciliation $reconciliation,
            ): void {
                throw new InvalidArgumentException('Required protected proof is unavailable.');
            }
        };

        $this->expectExceptionMessage('Required protected proof is unavailable.');
        try {
            $this->admission($readiness)->admit($plan, $reconciliation, 'Confirm exact protected installation target', 'finalization-request-readiness');
        } finally {
            self::assertSame('issued', DB::table('deployment_secrets')->where('id', $plan->secretId)->value('state'));
            self::assertSame('preparing', DB::table('installation_controls')->where('target_id', $target->value)->value('state'));
            self::assertSame(0, DB::table('main_portal_identity')->count());
        }
    }

    public function test_typed_readiness_evidence_admits_only_the_exact_isolated_database_state(): void
    {
        [$plan, $reconciliation] = $this->stagedPlan();
        $evidence = $this->evidence($plan, $reconciliation);

        $admission = $this->admission($this->validatingReadiness($evidence))->admit(
            $plan, $reconciliation, 'Confirm exact protected installation target', 'finalization-readiness-valid',
        );

        self::assertSame($plan->target->value, $admission->target->value);
        self::assertSame('preparing', DB::table('installation_controls')->where('target_id', $plan->target->value)->value('state'));
        self::assertSame('issued', DB::table('deployment_secrets')->where('id', $plan->secretId)->value('state'));
        self::assertSame(0, DB::table('main_portal_identity')->count());
    }

    public function test_readiness_validator_rejects_mismatched_target_and_operator_evidence(): void
    {
        [$plan, $reconciliation] = $this->stagedPlan();

        foreach ([
            $this->evidence($plan, $reconciliation, target: CanonicalIdentifier::generate()),
            $this->evidence($plan, $reconciliation, operatorReference: 'different-operator'),
        ] as $evidence) {
            try {
                $this->admission($this->validatingReadiness($evidence))->admit(
                    $plan, $reconciliation, 'Confirm exact protected installation target', 'finalization-readiness-binding-'.random_int(1, 100000),
                );
                self::fail('Mismatched readiness evidence was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Protected installation readiness binding is unavailable.', $exception->getMessage());
            }
        }

        self::assertSame('issued', DB::table('deployment_secrets')->where('id', $plan->secretId)->value('state'));
        self::assertSame(0, DB::table('main_portal_identity')->count());
    }

    public function test_readiness_validator_rejects_stale_or_unverified_evidence_without_side_effects(): void
    {
        [$plan, $reconciliation] = $this->stagedPlan();
        $evidence = $this->evidence($plan, $reconciliation, database: InstallationReadinessEvidenceState::Stale);

        $this->expectExceptionMessage('Protected installation readiness evidence is incomplete.');
        try {
            $this->admission($this->validatingReadiness($evidence))->admit(
                $plan, $reconciliation, 'Confirm exact protected installation target', 'finalization-readiness-state',
            );
        } finally {
            self::assertSame('issued', DB::table('deployment_secrets')->where('id', $plan->secretId)->value('state'));
            self::assertSame('preparing', DB::table('installation_controls')->where('target_id', $plan->target->value)->value('state'));
            self::assertSame(0, DB::table('main_portal_identity')->count());
        }
    }

    public function test_readiness_validator_rechecks_database_facts_after_evidence_collection(): void
    {
        [$plan, $reconciliation] = $this->stagedPlan();
        $evidence = $this->evidence($plan, $reconciliation);

        $this->expectExceptionMessage('Protected installation readiness database facts are unavailable.');
        $this->admission($this->validatingReadiness($evidence, function () use ($plan): void {
            DB::table('user_masters')->insert([
                'id' => $plan->accountSubject->value,
                'email' => $plan->email,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }))->admit(
            $plan, $reconciliation, 'Confirm exact protected installation target', 'finalization-readiness-db-conflict',
        );
    }
}
