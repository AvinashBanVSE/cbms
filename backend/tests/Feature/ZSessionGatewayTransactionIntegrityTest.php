<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\AccountIdentity\InitialAccount;
use App\Application\Approval\ApprovalDecision;
use App\Application\Approval\ApprovalOperationRegistry;
use App\Application\Approval\ApprovalPolicyResolver;
use App\Application\Approval\ApprovalRequestInput;
use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Approval\ApprovalReviewerSelectors;
use App\Application\Approval\ApprovalSecureError;
use App\Application\Approval\ApprovalService;
use App\Application\Approval\ExecutionEvidence;
use App\Application\Approval\UncertainExecution;
use App\Application\Authorization\AdministrativeLockout;
use App\Application\Authorization\AdministrativePathGuard;
use App\Application\Authorization\AdministrativePathReadiness;
use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\AuthorizationCatalogue;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Authorization\GovernanceGateway;
use App\Application\Authorization\RoleChangeAuthority;
use App\Application\Authorization\RoleCommand;
use App\Application\Authorization\RoleOwner;
use App\Application\Communication\ChannelDispatchAdmissionFence;
use App\Application\Configuration\ConfigurationApprovalGateway;
use App\Application\Configuration\ConfigurationCommand;
use App\Application\Configuration\DatabaseConfigurationFreshProof;
use App\Application\Configuration\DatabaseConfigurationSafeguards;
use App\Application\Configuration\SecurityPolicyChange;
use App\Application\Configuration\SecurityPolicyOperation;
use App\Application\Configuration\SecurityPolicyWriter;
use App\Application\Configuration\SecuritySettings;
use App\Application\Configuration\SessionPolicyChange;
use App\Application\Configuration\SessionPolicyOperation;
use App\Application\Configuration\SessionPolicyWriter;
use App\Application\Configuration\SessionSettings;
use App\Application\DataProtection\AuthenticatedDataProtectionChange;
use App\Application\DataProtection\ClearanceManagementCeilings;
use App\Application\DataProtection\DatabaseClearanceResolver;
use App\Application\DataProtection\DatabaseEffectiveClassificationResolver;
use App\Application\DataProtection\DataProtectionAccess;
use App\Application\DataProtection\ProtectionCommand;
use App\Application\DataProtection\SensitiveClearanceGovernance;
use App\Application\Execution\AttemptReconciler;
use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\DomainTransactionBoundary;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Execution\InitializationSynchronization;
use App\Application\Execution\OperationRegistry;
use App\Application\Execution\TrustedContext;
use App\Application\Provisioning\AtomicCreationContract;
use App\Application\Provisioning\AuthenticatedCreation;
use App\Application\Provisioning\CreationCapacity;
use App\Application\Provisioning\CreationPlan;
use App\Application\Provisioning\CreationPrerequisites;
use App\Application\Provisioning\StructuralRecordValidator;
use App\Application\Security\AdministrativeRecoveryPurpose;
use App\Application\Security\AdministrativeSessionOperations;
use App\Application\Security\DatabaseSessionAdministrationSafeguards;
use App\Application\Security\DeliveredOtp;
use App\Application\Security\MandatoryMfaPolicyResolver;
use App\Application\Security\RecoveryCommand;
use App\Application\Security\RecoveryEvents;
use App\Application\Security\RecoveryGateway;
use App\Application\Security\RestrictedProofs;
use App\Application\Security\SecretVerifier;
use App\Application\Security\SessionAdministrationApprovalContext;
use App\Application\Security\SessionAdministrationApprovalGateway;
use App\Application\Security\SessionAdministrationApprovalOperation;
use App\Application\Security\SessionAdministrationEventCapture;
use App\Application\Security\SessionAdministrationExecutionBinding;
use App\Application\Security\SessionAdministrationHistory;
use App\Application\Security\SessionAdministrationIntent;
use App\Application\Security\SessionAdministrationOperation;
use App\Application\Security\SessionAdministrationProof;
use App\Application\Security\SessionAdministrationReviewerBinding;
use App\Application\Security\SessionAdministrationReviewerCandidates;
use App\Application\Security\SessionAdministrationSafeguards;
use App\Application\Security\SessionAdministrationTarget;
use App\Application\Security\SessionBinding;
use App\Application\Security\SessionBindingProvider;
use App\Application\Security\SessionLedger;
use App\Application\Security\SessionPolicy;
use App\Application\Security\SetupSessionValidityResolver;
use App\Application\Security\TotpAuthenticator;
use App\Application\Security\TotpChallengePolicyResolver;
use App\Domain\BusinessIdentity\BusinessKind;
use App\Shared\Configuration\TypedConfiguration;
use App\Shared\DataGovernance\ClearanceBoundary;
use App\Shared\DataGovernance\FoundationDataElements;
use App\Shared\DataGovernance\SensitiveClearanceGrant;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class ZSessionGatewayTransactionIntegrityTest extends TestCase implements AuthorityChangeGuard, RoleChangeAuthority, SessionBindingProvider
{
    use DatabaseTransactions;

    private const SECRET = 'committed-gateway-session-secret';

    private CentralAuthorization $evaluator;

    private AuthorizationCatalogue $catalogue;

    private OperationRegistry $registry;

    private SecretVerifier $verifier;

    private SessionLedger $sessionLedger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = new OperationRegistry(new TypedConfiguration);
        $this->catalogue = new AuthorizationCatalogue;
        $this->catalogue->synchronizeFoundation($this->registry);
        $this->verifier = new SecretVerifier;
        app()->instance(MandatoryMfaPolicyResolver::class, new class implements MandatoryMfaPolicyResolver
        {
            public function mandatoryMfa(CanonicalIdentifier $scope): bool
            {
                return false;
            }
        });
        app()->instance(SetupSessionValidityResolver::class, new class implements SetupSessionValidityResolver
        {
            public function minutes(CanonicalIdentifier $scope): int
            {
                return 15;
            }

            public function temporaryPasswordMinutes(CanonicalIdentifier $scope): int
            {
                return 15;
            }

            public function policy(CanonicalIdentifier $scope): array
            {
                return ['sessionMinutes' => 15, 'temporaryPasswordMinutes' => 15, 'provenance' => []];
            }
        });
        app()->instance(TotpChallengePolicyResolver::class, new class implements TotpChallengePolicyResolver
        {
            public function limits(CanonicalIdentifier $scope): array
            {
                return ['attempts' => 5, 'windowSeconds' => 60];
            }
        });
        $proofs = new RestrictedProofs($this->verifier, new DeliveredOtp($this->verifier));
        $this->sessionLedger = new SessionLedger($this->verifier, new TotpAuthenticator($proofs, $this->verifier), $this, new SessionPolicy);
        $this->evaluator = new CentralAuthorization($this->registry, $this->catalogue, new AuthorityScope, $this->sessionLedger);
    }

    public function current(CanonicalIdentifier $account, string $kind, string $business): ?SessionBinding
    {
        return new SessionBinding('web', null, null, CanonicalIngress::fromVerifiedMapping('fixture.example.test', 'fixture.example.test', 'platform', 1));
    }

    public function assertCurrent(string $operation, RoleOwner $owner, CanonicalIdentifier $record, array $before, array $after, array $affectedAccounts): void {}

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        if ($reason === '') {
            throw new InvalidArgumentException('Fixture guard rejected the requested change.');
        }
    }

    public function test_authenticated_gateway_owns_transaction_with_committed_fixtures(): void
    {
        $owner = $this->business('organization');
        [$governor, $governorSession] = $this->account($owner);
        [$actor, $session] = $this->account($owner);
        [$subject, $target] = $this->account($owner);
        $operation = SessionAdministrationOperation::RevokeSelected;
        $this->grant($actor, $operation->value);
        $this->scopeRow($actor, $owner, 'Self');
        $this->grantSessionClearance($owner, $governor, $governorSession, $actor, $operation, $target);
        $elements = FoundationDataElements::registry();
        $password = 'committed-gateway-password';
        DB::table('credential_identities')->where('user_id', $actor->account->value)->update([
            'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'established_at' => now(),
        ]);
        $generation = (int) DB::table('normal_sessions')->where('id', $target->value)->value('generation');
        $intent = new SessionAdministrationIntent($operation, $subject->account,
            [new SessionAdministrationTarget($target, $generation)], 'Committed gateway uncertainty');
        $context = ApprovalResolutionContext::fromVerifiedFacts(
            $actor->account->value, $owner->type, $owner->id->value, $operation->value, $subject->account->value,
            [], [$subject->account->value], ['target_count' => 1], false, $owner->id->value,
        );
        $safeguards = new class implements SessionAdministrationSafeguards
        {
            public ?int $transactionLevel = null;

            public bool $fenceHeld = false;

            public function verifyAndConsume(TrustedContext $actor, CanonicalIdentifier $session, string $secret,
                SessionAdministrationOperation $operation, CanonicalIdentifier $account, array $targets,
                CanonicalIdentifier $confirmation, ?CanonicalIdentifier $preview, string $reason,
                string $fingerprint, CanonicalIdentifier $attempt, array $conditionFacts): array
            {
                $this->transactionLevel = DB::transactionLevel();
                try {
                    SecurityChangeFence::assertHeld();
                    $this->fenceHeld = true;
                } catch (InvalidArgumentException) {
                    $this->fenceHeld = false;
                }
                throw new UncertainExecution;
            }

            public function validateOutcomes(TrustedContext $actor, CanonicalIdentifier $account,
                SessionAdministrationOperation $operation, CanonicalIdentifier $attempt, array $evidence,
                array $outcomes, string $reason): void {}
        };
        $eventRegistry = new EventRegistry;
        $execution = new ExecutionTransaction($eventRegistry);
        $protection = new DataProtectionAccess($this->evaluator, new DatabaseClearanceResolver,
            new DatabaseEffectiveClassificationResolver($elements), $elements);
        $writer = new AdministrativeSessionOperations($this->evaluator, $protection, $safeguards, $this->sessionLedger,
            $execution, $this->registry, new SessionAdministrationHistory,
            new SessionAdministrationEventCapture($execution, $eventRegistry));
        $contexts = new SessionAdministrationApprovalContext($this->evaluator);
        $reviewers = new SessionAdministrationReviewerBinding(
            new SessionAdministrationReviewerCandidates(new ApprovalReviewerSelectors, $this->evaluator),
            $protection, $this->evaluator, $owner, $context, $operation, $subject->account, $intent->targets);
        $bound = new SessionAdministrationApprovalOperation($intent, $actor->account, $owner, $contexts, $reviewers, $writer,
            new SessionAdministrationExecutionBinding($actor, $session, self::SECRET,
                new SessionAdministrationProof($password, null), CanonicalIdentifier::generate(), null));
        $registry = new ApprovalOperationRegistry;
        $registry->register($bound);
        $gateway = new SessionAdministrationApprovalGateway(
            new ApprovalService(new ApprovalPolicyResolver, $execution, new AttemptReconciler, $registry),
            $this->evaluator, $protection, $this->sessionLedger);
        $requestKey = hash('sha256', CanonicalIdentifier::generate()->value);

        while (DB::transactionLevel() > 0) {
            DB::commit();
        }
        self::assertSame(0, DB::transactionLevel());
        $channelIdentity = CanonicalIdentifier::generate();
        try {
            ChannelDispatchAdmissionFence::acquire($channelIdentity);
            self::fail('The channel dispatch fence was acquired outside its owning transaction.');
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
        DB::transaction(function () use ($channelIdentity): void {
            try {
                ChannelDispatchAdmissionFence::acquire($channelIdentity);
                self::fail('The channel dispatch fence was acquired before the security fence.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
            SecurityChangeFence::acquire();
            ChannelDispatchAdmissionFence::acquire($channelIdentity);
            self::addToAssertionCount(1);
        });
        try {
            $gateway->executeDirect($actor, $session, self::SECRET, $bound, $intent, $context, $requestKey);
            self::fail('An uncertain committed-fixture mutation returned as committed.');
        } catch (ApprovalSecureError) {
            self::addToAssertionCount(1);
        }
        self::assertSame(0, DB::transactionLevel());
        self::assertGreaterThanOrEqual(1, $safeguards->transactionLevel ?? 0);
        self::assertTrue($safeguards->fenceHeld);
        $attempt = DB::table('execution_attempts')->where('owner', 'Approval')->where('request_key', $requestKey)->first();
        self::assertNotNull($attempt);
        self::assertSame('uncertain', $attempt->status);
        self::assertSame('Active', DB::table('normal_sessions')->where('id', $target->value)->value('state'));
    }

    public function test_production_session_safeguards_require_confirmation_and_bind_direct_approval_execution(): void
    {
        $this->freezeTime();
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner, mfa: true);
        [$subject, $target] = $this->account($owner);
        $identity = DB::table('normal_sessions')->where('id', $target->value)->value('identity_id');
        $historicalTarget = CanonicalIdentifier::generate();
        $historicalActivity = now()->subMinutes(28);
        DB::table('normal_sessions')->insert([
            'id' => $historicalTarget->value, 'identity_id' => $identity, 'client' => 'web', 'host_key' => 'fixture.example.test',
            'host_generation' => 1, 'secret_verifier' => $this->verifier->digest($historicalTarget->value, self::SECRET),
            'state' => 'Active', 'mfa_proved' => false, 'credential_generation' => 1,
            'authenticated_at' => $historicalActivity, 'last_activity_at' => $historicalActivity,
            'idle_deadline' => $historicalActivity->copy()->addMinutes(30),
            'absolute_deadline' => $historicalActivity->copy()->addHours(12),
        ]);
        $target = $historicalTarget;
        $operation = SessionAdministrationOperation::RevokeSelected;
        $this->grant($actor, $operation->value);
        $this->scopeRow($actor, $owner, 'Self');
        [$governor, $governorSession] = $this->account($owner);
        $this->grantSessionClearance($owner, $governor, $governorSession, $actor, $operation, $target);
        $elements = FoundationDataElements::registry();
        $protection = new DataProtectionAccess($this->evaluator, new DatabaseClearanceResolver,
            new DatabaseEffectiveClassificationResolver($elements), $elements);
        $password = 'fixture-qualified-session-password';
        DB::table('credential_identities')->where('user_id', $actor->account->value)->update([
            'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'established_at' => now(),
        ]);
        $generation = (int) DB::table('normal_sessions')->where('id', $target->value)->value('generation');
        $intent = new SessionAdministrationIntent($operation, $subject->account,
            [new SessionAdministrationTarget($target, $generation)], 'Confirmed exact administrative revocation');
        $contexts = new SessionAdministrationApprovalContext($this->evaluator);
        $safeguards = new DatabaseSessionAdministrationSafeguards($this->evaluator, $protection, $contexts, new ApprovalPolicyResolver, $this->sessionLedger);
        $prepared = $safeguards->prepare($actor, $session, self::SECRET, $intent);
        self::assertNull($prepared->preview);
        $confirmation = DB::table('session_administration_confirmations')->where('confirmation_id', $prepared->confirmation->value)->first();
        self::assertNotNull($confirmation);
        self::assertTrue(CarbonImmutable::parse($confirmation->expires_at)->lessThan(
            CarbonImmutable::parse($confirmation->prepared_at)->addMinutes(5),
        ));
        self::assertSame($historicalActivity->copy()->addMinutes(30)->format('Y-m-d H:i:s'),
            CarbonImmutable::parse($confirmation->expires_at)->format('Y-m-d H:i:s'));
        $this->deny(fn () => $safeguards->confirm($actor, $session, self::SECRET, $prepared->confirmation, false));
        $safeguards->confirm($actor, $session, self::SECRET, $prepared->confirmation, true);

        $events = new EventRegistry;
        $execution = new ExecutionTransaction($events);
        $writer = new AdministrativeSessionOperations($this->evaluator, $protection, $safeguards, $this->sessionLedger,
            $execution, $this->registry, new SessionAdministrationHistory,
            new SessionAdministrationEventCapture($execution, $events));
        $request = DB::transaction(function () use ($contexts, $actor, $owner, $operation, $subject, $intent): ApprovalResolutionContext {
            SecurityChangeFence::acquire();

            return $contexts->current($actor->account, $owner, $operation, $subject->account, $intent->targets);
        }, 3);
        $reviewers = new SessionAdministrationReviewerBinding(
            new SessionAdministrationReviewerCandidates(new ApprovalReviewerSelectors, $this->evaluator),
            $protection, $this->evaluator, $owner, $request, $operation, $subject->account, $intent->targets);
        [$step, $code] = $this->enrollAuthenticator($actor);
        $bound = new SessionAdministrationApprovalOperation($intent, $actor->account, $owner, $contexts, $reviewers, $writer,
            new SessionAdministrationExecutionBinding($actor, $session, self::SECRET,
                new SessionAdministrationProof($password, $code), $prepared->confirmation, $prepared->preview));
        $registry = new ApprovalOperationRegistry;
        $registry->register($bound);
        $gateway = new SessionAdministrationApprovalGateway(
            new ApprovalService(new ApprovalPolicyResolver, $execution, new AttemptReconciler, $registry),
            $this->evaluator, $protection, $this->sessionLedger);
        $directKey = hash('sha256', CanonicalIdentifier::generate()->value);
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }
        $input = new ApprovalRequestInput($directKey, $request, $intent->payload(),
            CarbonImmutable::now()->subSecond(), CarbonImmutable::now()->addMinute(), $actor->account->value);
        DB::beginTransaction();
        try {
            $this->approvalDenied(fn () => $gateway->submit($actor, $session, self::SECRET, $bound, $intent, $input,
                new SessionAdministrationProof($password, $code)));
            $this->approvalDenied(fn () => $gateway->executeDirect($actor, $session, self::SECRET, $bound, $intent, $request, $directKey));
            self::assertDatabaseMissing('totp_challenge_state', ['user_id' => $actor->account->value]);
            self::assertSame('Active', DB::table('normal_sessions')->where('id', $target->value)->value('state'));
        } finally {
            DB::rollBack();
        }
        $outcome = $this->invokeGateway(fn (): string => $gateway->executeDirect(
            $actor, $session, self::SECRET, $bound, $intent, $request, $directKey));
        self::assertDatabaseHas('totp_authenticators', ['user_id' => $actor->account->value, 'last_step' => $step]);
        $this->approvalDenied(fn () => $gateway->executeDirect($actor, $session, self::SECRET, $bound, $intent, $request, $directKey));
        self::assertDatabaseHas('totp_challenge_state', ['user_id' => $actor->account->value, 'failed_attempts' => 1]);
        self::assertSame('Revoked', DB::table('normal_sessions')->where('id', $target->value)->value('state'));
        self::assertDatabaseHas('session_administration_confirmations', [
            'confirmation_id' => $prepared->confirmation->value, 'consumed_by_attempt' => $outcome,
        ]);
        self::assertDatabaseHas('session_security_history', [
            'attempt_id' => $outcome, 'session_id' => $target->value, 'account_id' => $subject->account->value,
            'outcome' => 'revoked',
        ]);
        self::assertSame(1, DB::table('mandatory_audit')->where('attempt_id', $outcome)->where('owner', 'security')->count());
        self::assertSame(1, DB::table('execution_attempts')->where('owner', 'Approval')
            ->where('operation', $operation->value)->where('outcome_key', $outcome)->where('status', 'committed')->count());
        $outerAttempt = DB::table('execution_attempts')->where('owner', 'Approval')->where('request_key', $directKey)->value('id');
        self::assertIsString($outerAttempt);
        $evidence = DB::transaction(function () use ($bound, $request, $intent, $outerAttempt): ExecutionEvidence {
            SecurityChangeFence::acquire();

            return $bound->authoritativeOutcome($request, $intent->payload(), $outerAttempt);
        });
        self::assertSame('success', $evidence->outcome);
        try {
            DB::transaction(fn () => DB::table('session_administration_confirmations')
                ->where('confirmation_id', $prepared->confirmation->value)->update(['payload_hash' => str_repeat('0', 64)]));
            self::fail('Frozen Session confirmation was mutable.');
        } catch (QueryException) {
            self::addToAssertionCount(1);
        }
        $badBinding = new SessionAdministrationExecutionBinding($actor, $session, self::SECRET,
            new SessionAdministrationProof('incorrect-fresh-password', null), $prepared->confirmation, $prepared->preview);
        $badOperation = new SessionAdministrationApprovalOperation($intent, $actor->account, $owner, $contexts, $reviewers, $writer, $badBinding);
        $retryRegistry = new ApprovalOperationRegistry;
        $retryRegistry->register($badOperation);
        $retry = new SessionAdministrationApprovalGateway(
            new ApprovalService(new ApprovalPolicyResolver, $execution, new AttemptReconciler, $retryRegistry),
            $this->evaluator, $protection, $this->sessionLedger);
        try {
            $this->invokeGateway(fn (): string => $retry->executeDirect(
                $actor, $session, self::SECRET, $badOperation, $intent, $request, $directKey));
            self::fail('Committed replay returned without fresh factors.');
        } catch (ApprovalSecureError) {
            self::addToAssertionCount(1);
        }
        self::assertSame(1, DB::table('session_security_history')->where('attempt_id', $outcome)->count());
    }

    private function grantSessionClearance(RoleOwner $owner, TrustedContext $governor, CanonicalIdentifier $governorSession,
        TrustedContext $actor, SessionAdministrationOperation $operation, CanonicalIdentifier $target): void
    {
        $governorSource = $this->grant($governor, 'clearances.grant');
        $this->scopeRow($governor, $owner, 'Self');
        $elements = FoundationDataElements::registry();
        $boundary = new ClearanceBoundary($owner->id->value, 'normal_sessions', 'Selected',
            [$elements->get('normal_sessions', 'state')->identity], [$operation->value], [$target->value],
            new \DateTimeImmutable('-1 minute'), new \DateTimeImmutable('+1 day'));
        DB::table('clearance_management_ceilings')->insert([
            'id' => $this->id(), 'account_id' => $governor->account->value, 'context_id' => $owner->id->value,
            'governing_id' => $owner->id->value, 'operation_key' => 'clearances.grant',
            'authority_source_id' => $governorSource, 'boundary' => json_encode($boundary->snapshot(), JSON_THROW_ON_ERROR),
            'actor_id' => $governor->account->value, 'reason' => 'Committed gateway ceiling fixture', 'created_at' => now(),
        ]);
        $authority = new AuthenticatedDataProtectionChange($this->evaluator,
            new ClearanceManagementCeilings($this->evaluator), $elements, $governor, $governorSession, self::SECRET, $this);
        (new SensitiveClearanceGovernance($elements))->grant($owner,
            new SensitiveClearanceGrant(CanonicalIdentifier::generate()->value, 'user', $actor->account->value,
                $owner->id->value, 'normal_sessions', $operation->value, 'state', $target->value,
                'Active', $boundary->startsAt, $boundary->endsAt),
            $governor->account, 'Committed gateway clearance', $authority);
    }

    /** @return array{int, string} */
    private function enrollAuthenticator(TrustedContext $actor): array
    {
        $seed = random_bytes(20);
        $step = intdiv(now()->getTimestamp(), 30);
        $digest = hash_hmac('sha1', pack('J', $step), $seed, true);
        $offset = ord($digest[19]) & 15;
        $number = unpack('Ncode', substr($digest, $offset, 4));
        self::assertIsArray($number);
        $code = str_pad((string) (($number['code'] & 0x7FFFFFFF) % 1000000), 6, '0', STR_PAD_LEFT);
        DB::table('totp_authenticators')->insert([
            'user_id' => $actor->account->value, 'encrypted_secret' => Crypt::encryptString($seed), 'enrolled_at' => now(),
        ]);

        return [$step, $code];
    }

    public function test_recovery_preserves_actor_challenge_when_lockout_guard_rolls_back_issuance(): void
    {
        $this->freezeTime();
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner, mfa: true);
        [$subject, $oldSession] = $this->account($owner);
        $this->scopeRow($actor, $owner, 'Self');
        $this->grant($actor, 'accounts.recover');
        [$step, $code] = $this->enrollAuthenticator($actor);
        $proof = new SessionAdministrationProof('committed-recovery-fixture', $code);
        DB::table('credential_identities')->where('user_id', $actor->account->value)->update([
            'password_hash' => password_hash($proof->password, PASSWORD_BCRYPT, ['cost' => 4]), 'established_at' => now(),
        ]);
        $guard = new class implements AdministrativePathGuard
        {
            public int $calls = 0;

            public function assertPreserved(): void
            {
                $this->calls++;
                throw new InvalidArgumentException('Fixture independent path unavailable.');
            }
        };
        $registry = new EventRegistry;
        $gateway = new RecoveryGateway($this->evaluator, new RestrictedProofs($this->verifier, new DeliveredOtp($this->verifier)),
            $guard, new RecoveryEvents($registry), $this->sessionLedger, new ExecutionTransaction($registry));
        $command = new RecoveryCommand($subject->account, $owner, 2, 1, AdministrativeRecoveryPurpose::Password, 'Committed recovery control');
        $key = hash('sha256', $subject->account->value);
        $issue = fn () => $gateway->execute($actor, $session, self::SECRET, $proof, $command, $key);
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }
        $connection = DB::connection()->getConfig();
        $connection['name'] = 'recovery-observer';
        $observer = DB::build($connection);
        try {
            self::assertNotSame(DB::scalar('SELECT pg_backend_pid()'), $observer->scalar('SELECT pg_backend_pid()'));
            DB::beginTransaction();
            try {
                $this->approvalDenied($issue);
                self::assertDatabaseMissing('totp_challenge_state', ['user_id' => $actor->account->value]);
            } finally {
                DB::rollBack();
            }
            $this->deny($issue);
            self::assertSame(1, $guard->calls);
            self::assertSame($step, $observer->table('totp_authenticators')->where('user_id', $actor->account->value)->value('last_step'));
            $this->approvalDenied($issue);
            self::assertSame(1, $guard->calls);
            self::assertSame(1, $observer->table('totp_challenge_state')->where('user_id', $actor->account->value)->value('failed_attempts'));
            self::assertSame(1, $observer->table('credential_identities')->where('user_id', $subject->account->value)->value('generation'));
            self::assertSame('Active', $observer->table('normal_sessions')->where('id', $oldSession->value)->value('state'));
            self::assertFalse($observer->table('restricted_security_flows')->where('user_id', $subject->account->value)->exists());
            self::assertFalse($observer->table('execution_attempts')->where('request_key', $key)->exists());
        } finally {
            $observer->disconnect();
        }
    }

    public function test_provisioning_preserves_challenge_on_participant_rollback_and_counts_replay(): void
    {
        $this->freezeTime();
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner, mfa: true);
        $this->scopeRow($actor, $owner, 'Self');
        $this->grant($actor, 'shops.provision');
        $creator = TrustedContext::fromVerifiedFacts($actor->account, $actor->account, $owner->type, $owner->id, 'provisioning');
        $business = CanonicalIdentifier::generate();
        $initial = new InitialAccount('unreachable@example.test');
        $plan = new CreationPlan($business, BusinessKind::Shop, $owner->id, null, accountBinding: $initial->binding($business));
        [$peer, $peerSession] = $this->account($owner);
        $this->scopeRow($peer, $owner, 'Self');
        $this->grant($peer, 'shops.provision');
        $peerCreator = TrustedContext::fromVerifiedFacts($peer->account, $peer->account, $owner->type, $owner->id, 'provisioning');
        $peerProof = new SessionAdministrationProof('independent-creation-fixture', null);
        DB::table('credential_identities')->where('user_id', $peer->account->value)->update([
            'password_hash' => password_hash($peerProof->password, PASSWORD_BCRYPT, ['cost' => 4]), 'established_at' => now(),
        ]);
        [$step, $code] = $this->enrollAuthenticator($actor);
        $proof = new SessionAdministrationProof('committed-creation-fixture', $code);
        DB::table('credential_identities')->where('user_id', $actor->account->value)->update([
            'password_hash' => password_hash($proof->password, PASSWORD_BCRYPT, ['cost' => 4]), 'established_at' => now(),
        ]);
        $participants = new class implements CreationPrerequisites
        {
            public int $calls = 0;

            public function assertCurrentCreator(TrustedContext $actor, CreationPlan $plan): void
            {
                $this->calls++;
            }

            public function assertCommercialBeforeAccount(CreationPlan $plan, CanonicalIdentifier $business, string $attempt): ?CreationCapacity
            {
                throw new InvalidArgumentException('Fixture capacity unavailable.');
            }

            public function assertCompleteAuthorityAndCapacity(CreationPlan $plan, CanonicalIdentifier $business, CanonicalIdentifier $account, string $attempt): void
            {
                throw new InvalidArgumentException('Unexpected account.');
            }
        };
        $execution = new ExecutionTransaction(new EventRegistry);
        $gateway = new AuthenticatedCreation($this->evaluator, $this->sessionLedger,
            new AtomicCreationContract(new DomainTransactionBoundary($execution), new StructuralRecordValidator, $participants),
            new ApprovalService(new ApprovalPolicyResolver, $execution, new AttemptReconciler));
        $key = hash('sha256', $plan->business->value);
        $write = fn () => $gateway->assemble($creator, $session, self::SECRET, $proof, $plan, $key, $key,
            function (string $attempt) use ($plan): CanonicalIdentifier {
                DB::table('business_legal_identities')->insert(['id' => $plan->business->value, 'legal_name' => 'Fixture', 'legal_form' => 'Company']);

                return $plan->business;
            }, $initial);
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }
        $connection = DB::connection()->getConfig();
        $connection['name'] = 'provisioning-observer';
        $observer = DB::build($connection);
        try {
            self::assertNotSame(DB::scalar('SELECT pg_backend_pid()'), $observer->scalar('SELECT pg_backend_pid()'));
            DB::beginTransaction();
            try {
                $this->deny($write);
                self::assertSame(0, $participants->calls);
                self::assertDatabaseMissing('totp_challenge_state', ['user_id' => $actor->account->value]);
            } finally {
                DB::rollBack();
            }
            $this->deny($write);
            self::assertSame(1, $participants->calls);
            self::assertSame($step, $observer->table('totp_authenticators')->where('user_id', $actor->account->value)->value('last_step'));
            self::assertFalse($observer->table('business_legal_identities')->where('id', $plan->business->value)->exists());
            self::assertFalse($observer->table('execution_attempts')->where('request_key', $key)->exists());
            $this->deny($write);
            self::assertSame(1, $participants->calls);
            self::assertSame(1, $observer->table('totp_challenge_state')->where('user_id', $actor->account->value)->value('failed_attempts'));
            self::assertFalse($observer->table('mandatory_audit')->where('actor_key', $actor->account->value)->exists());

            $unknown = fn (string $request) => $gateway->assemble($peerCreator, $peerSession, self::SECRET, $peerProof,
                $plan, $request, $key, function (string $attempt) use ($business): never {
                    DB::table('business_legal_identities')->insert(['id' => $business->value, 'legal_name' => 'Fixture', 'legal_form' => 'Company']);
                    throw new UncertainExecution;
                }, $initial);
            $this->deny(fn () => $unknown($key));
            $attempt = $observer->table('execution_attempts')->where('request_key', $key)->sole();
            self::assertSame('business-identity', $attempt->owner);
            self::assertSame('uncertain', $attempt->status);
            self::assertSame($plan->binding($peerCreator), $attempt->request_binding);
            self::assertFalse($observer->table('business_legal_identities')->where('id', $business->value)->exists());
            self::assertFalse($observer->table('mandatory_audit')->where('attempt_id', $attempt->id)->exists());
            $retry = hash('sha256', 'different-'.$key);
            $this->approvalDenied(fn () => $unknown($retry));
            self::assertSame(2, $participants->calls);
            self::assertFalse($observer->table('execution_attempts')->where('request_key', $retry)->exists());
            (new AttemptReconciler)->proveNoncommit($attempt->id,
                fn () => DB::table('business_entities')->where('id', $business->value)->lockForUpdate()->first() !== null,
                $plan->binding($peerCreator));
            self::assertSame('aborted', $observer->table('execution_attempts')->where('id', $attempt->id)->value('status'));
        } finally {
            $observer->disconnect();
        }
    }

    public function test_governance_gateways_commit_failed_mfa_attempts_before_denial(): void
    {
        $this->freezeTime();
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner, mfa: true);
        $this->scopeRow($actor, $owner, 'Self');
        $this->grant($actor, 'roles.create');
        $this->grant($actor, 'classifications.customize');
        $this->grant($actor, SessionPolicyOperation::Configure->value);
        $this->grant($actor, SecurityPolicyOperation::Configure->value);
        $password = 'committed-governance-factor-fixture';
        DB::table('credential_identities')->where('user_id', $actor->account->value)->update([
            'password_hash' => password_hash($password, PASSWORD_BCRYPT, ['cost' => 4]), 'established_at' => now(),
        ]);
        $readiness = new class implements AdministrativePathReadiness
        {
            public function mandatoryMfa(CanonicalIdentifier $account): bool
            {
                return false;
            }

            public function ordinaryRecoveryAvailable(CanonicalIdentifier $actor, CanonicalIdentifier $subject): bool
            {
                return false;
            }

            public function protectedConsoleAvailable(CanonicalIdentifier $owner): bool
            {
                return true;
            }
        };
        $gateway = new GovernanceGateway($this->evaluator, $this->catalogue,
            new AdministrativeLockout($this->evaluator, $readiness, $this), $this->sessionLedger, new ExecutionTransaction(new EventRegistry));
        DB::beginTransaction();
        $gateway->execute($actor, $session, self::SECRET, new SessionAdministrationProof($password, null),
            new RoleCommand('roles.create', $owner, 'Positive authenticated control', name: 'Existing Role'), hash('sha256', $owner->id->value));
        self::assertSame(1, DB::table('authorization_roles')->where('owner_id', $owner->id->value)->count());
        self::assertSame(1, DB::table('mandatory_audit')->where('actor_key', $actor->account->value)->count());
        DB::rollBack();
        DB::table('totp_authenticators')->insert([
            'user_id' => $actor->account->value, 'encrypted_secret' => Crypt::encryptString('12345678901234567890'),
            'last_step' => intdiv(now()->getTimestamp(), 30) + 1, 'enrolled_at' => now(),
        ]);
        $role = new RoleCommand('roles.create', $owner, 'Denied fresh proof', name: 'Must not exist');
        $protection = new ProtectionCommand('classifications.customize', $owner, $owner->id, 0, 'Denied classification proof',
            element: FoundationDataElements::registry()->get('normal_sessions', 'client')->identity);
        $proof = new SessionAdministrationProof($password, '000000');
        $from = CarbonImmutable::now()->subSecond();
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }
        $connection = DB::connection()->getConfig();
        $connection['name'] = 'committed-governance-factor-observer';
        $observer = DB::build($connection);
        try {
            self::assertNotSame(DB::scalar('SELECT pg_backend_pid()'), $observer->scalar('SELECT pg_backend_pid()'));
            $attempts = [
                fn () => $gateway->submit($actor, $session, self::SECRET, $proof, $role,
                    hash('sha256', 'denied-role-submission'), $from, $from->addMinutes(10)),
                fn () => $gateway->submit($actor, $session, self::SECRET, $proof, $protection,
                    hash('sha256', 'denied-classification-submission'), $from, $from->addMinutes(10)),
                fn () => $gateway->execute($actor, $session, self::SECRET, $proof, $role, hash('sha256', 'denied-role-execution')),
                fn () => $gateway->execute($actor, $session, self::SECRET, $proof, $protection, hash('sha256', 'denied-protection-execution')),
                fn () => $gateway->execute($actor, $session, self::SECRET, $proof, $role, hash('sha256', 'exhausted-role-execution')),
            ];
            DB::beginTransaction();
            try {
                foreach ([$attempts[0], $attempts[1]] as $nested) {
                    try {
                        $nested();
                        self::fail('Nested governance challenge accepted.');
                    } catch (InvalidArgumentException) {
                        self::assertSame(1, DB::transactionLevel());
                        self::assertFalse(DB::table('totp_challenge_state')->where('user_id', $actor->account->value)->exists());
                    }
                }
            } finally {
                DB::rollBack();
            }
            self::assertFalse($observer->table('totp_challenge_state')->where('user_id', $actor->account->value)->exists());
            foreach ($attempts as $index => $attempt) {
                try {
                    $attempt();
                    self::fail('Invalid MFA was accepted.');
                } catch (InvalidArgumentException) {
                    self::assertSame(0, DB::transactionLevel());
                    self::assertSame($index + 1, $observer->table('totp_challenge_state')
                        ->where('user_id', $actor->account->value)->value('failed_attempts'));
                }
            }
            try {
                $attempts[0]();
                self::fail('An exhausted MFA window was accepted.');
            } catch (InvalidArgumentException) {
                self::assertSame(5, $observer->table('totp_challenge_state')->where('user_id', $actor->account->value)->value('failed_attempts'));
                self::assertNotNull($observer->table('totp_challenge_state')->where('user_id', $actor->account->value)->value('blocked_until'));
            }
            $this->travel(61)->seconds();
            DB::table('totp_authenticators')->where('user_id', $actor->account->value)
                ->update(['last_step' => intdiv(now()->getTimestamp(), 30) + 1]);
            $elements = FoundationDataElements::registry();
            $access = new DataProtectionAccess($this->evaluator, new DatabaseClearanceResolver,
                new DatabaseEffectiveClassificationResolver($elements), $elements);
            $factors = new DatabaseConfigurationFreshProof($this->sessionLedger);
            $guards = new DatabaseConfigurationSafeguards($factors, $access, new ApprovalPolicyResolver);
            $lockout = new AdministrativeLockout($this->evaluator, $readiness, $this);
            $execution = new ExecutionTransaction(new EventRegistry);
            $sessionWriter = new SessionPolicyWriter(app(SessionSettings::class), $this->evaluator,
                $execution, new InitializationSynchronization, $guards, $lockout);
            $securityWriter = new SecurityPolicyWriter(app(SecuritySettings::class), $this->evaluator,
                $execution, new InitializationSynchronization, $guards, $lockout);
            $configuration = new ConfigurationApprovalGateway($this->evaluator, $access, $factors,
                $sessionWriter, $securityWriter, $execution);
            $sessionChange = new SessionPolicyChange(SessionPolicyOperation::Configure,
                ['session.web_limit' => 2], ['session.web_limit' => 0]);
            $securityChange = new SecurityPolicyChange(SecurityPolicyOperation::Configure,
                ['password.minimum' => 10], ['password.minimum' => 0]);
            $sessionCommand = new ConfigurationCommand($owner, $sessionChange);
            $securityCommand = new ConfigurationCommand($owner, $securityChange);
            $from = CarbonImmutable::now()->subSecond();
            $configurationAttempts = [
                fn () => $sessionWriter->execute($actor, $session, self::SECRET, $owner, $sessionChange, 'denied-session-factors', $proof),
                fn () => $securityWriter->execute($actor, $session, self::SECRET, $owner, $securityChange, 'denied-security-factors', $proof),
                fn () => $configuration->submit($actor, $session, self::SECRET, $proof, $sessionCommand,
                    hash('sha256', 'denied-session-approval'), $from, $from->addMinutes(10)),
                fn () => $configuration->submit($actor, $session, self::SECRET, $proof, $securityCommand,
                    hash('sha256', 'denied-security-approval'), $from, $from->addMinutes(10)),
                fn () => $configuration->decide($actor, $session, self::SECRET, $proof, $sessionCommand,
                    CanonicalIdentifier::generate()->value, ApprovalDecision::APPROVE),
            ];
            DB::beginTransaction();
            try {
                foreach ($configurationAttempts as $nested) {
                    try {
                        $nested();
                        self::fail('Nested Configuration challenge accepted.');
                    } catch (InvalidArgumentException) {
                        self::assertSame(1, DB::transactionLevel());
                        self::assertSame(5, DB::table('totp_challenge_state')->where('user_id', $actor->account->value)->value('failed_attempts'));
                    }
                }
            } finally {
                DB::rollBack();
            }
            self::assertSame(5, $observer->table('totp_challenge_state')->where('user_id', $actor->account->value)->value('failed_attempts'));
            foreach ($configurationAttempts as $index => $attempt) {
                try {
                    $attempt();
                    self::fail('Invalid Configuration MFA was accepted.');
                } catch (InvalidArgumentException) {
                    self::assertSame(0, DB::transactionLevel());
                    self::assertSame($index + 1, $observer->table('totp_challenge_state')
                        ->where('user_id', $actor->account->value)->value('failed_attempts'));
                }
            }
            try {
                $configuration->reconcile($actor, $session, self::SECRET, $proof, $sessionCommand, CanonicalIdentifier::generate()->value);
                self::fail('Exhausted Configuration MFA was accepted.');
            } catch (InvalidArgumentException) {
                self::assertSame(5, $observer->table('totp_challenge_state')->where('user_id', $actor->account->value)->value('failed_attempts'));
            }
            self::assertSame(0, $observer->table('session_setting_revisions')->where('scope_id', $owner->id->value)->count());
            self::assertSame(0, $observer->table('security_setting_revisions')->where('scope_id', $owner->id->value)->count());
            self::assertSame(0, $observer->table('authorization_roles')->where('owner_id', $owner->id->value)->count());
            self::assertSame(0, $observer->table('organization_data_classifications')->where('organization_id', $owner->id->value)->count());
            self::assertSame(0, $observer->table('mandatory_audit')->where('actor_key', $actor->account->value)->count());
            self::assertSame(0, $observer->table('approval_requests')->where('requester_reference', $actor->account->value)->count());
        } finally {
            $observer->disconnect();
        }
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

    private function approvalDenied(Closure $operation): void
    {
        try {
            $operation();
            self::fail('Unexpected approval success.');
        } catch (ApprovalSecureError $error) {
            self::assertSame('The approval operation is unavailable.', $error->getMessage());
        }
    }

    private function invokeGateway(Closure $callback): mixed
    {
        return $callback();
    }

    private function id(): string
    {
        return CanonicalIdentifier::generate()->value;
    }

    private function business(string $kind): RoleOwner
    {
        $owner = new RoleOwner($kind, CanonicalIdentifier::generate());
        $professional = $this->id();
        $legal = $this->id();
        DB::table('business_legal_identities')->insert(['id' => $legal, 'legal_name' => 'Fixture', 'legal_form' => 'Company']);
        DB::table('business_professional_identities')->insert(['id' => $professional, 'legal_identity_id' => $legal, 'trading_name' => 'Fixture']);
        DB::table('business_entities')->insert([
            'id' => $owner->id->value, 'kind' => $kind, 'parent_organization_id' => null,
            'professional_identity_id' => $professional, 'state' => 'Draft', 'version' => 1,
        ]);
        DB::table('tenant_contexts')->insert(['id' => $this->id(), 'organization_id' => $owner->id->value, 'created_at' => now()]);
        DB::table('service_provider_relationships')->insert([
            'organization_id' => $owner->id->value, 'provider_kind' => 'main', 'sub_portal_id' => null,
            'version' => 1, 'effective_at' => now(),
        ]);
        DB::table('business_entities')->where('id', $owner->id->value)->update([
            'state' => 'Active', 'version' => 2, 'lifecycle_operation_id' => $this->id(),
            'lifecycle_actor' => 'Fixture', 'lifecycle_reason' => 'Fixture activation', 'lifecycle_effective_at' => now(),
        ]);

        return $owner;
    }

    /** @return array{TrustedContext, CanonicalIdentifier} */
    private function account(RoleOwner $owner, bool $mfa = false): array
    {
        $account = CanonicalIdentifier::generate();
        $identity = $this->id();
        $session = CanonicalIdentifier::generate();
        $operation = $this->id();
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
            'operation_id' => $operation, 'user_id' => $account->value, 'prior_state' => 'Pending Verification',
            'next_state' => 'Active', 'version' => 2, 'actor_reference' => 'Fixture', 'reason' => 'Fixture activation',
            'effective_at' => $now, 'recorded_at' => $now,
        ]);
        DB::table('user_masters')->where('id', $account->value)->update([
            'state' => 'Active', 'version' => 2, 'email_verified' => true, 'lifecycle_operation_id' => $operation,
            'lifecycle_actor' => 'Fixture', 'lifecycle_reason' => 'Fixture activation', 'lifecycle_at' => $now,
        ]);
        DB::table('account_session_identities')->insert([
            'id' => $identity, 'user_id' => $account->value, 'context_kind' => $kind,
            'business_id' => $owner->id->value, 'created_at' => $now,
        ]);
        DB::table('normal_sessions')->insert([
            'id' => $session->value, 'identity_id' => $identity, 'client' => 'web', 'host_key' => 'fixture.example.test',
            'host_generation' => 1, 'secret_verifier' => $this->verifier->digest($session->value, self::SECRET),
            'state' => 'Active', 'mfa_proved' => $mfa, 'credential_generation' => 1, 'authenticated_at' => $now,
            'last_activity_at' => $now, 'idle_deadline' => $now->copy()->addMinutes(30),
            'absolute_deadline' => $now->copy()->addHours(12),
        ]);

        return [TrustedContext::fromVerifiedFacts($account, $account, $owner->type, $owner->id, 'operate'), $session];
    }

    private function grant(TrustedContext $actor, string $permission): string
    {
        [$permissionId] = $this->catalogue->permissionIds([$permission]);
        $id = $this->id();
        DB::table('authorization_direct_grants')->insert([
            'id' => $id, 'account_id' => $actor->account->value, 'context_id' => $actor->context->value,
            'permission_id' => $permissionId, 'capability' => 'use', 'created_at' => now(),
        ]);

        return $id;
    }

    private function scopeRow(TrustedContext $actor, RoleOwner $target, string $selector): void
    {
        DB::table('authorization_scope_mappings')->insert([
            'id' => $this->id(), 'account_id' => $actor->account->value, 'context_id' => $actor->context->value,
            'target_id' => $target->id->value, 'selector' => $selector, 'initial_assignment_id' => null,
            'excluded' => false, 'created_at' => now(),
        ]);
    }
}
