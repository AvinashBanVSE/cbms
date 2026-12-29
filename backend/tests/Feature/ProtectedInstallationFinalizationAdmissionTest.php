<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\ProtectedRoleIdentity;
use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\DomainTransactionBoundary;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Installation\DatabaseInstallationOwnerCredentialMaterialProvider;
use App\Application\Installation\HmacDeploymentSecretVerifier;
use App\Application\Installation\InstallationFinalizationAdmission;
use App\Application\Installation\InstallationInput;
use App\Application\Installation\InstallationReadinessEvidenceState;
use App\Application\Installation\InstallationStagingPlan;
use App\Application\Installation\InstallationStagingReconciliation;
use App\Application\Installation\ProtectedConsoleAuthority;
use App\Application\Installation\ProtectedConsolePurpose;
use App\Application\Installation\ProtectedInstallationAttempt;
use App\Application\Installation\ProtectedInstallationBoundary;
use App\Application\Installation\ProtectedInstallationCommitResult;
use App\Application\Installation\ProtectedInstallationCredentialMaterial;
use App\Application\Installation\ProtectedInstallationCredentialMaterialProvider;
use App\Application\Installation\ProtectedInstallationFinalizationAdmission;
use App\Application\Installation\ProtectedInstallationFinalizationReadiness;
use App\Application\Installation\ProtectedInstallationFinalizationWriter;
use App\Application\Installation\ProtectedInstallationReadinessEvidence;
use App\Application\Installation\ProtectedInstallationReadinessEvidenceProvider;
use App\Application\Installation\ProtectedInstallationStaging;
use App\Application\Installation\ProtectedOwnerHandover;
use App\Application\Installation\ValidatingProtectedInstallationFinalizationReadiness;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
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

    private function evidenceVariant(InstallationStagingPlan $plan, string $variant): ProtectedInstallationReadinessEvidence
    {
        $target = $plan->target;
        $ingress = $plan->ingress;
        $owners = $plan->owners;
        $account = $plan->accountSubject;
        $email = $plan->email;
        $credentialMode = $plan->credentialMode;
        $states = array_fill_keys([
            'database', 'secretManagement', 'ownerIdentity', 'accountBinding', 'emailVerification',
            'credentialEstablishment', 'mfaEnrollment', 'providerRoute', 'configuration', 'recovery', 'audit',
            'sender',
        ], InstallationReadinessEvidenceState::Verified);
        $validUntil = CarbonImmutable::now()->addMinutes(5);

        match ($variant) {
            'ingress' => $ingress = CanonicalIngress::fromVerifiedMapping('other.cbmsys.in', 'other.cbmsys.in', 'platform', 4),
            'owners' => $owners = [CanonicalIdentifier::generate()],
            'account' => $account = CanonicalIdentifier::generate(),
            'email' => $email = 'different-owner@example.test',
            'credential' => $credentialMode = 'otp',
            'expired' => $validUntil = CarbonImmutable::now()->subSecond(),
            default => $states[$variant] = InstallationReadinessEvidenceState::Unavailable,
        };

        return new ProtectedInstallationReadinessEvidence(
            $target,
            $plan->generation,
            $plan->operatorReference,
            $ingress,
            $owners,
            $account,
            $email,
            $credentialMode,
            $states['database'],
            $states['secretManagement'],
            $states['ownerIdentity'],
            $states['accountBinding'],
            $states['emailVerification'],
            $states['credentialEstablishment'],
            $states['mfaEnrollment'],
            $states['providerRoute'],
            $states['sender'],
            $states['configuration'],
            $states['recovery'],
            $states['audit'],
            $validUntil,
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

    /** @return array<string, mixed> */
    private function auditFacts(string $event, ?string $contextKey = null): array
    {
        $query = DB::table('mandatory_audit')->where('event', $event);
        if ($contextKey !== null) {
            $query->where('context_key', $contextKey);
        }
        $facts = $query->value('facts');
        if (! is_string($facts)) {
            throw new InvalidArgumentException('Audit facts unavailable.');
        }
        $decoded = json_decode($facts, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($decoded)) {
            throw new InvalidArgumentException('Audit facts unavailable.');
        }
        $factsByName = [];
        foreach ($decoded as $key => $value) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Audit facts unavailable.');
            }
            $factsByName[$key] = $value;
        }

        return $factsByName;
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
        $facts = $this->auditFacts('installation.finalization-admit');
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

        $changed = new InstallationStagingPlan(
            $plan->target, $plan->secretId, $plan->generation, $plan->operatorReference,
            $plan->ingress, $plan->operatorAuthorization, $plan->legalName, $plan->legalForm,
            $plan->professionalName, $plan->professionalAssociationReference, $plan->owners,
            $plan->accountSubject, 'changed-'.$plan->email, $plan->credentialMode, $plan->inputFingerprint,
        );
        try {
            $service->admit($changed, $reconciliation, 'Confirm exact protected installation target', 'finalization-request-replay');
            self::fail('Changed installation plan accepted on replay.');
        } catch (InvalidArgumentException $error) {
            self::assertSame('Installation finalization binding mismatch.', $error->getMessage());
        }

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

    public function test_readiness_validator_rejects_each_remaining_exact_binding_dimension(): void
    {
        foreach (['ingress', 'owners', 'account', 'email', 'credential'] as $variant) {
            [$plan, $reconciliation] = $this->stagedPlan();

            try {
                $this->admission($this->validatingReadiness($this->evidenceVariant($plan, $variant)))->admit(
                    $plan,
                    $reconciliation,
                    'Confirm exact protected installation target',
                    'finalization-readiness-'.$variant,
                );
                self::fail('Mismatched readiness binding was accepted: '.$variant);
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Protected installation readiness binding is unavailable.', $exception->getMessage());
            }
        }
    }

    public function test_readiness_validator_rejects_each_unverified_dimension_and_expired_evidence(): void
    {
        foreach ([
            'database', 'secretManagement', 'ownerIdentity', 'accountBinding', 'emailVerification',
            'credentialEstablishment', 'mfaEnrollment', 'providerRoute', 'sender', 'configuration', 'recovery', 'audit',
        ] as $variant) {
            [$plan, $reconciliation] = $this->stagedPlan();

            try {
                $this->admission($this->validatingReadiness($this->evidenceVariant($plan, $variant)))->admit(
                    $plan,
                    $reconciliation,
                    'Confirm exact protected installation target',
                    'finalization-readiness-state-'.$variant,
                );
                self::fail('Unverified readiness dimension was accepted: '.$variant);
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Protected installation readiness evidence is incomplete.', $exception->getMessage());
            }
        }

        [$plan, $reconciliation] = $this->stagedPlan();
        $this->expectExceptionMessage('Protected installation readiness evidence is stale.');
        $this->admission($this->validatingReadiness($this->evidenceVariant($plan, 'expired')))->admit(
            $plan,
            $reconciliation,
            'Confirm exact protected installation target',
            'finalization-readiness-expired',
        );
    }

    public function test_admitted_readiness_commits_one_isolated_atomic_installation_without_serving(): void
    {
        [$plan, $reconciliation] = $this->stagedPlan();
        $readiness = $this->validatingReadiness($this->evidence($plan, $reconciliation));
        $admission = $this->admission($readiness)->admit(
            $plan, $reconciliation, 'Confirm exact protected installation target', 'finalization-commit',
        );
        $material = new ProtectedInstallationCredentialMaterial(
            $plan->target,
            $plan->generation,
            $plan->accountSubject,
            password_hash('Isolated-Owner-Password-42!', PASSWORD_ARGON2ID),
            CarbonImmutable::now()->subSecond(),
            Crypt::encryptString(random_bytes(20)),
            intdiv(CarbonImmutable::now()->getTimestamp(), 30),
            CarbonImmutable::now()->subSecond(),
        );
        $provider = new class($material) implements ProtectedInstallationCredentialMaterialProvider
        {
            public function __construct(private readonly ProtectedInstallationCredentialMaterial $material) {}

            public function material(
                InstallationStagingPlan $plan,
                InstallationFinalizationAdmission $admission,
            ): ProtectedInstallationCredentialMaterial {
                return $this->material;
            }
        };
        $writer = new ProtectedInstallationFinalizationWriter(
            new DomainTransactionBoundary(new ExecutionTransaction(new EventRegistry)),
            $this->authority(),
            new ExecutionTransaction(new EventRegistry),
            $readiness,
            $provider,
        );

        $result = $writer->commit($plan, $reconciliation, $admission, 'finalization-commit-write');

        self::assertInstanceOf(ProtectedInstallationCommitResult::class, $result);
        self::assertSame('installed', DB::table('installation_controls')->where('target_id', $plan->target->value)->value('state'));
        self::assertSame('consumed', DB::table('deployment_secrets')->where('id', $plan->secretId)->value('state'));
        self::assertSame($result->portal->value, DB::table('main_portal_identity')->where('target_id', $plan->target->value)->value('id'));
        self::assertSame($result->account->value, DB::table('protected_root_identity')->where('portal_id', $result->portal->value)->value('account_id'));
        $root = ProtectedRoleIdentity::current($result->portal, $result->account);
        self::assertNotNull($root);
        self::assertSame($result->protectedRole->value, $root->role->value);
        self::assertSame($result->protectedAssignment->value, $root->assignment->value);
        self::assertSame('Active', DB::table('user_masters')->where('id', $result->account->value)->value('state'));
        self::assertSame(true, DB::table('user_masters')->where('id', $result->account->value)->value('email_verified'));
        self::assertSame(0, DB::table('account_session_identities')->where('user_id', $result->account->value)->count());
        self::assertSame(1, DB::table('mandatory_audit')->where('event', 'installation.finalize')->where('context_key', $plan->target->value)->count());
        $facts = $this->auditFacts('installation.finalize', $plan->target->value);
        self::assertSame(false, $facts['serving']);
        self::assertSame($result->userCode, $facts['user_code']);

        $handoverAuthority = new class implements ProtectedConsoleAuthority
        {
            public function assertAuthorized(CanonicalIdentifier $target, ProtectedConsolePurpose $purpose): void
            {
                if (! in_array($purpose, [
                    ProtectedConsolePurpose::MainPortalInstallation,
                    ProtectedConsolePurpose::ProtectedOwnerCodeHandover,
                ], true)) {
                    throw new InvalidArgumentException('Protected installation authority unavailable.');
                }
            }
        };
        $handover = new class implements ProtectedOwnerHandover
        {
            public int $disclosures = 0;

            public function assertVerifiedSubject(CanonicalIdentifier $target, CanonicalIdentifier $account): void {}

            public function recordAuthorizedDisclosure(CanonicalIdentifier $target, CanonicalIdentifier $account): void
            {
                $this->disclosures++;
            }
        };
        $boundary = new ProtectedInstallationBoundary(
            new DomainTransactionBoundary(new ExecutionTransaction(new EventRegistry)),
            $handoverAuthority,
        );

        self::assertSame($result->userCode, $boundary->committedOwnerCode($result->target, $result->account, $handover));
        self::assertSame(1, $handover->disclosures);
        try {
            $boundary->committedOwnerCode($result->target, CanonicalIdentifier::generate(), $handover);
            self::fail('A foreign account received the committed Owner Code.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Handover unavailable.', $exception->getMessage());
        }

        $replay = $writer->commit($plan, $reconciliation, $admission, 'finalization-commit-write');

        self::assertSame($result->portal->value, $replay->portal->value);
        self::assertSame($result->account->value, $replay->account->value);
        self::assertSame($result->userCode, $replay->userCode);
        self::assertSame(1, DB::table('main_portal_identity')->where('target_id', $plan->target->value)->count());
        self::assertSame(1, DB::table('mandatory_audit')->where('event', 'installation.finalize')->where('context_key', $plan->target->value)->count());
    }

    public function test_invalid_credential_material_rolls_back_the_atomic_installation(): void
    {
        [$plan, $reconciliation] = $this->stagedPlan();
        $readiness = $this->validatingReadiness($this->evidence($plan, $reconciliation));
        $admission = $this->admission($readiness)->admit(
            $plan, $reconciliation, 'Confirm exact protected installation target', 'finalization-rollback',
        );
        $material = new ProtectedInstallationCredentialMaterial(
            $plan->target,
            $plan->generation,
            $plan->accountSubject,
            password_hash('Isolated-Owner-Password-42!', PASSWORD_ARGON2ID),
            CarbonImmutable::now()->subSecond(), 'not-a-ciphertext', 1, CarbonImmutable::now()->subSecond(),
        );
        $provider = new class($material) implements ProtectedInstallationCredentialMaterialProvider
        {
            public function __construct(private readonly ProtectedInstallationCredentialMaterial $material) {}

            public function material(
                InstallationStagingPlan $plan,
                InstallationFinalizationAdmission $admission,
            ): ProtectedInstallationCredentialMaterial {
                return $this->material;
            }
        };
        $writer = new ProtectedInstallationFinalizationWriter(
            new DomainTransactionBoundary(new ExecutionTransaction(new EventRegistry)),
            $this->authority(),
            new ExecutionTransaction(new EventRegistry),
            $readiness,
            $provider,
        );

        $this->expectExceptionMessage('Protected installation authenticator is unavailable.');
        try {
            $writer->commit($plan, $reconciliation, $admission, 'finalization-rollback-write');
        } finally {
            self::assertSame('preparing', DB::table('installation_controls')->where('target_id', $plan->target->value)->value('state'));
            self::assertSame('issued', DB::table('deployment_secrets')->where('id', $plan->secretId)->value('state'));
            self::assertSame(0, DB::table('main_portal_identity')->where('target_id', $plan->target->value)->count());
            self::assertSame(0, DB::table('protected_root_identity')->where('account_id', $plan->accountSubject->value)->count());
            self::assertSame(0, DB::table('user_masters')->where('id', $plan->accountSubject->value)->count());
        }
    }

    public function test_credential_material_must_bind_to_the_exact_installation_plan(): void
    {
        [$plan, $reconciliation] = $this->stagedPlan();
        $readiness = $this->validatingReadiness($this->evidence($plan, $reconciliation));
        $admission = $this->admission($readiness)->admit(
            $plan, $reconciliation, 'Confirm exact protected installation target', 'finalization-binding',
        );
        $material = new ProtectedInstallationCredentialMaterial(
            CanonicalIdentifier::generate(),
            $plan->generation,
            $plan->accountSubject,
            password_hash('Isolated-Owner-Password-42!', PASSWORD_ARGON2ID),
            CarbonImmutable::now()->subSecond(),
            Crypt::encryptString(random_bytes(20)),
            intdiv(CarbonImmutable::now()->getTimestamp(), 30),
            CarbonImmutable::now()->subSecond(),
        );
        $provider = new class($material) implements ProtectedInstallationCredentialMaterialProvider
        {
            public function __construct(private readonly ProtectedInstallationCredentialMaterial $material) {}

            public function material(
                InstallationStagingPlan $plan,
                InstallationFinalizationAdmission $admission,
            ): ProtectedInstallationCredentialMaterial {
                return $this->material;
            }
        };
        $writer = new ProtectedInstallationFinalizationWriter(
            new DomainTransactionBoundary(new ExecutionTransaction(new EventRegistry)),
            $this->authority(),
            new ExecutionTransaction(new EventRegistry),
            $readiness,
            $provider,
        );

        $this->expectExceptionMessage('Protected installation credential material binding is unavailable.');
        try {
            $writer->commit($plan, $reconciliation, $admission, 'finalization-binding-write');
        } finally {
            self::assertSame('preparing', DB::table('installation_controls')->where('target_id', $plan->target->value)->value('state'));
            self::assertSame('issued', DB::table('deployment_secrets')->where('id', $plan->secretId)->value('state'));
            self::assertSame(0, DB::table('main_portal_identity')->where('target_id', $plan->target->value)->count());
            self::assertSame(0, DB::table('user_masters')->where('id', $plan->accountSubject->value)->count());
        }
    }

    public function test_writer_revalidates_readiness_after_admission_before_writing(): void
    {
        [$plan, $reconciliation] = $this->stagedPlan();
        $calls = 0;
        $readiness = $this->validatingReadiness($this->evidence($plan, $reconciliation), function () use (&$calls, $plan): void {
            $calls++;
            if ($calls === 2) {
                DB::table('user_masters')->insert([
                    'id' => $plan->accountSubject->value,
                    'email' => $plan->email,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
        $admission = $this->admission($readiness)->admit(
            $plan, $reconciliation, 'Confirm exact protected installation target', 'finalization-recheck',
        );
        $material = new ProtectedInstallationCredentialMaterial(
            $plan->target,
            $plan->generation,
            $plan->accountSubject,
            password_hash('Isolated-Owner-Password-42!', PASSWORD_ARGON2ID),
            CarbonImmutable::now()->subSecond(),
            Crypt::encryptString(random_bytes(20)),
            intdiv(CarbonImmutable::now()->getTimestamp(), 30),
            CarbonImmutable::now()->subSecond(),
        );
        $provider = new class($material) implements ProtectedInstallationCredentialMaterialProvider
        {
            public function __construct(private readonly ProtectedInstallationCredentialMaterial $material) {}

            public function material(
                InstallationStagingPlan $plan,
                InstallationFinalizationAdmission $admission,
            ): ProtectedInstallationCredentialMaterial {
                return $this->material;
            }
        };
        $writer = new ProtectedInstallationFinalizationWriter(
            new DomainTransactionBoundary(new ExecutionTransaction(new EventRegistry)),
            $this->authority(),
            new ExecutionTransaction(new EventRegistry),
            $readiness,
            $provider,
        );

        try {
            $writer->commit($plan, $reconciliation, $admission, 'finalization-recheck-write');
            self::fail('Readiness changed after admission but installation was written.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Protected installation readiness database facts are unavailable.', $exception->getMessage());
        }

        self::assertSame(2, $calls);
        self::assertSame('preparing', DB::table('installation_controls')->where('target_id', $plan->target->value)->value('state'));
        self::assertSame('issued', DB::table('deployment_secrets')->where('id', $plan->secretId)->value('state'));
        self::assertSame(0, DB::table('main_portal_identity')->where('target_id', $plan->target->value)->count());
        self::assertSame(0, DB::table('user_masters')->where('id', $plan->accountSubject->value)->count());
    }

    public function test_credential_material_rejects_a_future_totp_step(): void
    {
        $this->expectExceptionMessage('Protected installation credential material is unavailable.');

        new ProtectedInstallationCredentialMaterial(
            CanonicalIdentifier::generate(),
            1,
            CanonicalIdentifier::generate(),
            password_hash('Isolated-Owner-Password-42!', PASSWORD_ARGON2ID),
            CarbonImmutable::now()->subSecond(),
            Crypt::encryptString(random_bytes(20)),
            intdiv(CarbonImmutable::now()->getTimestamp(), 30) + 1,
            CarbonImmutable::now()->subSecond(),
        );
    }

    public function test_database_credential_material_provider_reads_complete_bound_owner_setup(): void
    {
        [$plan] = $this->stagedPlan();
        $passwordHash = password_hash('Isolated-Owner-Password-42!', PASSWORD_ARGON2ID);
        $seedCiphertext = Crypt::encryptString(random_bytes(20));
        $this->insertCredentialSetup($plan, [
            'password_ciphertext' => Crypt::encryptString($passwordHash),
            'password_established_at' => now()->subSecond(),
            'seed_ciphertext' => $seedCiphertext,
            'verified_step' => intdiv(CarbonImmutable::now()->getTimestamp(), 30),
            'totp_enrolled_at' => now()->subSecond(),
        ]);
        $admittedAt = CarbonImmutable::now()->subSecond();
        $admission = new InstallationFinalizationAdmission(
            $plan->target,
            $plan->secretId,
            $plan->generation,
            $plan->inputFingerprint,
            hash('sha256', 'confirm'),
            $admittedAt,
        );

        $material = (new DatabaseInstallationOwnerCredentialMaterialProvider)->material($plan, $admission);

        self::assertSame($plan->target->value, $material->target->value);
        self::assertSame($plan->generation, $material->generation);
        self::assertSame($plan->accountSubject->value, $material->account->value);
        self::assertSame($passwordHash, $material->passwordHash);
        self::assertSame($seedCiphertext, $material->encryptedTotpSecret);
        self::assertSame($admission->generation, $material->generation);
    }

    public function test_database_credential_material_provider_rejects_incomplete_owner_setup(): void
    {
        [$plan] = $this->stagedPlan();
        $this->insertCredentialSetup($plan, [
            'password_ciphertext' => null,
            'password_established_at' => null,
            'seed_ciphertext' => null,
            'verified_step' => null,
            'totp_enrolled_at' => null,
        ]);
        $admission = $this->credentialAdmission($plan);

        $this->expectExceptionMessage('Protected credential setup is incomplete.');
        (new DatabaseInstallationOwnerCredentialMaterialProvider)->material($plan, $admission);
    }

    public function test_database_credential_material_provider_rejects_wrong_admission_binding(): void
    {
        [$plan] = $this->stagedPlan();
        $admission = new InstallationFinalizationAdmission(
            CanonicalIdentifier::generate(),
            $plan->secretId,
            $plan->generation,
            $plan->inputFingerprint,
            hash('sha256', 'confirm'),
            CarbonImmutable::now()->subSecond(),
        );

        $this->expectExceptionMessage('Protected credential material binding is unavailable.');
        (new DatabaseInstallationOwnerCredentialMaterialProvider)->material($plan, $admission);
    }

    private function credentialAdmission(InstallationStagingPlan $plan): InstallationFinalizationAdmission
    {
        return new InstallationFinalizationAdmission(
            $plan->target,
            $plan->secretId,
            $plan->generation,
            $plan->inputFingerprint,
            hash('sha256', 'confirm'),
            CarbonImmutable::now()->subSecond(),
        );
    }

    /** @param array<string,mixed> $overrides */
    private function insertCredentialSetup(InstallationStagingPlan $plan, array $overrides = []): void
    {
        $now = now()->subSecond();
        DB::table('installation_owner_setups')->insert(array_replace([
            'id' => CanonicalIdentifier::generate()->value,
            'target_id' => $plan->target->value,
            'secret_id' => $plan->secretId,
            'generation' => $plan->generation,
            'account_id' => $plan->accountSubject->value,
            'fingerprint' => $plan->inputFingerprint,
            'mode' => $plan->credentialMode,
            'email_verified_at' => $now,
            'temporary_verified_at' => $now,
            'otp_verified_at' => $now,
            'expires_at' => now()->addMinutes(5),
            'created_at' => $now,
        ], $overrides));
    }
}
