<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Approval\ApprovalOperationRegistry;
use App\Application\Approval\ApprovalPolicyResolver;
use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Approval\ApprovalReviewerSelectors;
use App\Application\Approval\ApprovalSecureError;
use App\Application\Approval\ApprovalService;
use App\Application\Approval\UncertainExecution;
use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\AuthorizationCatalogue;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Authorization\RoleChangeAuthority;
use App\Application\Authorization\RoleOwner;
use App\Application\DataProtection\AuthenticatedDataProtectionChange;
use App\Application\DataProtection\ClearanceManagementCeilings;
use App\Application\DataProtection\DatabaseClearanceResolver;
use App\Application\DataProtection\DatabaseEffectiveClassificationResolver;
use App\Application\DataProtection\DataProtectionAccess;
use App\Application\DataProtection\SensitiveClearanceGovernance;
use App\Application\Execution\AttemptReconciler;
use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Execution\OperationRegistry;
use App\Application\Execution\TrustedContext;
use App\Application\Security\AdministrativeSessionOperations;
use App\Application\Security\DeliveredOtp;
use App\Application\Security\MandatoryMfaPolicyResolver;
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
use App\Shared\Configuration\TypedConfiguration;
use App\Shared\DataGovernance\FoundationDataElements;
use App\Shared\DataGovernance\SensitiveClearanceGrant;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Foundation\Testing\DatabaseTransactions;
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

    private ?string $fixtureSchema = null;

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

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        if ($this->fixtureSchema !== null) {
            DB::statement('SET search_path TO public');
            DB::statement('DROP SCHEMA '.$this->identifier($this->fixtureSchema).' CASCADE');
            $this->fixtureSchema = null;
        }
        parent::tearDown();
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
        $this->fixtureSchema = $this->createFixtureSchema();
        $main = $this->portal();
        [$root, $rootSession] = $this->account($main, mfa: true);
        $this->installRoot($main, $root);
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner);
        [$subject, $target] = $this->account($owner);
        $operation = SessionAdministrationOperation::RevokeSelected;
        $this->grant($actor, $operation->value);
        $this->scopeRow($actor, $owner, 'Self');
        $elements = FoundationDataElements::registry();
        $authority = new AuthenticatedDataProtectionChange($this->evaluator,
            new ClearanceManagementCeilings($this->evaluator), $elements, $root, $rootSession, self::SECRET, $this);
        (new SensitiveClearanceGovernance($elements))->grant($owner,
            new SensitiveClearanceGrant(CanonicalIdentifier::generate()->value, 'user', $actor->account->value,
                $owner->id->value, 'normal_sessions', $operation->value, 'state', $target->value,
                'Active', new \DateTimeImmutable('-1 minute'), null),
            $root->account, 'Committed gateway clearance', $authority);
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
        $execution = new ExecutionTransaction(new EventRegistry);
        $protection = new DataProtectionAccess($this->evaluator, new DatabaseClearanceResolver,
            new DatabaseEffectiveClassificationResolver($elements), $elements);
        $writer = new AdministrativeSessionOperations($this->evaluator, $protection, $safeguards, $this->sessionLedger,
            $execution, $this->registry, new SessionAdministrationHistory,
            new SessionAdministrationEventCapture($execution, new EventRegistry));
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

    private function createFixtureSchema(): string
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        $schema = 'gateway_fixture_'.bin2hex(random_bytes(8));
        $this->fixtureSchema = $schema;
        DB::statement('CREATE SCHEMA '.$this->identifier($schema));
        /** @var list<object{tablename:string}> $tables */
        $tables = DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename");
        foreach ($tables as $table) {
            DB::statement('CREATE TABLE '.$this->identifier($schema).'.'.$this->identifier($table->tablename)
                .' (LIKE public.'.$this->identifier($table->tablename).' INCLUDING DEFAULTS INCLUDING IDENTITY)');
        }
        DB::statement('SET search_path TO '.$this->identifier($schema).', public');
        $this->catalogue->synchronizeFoundation($this->registry);
        DB::beginTransaction();

        return $schema;
    }

    private function identifier(string $value): string
    {
        return '"'.str_replace('"', '""', $value).'"';
    }

    private function id(): string
    {
        return CanonicalIdentifier::generate()->value;
    }

    private function portal(): RoleOwner
    {
        $portal = new RoleOwner('main', CanonicalIdentifier::generate());
        $target = $this->id();
        $owner = $this->id();
        $set = $this->id();
        DB::table('installation_controls')->insert(['target_id' => $target, 'state' => 'uninitialized', 'generation' => 1]);
        DB::table('owner_masters')->insert(['id' => $owner, 'owner_type' => 'individual', 'official_name' => 'Fixture', 'version' => 1]);
        DB::table('ownership_sets')->insert(['id' => $set, 'business_type' => 'main', 'business_id' => $portal->id->value, 'version' => 1]);
        DB::table('ownership_links')->insert(['id' => $this->id(), 'set_id' => $set, 'owner_id' => $owner, 'created_at' => now()]);
        DB::table('main_portal_identity')->insert([
            'slot' => 1, 'id' => $portal->id->value, 'target_id' => $target, 'ownership_set_id' => $set,
            'legal_name' => 'Fixture', 'legal_form' => 'Company', 'created_at' => now(),
        ]);
        DB::table('main_portal_professional_identity')->insert([
            'id' => $this->id(), 'portal_id' => $portal->id->value, 'trading_name' => 'Fixture',
            'association_reference' => 'Fixture', 'created_at' => now(),
        ]);

        return $portal;
    }

    private function installRoot(RoleOwner $portal, TrustedContext $root): void
    {
        $target = DB::table('main_portal_identity')->where('id', $portal->id->value)->value('target_id');
        DB::table('protected_root_identity')->insert([
            'slot' => 1, 'portal_id' => $portal->id->value, 'account_id' => $root->account->value,
            'role_id' => $this->id(), 'assignment_id' => $this->id(), 'created_at' => now(),
        ]);
        DB::table('installation_controls')->where('target_id', $target)->update(['state' => 'preparing', 'generation' => 2]);
        $now = now();
        DB::table('deployment_secrets')->insert([
            'id' => $this->id(), 'target_id' => $target, 'generation' => 2,
            'operator_reference' => 'Fixture', 'verifier_reference' => 'Fixture', 'state' => 'issued',
            'issued_at' => $now, 'expires_at' => $now->copy()->addMinutes(15),
        ]);
        DB::table('deployment_secrets')->where('target_id', $target)->update(['state' => 'consumed', 'consumed_at' => now()]);
        DB::table('installation_controls')->where('target_id', $target)->update(['state' => 'installed', 'installed_at' => now()]);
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

    private function grant(TrustedContext $actor, string $permission): void
    {
        [$permissionId] = $this->catalogue->permissionIds([$permission]);
        DB::table('authorization_direct_grants')->insert([
            'id' => $this->id(), 'account_id' => $actor->account->value, 'context_id' => $actor->context->value,
            'permission_id' => $permissionId, 'capability' => 'use', 'created_at' => now(),
        ]);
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
