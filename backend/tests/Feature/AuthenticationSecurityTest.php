<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Configuration\SessionSettings;
use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\TrustedContext;
use App\Application\Security\AdministrativeRecoveryEffects;
use App\Application\Security\AdministrativeRecoveryPurpose;
use App\Application\Security\BreachChecker;
use App\Application\Security\CredentialService;
use App\Application\Security\CredentialSetupPolicyResolver;
use App\Application\Security\DeliveredOtp;
use App\Application\Security\HibpBreachChecker;
use App\Application\Security\IdentifierChangeBoundary;
use App\Application\Security\LoginIdentifiers;
use App\Application\Security\MandatoryMfaPolicyResolver;
use App\Application\Security\PasswordPolicy;
use App\Application\Security\PasswordPolicyResolver;
use App\Application\Security\PasswordRecoveryBoundary;
use App\Application\Security\RecoveryChannel;
use App\Application\Security\RestrictedProofs;
use App\Application\Security\SecretVerifier;
use App\Application\Security\SecurityAccounts;
use App\Application\Security\SecurityEventContracts;
use App\Application\Security\SessionBinding;
use App\Application\Security\SessionBindingProvider;
use App\Application\Security\SessionLedger;
use App\Application\Security\SessionPolicy;
use App\Application\Security\SetupSessionValidityResolver;
use App\Application\Security\TotpAuthenticator;
use App\Application\Security\TotpChallengePolicyResolver;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

final class AuthenticationSecurityTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'Example-Secret-252';

    /** @var list<resource> */
    private array $securityFenceProcesses = [];

    /** @var list<string> */
    private array $securityFenceDirectories = [];

    private RestrictedProofs $proofs;

    private SecretVerifier $verifiers;

    private TotpAuthenticator $totp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->verifiers = new SecretVerifier;
        $this->proofs = new RestrictedProofs($this->verifiers, new DeliveredOtp($this->verifiers));
        $this->totp = new TotpAuthenticator($this->proofs, $this->verifiers);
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
        $this->setupPolicy('temporary');
        app()->instance(TotpChallengePolicyResolver::class, new class implements TotpChallengePolicyResolver
        {
            public function limits(CanonicalIdentifier $scope): array
            {
                return ['attempts' => 5, 'windowSeconds' => 60];
            }
        });
    }

    protected function tearDown(): void
    {
        foreach ($this->securityFenceProcesses as $process) {
            if (is_resource($process)) {
                proc_terminate($process, 9);
                proc_close($process);
            }
        }
        foreach ($this->securityFenceDirectories as $directory) {
            if (is_dir($directory)) {
                foreach (scandir($directory) ?: [] as $entry) {
                    if ($entry !== '.' && $entry !== '..') {
                        unlink($directory.'/'.$entry);
                    }
                }
                rmdir($directory);
            }
        }
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    /** @return array{CanonicalIdentifier, CanonicalIdentifier, string, string, string} */
    private function account(): array
    {
        $now = now();
        $account = CanonicalIdentifier::generate();
        $identity = CanonicalIdentifier::generate();
        $organization = CanonicalIdentifier::generate()->value;
        $professional = CanonicalIdentifier::generate()->value;
        $email = $account->value.'@example.test';
        $legal = CanonicalIdentifier::generate()->value;
        DB::table('business_legal_identities')->insert([
            'id' => $legal, 'legal_name' => 'Security test company', 'legal_form' => 'Company',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('business_professional_identities')->insert([
            'id' => $professional, 'trading_name' => 'Security test', 'legal_identity_id' => $legal,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('business_entities')->insert([
            'id' => $organization, 'kind' => 'organization', 'professional_identity_id' => $professional,
            'created_at' => $now, 'updated_at' => $now, 'state' => 'Draft', 'version' => 1,
        ]);
        DB::table('tenant_contexts')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'organization_id' => $organization, 'created_at' => $now,
        ]);
        DB::table('service_provider_relationships')->insert([
            'organization_id' => $organization, 'provider_kind' => 'main', 'version' => 1, 'effective_at' => $now,
        ]);
        DB::table('user_masters')->insert(['id' => $account->value, 'email' => $email, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('customer_account_bindings')->insert(['user_id' => $account->value, 'organization_id' => $organization, 'created_at' => $now]);
        DB::table('credential_identities')->insert(['user_id' => $account->value]);
        DB::table('account_session_identities')->insert([
            'id' => $identity->value, 'user_id' => $account->value, 'context_kind' => 'customer',
            'business_id' => $organization, 'created_at' => $now,
        ]);
        $code = DB::table('user_masters')->where('id', $account->value)->value('user_code');

        return [$account, $identity, $code, $email, $organization];
    }

    private function transition(CanonicalIdentifier $account, string $before, string $next, int $version): void
    {
        $operation = CanonicalIdentifier::generate()->value;
        $now = now();
        DB::table('user_account_history')->insert([
            'operation_id' => $operation, 'user_id' => $account->value, 'prior_state' => $before,
            'next_state' => $next, 'version' => $version, 'actor_reference' => 'security-test',
            'reason' => 'Verified fixture', 'effective_at' => $now, 'recorded_at' => $now,
        ]);
        DB::table('user_masters')->where('id', $account->value)->update([
            'state' => $next, 'email_verified' => true, 'version' => $version, 'lifecycle_operation_id' => $operation,
            'lifecycle_actor' => 'security-test', 'lifecycle_reason' => 'Verified fixture', 'lifecycle_at' => $now,
        ]);
    }

    private function credentials(bool $breached = false): CredentialService
    {
        return new CredentialService(new class($breached) implements BreachChecker
        {
            public function __construct(private readonly bool $breached) {}

            public function isBreached(string $password): bool
            {
                return $this->breached;
            }
        }, $this->proofs, new class implements PasswordPolicyResolver
        {
            public function passwordPolicy(CanonicalIdentifier $scope, bool $protectedOwner = false): PasswordPolicy
            {
                return new PasswordPolicy(protectedOwner: $protectedOwner, minimum: $protectedOwner ? 15 : 8);
            }
        });
    }

    private function establish(CanonicalIdentifier $account): CanonicalIdentifier
    {
        $flow = $this->proofs->beginSetup($account);
        $this->assertTrue($this->proofs->proveSetup($account, $flow['id'], $flow['secret'], null, $flow['temporary']));
        $this->credentials()->establish($account, $flow['id'], $flow['secret'], self::PASSWORD);

        return $flow['id'];
    }

    private function setupPolicy(string $mode, string $otpChannel = 'email'): void
    {
        app()->instance(CredentialSetupPolicyResolver::class, new class($mode, $otpChannel) implements CredentialSetupPolicyResolver
        {
            public function __construct(private readonly string $mode, private readonly string $otpChannel) {}

            public function resolveOrdinarySetup(CanonicalIdentifier $scope): array
            {
                return [
                    'mode' => $this->mode,
                    'temporary_password_channel' => in_array($this->mode, ['temporary', 'both'], true) ? 'email' : null,
                    'otp_channel' => in_array($this->mode, ['otp', 'both'], true) ? $this->otpChannel : null,
                ];
            }
        });
    }

    private function denied(callable $call, string $message): void
    {
        try {
            $call();
            $this->fail('The security operation accepted an ineligible request.');
        } catch (InvalidArgumentException $error) {
            $this->assertSame($message, $error->getMessage());
        }
    }

    public function test_setup_requires_exact_current_proof_and_both_factors_then_consumes_it(): void
    {
        [$account] = $this->account();
        [$other] = $this->account();
        $this->setupPolicy('both', 'sms');
        $old = $this->proofs->beginSetup($account);
        $flow = $this->proofs->beginSetup($account);
        self::assertSame('email', $flow['temporary_password_channel']);
        self::assertSame('sms', $flow['otp_channel']);
        /** @var array<string, mixed> $setupPolicy */
        $setupPolicy = json_decode((string) DB::table('restricted_security_flows')->where('id', $flow['id']->value)->value('setup_policy'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('email', $setupPolicy['temporaryPasswordChannel']);
        self::assertSame('sms', $setupPolicy['otpChannel']);
        $call = fn () => $this->credentials()->establish($account, $flow['id'], $flow['secret'], self::PASSWORD);
        $this->denied(fn () => $this->proofs->proveSetup($account, $old['id'], $old['secret'], null, $old['temporary']), 'Restricted proof rejected.');
        $this->denied(fn () => $this->proofs->proveSetup($other, $flow['id'], $flow['secret'], null, $flow['temporary']), 'Restricted proof rejected.');
        $this->assertFalse($this->proofs->proveSetup($account, $flow['id'], $flow['secret'], null, $flow['temporary']));
        $this->denied($call, 'Incomplete setup proof.');
        $otp = $this->proofs->issueSetupOtp($account, $flow['id'], $flow['secret']);
        $this->assertTrue($this->proofs->proveSetup($account, $flow['id'], $flow['secret'], $otp, null));
        $initialPasswordEvents = DB::table('durable_outbox')->where('event', SecurityEventContracts::PASSWORD_CHANGED)
            ->where('payload->account', $account->value)->count();
        $this->denied(fn () => $this->credentials(true)->establish($account, $flow['id'], $flow['secret'], self::PASSWORD), 'Rejected credential.');
        self::assertSame($initialPasswordEvents, DB::table('durable_outbox')->where('event', SecurityEventContracts::PASSWORD_CHANGED)
            ->where('payload->account', $account->value)->count());

        $call();
        self::assertSame($initialPasswordEvents + 1, DB::table('durable_outbox')->where('event', SecurityEventContracts::PASSWORD_CHANGED)
            ->where('payload->account', $account->value)->count());

        $this->assertTrue(password_verify(self::PASSWORD, DB::table('credential_identities')->where('user_id', $account->value)->value('password_hash')));
        $this->assertDatabaseHas('restricted_security_flows', ['id' => $flow['id']->value, 'secret_verifier' => str_repeat('0', 64)]);
        $this->denied($call, 'Restricted proof rejected.');
        $this->assertDatabaseHas('user_masters', ['id' => $account->value, 'state' => 'Pending Verification']);
    }

    public function test_committed_password_changes_capture_secret_free_security_events_once(): void
    {
        [$account] = $this->account();
        $setupFlow = $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);

        $passwordEvents = fn () => DB::table('durable_outbox')->where('event', SecurityEventContracts::PASSWORD_CHANGED)
            ->where('payload->account', $account->value);
        $event = $passwordEvents()->where('payload->flow', $setupFlow->value)->first();
        self::assertNotNull($event);
        $setupPayload = json_decode($event->payload, true);
        self::assertSame($account->value, $setupPayload['account']);
        self::assertSame($setupFlow->value, $setupPayload['flow']);
        self::assertSame('initial_setup', $setupPayload['operation']);
        self::assertCount(3, $setupPayload);
        self::assertStringNotContainsString(self::PASSWORD, $event->payload);

        $flow = $this->proofs->beginPasswordChange($account, self::PASSWORD, null, $this->totp);
        $this->credentials()->change($account, $flow['id'], $flow['secret'], 'Updated-Secret-456');
        self::assertSame(2, $passwordEvents()->count());
        $change = $passwordEvents()
            ->where('payload->operation', 'password_change')->firstOrFail();
        $changePayload = json_decode($change->payload, true);
        self::assertSame($account->value, $changePayload['account']);
        self::assertSame($flow['id']->value, $changePayload['flow']);
        self::assertSame('password_change', $changePayload['operation']);
        self::assertCount(3, $changePayload);
        self::assertStringNotContainsString('Updated-Secret-456', $change->payload);

        $this->denied(fn () => $this->credentials()->change($account, $flow['id'], $flow['secret'], 'Another-Secret-789'),
            'Restricted proof rejected.');
        self::assertSame(2, $passwordEvents()->count());
    }

    public function test_password_change_rolls_back_when_security_event_registration_conflicts(): void
    {
        [$account] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $generation = DB::table('credential_identities')->where('user_id', $account->value)->value('generation');
        $flow = $this->proofs->beginPasswordChange($account, self::PASSWORD, null, $this->totp);
        $events = new EventRegistry;
        $events->register(SecurityEventContracts::PASSWORD_CHANGED, 'unapproved-owner');
        app()->instance(EventRegistry::class, $events);

        $this->denied(fn () => $this->credentials()->change($account, $flow['id'], $flow['secret'], 'Updated-Secret-456'),
            'Conflicting event registration.');

        self::assertSame($generation, DB::table('credential_identities')->where('user_id', $account->value)->value('generation'));
        self::assertSame(1, DB::table('durable_outbox')->where('event', SecurityEventContracts::PASSWORD_CHANGED)
            ->where('payload->account', $account->value)->count());
        self::assertTrue(password_verify(self::PASSWORD,
            DB::table('credential_identities')->where('user_id', $account->value)->value('password_hash')));
    }

    public function test_temporary_password_and_setup_session_have_independent_deadlines(): void
    {
        $this->freezeTime();
        [$account] = $this->account();
        $this->setupPolicy('temporary');
        app()->instance(SetupSessionValidityResolver::class, new class implements SetupSessionValidityResolver
        {
            public function minutes(CanonicalIdentifier $scope): int
            {
                return 15;
            }

            public function temporaryPasswordMinutes(CanonicalIdentifier $scope): int
            {
                return 5;
            }

            public function policy(CanonicalIdentifier $scope): array
            {
                return ['sessionMinutes' => 15, 'temporaryPasswordMinutes' => 5, 'provenance' => ['source' => 'test']];
            }
        });
        $flow = $this->proofs->beginSetup($account);
        $row = DB::table('restricted_security_flows')->where('id', $flow['id']->value)->first();
        self::assertSame(now()->addMinutes(15)->toDateTimeString(), CarbonImmutable::parse($row->expires_at)->toDateTimeString());
        self::assertSame(now()->addMinutes(5)->toDateTimeString(), CarbonImmutable::parse($row->temporary_expires_at)->toDateTimeString());
        self::assertSame('5', (string) json_decode($row->setup_policy, true)['temporaryPasswordMinutes']);
        try {
            DB::transaction(fn () => DB::table('restricted_security_flows')->where('id', $flow['id']->value)
                ->update(['expires_at' => now()->addHour()]));
            self::fail('An issued setup deadline was extended.');
        } catch (QueryException) {
            self::assertDatabaseHas('restricted_security_flows', ['id' => $flow['id']->value, 'expires_at' => $row->expires_at]);
        }

        $this->travel(5)->minutes();
        self::assertFalse($this->proofs->proveSetup($account, $flow['id'], $flow['secret'], null, $flow['temporary']));
        $this->travel(10)->minutes();
        $this->denied(fn () => $this->proofs->proveSetup($account, $flow['id'], $flow['secret'], null, null), 'Restricted proof rejected.');
    }

    public function test_credential_write_resolves_policy_for_account_and_rechecks_it_at_commit(): void
    {
        [$account, , , , $business] = $this->account();
        $flow = $this->proofs->beginSetup($account);
        self::assertTrue($this->proofs->proveSetup($account, $flow['id'], $flow['secret'], null, $flow['temporary']));
        $resolver = new class implements PasswordPolicyResolver
        {
            public int $calls = 0;

            public array $scopes = [];

            public function passwordPolicy(CanonicalIdentifier $scope, bool $protectedOwner = false): PasswordPolicy
            {
                $this->calls++;
                $this->scopes[] = $scope->value;

                return new PasswordPolicy(minimum: 24, protectedOwner: $protectedOwner);
            }
        };
        $service = new CredentialService(new class implements BreachChecker
        {
            public function isBreached(string $password): bool
            {
                return false;
            }
        }, $this->proofs, $resolver);

        $this->denied(fn () => $service->establish($account, $flow['id'], $flow['secret'], 'Short-password-1'), 'Password does not meet effective policy.');
        $service->establish($account, $flow['id'], $flow['secret'], 'Effective-policy-password-123');

        self::assertSame(3, $resolver->calls);
        self::assertSame([$business, $business, $business], $resolver->scopes);
    }

    public function test_missing_setup_validity_and_totp_rate_governance_block_only_dependent_flows(): void
    {
        [$account] = $this->account();
        app()->instance(SetupSessionValidityResolver::class, new class implements SetupSessionValidityResolver
        {
            public function minutes(CanonicalIdentifier $scope): int
            {
                throw new InvalidArgumentException('Setup session validity governance unavailable.');
            }

            public function temporaryPasswordMinutes(CanonicalIdentifier $scope): int
            {
                throw new InvalidArgumentException('Temporary Password validity governance unavailable.');
            }

            public function policy(CanonicalIdentifier $scope): array
            {
                throw new InvalidArgumentException('Setup session validity governance unavailable.');
            }
        });
        $this->denied(fn () => $this->proofs->beginSetup($account), 'Setup session validity governance unavailable.');
        $this->assertDatabaseMissing('restricted_security_flows', ['user_id' => $account->value, 'purpose' => 'initial-setup']);

        app()->instance(TotpChallengePolicyResolver::class, new class implements TotpChallengePolicyResolver
        {
            public function limits(CanonicalIdentifier $scope): array
            {
                throw new InvalidArgumentException('TOTP challenge rate governance unavailable.');
            }
        });
        $this->denied(fn () => $this->totp->challenge($account, '000000'), 'TOTP challenge rate governance unavailable.');
        $this->assertDatabaseMissing('totp_authenticators', ['user_id' => $account->value]);
    }

    public function test_totp_challenge_uses_current_attempt_and_window_limits(): void
    {
        $this->freezeTime();
        [$account] = $this->account();
        $this->establish($account);
        $flow = $this->proofs->beginEnrollment($account, self::PASSWORD);
        $seed = $this->totp->prepareEnrollment($account, $flow['id'], $flow['secret']);
        $this->totp->enroll($account, $flow['id'], $flow['secret'], $seed, $this->totpCode($seed));
        app()->instance(TotpChallengePolicyResolver::class, new class implements TotpChallengePolicyResolver
        {
            public function limits(CanonicalIdentifier $scope): array
            {
                return ['attempts' => 5, 'windowSeconds' => 60];
            }
        });
        $wrongCode = $this->totpCode($seed) === '000000' ? '000001' : '000000';

        self::assertFalse($this->totp->challenge($account, $wrongCode));
        self::assertFalse($this->totp->challenge($account, $wrongCode));
        app()->instance(TotpChallengePolicyResolver::class, new class implements TotpChallengePolicyResolver
        {
            public function limits(CanonicalIdentifier $scope): array
            {
                return ['attempts' => 3, 'windowSeconds' => 300];
            }
        });
        self::assertFalse($this->totp->challenge($account, $wrongCode));
        self::assertFalse($this->totp->challenge($account, $wrongCode));
        $this->assertDatabaseHas('totp_challenge_state', ['user_id' => $account->value, 'failed_attempts' => 3]);
        try {
            DB::transaction(fn () => DB::table('totp_challenge_state')->where('user_id', $account->value)
                ->update(['blocked_until' => null]));
            self::fail('An active account-wide TOTP block was cleared.');
        } catch (QueryException) {
            $this->assertDatabaseHas('totp_challenge_state', ['user_id' => $account->value, 'failed_attempts' => 3]);
        }
        $authenticator = DB::table('totp_authenticators')->where('user_id', $account->value)->first();
        DB::table('totp_authenticators')->where('user_id', $account->value)->delete();
        DB::table('totp_authenticators')->insert([
            'user_id' => $account->value, 'encrypted_secret' => $authenticator->encrypted_secret,
            'last_step' => $authenticator->last_step, 'enrolled_at' => $authenticator->enrolled_at,
        ]);
        self::assertFalse($this->totp->challenge($account, $wrongCode));
        $this->assertDatabaseHas('totp_challenge_state', ['user_id' => $account->value, 'failed_attempts' => 3]);
        app()->instance(TotpChallengePolicyResolver::class, new class implements TotpChallengePolicyResolver
        {
            public function limits(CanonicalIdentifier $scope): array
            {
                return ['attempts' => 5, 'windowSeconds' => 60];
            }
        });
        self::assertFalse($this->totp->challenge($account, $wrongCode));
        $this->assertDatabaseHas('totp_challenge_state', ['user_id' => $account->value, 'failed_attempts' => 3]);
        $this->travel(60)->seconds();
        self::assertFalse($this->totp->challenge($account, $wrongCode));
        $this->travel(240)->seconds();
        self::assertFalse($this->totp->challenge($account, $wrongCode));
        $this->assertDatabaseHas('totp_challenge_state', ['user_id' => $account->value, 'failed_attempts' => 1]);
        app()->instance(TotpChallengePolicyResolver::class, new class implements TotpChallengePolicyResolver
        {
            public function limits(CanonicalIdentifier $scope): array
            {
                return ['attempts' => 2, 'windowSeconds' => 60];
            }
        });
        $this->denied(fn () => $this->totp->challenge($account, $wrongCode), 'TOTP challenge rate governance unavailable.');
    }

    public function test_totp_challenge_serializes_policy_reads_against_concurrent_postgresql_changes(): void
    {
        $this->freezeTime();
        [$account] = $this->account();
        $this->establish($account);
        $flow = $this->proofs->beginEnrollment($account, self::PASSWORD);
        $seed = $this->totp->prepareEnrollment($account, $flow['id'], $flow['secret']);
        $this->totp->enroll($account, $flow['id'], $flow['secret'], $seed, $this->totpCode($seed));
        $wrong = $this->totpCode($seed) === '000000' ? '000001' : '000000';
        $policy = \Mockery::mock(TotpChallengePolicyResolver::class);
        $policy->shouldReceive('limits')->once()->andReturnUsing(function (): array {
            SessionSettings::serializePolicy();

            return ['attempts' => 5, 'windowSeconds' => 60];
        });
        app()->instance(TotpChallengePolicyResolver::class, $policy);
        // Publish the synthetic fixture and release its transaction-scoped locks before contention.
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }
        DB::beginTransaction();
        config(['database.connections.gf04a_totp_second' => config('database.connections.pgsql')]);
        $second = DB::connection('gf04a_totp_second');
        $second->beginTransaction();
        try {
            $second->select("SELECT pg_advisory_xact_lock(hashtextextended('cbms-independent-administrative-paths', 0))");
            DB::statement("SET LOCAL lock_timeout TO '100ms'");
            try {
                $this->totp->challenge($account, $wrong);
                self::fail('A TOTP challenge bypassed the account-wide serialization lock.');
            } catch (QueryException $error) {
                self::assertSame('55P03', $error->getCode());
            }
            $this->assertDatabaseMissing('totp_challenge_state', ['user_id' => $account->value, 'failed_attempts' => 1]);
        } finally {
            $second->rollBack();
            DB::purge('gf04a_totp_second');
        }
        self::assertFalse($this->totp->challenge($account, $wrong));
        $this->assertDatabaseHas('totp_challenge_state', ['user_id' => $account->value, 'failed_attempts' => 1]);
    }

    public function test_waiting_recovery_cannot_issue_against_a_superseded_generation(): void
    {
        [$account, , , , $organization] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        DB::table('business_entities')->where('id', $organization)->update([
            'state' => 'Active', 'version' => 2, 'lifecycle_operation_id' => CanonicalIdentifier::generate()->value,
            'lifecycle_actor' => 'Fixture', 'lifecycle_reason' => 'Fixture activation', 'lifecycle_effective_at' => now(),
        ]);
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }
        DB::beginTransaction();
        SecurityAccounts::lock($account);
        $barrier = $this->securityFenceBarrier();
        $worker = $this->startSecurityFenceWorker('recovery', $account, $barrier);
        $this->waitForSecurityFenceReady($barrier);
        file_put_contents($barrier.'/attempt', 'go', LOCK_EX);
        $this->waitForSecurityFenceLock($barrier);
        $issued = $this->proofs->issueAdministrativeRecovery($account, AdministrativeRecoveryPurpose::Password);
        file_put_contents($barrier.'/release', 'go', LOCK_EX);
        DB::commit();
        DB::beginTransaction();
        self::assertSame('completed', $this->finishSecurityFenceWorker($worker, $barrier));
        self::assertFileExists($barrier.'/stale');
        self::assertDatabaseHas('restricted_security_flows', ['id' => $issued['id']->value,
            'user_id' => $account->value, 'credential_generation' => 3, 'ended_at' => null]);
        self::assertSame(1, DB::table('restricted_security_flows')->where('user_id', $account->value)->whereNull('ended_at')->count());
        $this->removeSecurityFenceBarrier($barrier);
    }

    public function test_independent_postgresql_processes_share_policy_and_account_lock_order(): void
    {
        [$account] = $this->account();
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }
        DB::beginTransaction();

        foreach ([['account', 'policy'], ['policy', 'account']] as [$first, $second]) {
            if ($first === 'account') {
                SecurityAccounts::lockMany($account);
            } else {
                SessionSettings::serializePolicy();
            }
            $barrier = $this->securityFenceBarrier();
            $worker = $this->startSecurityFenceWorker($second, $account, $barrier);
            $this->waitForSecurityFenceReady($barrier);
            file_put_contents($barrier.'/attempt', 'go', LOCK_EX);
            $this->waitForSecurityFenceLock($barrier);
            if ($first === 'policy') {
                self::assertSame($account->value, DB::table('user_masters')->where('id', $account->value)
                    ->lockForUpdate()->value('id'));
            }
            file_put_contents($barrier.'/release', 'go', LOCK_EX);
            DB::commit();
            DB::beginTransaction();
            self::assertSame('completed', $this->finishSecurityFenceWorker($worker, $barrier));
            self::assertFileExists($barrier.'/acquired');
            $this->removeSecurityFenceBarrier($barrier);
        }
    }

    public function test_independent_processes_admit_and_rotate_the_exact_session_credential(): void
    {
        [$account, $identity, $code, $email, $business] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }
        DB::beginTransaction();

        $admitted = $this->runSessionLedgerWorker('admit', [
            'account' => $account->value, 'identity' => $identity->value, 'user_code' => $code,
            'email' => $email, 'business' => $business, 'password' => self::PASSWORD,
        ]);
        $session = CanonicalIdentifier::fromString($admitted['id']);
        $this->assertDatabaseHas('normal_sessions', ['id' => $session->value, 'identity_id' => $identity->value,
            'state' => 'Active', 'generation' => 1]);

        $rotated = $this->runSessionLedgerWorker('refresh', [
            'account' => $account->value, 'business' => $business, 'id' => $session->value, 'secret' => $admitted['secret'],
        ]);
        self::assertNotSame($admitted['secret'], $rotated['secret']);
        $this->assertDatabaseHas('normal_sessions', ['id' => $session->value, 'state' => 'Active', 'generation' => 2]);
        $this->assertDatabaseHas('retired_session_verifiers', ['session_id' => $session->value]);

        $ledger = new SessionLedger($this->verifiers, $this->totp, $this->binding($business), new SessionPolicy);
        $this->denied(fn () => $ledger->refresh($account, $session, $admitted['secret']), 'Session credential rejected.');
        $this->assertDatabaseHas('normal_sessions', ['id' => $session->value, 'state' => 'Revoked', 'generation' => 2]);
    }

    /** @param array<string, string> $input
     * @return array{id: string, secret: string}
     */
    private function runSessionLedgerWorker(string $action, array $input): array
    {
        $config = config('database.connections.pgsql');
        $environment = array_merge(getenv() ?: [], [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_HOST' => (string) $config['host'],
            'DB_PORT' => (string) $config['port'], 'DB_DATABASE' => (string) $config['database'],
            'DB_USERNAME' => (string) $config['username'], 'DB_PASSWORD' => (string) $config['password'],
            'CBMS_TEST_DB_MODE' => 'fixture', 'CBMS_SESSION_LEDGER_ACTION' => $action,
            'CBMS_SESSION_LEDGER_INPUT' => base64_encode(json_encode($input, JSON_THROW_ON_ERROR)),
        ]);
        $pipes = [];
        $process = proc_open([PHP_BINARY, __DIR__.'/../Support/session-ledger-concurrency-worker.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2), $environment);
        if (! is_resource($process)) {
            throw new RuntimeException('Independent session process failed to start.');
        }
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);
        if ($status !== 0) {
            throw new RuntimeException('Independent session process failed with status '.$status.': '.trim((string) $error));
        }
        $result = json_decode((string) $output, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($result) || ! is_string($result['id'] ?? null) || ! is_string($result['secret'] ?? null)) {
            throw new RuntimeException('Independent session process returned an invalid result.');
        }

        return ['id' => $result['id'], 'secret' => $result['secret']];
    }

    private function securityFenceBarrier(): string
    {
        $path = sys_get_temp_dir().'/cbms-security-fence-'.bin2hex(random_bytes(8));
        if (! mkdir($path, 0700)) {
            throw new RuntimeException('Security fence barrier could not be created.');
        }
        $this->securityFenceDirectories[] = $path;

        return $path;
    }

    /** @return array{resource, array{0: resource, 1: resource, 2: resource}} */
    private function startSecurityFenceWorker(string $action, CanonicalIdentifier $account, string $barrier): array
    {
        $config = config('database.connections.pgsql');
        $environment = array_merge(getenv() ?: [], [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_HOST' => (string) $config['host'],
            'DB_PORT' => (string) $config['port'], 'DB_DATABASE' => (string) $config['database'],
            'DB_USERNAME' => (string) $config['username'], 'DB_PASSWORD' => (string) $config['password'],
            'CBMS_TEST_DB_MODE' => 'fixture', 'CBMS_SECURITY_FENCE_ACTION' => $action,
            'CBMS_SECURITY_FENCE_ACCOUNT' => $account->value, 'CBMS_SECURITY_FENCE_BARRIER' => $barrier,
        ]);
        $pipes = [];
        $process = proc_open([PHP_BINARY, __DIR__.'/../Support/security-fence-concurrency-worker.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2), $environment);
        if (! is_resource($process)) {
            throw new RuntimeException('PostgreSQL security fence worker failed to start.');
        }
        $this->securityFenceProcesses[] = $process;
        fclose($pipes[0]);

        return [$process, $pipes];
    }

    private function waitForSecurityFenceReady(string $barrier): void
    {
        $deadline = microtime(true) + 15;
        while (! is_file($barrier.'/ready')) {
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('PostgreSQL security fence worker did not become ready.');
            }
            usleep(10_000);
        }
    }

    private function waitForSecurityFenceLock(string $barrier): void
    {
        $deadline = microtime(true) + 15;
        $pid = (int) file_get_contents($barrier.'/pid');
        do {
            $waiting = DB::selectOne('SELECT EXISTS (SELECT 1 FROM pg_locks WHERE pid = ? AND locktype = ? AND NOT granted) AS waiting', [$pid, 'advisory']);
            if ($waiting !== null && in_array($waiting->waiting, [true, 't', 1, '1'], true)) {
                return;
            }
            usleep(10_000);
        } while (microtime(true) < $deadline);
        throw new RuntimeException('Independent PostgreSQL process did not wait on the shared security fence.');
    }

    /** @param array{resource, array{0: resource, 1: resource, 2: resource}} $worker */
    private function finishSecurityFenceWorker(array $worker, string $barrier): string
    {
        [$process, $pipes] = $worker;
        $deadline = microtime(true) + 15;
        do {
            $status = proc_get_status($process);
            if (! $status['running']) {
                break;
            }
            usleep(10_000);
        } while (microtime(true) < $deadline);
        if (($status['running'] ?? false) === true) {
            proc_terminate($process);
            throw new RuntimeException('PostgreSQL security fence worker did not finish.');
        }
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        if (($status['exitcode'] ?? 1) !== 0) {
            throw new RuntimeException('PostgreSQL security fence worker failed: '.trim((string) $stderr.' '.(string) $stdout));
        }
        $result = is_file($barrier.'/result') ? trim((string) file_get_contents($barrier.'/result')) : '';
        if ($result !== 'completed') {
            throw new RuntimeException('PostgreSQL security fence worker returned no result.');
        }

        return $result;
    }

    private function removeSecurityFenceBarrier(string $directory): void
    {
        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                unlink($directory.'/'.$entry);
            }
        }
        rmdir($directory);
        $this->securityFenceDirectories = array_values(array_filter(
            $this->securityFenceDirectories,
            static fn (string $path): bool => $path !== $directory,
        ));
    }

    public function test_otp_resend_timers_and_wrong_attempts_use_the_same_counters_after_replacement(): void
    {
        $this->freezeTime();
        [$account] = $this->account();
        $this->setupPolicy('otp');
        $flow = $this->proofs->beginSetup($account);
        $otp = $this->proofs->issueSetupOtp($account, $flow['id'], $flow['secret']);
        $this->denied(fn () => $this->proofs->issueSetupOtp($account, $flow['id'], $flow['secret']), 'OTP resend interval.');
        for ($n = 0; $n < 5; $n++) {
            $this->assertFalse($this->proofs->proveSetup($account, $flow['id'], $flow['secret'], 'bad', null));
        }
        $this->assertFalse($this->proofs->proveSetup($account, $flow['id'], $flow['secret'], $otp, null));
        $replacement = $this->proofs->beginSetup($account);
        for ($n = 0; $n < 3; $n++) {
            $this->travel(60)->seconds();
            $this->proofs->issueSetupOtp($account, $replacement['id'], $replacement['secret']);
        }
        $this->travel(60)->seconds();

        $this->denied(fn () => $this->proofs->issueSetupOtp($account, $replacement['id'], $replacement['secret']), 'OTP allowance exhausted.');

        $this->assertNotNull(DB::table('otp_channels')->where('user_id', $account->value)->value('blocked_until'));
        $this->denied(fn () => $this->proofs->issueSetupOtp($account, $replacement['id'], $replacement['secret']), 'OTP temporarily unavailable.');
    }

    public function test_enrollment_requires_password_proof_and_the_seed_issued_for_that_flow(): void
    {
        $this->freezeTime();
        [$account] = $this->account();
        $this->establish($account);
        $this->denied(fn () => $this->proofs->beginEnrollment($account, 'wrong'), 'Enrollment unavailable.');
        $flow = $this->proofs->beginEnrollment($account, self::PASSWORD);
        $seed = $this->totp->prepareEnrollment($account, $flow['id'], $flow['secret']);
        $foreign = random_bytes(20);
        $this->denied(fn () => $this->totp->enroll($account, $flow['id'], $flow['secret'], $foreign, $this->totpCode($foreign)), 'Invalid authenticator proof.');

        $this->totp->enroll($account, $flow['id'], $flow['secret'], $seed, $this->totpCode($seed));

        $this->assertFalse($this->totp->challenge($account, $this->totpCode($seed)));
        $this->travel(30)->seconds();
        $this->assertTrue($this->totp->challenge($account, $this->totpCode($seed)));
        $this->assertFalse($this->totp->challenge($account, $this->totpCode($seed)));
        $this->denied(fn () => $this->totp->prepareEnrollment($account, $flow['id'], $flow['secret']), 'Restricted proof rejected.');
    }

    private function totpCode(string $secret): string
    {
        $counter = pack('J', intdiv(now()->getTimestamp(), 30));
        $digest = hash_hmac('sha1', $counter, $secret, true);
        $parts = unpack('Ncode', substr($digest, ord(substr($digest, -1)) & 15, 4));

        return sprintf('%06d', ($parts['code'] & 0x7FFFFFFF) % 1000000);
    }

    private function binding(string $business): SessionBindingProvider
    {
        return new class($business) implements SessionBindingProvider
        {
            public int $generation = 1;

            public function __construct(private readonly string $business) {}

            public function current(CanonicalIdentifier $account, string $kind, string $business): ?SessionBinding
            {
                return $kind === 'customer' && $business === $this->business
                    ? new SessionBinding('web', null, null, CanonicalIngress::fromVerifiedMapping('org.example.test', 'org.example.test', 'organization', $this->generation))
                    : null;
            }
        };
    }

    public function test_session_admission_uses_current_identity_and_rotates_only_for_the_exact_holder(): void
    {
        [$account, $identity, $code, $email, $business] = $this->account();
        $this->establish($account);
        $resolver = $this->binding($business);
        $ledger = new SessionLedger($this->verifiers, $this->totp, $resolver, new SessionPolicy(web: 1));
        $loginEvents = DB::table('durable_outbox')->where('event', SecurityEventContracts::LOGIN_SUCCEEDED)->count();
        $replayEvents = DB::table('durable_outbox')->where('event', SecurityEventContracts::TOKEN_REPLAY)->count();
        $admit = fn () => $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $this->denied($admit, 'Normal admission rejected.');
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $this->denied(fn () => $ledger->admit($account, $identity, $code, 'email', $email, 'wrong'), 'Normal admission rejected.');
        $this->denied(fn () => $ledger->admit($account, $identity, $code, 'mobile', $email, self::PASSWORD), 'Normal admission rejected.');
        $session = $admit();
        $id = CanonicalIdentifier::fromString($session['id']);
        self::assertSame($loginEvents + 1, DB::table('durable_outbox')->where('event', SecurityEventContracts::LOGIN_SUCCEEDED)->count());
        $loginEvent = DB::table('durable_outbox')->where('event', SecurityEventContracts::LOGIN_SUCCEEDED)
            ->where('payload->session', $id->value)->first();
        self::assertNotNull($loginEvent);
        $loginPayload = json_decode((string) $loginEvent->payload, true, 512, JSON_THROW_ON_ERROR);
        ksort($loginPayload);
        self::assertSame(['account' => $account->value, 'client' => 'web', 'session' => $id->value], $loginPayload);
        self::assertStringNotContainsString($session['secret'], (string) $loginEvent->payload);
        self::assertStringNotContainsString(self::PASSWORD, (string) $loginEvent->payload);
        $this->denied($admit, 'Normal admission rejected.');
        self::assertSame($loginEvents + 1, DB::table('durable_outbox')->where('event', SecurityEventContracts::LOGIN_SUCCEEDED)->count());
        $this->denied(fn () => $ledger->refresh($account, $id, 'unknown'), 'Session credential rejected.');
        $this->assertDatabaseHas('normal_sessions', ['id' => $id->value, 'state' => 'Active', 'generation' => 1]);
        $next = $ledger->refresh($account, $id, $session['secret']);
        $this->assertNotSame($session['secret'], $next);

        $this->denied(fn () => $ledger->refresh($account, $id, $session['secret']), 'Session credential rejected.');

        $this->assertDatabaseHas('normal_sessions', ['id' => $id->value, 'state' => 'Revoked', 'generation' => 2]);
        self::assertSame($replayEvents + 1, DB::table('durable_outbox')->where('event', SecurityEventContracts::TOKEN_REPLAY)->count());
        $replayEvent = DB::table('durable_outbox')->where('event', SecurityEventContracts::TOKEN_REPLAY)
            ->where('payload->session', $id->value)->first();
        self::assertNotNull($replayEvent);
        self::assertSame(['account' => $account->value, 'session' => $id->value],
            json_decode((string) $replayEvent->payload, true, 512, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString($session['secret'], (string) $replayEvent->payload);
        self::assertStringNotContainsString(self::PASSWORD, (string) $replayEvent->payload);
        $this->denied(fn () => $ledger->refresh($account, $id, $next), 'Session credential rejected.');
        self::assertSame($replayEvents + 1, DB::table('durable_outbox')->where('event', SecurityEventContracts::TOKEN_REPLAY)->count());
    }

    public function test_own_security_activity_is_account_bound_secret_free_and_bounded(): void
    {
        [$account, $identity, $code, $email, $business] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $ledger = new SessionLedger($this->verifiers, $this->totp, $this->binding($business), new SessionPolicy);
        $issued = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $current = CanonicalIdentifier::fromString($issued['id']);

        $activity = $ledger->ownSecurityActivity($account, $current, $issued['secret'], 1);

        self::assertCount(1, $activity);
        self::assertSame(SecurityEventContracts::LOGIN_SUCCEEDED, $activity[0]['event']);
        self::assertSame($current->value, $activity[0]['session']);
        self::assertMatchesRegularExpression('/(Z|\+00:00)$/', $activity[0]['recorded_at']);
        self::assertStringNotContainsString($issued['secret'], json_encode($activity, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString(self::PASSWORD, json_encode($activity, JSON_THROW_ON_ERROR));

        $this->denied(fn () => $ledger->ownSecurityActivity($account, $current, $issued['secret'], 0), 'Invalid security activity limit.');
    }

    public function test_current_logout_records_security_activity_once_without_secret_material(): void
    {
        [$account, $identity, $code, $email, $business] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $ledger = new SessionLedger($this->verifiers, $this->totp, $this->binding($business), new SessionPolicy);
        $issued = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $session = CanonicalIdentifier::fromString($issued['id']);

        self::assertSame('logged_out', $ledger->logout($account, $session, $issued['secret']));
        self::assertSame('logged_out', $ledger->logout($account, $session, $issued['secret']));

        $event = DB::table('durable_outbox')->where('event', SecurityEventContracts::SESSION_LOGGED_OUT)
            ->where('payload->session', $session->value)->firstOrFail();
        self::assertSame(['account' => $account->value, 'session' => $session->value],
            json_decode((string) $event->payload, true, 512, JSON_THROW_ON_ERROR));
        self::assertSame(1, DB::table('durable_outbox')->where('event', SecurityEventContracts::SESSION_LOGGED_OUT)
            ->where('payload->session', $session->value)->count());
        self::assertStringNotContainsString($issued['secret'], (string) $event->payload);
    }

    public function test_current_logout_replay_returns_the_actual_revoked_or_expired_terminal_state(): void
    {
        $this->freezeTime();
        [$account, $identity, $code, $email, $business] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $ledger = new SessionLedger($this->verifiers, $this->totp, $this->binding($business), new SessionPolicy(idleMinutes: 1, absoluteMinutes: 2));
        $current = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $revoked = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $currentId = CanonicalIdentifier::fromString($current['id']);
        $revokedId = CanonicalIdentifier::fromString($revoked['id']);

        $ledger->revokeOwn($account, $currentId, $current['secret'], self::PASSWORD, null, [$revokedId]);
        self::assertSame('revoked', $ledger->logout($account, $revokedId, $revoked['secret']));

        $expired = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $this->travel(2)->minutes();
        self::assertSame('expired', $ledger->logout(
            $account, CanonicalIdentifier::fromString($expired['id']), $expired['secret'],
        ));
    }

    public function test_selected_revocation_returns_each_target_terminal_outcome_without_repeating_effects(): void
    {
        $this->freezeTime();
        [$account, $identity, $code, $email, $business] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $ledger = new SessionLedger($this->verifiers, $this->totp, $this->binding($business),
            new SessionPolicy(web: 4, idleMinutes: 1, absoluteMinutes: 2));
        $active = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $loggedOut = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $expired = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $activeId = CanonicalIdentifier::fromString($active['id']);
        $loggedOutId = CanonicalIdentifier::fromString($loggedOut['id']);
        $expiredId = CanonicalIdentifier::fromString($expired['id']);

        $ledger->logout($account, $loggedOutId, $loggedOut['secret']);
        $this->travel(2)->minutes();
        $current = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $currentId = CanonicalIdentifier::fromString($current['id']);
        self::assertSame([
            ['session' => $activeId->value, 'outcome' => 'expired'],
            ['session' => $loggedOutId->value, 'outcome' => 'logged_out'],
            ['session' => $expiredId->value, 'outcome' => 'expired'],
        ], $ledger->revokeOwn($account, $currentId, $current['secret'], self::PASSWORD, null,
            [$activeId, $loggedOutId, $expiredId]));

        self::assertSame([
            ['session' => $activeId->value, 'outcome' => 'expired'],
            ['session' => $loggedOutId->value, 'outcome' => 'logged_out'],
            ['session' => $expiredId->value, 'outcome' => 'expired'],
        ], $ledger->revokeOwn($account, $currentId, $current['secret'], self::PASSWORD, null,
            [$activeId, $loggedOutId, $expiredId]));
        self::assertSame(0, DB::table('durable_outbox')->where('event', SecurityEventContracts::SESSION_REVOKED)
            ->where('payload->operation', 'sessions.revoke_own')->count());
    }

    public function test_password_policy_change_admits_only_a_restricted_password_update_flow(): void
    {
        [$account, $identity, $code, $email, $business] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $policy = new class implements PasswordPolicyResolver
        {
            public function passwordPolicy(CanonicalIdentifier $scope, bool $protectedOwner = false): PasswordPolicy
            {
                return new PasswordPolicy(minimum: 24, protectedOwner: $protectedOwner);
            }
        };
        $ledger = new SessionLedger($this->verifiers, $this->totp, $this->binding($business), new SessionPolicy, $policy, $this->proofs);

        $flow = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);

        self::assertSame('password-change', $flow['purpose']);
        self::assertTrue($flow['restricted']);
        $this->assertDatabaseMissing('normal_sessions', ['identity_id' => $identity->value, 'state' => 'Active']);
        $service = new CredentialService(new class implements BreachChecker
        {
            public function isBreached(string $password): bool
            {
                return false;
            }
        }, $this->proofs, $policy);
        $service->change($account, CanonicalIdentifier::fromString($flow['id']), $flow['secret'], 'New-Long-Password-251-Extra');
        $this->assertDatabaseHas('credential_identities', ['user_id' => $account->value, 'generation' => 3]);
    }

    public function test_expiry_is_effective_at_deadline_and_logout_and_account_revocation_are_terminal(): void
    {
        $this->freezeTime();
        [$account, $identity, $code, $email, $business] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $ledger = new SessionLedger($this->verifiers, $this->totp, $this->binding($business), new SessionPolicy(idleMinutes: 1, absoluteMinutes: 2));
        $admit = fn () => $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $first = $admit();
        $second = $admit();
        $ended = CanonicalIdentifier::fromString($first['id']);
        $expiring = CanonicalIdentifier::fromString($second['id']);
        $ledger->logout($account, $ended, $first['secret']);
        $ledger->logout($account, $ended, $first['secret']);
        $this->travel(30)->seconds();
        $ledger->continueSession($account, $expiring, $second['secret']);
        $this->travel(60)->seconds();
        $this->denied(fn () => $ledger->refresh($account, $expiring, $second['secret']), 'Session credential rejected.');
        $third = $admit();

        $this->transition($account, 'Active', 'Suspended', 3);

        $this->assertDatabaseHas('normal_sessions', ['id' => $first['id'], 'state' => 'Logged Out']);
        $this->assertDatabaseHas('normal_sessions', ['id' => $second['id'], 'state' => 'Expired']);
        $this->assertDatabaseHas('normal_sessions', ['id' => $third['id'], 'state' => 'Revoked']);
        $this->denied($admit, 'Normal admission rejected.');
    }

    public function test_password_change_requires_current_proof_rejects_history_and_revokes_existing_session(): void
    {
        [$account, $identity, $code, $email, $business] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $ledger = new SessionLedger($this->verifiers, $this->totp, $this->binding($business), new SessionPolicy);
        $session = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $this->denied(fn () => $this->proofs->beginPasswordChange($account, 'wrong', null, $this->totp), 'Credential change unavailable.');
        $flow = $this->proofs->beginPasswordChange($account, self::PASSWORD, null, $this->totp);
        $service = $this->credentials();
        $this->denied(fn () => $service->change($account, $flow['id'], $flow['secret'], self::PASSWORD), 'Rejected credential history.');
        $this->denied(fn () => $service->change($account, $flow['id'], $flow['secret'], 'space password'), 'Password does not meet effective policy.');

        $service->change($account, $flow['id'], $flow['secret'], 'Changed-Example-253');

        $this->assertDatabaseHas('normal_sessions', ['id' => $session['id'], 'state' => 'Revoked']);
        $this->assertDatabaseHas('credential_identities', ['user_id' => $account->value, 'generation' => 3]);
        $this->denied(fn () => $service->change($account, $flow['id'], $flow['secret'], 'Replayed-Example-254'), 'Restricted proof rejected.');
    }

    public function test_account_state_fences_mobile_activation_without_consuming_tenant_desktop_activation(): void
    {
        [$account, $identity, $code, $email] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $binding = new class implements SessionBindingProvider
        {
            public SessionBinding $binding;

            public function current(CanonicalIdentifier $account, string $kind, string $business): ?SessionBinding
            {
                return $this->binding;
            }
        };
        $mobile = new SessionBinding('mobile', 'fixture-mobile', 1, null, 1);
        $desktop = new SessionBinding('desktop', 'fixture-tenant-desktop', 7, null);
        $ledger = new SessionLedger($this->verifiers, $this->totp, $binding, new SessionPolicy);
        $admit = fn () => $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $binding->binding = $mobile;
        $oldMobile = $admit();
        $binding->binding = $desktop;
        $oldDesktop = $admit();
        $this->transition($account, 'Active', 'Deactivated', 3);
        $this->transition($account, 'Deactivated', 'Active', 4);
        $this->assertDatabaseHas('credential_identities', ['user_id' => $account->value, 'user_activation_generation' => 2]);
        $this->assertDatabaseHas('normal_sessions', ['id' => $oldMobile['id'], 'state' => 'Revoked']);
        $this->assertDatabaseHas('normal_sessions', ['id' => $oldDesktop['id'], 'state' => 'Revoked']);

        $binding->binding = $mobile;
        $this->denied($admit, 'Normal admission rejected.');
        $binding->binding = new SessionBinding('mobile', 'fixture-mobile-new', 2, null, 2);
        self::assertArrayHasKey('id', $admit());
        $binding->binding = $desktop;
        $newDesktop = $admit();
        $this->assertDatabaseHas('normal_sessions', [
            'id' => $newDesktop['id'], 'client' => 'desktop', 'instance_key' => 'fixture-tenant-desktop', 'instance_generation' => 7,
        ]);
    }

    public function test_combined_recovery_requires_new_password_and_reenrollment_before_normal_access(): void
    {
        $this->freezeTime();
        [$account, $identity, $code, $email, $business] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $initial = $this->proofs->beginEnrollment($account, self::PASSWORD);
        $oldSeed = $this->totp->prepareEnrollment($account, $initial['id'], $initial['secret']);
        $this->totp->enroll($account, $initial['id'], $initial['secret'], $oldSeed, $this->totpCode($oldSeed));
        $this->travel(30)->seconds();
        $ledger = new SessionLedger($this->verifiers, $this->totp, $this->binding($business), new SessionPolicy);
        $old = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD, $this->totpCode($oldSeed));

        $effects = new class implements AdministrativeRecoveryEffects
        {
            public ?AdministrativeRecoveryPurpose $outcome = null;

            public function verify(TrustedContext $actor, CanonicalIdentifier $session, CanonicalIdentifier $target, AdministrativeRecoveryPurpose $purpose, string $reason): void {}

            public function initiated(TrustedContext $actor, CanonicalIdentifier $account, CanonicalIdentifier $flow, AdministrativeRecoveryPurpose $purpose, string $reason): void {}

            public function completed(CanonicalIdentifier $account, CanonicalIdentifier $flow, AdministrativeRecoveryPurpose $purpose): void
            {
                $this->outcome = $purpose;
            }
        };
        $issue = fn () => DB::transaction(fn () => $this->proofs->issueAdministrativeRecovery($account, AdministrativeRecoveryPurpose::Combined));
        $previous = $issue();
        $current = $issue();
        $prove = fn (array $flow) => $this->proofs->proveAdministrativeRecovery($account, $flow['id'], $flow['secret'], null, null, $this->totp);
        $this->denied(fn () => $prove($previous), 'Restricted proof rejected.');
        $this->assertDatabaseMissing('totp_authenticators', ['user_id' => $account->value]);
        $this->assertDatabaseHas('credential_identities', ['user_id' => $account->value, 'password_hash' => null, 'mfa_reenrollment_required' => true]);
        $this->assertDatabaseHas('normal_sessions', ['id' => $old['id'], 'state' => 'Revoked']);

        $proof = $prove($current);
        self::assertIsString($proof);
        $this->denied(fn () => $prove($current), 'Restricted proof rejected.');
        $seed = fn () => $this->totp->prepareRecoveryEnrollment($account, $current['id'], $proof);
        $this->denied($seed, 'Restricted proof rejected.');
        $password = 'Changed-combined-password-821';
        $reset = fn () => $this->credentials()->recoverAdministrativePassword(
            $account, $current['id'], $proof, $password, $effects,
        );
        $reset();
        self::assertNull($effects->outcome);
        $this->denied($reset, 'Restricted proof rejected.');
        $this->denied(fn () => $ledger->admit($account, $identity, $code, 'email', $email, $password), 'Normal admission rejected.');
        $this->denied(fn () => $this->proofs->beginEnrollment($account, $password), 'Enrollment unavailable.');

        $newSeed = $seed();
        $this->totp->enrollRecoveredAuthenticator($account, $current['id'], $proof, $newSeed, $this->totpCode($newSeed), $effects);
        self::assertSame(AdministrativeRecoveryPurpose::Combined, $effects->outcome);
        $this->assertDatabaseHas('credential_identities', ['user_id' => $account->value, 'mfa_reenrollment_required' => false]);
        $this->assertDatabaseHas('user_masters', ['id' => $account->value, 'state' => 'Active', 'version' => 2]);
        $this->assertDatabaseHas('authenticator_history', ['flow_id' => $current['id']->value, 'event' => 'Authenticator recovered']);
        $this->denied($seed, 'Restricted proof rejected.');
        $this->travel(30)->seconds();
        self::assertArrayHasKey('id', $ledger->admit($account, $identity, $code, 'email', $email, $password, $this->totpCode($newSeed)));

        $authenticatorOnly = fn () => DB::transaction(fn () => $this->proofs->issueAdministrativeRecovery($account, AdministrativeRecoveryPurpose::Authenticator));
        $handover = $authenticatorOnly();
        $tryPassword = fn (array $attempt, string $candidate) => $this->proofs->proveAdministrativeRecovery(
            $account, $attempt['id'], $attempt['secret'], $candidate, null, $this->totp,
        );
        for ($attempt = 0; $attempt < 5; $attempt++) {
            self::assertNull($tryPassword($handover, 'wrong-password'));
        }
        $this->denied(fn () => $tryPassword($handover, $password), 'Restricted proof rejected.');
        $this->assertDatabaseHas('credential_identities', ['user_id' => $account->value, 'mfa_reenrollment_required' => true]);
        $handover = $authenticatorOnly();
        $restricted = $tryPassword($handover, $password);
        self::assertIsString($restricted);
        $freshSeed = $this->totp->prepareRecoveryEnrollment($account, $handover['id'], $restricted);
        $this->totp->enrollRecoveredAuthenticator($account, $handover['id'], $restricted, $freshSeed, $this->totpCode($freshSeed), $effects);
        self::assertSame(AdministrativeRecoveryPurpose::Authenticator, $effects->outcome);

        $this->travel(30)->seconds();
        $handover = DB::transaction(fn () => $this->proofs->issueAdministrativeRecovery($account, AdministrativeRecoveryPurpose::Password));
        self::assertNull($this->proofs->proveAdministrativeRecovery($account, $handover['id'], $handover['secret'], null, null, $this->totp));
        $restricted = $this->proofs->proveAdministrativeRecovery($account, $handover['id'], $handover['secret'], null, $this->totpCode($freshSeed), $this->totp);
        self::assertIsString($restricted);
        $this->credentials()->recoverAdministrativePassword(
            $account, $handover['id'], $restricted, 'Final-fixture-password-012', $effects,
        );
        self::assertSame(AdministrativeRecoveryPurpose::Password, $effects->outcome);
        $this->assertDatabaseHas('totp_authenticators', ['user_id' => $account->value]);
    }

    public function test_identifier_changes_require_current_session_and_exact_verified_destination(): void
    {
        [$account, $identity, $code, $email, $business] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $ledger = new SessionLedger($this->verifiers, $this->totp, $this->binding($business), new SessionPolicy);
        $issued = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $session = CanonicalIdentifier::fromString($issued['id']);
        $boundary = new class implements IdentifierChangeBoundary
        {
            public ?string $otp = null;

            public int $changes = 0;

            public ?string $initialProof = null;

            public function verify(CanonicalIdentifier $account, CanonicalIdentifier $session, string $operation, array $proposed): void {}

            public function verifyInitialProof(CanonicalIdentifier $account, CanonicalIdentifier $proof, string $secret): void
            {
                if ($proof->value !== $this->initialProof) {
                    throw new InvalidArgumentException('Fixture initial proof rejected.');
                }
            }

            public function stageOtp(CanonicalIdentifier $account, string $kind, string $proposedDestination, string $otp): void
            {
                $this->otp = $otp;
            }

            public function recordChanged(CanonicalIdentifier $account, string $kind): void
            {
                $this->changes++;
            }
        };
        $identifiers = new LoginIdentifiers($ledger, $this->proofs, new DeliveredOtp($this->verifiers), $boundary);
        $this->denied(fn () => $identifiers->updateLoginOptions($account, $session, $issued['secret'], null, false, true, false), 'Identifier options unavailable.');
        $replacement = 'changed@example.test';
        $identifiers->requestVerification($account, $session, $issued['secret'], 'email', strtoupper($replacement));
        self::assertIsString($boundary->otp);
        $otp = $boundary->otp;
        self::assertFalse($identifiers->completeVerification($account, $session, $issued['secret'], 'email', 'foreign@example.test', $otp));
        $this->assertDatabaseHas('user_masters', ['id' => $account->value, 'email' => $email, 'user_code' => $code]);
        self::assertTrue($identifiers->completeVerification($account, $session, $issued['secret'], 'email', $replacement, $otp));
        self::assertFalse($identifiers->completeVerification($account, $session, $issued['secret'], 'email', $replacement, $otp));
        $this->assertDatabaseHas('user_masters', ['id' => $account->value, 'email' => $replacement, 'email_verified' => true, 'user_code' => $code]);
        $this->denied(fn () => $identifiers->updateLoginOptions($account, $session, $issued['secret'], 'Eligible.User', false, false, true), 'Identifier options unavailable.');
        self::assertSame(1, $boundary->changes);
        self::assertArrayHasKey('id', $ledger->admit($account, $identity, $code, 'email', $replacement, self::PASSWORD));
        $this->denied(fn () => $ledger->admit($account, $identity, $code, 'username', 'ELIGIBLE.USER', self::PASSWORD), 'Normal admission rejected.');

        [$pending] = $this->account();
        $setup = $this->proofs->beginSetup($pending);
        $boundary->initialProof = $setup['id']->value;
        $initial = fn () => $identifiers->requestInitialEmailOtp($pending, $setup['id'], $setup['secret']);
        $initial();
        self::assertIsString($boundary->otp);
        self::assertTrue($identifiers->verifyInitialEmailOtp($pending, $setup['id'], $setup['secret'], $boundary->otp));
        $this->assertDatabaseHas('user_masters', ['id' => $pending->value, 'email_verified' => true, 'state' => 'Pending Verification']);
        $this->denied($initial, 'Identifier verification unavailable.');
    }

    public function test_recovery_channels_default_to_email_and_bind_the_current_verified_destination(): void
    {
        $this->freezeTime();
        [$account, , $code, $email, $business] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $mobile = '9876543210';
        DB::table('user_masters')->where('id', $account->value)->update(['mobile' => $mobile, 'mobile_verified' => true]);
        $boundary = new class implements PasswordRecoveryBoundary
        {
            public ?string $otp = null;

            public ?string $destination = null;

            public function permitsSelfService(string $contextKind, CanonicalIdentifier $business, RecoveryChannel $channel): bool
            {
                return true;
            }

            public function stageOtp(CanonicalIdentifier $account, CanonicalIdentifier $flow, RecoveryChannel $channel, string $verifiedDestination, string $otp): void
            {
                $this->otp = $otp;
                $this->destination = $verifiedDestination;
            }

            public function recordPasswordRecovery(CanonicalIdentifier $account, CanonicalIdentifier $flow): void {}
        };
        $request = fn (RestrictedProofs $proofs, RecoveryChannel $channel) => $proofs->requestPasswordRecovery(
            CanonicalIdentifier::fromString($business), 'customer', $code, 'email', $email, $boundary, $channel,
        );
        $defaultSms = $request($this->proofs, RecoveryChannel::Sms);
        $defaultWa = $request($this->proofs, RecoveryChannel::WhatsApp);
        self::assertNull($boundary->otp);
        $this->assertDatabaseMissing('restricted_security_flows', ['id' => $defaultSms['id']->value]);
        $this->assertDatabaseMissing('restricted_security_flows', ['id' => $defaultWa['id']->value]);

        $policy = new SessionPolicy(smsRecovery: true, whatsAppRecovery: true);
        $proofs = new RestrictedProofs($this->verifiers, new DeliveredOtp($this->verifiers), $policy);
        $sms = $request($proofs, RecoveryChannel::Sms);
        self::assertSame($mobile, $boundary->destination);
        $this->assertDatabaseHas('restricted_security_flows', ['id' => $sms['id']->value, 'recovery_channel' => 'sms']);
        $this->travel(60)->seconds();
        $wa = $request($proofs, RecoveryChannel::WhatsApp);
        $this->assertDatabaseHas('restricted_security_flows', ['id' => $sms['id']->value, 'recovery_destination_verifier' => null]);
        $this->assertDatabaseHas('restricted_security_flows', ['id' => $wa['id']->value, 'recovery_channel' => 'whatsapp']);
        self::assertIsString($boundary->otp);
        $currentOtp = $boundary->otp;
        DB::table('user_masters')->where('id', $account->value)->update(['mobile' => '9876543211', 'mobile_verified' => true]);
        $this->denied(fn () => $proofs->provePasswordRecovery($account, $wa['id'], $wa['secret'], $currentOtp, null, $this->totp), 'Restricted proof rejected.');
        $this->assertDatabaseHas('otp_channels', ['user_id' => $account->value, 'purpose' => 'credential-recovery', 'resends' => 1]);
        self::assertFalse($proofs->expireRecovery($account, $sms['id']));
        self::assertFalse($proofs->expireRecovery($account, $wa['id']));
        $this->travel(300)->seconds();
        self::assertTrue($proofs->expireRecovery($account, $wa['id']));
        self::assertFalse($proofs->expireRecovery($account, $wa['id']));
        $this->assertDatabaseHas('restricted_security_flows', [
            'id' => $wa['id']->value, 'secret_verifier' => str_repeat('0', 64), 'recovery_destination_verifier' => null,
        ]);
        $this->assertDatabaseHas('otp_channels', ['user_id' => $account->value, 'purpose' => 'credential-recovery', 'resends' => 1]);
    }

    public function test_locked_self_service_recovery_requires_verified_email_and_existing_optional_mfa(): void
    {
        $this->freezeTime();
        [$account, $identity, $code, $email, $business] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $enrollment = $this->proofs->beginEnrollment($account, self::PASSWORD);
        $seed = $this->totp->prepareEnrollment($account, $enrollment['id'], $enrollment['secret']);
        $this->totp->enroll($account, $enrollment['id'], $enrollment['secret'], $seed, $this->totpCode($seed));
        $this->travel(30)->seconds();
        $ledger = new SessionLedger($this->verifiers, $this->totp, $this->binding($business), new SessionPolicy);
        $session = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD, $this->totpCode($seed));
        $this->transition($account, 'Active', 'Locked', 3);
        $this->travel(30)->seconds();

        $boundary = new class implements PasswordRecoveryBoundary
        {
            public ?string $otp = null;

            public ?string $recipient = null;

            public bool $effectReady = false;

            public int $effects = 0;

            public function permitsSelfService(string $contextKind, CanonicalIdentifier $business, RecoveryChannel $channel): bool
            {
                return $contextKind === 'customer';
            }

            public function stageOtp(CanonicalIdentifier $account, CanonicalIdentifier $flow, RecoveryChannel $channel, string $verifiedDestination, string $otp): void
            {
                $this->recipient = $verifiedDestination;
                $this->otp = $otp;
            }

            public function recordPasswordRecovery(CanonicalIdentifier $account, CanonicalIdentifier $flow): void
            {
                if (! $this->effectReady) {
                    throw new InvalidArgumentException('Fixture activation writer unavailable.');
                }
                $this->effects++;
            }
        };
        $request = fn (string $address) => $this->proofs->requestPasswordRecovery(
            CanonicalIdentifier::fromString($business), 'customer', $code, 'email', $address, $boundary,
        );
        $decoy = $request('wrong@example.test');
        self::assertNull($boundary->otp);
        self::assertSame(64, strlen($decoy['secret']));
        $flow = $request($email);
        self::assertSame($email, $boundary->recipient);
        self::assertIsString($boundary->otp);
        $otp = $boundary->otp;
        $recover = fn () => $this->credentials()->recoverPassword(
            $account, $flow['id'], $flow['secret'], 'New-fixture-password-721', $boundary,
        );
        $this->denied($recover, 'Restricted proof rejected.');
        self::assertFalse($this->proofs->provePasswordRecovery($account, $flow['id'], $flow['secret'], $otp, null, $this->totp));
        self::assertTrue($this->proofs->provePasswordRecovery($account, $flow['id'], $flow['secret'], $otp, $this->totpCode($seed), $this->totp));
        $this->denied($recover, 'Fixture activation writer unavailable.');
        $this->assertDatabaseHas('normal_sessions', ['id' => $session['id'], 'state' => 'Active']);
        // A separate connection holds the same fence used by an administrative replacement.
        // Publish the synthetic fixture and release its transaction-scoped locks before contention.
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }
        DB::beginTransaction();
        config(['database.connections.gf03e_recovery_second' => config('database.connections.pgsql')]);
        $second = DB::connection('gf03e_recovery_second');
        $second->beginTransaction();
        try {
            self::assertNotSame(DB::scalar('SELECT pg_backend_pid()'), $second->scalar('SELECT pg_backend_pid()'));
            $second->statement("SET LOCAL lock_timeout TO '1s'");
            $second->select("SELECT pg_advisory_xact_lock(hashtextextended('cbms-independent-administrative-paths', 0))");
            DB::statement("SET LOCAL lock_timeout TO '100ms'");
            try {
                $recover();
                self::fail('Password completion bypassed the concurrent recovery fence.');
            } catch (QueryException $error) {
                self::assertSame('55P03', $error->getCode());
            }
        } finally {
            $second->rollBack();
            DB::purge('gf03e_recovery_second');
        }
        $boundary->effectReady = true;
        $recover();
        self::assertSame(1, $boundary->effects);
        $this->assertDatabaseHas('credential_identities', ['user_id' => $account->value, 'user_activation_generation' => 2]);
        $this->assertDatabaseHas('user_masters', ['id' => $account->value, 'state' => 'Locked', 'version' => 3]);
        $this->assertDatabaseHas('totp_authenticators', ['user_id' => $account->value]);
        $this->assertDatabaseHas('normal_sessions', ['id' => $session['id'], 'state' => 'Revoked']);
        $hash = DB::table('credential_identities')->where('user_id', $account->value)->value('password_hash');
        self::assertIsString($hash);
        self::assertTrue(password_verify('New-fixture-password-721', $hash));
        self::assertFalse(password_verify(self::PASSWORD, $hash));
        $this->denied($recover, 'Restricted proof rejected.');
    }

    public function test_setup_expires_and_wrong_purpose_has_no_credential_effect(): void
    {
        $this->freezeTime();
        [$account] = $this->account();
        $proof = $this->proofs->beginSetup($account);
        $this->denied(fn () => $this->proofs->issueSetupOtp($account, $proof['id'], $proof['secret']), 'OTP not applicable.');
        $this->denied(fn () => $this->totp->prepareEnrollment($account, $proof['id'], $proof['secret']), 'Restricted proof rejected.');
        $this->travel(15)->minutes();
        $this->denied(fn () => $this->proofs->proveSetup($account, $proof['id'], $proof['secret'], null, $proof['temporary']), 'Restricted proof rejected.');
        $this->assertDatabaseHas('credential_identities', ['user_id' => $account->value, 'password_hash' => null]);
    }

    public function test_enrolled_mfa_is_required_and_host_generation_fences_existing_session(): void
    {
        $this->freezeTime();
        [$account, $identity, $code, $email, $business] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $resolver = $this->binding($business);
        $mandatory = new SessionLedger($this->verifiers, $this->totp, $resolver, new SessionPolicy(mandatoryMfa: true));
        $this->denied(fn () => $mandatory->admit($account, $identity, $code, 'email', $email, self::PASSWORD), 'Normal admission rejected.');
        $flow = $this->proofs->beginEnrollment($account, self::PASSWORD);
        $seed = $this->totp->prepareEnrollment($account, $flow['id'], $flow['secret']);
        $this->totp->enroll($account, $flow['id'], $flow['secret'], $seed, $this->totpCode($seed));
        $ledger = new SessionLedger($this->verifiers, $this->totp, $resolver, new SessionPolicy);
        $this->travel(30)->seconds();
        $this->denied(fn () => $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD), 'Normal admission rejected.');
        $session = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD, $this->totpCode($seed));
        $resolver->generation = 2;

        $this->denied(fn () => $ledger->refresh($account, CanonicalIdentifier::fromString($session['id']), $session['secret']), 'Session binding rejected.');
    }

    public function test_account_security_operation_respects_real_postgresql_lock_contention(): void
    {
        config(['database.connections.gf03a_second' => config('database.connections.pgsql')]);
        $second = DB::connection('gf03a_second');
        $second->beginTransaction();
        try {
            $second->statement('LOCK TABLE user_masters IN EXCLUSIVE MODE');
            DB::statement("SET LOCAL lock_timeout TO '100ms'");
            try {
                $this->proofs->beginSetup(CanonicalIdentifier::generate());
                $this->fail('A security operation bypassed a competing database lock.');
            } catch (QueryException $error) {
                $this->assertSame('55P03', $error->getCode());
            }
        } finally {
            $second->rollBack();
            DB::purge('gf03a_second');
        }
    }

    public function test_enrolled_authenticator_replacement_and_optional_disable_have_exact_fresh_proofs(): void
    {
        $this->freezeTime();
        [$account, $identity, $code, $email, $business] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $enrollment = $this->proofs->beginEnrollment($account, self::PASSWORD);
        $oldSeed = $this->totp->prepareEnrollment($account, $enrollment['id'], $enrollment['secret']);
        $initialAuthenticatorEvents = DB::table('durable_outbox')->where('event', SecurityEventContracts::AUTHENTICATOR_CHANGED)->count();
        $this->totp->enroll($account, $enrollment['id'], $enrollment['secret'], $oldSeed, $this->totpCode($oldSeed));
        $authenticatorEvents = fn () => DB::table('durable_outbox')->where('event', SecurityEventContracts::AUTHENTICATOR_CHANGED);
        self::assertSame($initialAuthenticatorEvents + 1, $authenticatorEvents()->count());
        $this->assertDatabaseHas('durable_outbox', ['event' => SecurityEventContracts::AUTHENTICATOR_CHANGED,
            'payload->account' => $account->value, 'payload->flow' => $enrollment['id']->value,
            'payload->operation' => 'enrolled']);
        $this->travel(30)->seconds();
        $ledger = new SessionLedger($this->verifiers, $this->totp, $this->binding($business), new SessionPolicy);
        $session = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD, $this->totpCode($oldSeed));
        $maintenance = fn (string $purpose, string $seed) => $this->proofs->beginAuthenticatorMaintenance(
            $account, $purpose, self::PASSWORD, $this->totpCode($seed), $this->totp);
        $this->denied(fn () => $maintenance('mfa-replacement', $oldSeed), 'Authenticator maintenance unavailable.');
        $this->travel(30)->seconds();
        $replace = $maintenance('mfa-replacement', $oldSeed);
        $newSeed = $this->totp->prepareEnrollment($account, $replace['id'], $replace['secret'], replacement: true);
        $this->denied(fn () => $this->totp->disable($account, $replace['id'], $replace['secret']), 'Restricted proof rejected.');

        $this->totp->enroll($account, $replace['id'], $replace['secret'], $newSeed, $this->totpCode($newSeed), replacement: true);

        $this->assertDatabaseHas('normal_sessions', ['id' => $session['id'], 'state' => 'Revoked']);
        $this->assertDatabaseHas('authenticator_history', ['flow_id' => $replace['id']->value, 'event' => 'Authenticator replaced']);
        self::assertSame($initialAuthenticatorEvents + 2, $authenticatorEvents()->count());
        $this->assertDatabaseHas('durable_outbox', ['event' => SecurityEventContracts::AUTHENTICATOR_CHANGED,
            'payload->account' => $account->value, 'payload->flow' => $replace['id']->value,
            'payload->operation' => 'replaced']);
        $this->travel(30)->seconds();
        $disable = $maintenance('mfa-disable', $newSeed);
        app()->instance(MandatoryMfaPolicyResolver::class, new class implements MandatoryMfaPolicyResolver
        {
            public function mandatoryMfa(CanonicalIdentifier $scope): bool
            {
                return true;
            }
        });
        $mandatoryProofs = new RestrictedProofs($this->verifiers, new DeliveredOtp($this->verifiers));
        $mandatory = new TotpAuthenticator($mandatoryProofs, $this->verifiers);
        $this->denied(fn () => $mandatory->disable($account, $disable['id'], $disable['secret']), 'Mandatory authenticator cannot be disabled.');
        self::assertSame($initialAuthenticatorEvents + 2, $authenticatorEvents()->count());
        app()->instance(MandatoryMfaPolicyResolver::class, new class implements MandatoryMfaPolicyResolver
        {
            public function mandatoryMfa(CanonicalIdentifier $scope): bool
            {
                return false;
            }
        });
        $this->totp->disable($account, $disable['id'], $disable['secret']);
        $this->assertDatabaseMissing('totp_authenticators', ['user_id' => $account->value]);
        $this->assertDatabaseHas('authenticator_history', ['flow_id' => $disable['id']->value, 'event' => 'Authenticator disabled']);
        self::assertSame($initialAuthenticatorEvents + 3, $authenticatorEvents()->count());
        $disabled = $authenticatorEvents()->where('payload->flow', $disable['id']->value)->firstOrFail();
        $disabledPayload = json_decode($disabled->payload, true);
        self::assertSame($account->value, $disabledPayload['account']);
        self::assertSame($disable['id']->value, $disabledPayload['flow']);
        self::assertSame('disabled', $disabledPayload['operation']);
        self::assertCount(3, $disabledPayload);
        self::assertStringNotContainsString($newSeed, $disabled->payload);
    }

    public function test_selected_revocation_requires_fresh_proof_and_never_expands_to_a_foreign_session(): void
    {
        [$account, $identity, $code, $email, $business] = $this->account();
        [$foreign, $foreignIdentity, $foreignCode, $foreignEmail, $foreignBusiness] = $this->account();
        $this->establish($account);
        $this->establish($foreign);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $this->transition($foreign, 'Pending Verification', 'Active', 2);
        $ledger = new SessionLedger($this->verifiers, $this->totp, $this->binding($business), new SessionPolicy);
        $foreignLedger = new SessionLedger($this->verifiers, $this->totp, $this->binding($foreignBusiness), new SessionPolicy);
        $holder = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $target = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $outside = $foreignLedger->admit($foreign, $foreignIdentity, $foreignCode, 'email', $foreignEmail, self::PASSWORD);
        $current = CanonicalIdentifier::fromString($holder['id']);
        $targetId = CanonicalIdentifier::fromString($target['id']);
        $outsideId = CanonicalIdentifier::fromString($outside['id']);
        $revocationEvents = DB::table('durable_outbox')->where('event', SecurityEventContracts::SESSION_REVOKED)->count();
        $this->denied(fn () => $ledger->revokeOwn($account, $current, $holder['secret'], 'wrong', null, [$targetId]), 'Session revocation rejected.');
        $this->denied(fn () => $ledger->revokeOwn($account, $current, $holder['secret'], self::PASSWORD, null, [$targetId, $outsideId]), 'Session revocation rejected.');
        self::assertSame($revocationEvents, DB::table('durable_outbox')->where('event', SecurityEventContracts::SESSION_REVOKED)->count());
        $this->assertDatabaseHas('normal_sessions', ['id' => $targetId->value, 'state' => 'Active']);

        $ledger->revokeOwn($account, $current, $holder['secret'], self::PASSWORD, null, [$targetId]);

        $this->assertDatabaseHas('normal_sessions', ['id' => $targetId->value, 'state' => 'Revoked']);
        self::assertSame($revocationEvents + 1, DB::table('durable_outbox')->where('event', SecurityEventContracts::SESSION_REVOKED)->count());
        $remoteRevoke = DB::table('durable_outbox')->where('event', SecurityEventContracts::SESSION_REVOKED)
            ->where('payload->session', $targetId->value)->first();
        self::assertNotNull($remoteRevoke);
        $remoteRevokePayload = json_decode((string) $remoteRevoke->payload, true, 512, JSON_THROW_ON_ERROR);
        ksort($remoteRevokePayload);
        self::assertSame(['account' => $account->value, 'operation' => 'sessions.revoke_own', 'session' => $targetId->value],
            $remoteRevokePayload);
        self::assertStringNotContainsString($holder['secret'], (string) $remoteRevoke->payload);
        $this->assertDatabaseHas('normal_sessions', ['id' => $outsideId->value, 'state' => 'Active']);
        $this->assertDatabaseHas('normal_sessions', ['id' => $current->value, 'state' => 'Active']);
    }

    public function test_suspicious_session_report_requires_fresh_proof_records_safe_events_and_revokes_only_the_target(): void
    {
        [$account, $identity, $code, $email, $business] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $ledger = new SessionLedger($this->verifiers, $this->totp, $this->binding($business), new SessionPolicy);
        $holder = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $target = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $current = CanonicalIdentifier::fromString($holder['id']);
        $targetId = CanonicalIdentifier::fromString($target['id']);
        $reported = DB::table('durable_outbox')->where('event', SecurityEventContracts::SUSPICIOUS_SESSION_REPORTED)->count();

        $this->denied(fn () => $ledger->reportSuspicious(
            $account, $current, $holder['secret'], 'wrong', null, $targetId,
        ), 'Suspicious session report rejected.');
        self::assertSame($reported, DB::table('durable_outbox')->where('event', SecurityEventContracts::SUSPICIOUS_SESSION_REPORTED)->count());
        $this->assertDatabaseHas('normal_sessions', ['id' => $targetId->value, 'state' => 'Active']);

        self::assertSame('revoked', $ledger->reportSuspicious(
            $account, $current, $holder['secret'], self::PASSWORD, null, $targetId,
        ));
        $this->assertDatabaseHas('normal_sessions', ['id' => $targetId->value, 'state' => 'Revoked']);
        self::assertSame($reported + 1, DB::table('durable_outbox')->where('event', SecurityEventContracts::SUSPICIOUS_SESSION_REPORTED)->count());
        $report = DB::table('durable_outbox')->where('event', SecurityEventContracts::SUSPICIOUS_SESSION_REPORTED)
            ->where('payload->session', $targetId->value)->firstOrFail();
        self::assertSame(['account' => $account->value, 'session' => $targetId->value],
            json_decode((string) $report->payload, true, 512, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString($holder['secret'], (string) $report->payload);
        self::assertStringNotContainsString(self::PASSWORD, (string) $report->payload);
        $this->assertDatabaseHas('normal_sessions', ['id' => $current->value, 'state' => 'Active']);
    }

    public function test_restricted_limit_admission_uses_exact_selection_and_consumes_the_flow(): void
    {
        [$account, $identity, $code, $email, $business] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $ledger = new SessionLedger($this->verifiers, $this->totp, $this->binding($business), new SessionPolicy(web: 1));
        $existing = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $restricted = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD, requestRestrictedAdmission: true);
        $this->assertTrue($restricted['restricted']);
        $flow = CanonicalIdentifier::fromString($restricted['id']);
        $selected = CanonicalIdentifier::fromString($existing['id']);
        $this->assertSame([['id' => $existing['id'], 'client' => 'web']], $ledger->restrictedSelection($account, $flow, $restricted['secret']));
        $this->denied(fn () => $ledger->admitAfterSelection($account, $flow, $restricted['secret'], CanonicalIdentifier::generate()), 'Admission selection rejected.');
        $this->assertDatabaseHas('normal_sessions', ['id' => $selected->value, 'state' => 'Active']);

        $issued = $ledger->admitAfterSelection($account, $flow, $restricted['secret'], $selected);

        $this->assertDatabaseHas('normal_sessions', ['id' => $selected->value, 'state' => 'Revoked']);
        $this->assertDatabaseHas('normal_sessions', ['id' => $issued['id'], 'state' => 'Active']);
        $this->denied(fn () => $ledger->restrictedSelection($account, $flow, $restricted['secret']), 'Restricted admission rejected.');
    }

    public function test_restricted_admission_expires_and_failed_capacity_recheck_rolls_back_selection(): void
    {
        $this->freezeTime();
        [$account, $identity, $code, $email, $business] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $binding = $this->binding($business);
        $initial = new SessionLedger($this->verifiers, $this->totp, $binding, new SessionPolicy(web: 2));
        $existing = $initial->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $initial->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $restricted = $initial->admit($account, $identity, $code, 'email', $email, self::PASSWORD, requestRestrictedAdmission: true);
        $flow = CanonicalIdentifier::fromString($restricted['id']);
        $selected = CanonicalIdentifier::fromString($existing['id']);
        $stricter = new SessionLedger($this->verifiers, $this->totp, $binding, new SessionPolicy(web: 1));

        $this->denied(fn () => $stricter->admitAfterSelection($account, $flow, $restricted['secret'], $selected), 'Admission selection rejected.');

        $this->assertDatabaseHas('normal_sessions', ['id' => $selected->value, 'state' => 'Active']);
        $this->travel(5)->minutes();
        $this->denied(fn () => $stricter->restrictedSelection($account, $flow, $restricted['secret']), 'Restricted admission rejected.');
    }

    public function test_current_mandatory_mfa_blocks_previously_issued_password_only_session(): void
    {
        [$account, $identity, $code, $email, $business] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $binding = $this->binding($business);
        $optional = new SessionLedger($this->verifiers, $this->totp, $binding, new SessionPolicy);
        $session = $optional->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $mandatory = new SessionLedger($this->verifiers, $this->totp, $binding, new SessionPolicy(mandatoryMfa: true));
        $id = CanonicalIdentifier::fromString($session['id']);

        $this->denied(fn () => $mandatory->refresh($account, $id, $session['secret']), 'Session binding rejected.');
        $this->denied(fn () => $mandatory->continueSession($account, $id, $session['secret']), 'Session binding rejected.');

        $this->assertDatabaseHas('normal_sessions', ['id' => $id->value, 'mfa_proved' => false, 'generation' => 1]);
        $mandatory->logout($account, $id, $session['secret']);
        $this->assertDatabaseHas('normal_sessions', ['id' => $id->value, 'state' => 'Logged Out']);
    }

    public function test_logout_all_requires_fresh_proof_and_abandons_only_normal_admission(): void
    {
        [$account, $identity, $code, $email, $business] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $ledger = new SessionLedger($this->verifiers, $this->totp, $this->binding($business), new SessionPolicy(web: 1));
        $holder = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $admission = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD, requestRestrictedAdmission: true);
        $enrollment = $this->proofs->beginEnrollment($account, self::PASSWORD);
        $current = CanonicalIdentifier::fromString($holder['id']);
        $this->assertSame([['id' => $current->value, 'client' => 'web', 'current' => true]], $ledger->ownActive($account, $current, $holder['secret']));
        $allLogoutEvents = DB::table('durable_outbox')->where('event', SecurityEventContracts::SESSIONS_LOGGED_OUT_ALL)->count();
        $this->denied(fn () => $ledger->logoutAll($account, $current, $holder['secret'], 'wrong', null), 'Session revocation rejected.');
        self::assertSame($allLogoutEvents, DB::table('durable_outbox')->where('event', SecurityEventContracts::SESSIONS_LOGGED_OUT_ALL)->count());

        $ledger->logoutAll($account, $current, $holder['secret'], self::PASSWORD, null);
        self::assertSame($allLogoutEvents + 1, DB::table('durable_outbox')->where('event', SecurityEventContracts::SESSIONS_LOGGED_OUT_ALL)->count());
        $allLogout = DB::table('durable_outbox')->where('event', SecurityEventContracts::SESSIONS_LOGGED_OUT_ALL)
            ->where('payload->session', $current->value)->first();
        self::assertNotNull($allLogout);
        self::assertSame(['account' => $account->value, 'session' => $current->value, 'targets' => [$current->value]],
            json_decode((string) $allLogout->payload, true, 512, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString($holder['secret'], (string) $allLogout->payload);
        $this->denied(fn () => $ledger->logoutAll($account, $current, $holder['secret'], 'wrong', null), 'Session revocation rejected.');
        self::assertSame($allLogoutEvents + 1, DB::table('durable_outbox')->where('event', SecurityEventContracts::SESSIONS_LOGGED_OUT_ALL)->count());
        $ledger->logoutAll($account, $current, $holder['secret'], self::PASSWORD, null);
        self::assertSame($allLogoutEvents + 1, DB::table('durable_outbox')->where('event', SecurityEventContracts::SESSIONS_LOGGED_OUT_ALL)->count());
        $next = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $nextId = CanonicalIdentifier::fromString($next['id']);
        $ledger->logout($account, $nextId, $next['secret']);
        $this->denied(fn () => $ledger->logoutAll($account, $nextId, $next['secret'], self::PASSWORD, null), 'Session revocation rejected.');

        $this->assertDatabaseHas('normal_sessions', ['id' => $current->value, 'state' => 'Logged Out']);
        $this->assertDatabaseHas('restricted_security_flows', ['id' => $admission['id'], 'secret_verifier' => str_repeat('0', 64)]);
        $this->assertDatabaseHas('restricted_security_flows', ['id' => $enrollment['id']->value, 'ended_at' => null]);
        $this->denied(fn () => $ledger->ownActive($account, $current, $holder['secret']), 'Session access rejected.');
    }

    public function test_logout_others_requires_fresh_proof_and_preserves_the_current_session(): void
    {
        [$account, $identity, $code, $email, $business] = $this->account();
        $this->establish($account);
        $this->transition($account, 'Pending Verification', 'Active', 2);
        $ledger = new SessionLedger($this->verifiers, $this->totp, $this->binding($business), new SessionPolicy);
        $holder = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $other = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $current = CanonicalIdentifier::fromString($holder['id']);
        $otherId = CanonicalIdentifier::fromString($other['id']);
        $events = DB::table('durable_outbox')->where('event', SecurityEventContracts::SESSIONS_LOGGED_OUT_OTHERS)->count();

        $this->denied(fn () => $ledger->logoutOthers($account, $current, $holder['secret'], 'wrong', null), 'Session revocation rejected.');
        self::assertSame($events, DB::table('durable_outbox')->where('event', SecurityEventContracts::SESSIONS_LOGGED_OUT_OTHERS)->count());
        $this->assertDatabaseHas('normal_sessions', ['id' => $otherId->value, 'state' => 'Active']);

        $ledger->logoutOthers($account, $current, $holder['secret'], self::PASSWORD, null);
        $this->assertDatabaseHas('normal_sessions', ['id' => $otherId->value, 'state' => 'Revoked', 'end_reason' => 'Holder logout others']);
        $this->assertDatabaseHas('normal_sessions', ['id' => $current->value, 'state' => 'Active']);
        self::assertSame($events + 1, DB::table('durable_outbox')->where('event', SecurityEventContracts::SESSIONS_LOGGED_OUT_OTHERS)->count());
        $logout = DB::table('durable_outbox')->where('event', SecurityEventContracts::SESSIONS_LOGGED_OUT_OTHERS)
            ->where('payload->session', $current->value)->firstOrFail();
        self::assertSame(['account' => $account->value, 'session' => $current->value, 'targets' => [$otherId->value]],
            json_decode((string) $logout->payload, true, 512, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString($holder['secret'], (string) $logout->payload);
        $ledger->logoutOthers($account, $current, $holder['secret'], self::PASSWORD, null);
        self::assertSame($events + 1, DB::table('durable_outbox')->where('event', SecurityEventContracts::SESSIONS_LOGGED_OUT_OTHERS)->count());
        $next = $ledger->admit($account, $identity, $code, 'email', $email, self::PASSWORD);
        $nextId = CanonicalIdentifier::fromString($next['id']);
        $ledger->logoutOthers($account, $current, $holder['secret'], self::PASSWORD, null);
        self::assertSame($events + 2, DB::table('durable_outbox')->where('event', SecurityEventContracts::SESSIONS_LOGGED_OUT_OTHERS)->count());
        $this->assertDatabaseHas('normal_sessions', ['id' => $nextId->value, 'state' => 'Revoked', 'end_reason' => 'Holder logout others']);
    }

    public function test_breach_provider_rejects_malformed_and_positive_responses(): void
    {
        $digest = strtoupper(sha1(self::PASSWORD));
        $url = 'https://api.pwnedpasswords.com/range/'.substr($digest, 0, 5);
        Http::preventStrayRequests();
        Http::fake([$url => Http::sequence()->push(str_repeat('A', 35).':0')->push(substr($digest, 5).':9')->push('invalid')]);
        $this->assertFalse((new HibpBreachChecker)->isBreached(self::PASSWORD));
        $this->assertTrue((new HibpBreachChecker)->isBreached(self::PASSWORD));

        $this->expectException(RuntimeException::class);
        (new HibpBreachChecker)->isBreached(self::PASSWORD);
    }
}
