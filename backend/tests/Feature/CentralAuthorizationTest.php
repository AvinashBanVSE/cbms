<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\AccountIdentity\AccountLifecycle;
use App\Application\AccountIdentity\AccountStateWriter;
use App\Application\AccountIdentity\DesignationReplacement;
use App\Application\AccountIdentity\InitialAccount;
use App\Application\AccountIdentity\UnitAssociationLifecycle;
use App\Application\Approval\ApprovalCondition;
use App\Application\Approval\ApprovalConditionOperator;
use App\Application\Approval\ApprovalConditionType;
use App\Application\Approval\ApprovalDecision;
use App\Application\Approval\ApprovalOperationRegistry;
use App\Application\Approval\ApprovalPolicy;
use App\Application\Approval\ApprovalPolicyResolver;
use App\Application\Approval\ApprovalPolicySource;
use App\Application\Approval\ApprovalPolicyState;
use App\Application\Approval\ApprovalPolicyStore;
use App\Application\Approval\ApprovalRequestInput;
use App\Application\Approval\ApprovalRequestState;
use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Approval\ApprovalReviewerSelectors;
use App\Application\Approval\ApprovalSecureError;
use App\Application\Approval\ApprovalService;
use App\Application\Approval\ApprovalStage;
use App\Application\Approval\ApprovalSubmission;
use App\Application\Approval\UncertainExecution;
use App\Application\Authorization\AdministrativeLockout;
use App\Application\Authorization\AdministrativePathGuard;
use App\Application\Authorization\AdministrativePathReadiness;
use App\Application\Authorization\AuthenticatedAuthorityChange;
use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Authorization\AuthorityDelegations;
use App\Application\Authorization\AuthorityLifecycle;
use App\Application\Authorization\AuthorityRestrictions;
use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\AuthorizationCatalogue;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Authorization\EffectiveGrant;
use App\Application\Authorization\EntityRoles;
use App\Application\Authorization\EvaluatedRoleChangeAuthority;
use App\Application\Authorization\FoundationAuthorization;
use App\Application\Authorization\GovernanceGateway;
use App\Application\Authorization\RoleChangeAuthority;
use App\Application\Authorization\RoleCommand;
use App\Application\Authorization\RoleGovernance;
use App\Application\Authorization\RoleOwner;
use App\Application\Authorization\RoleTemplates;
use App\Application\Authorization\TemplateSelection;
use App\Application\Communication\AuthenticatedChannelCatalogueChange;
use App\Application\Communication\AuthenticatedMessageTemplateChange;
use App\Application\Communication\AuthenticatedProviderConfigurationChange;
use App\Application\Communication\ChannelCatalogueStore;
use App\Application\Communication\ChannelQualificationObservation;
use App\Application\Communication\ChannelQualificationProbe;
use App\Application\Communication\ChannelQualificationRequest;
use App\Application\Communication\ChannelQualificationResult;
use App\Application\Communication\DatabaseRecoveryNoticeDispatchAdmission;
use App\Application\Communication\LogicalMessageTemplateState;
use App\Application\Communication\MessageTemplateCatalogueStore;
use App\Application\Communication\MessageTemplateContract;
use App\Application\Communication\MessageTemplateContractRegistry;
use App\Application\Communication\MessageTemplateField;
use App\Application\Communication\MessageTemplateLifecycleEvidenceResolver;
use App\Application\Communication\MessageTemplateVariantCatalogueStore;
use App\Application\Communication\ProviderAdapterCapability;
use App\Application\Communication\ProviderAdapterDefinition;
use App\Application\Communication\ProviderAdapterRegistry;
use App\Application\Communication\ProviderChannel;
use App\Application\Communication\ProviderConfigurationDraft;
use App\Application\Communication\ProviderConfigurationKind;
use App\Application\Communication\ProviderConfigurationQualificationProbe;
use App\Application\Communication\ProviderConfigurationQualificationRequest;
use App\Application\Communication\ProviderConfigurationState;
use App\Application\Communication\ProviderConfigurationStore;
use App\Application\Communication\ProviderEmailEvidenceResult;
use App\Application\Communication\ProviderEmailEvidenceState;
use App\Application\Communication\ProviderEmailSubmissionResult;
use App\Application\Communication\ProviderEmailSubmissionState;
use App\Application\Communication\ProviderRouteSelectionCandidate;
use App\Application\Communication\RecoveryNoticeAttemptLedger;
use App\Application\Communication\RecoveryNoticeAttemptOutcome;
use App\Application\Communication\RecoveryNoticeAttemptPreparation;
use App\Application\Communication\RecoveryNoticeAttemptState;
use App\Application\Communication\RecoveryNoticeDeliveryLedger;
use App\Application\Communication\RecoveryNoticeDeliveryState;
use App\Application\Communication\RecoveryNoticeDispatchAdmission;
use App\Application\Communication\RecoveryNoticeIntent;
use App\Application\Communication\RecoveryNoticeIntentResolver;
use App\Application\Communication\RecoveryNoticeProviderOutcomeAuditor;
use App\Application\Communication\RecoveryNoticePurposeContract;
use App\Application\Communication\RecoveryNoticeSystemPrincipal;
use App\Application\Configuration\ConfigurationApprovalGateway;
use App\Application\Configuration\ConfigurationCommand;
use App\Application\Configuration\ConfigurationInitialization;
use App\Application\Configuration\DatabaseConfigurationFreshProof;
use App\Application\Configuration\DatabaseConfigurationSafeguards;
use App\Application\Configuration\SecurityPolicyChange;
use App\Application\Configuration\SecurityPolicyOperation;
use App\Application\Configuration\SecurityPolicySafeguards;
use App\Application\Configuration\SecurityPolicyWriter;
use App\Application\Configuration\SecuritySettings;
use App\Application\Configuration\SessionPolicyChange;
use App\Application\Configuration\SessionPolicyOperation;
use App\Application\Configuration\SessionPolicySafeguards;
use App\Application\Configuration\SessionPolicyWriter;
use App\Application\Configuration\SessionSettings;
use App\Application\DataProtection\AuthenticatedDataProtectionChange;
use App\Application\DataProtection\ClearanceAccountRestoration;
use App\Application\DataProtection\ClearanceDependencyLifecycle;
use App\Application\DataProtection\ClearanceManagementCeilings;
use App\Application\DataProtection\ClearanceScopeRestoration;
use App\Application\DataProtection\ClearanceTarget;
use App\Application\DataProtection\DatabaseClearanceResolver;
use App\Application\DataProtection\DatabaseEffectiveClassificationResolver;
use App\Application\DataProtection\DataProtectionAccess;
use App\Application\DataProtection\DataProtectionChange;
use App\Application\DataProtection\OrganizationClassificationGovernance;
use App\Application\DataProtection\ProtectionCommand;
use App\Application\DataProtection\SensitiveClearanceGovernance;
use App\Application\Execution\AttemptReconciler;
use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\CapacityReservation;
use App\Application\Execution\DomainTransactionBoundary;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Execution\InitializationSynchronization;
use App\Application\Execution\OperationRegistry;
use App\Application\Execution\RegisteredOperation;
use App\Application\Execution\TrustedContext;
use App\Application\Installation\MainPortalOperationalOverview;
use App\Application\Installation\ProtectedConsoleAuthority;
use App\Application\Installation\ProtectedConsolePurpose;
use App\Application\Installation\ProtectedInstallationBoundary;
use App\Application\Installation\ProtectedOwnerRecovery;
use App\Application\Installation\ProtectedOwnerRecoveryEffects;
use App\Application\Installation\ProtectedOwnerSessionRevocation;
use App\Application\Installation\ProtectedOwnerSessionRevocationEffects;
use App\Application\Installation\ProtectedRecoveryAccess;
use App\Application\Provisioning\AtomicCreationContract;
use App\Application\Provisioning\AuthenticatedCreation;
use App\Application\Provisioning\CreationApprovalGateway;
use App\Application\Provisioning\CreationCapacity;
use App\Application\Provisioning\CreationIntent;
use App\Application\Provisioning\CreationPlan;
use App\Application\Provisioning\CreationPrerequisites;
use App\Application\Provisioning\StructuralRecordValidator;
use App\Application\Security\AdministrativeRecovery;
use App\Application\Security\AdministrativeRecoveryEffects;
use App\Application\Security\AdministrativeRecoveryPurpose;
use App\Application\Security\AdministrativeSessionOperations;
use App\Application\Security\BreachChecker;
use App\Application\Security\CredentialService;
use App\Application\Security\DatabaseSessionAdministrationSafeguards;
use App\Application\Security\DeliveredOtp;
use App\Application\Security\MandatoryMfaPolicyResolver;
use App\Application\Security\PasswordPolicy;
use App\Application\Security\PasswordPolicyResolver;
use App\Application\Security\RecoveryCommand;
use App\Application\Security\RecoveryEvents;
use App\Application\Security\RecoveryGateway;
use App\Application\Security\RestrictedProofs;
use App\Application\Security\SecretVerifier;
use App\Application\Security\SecurityEventContracts;
use App\Application\Security\SessionAdministrationApprovalContext;
use App\Application\Security\SessionAdministrationApprovalGateway;
use App\Application\Security\SessionAdministrationApprovalOperation;
use App\Application\Security\SessionAdministrationApprovals;
use App\Application\Security\SessionAdministrationCommand;
use App\Application\Security\SessionAdministrationEventCapture;
use App\Application\Security\SessionAdministrationExecutionBinding;
use App\Application\Security\SessionAdministrationHistory;
use App\Application\Security\SessionAdministrationIntent;
use App\Application\Security\SessionAdministrationOperation;
use App\Application\Security\SessionAdministrationProof;
use App\Application\Security\SessionAdministrationReviewerBinding;
use App\Application\Security\SessionAdministrationReviewerCandidates;
use App\Application\Security\SessionAdministrationSafeguards;
use App\Application\Security\SessionAdministrationSubscriptionEntitlement;
use App\Application\Security\SessionAdministrationTarget;
use App\Application\Security\SessionBinding;
use App\Application\Security\SessionBindingProvider;
use App\Application\Security\SessionLedger;
use App\Application\Security\SessionPolicy;
use App\Application\Security\SetupSessionValidityResolver;
use App\Application\Security\TotpAuthenticator;
use App\Application\Security\TotpChallengePolicyResolver;
use App\Domain\AccountIdentity\AccountState;
use App\Domain\AccountIdentity\AssociationAction;
use App\Domain\BusinessIdentity\BusinessKind;
use App\Shared\Configuration\TypedConfiguration;
use App\Shared\DataGovernance\ClearanceBoundary;
use App\Shared\DataGovernance\ClearanceContext;
use App\Shared\DataGovernance\ClearanceSelector;
use App\Shared\DataGovernance\DataElement;
use App\Shared\DataGovernance\FoundationDataElements;
use App\Shared\DataGovernance\SensitiveClearanceGrant;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CentralAuthorizationTest extends TestCase implements AuthorityChangeGuard, RoleChangeAuthority, SessionBindingProvider
{
    use DatabaseTransactions;

    private const SECRET = 'fixture-session-secret';

    private CentralAuthorization $evaluator;

    private AuthorizationCatalogue $catalogue;

    private OperationRegistry $registry;

    private AuthorityScope $scope;

    private SecretVerifier $verifier;

    private SessionLedger $sessionLedger;

    private bool $currentHost = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = new OperationRegistry(new TypedConfiguration);
        $this->catalogue = new AuthorizationCatalogue;
        $this->catalogue->synchronizeFoundation($this->registry);
        $this->scope = new AuthorityScope;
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
        $this->evaluator = new CentralAuthorization($this->registry, $this->catalogue, $this->scope, $this->sessionLedger);
    }

    public function current(CanonicalIdentifier $account, string $kind, string $business): ?SessionBinding
    {
        return $this->currentHost
            ? new SessionBinding('web', null, null, CanonicalIngress::fromVerifiedMapping('fixture.example.test', 'fixture.example.test', 'platform', 1))
            : null;
    }

    public function assertCurrent(string $operation, RoleOwner $owner, CanonicalIdentifier $record, array $before, array $after, array $affectedAccounts): void {}

    private bool $governanceAllowed = true;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        if (! $this->governanceAllowed || $reason === '') {
            throw new InvalidArgumentException('Fixture owning guard rejected the requested change.');
        }
    }

    public function test_provider_configuration_writer_rechecks_session_scope_and_common_safeguards(): void
    {
        $main = $this->portal();
        [$protectedOwner, $protectedSession] = $this->account($main, mfa: true);
        $this->installRoot($main, $protectedOwner);
        $this->grant($protectedOwner, 'provider_configuration.configure_draft');
        $this->grant($protectedOwner, 'provider_configuration.activate');
        $provider = $this->business('provider');
        [$actor, $session] = $this->account($provider);
        $this->grant($actor, 'provider_configuration.configure_draft');
        $this->grant($actor, 'provider_configuration.qualify');
        $this->grant($actor, 'provider_configuration.activate');
        $this->scopeRow($actor, $provider, 'Self');

        $adapters = new ProviderAdapterRegistry;
        $configurationProbe = new class implements ProviderConfigurationQualificationProbe
        {
            public function inspect(ProviderConfigurationQualificationRequest $request): ChannelQualificationObservation
            {
                $checkedAt = CarbonImmutable::now()->subMinutes(5);

                return new ChannelQualificationObservation('provider_scope_fixture', ChannelQualificationResult::Qualified,
                    $checkedAt, $checkedAt->addHour(), 'provider-qualification:fixture', 'provider-rights:fixture');
            }
        };
        $adapters->register(new ProviderAdapterDefinition('development.email', 1, [
            ProviderChannel::Email->value => [ProviderAdapterCapability::Dispatch],
        ], configurationQualificationProbe: $configurationProbe));
        $safeguardCalls = [];
        $safeguards = new class($safeguardCalls) implements AuthorityChangeGuard
        {
            /** @var list<array{operation:string,actor:string,context:string,authority:string}> */
            public array $calls;

            /** @param list<array{operation:string,actor:string,context:string,authority:string}> $calls */
            public function __construct(array &$calls)
            {
                $this->calls = &$calls;
            }

            public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
            {
                SecurityChangeFence::assertHeld();
                $authority = $after['authority'] ?? null;
                if (! in_array($operation, [
                    'provider_configuration.configure_draft', 'provider_configuration.qualify', 'provider_configuration.activate',
                    'provider_configuration.deactivate', 'provider_configuration.archive',
                ], true) || $actor === null || $reason === ''
                    || ! is_array($authority) || ! is_string($authority['source'] ?? null)
                    || ! is_string($authority['reference'] ?? null)) {
                    throw new InvalidArgumentException('Incomplete authenticated operation safeguards.');
                }
                $this->calls[] = [
                    'operation' => $operation,
                    'actor' => $actor->value,
                    'context' => (string) ($after['context_id'] ?? ''),
                    'authority' => $authority['source'],
                ];
            }
        };

        $mainStore = new ProviderConfigurationStore(
            new AuthenticatedProviderConfigurationChange($this->evaluator, $protectedOwner, $protectedSession, self::SECRET, $safeguards),
            $adapters,
        );
        $definition = $mainStore->registerDraft(new ProviderConfigurationDraft(
            ProviderConfigurationKind::ProviderDefinition,
            $main,
            $main,
            'development.email@1',
            null,
            null,
            null,
            null,
            null,
            null,
            ['adapter_identity' => 'development.email', 'adapter_version' => 1],
        ), $protectedOwner->account, 'register code-owned adapter');
        self::assertSame(2, $mainStore->transition($definition, 1, ProviderConfigurationState::Active,
            $protectedOwner->account, 'activate code-owned adapter'));

        $providerStore = new ProviderConfigurationStore(
            new AuthenticatedProviderConfigurationChange($this->evaluator, $actor, $session, self::SECRET, $safeguards),
            $adapters,
        );
        $connection = $providerStore->registerDraft(new ProviderConfigurationDraft(
            ProviderConfigurationKind::ProviderConnection,
            $provider,
            $provider,
            'mail:connection:authenticated',
            null,
            null,
            $definition,
            null,
            null,
            null,
            ['external_account_reference' => 'provider-account', 'credential_reference' => 'vault:provider-email:one', 'credential_generation' => 1],
        ), $actor->account, 'register scoped connection');
        $qualification = $providerStore->qualify($connection, 1, ProviderChannel::Email, 'sandbox',
            'credential-proof', $actor->account, 'verify provider account rights');
        self::assertSame(2, $providerStore->transition($connection, 1,
            ProviderConfigurationState::Active, $actor->account,
            'activate scoped configuration', $qualification));

        self::assertSame(ProviderConfigurationKind::ProviderDefinition->value,
            DB::table('communication_provider_configurations')->where('id', $definition->value)->value('configuration_type'));
        self::assertSame(ProviderConfigurationKind::ProviderConnection->value,
            DB::table('communication_provider_configurations')->where('id', $connection->value)->value('configuration_type'));
        self::assertCount(5, $safeguardCalls);
        self::assertSame($protectedOwner->account->value, $safeguardCalls[0]['actor']);
        self::assertSame('protected', $safeguardCalls[0]['authority']);
        self::assertSame('provider_configuration.activate', $safeguardCalls[1]['operation']);
        self::assertSame($protectedOwner->account->value, $safeguardCalls[1]['actor']);
        self::assertSame('protected', $safeguardCalls[1]['authority']);
        self::assertSame($actor->account->value, $safeguardCalls[2]['actor']);
        self::assertSame($provider->id->value, $safeguardCalls[2]['context']);
        self::assertSame('independent', $safeguardCalls[2]['authority']);
        self::assertSame($actor->account->value, $safeguardCalls[3]['actor']);
        self::assertSame('provider_configuration.qualify', $safeguardCalls[3]['operation']);
        self::assertSame('independent', $safeguardCalls[3]['authority']);
        self::assertSame('provider_configuration.activate', $safeguardCalls[4]['operation']);
        self::assertSame($actor->account->value, $safeguardCalls[4]['actor']);
        self::assertSame('independent', $safeguardCalls[4]['authority']);

        $wrongSecretStore = new ProviderConfigurationStore(
            new AuthenticatedProviderConfigurationChange($this->evaluator, $actor, $session, 'incorrect-session-secret',
                $safeguards),
            $adapters,
        );
        $this->deny(fn () => $wrongSecretStore->registerDraft(new ProviderConfigurationDraft(
            ProviderConfigurationKind::ProviderConnection,
            $provider,
            $provider,
            'mail:connection:wrong-session-secret',
            null,
            null,
            $definition,
            null,
            null,
            null,
            ['external_account_reference' => 'provider-account-wrong-session-secret', 'credential_reference' => 'vault:provider-email:wrong-session', 'credential_generation' => 1],
        ), $actor->account, 'invalid session secret'));
        self::assertSame(2, DB::table('communication_provider_configurations')->count());
        self::assertCount(5, $safeguardCalls);

        [$unprivileged, $unprivilegedSession] = $this->account($provider);
        $foreignProvider = $this->business('provider');
        $this->grant($unprivileged, 'provider_configuration.configure_draft');
        $this->scopeRow($unprivileged, $foreignProvider, 'Selected');
        $deniedStore = new ProviderConfigurationStore(
            new AuthenticatedProviderConfigurationChange($this->evaluator, $unprivileged, $unprivilegedSession,
                self::SECRET, $safeguards),
            $adapters,
        );
        $this->deny(fn () => $deniedStore->registerDraft(new ProviderConfigurationDraft(
            ProviderConfigurationKind::ProviderConnection,
            $provider,
            $provider,
            'mail:connection:foreign-scope',
            null,
            null,
            $definition,
            null,
            null,
            null,
            ['external_account_reference' => 'provider-account-foreign-scope', 'credential_reference' => 'vault:provider-email:foreign', 'credential_generation' => 1],
        ), $unprivileged->account, 'configuration outside current scope'));
        self::assertSame(2, DB::table('communication_provider_configurations')->count());
        self::assertCount(5, $safeguardCalls);
    }

    public function test_channel_catalogue_writer_rechecks_main_session_and_fences_history_access(): void
    {
        $main = $this->portal();
        [$root, $session] = $this->account($main, mfa: true);
        $this->installRoot($main, $root);
        $safeguardCalls = [];
        $probe = new class($safeguardCalls) implements ChannelQualificationProbe
        {
            /** @var list<array{operation:string,actor:string,source:string,reference:string}> */
            private array $safeguardCalls;

            public bool $authorizedBeforeProbe = false;

            public int $calls = 0;

            /** @param list<array{operation:string,actor:string,source:string,reference:string}> $safeguardCalls */
            public function __construct(array &$safeguardCalls)
            {
                $this->safeguardCalls = &$safeguardCalls;
            }

            public function inspect(ChannelQualificationRequest $request): ChannelQualificationObservation
            {
                $last = $this->safeguardCalls === []
                    ? null
                    : $this->safeguardCalls[array_key_last($this->safeguardCalls)]['operation'];
                $this->authorizedBeforeProbe = $last === 'channel_contract_versions.validate';
                $this->calls++;
                $checkedAt = CarbonImmutable::now()->subSecond();

                return new ChannelQualificationObservation('read_only_fixture', ChannelQualificationResult::Qualified,
                    $checkedAt, $checkedAt->addDay(), 'fixture:main-channel:'.$this->calls);
            }
        };
        $safeguards = new class($safeguardCalls) implements AuthorityChangeGuard
        {
            /** @var list<array{operation:string,actor:string,source:string,reference:string}> */
            public array $calls;

            /** @param list<array{operation:string,actor:string,source:string,reference:string}> $calls */
            public function __construct(array &$calls)
            {
                $this->calls = &$calls;
            }

            public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
            {
                SecurityChangeFence::assertHeld();
                $authority = $after['authority'] ?? null;
                if (! in_array($operation, ['channel_catalogue.metadata_edit', 'channel_contract_versions.create_edit',
                    'channel_contract_versions.validate', 'channel_contract_versions.publish',
                    'channel_contract_versions.select_effective', 'channel_catalogue.activate',
                    'channel_catalogue.deactivate', 'channel_catalogue.archive',
                    'channel_catalogue.view_history'], true)
                    || $actor === null || $reason === '' || ! is_array($authority)
                    || ! is_string($authority['source'] ?? null) || ! is_string($authority['reference'] ?? null)) {
                    throw new InvalidArgumentException('Incomplete authenticated channel safeguards.');
                }
                $this->calls[] = ['operation' => $operation, 'actor' => $actor->value,
                    'source' => $authority['source'], 'reference' => $authority['reference']];
            }
        };
        $adapters = new ProviderAdapterRegistry;
        $adapters->register(new ProviderAdapterDefinition('development.email', 1, [
            ProviderChannel::Email->value => [ProviderAdapterCapability::Dispatch, ProviderAdapterCapability::DeliveryEvidence],
        ], $probe));
        $store = new ChannelCatalogueStore(
            new AuthenticatedChannelCatalogueChange($this->evaluator, $root, $session, self::SECRET, $safeguards, $adapters),
            $adapters,
        );
        $catalogue = $store->register(ProviderChannel::Email, ['label' => 'Email'], $root->account, 'register channel');
        $store->editMetadata($catalogue, 1, ['label' => 'Transactional email'], $root->account, 'edit Main catalogue');
        $contract = $store->createVersion($catalogue, [
            'adapter_identity' => 'development.email',
            'adapter_version' => 1,
            'capabilities' => ['delivery_evidence'],
            'destination' => 'registered-recipient',
            'content' => 'registered-template',
        ], $root->account, 'create Main contract');
        $store->validateVersion($contract, $root->account, 'validate Main contract');
        self::assertSame(2, $store->publishVersion($contract, 1, $root->account, 'publish Main contract'));
        $history = $store->history($catalogue, $root->account);

        self::assertCount(2, $history['catalogue']);
        self::assertCount(2, $history['contracts']);
        self::assertSame(['channel_catalogue.metadata_edit', 'channel_contract_versions.create_edit',
            'channel_contract_versions.validate', 'channel_contract_versions.publish', 'channel_catalogue.view_history'],
            array_column($safeguardCalls, 'operation'));
        self::assertSame(['protected', 'protected', 'protected', 'protected', 'protected'],
            array_column($safeguardCalls, 'source'));
        self::assertSame($root->account->value, $safeguardCalls[0]['actor']);

        // This fixture verifies authenticated operation ordering only; its observation is not provider qualification evidence.
        $qualificationEvidence = $store->qualifyVersion($catalogue, 2, $contract, 2, 0, 'test_sandbox', 'protected_session',
            $root->account, 'record authenticated synthetic observation');
        self::assertTrue($probe->authorizedBeforeProbe);
        self::assertSame(1, $probe->calls);
        self::assertSame('channel_contract_versions.validate', $safeguardCalls[5]['operation']);
        self::assertSame(1, DB::table('communication_channel_qualification_evidence')->count());

        $wrongSecret = new ChannelCatalogueStore(
            new AuthenticatedChannelCatalogueChange($this->evaluator, $root, $session, 'invalid-session-secret', $safeguards, $adapters),
            $adapters,
        );
        $this->deny(fn () => $wrongSecret->editMetadata($catalogue, 2, ['label' => 'Denied edit'],
            $root->account, 'invalid current session secret'));
        self::assertSame(2, (int) DB::table('communication_channel_catalogues')->where('id', $catalogue->value)->value('version'));
        self::assertCount(6, $safeguardCalls);
        $this->deny(fn () => $wrongSecret->qualifyVersion($catalogue, 2, $contract, 2, 0, 'test_sandbox',
            'protected_session', $root->account, 'invalid secret cannot run provider probe'));
        self::assertSame(1, $probe->calls);
        self::assertCount(6, $safeguardCalls);

        $provider = $this->business('provider');
        [$providerActor, $providerSession] = $this->account($provider);
        $foreignContext = new ChannelCatalogueStore(
            new AuthenticatedChannelCatalogueChange($this->evaluator, $providerActor, $providerSession, self::SECRET, $safeguards, $adapters),
            $adapters,
        );
        $this->deny(fn () => $foreignContext->editMetadata($catalogue, 2, ['label' => 'Foreign context'],
            $providerActor->account, 'attempt outside Main Portal'));
        self::assertCount(6, $safeguardCalls);

        $qualification = CanonicalIdentifier::generate();
        $applicability = CanonicalIdentifier::generate();
        $impact = CanonicalIdentifier::generate();
        $this->deny(fn () => $store->selectEffectiveVersion($catalogue, 2, 0, $contract, 2,
            $qualification, $applicability, $impact, 'test', 'protected_session', $root->account,
            'select without persisted qualification evidence'));
        $this->deny(fn () => $store->activate($catalogue, 2, $qualification, $applicability,
            'test', 'protected_session', $root->account, 'activate without persisted qualification evidence'));
        self::assertCount(6, $safeguardCalls);
        self::assertSame(0, DB::table('communication_channel_effective_contracts')->where('catalogue_id', $catalogue->value)->count());
        self::assertSame('draft', DB::table('communication_channel_catalogues')->where('id', $catalogue->value)->value('state'));

        $this->grant($root, 'channel_contract_versions.select_effective');
        $this->grant($root, 'channel_catalogue.activate');
        $store->selectEffectiveVersion($catalogue, 2, 0, $contract, 2, $qualificationEvidence,
            CanonicalIdentifier::generate(), CanonicalIdentifier::generate(), 'test_sandbox', 'protected_session',
            $root->account, 'select exact authenticated qualified channel contract');
        self::assertSame(3, $store->activate($catalogue, 2, $qualificationEvidence, CanonicalIdentifier::generate(),
            'test_sandbox', 'protected_session', $root->account, 'activate exact authenticated qualified channel'));
        self::assertSame('active', DB::table('communication_channel_catalogues')->where('id', $catalogue->value)->value('state'));
        self::assertSame(['channel_contract_versions.select_effective', 'channel_catalogue.activate'],
            array_column(array_slice($safeguardCalls, 6), 'operation'));
    }

    public function test_authenticated_message_template_guard_accepts_server_sequenced_variant_drafts_only(): void
    {
        $main = $this->portal();
        [$root, $session] = $this->account($main, mfa: true);
        $this->installRoot($main, $root);
        $this->grant($root, 'message_templates.register');
        $this->grant($root, 'message_template_variants.edit_draft');
        $this->grant($root, 'message_template_variants.create_draft');
        $this->grant($root, 'message_template_variants.discard_draft');
        $this->grant($root, 'message_template_variants.publish');
        $this->grant($root, 'message_template_variants.select_effective');
        $this->grant($root, 'message_template_variants.view_history');

        $contracts = new MessageTemplateContractRegistry;
        $contracts->register(new MessageTemplateContract('account.security', 1, 'account.security', 'email', 'en',
            false, 'plain_text', [new MessageTemplateField('account.name', 'string', true)], 4096));
        $evidenceResolver = new MessageTemplateLifecycleEvidenceResolver($contracts);
        $guard = new AuthenticatedMessageTemplateChange($this->evaluator, $root, $session, self::SECRET, $this,
            $evidenceResolver);
        $template = (new MessageTemplateCatalogueStore($guard, $evidenceResolver))->register('security', 'variant.notice',
            'Variant notice', 'Authenticated variant draft regression', ['purpose' => 'account.security'],
            $root->account, 'register authenticated variant template');
        $store = new MessageTemplateVariantCatalogueStore($guard, $contracts);
        $create = fn (CanonicalIdentifier $actor, string $reason) => $store->createDraft($template, 'email', 'en',
            ['purpose' => 'account.security'], 'account.security', 1, 'Hello {{account.name}}', $actor, $reason);

        $first = $create($root->account, 'create first authenticated draft');
        self::assertSame(1, (int) DB::table('communication_message_template_variant_versions')
            ->where('id', $first->value)->value('version'));
        $this->deny(fn () => $create($root->account, 'duplicate active draft'));
        self::assertSame(1, DB::table('communication_message_template_variant_versions')->count());

        self::assertSame(2, $store->discardDraft($first, 1, $root->account, 'discard first authenticated draft'));
        $variantId = DB::table('communication_message_template_variant_versions')->where('id', $first->value)->value('variant_id');
        $stale = ['template_id' => $template->value, 'variant_id' => $variantId,
            'version_id' => CanonicalIdentifier::generate()->value, 'version' => 3, 'revision' => 1,
            'channel' => 'email', 'language' => 'en', 'applicability' => ['purpose' => 'account.security'],
            'contract_identity' => 'account.security', 'contract_version' => 1,
            'source' => 'Hello {{account.name}}', 'state' => 'draft'];
        $this->deny(fn () => DB::transaction(function () use ($guard, $root, $stale): void {
            SecurityChangeFence::acquire();
            $guard->verify('message_template_variants.create_draft', $root->account, [], $stale, 'stale sequence');
        }));

        $second = $create($root->account, 'create subsequent authenticated draft');
        self::assertSame(2, (int) DB::table('communication_message_template_variant_versions')
            ->where('id', $second->value)->value('version'));
        self::assertSame($variantId, DB::table('communication_message_template_variant_versions')
            ->where('id', $second->value)->value('variant_id'));

        $templateRow = DB::table('communication_message_templates')->where('id', $template->value)->first();
        $variantRow = DB::table('communication_message_template_variants')->where('id', $variantId)->first();
        $versionRow = DB::table('communication_message_template_variant_versions')->where('id', $second->value)->first();
        $evidence = $evidenceResolver->forVariant(
            ['id' => $templateRow->id, 'applicability' => $templateRow->applicability,
                'state' => $templateRow->state, 'revision' => (int) $templateRow->revision],
            ['id' => $variantRow->id, 'template_id' => $variantRow->template_id, 'channel' => $variantRow->channel,
                'language' => $variantRow->language, 'applicability' => $variantRow->applicability],
            ['id' => $versionRow->id, 'version' => (int) $versionRow->version, 'revision' => (int) $versionRow->revision,
                'contract_identity' => $versionRow->contract_identity, 'contract_version' => (int) $versionRow->contract_version,
                'source' => $versionRow->source]);
        $before = ['template_id' => $template->value, 'variant_id' => $variantId, 'version_id' => $second->value,
            'version' => 2, 'revision' => 1, 'channel' => 'email', 'language' => 'en',
            'applicability' => ['purpose' => 'account.security'], 'state' => 'draft',
            'contract_identity' => 'account.security', 'contract_version' => 1, 'source' => 'Hello {{account.name}}'];
        $after = [...$before, 'revision' => 2, 'state' => 'published',
            'applicability_reference' => $evidence['applicability']['reference'],
            'validation_reference' => $evidence['validation']['reference'],
            'impact_review_reference' => $evidence['impact_review']['reference'], 'lifecycle_evidence' => $evidence];
        $mismatched = $after;
        $mismatched['lifecycle_evidence']['validation']['source_sha256'] = hash('sha256', 'different source');
        $this->deny(fn () => DB::transaction(function () use ($guard, $root, $before, $mismatched): void {
            SecurityChangeFence::acquire();
            $guard->verify('message_template_variants.publish', $root->account, $before, $mismatched,
                'reject mismatched validation evidence');
        }));
        self::assertSame(2, $store->publishDraft($second, 1, $root->account, 'publish authenticated version'));
        $publishedHistory = DB::table('communication_message_template_variant_history')
            ->where('version_id', $second->value)->where('action', 'published')->value('snapshot');
        self::assertIsString($publishedHistory);
        self::assertSame($second->value, json_decode($publishedHistory, true, flags: JSON_THROW_ON_ERROR)['lifecycle_evidence']['validation']['version_id']);
        $this->deny(fn () => DB::transaction(function () use ($guard, $root, $before, $after): void {
            SecurityChangeFence::acquire();
            $guard->verify('message_template_variants.publish', $root->account, $before, $after,
                'reject stale pre-publication evidence');
        }));

        $editable = $create($root->account, 'create editable authenticated draft');
        self::assertSame(2, $store->editDraft($editable, 1, 'account.security', 1,
            'Edited {{account.name}}', $root->account, 'edit authenticated draft'));
        self::assertSame(3, $store->discardDraft($editable, 2, $root->account,
            'discard edited authenticated draft'));
        self::assertSame(1, $store->selectEffectiveVersion($second, 2, 0, $root->account,
            'select authenticated effective version'));
        self::assertSame(['created', 'published', 'selected'], array_column($store->history(
            $second, $root->account, 'review authenticated effective history'), 'action'));

        $provider = $this->business('provider');
        [$providerActor, $providerSession] = $this->account($provider);
        $foreignGuard = new AuthenticatedMessageTemplateChange($this->evaluator, $providerActor, $providerSession,
            self::SECRET, $this, new MessageTemplateLifecycleEvidenceResolver($contracts));
        $foreignStore = new MessageTemplateVariantCatalogueStore($foreignGuard, $contracts);
        $this->deny(fn () => $foreignStore->createDraft($template, 'email', 'en', ['purpose' => 'account.security'],
            'account.security', 1, 'Hello {{account.name}}', $providerActor->account, 'foreign actor attempt'));
        $third = $store->createDraft($template, 'email', 'en', ['purpose' => 'account.security'],
            'account.security', 1, 'Welcome {{account.name}}', $root->account, 'create unauthorized publish fixture');
        $this->deny(fn () => $foreignStore->publishDraft($third, 1, $providerActor->account,
            'foreign actor cannot publish'));
        self::assertSame(4, DB::table('communication_message_template_variant_versions')->count());
    }

    public function test_authenticated_message_template_guard_covers_the_full_template_lifecycle(): void
    {
        $main = $this->portal();
        [$root, $session] = $this->account($main, mfa: true);
        $this->installRoot($main, $root);
        foreach (['message_templates.register', 'message_templates.edit_draft', 'message_templates.activate',
            'message_templates.deactivate', 'message_templates.archive', 'message_templates.view_history'] as $operation) {
            $this->grant($root, $operation);
        }

        $contracts = new MessageTemplateContractRegistry;
        $contracts->register(new MessageTemplateContract('account.security', 1, 'account.security', 'email', 'en',
            false, 'plain_text', [new MessageTemplateField('account.name', 'string', true)], 4096));
        $resolver = new MessageTemplateLifecycleEvidenceResolver($contracts);
        $guard = new AuthenticatedMessageTemplateChange($this->evaluator, $root, $session, self::SECRET, $this, $resolver);
        $store = new MessageTemplateCatalogueStore($guard, $resolver);

        $template = $store->register('security', 'protected.lifecycle', 'Protected lifecycle',
            'Protected template lifecycle coverage', ['purpose' => 'account.security'], $root->account,
            'register protected lifecycle template');
        self::assertSame(2, $store->editDraft($template, 1, 'Protected lifecycle revised',
            'Revised protected template lifecycle coverage', ['purpose' => 'account.security'], $root->account,
            'edit protected lifecycle draft'));
        self::assertSame(3, $store->transition($template, 2, LogicalMessageTemplateState::Active,
            $root->account, 'activate protected lifecycle template'));
        self::assertSame(4, $store->transition($template, 3, LogicalMessageTemplateState::Inactive,
            $root->account, 'deactivate protected lifecycle template'));
        self::assertSame(5, $store->transition($template, 4, LogicalMessageTemplateState::Archived,
            $root->account, 'archive protected lifecycle template'));

        $history = $store->history($template, $root->account, 'review protected lifecycle history');
        self::assertSame(['registered', 'edited', 'activated', 'deactivated', 'archived'], array_column($history, 'action'));
        self::assertSame('archived', DB::table('communication_message_templates')->where('id', $template->value)->value('state'));
    }

    public function test_session_policy_requires_exact_jurisdiction_scope_and_current_permission(): void
    {
        $main = $this->portal();
        $provider = $this->business('provider');
        $organization = $this->business('organization', provider: $provider);
        [$protected] = $this->account($main);
        $this->installRoot($main, $protected);
        [$administrator, $mainSession] = $this->account($main);
        [$actor, $session] = $this->account($provider);
        $evaluate = fn (SessionPolicyOperation $operation, RoleOwner $target) => $this->evaluator->sessionPolicy(
            $actor, $session, self::SECRET, $operation, $target,
        );
        $this->scopeRow($actor, $provider, 'Self');
        $this->scopeRow($actor, $organization, 'Selected');
        $this->deny(fn () => $evaluate(SessionPolicyOperation::Configure, $provider));
        $source = $this->grant($actor, 'session_policy.configure');
        self::assertSame($source, $evaluate(SessionPolicyOperation::Configure, $provider)['grant']->id);
        $this->deny(fn () => $evaluate(SessionPolicyOperation::Configure, $organization));
        $this->deny(fn () => $evaluate(SessionPolicyOperation::SetOverrideEligibility, $provider));
        $this->deny(fn () => $this->evaluator->businessGrant($actor, $session, self::SECRET, 'session_policy.configure', $provider->id));

        $govern = fn (RoleOwner $target) => $this->evaluator->sessionPolicy(
            $administrator, $mainSession, self::SECRET, SessionPolicyOperation::SetOverrideEligibility, $target,
        );
        $permission = $this->grant($administrator, 'session_policy.set_override_eligibility');
        $this->deny(fn () => $govern($organization));
        $this->scopeRow($administrator, $organization, 'Selected');
        self::assertSame($permission, $govern($organization)['grant']->id);
        $this->deny(fn () => $govern($provider));

        DB::table('authorization_direct_grants')->where('id', $source)->update(['ended_at' => now()]);
        $this->deny(fn () => $evaluate(SessionPolicyOperation::Configure, $provider));
    }

    public function test_initialization_inventory_reads_exact_scope_revisions_and_override_eligibility(): void
    {
        [$main, $root, $session] = $this->policyRoot();
        $provider = $this->business('provider');
        $writer = $this->policyWriter();
        $writer->execute($root, $session, self::SECRET, $main, $this->initialSessionPolicy(), 'initialize', $this->unusedConfigurationProof());
        $this->securityWriter()->execute($root, $session, self::SECRET, $main, $this->initialSecurityPolicy(), 'initialize-security', $this->unusedConfigurationProof());
        self::assertSame(['mode' => 'otp', 'temporary_password_channel' => null, 'otp_channel' => 'email'],
            app(ConfigurationInitialization::class)->resolveOrdinarySetup($provider->id));
        $this->writeSessionPolicy($writer, $root, $session, $provider, SessionPolicyOperation::SetOverrideEligibility,
            ['session.web_limit' => true], ['session.web_limit' => 0]);
        $entries = array_column(app(ConfigurationInitialization::class)->settings($provider->id), null, 'key');
        self::assertTrue($entries['session.web_limit']['overrideEligible']);
        self::assertSame($main->id->value, $entries['session.web_limit']['sourceScope']);
        self::assertSame([$main->id->value => 1, $provider->id->value => 1], $entries['session.web_limit']['scopeRevisions']);
        self::assertTrue($entries['platform.currency']['currentResolved']);
        self::assertTrue($entries['credential.setup_mode']['currentResolved']);
        self::assertSame($main->id->value, $entries['credential.setup_mode']['sourceScope']);
        self::assertTrue($entries['credential.setup_channel']['currentResolved']);
        self::assertSame($main->id->value, $entries['credential.setup_channel']['sourceScope']);
        self::assertSame($main->id->value, $entries['credential.temporary_password_minutes']['sourceScope']);
        self::assertSame($main->id->value, $entries['credential.setup_session_minutes']['sourceScope']);
        self::assertArrayNotHasKey('mfa.challenge_attempts', $entries);
        self::assertSame(['attempts' => 5, 'windowSeconds' => 60], app(SecuritySettings::class)->limits($provider->id));
        $mainEntries = array_column(app(ConfigurationInitialization::class)->settings($main->id), null, 'key');
        self::assertSame(5, $mainEntries['mfa.challenge_attempts']['effective']);
        self::assertSame(60, $mainEntries['mfa.challenge_window_seconds']['effective']);
        self::assertTrue($mainEntries['mfa.challenge_attempts']['currentResolved']);
        self::assertSame(8, DB::table('session_setting_revisions')->count());
    }

    public function test_protected_main_portal_overview_reuses_canonical_inventory_without_mutation(): void
    {
        [$main, $root, $session] = $this->policyRoot();
        $writer = $this->policyWriter();
        $writer->execute($root, $session, self::SECRET, $main, $this->initialSessionPolicy(), 'overview-session', $this->unusedConfigurationProof());
        $this->securityWriter()->execute($root, $session, self::SECRET, $main, $this->initialSecurityPolicy(), 'overview-security', $this->unusedConfigurationProof());
        $target = DB::table('main_portal_identity')->where('id', $main->id->value)->value('target_id');
        self::assertIsString($target);

        $console = new class implements ProtectedConsoleAuthority
        {
            public ?ProtectedConsolePurpose $purpose = null;

            public function assertAuthorized(CanonicalIdentifier $target, ProtectedConsolePurpose $purpose): void
            {
                $this->purpose = $purpose;
                if ($purpose !== ProtectedConsolePurpose::MainPortalSetupOverview) {
                    throw new InvalidArgumentException('Overview console purpose rejected.');
                }
            }
        };
        $before = DB::table('execution_attempts')->count();
        $overview = (new MainPortalOperationalOverview(app(ConfigurationInitialization::class), $console))
            ->read(CanonicalIdentifier::fromString($target));

        self::assertSame(ProtectedConsolePurpose::MainPortalSetupOverview, $console->purpose);
        self::assertSame($target, $overview['target']);
        self::assertSame($main->id->value, $overview['portal']);
        self::assertSame($root->account->value, $overview['owner']);
        self::assertSame('installed', $overview['installation']);
        self::assertGreaterThanOrEqual(1, $overview['generation']);
        self::assertArrayHasKey('credential.setup_mode', array_column($overview['settings'], null, 'key'));
        $settings = array_column($overview['settings'], null, 'key');
        self::assertSame('DD/MM/YYYY', $settings['platform.date_display_format']['effective']);
        self::assertSame('April-March', $settings['platform.financial_year']['effective']);
        self::assertTrue($settings['platform.date_display_format']['currentResolved']);
        $operations = array_column($overview['operations'], null, 'key');
        self::assertArrayHasKey('sessions.protected_emergency_revoke', $operations);
        self::assertSame(['main'], $operations['sessions.protected_emergency_revoke']['contexts']);
        self::assertSame('protected-owner-console', $operations['sessions.protected_emergency_revoke']['authoritySource']);
        self::assertArrayHasKey('accounts.recover', $operations);
        self::assertContains('main', $operations['accounts.recover']['contexts']);
        self::assertArrayNotHasKey('unit_identity.view', $operations);
        $projection = (new MainPortalOperationalOverview(app(ConfigurationInitialization::class), $console))
            ->readOperationPrerequisites(CanonicalIdentifier::fromString($target), 'accounts.recover',
                static fn (string $key, CanonicalIdentifier $scope): mixed => throw new InvalidArgumentException('Missing prerequisite.'));
        self::assertSame('accounts.recover', $projection['operation']);
        self::assertSame('main', $projection['context']);
        self::assertSame('satisfied', $projection['state']);
        self::assertSame([], $projection['prerequisites']);
        $registeredProjection = (new MainPortalOperationalOverview(app(ConfigurationInitialization::class), $console))
            ->readRegisteredOperationPrerequisites(CanonicalIdentifier::fromString($target), 'accounts.recover');
        self::assertSame($projection, $registeredProjection);
        self::assertArrayNotHasKey('secret', $overview);
        self::assertSame($before, DB::table('execution_attempts')->count());
    }

    public function test_persisted_session_policy_limits_token_deadline_and_cannot_revive_session_after_relaxation(): void
    {
        $this->freezeTime();
        [$main, $root, $session] = $this->policyRoot();
        $ledger = new SessionLedger($this->verifier, new TotpAuthenticator(new RestrictedProofs($this->verifier,
            new DeliveredOtp($this->verifier)), $this->verifier), $this);
        $this->deny(fn () => $ledger->assertCurrent($root->account, $session, self::SECRET));
        $writer = $this->policyWriter();
        $writer->execute($root, $session, self::SECRET, $main, $this->initialSessionPolicy(), 'initialize', $this->unusedConfigurationProof());
        $this->securityWriter()->execute($root, $session, self::SECRET, $main, $this->initialSecurityPolicy(), 'initialize-security', $this->unusedConfigurationProof());
        $idle = 'session.idle_minutes';
        $absolute = 'session.absolute_minutes';
        $token = 'session.access_token_minutes';
        $this->writeSessionPolicy($writer, $root, $session, $main, SessionPolicyOperation::Configure,
            [$idle => 2, $absolute => 3, $token => 1], [$idle => 1, $absolute => 1, $token => 1]);
        self::assertTrue($ledger->accessTokenDeadline($root->account, $session, self::SECRET)->equalTo(now()->addMinute()));
        $this->travel(1)->minutes();
        $ledger->continueSession($root->account, $session, self::SECRET);
        $this->writeSessionPolicy($writer, $root, $session, $main, SessionPolicyOperation::Configure,
            [$idle => 30, $absolute => 720], [$idle => 2, $absolute => 2]);
        $this->travel(2)->minutes();
        $this->deny(fn () => $ledger->refresh($root->account, $session, self::SECRET));
        self::assertSame('Expired', DB::table('normal_sessions')->where('id', $session->value)->value('state'));
    }

    public function test_persisted_provider_cap_limits_only_its_own_full_and_restricted_admission(): void
    {
        [$main, $root, $rootSession] = $this->policyRoot();
        $provider = $this->business('provider');
        $peer = $this->business('provider');
        [$actor, $oldId] = $this->account($provider);
        [$other] = $this->account($peer);
        $this->scopeRow($actor, $provider, 'Self');
        $this->grant($actor, 'session_policy.configure');
        $writer = $this->policyWriter();
        $writer->execute($root, $rootSession, self::SECRET, $main, $this->initialSessionPolicy(), 'initialize', $this->unusedConfigurationProof());
        $this->securityWriter()->execute($root, $rootSession, self::SECRET, $main, $this->initialSecurityPolicy(), 'initialize-security', $this->unusedConfigurationProof());
        $key = 'session.web_limit';
        $this->writeSessionPolicy($writer, $root, $rootSession, $provider, SessionPolicyOperation::SetOverrideEligibility, [$key => true], [$key => 0]);
        $this->writeSessionPolicy($writer, $actor, $oldId, $provider, SessionPolicyOperation::Configure, [$key => 1], [$key => 1]);

        $ledger = new SessionLedger($this->verifier, new TotpAuthenticator(new RestrictedProofs($this->verifier,
            new DeliveredOtp($this->verifier)), $this->verifier), $this);
        $admit = function (TrustedContext $subject, bool $restricted) use ($ledger): array {
            $id = $subject->account;
            $password = 'Synthetic-admission-fixture-251';
            DB::table('credential_identities')->where('user_id', $id->value)->update(['password_hash' => password_hash($password, PASSWORD_BCRYPT), 'established_at' => now()]);
            $identity = DB::table('account_session_identities')->where('user_id', $id->value)->value('id');
            $code = DB::table('user_masters')->where('id', $id->value)->value('user_code');

            return $ledger->admit($id, CanonicalIdentifier::fromString($identity), $code, 'email', $id->value.'@example.test', $password,
                requestRestrictedAdmission: $restricted);
        };

        $this->deny(fn () => $admit($actor, false));
        $flow = $admit($actor, true);
        self::assertTrue($flow['restricted']);
        self::assertArrayNotHasKey('restricted', $admit($other, false));
        self::assertSame('Active', DB::table('normal_sessions')->where('id', $oldId->value)->value('state'));
        $new = $ledger->admitAfterSelection($actor->account, CanonicalIdentifier::fromString($flow['id']), $flow['secret'], $oldId);
        self::assertSame('Active', DB::table('normal_sessions')->where('id', $new['id'])->value('state'));
    }

    public function test_direct_configuration_retries_only_the_exact_proven_noncommit(): void
    {
        [$main, $root, $session] = $this->policyRoot();
        $proof = $this->unusedConfigurationProof();
        foreach ([$this->initialSessionPolicy(), $this->initialSecurityPolicy()] as $change) {
            $command = new ConfigurationCommand($main, $change);
            $key = hash('sha256', $command->fingerprint);
            $write = function (string $request, bool $unknown = false, bool $controlledRetry = false) use ($change, $main, $root, $session, $proof): string {
                $writer = $change instanceof SessionPolicyChange ? $this->policyWriter(uncertain: $unknown) : $this->securityWriter(uncertain: $unknown);

                return $writer->execute($root, $session, self::SECRET, $main, $change, $request, $proof, $controlledRetry);
            };
            $this->deny(fn () => $write($key, true));
            $attempt = DB::table('execution_attempts')->where('request_key', $key)->sole();
            self::assertSame('uncertain', $attempt->status);
            self::assertSame('security', $attempt->owner);
            self::assertSame($command->fingerprint, $attempt->fingerprint);
            self::assertEqualsCanonicalizing($command->effects(), json_decode($attempt->effect_keys, true, flags: JSON_THROW_ON_ERROR));
            $retry = hash('sha256', 'other-'.$key);
            $this->deny(fn () => $write($retry));
            self::assertDatabaseMissing('execution_attempts', ['request_key' => $retry]);
            self::assertDatabaseMissing($command->resource, ['scope_id' => $main->id->value]);
            self::assertDatabaseMissing('mandatory_audit', ['attempt_id' => $attempt->id]);
            $this->deny(fn () => $write($retry, controlledRetry: true));
            DB::beginTransaction();
            try {
                $this->deny(fn () => $write($key, unknown: true, controlledRetry: true));
                self::assertDatabaseHas('execution_attempts', ['id' => $attempt->id, 'status' => 'uncertain', 'retry_count' => 1]);
                $this->deny(fn () => $write($key, controlledRetry: true));
            } finally {
                DB::rollBack();
            }
            self::assertSame($attempt->id, $write($key, controlledRetry: true));
            self::assertDatabaseHas('execution_attempts', ['id' => $attempt->id, 'status' => 'committed', 'retry_count' => 1]);
            $this->deny(fn () => $write($key, controlledRetry: true));
            self::assertSame(1, DB::table('mandatory_audit')->where('attempt_id', $attempt->id)->count());
        }
    }

    public function test_session_policy_synchronizes_absent_settings_and_audits_actual_authority(): void
    {
        [$main, $actor, $session] = $this->policyRoot();
        $writer = $this->policyWriter();
        $change = $this->initialSessionPolicy();
        $request = CanonicalIdentifier::generate()->value;
        $result = $writer->execute($actor, $session, self::SECRET, $main, $change, $request, $this->unusedConfigurationProof());
        self::assertSame($result, $writer->execute($actor, $session, self::SECRET, $main, $change, $request, $this->unusedConfigurationProof()));
        $audit = DB::table('mandatory_audit')->where('attempt_id', $result)->where('owner', 'security')
            ->where('event', SessionPolicyOperation::Synchronize->value)->first();
        self::assertNotNull($audit);
        $conflictingFacts = json_decode($audit->facts, true, flags: JSON_THROW_ON_ERROR);
        $conflictingFacts['setting_revisions']['session.absolute_minutes'] = 999999;
        DB::table('mandatory_audit')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'attempt_id' => $result, 'owner' => $audit->owner,
            'event' => $audit->event, 'actor_key' => $audit->actor_key, 'context_key' => $audit->context_key,
            'facts' => json_encode((object) $conflictingFacts, JSON_THROW_ON_ERROR), 'occurred_at' => now(),
        ]);
        $this->deny(fn () => DB::transaction(function () use ($main, $change, $result, $actor): void {
            SecurityChangeFence::acquire();
            (new ConfigurationCommand($main, $change))->assertCommitted($result, $actor->account->value, $actor->context->value, null);
        }));

        $configured = $this->writeSessionPolicy($writer, $actor, $session, $main, SessionPolicyOperation::Configure,
            ['session.absolute_minutes' => 60], ['session.absolute_minutes' => 1]);
        $this->deny(fn () => DB::transaction(function () use ($main, $configured, $actor): void {
            SecurityChangeFence::acquire();
            $different = new SessionPolicyChange(SessionPolicyOperation::Configure,
                ['session.absolute_minutes' => 59], ['session.absolute_minutes' => 1]);
            (new ConfigurationCommand($main, $different))->assertCommitted($configured, $actor->account->value, $actor->context->value, null);
        }));
        $this->writeSessionPolicy($writer, $actor, $session, $main, SessionPolicyOperation::SetLockedMaximum,
            ['session.absolute_minutes' => 60], ['session.absolute_minutes' => 2]);
        $writer->execute($actor, $session, self::SECRET, $main, $change, CanonicalIdentifier::generate()->value, $this->unusedConfigurationProof());
        self::assertSame(60, app(SessionSettings::class)->readPolicy($main->id)['session.absolute_minutes']);
        self::assertSame(9, DB::table('session_setting_revisions')->count());

        $facts = json_decode(DB::table('mandatory_audit')->where('attempt_id', $result)->value('facts'), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('protected', $facts['authority_source']);
        self::assertSame($actor->context->value, $facts['working_context']);
        self::assertSame($this->permission('session_policy.synchronize')->value, $facts['permission']);
        self::assertSame(7, count($facts['setting_revisions']));
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    public function test_session_policy_rolls_back_stale_incompatible_and_lockout_changes(): void
    {
        $initialSecurityAttempts = DB::table('execution_attempts')->where('owner', 'security')->count();
        [$main, $root, $rootSession] = $this->policyRoot();
        $org = $this->business('organization');
        $unit = $this->business('shop', $org);
        [$actor, $session] = $this->account($org);
        $this->scopeRow($actor, $org, 'Self');
        $configure = $this->grant($actor, 'session_policy.configure');
        $this->grant($actor, 'session_policy.remove_override');
        $this->associate($actor, $unit);
        $unitActor = TrustedContext::fromVerifiedFacts($actor->account, $actor->account, 'unit', $unit->id, 'operate');
        $this->scopeRow($unitActor, $unit, 'Self');
        $this->grant($unitActor, 'session_policy.configure');
        $writer = $this->policyWriter();
        $writer->execute($root, $rootSession, self::SECRET, $main, $this->initialSessionPolicy(), 'initialize', $this->unusedConfigurationProof());
        $idle = 'session.idle_minutes';
        $absolute = 'session.absolute_minutes';
        $this->deny(fn () => $this->writeSessionPolicy($writer, $actor, $session, $org, SessionPolicyOperation::Configure, [$idle => 10], [$idle => 0]));
        $this->writeSessionPolicy($writer, $root, $rootSession, $org, SessionPolicyOperation::SetOverrideEligibility, [$idle => true], [$idle => 0]);
        $this->writeSessionPolicy($writer, $actor, $session, $org, SessionPolicyOperation::Configure, [$idle => 10], [$idle => 1]);
        $this->writeSessionPolicy($writer, $root, $rootSession, $unit, SessionPolicyOperation::SetOverrideEligibility, [$absolute => true], [$absolute => 0]);
        $this->writeSessionPolicy($writer, $unitActor, $session, $unit, SessionPolicyOperation::Configure, [$absolute => 20], [$absolute => 1]);

        $this->deny(fn () => $this->writeSessionPolicy($writer, $actor, $session, $org, SessionPolicyOperation::Configure, [$idle => 11], [$idle => 1]));
        $this->deny(fn () => $this->writeSessionPolicy($writer, $actor, $session, $org, SessionPolicyOperation::RemoveOverride, [$idle => null], [$idle => 2]));
        $this->deny(fn () => $this->writeSessionPolicy($writer, $root, $rootSession, $org, SessionPolicyOperation::SetOverrideEligibility, [$idle => false], [$idle => 2]));
        $unsafeProof = CanonicalIdentifier::generate();
        $this->deny(fn () => $this->writeSessionPolicy($this->policyWriter($unsafeProof, console: false), $root, $rootSession,
            $main, SessionPolicyOperation::Configure, ['session.web_limit' => 2], ['session.web_limit' => 1]));
        self::assertFalse(DB::table('cache')->where('key', $unsafeProof->value)->exists());
        self::assertSame($initialSecurityAttempts + 5, DB::table('execution_attempts')->where('owner', 'security')->count());
        self::assertSame(11, DB::table('session_setting_revisions')->count());
        self::assertSame(10, app(SessionSettings::class)->readPolicy($unit->id)[$idle]);

        $commit = new SessionPolicyChange(SessionPolicyOperation::Configure, [$idle => 11], [$idle => 2]);
        $writer->execute($actor, $session, self::SECRET, $org, $commit, 'revoked-actor-retry', $this->unusedConfigurationProof());
        DB::table('authorization_direct_grants')->where('id', $configure)->update(['ended_at' => now()]);
        $this->deny(fn () => $writer->execute($actor, $session, self::SECRET, $org, $commit, 'revoked-actor-retry', $this->unusedConfigurationProof()));
    }

    public function test_non_session_security_writer_authorizes_exact_scope_and_rejects_replay_and_stale_changes(): void
    {
        [$main, $root, $rootSession] = $this->policyRoot();
        $writer = $this->securityWriter();
        $writer->execute($root, $rootSession, self::SECRET, $main, $this->initialSecurityPolicy(), 'initialize-security', $this->unusedConfigurationProof());
        $settings = app(SecuritySettings::class);
        self::assertSame(8, $settings->passwordPolicy($main->id)->minimum);
        self::assertSame(15, $settings->passwordPolicy($main->id, protectedOwner: true)->minimum);
        self::assertFalse($settings->mandatoryMfa($main->id));
        self::assertSame(15, $settings->minutes($main->id));
        self::assertSame(15, $settings->temporaryPasswordMinutes($main->id));
        self::assertSame(['attempts' => 5, 'windowSeconds' => 60], $settings->limits($main->id));
        $minimum = 'password.minimum';
        $change = new SecurityPolicyChange(SecurityPolicyOperation::Configure, [$minimum => 12], [$minimum => 1]);
        $proof = CanonicalIdentifier::generate();
        $qualified = $this->securityWriter($proof);
        $qualified->execute($root, $rootSession, self::SECRET, $main, $change, 'security-change', $this->unusedConfigurationProof());
        self::assertSame(12, app(SecuritySettings::class)->readPolicy($main->id)[$minimum]);
        self::assertSame(12, $settings->passwordPolicy($main->id)->minimum);

        $validity = new SecurityPolicyChange(SecurityPolicyOperation::Configure,
            ['credential.setup_session_minutes' => 10, 'credential.temporary_password_minutes' => 5],
            ['credential.setup_session_minutes' => 1, 'credential.temporary_password_minutes' => 1]);
        $this->securityWriter()->execute($root, $rootSession, self::SECRET, $main, $validity, 'security-validity-change', $this->unusedConfigurationProof());
        self::assertSame(10, $settings->minutes($main->id));
        self::assertSame(5, $settings->temporaryPasswordMinutes($main->id));

        $rate = new SecurityPolicyChange(SecurityPolicyOperation::Configure,
            ['mfa.challenge_attempts' => 3, 'mfa.challenge_window_seconds' => 300],
            ['mfa.challenge_attempts' => 1, 'mfa.challenge_window_seconds' => 1]);
        $this->securityWriter()->execute($root, $rootSession, self::SECRET, $main, $rate, 'security-totp-governance-change', $this->unusedConfigurationProof());
        self::assertSame(['attempts' => 3, 'windowSeconds' => 300], $settings->limits($main->id));

        $provider = $this->business('provider');
        $eligibility = new SecurityPolicyChange(SecurityPolicyOperation::SetOverrideEligibility,
            ['credential.setup_session_minutes' => true], ['credential.setup_session_minutes' => 0]);
        $this->securityWriter()->execute($root, $rootSession, self::SECRET, $provider, $eligibility, 'security-validity-eligibility', $this->unusedConfigurationProof());
        [$providerActor, $providerSession] = $this->account($provider);
        $this->scopeRow($providerActor, $provider, 'Self');
        $this->grant($providerActor, SecurityPolicyOperation::Configure->value);
        $override = new SecurityPolicyChange(SecurityPolicyOperation::Configure,
            ['credential.setup_session_minutes' => 5], ['credential.setup_session_minutes' => 1]);
        $this->securityWriter()->execute($providerActor, $providerSession, self::SECRET, $provider, $override, 'security-validity-override', $this->unusedConfigurationProof());
        self::assertSame(5, $settings->minutes($provider->id));
        $this->deny(fn () => $this->securityWriter()->execute($providerActor, $providerSession, self::SECRET, $provider,
            new SecurityPolicyChange(SecurityPolicyOperation::Configure,
                ['credential.setup_session_minutes' => 16], ['credential.setup_session_minutes' => 2]), 'security-validity-out-of-range', $this->unusedConfigurationProof()));
        $revokeEligibility = new SecurityPolicyChange(SecurityPolicyOperation::SetOverrideEligibility,
            ['credential.setup_session_minutes' => false], ['credential.setup_session_minutes' => 2]);
        $this->securityWriter()->execute($root, $rootSession, self::SECRET, $provider, $revokeEligibility, 'security-validity-revoke-eligibility', $this->unusedConfigurationProof());
        self::assertSame(10, $settings->minutes($provider->id));
        self::assertSame(5, json_decode($settings->current('credential.setup_session_minutes', $this->scope->resolve($provider->id))->local_value, true));
        $this->deny(fn () => $this->securityWriter()->execute($providerActor, $providerSession, self::SECRET, $provider,
            new SecurityPolicyChange(SecurityPolicyOperation::Configure,
                ['mfa.challenge_attempts' => 3], ['mfa.challenge_attempts' => 0]), 'security-totp-subordinate-override', $this->unusedConfigurationProof()));

        $this->deny(fn () => $qualified->execute($root, $rootSession, self::SECRET, $main, $change, 'security-replay', $this->unusedConfigurationProof()));
        $this->deny(fn () => $writer->execute($root, $rootSession, self::SECRET, $main,
            new SecurityPolicyChange(SecurityPolicyOperation::Configure, [$minimum => 13], [$minimum => 1]), 'security-stale', $this->unusedConfigurationProof()));
        self::assertSame(2, DB::table('security_setting_revisions')->where('setting_key', $minimum)->count());
    }

    public function test_database_configuration_proof_reuses_current_session_factors_under_the_security_fence(): void
    {
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner);
        $password = 'fixture-configuration-proof-password';
        DB::table('credential_identities')->where('user_id', $actor->account->value)->update([
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'established_at' => now(),
        ]);
        $proof = new SessionAdministrationProof($password, null);
        $verifier = new DatabaseConfigurationFreshProof($this->sessionLedger);
        $auditCount = DB::table('mandatory_audit')->count();

        $this->deny(fn () => $verifier->verify($actor, $session, self::SECRET, $proof));
        $reference = DB::transaction(function () use ($actor, $session, $proof, $verifier): CanonicalIdentifier {
            SecurityChangeFence::acquire();

            return $verifier->verify($actor, $session, self::SECRET, $proof);
        });
        self::assertInstanceOf(CanonicalIdentifier::class, $reference);
        self::assertSame($auditCount, DB::table('mandatory_audit')->count());

        $this->deny(fn () => DB::transaction(function () use ($actor, $session, $proof, $verifier): void {
            SecurityChangeFence::acquire();
            $verifier->verify($actor, $session, 'wrong-session-secret', $proof);
        }));
        $this->deny(fn () => DB::transaction(function () use ($actor, $session, $verifier): void {
            SecurityChangeFence::acquire();
            $verifier->verify($actor, $session, self::SECRET,
                new SessionAdministrationProof('incorrect-configuration-password', null));
        }));
    }

    public function test_session_policy_writer_clearance_requires_exact_configuration_fields_and_target(): void
    {
        [, $root, $rootSession] = $this->policyRoot();
        $owner = $this->business('organization');
        $other = $this->business('organization');
        [$actor, $session] = $this->account($owner);
        $this->scopeRow($actor, $owner, 'Self');
        $this->grant($actor, SessionPolicyOperation::Configure->value);
        $elements = FoundationDataElements::registry();
        $access = new DataProtectionAccess($this->evaluator, new DatabaseClearanceResolver,
            new DatabaseEffectiveClassificationResolver($elements), $elements);
        $assertWrite = function () use ($access, $actor, $session, $owner): void {
            DB::transaction(function () use ($access, $actor, $session, $owner): void {
                SecurityChangeFence::acquire();
                $grant = $this->evaluator->sessionPolicy($actor, $session, self::SECRET,
                    SessionPolicyOperation::Configure, $owner)['grant'];
                $access->assertConfigurationWrite($actor, $session, self::SECRET, $owner,
                    SessionPolicyOperation::Configure, $grant);
            }, 3);
        };

        $this->deny($assertWrite);
        $authority = new AuthenticatedDataProtectionChange($this->evaluator,
            new ClearanceManagementCeilings($this->evaluator), $elements, $root, $rootSession, self::SECRET, $this);
        $clearances = new SensitiveClearanceGovernance($elements);
        foreach (['setting_key', 'local_value'] as $field) {
            $clearances->grant($owner, new SensitiveClearanceGrant(CanonicalIdentifier::generate()->value,
                'user', $actor->account->value, $owner->id->value, 'session_setting_revisions',
                SessionPolicyOperation::Configure->value, $field, $owner->id->value, 'Active',
                new \DateTimeImmutable('-1 minute'), null), $root->account, 'Exact configuration field Clearance', $authority);
        }
        $assertWrite();

        $boundary = new ClearanceBoundary($owner->id->value, 'session_setting_revisions', 'Selected',
            ['foundation.session-setting-revisions.local-value'], [SessionPolicyOperation::Configure->value],
            [$other->id->value], new \DateTimeImmutable('-1 minute'), null);
        $this->deny(fn () => ClearanceTarget::validateBoundary($owner, $boundary, $elements));
    }

    public function test_database_configuration_safeguards_bind_clearance_and_fail_closed_for_required_approval(): void
    {
        [$main, $root, $rootSession] = $this->policyRoot();
        $this->writeSessionPolicy($this->policyWriter(), $root, $rootSession, $main,
            SessionPolicyOperation::Synchronize, $this->initialSessionPolicy()->values, []);

        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner);
        $password = 'fixture-configuration-writer-password';
        DB::table('credential_identities')->where('user_id', $actor->account->value)->update([
            'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'established_at' => now(),
        ]);
        $proof = new SessionAdministrationProof($password, null);
        $this->scopeRow($actor, $owner, 'Self');
        $this->grant($actor, SessionPolicyOperation::Configure->value);
        $this->writeSessionPolicy($this->policyWriter(), $root, $rootSession, $owner,
            SessionPolicyOperation::SetOverrideEligibility, ['session.web_limit' => true], ['session.web_limit' => 0]);

        $elements = FoundationDataElements::registry();
        $access = new DataProtectionAccess($this->evaluator, new DatabaseClearanceResolver,
            new DatabaseEffectiveClassificationResolver($elements), $elements);
        $safeguards = new DatabaseConfigurationSafeguards(new DatabaseConfigurationFreshProof($this->sessionLedger),
            $access, new ApprovalPolicyResolver);
        $readiness = new class implements AdministrativePathReadiness
        {
            public function mandatoryMfa(CanonicalIdentifier $account): bool
            {
                return true;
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
        $writer = new SessionPolicyWriter(app(SessionSettings::class), $this->evaluator,
            new ExecutionTransaction(new EventRegistry), new InitializationSynchronization, $safeguards,
            new AdministrativeLockout($this->evaluator, $readiness, $this));
        $change = new SessionPolicyChange(SessionPolicyOperation::Configure,
            ['session.web_limit' => 2], ['session.web_limit' => 1]);
        $auditCount = DB::table('mandatory_audit')->where('owner', 'security')->count();
        $this->deny(fn () => $writer->execute($actor, $session, self::SECRET, $owner, $change,
            'configuration-clearance-required', $proof));
        self::assertSame(1, DB::table('session_setting_revisions')->where('scope_id', $owner->id->value)->count());
        self::assertSame($auditCount, DB::table('mandatory_audit')->where('owner', 'security')->count());

        $authority = new AuthenticatedDataProtectionChange($this->evaluator,
            new ClearanceManagementCeilings($this->evaluator), $elements, $root, $rootSession, self::SECRET, $this);
        $governance = new SensitiveClearanceGovernance($elements);
        foreach (['setting_key', 'local_value'] as $field) {
            $governance->grant($owner, new SensitiveClearanceGrant(CanonicalIdentifier::generate()->value,
                'user', $actor->account->value, $owner->id->value, 'session_setting_revisions',
                SessionPolicyOperation::Configure->value, $field, $owner->id->value, 'Active',
                new \DateTimeImmutable('-1 minute'), null), $root->account, 'Exact configuration field Clearance', $authority);
        }
        $issue = $writer->issuer($actor, $session, self::SECRET, $owner, $change, $proof);
        self::assertNotNull($issue);
        $attempt = $issue('configuration-clearance-required');
        $this->deny(fn () => $issue('reused-configuration-binding'));
        self::assertSame(2, (int) DB::table('session_setting_revisions')->where('scope_id', $owner->id->value)
            ->where('setting_key', 'session.web_limit')->orderByDesc('revision')->value('revision'));
        self::assertSame($auditCount + 1, DB::table('mandatory_audit')->where('owner', 'security')->count());
        self::assertDatabaseHas('execution_attempts', ['id' => $attempt, 'status' => 'committed']);

        $this->securityWriter()->execute($root, $rootSession, self::SECRET, $main, $this->initialSecurityPolicy(),
            'initialize-security-for-configuration-safeguards', $this->unusedConfigurationProof());
        $this->securityWriter()->execute($root, $rootSession, self::SECRET, $owner,
            new SecurityPolicyChange(SecurityPolicyOperation::SetOverrideEligibility,
                ['password.minimum' => true], ['password.minimum' => 0]),
            'security-configuration-override-eligibility', $this->unusedConfigurationProof());
        $this->grant($actor, SecurityPolicyOperation::Configure->value);
        $securityWriter = new SecurityPolicyWriter(app(SecuritySettings::class), $this->evaluator,
            new ExecutionTransaction(new EventRegistry), new InitializationSynchronization, $safeguards,
            new AdministrativeLockout($this->evaluator, $readiness, $this));
        $securityChange = new SecurityPolicyChange(SecurityPolicyOperation::Configure,
            ['password.minimum' => 10], ['password.minimum' => 1]);
        $this->deny(fn () => $securityWriter->execute($actor, $session, self::SECRET, $owner, $securityChange,
            'security-configuration-clearance-required', $proof));
        self::assertSame(1, DB::table('security_setting_revisions')->where('scope_id', $owner->id->value)->count());
        foreach (['setting_key', 'local_value'] as $field) {
            $governance->grant($owner, new SensitiveClearanceGrant(CanonicalIdentifier::generate()->value,
                'user', $actor->account->value, $owner->id->value, 'security_setting_revisions',
                SecurityPolicyOperation::Configure->value, $field, $owner->id->value, 'Active',
                new \DateTimeImmutable('-1 minute'), null), $root->account, 'Exact security configuration field Clearance', $authority);
        }
        $securityAttempt = $securityWriter->execute($actor, $session, self::SECRET, $owner, $securityChange,
            'security-configuration-clearance-required', $proof);
        self::assertSame(10, (int) DB::table('security_setting_revisions')->where('scope_id', $owner->id->value)
            ->where('setting_key', 'password.minimum')->orderByDesc('revision')->value('local_value'));
        self::assertDatabaseHas('execution_attempts', ['id' => $securityAttempt, 'status' => 'committed']);

        $policy = new ApprovalPolicy(CanonicalIdentifier::generate()->value, $owner->id->value,
            $owner->type, $owner->id->value, ApprovalPolicySource::BUSINESS, null,
            SessionPolicyOperation::Configure->value, ['target' => $owner->id->value], [],
            [new ApprovalStage('configuration-review', 0, 1, [['kind' => 'user', 'reference' => $root->account->value]])],
            1, ApprovalPolicyState::ACTIVE, $root->account->value);
        (new ApprovalPolicyStore)->create($policy, $root->account->value, 'Require configuration review');
        $auditCount = DB::table('mandatory_audit')->where('owner', 'security')->count();
        $this->deny(fn () => $writer->execute($actor, $session, self::SECRET, $owner,
            new SessionPolicyChange(SessionPolicyOperation::Configure,
                ['session.web_limit' => 3], ['session.web_limit' => 2]), 'configuration-approval-required', $proof));
        self::assertSame(2, (int) DB::table('session_setting_revisions')->where('scope_id', $owner->id->value)
            ->where('setting_key', 'session.web_limit')->orderByDesc('revision')->value('local_value'));
        self::assertSame($auditCount, DB::table('mandatory_audit')->where('owner', 'security')->count());

        $gateway = new ConfigurationApprovalGateway($this->evaluator, $access, new DatabaseConfigurationFreshProof($this->sessionLedger),
            $writer, $securityWriter, new ExecutionTransaction(new EventRegistry));
        [$reviewer, $reviewSession] = $this->account($owner);
        $this->scopeRow($reviewer, $owner, 'Self');
        $reviewPassword = 'fixture-independent-policy-reviewer';
        DB::table('credential_identities')->where('user_id', $reviewer->account->value)->update([
            'password_hash' => password_hash($reviewPassword, PASSWORD_DEFAULT), 'established_at' => now(),
        ]);
        $reviewProof = new SessionAdministrationProof($reviewPassword, null);
        $from = CarbonImmutable::now()->subSecond();
        $until = $from->addMinutes(10);
        $commands = [
            new ConfigurationCommand($owner, new SessionPolicyChange(SessionPolicyOperation::Configure,
                ['session.web_limit' => 3], ['session.web_limit' => 2])),
            new ConfigurationCommand($owner, new SecurityPolicyChange(SecurityPolicyOperation::Configure,
                ['password.minimum' => 11], ['password.minimum' => 2])),
        ];
        self::assertSame($securityAttempt, $securityWriter->execute($actor, $session, self::SECRET, $owner, $securityChange,
            'security-configuration-clearance-required', $proof));
        self::assertFalse($gateway->submit($actor, $session, self::SECRET, $proof, $commands[1],
            hash('sha256', 'no-policy'), $from, $until)->requestCreated);
        $this->deny(fn () => $writer->execute($actor, $session, self::SECRET, $owner, $change,
            'configuration-clearance-required', $proof));
        foreach ($commands as $index => $command) {
            $operation = $command->change->operation;
            $reviewKey = $operation->reviewPermission();
            $this->grant($reviewer, $reviewKey);
            $rule = new ApprovalPolicy(CanonicalIdentifier::generate()->value, $owner->id->value,
                $owner->type, $owner->id->value, ApprovalPolicySource::USER, $actor->account->value,
                $operation->value, ['target' => $owner->id->value],
                [new ApprovalCondition('setting_count', ApprovalConditionType::INTEGER, ApprovalConditionOperator::EQUALS, 1)],
                [new ApprovalStage('review', 0, 1, [['kind' => 'user', 'reference' => $reviewer->account->value]])],
                1, ApprovalPolicyState::ACTIVE, $root->account->value);
            (new ApprovalPolicyStore)->create($rule, $root->account->value, 'Require independent configuration review');
            $submit = fn (string $suffix) => $gateway->submit($actor, $session, self::SECRET, $proof, $command,
                hash('sha256', $operation->value.$suffix), $from, $until);
            $this->deny(fn () => $submit('missing-clearance'));
            foreach (['setting_key', 'local_value'] as $field) {
                $governance->grant($owner, new SensitiveClearanceGrant(CanonicalIdentifier::generate()->value,
                    'user', $reviewer->account->value, $owner->id->value, $command->resource,
                    $reviewKey, $field, $owner->id->value, 'Active', new \DateTimeImmutable('-1 minute'), null),
                    $root->account, 'Independent review Clearance', $authority);
            }
            $rejected = $submit('reject')->requestId;
            self::assertNotNull($rejected);
            self::assertSame(ApprovalRequestState::REJECTED, $gateway->decide($reviewer, $reviewSession, self::SECRET,
                $reviewProof, $command, $rejected, ApprovalDecision::REJECT));
            $this->approvalDenied(fn () => $gateway->execute($actor, $session, self::SECRET, $proof, $command, $rejected));
            $alternative = new ConfigurationCommand($owner, $command->change instanceof SessionPolicyChange
                ? new SessionPolicyChange(SessionPolicyOperation::Configure, ['session.web_limit' => 4], ['session.web_limit' => 2])
                : new SecurityPolicyChange(SecurityPolicyOperation::Configure, ['password.minimum' => 12], ['password.minimum' => 2]));
            $uncertainId = $gateway->submit($actor, $session, self::SECRET, $proof, $alternative,
                hash('sha256', $operation->value.'uncertain'), $from, $until)->requestId;
            self::assertNotNull($uncertainId);
            self::assertSame(ApprovalRequestState::APPROVED, $gateway->decide($reviewer, $reviewSession, self::SECRET,
                $reviewProof, $alternative, $uncertainId, ApprovalDecision::APPROVE));
            $uncertainGateway = new ConfigurationApprovalGateway($this->evaluator, $access, new DatabaseConfigurationFreshProof($this->sessionLedger),
                $this->policyWriter(uncertain: true), $this->securityWriter(uncertain: true), new ExecutionTransaction(new EventRegistry));
            $this->approvalDenied(fn () => $uncertainGateway->execute($actor, $session, self::SECRET, $proof, $alternative, $uncertainId));
            self::assertDatabaseHas('approval_requests', ['id' => $uncertainId, 'execution_control' => 'uncertain']);
            $this->approvalDenied(fn () => $submit('overlapping'));
            $this->approvalDenied(fn () => $gateway->reconcile($reviewer, $reviewSession, self::SECRET, $reviewProof, $alternative, $uncertainId));
            $this->deny(fn () => $gateway->reconcile($actor, $session, self::SECRET, $reviewProof, $alternative, $uncertainId));
            self::assertSame('no_success', $gateway->reconcile($actor, $session, self::SECRET, $proof, $alternative, $uncertainId)->outcome);
            self::assertDatabaseHas('approval_requests', ['id' => $uncertainId, 'execution_control' => 'reconciled']);
            $this->approvalDenied(fn () => $gateway->execute($actor, $session, self::SECRET, $proof, $alternative, $uncertainId, controlledRetry: true));
            self::assertSame(2, DB::table($command->resource)->where('scope_id', $owner->id->value)->count());
            $this->approvalDenied(fn () => $gateway->submit($actor, $session, self::SECRET, $proof, $alternative,
                hash('sha256', $operation->value.'duplicate'), $from, $until));

            $id = $submit('approve')->requestId;
            self::assertNotNull($id);
            $this->approvalDenied(fn () => $gateway->decide($reviewer, $reviewSession, self::SECRET,
                $reviewProof, $command, 'not-a-canonical-id', ApprovalDecision::APPROVE));
            $storedRequest = DB::table('approval_requests')->where('id', $id)->first();
            self::assertNotNull($storedRequest);
            $corruptRequest = get_object_vars($storedRequest);
            $corruptRequest['id'] = CanonicalIdentifier::generate()->value;
            $corruptRequest['request_key'] = hash('sha256', 'malformed-requester-'.$id);
            $corruptRequest['request_fingerprint'] = hash('sha256', 'malformed-requester-fingerprint-'.$id);
            $corruptContract = json_decode((string) $corruptRequest['frozen_contract'], true, flags: JSON_THROW_ON_ERROR);
            $corruptContract['request_key'] = $corruptRequest['request_key'];
            $corruptContract['request_fingerprint'] = $corruptRequest['request_fingerprint'];
            $corruptRequest['frozen_contract'] = json_encode($corruptContract, JSON_THROW_ON_ERROR);
            $corruptRequest['requester_reference'] = 'not-a-canonical-id';
            $corruptRequest['created_at'] = now();
            $corruptRequest['updated_at'] = now();
            DB::table('approval_requests')->insert($corruptRequest);
            $this->approvalDenied(fn () => $gateway->decide($reviewer, $reviewSession, self::SECRET,
                $reviewProof, $command, $corruptRequest['id'], ApprovalDecision::APPROVE));
            $this->approvalDenied(fn () => $gateway->decide($actor, $session, self::SECRET,
                $proof, $command, $id, ApprovalDecision::APPROVE));
            $this->approvalDenied(fn () => $gateway->decide($reviewer, $reviewSession, self::SECRET,
                $reviewProof, $commands[1 - $index], $id, ApprovalDecision::APPROVE));
            $this->deny(fn () => $gateway->decide($reviewer, $reviewSession, self::SECRET, $proof, $command, $id, ApprovalDecision::APPROVE));
            self::assertSame(ApprovalRequestState::APPROVED, $gateway->decide($reviewer, $reviewSession, self::SECRET,
                $reviewProof, $command, $id, ApprovalDecision::APPROVE));
            $this->approvalDenied(fn () => $gateway->execute($reviewer, $reviewSession, self::SECRET, $reviewProof, $command, $id));
            $this->deny(fn () => $gateway->execute($actor, $session, self::SECRET, $reviewProof, $command, $id));
            $outcome = $gateway->execute($actor, $session, self::SECRET, $proof, $command, $id);
            self::assertSame($outcome, $gateway->execute($actor, $session, self::SECRET, $proof, $command, $id));
            $this->deny(fn () => $gateway->execute($actor, $session, self::SECRET, $reviewProof, $command, $id));
            self::assertSame(1, DB::table('approval_request_decisions')->where('request_id', $id)->count());
            self::assertDatabaseHas('approval_requests', ['id' => $id, 'state' => 'completed']);
            self::assertDatabaseHas($command->resource, ['attempt_id' => $outcome, 'scope_id' => $owner->id->value, 'revision' => 3]);
            self::assertSame($id, DB::table('mandatory_audit')->where('attempt_id', $outcome)->value('facts->configuration_approval'));
            self::assertSame(3, DB::table($command->resource)->where('scope_id', $owner->id->value)->count());
            $auditAttempt = $outcome;
            if ($index === 0) {
                $auditAttempt = DB::table('execution_attempts')->where('owner', 'Approval')->where('operation', $operation->value)
                    ->where('context_key', $owner->id->value)->where('outcome_key', $outcome)->value('id');
            }
            self::assertIsString($auditAttempt);
            $committedAudit = DB::table('mandatory_audit')->where('attempt_id', $auditAttempt)->first();
            self::assertNotNull($committedAudit);
            DB::table('mandatory_audit')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'attempt_id' => $auditAttempt,
                'owner' => $committedAudit->owner, 'event' => 'configuration.conflicting_audit',
                'actor_key' => $committedAudit->actor_key, 'context_key' => $committedAudit->context_key,
                'facts' => $committedAudit->facts, 'occurred_at' => now(),
            ]);
            $this->approvalDenied(fn () => $gateway->execute($actor, $session, self::SECRET, $proof, $command, $id));
            $this->deny(fn () => $submit('stale'));
        }
        $overlap = new ConfigurationCommand($owner, new SessionPolicyChange(SessionPolicyOperation::RemoveOverride,
            ['session.web_limit' => null], ['session.web_limit' => 3]));
        self::assertSame($commands[0]->effects(), $overlap->effects());
        $connection = DB::connection()->getConfig();
        $connection['name'] = 'configuration-effect-contention';
        $second = DB::build($connection);
        try {
            self::assertNotSame(DB::scalar('SELECT pg_backend_pid()'), $second->scalar('SELECT pg_backend_pid()'));
            self::assertFalse($second->scalar('SELECT pg_try_advisory_xact_lock(hashtextextended(?, 0))',
                ['approval-effect:'.$overlap->effects()[0]]));
            self::assertTrue($second->scalar('SELECT pg_try_advisory_xact_lock(hashtextextended(?, 0))',
                ['approval-effect:'.hash('sha256', 'unrelated-setting')]));
        } finally {
            DB::purge('configuration-effect-contention');
        }
        (new AttemptReconciler)->fence('Approval', $overlap->change->operation->value, $owner->id->value,
            hash('sha256', 'uncertain-removal'), $overlap->fingerprint, hash('sha256', 'removal-binding'), $overlap->effects());
        $this->approvalDenied(fn () => $gateway->submit($actor, $session, self::SECRET, $proof,
            new ConfigurationCommand($owner, new SessionPolicyChange(SessionPolicyOperation::Configure,
                ['session.web_limit' => 4], ['session.web_limit' => 3])), hash('sha256', 'overlap'), $from, $until));
        $expired = $writer->issuer($actor, $session, self::SECRET, $owner,
            new SessionPolicyChange(SessionPolicyOperation::Configure, ['session.web_limit' => 4], ['session.web_limit' => 3]), $proof);
        self::assertNotNull($expired);
        $this->travel(6)->minutes();
        try {
            $expired('expired-configuration-binding');
            self::fail('Expired configuration factors were accepted.');
        } catch (InvalidArgumentException $error) {
            self::assertSame('Configuration proof binding unavailable.', $error->getMessage());
        }

        $malformedCommand = new ConfigurationCommand($owner, new SessionPolicyChange(
            SessionPolicyOperation::Configure, ['session.desktop_limit' => 3], ['session.desktop_limit' => 0],
        ));
        $malformedRequest = $gateway->submit($actor, $session, self::SECRET, $proof, $malformedCommand,
            hash('sha256', 'malformed-nested-configuration-envelope'), $from, $until)->requestId;
        self::assertNotNull($malformedRequest);
        self::assertSame(ApprovalRequestState::APPROVED, $gateway->decide($reviewer, $reviewSession, self::SECRET,
            $reviewProof, $malformedCommand, $malformedRequest, ApprovalDecision::APPROVE));
        DB::unprepared('DROP TRIGGER IF EXISTS cbms_malformed_configuration_attempt ON execution_attempts');
        DB::unprepared('DROP FUNCTION IF EXISTS cbms_malformed_configuration_attempt()');
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION cbms_malformed_configuration_attempt() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.owner = 'security' AND NEW.request_key LIKE 'approval:%' THEN
                    UPDATE execution_attempts SET request_key = 'approval:not-a-canonical-id' WHERE id = NEW.id;
                END IF;
                RETURN NEW;
            END;
            $$
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER cbms_malformed_configuration_attempt
            AFTER INSERT ON execution_attempts
            FOR EACH ROW EXECUTE FUNCTION cbms_malformed_configuration_attempt()
            SQL);
        try {
            $gateway->execute($actor, $session, self::SECRET, $proof, $malformedCommand, $malformedRequest);
            self::fail('Malformed nested Configuration Approval identifier was accepted.');
        } catch (InvalidArgumentException $error) {
            self::assertSame('Configuration approval is unavailable.', $error->getMessage());
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS cbms_malformed_configuration_attempt ON execution_attempts');
            DB::unprepared('DROP FUNCTION IF EXISTS cbms_malformed_configuration_attempt()');
        }
        self::assertSame(3, DB::table('session_setting_revisions')->where('scope_id', $owner->id->value)->count());
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    public function test_role_and_template_approval_uses_current_grant_ceiling_independent_review_and_owning_history(): void
    {
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner);
        [$reviewer, $reviewSession] = $this->account($owner);
        [$subject] = $this->account($owner);
        $proof = new SessionAdministrationProof('role-writer-fixture', null);
        $reviewProof = new SessionAdministrationProof('role-reviewer-fixture', null);
        foreach ([[$actor, $proof], [$reviewer, $reviewProof]] as [$principal, $factor]) {
            $this->scopeRow($principal, $owner, 'Self');
            DB::table('credential_identities')->where('user_id', $principal->account->value)->update([
                'password_hash' => password_hash($factor->password, PASSWORD_BCRYPT, ['cost' => 4]), 'established_at' => now(),
            ]);
        }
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
                return false;
            }
        };
        $gateway = new RoleGovernance($this->evaluator, $this->catalogue,
            new AdministrativeLockout($this->evaluator, $readiness, $this), $this->sessionLedger, new ExecutionTransaction(new EventRegistry));
        foreach (FoundationAuthorization::ROLE_OPERATIONS as $operation) {
            $this->grant($actor, $operation);
        }
        $permissions = $this->catalogue->permissionIds(['accounts.create']);
        $execute = fn (RoleCommand $command, string $key) => $gateway->execute($actor, $session, self::SECRET, $proof, $command, hash('sha256', $key));
        $create = new RoleCommand('roles.create', $owner, 'Create dispatch role', name: 'Dispatch', permissions: $permissions);
        $this->deny(fn () => $execute($create, 'create'));
        $this->grant($actor, 'accounts.create', 'manage');
        $this->deny(fn () => $gateway->execute($actor, $session, self::SECRET, $reviewProof, $create, 'invalid-proof'));
        $role = CanonicalIdentifier::fromString($execute($create, 'create'));
        self::assertSame($role->value, $execute($create, 'create'));
        self::assertSame(1, DB::table('authorization_roles')->where('owner_id', $owner->id->value)->count());
        $this->deny(fn () => $execute(new RoleCommand('roles.create', $owner, 'Different intent', name: 'Other'), 'create'));
        $grant = new RoleCommand('assignments.grant', $owner, 'Staff access', $role, 1, subject: $subject->account);
        [$foreign] = $this->account($this->business('organization'));
        $this->deny(fn () => $execute(new RoleCommand('assignments.grant', $owner, 'Incorrect tenant',
            $role, 1, subject: $foreign->account), 'wrong-tenant'));
        self::assertDatabaseMissing('authorization_role_assignments', ['role_id' => $role->value]);
        $assignment = CanonicalIdentifier::fromString($execute($grant, 'assign'));
        self::assertSame($assignment->value, $execute($grant, 'assign'));
        $revision = new RoleCommand('roles.revise', $owner, 'Review dispatch', $role, 1, 'Dispatch II', 'Second version', $permissions);
        $rule = new ApprovalPolicy(CanonicalIdentifier::generate()->value, $owner->id->value, $owner->type,
            $owner->id->value, ApprovalPolicySource::BUSINESS, null, 'roles.revise', ['target' => $role->value],
            [new ApprovalCondition('affected_accounts', ApprovalConditionType::INTEGER, ApprovalConditionOperator::EQUALS, 1)],
            [new ApprovalStage('role-review', 0, 1, [['kind' => 'user', 'reference' => $reviewer->account->value]])],
            1, ApprovalPolicyState::ACTIVE, $actor->account->value);
        (new ApprovalPolicyStore)->create($rule, $actor->account->value, 'Require independent revision review');
        $this->approvalDenied(fn () => $execute($revision, 'direct-revision'));
        $from = CarbonImmutable::now()->subSecond();
        $key = hash('sha256', 'reviewed-role');
        $submit = fn () => $gateway->submit($actor, $session, self::SECRET, $proof, $revision, $key, $from, $from->addMinutes(10));
        $this->deny(fn () => $submit());
        $this->grant($reviewer, 'roles.review_revise');
        $id = $submit()->requestId;
        self::assertNotNull($id);
        $this->approvalDenied(fn () => $gateway->decide($actor, $session, self::SECRET, $proof, $revision, $id, ApprovalDecision::APPROVE));
        $this->approvalDenied(fn () => $gateway->decide($reviewer, $reviewSession, self::SECRET, $reviewProof,
            new RoleCommand('roles.revise', $owner, 'Review dispatch', $role, 1, 'Substituted'), $id, ApprovalDecision::APPROVE));
        self::assertSame(ApprovalRequestState::APPROVED,
            $gateway->decide($reviewer, $reviewSession, self::SECRET, $reviewProof, $revision, $id, ApprovalDecision::APPROVE));
        $this->approvalDenied(fn () => $gateway->execute($reviewer, $reviewSession, self::SECRET, $reviewProof, $revision, $key, $id));
        $reviewed = fn () => $gateway->execute($actor, $session, self::SECRET, $proof, $revision, $key, $id);
        self::assertSame($role->value, $reviewed());
        self::assertSame($role->value, $reviewed());
        self::assertSame(2, DB::table('authorization_role_versions')->where('role_id', $role->value)->count());
        $attempt = DB::table('execution_attempts')->where('owner', 'Approval')->where('operation', 'roles.revise')
            ->where('context_key', $owner->id->value)->where('request_key', $key)->value('id');
        self::assertIsString($attempt);
        $audit = DB::table('mandatory_audit')->where('attempt_id', $attempt)->where('owner', 'Approval')
            ->where('event', 'roles.revise')->where('actor_key', $actor->account->value)->first();
        self::assertNotNull($audit);
        DB::table('mandatory_audit')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'attempt_id' => $attempt, 'owner' => $audit->owner,
            'event' => 'roles.conflicting_audit', 'actor_key' => $audit->actor_key, 'context_key' => $audit->context_key,
            'facts' => $audit->facts, 'occurred_at' => now(),
        ]);
        $this->approvalDenied(fn () => $reviewed());
        $conflictingFacts = json_decode($audit->facts, true, flags: JSON_THROW_ON_ERROR);
        $conflictingFacts['nested_approvals'] = ['roles.create' => CanonicalIdentifier::generate()->value];
        DB::table('mandatory_audit')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'attempt_id' => $attempt, 'owner' => $audit->owner,
            'event' => $audit->event, 'actor_key' => $audit->actor_key, 'context_key' => $audit->context_key,
            'facts' => json_encode((object) $conflictingFacts, JSON_THROW_ON_ERROR), 'occurred_at' => now(),
        ]);
        $this->approvalDenied(fn () => $reviewed());
        $this->accountState($reviewer, 'Active', 'Suspended', 3);
        $this->approvalDenied(fn () => $reviewed());
        $this->accountState($reviewer, 'Suspended', 'Active', 4);
        $revoke = new RoleCommand('assignments.revoke', $owner, 'End duty', $role, 2, subject: $assignment);
        self::assertSame($assignment->value, $execute($revoke, 'revoke'));
        self::assertNotNull(DB::table('authorization_role_assignments')->where('id', $assignment->value)->value('ended_at'));
        $template = CanonicalIdentifier::fromString($execute(new RoleCommand('templates.from_role', $owner,
            'Snapshot dispatch role', $role, 2, 'Dispatch template'), 'derive'));
        self::assertSame($template->value, $execute(new RoleCommand('templates.revise', $owner, 'Revise template',
            $template, 1, 'Updated template', permissions: $permissions), 'revise-template'));
        self::assertSame($template->value, $execute(new RoleCommand('templates.archive', $owner, 'Archive template',
            $template, 2), 'archive-template'));
        foreach ([2 => 'roles.deactivate', 3 => 'roles.reactivate', 4 => 'roles.archive'] as $version => $action) {
            self::assertSame($role->value, $execute(new RoleCommand($action, $owner, 'Lifecycle control', $role, $version), $action));
        }
        $combined = new RoleCommand('roles.create_with_template', $owner, 'Combined creation',
            name: 'Returns', permissions: $permissions, templateName: 'Returns template');
        $created = $execute($combined, 'combined');
        self::assertDatabaseHas('authorization_role_versions', ['role_id' => $created, 'version' => 1, 'name' => 'Returns']);
        $standalone = new RoleCommand('templates.create', $owner, 'Local template', name: 'Local', permissions: $permissions);
        self::assertDatabaseHas('authorization_template_versions', ['template_id' => $execute($standalone, 'standalone'), 'version' => 1]);
        $policy = new ApprovalPolicy(CanonicalIdentifier::generate()->value, $owner->id->value, $owner->type,
            $owner->id->value, ApprovalPolicySource::BUSINESS, null, 'roles.create', [], [],
            [new ApprovalStage('create-review', 0, 1, [['kind' => 'user', 'reference' => $reviewer->account->value]])],
            1, ApprovalPolicyState::ACTIVE, $actor->account->value);
        (new ApprovalPolicyStore)->create($policy, $actor->account->value, 'Require nested action review');
        $this->approvalDenied(fn () => $execute(new RoleCommand('roles.create_with_template', $owner, 'Require all checks',
            name: 'Blocked', templateName: 'Rollback template'), 'rollback'));
        self::assertDatabaseMissing('authorization_template_versions', ['name' => 'Rollback template']);
        self::assertDatabaseMissing('authorization_roles', ['name' => 'Blocked']);

        // Reactivating the reviewer cannot restore the Session revoked by suspension.
        self::assertDatabaseHas('normal_sessions', ['id' => $reviewSession->value, 'state' => 'Revoked']);
        $identity = DB::table('normal_sessions')->where('id', $reviewSession->value)->value('identity_id');
        $reviewSession = CanonicalIdentifier::generate();
        DB::table('normal_sessions')->insert([
            'id' => $reviewSession->value, 'identity_id' => $identity, 'client' => 'web', 'host_key' => 'fixture.example.test',
            'host_generation' => 1, 'secret_verifier' => $this->verifier->digest($reviewSession->value, self::SECRET),
            'state' => 'Active', 'mfa_proved' => false, 'credential_generation' => 1, 'authenticated_at' => now(),
            'last_activity_at' => now(), 'idle_deadline' => now()->addMinutes(30), 'absolute_deadline' => now()->addHours(12),
        ]);
        $templatePolicy = new ApprovalPolicy(CanonicalIdentifier::generate()->value, $owner->id->value, $owner->type,
            $owner->id->value, ApprovalPolicySource::BUSINESS, null, 'templates.create', ['target' => $owner->id->value],
            [new ApprovalCondition('permission_count', ApprovalConditionType::INTEGER, ApprovalConditionOperator::EQUALS, 1)],
            [new ApprovalStage('template-review', 0, 1, [['kind' => 'user', 'reference' => $reviewer->account->value]])],
            1, ApprovalPolicyState::ACTIVE, $actor->account->value);
        (new ApprovalPolicyStore)->create($templatePolicy, $actor->account->value, 'Review creation for the exact template owner');
        $pair = new RoleCommand('roles.create_with_template', $owner, 'Two independent creation reviews',
            name: 'Reviewed role', permissions: $permissions, templateName: 'Reviewed template');
        $pairKey = hash('sha256', 'reviewed-pair');
        $submitNested = fn (RoleCommand $command, string $key, string $operation) => $gateway->submit(
            $actor, $session, self::SECRET, $proof, $command, $key, $from, $from->addMinutes(10), $operation);
        $this->deny(fn () => $submitNested($pair, $pairKey, 'templates.create'));
        $reviewNested = function (RoleCommand $command, string $key, string $operation) use ($submitNested, $gateway, $actor,
            $session, $proof, $reviewer, $reviewSession, $reviewProof): string {
            $id = $submitNested($command, $key, $operation)->requestId;
            self::assertNotNull($id);
            $this->approvalDenied(fn () => $gateway->decide($actor, $session, self::SECRET, $proof, $command,
                $id, ApprovalDecision::APPROVE, $operation));
            self::assertSame(ApprovalRequestState::APPROVED, $gateway->decide($reviewer, $reviewSession, self::SECRET,
                $reviewProof, $command, $id, ApprovalDecision::APPROVE, $operation));

            return $id;
        };
        $this->grant($reviewer, 'templates.review_create');
        $templateReview = $reviewNested($pair, $pairKey, 'templates.create');
        $createPair = fn (string $key, array $reviews) => $gateway->execute($actor, $session, self::SECRET,
            $proof, $pair, $key, nestedRequests: $reviews);
        $this->approvalDenied(fn () => $createPair($pairKey, ['templates.create' => $templateReview]));
        self::assertDatabaseHas('approval_requests', ['id' => $templateReview, 'state' => 'approved']);
        self::assertDatabaseMissing('authorization_template_versions', ['name' => 'Reviewed template']);
        self::assertDatabaseMissing('authorization_roles', ['name' => 'Reviewed role']);
        $this->grant($reviewer, 'roles.review_create');
        $roleReview = $reviewNested($pair, $pairKey, 'roles.create');
        $reviews = ['roles.create' => $roleReview, 'templates.create' => $templateReview];
        $this->approvalDenied(fn () => $createPair($pairKey, ['templates.create' => 'not-a-canonical-id']));
        $this->approvalDenied(fn () => $createPair(hash('sha256', 'wrong-pair'), $reviews));
        $this->approvalDenied(fn () => $createPair($pairKey, ['roles.create' => $templateReview, 'templates.create' => $roleReview]));
        $pairResult = $createPair($pairKey, $reviews);
        self::assertSame($pairResult, $createPair($pairKey, $reviews));
        $this->approvalDenied(fn () => $createPair($pairKey, []));
        foreach ($reviews as $operation => $id) {
            self::assertDatabaseHas('approval_requests', ['id' => $id, 'operation' => $operation, 'state' => 'completed']);
        }
        self::assertSame(1, DB::table('authorization_template_versions')->where('name', 'Reviewed template')->count());
        self::assertSame(1, DB::table('authorization_roles')->where('name', 'Reviewed role')->count());

        $derive = new RoleCommand('templates.from_role', $owner, 'Review the copied selection',
            CanonicalIdentifier::fromString($pairResult), 1, 'Reviewed copy');
        $deriveKey = hash('sha256', 'reviewed-copy');
        $this->approvalDenied(fn () => $execute($derive, 'reviewed-copy'));
        $copyReview = $reviewNested($derive, $deriveKey, 'templates.create');
        self::assertDatabaseHas('approval_requests', ['id' => $copyReview, 'target_reference' => $owner->id->value]);
        $copy = fn () => $gateway->execute($actor, $session, self::SECRET, $proof, $derive, $deriveKey,
            nestedRequests: ['templates.create' => $copyReview]);
        $copyResult = $copy();
        self::assertSame($copyResult, $copy());
        self::assertDatabaseHas('authorization_template_versions', ['template_id' => $copyResult, 'name' => 'Reviewed copy']);
        $this->accountState($reviewer, 'Active', 'Suspended', 5);
        $this->approvalDenied(fn () => $copy());
        $this->approvalDenied(fn () => $createPair($pairKey, $reviews));
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    public function test_role_clearance_binding_requires_independent_expansion_restoration_and_current_sources(): void
    {
        [, $root, $rootSession] = $this->policyRoot();
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner);
        [$reviewer, $reviewSession] = $this->account($owner);
        [$secondary] = $this->account($owner);
        [$subject, $target] = $this->account($owner);
        $proof = new SessionAdministrationProof('role-clearance-actor', null);
        $reviewProof = new SessionAdministrationProof('role-clearance-reviewer', null);
        foreach ([[$actor, $proof], [$reviewer, $reviewProof]] as [$principal, $factor]) {
            $this->scopeRow($principal, $owner, 'Self');
            DB::table('credential_identities')->where('user_id', $principal->account->value)->update([
                'password_hash' => password_hash($factor->password, PASSWORD_BCRYPT, ['cost' => 4]), 'established_at' => now(),
            ]);
        }
        $readiness = new class implements AdministrativePathReadiness
        {
            public bool $console = true;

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
                return $this->console;
            }
        };
        $gateway = new RoleGovernance($this->evaluator, $this->catalogue,
            new AdministrativeLockout($this->evaluator, $readiness, $this), $this->sessionLedger, new ExecutionTransaction(new EventRegistry));
        foreach (FoundationAuthorization::ROLE_OPERATIONS as $operation) {
            $this->grant($actor, $operation);
        }
        $execute = fn (RoleCommand $command, string $key, ?string $id = null, array $nested = []) => $gateway->execute(
            $actor, $session, self::SECRET, $proof, $command, hash('sha256', $key), $id, $nested);
        $role = CanonicalIdentifier::fromString($execute(new RoleCommand('roles.create', $owner,
            'Role with independent Clearance', name: 'Protected records'), 'create-clearance-role'));
        $elements = FoundationDataElements::registry();
        $authority = new AuthenticatedDataProtectionChange($this->evaluator, new ClearanceManagementCeilings($this->evaluator),
            $elements, $root, $rootSession, self::SECRET, $this);
        $governance = new SensitiveClearanceGovernance($elements);
        $grant = CanonicalIdentifier::generate();
        $governance->grant($owner, new SensitiveClearanceGrant($grant->value, 'role', $role->value, $owner->id->value,
            'normal_sessions', 'sessions.view_other', 'state', $target->value, 'Active',
            new \DateTimeImmutable('-1 minute'), new \DateTimeImmutable('+1 day')), $root->account,
            'Independent Role source', $authority);
        $assign = new RoleCommand('assignments.grant', $owner, 'Assign exact Clearance', $role, 1, subject: $subject->account);
        $this->deny(fn () => $execute($assign, 'assign-clearance'));
        self::assertDatabaseMissing('authorization_role_assignments', ['role_id' => $role->value]);
        $boundary = new ClearanceBoundary($owner->id->value, 'normal_sessions', 'Selected',
            ['foundation.normal-sessions.state'], ['sessions.view_other'], [$target->value],
            new \DateTimeImmutable('-2 minutes'), new \DateTimeImmutable('+2 days'));
        $ceilings = new ClearanceManagementCeilings($this->evaluator);
        $expandSource = $this->grant($actor, 'clearances.expand');
        $this->deny(fn () => $execute($assign, 'assign-clearance'));
        $expandCeiling = $ceilings->provision($root, $rootSession, self::SECRET, $owner,
            CanonicalIdentifier::fromString($expandSource), $boundary, 'Exact expansion ceiling', $this);
        $readiness->console = false;
        $this->deny(fn () => $execute($assign, 'assign-clearance'));
        self::assertDatabaseMissing('authorization_role_assignments', ['role_id' => $role->value]);
        self::assertSame(0, DB::table('sensitive_clearance_role_reviews')->where('grant_id', $grant->value)->count());
        $readiness->console = true;
        $assignment = $execute($assign, 'assign-clearance');
        self::assertSame($assignment, $execute($assign, 'assign-clearance'));
        self::assertSame(1, DB::table('sensitive_clearance_role_reviews')->where('grant_id', $grant->value)->count());
        $audit = DB::table('mandatory_audit')->where('event', 'assignments.grant')->where('actor_key', $actor->account->value)
            ->value('facts->clearance_authority->clearances.expand->ceiling_id');
        self::assertSame($expandCeiling->value, $audit);
        $connection = DB::connection()->getConfig();
        $connection['name'] = 'role-clearance-effect-contention';
        $second = DB::build($connection);
        try {
            self::assertNotSame(DB::scalar('SELECT pg_backend_pid()'), $second->scalar('SELECT pg_backend_pid()'));
            self::assertFalse($second->scalar('SELECT pg_try_advisory_xact_lock(hashtextextended(?, 0))',
                ['approval-effect:'.$assign->effects()[0]]));
            self::assertTrue($second->scalar('SELECT pg_try_advisory_xact_lock(hashtextextended(?, 0))',
                ['approval-effect:'.hash('sha256', 'unrelated-role-effect')]));
        } finally {
            $second->disconnect();
        }
        $execute(new RoleCommand('assignments.revoke', $owner, 'End membership', $role, 1,
            subject: CanonicalIdentifier::fromString($assignment)), 'revoke-clearance-assignment');
        $this->deny(fn () => $execute($assign, 'reassign-clearance'));
        self::assertSame(1, DB::table('authorization_role_assignments')->where('role_id', $role->value)->count());
        $restoreSource = $this->grant($actor, 'clearances.restore');
        $this->deny(fn () => $execute($assign, 'reassign-clearance'));
        $restoreCeiling = $ceilings->provision($root, $rootSession, self::SECRET, $owner,
            CanonicalIdentifier::fromString($restoreSource), $boundary, 'Exact restoration ceiling', $this);
        $from = CarbonImmutable::now()->subSecond();
        $reassignmentPolicies = [];
        foreach (['clearances.expand', 'clearances.restore'] as $operation) {
            $rule = new ApprovalPolicy(CanonicalIdentifier::generate()->value, $owner->id->value, $owner->type,
                $owner->id->value, ApprovalPolicySource::BUSINESS, null, $operation, ['target' => $role->value], [],
                [new ApprovalStage('reassignment-'.$operation, 0, 1, [['kind' => 'user', 'reference' => $reviewer->account->value]])],
                1, ApprovalPolicyState::ACTIVE, $actor->account->value);
            (new ApprovalPolicyStore)->create($rule, $actor->account->value, 'Review each reassignment capability');
            $reassignmentPolicies[] = $rule;
        }
        $this->deny(fn () => $gateway->submit($actor, $session, self::SECRET, $proof, $assign,
            hash('sha256', 'reassign-clearance'), $from, $from->addMinutes(10), 'clearances.expand'));
        $expandReviewSource = $this->grant($reviewer, 'clearances.review_expand');
        $this->grant($reviewer, 'clearances.review_restore');
        $reassignmentRequests = [];
        foreach (['clearances.expand', 'clearances.restore'] as $operation) {
            $request = $gateway->submit($actor, $session, self::SECRET, $proof, $assign,
                hash('sha256', 'reassign-clearance'), $from, $from->addMinutes(10), $operation)->requestId;
            self::assertNotNull($request);
            self::assertSame(ApprovalRequestState::APPROVED, $gateway->decide($reviewer, $reviewSession, self::SECRET,
                $reviewProof, $assign, $request, ApprovalDecision::APPROVE, $operation));
            $reassignmentRequests[$operation] = $request;
        }
        $this->approvalDenied(fn () => $execute($assign, 'reassign-clearance', nested: ['clearances.expand' => $reassignmentRequests['clearances.expand']]));
        self::assertSame(1, DB::table('sensitive_clearance_role_reviews')->where('grant_id', $grant->value)->count());
        $reassignment = $execute($assign, 'reassign-clearance', nested: $reassignmentRequests);
        self::assertNotSame($assignment, $reassignment);
        self::assertSame($reassignment, $execute($assign, 'reassign-clearance', nested: $reassignmentRequests));
        self::assertSame(2, DB::table('sensitive_clearance_role_reviews')->where('grant_id', $grant->value)->count());
        foreach ($reassignmentPolicies as $rule) {
            (new ApprovalPolicyStore)->transition($rule->id, ApprovalPolicyState::INACTIVE, $actor->account->value, 'Preserve reassignment reviews');
        }
        $from = CarbonImmutable::now()->subSecond();
        $secondCommand = new RoleCommand('assignments.grant', $owner, 'Second affected beneficiary',
            $role, 1, subject: $secondary->account);
        $expandPolicy = new ApprovalPolicy(CanonicalIdentifier::generate()->value, $owner->id->value, $owner->type,
            $owner->id->value, ApprovalPolicySource::BUSINESS, null, 'clearances.expand', ['target' => $role->value], [],
            [new ApprovalStage('expansion-review', 0, 1, [['kind' => 'user', 'reference' => $reviewer->account->value]])],
            1, ApprovalPolicyState::ACTIVE, $actor->account->value);
        $membershipPolicy = new ApprovalPolicy(CanonicalIdentifier::generate()->value, $owner->id->value, $owner->type,
            $owner->id->value, ApprovalPolicySource::BUSINESS, null, 'assignments.grant', ['target' => $role->value], [],
            [new ApprovalStage('membership-review', 0, 1, [['kind' => 'user', 'reference' => $reviewer->account->value]])],
            1, ApprovalPolicyState::ACTIVE, $actor->account->value);
        foreach ([$expandPolicy, $membershipPolicy] as $rule) {
            (new ApprovalPolicyStore)->create($rule, $actor->account->value, 'Separate operation review');
        }
        $this->grant($reviewer, 'assignments.review_grant');
        $rootRequest = $gateway->submit($actor, $session, self::SECRET, $proof, $secondCommand,
            hash('sha256', 'second-clearance-beneficiary'), $from, $from->addMinutes(10))->requestId;
        self::assertNotNull($rootRequest);
        self::assertSame(ApprovalRequestState::APPROVED, $gateway->decide($reviewer, $reviewSession, self::SECRET,
            $reviewProof, $secondCommand, $rootRequest, ApprovalDecision::APPROVE));
        $nestedExpand = $gateway->submit($actor, $session, self::SECRET, $proof, $secondCommand,
            hash('sha256', 'second-clearance-beneficiary'), $from, $from->addMinutes(10), 'clearances.expand')->requestId;
        self::assertNotNull($nestedExpand);
        $this->approvalDenied(fn () => $execute($secondCommand, 'second-clearance-beneficiary', $rootRequest));
        $this->approvalDenied(fn () => $execute($secondCommand, 'second-clearance-beneficiary', $rootRequest,
            ['clearances.expand' => $nestedExpand]));
        self::assertDatabaseMissing('authorization_role_assignments', ['role_id' => $role->value, 'account_id' => $secondary->account->value]);
        self::assertSame(ApprovalRequestState::APPROVED, $gateway->decide($reviewer, $reviewSession, self::SECRET,
            $reviewProof, $secondCommand, $nestedExpand, ApprovalDecision::APPROVE, 'clearances.expand'));
        $readiness->console = false;
        $this->deny(fn () => $execute($secondCommand, 'second-clearance-beneficiary', $rootRequest,
            ['clearances.expand' => $nestedExpand]));
        self::assertDatabaseHas('approval_requests', ['id' => $nestedExpand, 'state' => 'approved']);
        self::assertDatabaseMissing('authorization_role_assignments', ['role_id' => $role->value, 'account_id' => $secondary->account->value]);
        $readiness->console = true;
        $secondaryAssignment = $execute($secondCommand, 'second-clearance-beneficiary', $rootRequest, ['clearances.expand' => $nestedExpand]);
        self::assertSame($secondaryAssignment, $execute($secondCommand, 'second-clearance-beneficiary', $rootRequest,
            ['clearances.expand' => $nestedExpand]));
        self::assertDatabaseHas('approval_requests', ['id' => $nestedExpand, 'state' => 'completed']);
        self::assertDatabaseHas('approval_requests', ['id' => $rootRequest, 'state' => 'completed']);
        $this->approvalDenied(fn () => $execute($secondCommand, 'second-clearance-beneficiary', $rootRequest));
        DB::table('authorization_direct_grants')->where('id', $expandReviewSource)->update(['ended_at' => now()]);
        $this->approvalDenied(fn () => $execute($secondCommand, 'second-clearance-beneficiary', $rootRequest,
            ['clearances.expand' => $nestedExpand]));
        foreach ([$expandPolicy, $membershipPolicy] as $rule) {
            (new ApprovalPolicyStore)->transition($rule->id, ApprovalPolicyState::INACTIVE, $actor->account->value, 'Preserve separate review history');
        }
        $execute(new RoleCommand('roles.deactivate', $owner, 'Pause Role', $role, 1), 'pause-clearance-role');
        $restore = new RoleCommand('roles.reactivate', $owner, 'Review Role restoration', $role, 2);
        $policy = new ApprovalPolicy(CanonicalIdentifier::generate()->value, $owner->id->value, $owner->type,
            $owner->id->value, ApprovalPolicySource::BUSINESS, null, 'clearances.restore', ['target' => $role->value], [],
            [new ApprovalStage('separate-clearance-review', 0, 1, [['kind' => 'user', 'reference' => $reviewer->account->value]])],
            1, ApprovalPolicyState::ACTIVE, $actor->account->value);
        (new ApprovalPolicyStore)->create($policy, $actor->account->value, 'Independent nested review required');
        $this->approvalDenied(fn () => $execute($restore, 'restore-clearance-role'));
        self::assertDatabaseHas('authorization_roles', ['id' => $role->value, 'state' => 'Inactive', 'version' => 2]);
        self::assertSame(3, DB::table('sensitive_clearance_role_reviews')->where('grant_id', $grant->value)->count());
        $nestedRestore = $gateway->submit($actor, $session, self::SECRET, $proof, $restore,
            hash('sha256', 'restore-clearance-role'), $from, $from->addMinutes(10), 'clearances.restore')->requestId;
        self::assertNotNull($nestedRestore);
        $this->approvalDenied(fn () => $gateway->decide($actor, $session, self::SECRET, $proof, $restore,
            $nestedRestore, ApprovalDecision::APPROVE, 'clearances.restore'));
        self::assertSame(ApprovalRequestState::APPROVED, $gateway->decide($reviewer, $reviewSession, self::SECRET,
            $reviewProof, $restore, $nestedRestore, ApprovalDecision::APPROVE, 'clearances.restore'));
        $this->approvalDenied(fn () => $execute($restore, 'substituted-owning-key', nested: ['clearances.restore' => $nestedRestore]));
        self::assertSame($role->value, $execute($restore, 'restore-clearance-role', nested: ['clearances.restore' => $nestedRestore]));
        $nestedReviews = DB::table('sensitive_clearance_role_reviews')->where('grant_id', $grant->value)->count();
        self::assertSame($role->value, $execute($restore, 'restore-clearance-role', nested: ['clearances.restore' => $nestedRestore]));
        self::assertSame($nestedReviews, DB::table('sensitive_clearance_role_reviews')->where('grant_id', $grant->value)->count());
        $execute(new RoleCommand('roles.deactivate', $owner, 'Review another restoration', $role, 3), 'pause-role-again');
        $restore = new RoleCommand('roles.reactivate', $owner, 'Review current Role restoration', $role, 4);
        (new ApprovalPolicyStore)->transition($policy->id, ApprovalPolicyState::INACTIVE, $actor->account->value, 'No configured nested review');
        $this->grant($reviewer, 'roles.review_reactivate');
        $rolePolicy = new ApprovalPolicy(CanonicalIdentifier::generate()->value, $owner->id->value, $owner->type,
            $owner->id->value, ApprovalPolicySource::BUSINESS, null, 'roles.reactivate', ['target' => $role->value], [],
            [new ApprovalStage('role-restoration-review', 0, 1, [['kind' => 'user', 'reference' => $reviewer->account->value]])],
            1, ApprovalPolicyState::ACTIVE, $actor->account->value);
        (new ApprovalPolicyStore)->create($rolePolicy, $actor->account->value, 'Review exact Role sources');
        $from = CarbonImmutable::now()->subSecond();
        $submit = fn (string $key) => $gateway->submit($actor, $session, self::SECRET, $proof, $restore,
            hash('sha256', $key), $from, $from->addMinutes(10))->requestId;
        $id = $submit('current-role-sources');
        self::assertNotNull($id);
        self::assertSame(ApprovalRequestState::APPROVED, $gateway->decide($reviewer, $reviewSession, self::SECRET,
            $reviewProof, $restore, $id, ApprovalDecision::APPROVE));
        self::assertSame($role->value, $execute($restore, 'current-role-sources', $id));
        $reviews = DB::table('sensitive_clearance_role_reviews')->where('grant_id', $grant->value)->count();
        self::assertSame($role->value, $execute($restore, 'current-role-sources', $id));
        self::assertSame($reviews, DB::table('sensitive_clearance_role_reviews')->where('grant_id', $grant->value)->count());
        self::assertDatabaseHas('sensitive_clearance_role_reviews', ['grant_id' => $grant->value, 'assignment_id' => $reassignment,
            'role_version' => 5, 'grant_version' => 1]);
        self::assertDatabaseHas('sensitive_clearance_role_reviews', ['grant_id' => $grant->value, 'assignment_id' => $secondaryAssignment,
            'role_version' => 5, 'grant_version' => 1]);
        $ceilings->withdraw($root, $rootSession, self::SECRET, $owner, $restoreCeiling, 'Withdraw restoration authority', $this);
        $this->deny(fn () => $execute($restore, 'current-role-sources', $id));
        self::assertSame($reviews, DB::table('sensitive_clearance_role_reviews')->where('grant_id', $grant->value)->count());
        [$additional] = $this->account($owner);
        $nextAssignment = new RoleCommand('assignments.grant', $owner, 'Review current grant version',
            $role, 5, subject: $additional->account);
        $assignmentPolicy = new ApprovalPolicy(CanonicalIdentifier::generate()->value, $owner->id->value, $owner->type,
            $owner->id->value, ApprovalPolicySource::BUSINESS, null, 'assignments.grant', ['target' => $role->value], [],
            [new ApprovalStage('fresh-source-review', 0, 1, [['kind' => 'user', 'reference' => $reviewer->account->value]])],
            1, ApprovalPolicyState::ACTIVE, $actor->account->value);
        (new ApprovalPolicyStore)->create($assignmentPolicy, $actor->account->value, 'Review assignment sources');
        $stale = $gateway->submit($actor, $session, self::SECRET, $proof, $nextAssignment,
            hash('sha256', 'stale-role-sources'), $from, $from->addMinutes(10))->requestId;
        self::assertNotNull($stale);
        self::assertSame(ApprovalRequestState::APPROVED, $gateway->decide($reviewer, $reviewSession, self::SECRET,
            $reviewProof, $nextAssignment, $stale, ApprovalDecision::APPROVE));
        $governance->modify($owner, $grant, 1, ['ends_at' => new \DateTimeImmutable('+12 hours')], $root->account,
            'Current source changed after review', $authority);
        $reviews = DB::table('sensitive_clearance_role_reviews')->where('grant_id', $grant->value)->count();
        $this->approvalDenied(fn () => $execute($nextAssignment, 'stale-role-sources', $stale));
        self::assertDatabaseMissing('authorization_role_assignments', ['role_id' => $role->value, 'account_id' => $additional->account->value]);
        self::assertSame($reviews, DB::table('sensitive_clearance_role_reviews')->where('grant_id', $grant->value)->count());
        $this->deny(fn () => $execute(new RoleCommand('assignments.grant', $owner, 'No self amplification',
            $role, 5, subject: $actor->account), 'self-clearance-assignment'));
        $overlapping = new ProtectionCommand('clearances.modify', $owner, $grant, 2, 'Overlapping Role source',
            changes: ['ends_at' => new \DateTimeImmutable('+6 hours')]);
        self::assertCount(1, array_intersect($nextAssignment->effects(), $overlapping->effects()));
        (new AttemptReconciler)->fence('Approval', 'clearances.modify', $owner->id->value,
            hash('sha256', 'uncertain-role-source'), hash('sha256', 'role-source-fingerprint'),
            hash('sha256', 'role-source-binding'), $overlapping->effects());
        $this->approvalDenied(fn () => $gateway->submit($actor, $session, self::SECRET, $proof, $nextAssignment,
            hash('sha256', 'blocked-by-uncertain-source'), $from, $from->addMinutes(10)));
        self::assertDatabaseMissing('authorization_role_assignments', ['role_id' => $role->value, 'account_id' => $additional->account->value]);
        self::assertNotSame($role->value, $execute(new RoleCommand('roles.create', $owner, 'Unrelated effect remains available',
            name: 'Unrelated Role'), 'unrelated-role-effect'));
        $ceilings->withdraw($root, $rootSession, self::SECRET, $owner, $expandCeiling, 'Withdraw expansion authority', $this);
        $this->deny(fn () => $execute($nextAssignment, 'withdrawn-expansion'));
        self::assertDatabaseMissing('authorization_role_assignments', ['role_id' => $role->value, 'account_id' => $additional->account->value]);
        self::assertSame($reviews, DB::table('sensitive_clearance_role_reviews')->where('grant_id', $grant->value)->count());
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

    public function test_non_session_security_writer_rolls_back_incompatible_policy_and_preserves_identifier_access(): void
    {
        [$main, $root, $rootSession] = $this->policyRoot();
        $writer = $this->securityWriter();
        $writer->execute($root, $rootSession, self::SECRET, $main, $this->initialSecurityPolicy(), 'initialize-security', $this->unusedConfigurationProof());

        $this->deny(fn () => $writer->execute($root, $rootSession, self::SECRET, $main,
            new SecurityPolicyChange(SecurityPolicyOperation::Configure, [
                'password.minimum' => 7, 'login.email_enabled' => false,
                'login.mobile_enabled' => false, 'login.username_enabled' => false,
            ], ['password.minimum' => 1, 'login.email_enabled' => 1, 'login.mobile_enabled' => 1, 'login.username_enabled' => 1]),
            'security-incompatible', $this->unusedConfigurationProof()));
        self::assertSame(1, DB::table('security_setting_revisions')->where('setting_key', 'password.minimum')->count());
        self::assertSame(1, DB::table('security_setting_revisions')->where('setting_key', 'login.email_enabled')->count());
        self::assertSame(8, app(SecuritySettings::class)->readPolicy($main->id)['password.minimum']);
        self::assertTrue(app(SecuritySettings::class)->readPolicy($main->id)['login.email_enabled']);
    }

    public function test_session_policy_removes_and_revokes_only_exact_local_overrides(): void
    {
        [$main, $root, $rootSession] = $this->policyRoot();
        $provider = $this->business('provider');
        $other = $this->business('provider');
        [$actor, $session] = $this->account($provider);
        $this->scopeRow($actor, $provider, 'Self');
        $this->grant($actor, 'session_policy.configure');
        $this->grant($actor, 'session_policy.remove_override');
        $writer = $this->policyWriter();
        $writer->execute($root, $rootSession, self::SECRET, $main, $this->initialSessionPolicy(), 'initialize', $this->unusedConfigurationProof());
        $web = 'session.web_limit';
        $this->writeSessionPolicy($writer, $root, $rootSession, $provider, SessionPolicyOperation::SetOverrideEligibility, [$web => true], [$web => 0]);
        $this->deny(fn () => $this->writeSessionPolicy($writer, $actor, $session, $provider, SessionPolicyOperation::Configure, [$web => 4], [$web => 1]));
        $this->writeSessionPolicy($writer, $actor, $session, $provider, SessionPolicyOperation::Configure, [$web => 2], [$web => 1]);
        $store = app(SessionSettings::class);
        self::assertSame(2, $store->readPolicy($provider->id)[$web]);
        self::assertSame(3, $store->readPolicy($other->id)[$web]);

        $this->writeSessionPolicy($writer, $root, $rootSession, $provider, SessionPolicyOperation::SetOverrideEligibility, [$web => false], [$web => 2]);
        self::assertSame(3, $store->readPolicy($provider->id)[$web]);
        $this->writeSessionPolicy($writer, $actor, $session, $provider, SessionPolicyOperation::RemoveOverride, [$web => null], [$web => 3]);
        $this->writeSessionPolicy($writer, $root, $rootSession, $provider, SessionPolicyOperation::SetOverrideEligibility, [$web => true], [$web => 4]);
        self::assertSame(3, $store->readPolicy($provider->id)[$web]);
        self::assertSame([null, 2, 2, null, null], DB::table('session_setting_revisions')->where('scope_id', $provider->id->value)
            ->where('setting_key', $web)->orderBy('revision')->pluck('local_value')->all());
    }

    public function test_session_policy_rejects_unavailable_safeguards_and_replayed_proof(): void
    {
        $initialSecurityAudits = DB::table('mandatory_audit')->where('owner', 'security')->count();
        [$main, $root, $session] = $this->policyRoot();
        $writer = $this->policyWriter();
        $writer->execute($root, $session, self::SECRET, $main, $this->initialSessionPolicy(), 'initialize', $this->unusedConfigurationProof());
        $web = 'session.web_limit';
        $proof = CanonicalIdentifier::generate();
        $writes = $this->policyWriter($proof);
        $this->deny(fn () => $this->writeSessionPolicy($this->policyWriter(qualified: false), $root, $session, $main,
            SessionPolicyOperation::Configure, [$web => 2], [$web => 1]));
        $this->writeSessionPolicy($writes, $root, $session, $main, SessionPolicyOperation::Configure, [$web => 2], [$web => 1]);
        $this->deny(fn () => $this->writeSessionPolicy($writes, $root, $session, $main, SessionPolicyOperation::Configure, [$web => 1], [$web => 2]));
        self::assertSame(2, app(SessionSettings::class)->readPolicy($main->id)[$web]);
        self::assertSame($initialSecurityAudits + 2, DB::table('mandatory_audit')->where('owner', 'security')->count());
        self::assertTrue(app()->bound(SessionPolicySafeguards::class));
        self::assertTrue(app()->bound(SecurityPolicySafeguards::class));
        app()->instance(SessionBindingProvider::class, $this);
        app()->instance(CentralAuthorization::class, $this->evaluator);
        app()->instance(SessionLedger::class, $this->sessionLedger);
        self::assertInstanceOf(DatabaseSessionAdministrationSafeguards::class, app(SessionAdministrationSafeguards::class));
        self::assertInstanceOf(DatabaseConfigurationSafeguards::class, app(SessionPolicySafeguards::class));
        self::assertInstanceOf(DatabaseConfigurationSafeguards::class, app(SecurityPolicySafeguards::class));
    }

    /** Invoke the gateway while preserving the existing fixture transaction. */
    private function invokeGateway(Closure $callback): mixed
    {
        return $callback();
    }

    /** @return array{RoleOwner, TrustedContext, CanonicalIdentifier} */
    private function policyRoot(): array
    {
        $main = $this->portal();
        [$root, $session] = $this->account($main, mfa: true);
        $this->installRoot($main, $root);

        return [$main, $root, $session];
    }

    private function initialSessionPolicy(): SessionPolicyChange
    {
        return new SessionPolicyChange(SessionPolicyOperation::Synchronize, [
            'session.web_limit' => 3, 'session.desktop_limit' => 2, 'session.mobile_limit' => 1, 'session.overall_limit' => 6,
            'session.idle_minutes' => 30, 'session.absolute_minutes' => 720, 'session.access_token_minutes' => 15,
        ], []);
    }

    private function initialSecurityPolicy(): SecurityPolicyChange
    {
        $values = [];
        foreach (app(TypedConfiguration::class)->definitions() as $definition) {
            if ($definition->owner === 'security' && ! str_starts_with($definition->key, 'session.')) {
                $values[$definition->key] = $definition->default;
            }
        }

        return new SecurityPolicyChange(SecurityPolicyOperation::Synchronize, $values, []);
    }

    /**
     * @param  array<string, int|bool|null>  $values
     * @param  array<string, int>  $revisions
     */
    private function writeSessionPolicy(SessionPolicyWriter $writer, TrustedContext $actor, CanonicalIdentifier $session, RoleOwner $target,
        SessionPolicyOperation $operation, array $values, array $revisions): string
    {
        return $writer->execute($actor, $session, self::SECRET, $target, new SessionPolicyChange($operation, $values, $revisions),
            CanonicalIdentifier::generate()->value, $this->unusedConfigurationProof());
    }

    private function unusedConfigurationProof(): SessionAdministrationProof
    {
        return new SessionAdministrationProof('unused-test-password', null);
    }

    /** Test doubles exercise the owning transaction boundary without providing live proof or approval. */
    private function policyWriter(?CanonicalIdentifier $proof = null, bool $console = true, bool $qualified = true, bool $uncertain = false): SessionPolicyWriter
    {
        $safeguards = new class($proof, $qualified, self::SECRET, $uncertain) implements SessionPolicySafeguards
        {
            public function __construct(private ?CanonicalIdentifier $proof, private bool $qualified, private string $expectedSecret, private bool $uncertain) {}

            public function assertFreshProof(TrustedContext $actor, CanonicalIdentifier $session, string $secret,
                SessionAdministrationProof $freshProof): void
            {
                if (! hash_equals($this->expectedSecret, $secret)) {
                    throw new InvalidArgumentException('Fixture session binding unavailable.');
                }
            }

            public function verifyAndConsume(TrustedContext $actor, CanonicalIdentifier $session, string $secret,
                SessionPolicyChange $change, SessionAdministrationProof $freshProof, RoleOwner $target, string $fingerprint, EffectiveGrant $grant,
                CanonicalIdentifier $attempt): array
            {
                if (! hash_equals($this->expectedSecret, $secret)) {
                    throw new InvalidArgumentException('Fixture session binding unavailable.');
                }
                if ($this->uncertain) {
                    throw new UncertainExecution;
                }
                if (! $this->qualified) {
                    throw new InvalidArgumentException('Fixture safeguard unavailable.');
                }
                $reference = $this->proof ?? CanonicalIdentifier::generate();
                DB::table('cache')->updateOrInsert(['key' => $reference->value], ['value' => $attempt->value, 'expiration' => 1]);

                return ['proof' => $reference, 'approval' => null];
            }
        };
        $readiness = new class($console) implements AdministrativePathReadiness
        {
            public function __construct(private bool $console) {}

            public function mandatoryMfa(CanonicalIdentifier $account): bool
            {
                return true;
            }

            public function ordinaryRecoveryAvailable(CanonicalIdentifier $actor, CanonicalIdentifier $subject): bool
            {
                return false;
            }

            public function protectedConsoleAvailable(CanonicalIdentifier $owner): bool
            {
                return $this->console;
            }
        };

        return new SessionPolicyWriter(app(SessionSettings::class), $this->evaluator, new ExecutionTransaction(new EventRegistry),
            new InitializationSynchronization, $safeguards, new AdministrativeLockout($this->evaluator, $readiness, $this));
    }

    private function securityWriter(?CanonicalIdentifier $proof = null, bool $console = true, bool $qualified = true, bool $uncertain = false): SecurityPolicyWriter
    {
        $safeguards = new class($proof, $qualified, self::SECRET, $uncertain) implements SecurityPolicySafeguards
        {
            public function __construct(private ?CanonicalIdentifier $proof, private bool $qualified, private string $expectedSecret, private bool $uncertain) {}

            public function assertFreshProof(TrustedContext $actor, CanonicalIdentifier $session, string $secret,
                SessionAdministrationProof $freshProof): void
            {
                if (! hash_equals($this->expectedSecret, $secret)) {
                    throw new InvalidArgumentException('Fixture session binding unavailable.');
                }
            }

            public function verifyAndConsume(TrustedContext $actor, CanonicalIdentifier $session, string $secret,
                SecurityPolicyChange $change, SessionAdministrationProof $freshProof, RoleOwner $target, string $fingerprint, EffectiveGrant $grant,
                CanonicalIdentifier $attempt): array
            {
                if (! hash_equals($this->expectedSecret, $secret)) {
                    throw new InvalidArgumentException('Fixture session binding unavailable.');
                }
                if ($this->uncertain) {
                    throw new UncertainExecution;
                }
                if (! $this->qualified) {
                    throw new InvalidArgumentException('Fixture safeguard unavailable.');
                }

                return ['proof' => $this->proof ?? CanonicalIdentifier::generate(), 'approval' => null];
            }
        };
        $readiness = new class($console) implements AdministrativePathReadiness
        {
            public function __construct(private bool $console) {}

            public function mandatoryMfa(CanonicalIdentifier $account): bool
            {
                return true;
            }

            public function ordinaryRecoveryAvailable(CanonicalIdentifier $actor, CanonicalIdentifier $subject): bool
            {
                return false;
            }

            public function protectedConsoleAvailable(CanonicalIdentifier $owner): bool
            {
                return $this->console;
            }
        };

        return new SecurityPolicyWriter(app(SecuritySettings::class), $this->evaluator,
            new ExecutionTransaction(new EventRegistry), new InitializationSynchronization, $safeguards,
            new AdministrativeLockout($this->evaluator, $readiness, $this));
    }

    public function test_overlapping_denies_exact_parent_aggregate_and_restoration(): void
    {
        $this->freezeTime();
        $now = CarbonImmutable::now();
        $org = $this->business('organization');
        $unit = $this->business('shop', $org);
        [$subject, $session] = $this->account($org);
        [$governor] = $this->account($org);
        $this->scopeRow($subject, $org, 'Self');
        $this->grant($subject, 'accounts.create');
        $permission = $this->permission('accounts.create');
        $rules = new AuthorityRestrictions;
        $create = fn (string $selector, array $targets, ?CanonicalIdentifier $parent = null, ?CarbonImmutable $end = null) => $rules->create($this, $governor->account, $subject->account, $org, $org, $org, $permission,
            $selector, $targets, $now, $end, 'Synthetic rule', 'fixture-independent', $parent);
        $check = fn () => $this->evaluator->business($subject, $session, self::SECRET, 'accounts.create', $org->id);
        $parent = $create('Selected', [$org->id, $unit->id]);
        $overlap = $create('Self', [$org->id]);
        $this->deny($check);
        $carve = $create('Self', [$org->id], $parent);
        $this->deny($check);
        $this->deny(fn () => $create('Selected', [$unit->id], $parent));
        $this->deny(fn () => $rules->change($this, $overlap, 1, 'revoke', 'Self removal', $subject->account));
        $rules->change($this, $overlap, 1, 'revoke', 'Scoped removal', $governor->account);
        self::assertNull($check());
        $this->deny(fn () => $rules->change($this, $overlap, 1, 'revoke', 'Stale removal', $governor->account));

        $this->accountState($subject, 'Active', 'Locked', 3);
        $this->accountState($subject, 'Locked', 'Active', 4);
        $this->deny($check);
        $rules->change($this, $carve, 1, 'review', 'Verified restored subject', $governor->account, reviewTarget: $carve);
        self::assertNull($check());
        $rules->change($this, $carve, 2, 'suspend', 'Temporarily stop carve-out', $governor->account);
        $this->deny($check);
        $rules->change($this, $carve, 3, 'resume', 'Restore valid carve-out', $governor->account);
        self::assertNull($check());
        $this->deny(fn () => $rules->change($this, $parent, 1, 'modify', 'Would fully waive Parent', $governor->account, members: [$org->id]));
        $rules->change($this, $parent, 1, 'revoke', 'End Parent', $governor->account);
        self::assertSame('Terminated', DB::table('authorization_restrictions')->where('id', $carve->value)->value('state'));
        self::assertNull($check());
        $history = $rules->history($this, $governor->account, $carve);
        self::assertCount(5, $history);
        self::assertSame(['version', 'action', 'effective_at'], array_keys(get_object_vars($history[0])));
    }

    public function test_direct_deny_isolated_to_selected_child_preserves_other_grant_sources(): void
    {
        $this->freezeTime();
        $now = CarbonImmutable::now();
        $organization = $this->business('organization');
        $shops = [
            $this->business('shop', $organization),
            $this->business('shop', $organization),
            $this->business('shop', $organization),
        ];
        [$subject, $session] = $this->account($organization);
        [$governor] = $this->account($organization);
        $this->scopeRow($subject, $organization, 'Self');
        foreach ($shops as $shop) {
            $this->associate($subject, $shop);
            $this->scopeRow($subject, $shop, 'Selected');
        }

        $key = 'accounts.create';
        $permission = $this->permission($key);
        $directGrant = $this->grant($subject, $key);
        $roles = new EntityRoles($this->catalogue, new RoleTemplates($this->catalogue, $this), $this);
        $role = $roles->create($organization, 'Protected fixture role', '', [$permission->value]);
        $assignment = $roles->assign($organization, $role, 1, $subject->account);
        $rules = new AuthorityRestrictions;
        $deny = $rules->create($this, $governor->account, $subject->account, $organization, $organization, $organization,
            $permission, 'Selected', [$shops[0]->id], $now, null, 'Exact child Direct Deny', 'protected-baseline-fixture');

        foreach ($shops as $index => $shop) {
            $check = fn () => $this->evaluator->business($subject, $session, self::SECRET, $key, $shop->id);
            if ($index === 0) {
                $this->deny($check);
            } else {
                self::assertNull($check(), 'An exact child Direct Deny must not suppress another child.');
            }
        }

        $this->assertDatabaseHas('authorization_direct_grants', ['id' => $directGrant, 'account_id' => $subject->account->value]);
        $this->assertDatabaseHas('authorization_roles', ['id' => $role->value, 'state' => 'Active']);
        $this->assertDatabaseHas('authorization_role_assignments', ['id' => $assignment->value, 'account_id' => $subject->account->value]);
        $this->assertDatabaseHas('authorization_restrictions', ['id' => $deny->value, 'state' => 'Active']);
    }

    public function test_selected_child_deny_preserves_direct_only_and_role_only_grants_elsewhere(): void
    {
        $this->freezeTime();
        $now = CarbonImmutable::now();

        foreach (['direct', 'role'] as $sourceKind) {
            $organization = $this->business('organization');
            $shops = [
                $this->business('shop', $organization),
                $this->business('shop', $organization),
                $this->business('shop', $organization),
            ];
            [$subject, $session] = $this->account($organization);
            [$governor] = $this->account($organization);
            $this->scopeRow($subject, $organization, 'Self');
            foreach ($shops as $shop) {
                $this->associate($subject, $shop);
                $this->scopeRow($subject, $shop, 'Selected');
            }

            $key = 'accounts.create';
            $permission = $this->permission($key);
            if ($sourceKind === 'direct') {
                $source = $this->grant($subject, $key);
            } else {
                $roles = new EntityRoles($this->catalogue, new RoleTemplates($this->catalogue, $this), $this);
                $role = $roles->create($organization, 'Role-only protected fixture', '', [$permission->value]);
                $source = $roles->assign($organization, $role, 1, $subject->account)->value;
            }

            (new AuthorityRestrictions)->create($this, $governor->account, $subject->account, $organization,
                $organization, $organization, $permission, 'Selected', [$shops[0]->id], $now, null,
                'Exact child Direct Deny', 'protected-baseline-fixture');

            $this->deny(fn () => $this->evaluator->businessGrant($subject, $session, self::SECRET, $key, $shops[0]->id));
            foreach ([$shops[1], $shops[2]] as $shop) {
                self::assertSame($source,
                    $this->evaluator->businessGrant($subject, $session, self::SECRET, $key, $shop->id)->id,
                    'A Direct Deny in one child must preserve the exact '.$sourceKind.' source in other children.');
            }
        }
    }

    public function test_expired_direct_deny_stops_blocking_only_after_its_end_time(): void
    {
        $this->freezeTime();
        $now = CarbonImmutable::now();
        $organization = $this->business('organization');
        $shop = $this->business('shop', $organization);
        [$subject, $session] = $this->account($organization);
        [$governor] = $this->account($organization);
        $this->scopeRow($subject, $organization, 'Self');
        $this->associate($subject, $shop);
        $this->scopeRow($subject, $shop, 'Selected');
        $this->grant($subject, 'accounts.create');
        $permission = $this->permission('accounts.create');
        $restriction = (new AuthorityRestrictions)->create($this, $governor->account, $subject->account,
            $organization, $organization, $organization, $permission, 'Selected', [$shop->id], $now,
            $now->addMinute(), 'Temporary target restriction', 'protected-baseline-fixture');
        $check = fn () => $this->evaluator->business($subject, $session, self::SECRET, 'accounts.create', $shop->id);

        $this->deny($check);
        $this->travel(1)->minutes();
        self::assertNull($check());
        self::assertSame('Active', DB::table('authorization_restrictions')->where('id', $restriction->value)->value('state'));
    }

    public function test_removed_explicit_scope_blocks_direct_and_role_grants_without_erasing_them(): void
    {
        $organization = $this->business('organization');
        [$subject, $session] = $this->account($organization);
        $this->scopeRow($subject, $organization, 'Selected');
        $permission = $this->permission('accounts.create');
        $directGrant = $this->grant($subject, 'accounts.create');
        $roles = new EntityRoles($this->catalogue, new RoleTemplates($this->catalogue, $this), $this);
        $role = $roles->create($organization, 'Scope fixture role', '', [$permission->value]);
        $assignment = $roles->assign($organization, $role, 1, $subject->account);
        $check = fn () => $this->evaluator->business($subject, $session, self::SECRET, 'accounts.create', $organization->id);
        self::assertNull($check());

        DB::table('authorization_scope_mappings')->where('account_id', $subject->account->value)
            ->where('context_id', $subject->context->value)->where('target_id', $organization->id->value)
            ->where('selector', 'Selected')->update(['ended_at' => now()]);

        $this->deny($check);
        $this->assertDatabaseHas('authorization_direct_grants', ['id' => $directGrant]);
        $this->assertDatabaseHas('authorization_roles', ['id' => $role->value, 'state' => 'Active']);
        $this->assertDatabaseHas('authorization_role_assignments', ['id' => $assignment->value, 'ended_at' => null]);
    }

    public function test_issuer_direct_deny_and_its_expiry_are_rechecked_for_delegated_authority(): void
    {
        $this->freezeTime();
        $now = CarbonImmutable::now();
        $organization = $this->business('organization');
        [$issuer] = $this->account($organization);
        [$recipient, $session] = $this->account($organization);
        foreach ([$issuer, $recipient] as $account) {
            $this->scopeRow($account, $organization, 'Self');
        }
        $key = 'accounts.create';
        $permission = $this->permission($key);
        $this->grant($issuer, $key);
        $this->grant($issuer, $key, 'manage');
        $this->grant($issuer, 'delegations.issue');
        $this->eligible($permission, 'operational');
        $delegations = new AuthorityDelegations;
        $delegation = $delegations->create($this, $issuer->account, $organization, $recipient->account, $organization,
            $organization, $permission, 'operational', [], $now, $now->addMinutes(5), 'Issuer restriction regression');
        $check = fn () => $this->evaluator->business($recipient, $session, self::SECRET, $key, $organization->id);
        self::assertSame($delegation->value, $this->evaluator->businessGrant($recipient, $session, self::SECRET, $key, $organization->id)?->id);

        $restriction = (new AuthorityRestrictions)->create($this, $recipient->account, $issuer->account, $organization, $organization,
            $organization, $permission, 'Self', [$organization->id], $now, $now->addMinute(), 'Temporary issuer Direct Deny', 'protected-baseline-fixture');
        $this->deny($check);
        self::assertSame('Active', DB::table('authorization_delegations')->where('id', $delegation->value)->value('state'));
        self::assertDatabaseHas('authorization_restrictions', ['id' => $restriction->value, 'state' => 'Active']);

        $this->travel(1)->minutes();
        self::assertSame($delegation->value, $this->evaluator->businessGrant($recipient, $session, self::SECRET, $key, $organization->id)?->id);
        self::assertSame('Active', DB::table('authorization_delegations')->where('id', $delegation->value)->value('state'));
    }

    public function test_delegated_authority_revalidates_role_derived_issuer_source(): void
    {
        $this->freezeTime();
        $now = CarbonImmutable::now();
        $organization = $this->business('organization');
        [$issuer] = $this->account($organization);
        [$recipient, $session] = $this->account($organization);
        $this->scopeRow($issuer, $organization, 'Self');
        $this->scopeRow($recipient, $organization, 'Self');

        $key = 'accounts.create';
        $permission = $this->permission($key);
        $this->grant($issuer, $key, 'manage');
        $this->grant($issuer, 'delegations.issue');
        $roles = new EntityRoles($this->catalogue, new RoleTemplates($this->catalogue, $this), $this);
        $role = $roles->create($organization, 'Delegation issuer source', '', [$permission->value]);
        $assignment = $roles->assign($organization, $role, 1, $issuer->account);
        $this->eligible($permission, 'operational');
        $delegations = new AuthorityDelegations;
        $delegation = $delegations->create($this, $issuer->account, $organization, $recipient->account, $organization,
            $organization, $permission, 'operational', [], $now, $now->addMinutes(5), 'Role source revalidation');
        $check = fn () => $this->evaluator->businessGrant($recipient, $session, self::SECRET, $key, $organization->id);
        self::assertSame($delegation->value, $check()?->id);

        $roles->revoke($organization, $role, 1, $assignment);

        $this->deny($check);
        self::assertSame('Active', DB::table('authorization_delegations')->where('id', $delegation->value)->value('state'));
        $this->assertDatabaseHas('authorization_role_assignments', ['id' => $assignment->value, 'ended_at' => now()]);
    }

    public function test_reinstated_issuer_scope_requires_delegation_review_without_revocation(): void
    {
        $this->freezeTime();
        $now = CarbonImmutable::now();
        $organization = $this->business('organization');
        $shop = $this->business('shop', $organization);
        [$issuer] = $this->account($organization);
        [$recipient, $session] = $this->account($organization);
        foreach ([$issuer, $recipient] as $account) {
            $this->scopeRow($account, $organization, 'Self');
            $this->scopeRow($account, $shop, 'Selected');
            $this->associate($account, $shop);
        }
        $key = 'accounts.create';
        $permission = $this->permission($key);
        $this->grant($issuer, $key);
        $this->grant($issuer, $key, 'manage');
        $this->grant($issuer, 'delegations.issue');
        $this->eligible($permission, 'operational');
        $delegations = new AuthorityDelegations;
        $delegation = $delegations->create($this, $issuer->account, $organization, $recipient->account, $organization,
            $shop, $permission, 'operational', [], $now, $now->addMinutes(5), 'Issuer scope restoration', [$organization->id]);
        $check = fn (RoleOwner $target) => $this->evaluator->businessGrant($recipient, $session, self::SECRET, $key, $target->id);
        self::assertSame($delegation->value, $check($shop)?->id);
        self::assertSame($delegation->value, $check($organization)?->id);
        $before = DB::table('authorization_delegations')->where('id', $delegation->value)->first([
            'issuer_id', 'recipient_id', 'operation_permission_id', 'operation_source_id', 'operation_sources',
            'delegation_source_id', 'target_id', 'targets',
        ]);
        self::assertNotNull($before);

        DB::table('authorization_scope_mappings')->where('account_id', $issuer->account->value)
            ->where('target_id', $shop->id->value)->whereNull('ended_at')->update(['ended_at' => $now->addSecond()]);
        $this->deny(fn () => $check($shop));
        self::assertSame($delegation->value, $check($organization)?->id, 'Unrelated eligible target authority remains effective.');
        self::assertSame('Active', DB::table('authorization_delegations')->where('id', $delegation->value)->value('state'));

        $this->scopeRow($issuer, $shop, 'Selected');
        $this->deny(fn () => $check($shop));
        self::assertSame($delegation->value, $check($organization)?->id);
        $delegations->change($this, $delegation, 1, 'review', 'Recheck restored issuer Scope', $issuer->account,
            reviewTarget: $shop->id);
        self::assertSame($delegation->value, $check($shop)?->id);
        self::assertSame($delegation->value, $check($organization)?->id);
        $after = DB::table('authorization_delegations')->where('id', $delegation->value)->first(array_keys(get_object_vars($before)));
        self::assertNotNull($after);
        foreach (array_keys(get_object_vars($before)) as $field) {
            self::assertSame($before->{$field}, $after->{$field}, 'Restoration Review must preserve '.$field.'.');
        }
        self::assertSame('Active', DB::table('authorization_delegations')->where('id', $delegation->value)->value('state'));
        $history = $delegations->history($this, $issuer->account, $delegation);
        self::assertCount(2, $history);
        self::assertSame('review', $history[1]->action);
    }

    public function test_suspended_account_direct_grant_remains_stored_but_is_not_effective(): void
    {
        $organization = $this->business('organization');
        [$subject, $session] = $this->account($organization);
        $this->scopeRow($subject, $organization, 'Self');
        $grant = $this->grant($subject, 'accounts.create');
        $check = fn () => $this->evaluator->business($subject, $session, self::SECRET, 'accounts.create', $organization->id);
        self::assertNull($check());

        $this->accountState($subject, 'Active', 'Suspended', 3);

        $this->deny($check);
        $this->assertDatabaseHas('authorization_direct_grants', ['id' => $grant, 'account_id' => $subject->account->value]);
        $this->assertDatabaseHas('user_masters', ['id' => $subject->account->value, 'state' => 'Suspended', 'version' => 3]);
    }

    public function test_customer_bound_session_cannot_use_a_main_context_grant_on_the_same_account_id(): void
    {
        $main = $this->portal();
        $organization = $this->business('organization');
        [$customer, $session] = $this->account($organization);
        $this->scopeRow($customer, $organization, 'Self');
        $this->grant($customer, 'roles.create');
        [$permission] = $this->catalogue->permissionIds(['roles.create']);
        $mainGrant = CanonicalIdentifier::generate()->value;
        DB::table('authorization_direct_grants')->insert([
            'id' => $mainGrant, 'account_id' => $customer->account->value, 'context_id' => $main->id->value,
            'permission_id' => $permission, 'capability' => 'use', 'created_at' => now(),
        ]);
        $forgedMain = TrustedContext::fromVerifiedFacts($customer->account, $customer->account, 'main', $main->id, 'operate');

        $this->deny(fn () => $this->evaluator->business($forgedMain, $session, self::SECRET, 'roles.create', $main->id));
        $this->assertDatabaseHas('authorization_direct_grants', ['id' => $mainGrant, 'account_id' => $customer->account->value]);
        self::assertNull($this->evaluator->business($customer, $session, self::SECRET, 'roles.create', $organization->id));
    }

    public function test_session_restriction_checks_registered_record_and_never_matches_an_unrelated_session(): void
    {
        $this->freezeTime();
        $org = $this->business('organization');
        [$actor, $session] = $this->account($org);
        [$subject, $target] = $this->account($org);
        [$other, $otherSession] = $this->account($org);
        [$governor] = $this->account($org);
        $this->scopeRow($actor, $org, 'Self');
        $this->grant($actor, 'sessions.view_other');
        $check = fn (TrustedContext $account, CanonicalIdentifier $record) => $this->evaluator->sessionRecords($actor, $session, self::SECRET, 'sessions.view_other', $account->account, [$record]);
        self::assertNull($check($subject, $target));
        $rules = new AuthorityRestrictions;
        $rules->create($this, $governor->account, $actor->account, $org, $org, $org, $this->permission('sessions.view_other'),
            'Selected', [$target], CarbonImmutable::now(), null, 'Exact session restriction', 'fixture-independent',
            sessionAccount: $subject->account);
        $this->deny(fn () => $check($subject, $target));
        $this->deny(fn () => $check($other, $target));
        self::assertNull($check($other, $otherSession));
        $this->deny(fn () => $rules->create($this, $governor->account, $actor->account, $org, $org, $org, $this->permission('sessions.view_other'),
            'Selected', [$otherSession], CarbonImmutable::now(), null, 'Wrong owner', 'fixture-independent',
            sessionAccount: $subject->account));
    }

    public function test_operational_delegation_needs_current_sources_and_restoration_and_cannot_redelegate(): void
    {
        $this->freezeTime();
        $now = CarbonImmutable::now();
        $org = $this->business('organization');
        [$issuer] = $this->account($org);
        [$recipient, $session] = $this->account($org);
        [$another] = $this->account($org);
        foreach ([$issuer, $recipient, $another] as $person) {
            $this->scopeRow($person, $org, 'Self');
        }
        $key = 'accounts.create';
        $permission = $this->permission($key);
        $source = $this->grant($issuer, $key);
        $this->grant($issuer, $key, 'manage');
        $this->grant($issuer, 'delegations.issue');
        $this->grant($recipient, 'delegations.issue');
        $this->grant($recipient, $key, 'manage');

        $engine = new AuthorityDelegations;
        $create = fn (TrustedContext $from, TrustedContext $to) => $engine->create($this, $from->account, $org, $to->account, $org, $org,
            $permission, 'operational', [], $now, $now->addMinutes(5), 'Synthetic delegation');
        $check = fn () => $this->evaluator->business($recipient, $session, self::SECRET, $key, $org->id);
        $this->deny(fn () => $create($issuer, $recipient));
        $this->eligible($permission, 'operational');
        $delegation = $create($issuer, $recipient);
        self::assertNull($check());
        $this->deny(fn () => $create($recipient, $another));

        $eligibility = DB::table('authorization_delegation_eligibility')->where('permission_id', $permission->value);
        $eligibility->update(['enabled' => false]);
        $this->deny($check);
        $eligibility->update(['enabled' => true]);
        $this->deny($check);
        $engine->change($this, $delegation, 1, 'review', 'Verified returned eligibility', $issuer->account);
        self::assertNull($check());
        $engine->change($this, $delegation, 2, 'suspend', 'Explicit pause', $issuer->account);
        $this->deny($check);
        $engine->change($this, $delegation, 3, 'resume', 'Resume in same interval', $issuer->account);
        self::assertNull($check());
        DB::table('authorization_direct_grants')->where('id', $source)->update(['ended_at' => $now->addSecond()]);
        $this->grant($issuer, $key);
        $this->deny($check);
        $this->deny(fn () => $engine->change($this, $delegation, 4, 'review', 'Cannot silently change source', $issuer->account));
        $engine->change($this, $delegation, 4, 'review', 'Verified alternative independent source', $issuer->account, replaceIndependentSource: true);
        $effective = $this->evaluator->businessGrant($recipient, $session, self::SECRET, $key, $org->id);
        self::assertSame('delegated', $effective->source);
        self::assertSame($delegation->value, $effective->id);
        $this->travel(5)->minutes();
        $this->deny($check);
        $this->deny(fn () => $engine->change($this, $delegation, 5, 'revoke', 'Cutoff already reached', $issuer->account));
        $engine->change($this, $delegation, 5, 'clock', 'Reconcile validity boundary');
        self::assertSame('Expired', DB::table('authorization_delegations')->where('id', $delegation->value)->value('state'));
    }

    public function test_administrative_delegation_requires_one_complete_ceiling_and_never_gives_personal_use(): void
    {
        $this->freezeTime();
        $now = CarbonImmutable::now();
        $org = $this->business('organization');
        [$issuer] = $this->account($org);
        [$recipient, $session] = $this->account($org);
        $this->scopeRow($issuer, $org, 'Self');
        $this->scopeRow($recipient, $org, 'Self');
        $operation = $this->permission('roles.create');
        [$allow, $outside] = $this->catalogue->permissionIds(['accounts.create', 'roles.revise']);
        $this->eligible($operation, 'administrative', [$allow, $outside]);
        $this->grant($issuer, 'roles.create');
        $this->grant($issuer, 'accounts.create', 'manage');
        $this->grant($issuer, 'roles.revise', 'manage');
        $this->grant($issuer, 'delegations.issue');
        $engine = new AuthorityDelegations;
        $first = $engine->create($this, $issuer->account, $org, $recipient->account, $org, $org,
            $operation, 'administrative', [$allow], $now, $now->addMinutes(5), 'Bounded management only');
        $second = $engine->create($this, $issuer->account, $org, $recipient->account, $org, $org,
            $operation, 'administrative', [$outside], $now, $now->addMinutes(5), 'Separate management grant');
        $this->deny(fn () => $this->evaluator->business($recipient, $session, self::SECRET, 'accounts.create', $org->id));
        $this->deny(fn () => $this->evaluator->business($recipient, $session, self::SECRET, 'roles.create', $org->id));
        $request = fn (array $managed) => $this->evaluator->roleChange($recipient, $session, self::SECRET, 'roles.create', $org, [], $managed);
        self::assertSame($first->value, $request([$allow]));
        self::assertSame($second->value, $request([$outside]));
        $this->deny(fn () => $request([$allow, $outside]));
        $engine->change($this, $first, 1, 'relinquish', 'Voluntary relinquishment', $recipient->account);
        $this->deny(fn () => $request([$allow]));
        self::assertSame($second->value, $request([$outside]));
    }

    public function test_scope_loss_fences_only_its_delegated_target_and_requires_review(): void
    {
        $this->freezeTime();
        $now = CarbonImmutable::now();
        $org = $this->business('organization');
        $unit = $this->business('shop', $org);
        [$issuer] = $this->account($org);
        [$recipient, $session] = $this->account($org);
        foreach ([$issuer, $recipient] as $person) {
            $this->scopeRow($person, $org, 'Self');
            $this->scopeRow($person, $unit, 'Selected');
            $this->associate($person, $unit);
        }
        $key = 'accounts.create';
        $permission = $this->permission($key);
        $this->eligible($permission, 'operational');
        $this->grant($issuer, $key);
        $this->grant($issuer, $key, 'manage');
        $this->grant($issuer, 'delegations.issue');
        $engine = new AuthorityDelegations;
        $delegation = $engine->create($this, $issuer->account, $org, $recipient->account, $org, $unit, $permission,
            'operational', [], $now, $now->addMinutes(5), 'Exact multi-target scope', [$org->id]);
        $check = fn (RoleOwner $target) => $this->evaluator->businessGrant($recipient, $session, self::SECRET, $key, $target->id);
        self::assertSame($delegation->value, $check($org)->id);
        self::assertSame($delegation->value, $check($unit)->id);
        $identity = DB::table('authorization_delegations')->where('id', $delegation->value)->first([
            'issuer_id', 'recipient_id', 'operation_permission_id', 'operation_source_id', 'operation_sources',
            'delegation_source_id', 'target_id', 'targets',
        ]);
        self::assertNotNull($identity);
        DB::table('authorization_scope_mappings')->where('account_id', $recipient->account->value)
            ->where('target_id', $unit->id->value)->update(['ended_at' => $now->addSecond()]);
        $this->deny(fn () => $check($unit));
        $this->scopeRow($recipient, $unit, 'Selected');
        $this->deny(fn () => $check($unit));
        self::assertSame('delegated', $check($org)->source);
        $engine->change($this, $delegation, 1, 'review', 'Review only restored unit', $issuer->account, reviewTarget: $unit->id);
        self::assertSame($delegation->value, $check($unit)->id);
        $restoredIdentity = DB::table('authorization_delegations')->where('id', $delegation->value)
            ->first(array_keys(get_object_vars($identity)));
        self::assertNotNull($restoredIdentity);
        foreach (array_keys(get_object_vars($identity)) as $field) {
            self::assertSame($identity->{$field}, $restoredIdentity->{$field}, 'Recipient restoration must preserve '.$field.'.');
        }
        $reviewHistory = $engine->history($this, $issuer->account, $delegation);
        self::assertSame('review', $reviewHistory[1]->action);
        DB::table('business_entities')->where('id', $unit->id->value)->update([
            'state' => 'Closed', 'version' => 3, 'lifecycle_operation_id' => CanonicalIdentifier::generate()->value,
            'lifecycle_actor' => 'Fixture', 'lifecycle_reason' => 'Independent unit closure', 'lifecycle_effective_at' => $now,
        ]);
        self::assertSame('Active', DB::table('authorization_delegations')->where('id', $delegation->value)->value('state'));
        self::assertSame($delegation->value, $check($org)->id);
        $engine->change($this, $delegation, 2, 'modify', 'Narrow target set', $issuer->account, targets: [$org->id]);
        $this->deny(fn () => $check($unit));
        self::assertSame($delegation->value, $check($org)->id);
        $engine->change($this, $delegation, 3, 'revoke', 'Revoke before expiry', $issuer->account);
        $this->travel(5)->minutes();
        $this->deny(fn () => $engine->change($this, $delegation, 4, 'clock', 'Terminal outcome stays revoked'));
        $this->deny(fn () => $engine->change($this, $delegation, 4, 'review', 'Terminal delegation cannot be restored',
            $issuer->account, reviewTarget: $unit->id));
        $this->deny(fn () => $check($unit));
        self::assertSame('Revoked', DB::table('authorization_delegations')->where('id', $delegation->value)->value('state'));
    }

    public function test_operational_permission_expansion_and_withdrawal_preserve_other_combinations(): void
    {
        $this->freezeTime();
        $now = CarbonImmutable::now();
        $org = $this->business('organization');
        [$issuer] = $this->account($org);
        [$recipient, $session] = $this->account($org);
        $this->scopeRow($issuer, $org, 'Self');
        $this->scopeRow($recipient, $org, 'Self');
        $one = $this->permission('accounts.create');
        $two = $this->permission('roles.revise');
        $this->eligible($one, 'operational');
        $this->eligible($two, 'operational');
        $source = $this->grant($issuer, 'accounts.create');
        $this->grant($issuer, 'accounts.create', 'manage');
        $this->grant($issuer, 'roles.revise');
        $this->grant($issuer, 'roles.revise', 'manage');
        $this->grant($issuer, 'delegations.issue');
        $engine = new AuthorityDelegations;
        $delegation = $engine->create($this, $issuer->account, $org, $recipient->account, $org, $org,
            $one, 'operational', [], $now, $now->addMinutes(5), 'Initial bounded authority');
        $check = fn (string $key) => $this->evaluator->businessGrant($recipient, $session, self::SECRET, $key, $org->id);
        $this->deny(fn () => $check('roles.revise'));
        $engine->change($this, $delegation, 1, 'modify', 'Verified expansion', $issuer->account,
            operationalPermissions: [$one->value, $two->value]);
        self::assertSame($delegation->value, $check('roles.revise')->id);
        DB::table('authorization_direct_grants')->where('id', $source)->update(['ended_at' => $now->addSecond()]);
        $this->grant($issuer, 'accounts.create');
        $this->deny(fn () => $check('accounts.create'));
        self::assertSame($delegation->value, $check('roles.revise')->id);
        $engine->change($this, $delegation, 2, 'modify', 'Remove affected combination', $issuer->account,
            operationalPermissions: [$two->value]);
        self::assertSame($delegation->value, $check('roles.revise')->id);
        $this->deny(fn () => $check('accounts.create'));
        $history = $engine->history($this, $issuer->account, $delegation);
        self::assertCount(3, $history);
        self::assertSame(['version', 'action', 'effective_at'], array_keys(get_object_vars($history[0])));
    }

    public function test_restriction_governance_requires_the_distinct_current_capability_and_safeguards(): void
    {
        $org = $this->business('organization');
        $unit = $this->business('shop', $org);
        [$governor, $session] = $this->account($org);
        [$subject] = $this->account($org);
        $this->scopeRow($governor, $org, 'Self');
        $this->grant($governor, 'accounts.create');
        $guard = new AuthenticatedAuthorityChange($this->evaluator, $governor, $session, self::SECRET, $org, $this);
        $rules = new AuthorityRestrictions;
        $now = CarbonImmutable::now();
        $create = fn (?CanonicalIdentifier $parent, array $targets) => $rules->create($guard, $governor->account, $subject->account,
            $org, $org, $org, $this->permission('accounts.create'), 'Selected', $targets, $now, null, 'Governed rule', 'verified-fixture', $parent);
        $this->deny(fn () => $create(null, [$org->id, $unit->id]));
        $this->grant($governor, 'restrictions.denies_manage');
        $this->deny(fn () => $create(null, [$org->id, $unit->id]));
        $this->scopeRow($governor, $unit, 'Selected');
        $this->associate($governor, $unit);
        $deny = $create(null, [$org->id, $unit->id]);
        $this->deny(fn () => $create($deny, [$unit->id]));
        $this->grant($governor, 'restrictions.exceptions_manage');
        $exception = $create($deny, [$unit->id]);
        self::assertSame($deny->value, DB::table('authorization_restrictions')->where('id', $exception->value)->value('parent_id'));
        $this->governanceAllowed = false;
        $this->deny(fn () => $rules->change($guard, $deny, 1, 'revoke', 'No current approval', $governor->account));
        self::assertSame('Active', DB::table('authorization_restrictions')->where('id', $deny->value)->value('state'));
    }

    public function test_deny_governance_serializes_with_competing_postgresql_restriction_writes(): void
    {
        $org = $this->business('organization');
        [$actor] = $this->account($org);
        [$subject, $session] = $this->account($org);
        $this->scopeRow($subject, $org, 'Self');
        $this->grant($subject, 'accounts.create');
        $permission = $this->permission('accounts.create');
        $check = fn () => $this->evaluator->business($subject, $session, self::SECRET, 'accounts.create', $org->id);
        config(['database.connections.gf03d_second' => config('database.connections.pgsql')]);
        $second = DB::connection('gf03d_second');
        $second->beginTransaction();
        try {
            self::assertNotSame(DB::scalar('SELECT pg_backend_pid()'), $second->scalar('SELECT pg_backend_pid()'));
            $second->statement('LOCK TABLE authorization_restrictions IN EXCLUSIVE MODE');
            try {
                DB::transaction(function () use ($check): void {
                    DB::statement("SET LOCAL lock_timeout TO '100ms'");
                    $check();
                });
                self::fail('Restriction decision bypassed a competing lock.');
            } catch (QueryException $error) {
                self::assertSame('55P03', $error->getCode());
            }
        } finally {
            $second->rollBack();
            DB::purge('gf03d_second');
        }
        self::assertNull($check());
        $rules = new AuthorityRestrictions;
        $this->governanceAllowed = false;
        $create = fn () => $rules->create($this, $actor->account, $subject->account, $org, $org, $org, $permission, 'Self',
            [$org->id], CarbonImmutable::now(), null, 'Verified restriction', 'fixture-independent');
        $this->deny($create);
        self::assertNull($check());
        $this->governanceAllowed = true;
        $id = $create();
        $this->deny($check);
        $this->deny($create);
        self::assertSame(1, DB::table('authorization_authority_history')->where('authority_id', $id->value)->count());
    }

    public function test_authority_lifecycle_validity_and_pending_start_are_independent(): void
    {
        $now = CarbonImmutable::now();
        $starts = $now->addMinute()->toDateTimeString();
        $ends = $now->addMinutes(2)->toDateTimeString();
        self::assertSame('Scheduled', AuthorityLifecycle::state('Scheduled', $starts, $ends, $now));
        self::assertSame('Active', AuthorityLifecycle::transition('deny', 'Scheduled', $starts, $ends, 'clock', $now->addMinute()));
        self::assertSame('Expired', AuthorityLifecycle::transition('exception', 'Suspended', $starts, $ends, 'clock', $now->addMinutes(2)));
        self::assertSame('Scheduled', AuthorityLifecycle::transition('exception', 'Suspended', $starts, $ends, 'resume', $now));
        self::assertSame('Suspended', AuthorityLifecycle::transition('delegation', 'Scheduled', $starts, $ends, 'suspend', $now));
        self::assertSame('Terminated', AuthorityLifecycle::transition('delegation', 'Suspended', $starts, $ends, 'terminate', $now));
        $this->deny(fn () => AuthorityLifecycle::transition('deny', 'Scheduled', $starts, $ends, 'suspend', $now));
        $this->deny(fn () => AuthorityLifecycle::transition('exception', 'Revoked', $starts, $ends, 'resume', $now));
    }

    /** @param list<string> $managed */
    private function eligible(CanonicalIdentifier $permission, string $kind, array $managed = []): void
    {
        DB::table('authorization_delegation_eligibility')->insert([
            'permission_id' => $permission->value, 'kind' => $kind, 'context_kind' => 'organization',
            'max_seconds' => 300, 'enabled' => true, 'managed_permissions' => json_encode($managed, JSON_THROW_ON_ERROR),
        ]);
    }

    private function permission(string $key): CanonicalIdentifier
    {
        return CanonicalIdentifier::fromString($this->catalogue->permissionIds([$key])[0]);
    }

    private function accountState(TrustedContext $subject, string $before, string $after, int $version): void
    {
        $operation = CanonicalIdentifier::generate()->value;
        $now = now();
        DB::table('user_account_history')->insert([
            'operation_id' => $operation, 'user_id' => $subject->account->value, 'prior_state' => $before,
            'next_state' => $after, 'version' => $version, 'actor_reference' => 'fixture',
            'reason' => 'Correct lifecycle evidence', 'effective_at' => $now, 'recorded_at' => $now,
        ]);
        DB::table('user_masters')->where('id', $subject->account->value)->update([
            'state' => $after, 'version' => $version, 'lifecycle_operation_id' => $operation,
            'lifecycle_actor' => 'fixture', 'lifecycle_reason' => 'Correct lifecycle evidence', 'lifecycle_at' => $now,
        ]);
    }

    public function test_scope_grants_context_and_current_session_are_independent(): void
    {
        $org = $this->business('organization');
        $foreign = $this->business('organization');
        $child = $this->business('shop', $org);
        [$actor, $session] = $this->account($org);
        $op = 'accounts.create';
        $authorize = fn (RoleOwner $target) => $this->evaluator->business($actor, $session, self::SECRET, $op, $target->id);

        $this->deny(fn () => $authorize($org));
        $this->scopeRow($actor, $org, 'Self');
        $this->deny(fn () => $authorize($org));
        $grant = $this->grant($actor, $op);
        self::assertNull($authorize($org));
        $this->scopeRow($actor, $foreign, 'Selected');
        $this->deny(fn () => $authorize($foreign));
        $this->scopeRow($actor, $child, 'Snapshot');
        $this->deny(fn () => $authorize($child));
        $this->associate($actor, $child);
        self::assertNull($authorize($child));
        $freshChild = $this->business('distributor', $org);
        $this->associate($actor, $freshChild);
        $this->deny(fn () => $authorize($freshChild));

        $unit = TrustedContext::fromVerifiedFacts($actor->account, $actor->account, 'unit', $child->id, 'operate');
        $this->scopeRow($unit, $child, 'Self');
        $this->deny(fn () => $this->evaluator->business($unit, $session, self::SECRET, $op, $child->id));
        $this->grant($unit, $op);
        self::assertNull($this->evaluator->business($unit, $session, self::SECRET, $op, $child->id));
        $this->deny(fn () => $this->evaluator->business($unit, $session, self::SECRET, $op, $org->id));
        $this->deny(fn () => $this->evaluator->business($actor, $session, 'wrong secret', $op, $org->id));
        $this->deny(fn () => $this->evaluator->business($actor, $session, self::SECRET, 'sessions.logout_current', $org->id));
        $this->deny(fn () => $this->evaluator->business($actor, $session, self::SECRET, 'unknown.operation', $org->id));
        $forged = TrustedContext::fromVerifiedFacts($foreign->id, $actor->account, 'organization', $org->id, 'operate');
        $this->deny(fn () => $this->evaluator->business($forged, $session, self::SECRET, $op, $org->id));

        $permissions = DB::table('authorization_permissions')->where('operation_key', $op);
        $permissions->update(['assignable' => false]);
        self::assertNull($authorize($org));
        $permissions->update(['active' => false]);
        $this->deny(fn () => $authorize($org));
        $permissions->update(['active' => true]);
        DB::table('authorization_direct_grants')->where('id', $grant)->update(['ended_at' => now()->addSecond()]);
        $this->deny(fn () => $authorize($org));

        $this->grant($actor, $op);
        $this->currentHost = false;
        $this->deny(fn () => $authorize($org));
        $this->currentHost = true;
        $this->travel(31)->minutes();
        $this->deny(fn () => $authorize($org));
    }

    public function test_role_versions_ceiling_and_explicit_initial_future_children(): void
    {
        $main = $this->portal();
        $org = $this->business('organization');
        [$actor, $session] = $this->account($org);
        $this->scopeRow($actor, $org, 'Self');
        $templates = new RoleTemplates($this->catalogue, $this);
        $roles = new EntityRoles($this->catalogue, $templates, $this);
        $template = $templates->publishInitialProfile($main, 'organization');
        $permissions = $this->catalogue->permissionIds(FoundationAuthorization::profile('organization')['permissions']);
        $role = $roles->create($org, 'Local Administrator', '', [], $template);
        $assignment = $roles->assign($org, $role, 1, $actor->account);
        $this->scopeRow($actor, $org, 'Dynamic', $assignment);
        $child = $this->business('distributor', $org);
        $check = fn () => $this->evaluator->business($actor, $session, self::SECRET, 'roles.create', $child->id);
        $this->deny($check);
        $this->associate($actor, $child);
        self::assertNull($check());
        $this->deny(fn () => $this->evaluator->grantCeiling($actor, $session, self::SECRET, $org->id, $permissions));
        $id = $this->grant($actor, 'roles.create', 'manage');
        $managed = $this->catalogue->permissionIds(['roles.create']);
        $this->evaluator->grantCeiling($actor, $session, self::SECRET, $org->id, $managed);
        DB::table('authorization_direct_grants')->where('id', $id)->update(['ended_at' => now()->addSecond()]);
        $this->deny(fn () => $this->evaluator->grantCeiling($actor, $session, self::SECRET, $org->id, $managed));

        $version = $roles->revise($org, $role, 1, 'Local Administrator', '', []);
        $this->deny($check);
        $this->grant($actor, 'roles.create');
        self::assertNull($check());
        $roles->revoke($org, $role, $version, $assignment);
        self::assertNull($check());
        $this->scopeRow($actor, $child, 'Selected', excluded: true);
        $this->deny($check);
    }

    public function test_role_writer_revalidates_operation_and_independent_management_ceiling(): void
    {
        $org = $this->business('organization');
        [$actor, $session] = $this->account($org);
        $authority = new EvaluatedRoleChangeAuthority($this->evaluator, $actor, $session, self::SECRET, $this);
        $roles = new EntityRoles($this->catalogue, new RoleTemplates($this->catalogue, $authority), $authority);
        $selected = $this->catalogue->permissionIds(['accounts.create']);
        $this->deny(fn () => $authority->assertCurrent('roles.create', $org, CanonicalIdentifier::generate(), [], $selected, []));
        $create = fn () => $roles->create($org, 'Bounded role', '', $selected);
        $this->scopeRow($actor, $org, 'Self');
        $this->deny($create);
        $this->grant($actor, 'roles.create');
        $this->grant($actor, 'accounts.create');
        $this->deny($create);
        $this->grant($actor, 'accounts.create', 'manage');
        $created = $create();
        self::assertSame('Bounded role', DB::table('authorization_roles')->where('id', $created->value)->value('name'));
    }

    public function test_session_selection_validates_exact_record_and_complete_affected_scope(): void
    {
        $initialSessionHistoryCount = DB::table('session_security_history')->count();
        $initialSessionEventCount = DB::table('durable_outbox')->where('event', SessionAdministrationEventCapture::EVENT)->count();
        $org = $this->business('organization');
        [$actor, $session] = $this->account($org);
        [$subject, $record] = $this->account($org);
        [$other, $wrong] = $this->account($this->business('organization'));
        $unit = $this->business('shop', $org);
        $this->associate($subject, $unit);
        $this->scopeRow($actor, $org, 'Self');
        $this->grant($actor, 'sessions.revoke_other');
        $this->grant($actor, 'accounts.lifecycle');
        $lifecycle = fn () => $this->evaluator->accountLifecycle($actor, $session, self::SECRET, $subject->account);
        $this->deny($lifecycle);
        $this->deny(fn () => $this->evaluator->business($actor, $session, self::SECRET, 'accounts.lifecycle', $org->id));
        $check = fn (array $ids) => $this->evaluator->sessionRecords($actor, $session, self::SECRET, 'sessions.revoke_other', $subject->account, $ids);
        $this->deny(fn () => $check([$record]));
        $this->scopeRow($actor, $unit, 'Selected');
        $this->associate($actor, $unit);
        self::assertNull($check([$record]));
        self::assertNull($lifecycle());
        $this->deny(fn () => $check([$wrong]));
        $this->deny(fn () => $check([$record, $wrong]));
        $this->deny(fn () => $check([$record, $record]));
        $this->deny(fn () => $this->evaluator->sessionRecords($actor, $session, self::SECRET, 'sessions.revoke_other', $other->account, [$wrong]));
        $this->deny(fn () => $this->evaluator->business($actor, $session, self::SECRET, 'sessions.revoke_other', $org->id));
        $this->deny(fn () => $this->evaluator->sessionRecords($actor, $session, self::SECRET, 'security_history.export_other', $subject->account, [$record]));

        $unitActor = TrustedContext::fromVerifiedFacts($actor->account, $actor->account, 'unit', $unit->id, 'operate');
        $this->scopeRow($unitActor, $unit, 'Self');
        $this->grant($unitActor, 'sessions.revoke_other');
        $this->deny(fn () => $this->evaluator->sessionRecords($unitActor, $session, self::SECRET, 'sessions.revoke_other', $subject->account, [$record]));
        self::assertSame('Active', DB::table('normal_sessions')->where('id', $record->value)->value('state'));

        [$main, $protectedOwner, $protectedSession] = $this->policyRoot();
        [$mainAdministrator, $mainAdminSession] = $this->account($main);
        $this->scopeRow($mainAdministrator, $main, 'Self');
        foreach (['sessions.revoke_other', 'sessions.bulk_revoke'] as $operation) {
            $this->grant($mainAdministrator, $operation);
            $this->deny(fn () => $this->evaluator->sessionRecords($mainAdministrator, $mainAdminSession,
                self::SECRET, $operation, $protectedOwner->account, [$protectedSession]));
        }
        self::assertSame('Active', DB::table('normal_sessions')->where('id', $protectedSession->value)->value('state'));
        self::assertSame($initialSessionHistoryCount, DB::table('session_security_history')->count());
        self::assertSame($initialSessionEventCount,
            DB::table('durable_outbox')->where('event', SessionAdministrationEventCapture::EVENT)->count());
    }

    public function test_unit_association_lifecycle_applies_exact_current_scope_without_ending_account_access(): void
    {
        $organization = $this->business('organization');
        $unit = $this->business('shop', $organization);
        [$admin, $session] = $this->account($organization);
        [$subject, $subjectSession] = $this->account($organization);
        [$foreign] = $this->account($this->business('organization'));
        $this->associate($admin, $unit);
        $this->scopeRow($admin, $unit, 'Selected');
        $lifecycle = new UnitAssociationLifecycle($this->evaluator, $this);
        $change = fn (CanonicalIdentifier $target, AssociationAction $action, int $version) => $lifecycle->change(
            $admin, $session, self::SECRET, $target, $unit->id, $action, $version, 'Fixture association',
        );
        $this->deny(fn () => $change($subject->account, AssociationAction::Establish, 0));
        foreach (AssociationAction::cases() as $action) {
            $this->grant($admin, 'associations.'.$action->value);
        }
        $this->deny(fn () => $change($foreign->account, AssociationAction::Establish, 0));
        $this->deny(fn () => $this->evaluator->business($admin, $session, self::SECRET, 'associations.establish', $unit->id));
        $id = $change($subject->account, AssociationAction::Establish, 0)->value;
        $this->deny(fn () => $change($subject->account, AssociationAction::Establish, 0));
        $unitActor = TrustedContext::fromVerifiedFacts($subject->account, $subject->account, 'unit', $unit->id, 'operate');
        $this->grant($unitActor, 'unit_identity.view');
        $this->scopeRow($unitActor, $unit, 'Self');
        $useUnit = fn () => $this->evaluator->business($unitActor, $subjectSession, self::SECRET, 'unit_identity.view', $unit->id);
        self::assertNull($useUnit());

        self::assertSame($id, $change($subject->account, AssociationAction::Suspend, 1)->value);
        $this->deny($useUnit);
        $this->deny(fn () => $change($subject->account, AssociationAction::Activate, 1));
        self::assertSame($id, $change($subject->account, AssociationAction::Activate, 2)->value);
        self::assertNull($useUnit());
        self::assertSame($id, $change($subject->account, AssociationAction::Revoke, 3)->value);
        $this->deny($useUnit);
        $this->deny(fn () => $change($subject->account, AssociationAction::Activate, 4));
        $this->assertDatabaseCount('user_business_association_history', 4);
        $this->assertDatabaseHas('user_business_association_history', ['association_id' => $id, 'version' => 4, 'action' => 'revoke']);
        $this->assertDatabaseHas('user_masters', ['id' => $subject->account->value, 'state' => 'Active', 'version' => 2]);
        $this->assertDatabaseHas('normal_sessions', ['id' => $subjectSession->value, 'state' => 'Active']);
    }

    public function test_effective_independent_recovery_allows_suspension_and_rejects_lockout(): void
    {
        $main = $this->portal();
        [$root] = $this->account($main, mfa: true);
        $this->installRoot($main, $root);
        [$recoveryActor] = $this->account($main);
        DB::table('credential_identities')->where('user_id', $recoveryActor->account->value)->update([
            'password_hash' => 'nonfunctional fixture verifier', 'established_at' => now(),
        ]);
        $organization = $this->business('organization');
        [$local, $session] = $this->account($organization);
        [$designated] = $this->account($organization);
        DB::table('administrative_designations')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'context_kind' => 'customer',
            'business_id' => $organization->id->value, 'account_id' => $designated->account->value, 'created_at' => now(),
        ]);
        $this->grant($local, 'accounts.lifecycle');
        $this->scopeRow($local, $organization, 'Self');
        $roles = new EntityRoles($this->catalogue, new RoleTemplates($this->catalogue, $this), $this);
        $recoveryRole = $roles->create($main, 'Fixture recoverers', '', $this->catalogue->permissionIds(['accounts.recover']));
        $roles->assign($main, $recoveryRole, 1, $recoveryActor->account);
        $readiness = new class implements AdministrativePathReadiness
        {
            public bool $mfa = false;

            public bool $console = true;

            public function mandatoryMfa(CanonicalIdentifier $account): bool
            {
                return $this->mfa;
            }

            public function ordinaryRecoveryAvailable(CanonicalIdentifier $actor, CanonicalIdentifier $subject): bool
            {
                return true;
            }

            public function protectedConsoleAvailable(CanonicalIdentifier $owner): bool
            {
                return $this->console;
            }
        };
        $guard = new AdministrativeLockout($this->evaluator, $readiness, $this);
        $lifecycle = new AccountLifecycle($this->evaluator, $guard);
        $suspend = fn () => $lifecycle->administer($local, $session, self::SECRET, $designated->account,
            AccountState::Active, AccountState::Suspended, 2, 'Compromised designated fixture');
        $this->deny($suspend);
        $this->scopeRow($recoveryActor, $organization, 'Selected');
        $readiness->mfa = true;
        $this->deny($suspend);
        $readiness->mfa = false;
        $readiness->console = false;
        $this->deny($suspend);
        $readiness->console = true;

        self::assertSame(3, $suspend());
        $this->assertDatabaseHas('administrative_designations', ['account_id' => $designated->account->value, 'version' => 1]);
        $this->assertDatabaseHas('user_masters', ['id' => $designated->account->value, 'state' => 'Suspended']);
        $guardedRoles = new EntityRoles($this->catalogue, new RoleTemplates($this->catalogue, $this), $this, $guard);
        $this->deny(fn () => $guardedRoles->transition($main, $recoveryRole, 1, 'Inactive'));
        $this->assertDatabaseHas('authorization_roles', ['id' => $recoveryRole->value, 'state' => 'Active', 'version' => 1]);
        $guardedCatalogue = new AuthorizationCatalogue($guard);
        $this->deny(fn () => $guardedCatalogue->setActive($main, 'accounts.recover', true, false, $this));
        $this->assertDatabaseHas('authorization_permissions', ['operation_key' => 'accounts.recover', 'active' => true]);
        DB::table('authorization_permissions')->where('operation_key', 'accounts.recover')->update(['active' => false]);
        $this->deny(fn () => $guard->assertPreserved());
    }

    public function test_account_governance_waits_for_the_independent_postgresql_path_lock(): void
    {
        config(['database.connections.gf03e_second' => config('database.connections.pgsql')]);
        $second = DB::connection('gf03e_second');
        $second->beginTransaction();
        try {
            self::assertNotSame(DB::scalar('SELECT pg_backend_pid()'), $second->scalar('SELECT pg_backend_pid()'));
            $second->select("SELECT pg_advisory_xact_lock(hashtextextended('cbms-independent-administrative-paths', 0))");
            DB::statement("SET LOCAL lock_timeout TO '100ms'");
            $lifecycle = new AccountLifecycle($this->evaluator, $this);
            try {
                $lifecycle->lockForSecurity(CanonicalIdentifier::generate(), 1, 'Contending fixture');
                self::fail('Lifecycle write bypassed the independent governance lock.');
            } catch (QueryException $error) {
                self::assertSame('55P03', $error->getCode());
            }
        } finally {
            $second->rollBack();
            DB::purge('gf03e_second');
        }
    }

    public function test_account_lifecycle_runs_exact_transitions_and_rejects_forbidden_edges(): void
    {
        $organization = $this->business('organization');
        [$admin, $session] = $this->account($organization);
        $this->scopeRow($admin, $organization, 'Self');
        $this->grant($admin, 'accounts.lifecycle');
        $lifecycle = new AccountLifecycle($this->evaluator, $this);
        $transitions = [
            'Pending Verification' => ['Active', 'Terminated'],
            'Active' => ['Locked', 'Suspended', 'Deactivated', 'Terminated'],
            'Locked' => ['Active', 'Suspended', 'Deactivated', 'Terminated'],
            'Suspended' => ['Active', 'Deactivated', 'Terminated'],
            'Deactivated' => ['Active', 'Terminated'],
            'Terminated' => [],
        ];
        foreach (AccountState::cases() as $before) {
            foreach (AccountState::cases() as $after) {
                if ($before === AccountState::PendingVerification) {
                    $account = $this->pendingAccount($organization, designate: false);
                    $version = 1;
                    DB::table('user_masters')->where('id', $account->value)->update(['email_verified' => true]);
                    DB::table('credential_identities')->where('user_id', $account->value)->update([
                        'password_hash' => 'nonfunctional fixture verifier', 'established_at' => now(),
                    ]);
                } else {
                    [$subject] = $this->account($organization);
                    $account = $subject->account;
                    $version = 2;
                    if ($before !== AccountState::Active) {
                        $version++;
                        $this->accountState($subject, 'Active', $before->value, $version);
                    }
                }
                $change = match (true) {
                    $before === AccountState::PendingVerification && $after === AccountState::Active => fn () => $lifecycle->activateAfterSetup($account, $version, 'Setup fixture'),
                    $before === AccountState::Active && $after === AccountState::Locked => fn () => $lifecycle->lockForSecurity($account, $version, 'Lock fixture'),
                    default => fn () => $lifecycle->administer($admin, $session, self::SECRET, $account, $before, $after, $version, 'Lifecycle fixture'),
                };
                if (in_array($after->value, $transitions[$before->value], true)) {
                    self::assertSame($version + 1, $change());
                    $this->assertDatabaseHas('user_account_history', [
                        'user_id' => $account->value, 'version' => $version + 1, 'prior_state' => $before->value, 'next_state' => $after->value,
                    ]);
                    $this->deny($change);
                } else {
                    $this->deny($change);
                    $this->assertDatabaseHas('user_masters', ['id' => $account->value, 'state' => $before->value, 'version' => $version]);
                }
            }
        }
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    public function test_lifecycle_rolls_back_on_safeguard_failure_and_preserves_a_required_designation(): void
    {
        $organization = $this->business('organization');
        [$admin, $session] = $this->account($organization);
        [$subject, $subjectSession] = $this->account($organization);
        $this->scopeRow($admin, $organization, 'Self');
        $this->grant($admin, 'accounts.lifecycle');
        $lifecycle = new AccountLifecycle($this->evaluator, $this);
        $this->governanceAllowed = false;
        $suspend = fn () => $lifecycle->administer($admin, $session, self::SECRET, $subject->account,
            AccountState::Active, AccountState::Suspended, 2, 'Fixture suspension');
        $this->deny($suspend);
        $this->assertDatabaseHas('normal_sessions', ['id' => $subjectSession->value, 'state' => 'Active']);
        $this->assertDatabaseHas('credential_identities', ['user_id' => $subject->account->value, 'user_activation_generation' => 1]);

        $this->governanceAllowed = true;
        $designated = $this->pendingAccount($organization);
        $this->deny(fn () => $lifecycle->activateAfterSetup($designated, 1, 'Unverified fixture'));
        $this->deny(fn () => $lifecycle->administer($admin, $session, self::SECRET, $designated,
            AccountState::PendingVerification, AccountState::Terminated, 1, 'Fixture prohibited termination'));
        self::assertSame(3, $suspend());
        $this->assertDatabaseHas('normal_sessions', ['id' => $subjectSession->value, 'state' => 'Revoked']);
    }

    public function test_designation_replacement_requires_current_incumbent_and_rolls_back_on_guard_failure(): void
    {
        $organization = $this->business('organization');
        [$incumbent, $session] = $this->account($organization);
        [$successor, $successorSession] = $this->account($organization);
        [$outsider, $outsiderSession] = $this->account($organization);
        $designation = CanonicalIdentifier::generate()->value;
        DB::table('administrative_designations')->insert([
            'id' => $designation, 'context_kind' => 'customer', 'business_id' => $organization->id->value,
            'account_id' => $incumbent->account->value, 'created_at' => now(),
        ]);
        foreach ([$incumbent, $outsider] as $actor) {
            $this->scopeRow($actor, $organization, 'Self');
            $this->grant($actor, 'designations.replace');
        }
        $writer = new DesignationReplacement($this->evaluator, $this);
        $replace = fn (TrustedContext $actor, CanonicalIdentifier $actorSession) => $writer->replace(
            $actor, $actorSession, self::SECRET, $organization->id, $incumbent->account, $successor->account, 1, 'Fixture replacement',
        );
        $this->deny(fn () => $replace($incumbent, $session));
        DB::table('credential_identities')->where('user_id', $successor->account->value)->update([
            'password_hash' => password_hash('Fixture-credential-291', PASSWORD_ARGON2ID), 'established_at' => now(),
        ]);
        $this->deny(fn () => $replace($outsider, $outsiderSession));
        $this->deny(fn () => $this->evaluator->business($incumbent, $session, self::SECRET, 'designations.replace', $organization->id));
        $this->governanceAllowed = false;
        $this->deny(fn () => $replace($incumbent, $session));
        $this->assertDatabaseHas('administrative_designations', ['id' => $designation, 'account_id' => $incumbent->account->value, 'version' => 1]);
        $this->assertDatabaseMissing('administrative_designation_history', ['designation_id' => $designation]);
        $this->governanceAllowed = true;
        self::assertSame(2, $replace($incumbent, $session));
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $this->deny(fn () => $replace($incumbent, $session));
        $this->assertDatabaseHas('administrative_designations', ['id' => $designation, 'account_id' => $successor->account->value, 'version' => 2]);
        $this->assertDatabaseHas('administrative_designation_history', [
            'designation_id' => $designation, 'version' => 2, 'previous_account_id' => $incumbent->account->value,
            'successor_account_id' => $successor->account->value, 'actor_id' => $incumbent->account->value,
            'actor_context_id' => $organization->id->value, 'reason' => 'Fixture replacement',
        ]);
        $this->assertDatabaseHas('normal_sessions', ['id' => $session->value, 'state' => 'Active']);
        $this->assertDatabaseHas('normal_sessions', ['id' => $successorSession->value, 'state' => 'Active']);
    }

    public function test_termination_closes_security_and_associations_only_for_the_exact_account(): void
    {
        $organization = $this->business('organization');
        $unit = $this->business('shop', $organization);
        [$subject, $session] = $this->account($organization);
        [$other, $otherSession] = $this->account($organization);
        $this->associate($subject, $unit);
        $this->associate($other, $unit);
        $account = $subject->account->value;
        $code = DB::table('user_masters')->where('id', $account)->value('user_code');
        DB::table('credential_identities')->where('user_id', $account)->update([
            'password_hash' => password_hash('Fixture-credential-708', PASSWORD_ARGON2ID), 'established_at' => now(),
        ]);
        DB::table('totp_authenticators')->insert([
            'user_id' => $account, 'encrypted_secret' => 'isolated nonfunctional fixture', 'enrolled_at' => now(),
        ]);

        $this->accountState($subject, 'Active', 'Suspended', 3);
        $this->assertDatabaseHas('user_business_associations', ['user_id' => $account, 'ended_at' => null]);
        $this->assertDatabaseHas('totp_authenticators', ['user_id' => $account]);
        $this->assertDatabaseHas('normal_sessions', ['id' => $session->value, 'state' => 'Revoked']);

        $this->accountState($subject, 'Suspended', 'Terminated', 4);
        $this->assertDatabaseHas('user_masters', ['id' => $account, 'user_code' => $code, 'state' => 'Terminated']);
        $this->assertDatabaseHas('user_account_history', ['user_id' => $account, 'next_state' => 'Terminated']);
        $this->assertDatabaseHas('credential_identities', [
            'user_id' => $account, 'password_hash' => null, 'established_at' => null, 'generation' => 2,
        ]);
        $this->assertDatabaseMissing('totp_authenticators', ['user_id' => $account]);
        $this->assertDatabaseMissing('user_business_associations', ['user_id' => $account, 'ended_at' => null]);
        $this->assertDatabaseHas('user_business_associations', ['user_id' => $other->account->value, 'ended_at' => null]);
        $this->assertDatabaseHas('normal_sessions', ['id' => $otherSession->value, 'state' => 'Active']);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    public function test_administrative_password_initiation_requires_owning_safeguards_before_returning_handover(): void
    {
        $organization = $this->business('organization');
        [$admin, $session] = $this->account($organization);
        [$subject, $subjectSession] = $this->account($organization);
        $this->grant($admin, 'accounts.recover');
        $this->scopeRow($admin, $organization, 'Self');
        $target = $subject->account;
        DB::table('credential_identities')->where('user_id', $target->value)->update([
            'password_hash' => password_hash('Fixture-credential-374', PASSWORD_ARGON2ID), 'established_at' => now(),
        ]);
        $this->accountState($subject, 'Active', 'Suspended', 3);
        $proofs = new RestrictedProofs($this->verifier, new DeliveredOtp($this->verifier));
        $effects = new class implements AdministrativeRecoveryEffects
        {
            public bool $authorized = false;

            public bool $effectivePath = false;

            public function verify(TrustedContext $actor, CanonicalIdentifier $session, CanonicalIdentifier $target, AdministrativeRecoveryPurpose $purpose, string $reason): void
            {
                if (! $this->authorized) {
                    throw new InvalidArgumentException('Fixture approval missing.');
                }
            }

            public function initiated(TrustedContext $actor, CanonicalIdentifier $account, CanonicalIdentifier $flow, AdministrativeRecoveryPurpose $purpose, string $reason): void
            {
                if (! $this->effectivePath) {
                    throw new InvalidArgumentException('Fixture independent path missing.');
                }
            }

            public function completed(CanonicalIdentifier $account, CanonicalIdentifier $flow, AdministrativeRecoveryPurpose $purpose): void {}
        };
        $actorPassword = 'Fixture-actor-credential-435';
        DB::table('credential_identities')->where('user_id', $admin->account->value)->update([
            'password_hash' => password_hash($actorPassword, PASSWORD_BCRYPT), 'established_at' => now(),
        ]);
        $totp = new TotpAuthenticator($proofs, $this->verifier);
        $ledger = new SessionLedger($this->verifier, $totp, $this, new SessionPolicy);
        $recovery = new AdministrativeRecovery($this->evaluator, $ledger, $proofs, $effects);
        $start = fn (string $password = 'Fixture-actor-credential-435') => $recovery->initiate(
            $admin, $session, self::SECRET, $password, null, $target, AdministrativeRecoveryPurpose::Password, 'Fixture recovery',
        );
        $this->deny($start);
        $effects->authorized = true;
        $this->deny($start);
        $this->assertDatabaseHas('credential_identities', ['user_id' => $target->value, 'generation' => 1]);
        $effects->effectivePath = true;
        $this->deny(fn () => $start('Wrong fixture credential'));
        $this->assertDatabaseHas('credential_identities', ['user_id' => $target->value, 'generation' => 1]);
        $handover = $start();
        $this->assertDatabaseHas('credential_identities', ['user_id' => $target->value, 'password_hash' => null, 'generation' => 2]);
        $this->assertDatabaseHas('user_masters', ['id' => $target->value, 'state' => 'Suspended', 'version' => 3]);
        $this->assertDatabaseHas('normal_sessions', ['id' => $subjectSession->value, 'state' => 'Revoked']);
        $restricted = $proofs->proveAdministrativeRecovery($target, $handover['id'], $handover['temporary'], null, null, $totp);
        self::assertIsString($restricted);
        self::assertNotSame($handover['temporary'], $restricted);
        $this->deny(fn () => $proofs->proveAdministrativeRecovery($target, $handover['id'], $handover['temporary'], null, null, $totp));
    }

    public function test_recovery_gateway_binds_generation_review_lockout_one_time_handover_and_completion(): void
    {
        $this->policyRoot();
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner);
        [$reviewer, $reviewSession] = $this->account($owner);
        [$subject, $oldSession] = $this->account($owner);
        $target = $subject->account;
        $proof = new SessionAdministrationProof('recovery-operator-fixture', null);
        $reviewProof = new SessionAdministrationProof('recovery-review-fixture', null);
        foreach ([[$actor, $proof], [$reviewer, $reviewProof], [$subject, new SessionAdministrationProof('target-password', null)]] as [$user, $factor]) {
            $this->scopeRow($user, $owner, 'Self');
            DB::table('credential_identities')->where('user_id', $user->account->value)->update([
                'password_hash' => password_hash($factor->password, PASSWORD_BCRYPT, ['cost' => 4]), 'established_at' => now(),
            ]);
        }
        $this->accountState($subject, 'Active', 'Suspended', 3);
        $proofs = new RestrictedProofs($this->verifier, new DeliveredOtp($this->verifier));
        $registry = new EventRegistry;
        $events = new RecoveryEvents($registry);
        $readiness = new class implements AdministrativePathReadiness
        {
            public bool $available = false;

            public function mandatoryMfa(CanonicalIdentifier $account): bool
            {
                return true;
            }

            public function ordinaryRecoveryAvailable(CanonicalIdentifier $actor, CanonicalIdentifier $subject): bool
            {
                return false;
            }

            public function protectedConsoleAvailable(CanonicalIdentifier $owner): bool
            {
                return $this->available;
            }
        };
        $guard = new AdministrativeLockout($this->evaluator, $readiness, $this);
        $gateway = new RecoveryGateway($this->evaluator, $proofs, $guard, $events, $this->sessionLedger, new ExecutionTransaction($registry));
        $command = new RecoveryCommand($target, $owner, 3, 1, AdministrativeRecoveryPurpose::Password, 'Recover exact account');
        $key = hash('sha256', 'approved-recovery');
        $execute = fn (?string $id = null) => $gateway->execute($actor, $session, self::SECRET, $proof, $command, $key, $id);
        $this->deny(fn () => $execute());
        $this->grant($actor, 'accounts.recover');
        $this->deny(fn () => $execute());
        self::assertDatabaseHas('credential_identities', ['user_id' => $target->value, 'generation' => 1]);
        self::assertDatabaseMissing('restricted_security_flows', ['user_id' => $target->value]);
        $readiness->available = true;
        $this->approvalDenied(fn () => $gateway->execute($actor, $session, self::SECRET, $reviewProof, $command, $key));
        $this->deny(fn () => $gateway->execute($actor, $session, self::SECRET, $proof,
            new RecoveryCommand($actor->account, $owner, 2, 1, AdministrativeRecoveryPurpose::Password, 'Self'), $key));
        $rule = new ApprovalPolicy(CanonicalIdentifier::generate()->value, $owner->id->value, $owner->type,
            $owner->id->value, ApprovalPolicySource::BUSINESS, null, 'accounts.recover', ['target' => $target->value],
            [new ApprovalCondition('recovery_purpose', ApprovalConditionType::ENUM, ApprovalConditionOperator::EQUALS,
                AdministrativeRecoveryPurpose::Password->value)],
            [new ApprovalStage('recovery-review', 0, 1, [['kind' => 'user', 'reference' => $reviewer->account->value]])],
            1, ApprovalPolicyState::ACTIVE, $actor->account->value);
        (new ApprovalPolicyStore)->create($rule, $actor->account->value, 'Independent recovery review');
        $this->approvalDenied(fn () => $execute());
        $from = CarbonImmutable::now()->subSecond();
        $submit = fn () => $gateway->submit($actor, $session, self::SECRET, $proof, $command, $key, $from, $from->addMinutes(10));
        $this->deny(fn () => $submit());
        $reviewSource = $this->grant($reviewer, 'accounts.review_recovery');
        $id = $submit()->requestId;
        self::assertNotNull($id);
        $this->approvalDenied(fn () => $gateway->decide($reviewer, $reviewSession, self::SECRET, $reviewProof,
            $command, 'not-a-canonical-id', ApprovalDecision::APPROVE));
        $this->approvalDenied(fn () => $gateway->decide($actor, $session, self::SECRET, $proof, $command, $id, ApprovalDecision::APPROVE));
        $this->approvalDenied(fn () => $gateway->decide($reviewer, $reviewSession, self::SECRET, $reviewProof,
            new RecoveryCommand($target, $owner, 3, 1, AdministrativeRecoveryPurpose::Combined, 'Substitute'), $id, ApprovalDecision::APPROVE));
        self::assertSame(ApprovalRequestState::APPROVED, $gateway->decide($reviewer, $reviewSession, self::SECRET,
            $reviewProof, $command, $id, ApprovalDecision::APPROVE));
        $this->approvalDenied(fn () => $gateway->execute($reviewer, $reviewSession, self::SECRET, $reviewProof, $command, $key, $id));
        $handover = $execute($id);
        $flow = $handover['id'];
        self::assertIsString($handover['temporary']);
        self::assertEquals(['id' => $flow, 'temporary' => null], $execute($id));
        DB::table('execution_attempts')->where('owner', 'Approval')->where('request_key', $key)
            ->update(['outcome_key' => 'not-a-canonical-id']);
        $this->approvalDenied(fn () => $execute($id));
        DB::table('execution_attempts')->where('owner', 'Approval')->where('request_key', $key)
            ->update(['outcome_key' => $flow->value]);
        self::assertDatabaseHas('normal_sessions', ['id' => $oldSession->value, 'state' => 'Revoked']);
        self::assertDatabaseHas('user_masters', ['id' => $target->value, 'state' => 'Suspended', 'version' => 3]);
        self::assertDatabaseHas('credential_identities', ['user_id' => $target->value, 'password_hash' => null, 'generation' => 2]);
        self::assertSame(1, DB::table('durable_outbox')->where('event', 'security.recovery_initiated')
            ->where('payload->flow', $flow->value)->count());
        foreach (['durable_outbox' => 'payload', 'mandatory_audit' => 'facts', 'approval_requests' => 'frozen_payload'] as $table => $column) {
            self::assertStringNotContainsString($handover['temporary'], DB::table($table)->pluck($column)->implode(''));
        }
        DB::table('authorization_direct_grants')->where('id', $reviewSource)->update(['ended_at' => now()]);
        $this->approvalDenied(fn () => $execute($id));
        $totp = new TotpAuthenticator($proofs, $this->verifier);
        $restricted = $proofs->proveAdministrativeRecovery($target, $flow, $handover['temporary'], null, null, $totp);
        self::assertIsString($restricted);
        $this->deny(fn () => $proofs->proveAdministrativeRecovery($target, $flow, $handover['temporary'], null, null, $totp));
        $service = $this->recoveryCredentials($proofs);
        $service->recoverAdministrativePassword($target, $flow, $restricted, 'Replaced-credential-439', $events);
        self::assertDatabaseHas('credential_identities', ['user_id' => $target->value, 'generation' => 3]);
        self::assertSame(1, DB::table('durable_outbox')->where('event', 'security.recovery_completed')->where('payload->flow', $flow->value)->count());
        $intent = DB::table('required_recovery_communication_intents')->where('recovery_flow_id', $flow->value)->sole();
        self::assertSame($target->value, $intent->account_id);
        self::assertSame(AdministrativeRecoveryPurpose::Password->value, $intent->recovery_purpose);
        self::assertSame('security.recovery_notice', $intent->message_purpose);
        $delivery = DB::table('recovery_notice_deliveries')->where('intent_id', $intent->id)->sole();
        self::assertSame($target->value, $delivery->account_id);
        self::assertSame(RecoveryNoticePurposeContract::PURPOSE, $delivery->purpose);
        self::assertSame(RecoveryNoticePurposeContract::CHANNEL, $delivery->channel);
        self::assertSame('pending', $delivery->state);
        self::assertNull($delivery->suppression_reason);
        self::assertEquals([['sequence' => 1, 'from_state' => null, 'to_state' => 'pending', 'reason' => 'intent_created']],
            DB::table('recovery_notice_delivery_history')->where('delivery_id', $delivery->id)
                ->orderBy('sequence')->get(['sequence', 'from_state', 'to_state', 'reason'])->map(fn ($row): array => (array) $row)->all());
        $notice = (new RecoveryNoticeIntentResolver)->resolve(CanonicalIdentifier::fromString($intent->id), $target);
        self::assertSame($intent->id, $notice->idempotencyKey);
        self::assertSame($target->value, $notice->accountId);
        self::assertSame('security.recovery_notice', $notice->message->purpose);
        self::assertSame('security.recovery_notice_resolver', RecoveryNoticeSystemPrincipal::IDENTITY);
        self::assertSame('security.recovery_completed', $notice->principal->event);
        self::assertSame('customer', $notice->principal->contextKind);
        self::assertSame($owner->id->value, $notice->principal->contextId->value);
        self::assertSame(1, $notice->principal->policyVersion);
        self::assertSame('security.recovery_notice', $notice->principal->purpose);
        self::assertSame($intent->id, $notice->principal->intentId->value);
        self::assertSame($target->value, $notice->principal->recipientAccount->value);
        self::assertSame(['resolve_candidate', 'recovery_notice_dispatch'], $notice->principal->capabilities());
        self::assertSame(['recovery_intent_id', 'affected_account_id', 'verified_email_eligibility', 'fixed_message',
            'approved_purpose', 'qualified_email_route_version', 'connection_version', 'credential_generation'], $notice->principal->dataScope());
        self::assertTrue($notice->principal->allowsDispatch());
        self::assertFalse(property_exists($notice->principal, 'destination'));

        // Controlled adapter result values exercise durable history only. The nested transaction is
        // rolled back so this does not create provider evidence or alter the non-dispatch scenario below.
        try {
            DB::transaction(function () use ($notice, $target): void {
                $route = new ProviderRouteSelectionCandidate(CanonicalIdentifier::generate(), ProviderChannel::Email,
                    RecoveryNoticePurposeContract::PURPOSE, $notice->principal->contextKind,
                    $notice->principal->contextId, 1, 1, CanonicalIdentifier::generate(), 1, 'fixture.route', 1);
                try {
                    app(DatabaseRecoveryNoticeDispatchAdmission::class)->assertCurrent($notice, $route);
                    self::fail('Production admission accepted an unpersisted, unqualified route candidate.');
                } catch (InvalidArgumentException $exception) {
                    self::assertSame('Recovery Notice qualified route binding is stale or unavailable.', $exception->getMessage());
                }
                $stalePrincipal = RecoveryNoticeSystemPrincipal::fromValidatedIntent(
                    RecoveryNoticePurposeContract::SOURCE_EVENT,
                    'provider',
                    CanonicalIdentifier::generate(),
                    RecoveryNoticePurposeContract::VERSION,
                    RecoveryNoticePurposeContract::PURPOSE,
                    CanonicalIdentifier::fromString($notice->intentId),
                    CanonicalIdentifier::fromString($notice->accountId),
                );
                $staleIntent = new RecoveryNoticeIntent($notice->intentId, $notice->accountId, $notice->deliveryId,
                    $notice->idempotencyKey, $notice->message, $stalePrincipal);
                $staleContextRoute = new ProviderRouteSelectionCandidate(CanonicalIdentifier::generate(), ProviderChannel::Email,
                    RecoveryNoticePurposeContract::PURPOSE, 'provider', $stalePrincipal->contextId, 1, 1,
                    CanonicalIdentifier::generate(), 1, 'fixture.route', 1);
                try {
                    app(DatabaseRecoveryNoticeDispatchAdmission::class)->assertCurrent($staleIntent, $staleContextRoute);
                    self::fail('Production admission accepted a Recovery Notice after its Account context changed.');
                } catch (InvalidArgumentException $exception) {
                    self::assertSame('Recovery Notice recipient authorization or disclosure is no longer current.', $exception->getMessage());
                }
                $admission = new class implements RecoveryNoticeDispatchAdmission
                {
                    public function assertCurrent(RecoveryNoticeIntent $intent,
                        ProviderRouteSelectionCandidate $route): void {}
                };
                $ledger = new RecoveryNoticeAttemptLedger($admission, app(RecoveryNoticeProviderOutcomeAuditor::class));
                $attemptId = $ledger->prepare($notice, $route);
                $ledger->beginDispatch($notice, $attemptId, $route);
                self::assertSame(RecoveryNoticeDeliveryState::Processing->value,
                    DB::table('recovery_notice_deliveries')->where('id', $notice->deliveryId)->value('state'));
                $ledger->recordSubmission($attemptId,
                    new ProviderEmailSubmissionResult(ProviderEmailSubmissionState::AcceptedWithoutDeliveryConfirmation, 202));
                self::assertSame(1, DB::table('mandatory_audit')->where('event', RecoveryNoticePurposeContract::PROVIDER_OUTCOME_EVENT)->count());
                self::assertSame(1, DB::table('durable_outbox')->where('event', RecoveryNoticePurposeContract::PROVIDER_OUTCOME_EVENT)->count());
                $attempt = DB::table('recovery_notice_delivery_attempts')->where('id', $attemptId->value)->sole();
                self::assertSame(RecoveryNoticeAttemptState::AwaitingEvidence->value, $attempt->state);
                self::assertSame(RecoveryNoticeAttemptOutcome::AcceptedWithoutConfirmation->value, $attempt->outcome);
                self::assertSame(RecoveryNoticeDeliveryState::AwaitingEvidence->value,
                    DB::table('recovery_notice_deliveries')->where('id', $notice->deliveryId)->value('state'));
                self::assertNotSame((string) DB::table('user_masters')->where('id', $target->value)->value('email'), $attempt->recipient_fingerprint);

                $ledger->reconcile($attemptId, new ProviderEmailEvidenceResult($attempt->attempt_reference, ProviderEmailEvidenceState::OutcomeUnknown));
                self::assertSame(2, DB::table('mandatory_audit')->where('event', RecoveryNoticePurposeContract::PROVIDER_OUTCOME_EVENT)->count());
                self::assertSame(RecoveryNoticeAttemptState::AwaitingEvidence->value,
                    DB::table('recovery_notice_delivery_attempts')->where('id', $attemptId->value)->value('state'));
                $nonDelivery = new ProviderEmailEvidenceResult($attempt->attempt_reference,
                    ProviderEmailEvidenceState::ConfirmedNonDelivery, 'fixture-provider-bounce');
                $ledger->reconcile($attemptId, $nonDelivery);
                self::assertSame(3, DB::table('mandatory_audit')->where('event', RecoveryNoticePurposeContract::PROVIDER_OUTCOME_EVENT)->count());
                self::assertSame(RecoveryNoticeAttemptState::Closed->value,
                    DB::table('recovery_notice_delivery_attempts')->where('id', $attemptId->value)->value('state'));
                self::assertSame(RecoveryNoticeAttemptOutcome::ConfirmedNonDelivery->value,
                    DB::table('recovery_notice_delivery_attempts')->where('id', $attemptId->value)->value('outcome'));
                self::assertSame(RecoveryNoticeDeliveryState::Failed->value,
                    DB::table('recovery_notice_deliveries')->where('id', $notice->deliveryId)->value('state'));
                $historyCount = DB::table('recovery_notice_delivery_attempt_history')->where('attempt_id', $attemptId->value)->count();
                $ledger->reconcile($attemptId, $nonDelivery);
                self::assertSame($historyCount, DB::table('recovery_notice_delivery_attempt_history')->where('attempt_id', $attemptId->value)->count());
                self::assertSame(3, DB::table('mandatory_audit')->where('event', RecoveryNoticePurposeContract::PROVIDER_OUTCOME_EVENT)->count());
                $ledger->reconcile($attemptId, new ProviderEmailEvidenceResult($attempt->attempt_reference,
                    ProviderEmailEvidenceState::ConflictingEvidence));
                $closed = DB::table('recovery_notice_delivery_attempts')->where('id', $attemptId->value)->sole();
                self::assertSame(RecoveryNoticeAttemptState::Closed->value, $closed->state);
                self::assertSame(RecoveryNoticeAttemptOutcome::ConfirmedNonDelivery->value, $closed->outcome);
                self::assertSame('fixture-provider-bounce', $closed->provider_reference);
                self::assertSame(RecoveryNoticeDeliveryState::Failed->value,
                    DB::table('recovery_notice_deliveries')->where('id', $notice->deliveryId)->value('state'));
                self::assertSame(RecoveryNoticeAttemptOutcome::ConflictingEvidence->value,
                    DB::table('recovery_notice_delivery_attempt_history')->where('attempt_id', $attemptId->value)->orderByDesc('sequence')->value('outcome'));
                self::assertSame(4, DB::table('mandatory_audit')->where('event', RecoveryNoticePurposeContract::PROVIDER_OUTCOME_EVENT)->count());
                $outcomeAudit = DB::table('mandatory_audit')->where('event', RecoveryNoticePurposeContract::PROVIDER_OUTCOME_EVENT)->first();
                $outcomeOutbox = DB::table('durable_outbox')->where('event', RecoveryNoticePurposeContract::PROVIDER_OUTCOME_EVENT)->first();
                self::assertIsObject($outcomeAudit);
                self::assertIsObject($outcomeOutbox);
                self::assertSame(RecoveryNoticeSystemPrincipal::IDENTITY, $outcomeAudit->actor_key);
                self::assertSame($target->value, $outcomeAudit->context_key);
                $outcomePayload = json_decode($outcomeOutbox->payload, true, flags: JSON_THROW_ON_ERROR);
                self::assertSame($target->value, $outcomePayload['account'] ?? null);
                self::assertSame($notice->intentId, $outcomePayload['intent'] ?? null);
                self::assertSame($attemptId->value, $outcomePayload['attempt'] ?? null);
                self::assertStringNotContainsString((string) DB::table('user_masters')->where('id', $target->value)->value('email'),
                    json_encode([$outcomeAudit->facts, $outcomePayload], JSON_THROW_ON_ERROR));
                self::assertSame(4, DB::table('recovery_notice_delivery_history')->where('delivery_id', $notice->deliveryId)->count());
                throw new \RuntimeException('rollback controlled Recovery Notice Attempt fixture');
            });
            self::fail('The controlled Recovery Notice Attempt fixture did not roll back.');
        } catch (\RuntimeException $exception) {
            self::assertSame('rollback controlled Recovery Notice Attempt fixture', $exception->getMessage());
        }
        try {
            DB::transaction(function () use ($notice): void {
                $route = new ProviderRouteSelectionCandidate(CanonicalIdentifier::generate(), ProviderChannel::Email,
                    RecoveryNoticePurposeContract::PURPOSE, $notice->principal->contextKind,
                    $notice->principal->contextId, 1, 1, CanonicalIdentifier::generate(), 1, 'fixture.route', 1);
                $admission = new class implements RecoveryNoticeDispatchAdmission
                {
                    public function assertCurrent(RecoveryNoticeIntent $intent,
                        ProviderRouteSelectionCandidate $route): void {}
                };
                $ledger = new RecoveryNoticeAttemptLedger($admission, app(RecoveryNoticeProviderOutcomeAuditor::class));
                $attemptId = $ledger->prepare($notice, $route);
                $ledger->beginDispatch($notice, $attemptId, $route);
                $ledger->recordSubmission($attemptId,
                    new ProviderEmailSubmissionResult(ProviderEmailSubmissionState::AcceptedWithoutDeliveryConfirmation, 202));
                $attempt = DB::table('recovery_notice_delivery_attempts')->where('id', $attemptId->value)->sole();
                $ledger->reconcile($attemptId, new ProviderEmailEvidenceResult($attempt->attempt_reference,
                    ProviderEmailEvidenceState::ConfirmedDelivered, 'fixture-provider-reference'));
                self::assertSame(RecoveryNoticeAttemptOutcome::ConfirmedDelivered->value,
                    DB::table('recovery_notice_delivery_attempts')->where('id', $attemptId->value)->value('outcome'));
                self::assertSame(RecoveryNoticeDeliveryState::Completed->value,
                    DB::table('recovery_notice_deliveries')->where('id', $notice->deliveryId)->value('state'));
                throw new \RuntimeException('rollback controlled delivered Attempt fixture');
            });
            self::fail('The controlled delivered Attempt fixture did not roll back.');
        } catch (\RuntimeException $exception) {
            self::assertSame('rollback controlled delivered Attempt fixture', $exception->getMessage());
        }
        try {
            DB::transaction(function () use ($notice): void {
                $route = new ProviderRouteSelectionCandidate(CanonicalIdentifier::generate(), ProviderChannel::Email,
                    RecoveryNoticePurposeContract::PURPOSE, $notice->principal->contextKind,
                    $notice->principal->contextId, 1, 1, CanonicalIdentifier::generate(), 1, 'fixture.route', 1);
                $admission = new class implements RecoveryNoticeDispatchAdmission
                {
                    public function assertCurrent(RecoveryNoticeIntent $intent,
                        ProviderRouteSelectionCandidate $route): void {}
                };
                $ledger = new RecoveryNoticeAttemptLedger($admission, app(RecoveryNoticeProviderOutcomeAuditor::class));
                $cancelled = $ledger->prepare($notice, $route);
                $ledger->cancelPrepared($cancelled, 'dispatch_cutoff');
                self::assertSame(RecoveryNoticeAttemptState::Cancelled->value,
                    DB::table('recovery_notice_delivery_attempts')->where('id', $cancelled->value)->value('state'));
                self::assertSame(RecoveryNoticeAttemptOutcome::NotDispatched->value,
                    DB::table('recovery_notice_delivery_attempts')->where('id', $cancelled->value)->value('outcome'));
                self::assertSame('dispatch_cutoff', DB::table('recovery_notice_delivery_attempt_history')
                    ->where('attempt_id', $cancelled->value)->orderByDesc('sequence')->value('reason'));

                $replacement = $ledger->prepare($notice, $route);
                self::assertNotSame($cancelled->value, $replacement->value);
                try {
                    $ledger->beginDispatch($notice, $cancelled, $route);
                    self::fail('A cancelled Recovery Notice Attempt became dispatchable.');
                } catch (InvalidArgumentException $exception) {
                    self::assertSame('Recovery Notice Attempt is unavailable.', $exception->getMessage());
                }
                throw new \RuntimeException('rollback controlled cancelled Attempt fixture');
            });
            self::fail('The controlled cancelled Attempt fixture did not roll back.');
        } catch (\RuntimeException $exception) {
            self::assertSame('rollback controlled cancelled Attempt fixture', $exception->getMessage());
        }
        $this->deny(fn () => (new RecoveryNoticeIntentResolver)->resolve(CanonicalIdentifier::fromString($intent->id), $actor->account));
        self::assertSame(0, DB::table('execution_attempts')->where('operation', RecoveryNoticePurposeContract::NOT_DISPATCHED_EVENT)->count());
        // A successful administrative recovery cannot produce an unverified
        // Email account: account-state policy and user_identity_shape enforce
        // that invariant. The resolver's defensive no-destination audit path
        // is therefore not fabricated here; eligibility denial is covered by
        // the focused purpose-contract test.
        try {
            DB::transaction(fn () => DB::table('user_masters')->where('id', $target->value)->update([
                'email_verified' => false,
                'email_login_enabled' => false,
            ]));
            self::fail('A successfully recovered account became unverified without a lifecycle transition.');
        } catch (QueryException) {
            $this->assertDatabaseHas('user_masters', [
                'id' => $target->value,
                'state' => 'Suspended',
                'email_verified' => true,
            ]);
        }
        $noticeReplay = (new RecoveryNoticeIntentResolver)->resolve(CanonicalIdentifier::fromString($intent->id), $target);
        self::assertSame($intent->id, $noticeReplay->idempotencyKey);
        self::assertSame(0, DB::table('execution_attempts')->where('operation', RecoveryNoticePurposeContract::NOT_DISPATCHED_EVENT)->count());
        $resolver = new RecoveryNoticeIntentResolver;
        try {
            app(RecoveryNoticeAttemptPreparation::class)->prepare(CanonicalIdentifier::fromString($intent->id), $target);
            self::fail('A Recovery Notice candidate resolved without an eligible qualified route.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Recovery notice intent or qualified route is unavailable.', $exception->getMessage());
        }
        $routeFailure = DB::table('execution_attempts')
            ->where('owner', 'security')->where('operation', RecoveryNoticePurposeContract::NOT_DISPATCHED_EVENT)
            ->where('context_key', $target->value)->where('request_key', $intent->id)->sole();
        self::assertSame('committed', $routeFailure->status);
        self::assertSame($intent->id, $routeFailure->outcome_key);
        $routeFailureAudit = DB::table('mandatory_audit')->where('attempt_id', $routeFailure->id)->sole();
        self::assertEquals([
            'account' => $target->value,
            'intent' => $intent->id,
            'purpose' => RecoveryNoticePurposeContract::PURPOSE,
            'result' => 'not_dispatched',
            'reason' => 'qualified_route_unavailable',
        ], json_decode($routeFailureAudit->facts, true));
        $this->assertDatabaseHas('durable_outbox', [
            'attempt_id' => $routeFailure->id,
            'owner' => 'security',
            'event' => RecoveryNoticePurposeContract::NOT_DISPATCHED_EVENT,
        ]);
        $routeFailureOutbox = DB::table('durable_outbox')->where('attempt_id', $routeFailure->id)->sole();
        self::assertEquals(['account' => $target->value, 'intent' => $intent->id], json_decode($routeFailureOutbox->payload, true));
        $deliveryOutcome = DB::table('recovery_notice_delivery_outcomes')->where('intent_id', $intent->id)->sole();
        self::assertSame($target->value, $deliveryOutcome->account_id);
        self::assertSame($routeFailure->id, $deliveryOutcome->attempt_id);
        self::assertSame(RecoveryNoticePurposeContract::PURPOSE, $deliveryOutcome->purpose);
        self::assertSame(RecoveryNoticePurposeContract::CHANNEL, $deliveryOutcome->channel);
        self::assertSame('not_dispatched', $deliveryOutcome->result);
        self::assertSame('qualified_route_unavailable', $deliveryOutcome->reason);
        $suppressedDelivery = DB::table('recovery_notice_deliveries')->where('intent_id', $intent->id)->sole();
        self::assertSame($delivery->id, $suppressedDelivery->id);
        self::assertSame('suppressed', $suppressedDelivery->state);
        self::assertSame('qualified_route_unavailable', $suppressedDelivery->suppression_reason);
        self::assertEquals([
            ['sequence' => 1, 'from_state' => null, 'to_state' => 'pending', 'reason' => 'intent_created'],
            ['sequence' => 2, 'from_state' => 'pending', 'to_state' => 'suppressed', 'reason' => 'qualified_route_unavailable'],
        ], DB::table('recovery_notice_delivery_history')->where('delivery_id', $delivery->id)
            ->orderBy('sequence')->get(['sequence', 'from_state', 'to_state', 'reason'])->map(fn ($row): array => (array) $row)->all());
        self::assertStringNotContainsString((string) DB::table('user_masters')->where('id', $target->value)->value('email'),
            (string) $routeFailureAudit->facts.$routeFailureOutbox->payload.json_encode((array) $deliveryOutcome).json_encode((array) $suppressedDelivery));
        try {
            $resolver->resolveWithEligibleRoute(CanonicalIdentifier::fromString($intent->id), $target);
            self::fail('A previously non-dispatched Recovery Notice was automatically re-admitted.');
        } catch (InvalidArgumentException) {
            self::assertSame(1, DB::table('execution_attempts')
                ->where('operation', RecoveryNoticePurposeContract::NOT_DISPATCHED_EVENT)->count());
            self::assertSame(1, DB::table('mandatory_audit')->where('event', RecoveryNoticePurposeContract::NOT_DISPATCHED_EVENT)->count());
            self::assertSame(1, DB::table('durable_outbox')->where('event', RecoveryNoticePurposeContract::NOT_DISPATCHED_EVENT)->count());
            self::assertSame(1, DB::table('recovery_notice_delivery_outcomes')->where('intent_id', $intent->id)->count());
            self::assertSame(1, DB::table('recovery_notice_deliveries')->where('intent_id', $intent->id)
                ->where('state', 'suppressed')->count());
            self::assertSame(2, DB::table('recovery_notice_delivery_history')->where('delivery_id', $delivery->id)->count());
        }
        try {
            DB::transaction(fn () => DB::table('recovery_notice_delivery_outcomes')->where('intent_id', $intent->id)
                ->update(['reason' => 'eligible_email_unavailable']));
            self::fail('Recovery Notice delivery outcome mutation was accepted.');
        } catch (QueryException) {
            $this->assertDatabaseHas('recovery_notice_delivery_outcomes', [
                'intent_id' => $intent->id, 'result' => 'not_dispatched', 'reason' => 'qualified_route_unavailable',
            ]);
        }
        try {
            DB::transaction(fn () => DB::table('recovery_notice_deliveries')->where('intent_id', $intent->id)
                ->update(['account_id' => $actor->account->value]));
            self::fail('Recovery Notice Delivery account binding was mutable.');
        } catch (QueryException) {
            $this->assertDatabaseHas('recovery_notice_deliveries', [
                'intent_id' => $intent->id,
                'account_id' => $target->value,
                'state' => 'suppressed',
            ]);
        }
        try {
            DB::transaction(fn () => DB::table('recovery_notice_delivery_history')->where('delivery_id', $delivery->id)
                ->delete());
            self::fail('Recovery Notice Delivery history mutation was accepted.');
        } catch (QueryException) {
            self::assertSame(2, DB::table('recovery_notice_delivery_history')->where('delivery_id', $delivery->id)->count());
        }
        try {
            DB::transaction(fn () => DB::table('recovery_notice_deliveries')->where('intent_id', $intent->id)
                ->update(['state' => 'pending', 'suppression_reason' => null]));
            self::fail('Suppressed Recovery Notice Delivery was reopened.');
        } catch (QueryException) {
            $this->assertDatabaseHas('recovery_notice_deliveries', [
                'intent_id' => $intent->id,
                'state' => 'suppressed',
                'suppression_reason' => 'qualified_route_unavailable',
            ]);
        }
        DB::transaction(function () use ($events, $target, $flow): void {
            SecurityChangeFence::acquire();
            $events->completed($target, $flow, AdministrativeRecoveryPurpose::Password);
        });
        self::assertSame(1, DB::table('required_recovery_communication_intents')->where('recovery_flow_id', $flow->value)->count());
        try {
            DB::transaction(fn () => DB::table('required_recovery_communication_intents')->where('id', $intent->id)
                ->update(['recovery_purpose' => AdministrativeRecoveryPurpose::Combined->value]));
            self::fail('Recovery communication intent mutation was accepted.');
        } catch (QueryException) {
            self::assertDatabaseHas('required_recovery_communication_intents', [
                'id' => $intent->id, 'account_id' => $target->value, 'recovery_flow_id' => $flow->value,
                'recovery_purpose' => AdministrativeRecoveryPurpose::Password->value,
            ]);
        }
        $this->deny(fn () => $execute($id));

        [$ordinary] = $this->account($owner);
        $direct = new RecoveryCommand($ordinary->account, $owner, 2, 1, AdministrativeRecoveryPurpose::Password, 'New target');
        $directKey = hash('sha256', 'direct-recovery');
        $start = fn (bool $retry = false) => $gateway->execute($actor, $session, self::SECRET, $proof, $direct, $directKey, controlledRetry: $retry);
        $this->approvalDenied(fn () => $start(true));
        $unknown = new class implements AdministrativePathGuard
        {
            public function assertPreserved(): void
            {
                throw new UncertainExecution;
            }
        };
        $uncertain = new RecoveryGateway($this->evaluator, $proofs, $unknown, $events, $this->sessionLedger, new ExecutionTransaction($registry));
        $this->approvalDenied(fn () => $uncertain->execute($actor, $session, self::SECRET, $proof, $direct, $directKey));
        $attempt = DB::table('execution_attempts')->where('owner', 'Approval')->where('request_key', $directKey)->sole();
        self::assertSame('uncertain', $attempt->status);

        $this->approvalDenied(fn () => $start(true));
        self::assertSame('no_success', $gateway->reconcileDirect($actor, $session, self::SECRET, $proof, $direct, $directKey)->outcome);
        self::assertDatabaseHas('execution_attempts', ['id' => $attempt->id, 'status' => 'uncertain', 'retry_count' => 0]);
        self::assertSame('no_success', $gateway->reconcileDirect($actor, $session, self::SECRET, $proof, $direct, $directKey, true)->outcome);
        self::assertDatabaseHas('execution_attempts', ['id' => $attempt->id, 'status' => 'aborted', 'retry_count' => 0]);
        $this->deny(fn () => $start());
        $first = $start(true);
        self::assertDatabaseHas('execution_attempts', ['id' => $attempt->id, 'status' => 'committed', 'retry_count' => 1]);
        self::assertIsString($first['temporary']);
        self::assertEquals(['id' => $first['id'], 'temporary' => null], $start());
        $this->deny(fn () => $gateway->execute($actor, $session, self::SECRET, $proof, $direct, hash('sha256', 'stale-recovery')));

        $recoveryFlow = $flow;
        self::assertTrue($events->exists($target, $recoveryFlow, AdministrativeRecoveryPurpose::Password));
        $startAttempt = DB::table('execution_attempts')->where('owner', 'security')->where('operation', 'security.recovery_initiated')
            ->where('context_key', $target->value)->where('request_key', $flow->value)->first();
        self::assertNotNull($startAttempt);
        $startAudit = DB::table('mandatory_audit')->where('attempt_id', $startAttempt->id)->first();
        self::assertNotNull($startAudit);
        $startAuditFacts = is_string($startAudit->facts) ? json_decode($startAudit->facts, true) : (array) $startAudit->facts;
        self::assertIsArray($startAuditFacts);
        DB::table('mandatory_audit')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'attempt_id' => $startAttempt->id,
            'owner' => $startAudit->owner,
            'event' => $startAudit->event,
            'actor_key' => $startAudit->actor_key,
            'context_key' => $startAudit->context_key,
            'facts' => json_encode(['account' => $target->value, 'flow' => $flow->value, 'purpose' => AdministrativeRecoveryPurpose::Combined->value,
                'approval_attempt' => $startAuditFacts['approval_attempt'] ?? null], JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
        ]);
        self::assertFalse($events->exists($target, $recoveryFlow, AdministrativeRecoveryPurpose::Password));

        [$malformedTarget] = $this->account($owner);
        $malformedDirect = new RecoveryCommand($malformedTarget->account, $owner, 2, 1, AdministrativeRecoveryPurpose::Password, 'Malformed evidence target');
        $malformedKey = hash('sha256', 'malformed-recovery-evidence');
        $this->approvalDenied(fn () => $uncertain->execute($actor, $session, self::SECRET, $proof, $malformedDirect, $malformedKey));
        $malformedAttempt = DB::table('execution_attempts')->where('owner', 'Approval')->where('request_key', $malformedKey)->sole();
        $malformedAuditAttempt = DB::table('execution_attempts')->where('owner', 'security')
            ->where('operation', 'security.recovery_initiated')->where('context_key', $target->value)
            ->where('request_key', $flow->value)->sole();
        DB::table('mandatory_audit')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'attempt_id' => $malformedAuditAttempt->id,
            'owner' => 'security',
            'event' => 'security.recovery_initiated',
            'actor_key' => $actor->account->value,
            'context_key' => $target->value,
            'facts' => json_encode(['account' => $malformedTarget->account->value, 'flow' => 'not-a-canonical-id',
                'purpose' => AdministrativeRecoveryPurpose::Password->value,
                'approval_attempt' => $malformedAttempt->id], JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
        ]);
        self::assertSame('unauthorized_mutation', $gateway->reconcileDirect(
            $actor, $session, self::SECRET, $proof, $malformedDirect, $malformedKey
        )->outcome);

    }

    private function recoveryCredentials(RestrictedProofs $proofs): CredentialService
    {
        return new CredentialService(new class implements BreachChecker
        {
            public function isBreached(string $password): bool
            {
                return false;
            }
        }, $proofs, new class implements PasswordPolicyResolver
        {
            public function passwordPolicy(CanonicalIdentifier $scope, bool $protectedOwner = false): PasswordPolicy
            {
                return new PasswordPolicy(minimum: 8, protectedOwner: $protectedOwner);
            }
        });
    }

    /** @return array<string, array{AdministrativeRecoveryPurpose, string}> */
    public static function recoveryCases(): array
    {
        return [
            'authenticator alone' => [AdministrativeRecoveryPurpose::Authenticator, 'complete'],
            'password then authenticator' => [AdministrativeRecoveryPurpose::Combined, 'complete'],
            'expired independent approval' => [AdministrativeRecoveryPurpose::Authenticator, 'expired'],
            'policy withdrawn' => [AdministrativeRecoveryPurpose::Combined, 'invalidated'],
            'unknown outcome' => [AdministrativeRecoveryPurpose::Combined, 'uncertain'],
        ];
    }

    public function test_recovery_notice_attempt_preparation_serializes_concurrent_admission(): void
    {
        $owner = $this->business('organization');
        [$target] = $this->account($owner);
        $flow = CanonicalIdentifier::generate();
        DB::table('restricted_security_flows')->insert([
            'id' => $flow->value, 'user_id' => $target->account->value, 'purpose' => 'credential-recovery',
            'context_kind' => 'customer', 'business_id' => $owner->id->value, 'secret_verifier' => hash('sha256', 'fixture-recovery-secret'),
            'mode' => AdministrativeRecoveryPurpose::Password->value, 'otp_verified' => true, 'temporary_verified' => true,
            'temporary_verifier' => hash('sha256', 'fixture-temporary-secret'), 'expires_at' => now()->addMinutes(5),
            'ended_at' => now(), 'created_at' => now(), 'credential_generation' => 1, 'failures' => 0,
        ]);
        $events = new EventRegistry;
        SecurityEventContracts::register($events);
        $execution = new ExecutionTransaction($events);
        $payload = ['account' => $target->account->value, 'flow' => $flow->value,
            'purpose' => AdministrativeRecoveryPurpose::Password->value];
        $execution->execute('security', RecoveryNoticePurposeContract::SOURCE_EVENT, $target->account->value, $flow->value,
            hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)), $target->account->value,
            function (string $attempt) use ($execution, $payload, $flow): ExecutionOutcome {
                $execution->recordEvent($attempt, RecoveryNoticePurposeContract::SOURCE_EVENT, 'security', $payload);

                return new ExecutionOutcome($flow->value, $payload);
            });
        $outbox = DB::table('durable_outbox')->where('event', RecoveryNoticePurposeContract::SOURCE_EVENT)
            ->where('payload->flow', $flow->value)->sole();
        $intentId = CanonicalIdentifier::generate();
        DB::table('required_recovery_communication_intents')->insert([
            'id' => $intentId->value, 'outbox_event_id' => $outbox->id, 'account_id' => $target->account->value,
            'recovery_flow_id' => $flow->value, 'recovery_purpose' => AdministrativeRecoveryPurpose::Password->value,
            'message_purpose' => RecoveryNoticePurposeContract::PURPOSE, 'recorded_at' => now(),
        ]);
        DB::transaction(function () use ($intentId, $target): void {
            app(RecoveryNoticeDeliveryLedger::class)->materializePending($intentId, $target->account);
        });
        $message = DB::table('communication_messages')->where('intent_id', $intentId->value)->sole();
        self::assertSame(RecoveryNoticePurposeContract::IDENTITY, $message->template_identity);
        self::assertSame(RecoveryNoticePurposeContract::VERSION, $message->template_version);
        self::assertSame(hash('sha256', RecoveryNoticePurposeContract::CONTENT), $message->content_hash);
        self::assertSame($message->id, DB::table('recovery_notice_deliveries')->where('intent_id', $intentId->value)
            ->value('message_id'));
        try {
            DB::transaction(function () use ($message): void {
                DB::table('communication_messages')->where('id', $message->id)->update(['template_version' => 2]);
            });
            self::fail('An immutable Message contract snapshot was mutated.');
        } catch (QueryException) {
            self::addToAssertionCount(1);
        }
        $notice = (new RecoveryNoticeIntentResolver)->resolve($intentId, $target->account);
        $route = new ProviderRouteSelectionCandidate(CanonicalIdentifier::generate(), ProviderChannel::Email,
            RecoveryNoticePurposeContract::PURPOSE, $notice->principal->contextKind, $notice->principal->contextId,
            1, 1, CanonicalIdentifier::generate(), 1, 'fixture.route', 1);

        // The workers need the committed recovery intent and Pending Delivery. No provider adapter is invoked.
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }
        $database = config('database.connections.pgsql');
        $barrier = sys_get_temp_dir().'/recovery-notice-concurrency-'.bin2hex(random_bytes(8));
        self::assertTrue(mkdir($barrier, 0700));
        $worker = static function (string $label, bool $hold) use ($database, $barrier, $notice, $route): array {
            $environment = array_merge(getenv() ?: [], [
                'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_HOST' => (string) $database['host'],
                'DB_PORT' => (string) $database['port'], 'DB_DATABASE' => (string) $database['database'],
                'DB_USERNAME' => (string) $database['username'], 'DB_PASSWORD' => (string) $database['password'],
                'CBMS_TEST_DB_MODE' => 'fixture', 'CBMS_RECOVERY_NOTICE_INTENT' => $notice->intentId,
                'CBMS_RECOVERY_NOTICE_ACCOUNT' => $notice->accountId, 'CBMS_RECOVERY_NOTICE_ROUTE' => $route->route->value,
                'CBMS_RECOVERY_NOTICE_CONTEXT_KIND' => $route->contextKind, 'CBMS_RECOVERY_NOTICE_CONTEXT_ID' => $route->contextId->value,
                'CBMS_RECOVERY_NOTICE_CONNECTION' => $route->connectionId?->value ?? '',
                'CBMS_RECOVERY_NOTICE_LABEL' => $label, 'CBMS_RECOVERY_NOTICE_HOLD' => $hold ? '1' : '0',
                'CBMS_RECOVERY_NOTICE_BARRIER' => $barrier,
            ]);
            $pipes = [];
            $process = proc_open([PHP_BINARY, __DIR__.'/../Support/recovery-notice-attempt-concurrency-worker.php'],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2), $environment);
            if (! is_resource($process)) {
                throw new RuntimeException('Recovery Notice concurrency worker failed to start.');
            }
            fclose($pipes[0]);

            return [$process, $pipes];
        };
        $workers = [];
        try {
            $workers['first'] = $worker('first', true);
            $deadline = microtime(true) + 15;
            while (! is_file($barrier.'/prepared-first')) {
                if (microtime(true) >= $deadline) {
                    throw new RuntimeException('First Recovery Notice worker did not prepare its Attempt.');
                }
                usleep(10_000);
            }
            $workers['second'] = $worker('second', false);
            $deadline = microtime(true) + 15;
            while (! is_file($barrier.'/pid-second')) {
                if (microtime(true) >= $deadline) {
                    throw new RuntimeException('Second Recovery Notice worker did not connect.');
                }
                usleep(10_000);
            }
            $pid = (int) file_get_contents($barrier.'/pid-second');
            $deadline = microtime(true) + 15;
            do {
                $waiting = DB::selectOne('SELECT EXISTS (SELECT 1 FROM pg_locks WHERE pid = ? AND NOT granted) AS waiting', [$pid]);
                if ($waiting !== null && in_array($waiting->waiting, [true, 't', 1, '1'], true)) {
                    break;
                }
                usleep(10_000);
            } while (microtime(true) < $deadline);
            self::assertNotNull($waiting);
            self::assertContains($waiting->waiting, [true, 't', 1, '1']);
            file_put_contents($barrier.'/release-first', 'go', LOCK_EX);
            foreach ($workers as $label => [$process, $pipes]) {
                $finishedBy = microtime(true) + 15;
                do {
                    $status = proc_get_status($process);
                    if (! $status['running']) {
                        break;
                    }
                    usleep(10_000);
                } while (microtime(true) < $finishedBy);
                self::assertFalse($status['running'], "Recovery Notice worker {$label} did not finish.");
                $stdout = stream_get_contents($pipes[1]);
                $stderr = stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                self::assertSame(0, $status['exitcode'], trim((string) $stderr.' '.(string) $stdout));
                proc_close($process);
                self::assertFileExists($barrier.'/result-'.$label);
            }
            self::assertSame('prepared:1', trim((string) file_get_contents($barrier.'/result-first')));
            self::assertSame('denied', trim((string) file_get_contents($barrier.'/result-second')));
            $attempt = DB::table('recovery_notice_delivery_attempts')->where('delivery_id', $notice->deliveryId)->sole();
            self::assertSame(RecoveryNoticeAttemptState::Prepared->value, $attempt->state);
            self::assertSame(1, DB::table('recovery_notice_delivery_attempt_history')->where('attempt_id', $attempt->id)->count());
            self::assertSame(RecoveryNoticeDeliveryState::Pending->value,
                DB::table('recovery_notice_deliveries')->where('id', $notice->deliveryId)->value('state'));
            self::assertSame(0, DB::table('mandatory_audit')->where('event', RecoveryNoticePurposeContract::PROVIDER_OUTCOME_EVENT)
                ->whereJsonContains('facts->attempt', $attempt->id)->count());
        } finally {
            file_put_contents($barrier.'/release-first', 'go', LOCK_EX);
            foreach ($workers as [$process, $pipes]) {
                foreach ([1, 2] as $pipe) {
                    if (is_resource($pipes[$pipe])) {
                        fclose($pipes[$pipe]);
                    }
                }
                if (is_resource($process)) {
                    proc_terminate($process);
                    proc_close($process);
                }
            }
            foreach (glob($barrier.'/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($barrier);
        }
    }

    #[DataProvider('recoveryCases')]
    public function test_authenticated_recovery_preserves_purpose_and_terminal_boundaries(AdministrativeRecoveryPurpose $purpose, string $scenario): void
    {
        $this->freezeTime();
        [, $root] = $this->policyRoot();
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner);
        [$reviewer, $reviewSession] = $this->account($owner);
        [$subject, $oldSession] = $this->account($owner, mfa: true);
        $target = $subject->account;
        $proof = new SessionAdministrationProof('recovery-operator-fixture', null);
        $reviewProof = new SessionAdministrationProof('recovery-review-fixture', null);
        $oldPassword = 'original-target-password';
        foreach ([[$actor, $proof->password], [$reviewer, $reviewProof->password], [$subject, $oldPassword]] as [$user, $password]) {
            $this->scopeRow($user, $owner, 'Self');
            DB::table('credential_identities')->where('user_id', $user->account->value)->update([
                'password_hash' => password_hash($password, PASSWORD_BCRYPT, ['cost' => 4]), 'established_at' => now(),
            ]);
        }
        $oldSeed = random_bytes(20);
        DB::table('totp_authenticators')->insert([
            'user_id' => $target->value, 'encrypted_secret' => Crypt::encryptString($oldSeed), 'enrolled_at' => now(),
        ]);
        $this->grant($actor, 'accounts.recover');
        $this->grant($reviewer, 'accounts.review_recovery');
        $proofs = new RestrictedProofs($this->verifier, new DeliveredOtp($this->verifier));
        $registry = new EventRegistry;
        $events = new RecoveryEvents($registry);
        $readiness = new class implements AdministrativePathReadiness
        {
            public function mandatoryMfa(CanonicalIdentifier $account): bool
            {
                return true;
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
        $guard = new AdministrativeLockout($this->evaluator, $readiness, $this);
        $gateway = new RecoveryGateway($this->evaluator, $proofs, $guard, $events, $this->sessionLedger, new ExecutionTransaction($registry));
        $command = new RecoveryCommand($target, $owner, 2, 1, $purpose, 'Replace lost authenticator');
        $key = hash('sha256', $target->value);
        $this->deny(fn () => $gateway->execute($actor, $session, self::SECRET, $proof,
            new RecoveryCommand($root->account, $owner, 2, 1, $purpose, 'Ordinary gateway cannot recover protected account'), $key));
        $rule = new ApprovalPolicy(CanonicalIdentifier::generate()->value, $owner->id->value, $owner->type,
            $owner->id->value, ApprovalPolicySource::BUSINESS, null, 'accounts.recover', ['target' => $target->value],
            [new ApprovalCondition('recovery_purpose', ApprovalConditionType::ENUM, ApprovalConditionOperator::EQUALS, $purpose->value)],
            [new ApprovalStage('recovery-review', 0, 1, [['kind' => 'user', 'reference' => $reviewer->account->value]])],
            1, ApprovalPolicyState::ACTIVE, $actor->account->value);
        $store = new ApprovalPolicyStore;
        $store->create($rule, $actor->account->value, 'Review exact purpose');
        $this->approvalDenied(fn () => $gateway->execute($actor, $session, self::SECRET, $proof, $command, $key));
        $id = $gateway->submit($actor, $session, self::SECRET, $proof, $command, $key,
            CarbonImmutable::now()->subSecond(), CarbonImmutable::now()->addMinute())->requestId;
        self::assertNotNull($id);
        self::assertSame(ApprovalRequestState::APPROVED, $gateway->decide($reviewer, $reviewSession, self::SECRET,
            $reviewProof, $command, $id, ApprovalDecision::APPROVE));
        $execute = fn (RecoveryGateway $entry) => $entry->execute($actor, $session, self::SECRET, $proof, $command, $key, $id);
        if ($scenario !== 'complete') {
            if ($scenario === 'expired') {
                $this->travel(61)->seconds();
            } elseif ($scenario === 'invalidated') {
                $store->transition($rule->id, ApprovalPolicyState::INACTIVE, $actor->account->value, 'Remove recovery policy');
            } else {
                $unknown = new class implements AdministrativePathGuard
                {
                    public function assertPreserved(): void
                    {
                        throw new UncertainExecution;
                    }
                };
                $uncertain = new RecoveryGateway($this->evaluator, $proofs, $unknown, $events, $this->sessionLedger, new ExecutionTransaction($registry));
                $this->approvalDenied(fn () => $execute($uncertain));
                $this->approvalDenied(fn () => $gateway->reconcile($actor, $session, self::SECRET, $reviewProof, $command, $id));
                self::assertSame('uncertain', $gateway->reconcile($actor, $session, self::SECRET, $proof, $command, $id)->outcome);
                $other = new RecoveryCommand($target, $owner, 2, 1, AdministrativeRecoveryPurpose::Password, 'Overlapping effects');
                $this->approvalDenied(fn () => $gateway->execute($actor, $session, self::SECRET, $proof, $other, hash('sha256', 'overlap')));
            }
            $this->approvalDenied(fn () => $execute($gateway));
            self::assertDatabaseHas('approval_requests', ['id' => $id, ($scenario === 'uncertain' ? 'execution_control' : 'state') => $scenario]);
            self::assertDatabaseHas('normal_sessions', ['id' => $oldSession->value, 'state' => 'Active']);
            self::assertDatabaseHas('credential_identities', ['user_id' => $target->value, 'generation' => 1, 'user_activation_generation' => 1]);
            self::assertDatabaseHas('totp_authenticators', ['user_id' => $target->value]);
            self::assertDatabaseMissing('restricted_security_flows', ['user_id' => $target->value]);

            if ($scenario === 'uncertain') {
                self::assertSame('no_success', $gateway->reconcile($actor, $session, self::SECRET, $proof, $command, $id, true)->outcome);
                $this->approvalDenied(fn () => $execute($gateway));
                $retried = $gateway->execute($actor, $session, self::SECRET, $proof, $command, $key, $id, true);
                self::assertIsString($retried['temporary']);
                self::assertNull($execute($gateway)['temporary']);
                self::assertDatabaseHas('execution_attempts', ['request_key' => $key, 'status' => 'committed', 'retry_count' => 1]);
            }

            return;
        }

        $handover = $execute($gateway);
        $flow = $handover['id'];
        self::assertIsString($handover['temporary']);
        self::assertEquals(['id' => $flow, 'temporary' => null], $execute($gateway));
        self::assertDatabaseMissing('totp_authenticators', ['user_id' => $target->value]);
        self::assertDatabaseHas('credential_identities', ['user_id' => $target->value, 'generation' => 2,
            'user_activation_generation' => 2, 'mfa_reenrollment_required' => true]);
        self::assertDatabaseHas('normal_sessions', ['id' => $oldSession->value, 'state' => 'Revoked']);
        $totp = new TotpAuthenticator($proofs, $this->verifier);
        $prove = fn (?string $password) => $proofs->proveAdministrativeRecovery($target, $flow, $handover['temporary'], $password, null, $totp);
        if ($purpose === AdministrativeRecoveryPurpose::Authenticator) {
            self::assertNull($prove('incorrect'));
        }
        $restricted = $prove($purpose->resetsPassword() ? null : $oldPassword);
        self::assertIsString($restricted);
        $this->deny(fn () => $prove($oldPassword));
        $prepare = fn () => $totp->prepareRecoveryEnrollment($target, $flow, $restricted);
        if ($purpose->resetsPassword()) {
            $this->deny($prepare);
            $this->recoveryCredentials($proofs)->recoverAdministrativePassword($target, $flow, $restricted, 'Replaced-credential-439', $events);
            self::assertDatabaseHas('credential_identities', ['user_id' => $target->value, 'generation' => 3, 'mfa_reenrollment_required' => true]);
        } else {
            $hash = DB::table('credential_identities')->where('user_id', $target->value)->value('password_hash');
            self::assertIsString($hash);
            self::assertTrue(password_verify($oldPassword, $hash));
        }
        $completed = fn () => DB::table('durable_outbox')->where('event', 'security.recovery_completed')->where('payload->flow', $flow->value)->count();
        self::assertSame(0, $completed());
        $seed = $prepare();
        self::assertNotSame($oldSeed, $seed);
        $this->deny($prepare);
        $digest = hash_hmac('sha1', pack('J', intdiv(now()->getTimestamp(), 30)), $seed, true);
        $parts = unpack('Ncode', substr($digest, ord(substr($digest, -1)) & 15, 4));
        self::assertIsArray($parts);
        $code = sprintf('%06d', ($parts['code'] & 0x7FFFFFFF) % 1000000);
        $totp->enrollRecoveredAuthenticator($target, $flow, $restricted, $seed, $code, $events);
        self::assertSame(1, $completed());
        self::assertDatabaseHas('credential_identities', ['user_id' => $target->value, 'mfa_reenrollment_required' => false]);
        self::assertDatabaseHas('user_masters', ['id' => $target->value, 'state' => 'Active', 'version' => 2]);
        self::assertDatabaseHas('authenticator_history', ['flow_id' => $flow->value, 'event' => 'Authenticator recovered']);
        $this->deny($prepare);
        foreach (['durable_outbox' => 'payload', 'mandatory_audit' => 'facts', 'approval_requests' => 'frozen_payload'] as $table => $column) {
            $stored = DB::table($table)->pluck($column)->implode('');
            foreach ([$handover['temporary'], $restricted, base64_encode($seed), bin2hex($seed)] as $sensitive) {
                self::assertStringNotContainsString($sensitive, $stored);
            }
        }
    }

    public function test_recovery_requires_exact_jurisdiction_and_complete_scope(): void
    {
        $main = $this->portal();
        $provider = $this->business('provider');
        $organization = $this->business('organization', provider: $provider);
        $unit = $this->business('shop', $organization);
        [$root, $rootSession] = $this->account($main, mfa: true);
        $this->installRoot($main, $root);
        [$central, $centralSession] = $this->account($main);
        [$local, $localSession] = $this->account($organization);
        [$providerActor, $providerSession] = $this->account($provider);
        [$subject] = $this->account($organization);
        $pending = $this->pendingAccount($organization, designate: false);
        $recover = fn (TrustedContext $actor, CanonicalIdentifier $session, CanonicalIdentifier $target) => $this->evaluator
            ->accountRecovery($actor, $session, self::SECRET, $target);

        $this->deny(fn () => $recover($central, $centralSession, $root->account));
        self::assertNotNull($recover($root, $rootSession, $subject->account));
        $this->scopeRow($local, $organization, 'Self');
        $this->deny(fn () => $recover($local, $localSession, $subject->account));
        $this->grant($local, 'accounts.recover');
        self::assertNull($recover($local, $localSession, $subject->account));
        $this->deny(fn () => $recover($local, $localSession, $local->account));
        $this->deny(fn () => $recover($local, $localSession, $pending));
        $this->deny(fn () => $this->evaluator->business($local, $localSession, self::SECRET, 'accounts.recover', $organization->id));

        $this->associate($subject, $unit);
        $this->deny(fn () => $recover($local, $localSession, $subject->account));
        $this->associate($local, $unit);
        $this->scopeRow($local, $unit, 'Selected');
        self::assertNull($recover($local, $localSession, $subject->account));

        $this->grant($providerActor, 'accounts.recover');
        $this->scopeRow($providerActor, $organization, 'Selected');
        $this->deny(fn () => $recover($providerActor, $providerSession, $subject->account));

        DB::table('administrative_designations')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'context_kind' => 'customer',
            'business_id' => $organization->id->value, 'account_id' => $subject->account->value, 'created_at' => now(),
        ]);
        $this->deny(fn () => $recover($local, $localSession, $subject->account));
        $this->grant($central, 'accounts.recover');
        $this->scopeRow($central, $organization, 'Selected');
        $this->deny(fn () => $recover($central, $centralSession, $subject->account));
        $this->scopeRow($central, $unit, 'Selected');
        self::assertNull($recover($central, $centralSession, $subject->account));
    }

    public function test_main_creation_writes_exact_provider_designation_and_new_unit_customer_without_activation(): void
    {
        [$main, $root, $rootSession] = $this->policyRoot();
        [$actor, $session] = $this->account($main);
        $this->scopeRow($actor, $main, 'Self');
        $creator = TrustedContext::fromVerifiedFacts($actor->account, $actor->account, 'main', $main->id, 'provisioning');
        $proof = new SessionAdministrationProof('fixture-main-creation', null);
        DB::table('credential_identities')->where('user_id', $actor->account->value)->update([
            'password_hash' => password_hash($proof->password, PASSWORD_BCRYPT, ['cost' => 4]), 'established_at' => now(),
        ]);
        $templates = new RoleTemplates($this->catalogue, $this);
        $participants = new CreationCapacityFixture;
        $participants->enableConversion();
        DB::table('capacity_pools')->insert(['pool_key' => 'fixture-first-account', 'limit_value' => 2, 'version' => 1]);
        DB::table('capacity_pools')->insert(['pool_key' => 'fixture-combined-units', 'limit_value' => 1, 'version' => 1]);
        $execution = new ExecutionTransaction(new EventRegistry);
        $gateway = new AuthenticatedCreation($this->evaluator, $this->sessionLedger,
            new AtomicCreationContract(new DomainTransactionBoundary($execution), new StructuralRecordValidator, $participants,
                new EntityRoles($this->catalogue, $templates, $this)),
            new ApprovalService(new ApprovalPolicyResolver, $execution, new AttemptReconciler));
        $this->deny(fn () => new InitialAccount('invalid'));
        foreach ([BusinessKind::Provider, BusinessKind::Shop] as $kind) {
            $parent = $kind->isUnit() ? $this->business('organization') : null;
            $business = CanonicalIdentifier::generate();
            $email = $business->value.'@example.test';
            $writer = new InitialAccount(strtoupper($email));
            $profile = $templates->publishInitialProfile($main, $kind->value);
            $plan = new CreationPlan($business, $kind, $parent?->id, null, $profile, accountBinding: $writer->binding($business));
            $this->grant($actor, $plan->operation());
            $key = hash('sha256', $business->value);
            $write = fn (InitialAccount $initial) => $gateway->assemble($creator, $session, self::SECRET, $proof, $plan, $key, $key,
                fn (string $attempt) => $this->business($kind->value, $parent, active: false, id: $business)->id, $initial);
            if ($parent !== null) {
                $this->deny(fn () => $write($writer));
                $this->scopeRow($actor, $parent, 'Selected');
            }
            if ($kind === BusinessKind::Provider) {
                $this->deny(fn () => $write($writer));
                self::assertDatabaseMissing('business_entities', ['id' => $business->value]);
                self::assertDatabaseMissing('user_masters', ['email' => $email]);
                self::assertDatabaseMissing('capacity_allocations', ['subject_key' => $business->value]);
                $this->securityWriter()->execute($root, $rootSession, self::SECRET, $main, $this->initialSecurityPolicy(),
                    'initialize-security', $this->unusedConfigurationProof());
            }
            self::assertSame($business->value, $write($writer)->value);
            self::assertDatabaseHas('capacity_allocations', ['pool_key' => 'fixture-first-account',
                'subject_key' => $plan->accountBinding, 'state' => 'consumed']);
            $this->deny(fn () => $this->scope->resolve($business));
            if ($parent !== null) {
                self::assertDatabaseHas('capacity_allocations', ['pool_key' => 'fixture-combined-units',
                    'subject_key' => $business->value, 'state' => 'consumed']);
                $this->deny(fn () => app(ConfigurationInitialization::class)->assertDraftSetup($business));
                $this->deny(fn () => app(ConfigurationInitialization::class)->assertDraftSetup($parent->id));
            }
            $this->deny(fn () => $write(new InitialAccount('other@example.test')));
            self::assertSame($business->value, $write(new InitialAccount($email))->value);
            $account = DB::table('user_masters')->where('email', $email)->value('id');
            self::assertIsString($account);
            self::assertDatabaseHas('user_masters', ['id' => $account, 'state' => 'Pending Verification', 'email_verified' => false]);
            self::assertDatabaseHas('credential_identities', ['user_id' => $account, 'password_hash' => null]);
            self::assertDatabaseMissing('account_session_identities', ['user_id' => $account]);
            self::assertFalse(DB::table('mandatory_audit')->whereRaw('facts::text LIKE ?', ['%'.$email.'%'])->exists());
            if ($parent === null) {
                self::assertDatabaseHas('provider_account_bindings', ['provider_id' => $business->value, 'user_id' => $account]);
                self::assertDatabaseHas('administrative_designations', ['context_kind' => 'provider', 'business_id' => $business->value, 'account_id' => $account]);
            } else {
                self::assertDatabaseHas('customer_account_bindings', ['organization_id' => $parent->id->value, 'user_id' => $account]);
                self::assertDatabaseMissing('administrative_designations', ['account_id' => $account]);
                $association = DB::table('user_business_associations')->where('unit_id', $business->value)->where('user_id', $account)->value('id');
                self::assertIsString($association);
                self::assertDatabaseHas('user_business_association_history', ['association_id' => $association, 'version' => 1,
                    'actor_id' => $actor->account->value, 'actor_context_id' => $main->id->value, 'action' => 'establish']);
            }
        }
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    public function test_main_organization_creation_binds_direct_or_selected_provider_to_scope_review_and_replay(): void
    {
        [$main, $root, $rootSession] = $this->policyRoot();
        $this->securityWriter()->execute($root, $rootSession, self::SECRET, $main, $this->initialSecurityPolicy(),
            'initialize-security', $this->unusedConfigurationProof());
        [$actor, $session] = $this->account($main);
        $creator = TrustedContext::fromVerifiedFacts($actor->account, $actor->account, 'main', $main->id, 'provisioning');
        $proof = new SessionAdministrationProof('fixture-main-organization', null);
        DB::table('credential_identities')->where('user_id', $actor->account->value)->update([
            'password_hash' => password_hash($proof->password, PASSWORD_BCRYPT, ['cost' => 4]), 'established_at' => now(),
        ]);
        $this->scopeRow($actor, $main, 'Self');
        $this->grant($actor, 'organizations.provision');
        $templates = new RoleTemplates($this->catalogue, $this);
        $profile = $templates->publishInitialProfile($main, 'organization');
        $participants = new CreationCapacityFixture;
        $participants->enableConversion();
        DB::table('capacity_pools')->insert(['pool_key' => 'fixture-first-account', 'limit_value' => 2, 'version' => 1]);
        DB::table('capacity_pools')->insert(['pool_key' => 'fixture-provider-customer', 'limit_value' => 1, 'version' => 1]);
        $execution = new ExecutionTransaction(new EventRegistry);
        $gateway = new AuthenticatedCreation($this->evaluator, $this->sessionLedger,
            new AtomicCreationContract(new DomainTransactionBoundary($execution), new StructuralRecordValidator, $participants,
                new EntityRoles($this->catalogue, $templates, $this)),
            new ApprovalService(new ApprovalPolicyResolver, $execution, new AttemptReconciler));
        $provider = $this->business('provider');
        foreach ([null, $provider] as $selected) {
            $business = CanonicalIdentifier::generate();
            $email = $business->value.'@example.test';
            $writer = new InitialAccount($email);
            $key = hash('sha256', $business->value);
            $planFor = fn (?RoleOwner $owner) => new CreationPlan($business, BusinessKind::Organization, null, null,
                $profile, accountBinding: $writer->binding($business), selectedProvider: $owner?->id);
            $plan = $planFor($selected);
            $other = $selected === null ? $provider : null;
            $write = fn (CreationPlan $intent, ?RoleOwner $actual) => $gateway->assemble($creator, $session, self::SECRET,
                $proof, $intent, $key, $key,
                fn (string $attempt) => $this->business('organization', provider: $actual, active: false, id: $business)->id, $writer);
            if ($selected !== null) {
                $this->deny(fn () => $write($plan, $selected));
                $this->scopeRow($actor, $selected, 'Selected');
                self::assertFalse($plan->permitsCreator('provider', $selected->id));
                self::assertSame($selected->id->value, (new CreationIntent($plan, $key))->payload()['selected_provider']);
                $wrong = $this->business('organization');
                $this->deny(fn () => $write($planFor($wrong), $wrong));
            }
            self::assertNotSame($plan->binding($creator), $planFor($other)->binding($creator));
            self::assertNotSame((new CreationIntent($plan, $key))->payload(), (new CreationIntent($planFor($other), $key))->payload());
            $this->deny(fn () => $write($plan, $other));
            self::assertDatabaseMissing('business_entities', ['id' => $business->value]);
            self::assertDatabaseMissing('user_masters', ['email' => $email]);
            self::assertSame($business->value, $write($plan, $selected)->value);
            self::assertSame($business->value, $write($plan, $selected)->value);
            $this->deny(fn () => $write($planFor($other), $other));
            if ($selected !== null) {
                self::assertSame(1, DB::table('authorization_scope_mappings')->where('account_id', $actor->account->value)
                    ->where('target_id', $selected->id->value)->update(['ended_at' => now()]));
                $this->deny(fn () => $write($plan, $selected));
            }
            self::assertDatabaseHas('service_provider_relationships', ['organization_id' => $business->value,
                'provider_kind' => $selected === null ? 'main' : 'sub', 'sub_portal_id' => $selected?->id->value]);
            self::assertDatabaseHas('administrative_designations', ['business_id' => $business->value,
                'account_id' => DB::table('user_masters')->where('email', $email)->sole()->id, 'context_kind' => 'customer']);
        }
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    public function test_exact_parent_unit_provisioning_separates_local_management_and_reuses_only_its_customer(): void
    {
        $main = $this->portal();
        $parent = $this->business('organization');
        [$actor, $session] = $this->account($parent);
        [$foreign] = $this->account($this->business('organization'));
        $this->scopeRow($actor, $parent, 'Self');
        $creator = TrustedContext::fromVerifiedFacts($actor->account, $actor->account, 'organization', $parent->id, 'provisioning');
        $proof = new SessionAdministrationProof('fixture-parent-proof', null);
        DB::table('credential_identities')->where('user_id', $actor->account->value)->update([
            'password_hash' => password_hash($proof->password, PASSWORD_BCRYPT, ['cost' => 4]), 'established_at' => now(),
        ]);
        $templates = new RoleTemplates($this->catalogue, $this);
        $roles = new EntityRoles($this->catalogue, $templates, $this);
        $participants = new CreationCapacityFixture;
        $participants->enableConversion();
        DB::table('capacity_pools')->insert(['pool_key' => 'fixture-combined-units', 'limit_value' => 2, 'version' => 1]);
        DB::table('capacity_pools')->insert(['pool_key' => 'fixture-first-account', 'limit_value' => 1, 'version' => 1]);
        $execution = new ExecutionTransaction(new EventRegistry);
        $gateway = new AuthenticatedCreation($this->evaluator, $this->sessionLedger,
            new AtomicCreationContract(new DomainTransactionBoundary($execution), new StructuralRecordValidator, $participants, $roles),
            new ApprovalService(new ApprovalPolicyResolver, $execution, new AttemptReconciler));
        $accounts = DB::table('user_masters')->count();
        foreach ([BusinessKind::Distributor, BusinessKind::Shop] as $kind) {
            $local = $kind === BusinessKind::Distributor;
            $profile = $templates->publishInitialProfile($main, $kind->value);
            $unit = new RoleOwner($kind->value, CanonicalIdentifier::generate());
            $plan = new CreationPlan($unit->id, $kind, $parent->id, $actor->account, $profile, $local);
            $this->grant($actor, $plan->operation());
            $key = hash('sha256', $unit->id->value);
            $write = fn (CreationPlan $candidate) => $gateway->assemble($creator, $session, self::SECRET, $proof, $candidate, $key, $key,
                fn (string $attempt) => $this->business($kind->value, $parent, active: false, id: $unit->id)->id,
                new InitialAccount);
            $this->deny(fn () => $write(new CreationPlan($unit->id, $kind, $parent->id, $foreign->account, $profile, $local)));
            $this->deny(fn () => $write(new CreationPlan($unit->id, $kind, $parent->id, $actor->account, new TemplateSelection($profile->id, 2), $local)));
            self::assertDatabaseMissing('business_entities', ['id' => $unit->id->value]);
            self::assertDatabaseMissing('capacity_allocations', ['subject_key' => $unit->id->value]);
            $participants->extraUser = true;
            $this->deny(fn () => $write($plan));
            self::assertDatabaseMissing('capacity_allocations', ['pool_key' => 'fixture-first-account']);
            $participants->extraUser = false;
            self::assertSame($unit->id->value, $write($plan)->value);
            self::assertSame($unit->id->value, $write($plan)->value);
            $this->deny(fn () => $write(new CreationPlan($unit->id, $kind, $parent->id, $actor->account, $profile, ! $local)));
            self::assertSame(! $local, $plan->permitsCreator('main', $main->id));
            self::assertTrue($this->scope->associated($actor->account, $unit));
            self::assertTrue($this->scope->assigned($actor->account, $unit, $unit));
            $role = DB::table('authorization_roles')->where('owner_id', $unit->id->value)->value('id');
            self::assertIsString($role);
            self::assertDatabaseHas('authorization_role_assignments', ['role_id' => $role, 'account_id' => $actor->account->value]);
            $expected = $this->catalogue->permissionIds($local ? FoundationAuthorization::profile($kind->value)['permissions'] : ['unit_identity.view']);
            $stored = DB::table('authorization_role_versions')->where('role_id', $role)->value('permission_ids');
            self::assertIsString($stored);
            self::assertEqualsCanonicalizing($expected, $this->catalogue->strings($stored));
            self::assertEqualsCanonicalizing($local ? $expected : [], DB::table('authorization_direct_grants')
                ->where('context_id', $unit->id->value)->where('account_id', $actor->account->value)
                ->where('capability', 'manage')->pluck('permission_id')->all());
            self::assertDatabaseMissing('administrative_designations', ['business_id' => $unit->id->value]);
        }
        self::assertSame($accounts, DB::table('user_masters')->count());
        self::assertSame(2, DB::table('capacity_allocations')->where('pool_key', 'fixture-combined-units')->where('state', 'consumed')->count());
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    public function test_configured_creation_requires_independent_current_review_and_replays_only_consumed_identity(): void
    {
        $provider = $this->business('provider');
        [$actor, $session] = $this->account($provider);
        $this->scopeRow($actor, $provider, 'Self');
        $creator = TrustedContext::fromVerifiedFacts($actor->account, $actor->account, 'provider', $provider->id, 'provisioning');
        $proof = new SessionAdministrationProof('fixture-provisioning-secret', null);
        DB::table('credential_identities')->where('user_id', $actor->account->value)->update([
            'password_hash' => password_hash($proof->password, PASSWORD_BCRYPT, ['cost' => 4]), 'established_at' => now(),
        ]);
        $templates = new RoleTemplates($this->catalogue, $this);
        [$main, $root, $rootSession] = $this->policyRoot();
        $this->securityWriter()->execute($root, $rootSession, self::SECRET, $main, $this->initialSecurityPolicy(),
            'initialize-security', $this->unusedConfigurationProof());
        $profile = $templates->publishInitialProfile($main, 'organization');
        $roles = new EntityRoles($this->catalogue, $templates, $this);
        $business = CanonicalIdentifier::generate();
        $account = new InitialAccount('initial@example.test');
        $plan = new CreationPlan($business, BusinessKind::Organization, null, null, $profile, accountBinding: $account->binding($business));
        DB::table('capacity_pools')->insert(['pool_key' => 'fixture-first-account', 'limit_value' => 1, 'version' => 1]);
        DB::table('capacity_pools')->insert(['pool_key' => 'fixture-provider-customer', 'limit_value' => 1, 'version' => 1]);
        $participants = new CreationCapacityFixture;
        $execution = new ExecutionTransaction(new EventRegistry);
        $creation = new AtomicCreationContract(new DomainTransactionBoundary($execution), new StructuralRecordValidator, $participants, $roles);
        $identity = fn (string $attempt) => $this->business('organization', provider: $provider, active: false, id: $plan->business)->id;
        $this->grant($actor, 'organizations.provision');
        [$reviewer,$reviewSession] = $this->account($provider);
        $this->scopeRow($reviewer, $provider, 'Self');
        DB::table('credential_identities')->where('user_id', $reviewer->account->value)->update([
            'password_hash' => password_hash($proof->password, PASSWORD_BCRYPT, ['cost' => 4]), 'established_at' => now(),
        ]);
        $policy = new ApprovalPolicy(CanonicalIdentifier::generate()->value, $provider->id->value, 'provider',
            $provider->id->value, ApprovalPolicySource::BUSINESS, null, 'organizations.provision', [],
            [new ApprovalCondition('reuse_account', ApprovalConditionType::BOOLEAN, ApprovalConditionOperator::EQUALS, false)],
            [new ApprovalStage('review', 0, 1, [['kind' => 'user', 'reference' => $reviewer->account->value]])],
            1, ApprovalPolicyState::ACTIVE, $actor->account->value);
        (new ApprovalPolicyStore)->create($policy, $actor->account->value, 'Independent onboarding review required');
        $gateway = new CreationApprovalGateway($this->evaluator, $creation, $this->sessionLedger, $execution);
        $command = new CreationIntent($plan, hash('sha256', 'reviewed-identity'));
        $key = hash('sha256', 'reviewed-organization');
        $from = CarbonImmutable::now()->subSecond();
        $submit = fn () => $gateway->submit($creator, $session, self::SECRET, $proof, $command, $key, $from, $from->addHour());
        $this->deny($submit);
        $source = $this->grant($reviewer, 'organizations.review_provision');
        $id = $submit()->requestId;
        self::assertNotNull($id);
        $this->approvalDenied(fn () => $gateway->decide($reviewer, $reviewSession, self::SECRET, $proof,
            $command, 'not-a-canonical-id', ApprovalDecision::APPROVE));
        $this->approvalDenied(fn () => $gateway->decide($creator, $session, self::SECRET, $proof, $command, $id, ApprovalDecision::APPROVE));
        $this->approvalDenied(fn () => $gateway->decide($reviewer, $reviewSession, self::SECRET, $proof,
            new CreationIntent($plan, hash('sha256', 'substitution')), $id, ApprovalDecision::APPROVE));
        $different = new CreationPlan($plan->business, $plan->kind, null, null, new TemplateSelection($profile->id, 2), accountBinding: $plan->accountBinding);
        $this->approvalDenied(fn () => $gateway->decide($reviewer, $reviewSession, self::SECRET, $proof,
            new CreationIntent($different, $command->fingerprint), $id, ApprovalDecision::APPROVE));
        self::assertSame(ApprovalRequestState::APPROVED, $gateway->decide($reviewer, $reviewSession, self::SECRET, $proof, $command, $id, ApprovalDecision::APPROVE));
        $write = fn (string $requestKey) => $gateway->assemble($creator, $session, self::SECRET, $proof, $command, $requestKey, $id, $identity, $account);
        $this->approvalDenied(fn () => $write(hash('sha256', 'other')));
        $this->deny(fn () => $gateway->assemble($creator, $session, self::SECRET, $proof, $command, $key, $id, $identity,
            new InitialAccount('substitution@example.test')));
        self::assertDatabaseMissing('user_masters', ['email' => 'substitution@example.test']);
        $this->deny(fn () => $write($key));
        self::assertDatabaseMissing('business_entities', ['id' => $plan->business->value]);
        self::assertDatabaseMissing('capacity_allocations', ['pool_key' => 'fixture-first-account']);
        self::assertDatabaseMissing('execution_attempts', ['request_key' => $key]);
        self::assertDatabaseMissing('authorization_roles', ['owner_id' => $plan->business->value]);
        self::assertDatabaseMissing('authorization_scope_mappings', ['context_id' => $plan->business->value]);
        self::assertDatabaseMissing('authorization_direct_grants', ['context_id' => $plan->business->value]);
        $participants->enableConversion();
        $this->approvalDenied(fn () => $gateway->assemble($creator, $session, self::SECRET, $proof, $command,
            $key, $id, static fn (string $attempt) => throw new UncertainExecution, $account));
        self::assertSame('uncertain', $gateway->reconcile($creator, $session, self::SECRET, $proof, $command, $id)->outcome);
        $this->approvalDenied(fn () => $write($key));
        self::assertSame('no_success', $gateway->reconcile($creator, $session, self::SECRET, $proof, $command, $id, true)->outcome);
        $this->approvalDenied(fn () => $write($key));
        self::assertEquals($plan->business, $gateway->assemble($creator, $session, self::SECRET, $proof, $command,
            $key, $id, $identity, $account, true));
        self::assertDatabaseHas('execution_attempts', ['request_key' => $key, 'status' => 'committed', 'retry_count' => 1]);
        self::assertSame($plan->business->value, $write($key)->value);
        self::assertSame($plan->business->value, $write($key)->value);
        self::assertSame(1, DB::table('capacity_allocations')->where('subject_key', $plan->business->value)->where('state', 'consumed')->count());
        $audit = DB::table('mandatory_audit')->where('owner', 'business-identity')->where('event', 'organizations.provision');
        $holder = $audit->value('facts->account');
        self::assertIsString($holder);
        $initial = CanonicalIdentifier::fromString($holder);
        $organization = new RoleOwner('organization', $plan->business);
        self::assertDatabaseHas('user_masters', ['id' => $holder, 'state' => 'Pending Verification']);
        self::assertDatabaseHas('authorization_role_assignments', ['initial_attempt_id' => $audit->value('attempt_id'),
            'account_id' => $holder, 'id' => $audit->value('facts->assignment'), 'role_id' => $audit->value('facts->role')]);
        self::assertSame(1, DB::table('authorization_roles')->where('owner_id', $plan->business->value)->count());
        self::assertTrue($this->scope->initialOrganizationScope($initial, $organization));
        self::assertFalse($this->scope->initialOrganizationScope($actor->account, $organization));
        $expected = $this->catalogue->permissionIds(FoundationAuthorization::profile('organization')['permissions']);
        self::assertEqualsCanonicalizing($expected, DB::table('authorization_direct_grants')->where('account_id', $holder)
            ->where('context_id', $plan->business->value)->where('capability', 'manage')->pluck('permission_id')->all());
        self::assertDatabaseMissing('authorization_direct_grants', ['account_id' => $actor->account->value, 'context_id' => $plan->business->value]);
        $role = $audit->value('facts->role');
        self::assertIsString($role);
        $this->deny(fn () => $roles->assign($organization, CanonicalIdentifier::fromString($role), 1, $initial));
        self::assertSame(2, DB::table('mandatory_audit')->where('event', 'organizations.provision')->count());

        $domainAudit = DB::table('mandatory_audit')->where('attempt_id', $audit->value('attempt_id'))
            ->where('owner', 'business-identity')->where('event', 'organizations.provision')
            ->where('actor_key', $actor->account->value)->first();
        self::assertNotNull($domainAudit);
        DB::table('mandatory_audit')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'attempt_id' => $domainAudit->attempt_id,
            'owner' => $domainAudit->owner,
            'event' => $domainAudit->event,
            'actor_key' => $reviewer->account->value,
            'context_key' => $domainAudit->context_key,
            'facts' => $domainAudit->facts,
            'occurred_at' => now(),
        ]);
        $this->approvalDenied(fn () => $write($key));
        self::assertSame(1, DB::table('business_entities')->where('id', $plan->business->value)->count());
        self::assertSame(1, DB::table('authorization_role_assignments')->where('initial_attempt_id', $domainAudit->attempt_id)->count());

        DB::table('authorization_direct_grants')->where('id', $source)->update(['ended_at' => now()]);
        $this->approvalDenied(fn () => $write($key));
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    public function test_authenticated_creation_requires_current_registered_authority_and_consumed_capacity_even_on_retry(): void
    {
        $provider = $this->business('provider');
        [$actor, $session] = $this->account($provider);
        $this->scopeRow($actor, $provider, 'Self');
        $creator = TrustedContext::fromVerifiedFacts($actor->account, $actor->account, 'provider', $provider->id, 'provisioning');
        $proof = new SessionAdministrationProof('fixture-provisioning-secret', null);
        DB::table('credential_identities')->where('user_id', $actor->account->value)->update([
            'password_hash' => password_hash($proof->password, PASSWORD_BCRYPT, ['cost' => 4]), 'established_at' => now(),
        ]);
        $templates = new RoleTemplates($this->catalogue, $this);
        [$main, $root, $rootSession] = $this->policyRoot();
        $this->securityWriter()->execute($root, $rootSession, self::SECRET, $main, $this->initialSecurityPolicy(),
            'initialize-security', $this->unusedConfigurationProof());
        $profile = $templates->publishInitialProfile($main, 'organization');
        $roles = new EntityRoles($this->catalogue, $templates, $this);
        $business = CanonicalIdentifier::generate();
        $account = new InitialAccount('initial@example.test');
        $plan = new CreationPlan($business, BusinessKind::Organization, null, null, $profile, accountBinding: $account->binding($business));
        DB::table('capacity_pools')->insert(['pool_key' => 'fixture-first-account', 'limit_value' => 1, 'version' => 1]);
        DB::table('capacity_pools')->insert(['pool_key' => 'fixture-provider-customer', 'limit_value' => 1, 'version' => 1]);
        $participants = new CreationCapacityFixture;
        $execution = new ExecutionTransaction(new EventRegistry);
        $creation = new AtomicCreationContract(new DomainTransactionBoundary($execution), new StructuralRecordValidator, $participants, $roles);
        $gateway = new AuthenticatedCreation($this->evaluator, $this->sessionLedger, $creation,
            new ApprovalService(new ApprovalPolicyResolver, $execution, new AttemptReconciler));
        $identity = fn (string $attempt) => $this->business('organization', provider: $provider, active: false, id: $plan->business)->id;
        $write = fn (TrustedContext $principal, SessionAdministrationProof $factor, bool $retry = false) => $gateway->assemble($principal, $session,
            self::SECRET, $factor, $plan, 'register-organization', hash('sha256', 'fixture-identity'), $identity, $account, $retry);
        $this->deny(fn () => $write($creator, $proof));
        $source = $this->grant($actor, 'organizations.provision');
        $this->deny(fn () => $write($actor, $proof));
        $this->deny(fn () => $write($creator, $this->unusedConfigurationProof()));
        $this->deny(fn () => $creation->assemble($plan, $creator, 'shops.provision', 'wrong-action',
            hash('sha256', 'fixture-identity'), $identity, fn (CanonicalIdentifier $target, string $attempt) => $account->write($creator, $plan, $attempt)));
        $this->deny(fn () => $write($creator, $proof));
        self::assertDatabaseMissing('business_entities', ['id' => $plan->business->value]);
        self::assertDatabaseMissing('capacity_allocations', ['pool_key' => 'fixture-first-account']);
        self::assertDatabaseMissing('execution_attempts', ['request_key' => 'register-organization']);
        self::assertDatabaseMissing('authorization_roles', ['owner_id' => $plan->business->value]);
        self::assertDatabaseMissing('authorization_scope_mappings', ['context_id' => $plan->business->value]);
        self::assertDatabaseMissing('authorization_direct_grants', ['context_id' => $plan->business->value]);
        $participants->enableConversion();
        $participants->omitReservation = true;
        $this->deny(fn () => $write($creator, $proof));
        $participants->omitReservation = false;
        $participants->omitEntity = true;
        $this->deny(fn () => $write($creator, $proof));
        self::assertDatabaseMissing('capacity_allocations', ['pool_key' => 'fixture-first-account']);
        $participants->omitEntity = false;
        $participants->wrongUser = true;
        $this->deny(fn () => $write($creator, $proof));
        self::assertDatabaseMissing('capacity_allocations', ['pool_key' => 'fixture-provider-customer']);
        $participants->wrongUser = false;
        $participants->substituteSubject = true;
        $this->deny(fn () => $write($creator, $proof));
        self::assertDatabaseMissing('business_entities', ['id' => $business->value]);
        self::assertDatabaseMissing('user_masters', ['email' => 'initial@example.test']);
        self::assertDatabaseMissing('capacity_allocations', ['pool_key' => 'fixture-first-account']);
        self::assertDatabaseMissing('authorization_roles', ['owner_id' => $business->value]);
        self::assertDatabaseMissing('execution_attempts', ['request_key' => 'register-organization']);
        $participants->substituteSubject = false;
        $this->deny(fn () => $write($creator, $proof, true));
        $this->deny(fn () => $gateway->assemble($creator, $session, self::SECRET, $proof, $plan,
            'register-organization', hash('sha256', 'fixture-identity'),
            static fn (string $attempt) => throw new UncertainExecution, $account));
        $attempt = DB::table('execution_attempts')->where('request_key', 'register-organization')->sole();
        self::assertSame('uncertain', $attempt->status);
        $this->approvalDenied(fn () => $write($creator, $proof));
        $this->deny(fn () => $gateway->assemble($creator, $session, self::SECRET, $proof, $plan,
            'register-organization', hash('sha256', 'substituted-identity'), $identity, $account, true));
        self::assertSame($plan->business->value, $write($creator, $proof, true)->value);
        self::assertDatabaseHas('execution_attempts', ['id' => $attempt->id, 'status' => 'committed', 'retry_count' => 1]);
        $this->deny(fn () => $write($creator, $proof, true));
        self::assertSame($plan->business->value, $write($creator, $proof)->value);
        self::assertDatabaseHas('capacity_allocations', ['subject_key' => $plan->business->value, 'state' => 'consumed']);
        self::assertSame(1, DB::table('mandatory_audit')->where('event', 'organizations.provision')->count());
        $policy = new ApprovalPolicy(CanonicalIdentifier::generate()->value, $provider->id->value, 'provider',
            $provider->id->value, ApprovalPolicySource::BUSINESS, null, 'organizations.provision', [],
            [new ApprovalCondition('reuse_account', ApprovalConditionType::BOOLEAN, ApprovalConditionOperator::EQUALS, false)],
            [new ApprovalStage('review', 0, 1, [['kind' => 'user', 'reference' => $actor->account->value]])],
            1, ApprovalPolicyState::ACTIVE, $actor->account->value);
        (new ApprovalPolicyStore)->create($policy, $actor->account->value, 'Independent onboarding review required');
        $this->deny(fn () => $write($creator, $proof));
        DB::table('authorization_direct_grants')->where('id', $source)->update(['ended_at' => now()]);
        $this->deny(fn () => $this->evaluator->creationAuthority($creator, $session, self::SECRET, $plan));
        self::assertSame(1, DB::table('capacity_allocations')->where('pool_key', 'fixture-first-account')->count());
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    public function test_provider_relationship_fences_customer_internal_authority(): void
    {
        $provider = $this->business('provider');
        $customer = $this->business('organization', provider: $provider);
        $peer = $this->business('provider');
        [$actor, $session] = $this->account($provider);
        self::assertTrue($this->scope->available($provider, $customer));
        self::assertFalse($this->scope->available($peer, $customer));
        $this->scopeRow($actor, $provider, 'Self');
        $this->scopeRow($actor, $customer, 'Selected');
        $this->grant($actor, 'accounts.create');
        self::assertNull($this->evaluator->business($actor, $session, self::SECRET, 'accounts.create', $provider->id));
        $this->deny(fn () => $this->evaluator->business($actor, $session, self::SECRET, 'accounts.create', $customer->id));

        $draft = $this->business('organization', provider: $provider, active: false);
        $new = $this->pendingAccount($draft);
        $this->grant($actor, 'organizations.provision');
        $creator = TrustedContext::fromVerifiedFacts($actor->account, $actor->account, 'provider', $provider->id, 'provisioning');
        $plan = new CreationPlan($draft->id, BusinessKind::Organization, null, null);
        self::assertNull($this->evaluator->provisioning($creator, $session, self::SECRET, $plan, $new));

        [$governor] = $this->account($provider);
        (new AuthorityRestrictions)->create($this, $governor->account, $actor->account, $provider, $provider, $provider,
            $this->permission('organizations.provision'), 'Selected', [$provider->id], CarbonImmutable::now(), null,
            'Protected baseline applicable provisioning Deny', 'protected-baseline-fixture');
        $this->deny(fn () => $this->evaluator->provisioning($creator, $session, self::SECRET, $plan, $new));

        $this->deny(fn () => $this->evaluator->provisioning($actor, $session, self::SECRET, $plan, $new));
        $this->deny(fn () => $this->evaluator->provisioning($creator, $session, self::SECRET, $plan, $actor->account));
        $this->deny(fn () => $this->evaluator->business($actor, $session, self::SECRET, 'organizations.provision', $provider->id));
    }

    public function test_protected_owner_emergency_session_revocation_is_console_only_idempotent_and_audited(): void
    {
        $initialRevocationEvents = DB::table('durable_outbox')->where('event', SessionAdministrationEventCapture::EVENT)->count();
        $main = $this->portal();
        [$owner, $session] = $this->account($main, mfa: true);
        $this->installRoot($main, $owner);
        $target = DB::table('main_portal_identity')->where('id', $main->id->value)->value('target_id');
        self::assertIsString($target);
        $console = new class implements ProtectedConsoleAuthority
        {
            public bool $authorized = false;

            public function assertAuthorized(CanonicalIdentifier $target, ProtectedConsolePurpose $purpose): void
            {
                if (! $this->authorized || $purpose !== ProtectedConsolePurpose::EmergencySessionRevocation) {
                    throw new InvalidArgumentException('Fixture console unauthorized.');
                }
            }
        };
        $installation = new ProtectedInstallationBoundary(new DomainTransactionBoundary(new ExecutionTransaction(new EventRegistry)), $console);
        $events = new EventRegistry;
        $execution = new ExecutionTransaction($events);
        $capture = new SessionAdministrationEventCapture($execution, $events);
        $effects = new class implements ProtectedOwnerSessionRevocationEffects
        {
            public int $confirmations = 0;

            public function confirm(CanonicalIdentifier $target, CanonicalIdentifier $account, string $reason): string
            {
                $this->confirmations++;

                return 'fixture-protected-console';
            }
        };
        $revocation = new ProtectedOwnerSessionRevocation($installation, $execution, $this->registry, $capture, $effects);
        $targetId = CanonicalIdentifier::fromString($target);
        $this->deny(fn () => $revocation->revoke($targetId, 'protected-revoke-fixture', 'Fixture emergency revocation'));
        self::assertSame('Active', DB::table('normal_sessions')->where('id', $session->value)->value('state'));
        self::assertSame(0, $effects->confirmations);

        $console->authorized = true;
        $attempt = $revocation->revoke($targetId, 'protected-revoke-fixture', 'Fixture emergency revocation');
        self::assertSame('Revoked', DB::table('normal_sessions')->where('id', $session->value)->value('state'));
        self::assertSame('Protected owner emergency revocation', DB::table('normal_sessions')->where('id', $session->value)->value('end_reason'));
        self::assertSame(1, $effects->confirmations);
        self::assertSame(1, DB::table('mandatory_audit')->where('attempt_id', $attempt)->count());
        self::assertSame($initialRevocationEvents + 1, DB::table('durable_outbox')->where('event', SessionAdministrationEventCapture::EVENT)->count());
        self::assertSame(1, DB::table('durable_outbox')->where('attempt_id', $attempt)
            ->where('event', SessionAdministrationEventCapture::EVENT)->count());
        $facts = DB::table('mandatory_audit')->where('attempt_id', $attempt)->value('facts');
        self::assertIsString($facts);
        $decoded = json_decode($facts, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::assertSame(1, $decoded['revoked_session_count'] ?? null);
        self::assertSame($attempt, $revocation->revoke($targetId, 'protected-revoke-fixture', 'Fixture emergency revocation'));
        self::assertSame(2, $effects->confirmations);
        self::assertSame($initialRevocationEvents + 1, DB::table('durable_outbox')->where('event', SessionAdministrationEventCapture::EVENT)->count());
    }

    public function test_protected_recovery_rechecks_console_and_only_restores_when_explicitly_selected(): void
    {
        $main = $this->portal();
        [$owner] = $this->account($main, mfa: true);
        $role = $this->installRoot($main, $owner);
        $target = DB::table('main_portal_identity')->where('id', $main->id->value)->value('target_id');
        self::assertIsString($target);
        $account = $owner->account;
        DB::table('credential_identities')->where('user_id', $account->value)->update([
            'password_hash' => password_hash('Fixture-owner-password-901', PASSWORD_ARGON2ID), 'established_at' => now(),
        ]);
        DB::table('totp_authenticators')->insert([
            'user_id' => $account->value, 'encrypted_secret' => Crypt::encryptString(random_bytes(20)), 'enrolled_at' => now(),
        ]);
        $this->accountState($owner, 'Active', 'Suspended', 3);
        $console = new class implements ProtectedConsoleAuthority
        {
            public bool $authorized = false;

            public function assertAuthorized(CanonicalIdentifier $target, ProtectedConsolePurpose $purpose): void
            {
                if (! $this->authorized || $purpose !== ProtectedConsolePurpose::ExistingOwnerRecovery) {
                    throw new InvalidArgumentException('Fixture console unauthorized.');
                }
            }
        };
        $installation = new ProtectedInstallationBoundary(new DomainTransactionBoundary(new ExecutionTransaction(new EventRegistry)), $console);
        $access = new ProtectedRecoveryAccess($installation, CanonicalIdentifier::fromString($target));
        $proofs = new RestrictedProofs($this->verifier, new DeliveredOtp($this->verifier));
        $totp = new TotpAuthenticator($proofs, $this->verifier);
        $effects = new class implements ProtectedOwnerRecoveryEffects
        {
            public int $confirmations = 0;

            public int $completed = 0;

            public int $restored = 0;

            public function confirm(CanonicalIdentifier $target, CanonicalIdentifier $account, string $operation, string $reason): string
            {
                $this->confirmations++;

                return 'fixture-verified-console';
            }

            public function initiated(CanonicalIdentifier $target, CanonicalIdentifier $account, CanonicalIdentifier $flow, AdministrativeRecoveryPurpose $purpose, string $operator, string $reason): void {}

            public function completed(CanonicalIdentifier $account, CanonicalIdentifier $flow, AdministrativeRecoveryPurpose $purpose): void
            {
                $this->completed++;
            }

            public function restored(CanonicalIdentifier $target, CanonicalIdentifier $account, AccountState $before, int $version, string $operator, string $reason): void
            {
                $this->restored++;
            }
        };
        $recovery = new ProtectedOwnerRecovery($access, $proofs, $effects);
        $start = fn () => $recovery->begin($account, AdministrativeRecoveryPurpose::Combined, 'Fixture selected recovery');
        $this->deny($start);
        $wrongTarget = new ProtectedRecoveryAccess($installation, CanonicalIdentifier::generate());
        $wrongTargetRecovery = new ProtectedOwnerRecovery($wrongTarget, $proofs, $effects);
        $this->deny(fn () => $wrongTargetRecovery->begin($account, AdministrativeRecoveryPurpose::Combined, 'Wrong target fixture'));
        $console->authorized = true;
        $this->deny(fn () => $recovery->begin(CanonicalIdentifier::generate(), AdministrativeRecoveryPurpose::Combined, 'Foreign fixture'));
        self::assertSame(0, $effects->confirmations);
        $flow = $start();
        self::assertSame(1, $effects->confirmations);
        $prove = fn (?ProtectedRecoveryAccess $current) => $proofs->proveAdministrativeRecovery(
            $account, $flow['id'], $flow['secret'], null, null, $totp, $current,
        );
        $this->deny(fn () => $prove(null));
        $proof = $prove($access);
        self::assertIsString($proof);
        $service = new CredentialService(new class implements BreachChecker
        {
            public function isBreached(string $password): bool
            {
                return false;
            }
        }, $proofs, new class implements PasswordPolicyResolver
        {
            public function passwordPolicy(CanonicalIdentifier $scope, bool $protectedOwner = false): PasswordPolicy
            {
                return new PasswordPolicy(minimum: $protectedOwner ? 15 : 8, protectedOwner: $protectedOwner);
            }
        });
        $password = 'Protected-replacement-290';
        $this->deny(fn () => $service->recoverAdministrativePassword($account, $flow['id'], $proof, 'Short-123', $effects, $access));
        $service->recoverAdministrativePassword($account, $flow['id'], $proof, $password, $effects, $access);
        $this->assertDatabaseHas('user_masters', ['id' => $account->value, 'state' => 'Suspended', 'version' => 3]);
        $this->deny(fn () => $totp->prepareRecoveryEnrollment($account, $flow['id'], $proof));
        $seed = $totp->prepareRecoveryEnrollment($account, $flow['id'], $proof, $access);
        $step = intdiv(now()->getTimestamp(), 30);
        $digest = hash_hmac('sha1', pack('J', $step), $seed, true);
        $offset = ord($digest[19]) & 15;
        $number = unpack('Ncode', substr($digest, $offset, 4));
        self::assertIsArray($number);
        $code = str_pad((string) (($number['code'] & 0x7FFFFFFF) % 1000000), 6, '0', STR_PAD_LEFT);
        $totp->enrollRecoveredAuthenticator($account, $flow['id'], $proof, $seed, $code, $effects, $access);
        self::assertSame(1, $effects->completed);
        $this->assertDatabaseHas('user_masters', ['id' => $account->value, 'state' => 'Suspended', 'version' => 3]);

        self::assertSame(4, $recovery->restore($account, AccountState::Suspended, 3, 'Fixture explicit restoration'));
        self::assertSame(2, $effects->confirmations);
        self::assertSame(1, $effects->restored);
        $this->assertDatabaseHas('user_masters', ['id' => $account->value, 'state' => 'Active', 'version' => 4]);
        $this->assertDatabaseHas('protected_root_identity', ['account_id' => $account->value, 'role_id' => $role->value]);
    }

    public function test_protected_authority_uses_exact_installed_identity_and_global_freeze(): void
    {
        $main = $this->portal();
        [$root, $session] = $this->account($main, mfa: true);
        [$ordinary, $ordinarySession] = $this->account($main);
        $org = $this->business('organization');
        $rootRole = $this->installRoot($main, $root);
        $this->deny(fn () => (new AuthorityRestrictions)->create($this, $ordinary->account, $root->account, $main, $main, $main,
            $this->permission('roles.create'), 'Self', [$main->id], CarbonImmutable::now(), null, 'Protected target', 'fixture'));
        $this->deny(fn () => (new AuthorityDelegations)->create($this, $root->account, $main, $ordinary->account, $main, $main,
            $this->permission('roles.create'), 'operational', [], CarbonImmutable::now(), CarbonImmutable::now()->addMinute(), 'Supreme export'));
        $this->scopeRow($ordinary, $main, 'Self');
        $templates = new RoleTemplates($this->catalogue, $this);
        $roles = new EntityRoles($this->catalogue, $templates, $this);
        $label = $roles->create($main, 'Super Administrator', '', []);
        $roles->assign($main, $label, 1, $ordinary->account);
        $authorize = fn () => $this->evaluator->business($root, $session, self::SECRET, 'organization_identity.update', $org->id);
        self::assertEquals($rootRole, $authorize()?->role);
        $this->deny(fn () => $this->evaluator->business($ordinary, $ordinarySession, self::SECRET, 'organization_identity.update', $org->id));
        $this->deny(fn () => $this->evaluator->business($root, $session, self::SECRET, 'organization_identity.update', CanonicalIdentifier::generate()));
        DB::table('authorization_permissions')->where('operation_key', 'organization_identity.update')->update(['active' => false]);
        $this->deny($authorize);
        self::assertEquals($rootRole, $this->evaluator->business($root, $session, self::SECRET, 'permission_catalogue.unfreeze', $main->id)?->role);
        $this->registry->register(new RegisteredOperation('future.apply', 'Authorization', 'fixture', ['organization']));
        $this->deny(fn () => $this->evaluator->business($root, $session, self::SECRET, 'future.apply', $org->id));
    }

    public function test_ordinary_main_operator_keeps_explicit_authority_without_protected_root_identity(): void
    {
        $main = $this->portal();
        [$root] = $this->account($main);
        $this->installRoot($main, $root);
        [$operator, $session] = $this->account($main);
        $this->scopeRow($operator, $main, 'Self');
        $grant = $this->grant($operator, 'accounts.create');

        $decision = $this->evaluator->businessGrant($operator, $session, self::SECRET, 'accounts.create', $main->id);

        self::assertSame('independent', $decision->source);
        self::assertSame($grant, $decision->id);
        self::assertDatabaseHas('authorization_direct_grants', ['id' => $grant, 'account_id' => $operator->account->value]);
        self::assertDatabaseHas('protected_root_identity', ['account_id' => $root->account->value]);
        self::assertDatabaseMissing('protected_root_identity', ['account_id' => $operator->account->value]);
    }

    public function test_authority_reads_are_serialized_against_a_competing_postgresql_writer(): void
    {
        config(['database.connections.gf03c_second' => config('database.connections.pgsql')]);
        $second = DB::connection('gf03c_second');
        $second->beginTransaction();
        try {
            self::assertNotSame(DB::scalar('SELECT pg_backend_pid()'), $second->scalar('SELECT pg_backend_pid()'));
            $second->statement('LOCK TABLE authorization_scope_mappings IN EXCLUSIVE MODE');
            $org = $this->business('organization');
            [$actor, $session] = $this->account($org);
            try {
                DB::transaction(function () use ($actor, $session, $org): void {
                    DB::statement("SET LOCAL lock_timeout TO '100ms'");
                    $this->evaluator->business($actor, $session, self::SECRET, 'accounts.create', $org->id);
                });
                self::fail('The decision bypassed a competing scope writer.');
            } catch (QueryException $error) {
                self::assertSame('55P03', $error->getCode());
            }
        } finally {
            $second->rollBack();
            DB::purge('gf03c_second');
        }
        $this->scopeRow($actor, $org, 'Self');
        $this->grant($actor, 'accounts.create');
        self::assertNull($this->evaluator->business($actor, $session, self::SECRET, 'accounts.create', $org->id));
        $tables = ['authorization_scope_mappings', 'authorization_direct_grants'];
        self::assertSame(2, DB::table('pg_class')->whereIn('relname', $tables)->where('relrowsecurity', true)->count());
        self::assertSame(0, DB::table('pg_policies')->whereIn('tablename', $tables)->count());
    }

    public function test_authenticated_clearance_and_classification_writers_require_current_approval_and_exact_ceilings(): void
    {
        [, $root, $rootSession] = $this->policyRoot();
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner);
        [$reviewer, $reviewSession] = $this->account($owner);
        [$subject, $record] = $this->account($owner);
        $proof = new SessionAdministrationProof('protection-writer-fixture', null);
        $reviewProof = new SessionAdministrationProof('protection-reviewer-fixture', null);
        foreach ([[$actor, $proof], [$reviewer, $reviewProof]] as [$principal, $factor]) {
            $this->scopeRow($principal, $owner, 'Self');
            DB::table('credential_identities')->where('user_id', $principal->account->value)->update([
                'password_hash' => password_hash($factor->password, PASSWORD_BCRYPT, ['cost' => 4]), 'established_at' => now(),
            ]);
        }
        $gateway = new GovernanceGateway($this->evaluator, $this->catalogue, null,
            $this->sessionLedger, new ExecutionTransaction(new EventRegistry));
        $boundary = new ClearanceBoundary($owner->id->value, 'normal_sessions', 'Selected',
            ['foundation.normal-sessions.state'], ['sessions.view_other'], [$record->value],
            new \DateTimeImmutable('-2 minutes'), new \DateTimeImmutable('+2 days'));
        $grant = CanonicalIdentifier::generate();
        $intent = new SensitiveClearanceGrant($grant->value, 'user', $subject->account->value,
            $owner->id->value, 'normal_sessions', 'sessions.view_other', 'state', $record->value,
            'Active', new \DateTimeImmutable('-1 minute'), new \DateTimeImmutable('+1 day'));
        $issue = new ProtectionCommand('clearances.grant', $owner, $grant, 0, 'Inspect state', $intent);
        $execute = fn (ProtectionCommand $command, string $key, ?string $id = null) => $gateway->execute(
            $actor, $session, self::SECRET, $proof, $command, hash('sha256', $key), $id);
        $this->deny(fn () => $execute($issue, 'missing-authority'));
        $ceilings = new ClearanceManagementCeilings($this->evaluator);
        foreach (FoundationAuthorization::PROTECTION_OPERATIONS as $operation) {
            $source = $this->grant($actor, $operation);
            if ($operation === 'clearances.grant') {
                $this->deny(fn () => $execute($issue, 'missing-ceiling'));
                $grantSource = $source;
            }
            if (str_starts_with($operation, 'clearances.')) {
                $ceilings->provision($root, $rootSession, self::SECRET, $owner, CanonicalIdentifier::fromString($source),
                    $boundary, 'Exact management ceiling', $this);
            }
        }
        $element = FoundationDataElements::registry()->get('normal_sessions', 'client')->identity;
        $strengthen = new ProtectionCommand('classifications.customize', $owner, $owner->id, 0, 'Protect client', element: $element);
        foreach (['issue' => $issue, 'strengthen' => $strengthen] as $key => $command) {
            $rule = new ApprovalPolicy(CanonicalIdentifier::generate()->value, $owner->id->value, $owner->type,
                $owner->id->value, ApprovalPolicySource::BUSINESS, null, $command->operation, ['target' => $command->target()],
                [new ApprovalCondition('affected_accounts', ApprovalConditionType::INTEGER, ApprovalConditionOperator::GREATER_THAN, 0)],
                [new ApprovalStage('protection-review', 0, 1, [['kind' => 'user', 'reference' => $reviewer->account->value]])],
                1, ApprovalPolicyState::ACTIVE, $actor->account->value);
            (new ApprovalPolicyStore)->create($rule, $actor->account->value, 'Review protection change');
            $this->approvalDenied(fn () => $execute($command, 'direct-'.$key));
            $from = CarbonImmutable::now()->subSecond();
            $submit = fn () => $gateway->submit($actor, $session, self::SECRET, $proof, $command,
                hash('sha256', $key), $from, $from->addMinutes(10));
            $this->deny(fn () => $submit());
            $this->grant($reviewer, str_replace('.', '.review_', $command->operation));
            $id = $submit()->requestId;
            self::assertNotNull($id);
            $this->approvalDenied(fn () => $gateway->decide($reviewer, $reviewSession, self::SECRET, $reviewProof,
                $command, 'not-a-canonical-id', ApprovalDecision::APPROVE));
            $this->approvalDenied(fn () => $gateway->decide($actor, $session, self::SECRET, $proof, $command, $id, ApprovalDecision::APPROVE));
            $this->deny(fn () => $gateway->decide($reviewer, $reviewSession, self::SECRET, $proof, $command, $id, ApprovalDecision::APPROVE));
            self::assertSame(ApprovalRequestState::APPROVED,
                $gateway->decide($reviewer, $reviewSession, self::SECRET, $reviewProof, $command, $id, ApprovalDecision::APPROVE));
            $this->approvalDenied(fn () => $execute($command, 'substitute', $id));
            self::assertSame($command->target(), $execute($command, $key, $id));
            self::assertSame($command->target(), $execute($command, $key, $id));
            if ($key === 'issue') {
                $issueId = $id;
            }
        }
        self::assertSame(1, DB::table('organization_data_classification_history')->where('actor_id', $actor->account->value)->count());
        $this->approvalDenied(fn () => $execute(new ProtectionCommand('classifications.customize', $owner,
            $owner->id, 1, 'Remove classification', element: $element, remove: true), 'remove'));
        $change = new ProtectionCommand('clearances.modify', $owner, $grant, 1, 'Shorten validity',
            changes: ['ends_at' => new \DateTimeImmutable('+6 hours')]);
        self::assertSame($grant->value, $execute($change, 'shorten'));
        self::assertSame($grant->value, $execute($change, 'shorten'));
        $this->deny(fn () => $execute(new ProtectionCommand('clearances.modify', $owner, $grant, 1, 'Stale',
            changes: ['ends_at' => new \DateTimeImmutable('+5 hours')]), 'stale'));
        foreach ([2 => 'suspend', 3 => 'restore', 4 => 'revoke'] as $version => $action) {
            $command = new ProtectionCommand('clearances.'.$action, $owner, $grant, $version, 'Reviewed '.$action);
            self::assertSame($grant->value, $execute($command, $action));
            self::assertSame($grant->value, $execute($command, $action));
        }
        self::assertSame(5, DB::table('sensitive_clearance_history')->where('grant_id', $grant->value)->count());
        DB::table('authorization_direct_grants')->where('id', $grantSource)->update(['ended_at' => now()]);
        $this->deny(fn () => $execute($issue, 'issue', $issueId));
    }

    public function test_persisted_clearance_ceiling_provisioning_and_current_source_revocation(): void
    {
        [$main, $root, $rootSession] = $this->policyRoot();
        $organization = $this->business('organization');
        [$manager, $session] = $this->account($organization);
        [$beneficiary, $record] = $this->account($organization);
        $this->scopeRow($manager, $organization, 'Self');
        $source = $this->grant($manager, 'clearances.grant');
        $ceilings = new ClearanceManagementCeilings($this->evaluator);
        $boundary = new ClearanceBoundary($organization->id->value,
            'normal_sessions', 'Selected', ['foundation.normal-sessions.state'], ['sessions.view_other'],
            [$record->value], new \DateTimeImmutable('-1 minute'), new \DateTimeImmutable('+1 day'));
        $check = fn () => $ceilings->assertCovers($manager, $session, self::SECRET, 'clearances.grant', $organization, $boundary);
        $this->deny($check);
        $id = $ceilings->provision($root, $rootSession, self::SECRET, $organization,
            CanonicalIdentifier::fromString($source), $boundary, 'Exact management ceiling', $this);
        self::assertDatabaseHas('clearance_management_ceilings', ['id' => $id->value, 'authority_source_id' => $source]);
        $check();
        self::assertSame($source, $this->evaluator->dataProtectionManagement($manager, $session,
            self::SECRET, 'clearances.grant', $organization)->id);
        [, $otherRecord] = $this->account($organization);
        $otherBoundary = new ClearanceBoundary($boundary->business, $boundary->resource, $boundary->selector,
            $boundary->elements, $boundary->operations, [$otherRecord->value], $boundary->startsAt, $boundary->endsAt);
        $ceilings->provision($root, $rootSession, self::SECRET, $organization, CanonicalIdentifier::fromString($source),
            $otherBoundary, 'Separate target ceiling', $this);
        $this->deny(fn () => $ceilings->authorize($manager, $session, self::SECRET, 'clearances.grant',
            $organization, [$boundary, $otherBoundary]));

        $this->deny(fn () => $ceilings->assertCovers($manager, $session, self::SECRET, 'clearances.modify', $organization, $boundary));
        $adapter = new AuthenticatedDataProtectionChange($this->evaluator, $ceilings,
            FoundationDataElements::registry(), $manager, $session, self::SECRET, $this);
        $clearanceElement = FoundationDataElements::registry()->get('normal_sessions', 'state');
        $snapshot = json_encode(['business_id' => $organization->id->value, 'resource_key' => 'normal_sessions',
            'field_key' => 'state', 'operation_key' => 'sessions.view_other', 'target_key' => $record->value,
            'selector' => ClearanceSelector::Selected->value, 'selector_elements' => [$clearanceElement->identity],
            'starts_at' => $boundary->startsAt->format('Y-m-d\TH:i:s.uP'),
            'ends_at' => $boundary->endsAt?->format('Y-m-d\TH:i:s.uP')], JSON_THROW_ON_ERROR);
        $change = new DataProtectionChange('clearances.grant', $organization,
            CanonicalIdentifier::generate(), [], [$snapshot], []);
        SecurityChangeFence::assertHeld();
        $adapter->authorize($change);
        $missingSelector = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);
        unset($missingSelector['selector'], $missingSelector['selector_elements']);
        $missingSelectorChange = new DataProtectionChange('clearances.grant', $organization,
            CanonicalIdentifier::generate(), [], [json_encode($missingSelector, JSON_THROW_ON_ERROR)], []);
        $this->deny(fn () => $adapter->authorize($missingSelectorChange));
        $wrongTarget = new DataProtectionChange('clearances.grant', $organization, CanonicalIdentifier::generate(), [],
            [str_replace($record->value, CanonicalIdentifier::generate()->value, $snapshot)], []);
        $this->deny(fn () => $adapter->authorize($wrongTarget));
        $grantId = CanonicalIdentifier::generate();
        $writer = new SensitiveClearanceGovernance(
            FoundationDataElements::registry());
        $writer->grant($organization, new SensitiveClearanceGrant($grantId->value,
            'user', $beneficiary->account->value, $organization->id->value, 'normal_sessions', 'sessions.view_other',
            'state', $record->value, 'Active', $boundary->startsAt, $boundary->endsAt), $manager->account,
            'Grant under current persisted ceiling', $adapter);
        self::assertDatabaseHas('sensitive_clearance_grants', ['id' => $grantId->value, 'issuer_id' => $manager->account->value]);
        [$foreign] = $this->account($this->business('organization'));
        $unauthorizedId = CanonicalIdentifier::generate();
        $this->deny(fn () => $writer->grant($organization, new SensitiveClearanceGrant($unauthorizedId->value,
            'user', $foreign->account->value, $organization->id->value, 'normal_sessions', 'sessions.view_other',
            'state', $record->value, 'Active', $boundary->startsAt, $boundary->endsAt), $manager->account,
            'Attempt foreign beneficiary', $adapter));
        self::assertDatabaseMissing('sensitive_clearance_grants', ['id' => $unauthorizedId->value]);

        $this->governanceAllowed = false;
        $this->deny(fn () => $adapter->authorize($change));
        $this->governanceAllowed = true;
        $self = new DataProtectionChange('clearances.grant', $organization,
            CanonicalIdentifier::generate(), [], [$snapshot], [$manager->account->value]);
        $this->deny(fn () => $adapter->authorize($self));

        DB::table('authorization_direct_grants')->where('id', $source)->update(['ended_at' => now()]);
        $this->deny($check);
        self::assertDatabaseHas('clearance_management_ceilings', ['id' => $id->value]);
    }

    public function test_clearance_delegation_requires_a_complete_live_issuer_ceiling(): void
    {
        [, $root, $rootSession] = $this->policyRoot();
        $organization = $this->business('organization');
        [$issuer, $issuerSession] = $this->account($organization);
        [$recipient, $recipientSession] = $this->account($organization);
        [, $record] = $this->account($organization);
        $this->scopeRow($issuer, $organization, 'Self');
        $this->scopeRow($recipient, $organization, 'Self');
        $permission = $this->permission('clearances.grant');
        $source = $this->grant($issuer, 'clearances.grant');
        $this->grant($issuer, 'clearances.grant', 'manage');
        $this->grant($issuer, 'delegations.issue');
        $ceilings = new ClearanceManagementCeilings($this->evaluator);
        $starts = CarbonImmutable::now()->subMinute();
        $ends = $starts->addMinutes(4);
        $boundary = new ClearanceBoundary($organization->id->value, 'normal_sessions', 'Selected',
            ['foundation.normal-sessions.state'], ['sessions.view_other'], [$record->value], $starts, $ends);
        $issue = fn () => $ceilings->delegate($issuer, $issuerSession, self::SECRET, $organization,
            $recipient->account, $organization, 'clearances.grant', $boundary, $starts, $ends, 'Bounded Delegation', $this);
        $this->deny($issue);
        $ceiling = $ceilings->provision($root, $rootSession, self::SECRET, $organization, CanonicalIdentifier::fromString($source),
            $boundary, 'Provision issuer', $this);
        $this->deny($issue);
        $this->eligible($permission, 'administrative', [$permission->value]);
        $delegation = $issue();
        $authorize = fn (array $affected = []) => $ceilings->authorize($recipient, $recipientSession, self::SECRET,
            'clearances.grant', $organization, [$boundary], $affected);
        self::assertSame(['type' => 'delegated', 'id' => $delegation->value, 'ceiling_id' => $ceiling->value], $authorize());
        $this->deny(fn () => $authorize([$issuer->account->value]));
        $this->deny(fn () => $ceilings->delegate($recipient, $recipientSession, self::SECRET, $organization,
            $issuer->account, $organization, 'clearances.grant', $boundary, $starts, $ends, 'Redelegation', $this));
        $ceilings->withdraw($root, $rootSession, self::SECRET, $organization, $ceiling, 'Withdraw exact ceiling', $this);
        $this->deny($authorize);
        self::assertDatabaseHas('clearance_ceiling_withdrawals', ['ceiling_id' => $ceiling->value, 'actor_id' => $root->account->value]);
        DB::table('authorization_direct_grants')->where('id', $source)->update(['ended_at' => now()]);
        $this->deny($authorize);
        self::assertDatabaseHas('clearance_delegation_ceilings', ['delegation_id' => $delegation->value]);
    }

    public function test_elapsed_clearance_cannot_be_extended_before_expiry_is_materialized(): void
    {
        [, $root, $session] = $this->policyRoot();
        $organization = $this->business('organization');
        [$target] = $this->account($organization);
        $elements = FoundationDataElements::registry();
        $writer = new SensitiveClearanceGovernance($elements);
        $authority = new AuthenticatedDataProtectionChange($this->evaluator,
            new ClearanceManagementCeilings($this->evaluator), $elements, $root, $session, self::SECRET, $this);
        $grant = CanonicalIdentifier::generate();
        $writer->grant($organization, new SensitiveClearanceGrant($grant->value, 'user', $target->account->value,
            $organization->id->value, 'normal_sessions', 'sessions.view_other', 'state', $target->account->value,
            'Active', new \DateTimeImmutable('-2 minutes'), new \DateTimeImmutable('-1 minute')),
            $root->account, 'Elapsed test grant', $authority);
        $this->deny(fn () => $writer->modify($organization, $grant, 1, ['ends_at' => null],
            $root->account, 'Attempt to extend expired grant', $authority));
        self::assertSame(1, ClearanceDependencyLifecycle::reconcileExpiry(10));
        self::assertSame(0, ClearanceDependencyLifecycle::reconcileExpiry(10));
        self::assertDatabaseHas('sensitive_clearance_grants', ['id' => $grant->value, 'state' => 'Expired']);
    }

    public function test_session_projection_enforces_exact_clearance_and_selector_semantics(): void
    {
        [$main, $root, $rootSession] = $this->policyRoot();
        $organization = $this->business('organization');
        [$actor, $session] = $this->account($organization);
        [$subject, $record] = $this->account($organization);
        [, $differentRecord] = $this->account($organization);
        $this->scopeRow($actor, $organization, 'Self');
        $this->grant($actor, 'sessions.view_other');
        $elements = FoundationDataElements::registry();
        $resolver = new DatabaseClearanceResolver(elements: $elements);
        $classification = new DatabaseEffectiveClassificationResolver($elements);
        $access = new DataProtectionAccess($this->evaluator, $resolver, $classification, $elements);
        $this->deny(fn () => $access->sessionProjection($actor, $session, self::SECRET, $subject->account, [$differentRecord]));
        $this->deny(fn () => $access->sessionProjection($actor, $session, self::SECRET, $subject->account, [$record]));
        $writer = new SensitiveClearanceGovernance($elements);
        $authority = new AuthenticatedDataProtectionChange($this->evaluator,
            new ClearanceManagementCeilings($this->evaluator), $elements, $root, $rootSession, self::SECRET, $this);
        $issue = function (ClearanceSelector $selector, array $selected = []) use ($writer, $authority,
            $organization, $actor, $record, $root): CanonicalIdentifier {
            $id = CanonicalIdentifier::generate();

            return $writer->grant($organization, new SensitiveClearanceGrant($id->value, 'user', $actor->account->value,
                $organization->id->value, 'normal_sessions', 'sessions.view_other', 'id', $record->value, 'Active',
                new \DateTimeImmutable('-1 minute'), null), $root->account, 'Exact projection selector', $authority, $selector, $selected);
        };
        $selected = $issue(ClearanceSelector::Selected);
        self::assertSame([['id' => $record->value, 'client' => 'web']],
            $access->sessionProjection($actor, $session, self::SECRET, $subject->account, [$record]));
        $configuration = new OrganizationClassificationGovernance($elements);
        $client = $elements->get('normal_sessions', 'client')->identity;
        $configuration->strengthen($organization, $client, $organization->id, 0, $root->account,
            'Strengthen the exact client projection', $authority);
        self::assertSame([['id' => $record->value]],
            $access->sessionProjection($actor, $session, self::SECRET, $subject->account, [$record]));
        $ledger = new SessionLedger($this->verifier,
            new TotpAuthenticator(new RestrictedProofs($this->verifier, new DeliveredOtp($this->verifier)), $this->verifier),
            $this, new SessionPolicy);
        self::assertSame([['id' => $session->value, 'current' => true]],
            $ledger->ownActive($actor->account, $session, self::SECRET));
        $configuration->remove($organization, $client, $organization->id, 1, $root->account,
            'Remove authorized Organization strengthening', $authority);
        self::assertSame(['Strengthened', 'Removed'],
            array_column($configuration->history($organization, $organization->id, $client, $authority), 'event'));
        self::assertSame([['id' => $record->value, 'client' => 'web']],
            $access->sessionProjection($actor, $session, self::SECRET, $subject->account, [$record]));
        $subset = $issue(ClearanceSelector::Selected, ['foundation.normal-sessions.id', 'foundation.normal-sessions.state']);
        self::assertSame([['id' => $record->value, 'client' => 'web', 'state' => 'Active']],
            $access->sessionProjection($actor, $session, self::SECRET, $subject->account, [$record]));
        $this->assertDatabaseHas('sensitive_clearance_history', ['grant_id' => $subset->value, 'version' => 1]);
        $fixed = $issue(ClearanceSelector::CurrentEligibleSnapshot);
        self::assertSame([['id' => $record->value, 'client' => 'web', 'state' => 'Active']],
            $access->sessionProjection($actor, $session, self::SECRET, $subject->account, [$record]));
        $writer->transition($organization, $selected, 1, 'Revoked', $root->account, 'Revoke one source', $authority);
        $remaining = $writer->visibleRemainingSources($organization, $selected, $actor->account, 'id', $authority);
        sort($remaining);
        $expected = [$fixed->value, $subset->value];
        sort($expected);
        self::assertSame($expected, $remaining);
        $unqualified = new AuthenticatedDataProtectionChange($this->evaluator, new ClearanceManagementCeilings($this->evaluator),
            $elements, $actor, $session, self::SECRET, $this);
        $this->deny(fn () => $writer->visibleRemainingSources($organization, $selected, $actor->account, 'id', $unqualified));
        $elements->register(new DataElement('normal_sessions', 'new_safe_field', 'sensitive',
            clearanceOperations: ['sessions.view_other']));
        $newField = new ClearanceContext($organization->id->value, 'normal_sessions', 'sessions.view_other',
            'new_safe_field', $record->value, true);
        $now = new \DateTimeImmutable;
        self::assertFalse($resolver->resolve($newField, $actor->account->value, $now)->sensitive);
        $dynamic = $issue(ClearanceSelector::ExplicitDynamicEligible);
        $elements->register(new DataElement('normal_sessions', 'later_safe_field', 'sensitive',
            clearanceOperations: ['sessions.view_other']));
        $future = new ClearanceContext($organization->id->value, 'normal_sessions', 'sessions.view_other',
            'later_safe_field', $record->value, true);
        self::assertSame([$dynamic->value], $resolver->resolve($future, $actor->account->value, new \DateTimeImmutable)->grantIds);
        $this->assertDatabaseHas('sensitive_clearance_history', ['grant_id' => $selected->value, 'version' => 1]);
        $this->assertDatabaseHas('sensitive_clearance_history', ['grant_id' => $fixed->value, 'version' => 1]);
        $secret = new ClearanceContext($organization->id->value, 'normal_sessions', 'sessions.view_other',
            'secret_verifier', $record->value, true);
        self::assertFalse($resolver->resolve($secret, $actor->account->value, new \DateTimeImmutable)->sensitive);
    }

    public function test_account_restriction_requires_durable_clearance_review_and_termination_preserves_history(): void
    {
        [, $root, $session] = $this->policyRoot();
        $owner = $this->business('organization');
        [$subject] = $this->account($owner);
        $elements = FoundationDataElements::registry();
        $writer = new SensitiveClearanceGovernance($elements);
        $authority = new AuthenticatedDataProtectionChange($this->evaluator,
            new ClearanceManagementCeilings($this->evaluator), $elements, $root, $session, self::SECRET, $this);
        $grant = CanonicalIdentifier::generate();
        $writer->grant($owner, new SensitiveClearanceGrant($grant->value, 'user', $subject->account->value,
            $owner->id->value, 'normal_sessions', 'sessions.view_other', 'state', $subject->account->value,
            'Active', new \DateTimeImmutable('-1 minute'), null), $root->account, 'Initial grant', $authority);
        $resolver = new DatabaseClearanceResolver;
        $context = new ClearanceContext($owner->id->value, 'normal_sessions', 'sessions.view_other',
            'state', $subject->account->value, true);
        $hasClearance = fn () => $resolver->resolve($context, $subject->account->value, new \DateTimeImmutable)->sensitive;
        self::assertTrue($hasClearance());
        $this->accountState($subject, 'Active', 'Locked', 3);
        self::assertFalse($hasClearance());
        $this->accountState($subject, 'Locked', 'Active', 4);
        self::assertFalse($hasClearance());
        $review = new ClearanceAccountRestoration;
        $review->review($owner, $grant, 1, $subject->account, $root->account, 'Revalidate restored Account', $authority);
        self::assertTrue($hasClearance());
        $this->accountState($subject, 'Active', 'Suspended', 5);
        $this->accountState($subject, 'Suspended', 'Active', 6);
        self::assertFalse($hasClearance());
        (new AccountStateWriter)->write($subject->account, AccountState::Active,
            AccountState::Terminated, 6, $root->account->value, 'Terminate exact Account');
        self::assertDatabaseHas('sensitive_clearance_grants', ['id' => $grant->value, 'state' => 'Terminated', 'version' => 2]);
        self::assertDatabaseHas('sensitive_clearance_history', ['grant_id' => $grant->value, 'event' => 'Terminated', 'actor_id' => null]);
    }

    public function test_explicit_clearance_restoration_uses_actual_suspension_history(): void
    {
        [, $root, $session] = $this->policyRoot();
        $owner = $this->business('organization');
        [$subject, $target] = $this->account($owner);
        $elements = FoundationDataElements::registry();
        $writer = new SensitiveClearanceGovernance($elements);
        $authority = new AuthenticatedDataProtectionChange($this->evaluator,
            new ClearanceManagementCeilings($this->evaluator), $elements, $root, $session, self::SECRET, $this);
        $grant = CanonicalIdentifier::generate();
        $writer->grant($owner, new SensitiveClearanceGrant($grant->value, 'user', $subject->account->value,
            $owner->id->value, 'normal_sessions', 'sessions.view_other', 'state', $target->value,
            'Active', new \DateTimeImmutable('-1 minute'), null), $root->account, 'Initial grant', $authority);
        $writer->transition($owner, $grant, 1, 'Suspended', $root->account, 'Suspend', $authority);
        self::assertSame(3, $writer->transition($owner, $grant, 2, 'Active', $root->account, 'Restore', $authority));
        $id = DB::table('sensitive_clearance_history')->where('grant_id', $grant->value)->where('version', 2)->value('id');
        $restoredFrom = DB::table('sensitive_clearance_history')->where('grant_id', $grant->value)->where('version', 3)
            ->value(DB::raw("snapshot->'restoration'->>'source_reference'"));
        self::assertSame($id, $restoredFrom);
        DB::statement('SET CONSTRAINTS clearance_transition_history_required IMMEDIATE');
    }

    public function test_classification_child_boundary_requires_scope_in_addition_to_governing_organization(): void
    {
        $owner = $this->business('organization');
        $child = $this->business('shop', $owner);
        $foreign = $this->business('organization');
        [$actor, $session] = $this->account($owner);
        $this->grant($actor, 'classifications.customize');
        $this->scopeRow($actor, $owner, 'Self');
        $this->associate($actor, $child);
        $evaluate = fn (CanonicalIdentifier $target) => $this->evaluator->dataProtectionManagement($actor, $session,
            self::SECRET, 'classifications.customize', $owner, classificationTarget: $target);
        self::assertSame('independent', $evaluate($owner->id)->source);
        $this->deny(fn () => $evaluate($child->id));
        $this->scopeRow($actor, $child, 'Selected');
        self::assertSame('independent', $evaluate($child->id)->source);
        $this->deny(fn () => $evaluate($foreign->id));
    }

    public function test_scope_regrant_requires_review_of_the_affected_clearance_source(): void
    {
        [, $root, $rootSession] = $this->policyRoot();
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner);
        [$subject, $record] = $this->account($owner);
        $this->grant($actor, 'sessions.view_other');
        $this->scopeRow($actor, $owner, 'Self');
        $elements = FoundationDataElements::registry();
        $writer = new SensitiveClearanceGovernance($elements);
        $authority = new AuthenticatedDataProtectionChange($this->evaluator,
            new ClearanceManagementCeilings($this->evaluator), $elements, $root, $rootSession, self::SECRET, $this);
        $grant = CanonicalIdentifier::generate();
        $writer->grant($owner, new SensitiveClearanceGrant($grant->value, 'user', $actor->account->value,
            $owner->id->value, 'normal_sessions', 'sessions.view_other', 'id', $record->value,
            'Active', new \DateTimeImmutable('-1 minute'), null), $root->account, 'Scoped grant', $authority);
        $access = new DataProtectionAccess($this->evaluator, new DatabaseClearanceResolver,
            new DatabaseEffectiveClassificationResolver($elements), $elements);
        $project = fn () => $access->sessionProjection($actor, $session, self::SECRET, $subject->account, [$record]);
        self::assertSame($record->value, $project()[0]['id']);
        $this->scopeRow($actor, $owner, 'Selected');
        DB::table('authorization_scope_mappings')->where('account_id', $actor->account->value)
            ->where('selector', 'Self')->update(['ended_at' => now()]);
        self::assertSame($record->value, $project()[0]['id']);
        DB::table('authorization_scope_mappings')->where('account_id', $actor->account->value)
            ->where('selector', 'Selected')->update(['ended_at' => now()]);
        $this->deny($project);
        $this->scopeRow($actor, $owner, 'Self');
        $this->deny($project);
        (new ClearanceScopeRestoration)->review($owner, $grant, 1, $actor->account,
            $owner, $root->account, 'Review exact restored Scope', $authority);
        self::assertSame($record->value, $project()[0]['id']);
        self::assertDatabaseHas('clearance_scope_restoration_reviews', ['grant_id' => $grant->value, 'grant_version' => 1]);
    }

    public function test_association_reactivation_requires_review_for_the_exact_affected_session_scope(): void
    {
        [, $root, $rootSession] = $this->policyRoot();
        $owner = $this->business('organization');
        $unit = $this->business('shop', $owner);
        [$actor, $session] = $this->account($owner);
        [$subject, $record] = $this->account($owner);
        [$other, $otherRecord] = $this->account($owner);
        $this->grant($actor, 'sessions.view_other');
        $this->scopeRow($actor, $owner, 'Self');
        $this->scopeRow($actor, $unit, 'Selected');
        $this->associate($actor, $unit);
        $this->associate($subject, $unit);
        $elements = FoundationDataElements::registry();
        $writer = new SensitiveClearanceGovernance($elements);
        $authority = new AuthenticatedDataProtectionChange($this->evaluator,
            new ClearanceManagementCeilings($this->evaluator), $elements, $root, $rootSession, self::SECRET, $this);
        $issue = function (CanonicalIdentifier $target) use ($writer, $owner, $actor, $root, $authority): CanonicalIdentifier {
            $grant = CanonicalIdentifier::generate();
            $writer->grant($owner, new SensitiveClearanceGrant($grant->value, 'user', $actor->account->value,
                $owner->id->value, 'normal_sessions', 'sessions.view_other', 'id', $target->value,
                'Active', new \DateTimeImmutable('-1 minute'), null), $root->account, 'Scoped grant', $authority);

            return $grant;
        };
        $grant = $issue($record);
        $otherGrant = $issue($otherRecord);
        $access = new DataProtectionAccess($this->evaluator, new DatabaseClearanceResolver,
            new DatabaseEffectiveClassificationResolver($elements), $elements);
        $project = fn () => $access->sessionProjection($actor, $session, self::SECRET, $subject->account, [$record]);
        $unrelated = fn () => $access->sessionProjection($actor, $session, self::SECRET, $other->account, [$otherRecord]);
        self::assertSame($record->value, $project()[0]['id']);
        $association = new UnitAssociationLifecycle($this->evaluator, $this);
        $change = fn (AssociationAction $action, int $version) => $association->change($root, $rootSession, self::SECRET,
            $actor->account, $unit->id, $action, $version, 'Fixture association');
        $loss = $change(AssociationAction::Suspend, 1);
        $this->deny($project);
        $change(AssociationAction::Activate, 2);
        $this->deny($project);
        self::assertSame($otherRecord->value, $unrelated()[0]['id']);
        $review = fn (CanonicalIdentifier $source) => (new ClearanceScopeRestoration)->review($owner, $source, 1, $actor->account,
            $owner, $root->account, 'Review the affected unit', $authority, $unit->id);
        $this->deny(fn () => $review($otherGrant));
        try {
            DB::transaction(function () use ($review, $grant): void {
                $review($grant);
                throw new InvalidArgumentException('Roll back the exact association review.');
            });
        } catch (InvalidArgumentException) {
            self::assertDatabaseMissing('clearance_association_restoration_reviews', ['grant_id' => $grant->value]);
        }
        $this->deny($project);
        $review($grant);
        self::assertSame($record->value, $project()[0]['id']);
        self::assertDatabaseHas('clearance_association_restoration_reviews',
            ['grant_id' => $grant->value, 'association_id' => $loss->value, 'association_version' => 2]);
        $change(AssociationAction::Suspend, 3);
        $change(AssociationAction::Activate, 4);
        $this->deny($project);
        $review($grant);
        self::assertSame($record->value, $project()[0]['id']);
        // Historical scope effect is not reconstructed; the strict schema records
        // the safeguard requirement explicitly.
        DB::table('user_business_associations')->where('id', $loss->value)->update(['suspended_at' => now()]);
        DB::table('user_business_association_history')->insert([
            'association_id' => $loss->value, 'version' => 6, 'action' => 'suspend',
            'actor_id' => $root->account->value, 'actor_context_id' => $owner->id->value,
            'reason' => 'Historical Scope restoration review', 'recorded_at' => DB::raw('clock_timestamp()'),
        ]);
        DB::table('user_business_associations')->where('id', $loss->value)->update(['suspended_at' => null]);
        DB::table('user_business_association_history')->insert([
            'association_id' => $loss->value, 'version' => 7, 'action' => 'activate',
            'actor_id' => $root->account->value, 'actor_context_id' => $owner->id->value,
            'reason' => 'Association reactivation', 'recorded_at' => DB::raw('clock_timestamp()'),
        ]);
        $this->deny($project);
        $review($grant);
        self::assertSame($record->value, $project()[0]['id']);
        self::assertDatabaseHas('clearance_association_restoration_reviews',
            ['grant_id' => $grant->value, 'association_id' => $loss->value, 'association_version' => 6]);
    }

    public function test_closed_business_reconciles_only_its_dependent_clearance(): void
    {
        [, $root, $session] = $this->policyRoot();
        $owner = $this->business('organization');
        $unrelated = $this->business('organization');
        $elements = FoundationDataElements::registry();
        $writer = new SensitiveClearanceGovernance($elements);
        $authority = new AuthenticatedDataProtectionChange($this->evaluator,
            new ClearanceManagementCeilings($this->evaluator), $elements, $root, $session, self::SECRET, $this);
        $issue = function (RoleOwner $organization) use ($writer, $authority, $root): CanonicalIdentifier {
            [$subject] = $this->account($organization);
            $grant = CanonicalIdentifier::generate();

            return $writer->grant($organization, new SensitiveClearanceGrant($grant->value, 'user', $subject->account->value,
                $organization->id->value, 'normal_sessions', 'sessions.view_other', 'state', $subject->account->value,
                'Active', new \DateTimeImmutable('-1 minute'), null), $root->account, 'Scoped grant', $authority);
        };
        $affected = $issue($owner);
        $unaffected = $issue($unrelated);
        $operation = CanonicalIdentifier::generate()->value;
        $reconcile = fn () => ClearanceDependencyLifecycle::businessClosed($owner->id, 3, $operation);
        $this->deny($reconcile);
        DB::table('business_entities')->where('id', $owner->id->value)->update([
            'state' => 'Closed', 'version' => 3, 'lifecycle_operation_id' => $operation, 'lifecycle_actor' => 'Fixture',
            'lifecycle_reason' => 'Close exact Business', 'lifecycle_effective_at' => now(),
        ]);
        $reconcile();
        self::assertDatabaseHas('sensitive_clearance_grants', ['id' => $affected->value, 'state' => 'Terminated', 'version' => 2]);
        self::assertDatabaseHas('sensitive_clearance_grants', ['id' => $unaffected->value, 'state' => 'Active', 'version' => 1]);
        DB::statement('SET CONSTRAINTS clearance_transition_history_required IMMEDIATE');
    }

    public function test_session_target_restoration_and_termination_apply_to_the_exact_record_boundary(): void
    {
        [, $root, $rootSession] = $this->policyRoot();
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner);
        [$subject, $record] = $this->account($owner);
        $this->grant($actor, 'sessions.view_other');
        $this->scopeRow($actor, $owner, 'Self');
        $elements = FoundationDataElements::registry();
        $writer = new SensitiveClearanceGovernance($elements);
        $authority = new AuthenticatedDataProtectionChange($this->evaluator,
            new ClearanceManagementCeilings($this->evaluator), $elements, $root, $rootSession, self::SECRET, $this);
        $grant = CanonicalIdentifier::generate();
        $writer->grant($owner, new SensitiveClearanceGrant($grant->value, 'user', $actor->account->value,
            $owner->id->value, 'normal_sessions', 'sessions.view_other', 'id', $record->value,
            'Active', new \DateTimeImmutable('-1 minute'), null), $root->account, 'Scoped grant', $authority);
        $access = new DataProtectionAccess($this->evaluator, new DatabaseClearanceResolver,
            new DatabaseEffectiveClassificationResolver($elements), $elements);
        $project = fn () => $access->sessionProjection($actor, $session, self::SECRET, $subject->account, [$record]);
        self::assertSame($record->value, $project()[0]['id']);
        $this->accountState($subject, 'Active', 'Suspended', 3);
        $this->deny($project);
        $this->accountState($subject, 'Suspended', 'Active', 4);
        $this->deny($project);
        (new ClearanceAccountRestoration)->review($owner, $grant, 1, $subject->account,
            $root->account, 'Review target eligibility restoration', $authority);
        self::assertSame($record->value, $project()[0]['id']);
        (new AccountStateWriter)->write($subject->account, AccountState::Active,
            AccountState::Terminated, 4, $root->account->value, 'Terminate session target Account');
        self::assertDatabaseHas('sensitive_clearance_grants', ['id' => $grant->value, 'state' => 'Terminated']);
        $history = $writer->history($owner, $grant, $authority);
        self::assertSame(['Granted', 'Terminated'], array_column($history, 'event'));
        self::assertSame(['version', 'event', 'state', 'recorded_at'], array_keys($history[1]));
        $ordinary = new AuthenticatedDataProtectionChange($this->evaluator,
            new ClearanceManagementCeilings($this->evaluator), $elements, $actor, $session, self::SECRET, $this);
        $this->deny(fn () => $writer->history($owner, $grant, $ordinary));
    }

    public function test_reviewer_binding_fence_assertion_checks_the_actual_postgresql_lock(): void
    {
        $this->deny(fn () => SecurityChangeFence::assertHeld());
        DB::select("SELECT pg_advisory_xact_lock_shared(hashtextextended('cbms-independent-administrative-paths', 0))");
        $this->deny(fn () => SecurityChangeFence::assertHeld());
        SecurityChangeFence::acquire();
        SecurityChangeFence::assertHeld();
        self::assertGreaterThan(0, DB::transactionLevel());
    }

    public function test_authenticated_clearance_mutation_authority_requires_a_real_preheld_fence(): void
    {
        $organization = $this->business('organization');
        [$actor, $session] = $this->account($organization);
        $adapter = new AuthenticatedDataProtectionChange($this->evaluator,
            new ClearanceManagementCeilings($this->evaluator), FoundationDataElements::registry(),
            $actor, $session, self::SECRET, $this);
        $this->deny(fn () => SecurityChangeFence::assertHeld());
        $change = new DataProtectionChange('clearances.grant', $organization,
            CanonicalIdentifier::generate(), [], [], []);

        $this->deny(fn () => $adapter->authorize($change));
    }

    public function test_reviewer_selectors_resolve_current_individuals_without_conferring_review_authority(): void
    {
        $owner = $this->business('organization');
        $other = $this->business('organization');
        [$first, $session] = $this->account($owner);
        [$second] = $this->account($owner);
        [$foreign] = $this->account($other);
        [$subject, $target] = $this->account($owner);
        $roles = new EntityRoles($this->catalogue, new RoleTemplates($this->catalogue, $this), $this);
        $role = $roles->create($owner, 'Review selector', '', []);
        $otherRole = $roles->create($other, 'Foreign selector', '', []);
        $assignment = $roles->assign($owner, $role, 1, $first->account);
        $roles->assign($owner, $role, 1, $second->account);
        $roles->assign($other, $otherRole, 1, $foreign->account);
        $stage = new ApprovalStage('review', 0, 1, [
            ['kind' => 'user', 'reference' => $first->account->value],
            ['kind' => 'role', 'reference' => $role->value],
            ['kind' => 'role', 'reference' => $otherRole->value],
            ['kind' => 'user', 'reference' => $foreign->account->value],
        ]);
        $selectors = new ApprovalReviewerSelectors;
        $expected = [$first->account->value, $second->account->value];
        sort($expected, SORT_STRING);
        self::assertSame($expected, array_column($selectors->resolve($stage, $owner), 'reference'));
        $this->scopeRow($first, $owner, 'Self');
        $this->deny(fn () => $this->evaluator->sessionRecords($first, $session, self::SECRET,
            SessionAdministrationOperation::RevokeSelected->reviewPermission(), $subject->account, [$target]));
        $roleOnly = new ApprovalStage('role-only', 0, 1, [['kind' => 'role', 'reference' => $role->value]]);
        $this->accountState($second, 'Active', 'Suspended', 3);
        self::assertSame([$first->account->value], array_column($selectors->resolve($roleOnly, $owner), 'reference'));
        $this->accountState($second, 'Suspended', 'Active', 4);
        $roles->revoke($owner, $role, 1, $assignment);
        self::assertSame([$second->account->value], array_column($selectors->resolve($roleOnly, $owner), 'reference'));
        $roles->transition($owner, $role, 1, 'Inactive');
        self::assertSame([], $selectors->resolve($roleOnly, $owner));
        self::assertDatabaseHas('authorization_role_assignments', ['id' => $assignment->value, 'account_id' => $first->account->value]);
    }

    public function test_selected_reviewer_candidates_require_current_exact_independent_review_authority(): void
    {
        $owner = $this->business('organization');
        $other = $this->business('organization');
        [$candidate] = $this->account($owner);
        [$subject, $target] = $this->account($owner);
        [, $foreign] = $this->account($other);
        $operation = SessionAdministrationOperation::RevokeSelected;
        $stage = new ApprovalStage('exact-review', 0, 1, [['kind' => 'user', 'reference' => $candidate->account->value]]);
        $pool = new SessionAdministrationReviewerCandidates(new ApprovalReviewerSelectors, $this->evaluator);
        $resolve = fn () => $pool->resolve($stage, $owner, $operation, $subject->account, [$target]);
        self::assertSame([], $resolve());
        $check = fn () => $this->evaluator->sessionReviewerCandidate($candidate->account, $owner, $operation, $subject->account, [$target]);
        self::assertFalse($check());
        $grant = $this->grant($candidate, $operation->reviewPermission());
        self::assertFalse($check(), 'Review Permission does not provide Scope.');
        $this->scopeRow($candidate, $owner, 'Self');
        self::assertTrue($check());
        self::assertSame([['kind' => 'user', 'reference' => $candidate->account->value]], $resolve());
        self::assertFalse($this->evaluator->sessionReviewerCandidate($candidate->account, $other, $operation, $subject->account, [$target]));
        self::assertFalse($this->evaluator->sessionReviewerCandidate($candidate->account, $owner, $operation, $subject->account, [$foreign]));
        self::assertFalse($this->evaluator->sessionReviewerCandidate($candidate->account, $owner, $operation, $subject->account, [$target, $target]));
        self::assertFalse($this->evaluator->sessionReviewerCandidate($candidate->account, $owner, $operation, $candidate->account, [$target]));
        $this->accountState($candidate, 'Active', 'Suspended', 3);
        self::assertFalse($check());
        $this->accountState($candidate, 'Suspended', 'Active', 4);
        self::assertTrue($check());
        DB::table('authorization_direct_grants')->where('id', $grant)->update(['ended_at' => now()]);
        self::assertFalse($check());
        self::assertSame([], $resolve());
        self::assertDatabaseHas('normal_sessions', ['id' => $target->value, 'state' => 'Active']);
    }

    public function test_session_review_permission_is_independent_of_execution_and_exact_to_target_account(): void
    {
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner);
        [$subject, $target] = $this->account($owner);
        [, $foreign] = $this->account($owner);
        $this->scopeRow($actor, $owner, 'Self');
        foreach (SessionAdministrationOperation::cases() as $operation) {
            $executionCandidate = fn () => $this->evaluator->sessionExecutionCandidate($actor->account, $owner,
                $operation, $subject->account, [$target]);
            $review = fn () => $this->evaluator->sessionRecords($actor, $session, self::SECRET,
                $operation->reviewPermission(), $subject->account, [$target]);
            $this->deny($review);
            self::assertFalse($executionCandidate());
            $executionGrant = $this->grant($actor, $operation->value);
            self::assertTrue($executionCandidate());
            self::assertFalse($this->evaluator->sessionExecutionCandidate($actor->account, $owner,
                $operation, $subject->account, [$foreign]));
            $this->deny($review);
            $grant = $this->grant($actor, $operation->reviewPermission());
            $review();
            $this->deny(fn () => $this->evaluator->sessionRecords($actor, $session, self::SECRET,
                $operation->reviewPermission(), $subject->account, [$foreign]));
            DB::table('authorization_direct_grants')->where('id', $grant)->update(['ended_at' => now()]);
            $this->deny($review);
            self::assertTrue($executionCandidate());
            DB::table('authorization_direct_grants')->where('id', $executionGrant)->update(['ended_at' => now()]);
            self::assertFalse($executionCandidate());
        }
        self::assertDatabaseHas('normal_sessions', ['id' => $target->value, 'state' => 'Active']);
    }

    public function test_session_approval_context_uses_current_execution_authority_and_exact_generation(): void
    {
        $owner = $this->business('organization');
        [$actor] = $this->account($owner);
        [$subject, $record] = $this->account($owner);
        $operation = SessionAdministrationOperation::RevokeSelected;
        $generation = (int) DB::table('normal_sessions')->where('id', $record->value)->value('generation');
        $targets = [new SessionAdministrationTarget($record, $generation)];
        $factory = new SessionAdministrationApprovalContext($this->evaluator);
        SecurityChangeFence::acquire();
        $current = fn () => $factory->current($actor->account, $owner, $operation, $subject->account, $targets);
        $this->deny($current);

        $grant = $this->grant($actor, $operation->value);
        $this->scopeRow($actor, $owner, 'Self');
        $context = $current();
        self::assertSame($actor->account->value, $context->actorReference);
        self::assertSame($subject->account->value, $context->targetReference);
        self::assertSame([$subject->account->value], $context->beneficiaryReferences);
        self::assertSame(['target_count' => 1], $context->facts);
        self::assertFalse($context->protectedOwner);

        $this->deny(fn () => $factory->current($actor->account, $owner, $operation, $subject->account,
            [new SessionAdministrationTarget($record, $generation + 1)]));
        DB::table('authorization_direct_grants')->where('id', $grant)->update(['ended_at' => now()]);
        $this->deny($current);
        self::assertDatabaseHas('normal_sessions', ['id' => $record->value, 'state' => 'Active']);
    }

    public function test_review_permission_never_confers_execution_and_ordinary_delegation_cannot_confer_review(): void
    {
        $owner = $this->business('organization');
        [$issuer, $issuerSession] = $this->account($owner);
        [$recipient, $recipientSession] = $this->account($owner);
        [$subject, $target] = $this->account($owner);
        $this->scopeRow($issuer, $owner, 'Self');
        $this->scopeRow($recipient, $owner, 'Self');
        $operation = SessionAdministrationOperation::RevokeSelected;
        $key = $operation->reviewPermission();
        $permission = $this->permission($key);
        $this->grant($issuer, $key);
        $this->grant($issuer, $key, 'manage');
        $this->grant($issuer, 'delegations.issue');
        $this->evaluator->sessionRecords($issuer, $issuerSession, self::SECRET, $key, $subject->account, [$target]);
        $this->deny(fn () => $this->evaluator->sessionRecords($issuer, $issuerSession, self::SECRET,
            $operation->value, $subject->account, [$target]));
        $this->eligible($permission, 'operational');
        $engine = new AuthorityDelegations;
        $now = CarbonImmutable::now();
        $delegation = $engine->create($this, $issuer->account, $owner, $recipient->account, $owner, $owner,
            $permission, 'operational', [], $now, $now->addMinutes(5), 'Ordinary delegation is not a Review Capability');
        self::assertNotEmpty($engine->effective($recipient->account, $owner, $owner, $permission));
        $this->deny(fn () => $this->evaluator->sessionRecords($recipient, $recipientSession, self::SECRET,
            $key, $subject->account, [$target]));
        self::assertDatabaseHas('authorization_delegations', ['id' => $delegation->value, 'state' => 'Active']);
        self::assertDatabaseHas('normal_sessions', ['id' => $target->value, 'state' => 'Active']);
    }

    public function test_session_review_projection_requires_independent_exact_operation_and_field_clearance(): void
    {
        [, $root, $rootSession] = $this->policyRoot();
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner);
        [$subject, $record] = $this->account($owner);
        $operation = SessionAdministrationOperation::RevokeSelected;
        $reviewGrant = $this->grant($actor, $operation->reviewPermission());
        $this->grant($actor, SessionAdministrationOperation::BulkRevoke->reviewPermission());
        $this->scopeRow($actor, $owner, 'Self');
        $elements = FoundationDataElements::registry();
        $access = new DataProtectionAccess($this->evaluator, new DatabaseClearanceResolver,
            new DatabaseEffectiveClassificationResolver($elements), $elements);
        $project = fn () => $access->sessionReviewProjection($actor->account, $owner, $operation, $subject->account, [$record]);
        $this->deny($project);
        $writer = new SensitiveClearanceGovernance($elements);
        $authority = new AuthenticatedDataProtectionChange($this->evaluator,
            new ClearanceManagementCeilings($this->evaluator), $elements, $root, $rootSession, self::SECRET, $this);
        foreach (['id', 'state', 'generation'] as $field) {
            $writer->grant($owner, new SensitiveClearanceGrant(CanonicalIdentifier::generate()->value, 'user', $actor->account->value,
                $owner->id->value, 'normal_sessions', $operation->reviewPermission(), $field, $record->value,
                'Active', new \DateTimeImmutable('-1 minute'), null), $root->account, 'Exact review projection Clearance', $authority);
            if ($field !== 'generation') {
                $this->deny($project);
            }
        }
        [$requester] = $this->account($owner);
        $this->grant($requester, $operation->reviewPermission());
        $this->scopeRow($requester, $owner, 'Self');
        foreach (['id', 'state', 'generation'] as $field) {
            $writer->grant($owner, new SensitiveClearanceGrant(CanonicalIdentifier::generate()->value, 'user', $requester->account->value,
                $owner->id->value, 'normal_sessions', $operation->reviewPermission(), $field, $record->value,
                'Active', new \DateTimeImmutable('-1 minute'), null), $root->account, 'Otherwise eligible requester review fixture', $authority);
        }
        self::assertNotEmpty($access->sessionReviewProjection($requester->account, $owner, $operation, $subject->account, [$record]));
        $generation = (int) DB::table('normal_sessions')->where('id', $record->value)->value('generation');
        self::assertSame([['id' => $record->value, 'state' => 'Active', 'generation' => $generation]], $project());
        $request = ApprovalResolutionContext::fromVerifiedFacts($requester->account->value, 'organization', $owner->id->value,
            $operation->value, $subject->account->value, beneficiaryReferences: [$subject->account->value], facts: $operation->conditionFacts(1));
        $binding = new SessionAdministrationReviewerBinding(
            new SessionAdministrationReviewerCandidates(new ApprovalReviewerSelectors, $this->evaluator), $access, $this->evaluator,
            $owner, $request, $operation, $subject->account, [new SessionAdministrationTarget($record, $generation)]);
        $stage = new ApprovalStage('review', 0, 1, [
            ['kind' => 'user', 'reference' => $actor->account->value],
            ['kind' => 'user', 'reference' => $requester->account->value],
            ['kind' => 'user', 'reference' => $subject->account->value],
        ]);
        self::assertSame([['kind' => 'user', 'reference' => $actor->account->value]], $binding->resolveCandidates($stage, $request));
        self::assertFalse($binding->isEligible($requester->account->value, $request, $subject->account->value, $operation->value));
        self::assertFalse($binding->isEligible($subject->account->value, $request, $subject->account->value, $operation->value));
        $beneficiaryRequest = ApprovalResolutionContext::fromVerifiedFacts($requester->account->value, 'organization', $owner->id->value,
            $operation->value, $subject->account->value, beneficiaryReferences: [$subject->account->value, $actor->account->value],
            facts: $operation->conditionFacts(1));
        $beneficiaryBinding = new SessionAdministrationReviewerBinding(
            new SessionAdministrationReviewerCandidates(new ApprovalReviewerSelectors, $this->evaluator), $access, $this->evaluator,
            $owner, $beneficiaryRequest, $operation, $subject->account, [new SessionAdministrationTarget($record, $generation)]);
        self::assertFalse($beneficiaryBinding->isEligible($actor->account->value, $beneficiaryRequest, $subject->account->value, $operation->value));
        $wrongContext = ApprovalResolutionContext::fromVerifiedFacts($requester->account->value, 'organization', CanonicalIdentifier::generate()->value,
            $operation->value, $subject->account->value, beneficiaryReferences: [$subject->account->value], facts: $operation->conditionFacts(1));
        self::assertFalse($binding->isEligible($actor->account->value, $wrongContext, $subject->account->value, $operation->value));
        self::assertFalse($binding->isEligible($actor->account->value, $request, $subject->account->value,
            SessionAdministrationOperation::BulkRevoke->value));
        $decision = ApprovalResolutionContext::fromVerifiedFacts($actor->account->value, 'organization', $owner->id->value,
            $operation->value, $subject->account->value, beneficiaryReferences: [$subject->account->value], facts: $operation->conditionFacts(1));
        $binding->authorizeDecision($actor, $session, self::SECRET, $decision);
        $this->deny(fn () => $binding->authorizeDecision($actor, $session, 'wrong-session-secret', $decision));
        self::assertSame(['operation' => $operation->value, 'targets' => $project()], $binding->safeReviewerView($actor->account->value, $request));
        $this->sessionLedger->refresh($subject->account, $record, self::SECRET);
        self::assertFalse($binding->isEligible($actor->account->value, $request, $subject->account->value, $operation->value));
        try {
            $binding->safeReviewerView($actor->account->value, $request);
            self::fail('Changed target generation disclosed a stale review snapshot.');
        } catch (ApprovalSecureError) {
            self::addToAssertionCount(1);
        }

        $this->deny(fn () => $access->sessionReviewProjection($actor->account, $owner,
            SessionAdministrationOperation::BulkRevoke, $subject->account, [$record]));
        $this->grant($actor, $operation->value);
        $this->deny(fn () => $access->assertSessionWrite($actor, $session, self::SECRET,
            $operation->value, $subject->account, [$record]));
        DB::table('authorization_direct_grants')->where('id', $reviewGrant)->update(['ended_at' => now()]);
        $this->deny($project);
        self::assertDatabaseHas('normal_sessions', ['id' => $record->value, 'state' => 'Active']);
    }

    public function test_session_write_clearance_is_independent_from_read_and_exact_to_selected_records(): void
    {
        [, $root, $rootSession] = $this->policyRoot();
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner);
        [$subject, $record] = $this->account($owner);
        [, $otherRecord] = $this->account($owner);
        $this->grant($actor, 'sessions.view_other');
        $this->grant($actor, 'sessions.revoke_other');
        $this->scopeRow($actor, $owner, 'Self');
        $elements = FoundationDataElements::registry();
        $writer = new SensitiveClearanceGovernance($elements);
        $authority = new AuthenticatedDataProtectionChange($this->evaluator,
            new ClearanceManagementCeilings($this->evaluator), $elements, $root, $rootSession, self::SECRET, $this);
        $issue = function (string $operation) use ($owner, $actor, $record, $root, $writer, $authority): void {
            $writer->grant($owner, new SensitiveClearanceGrant(CanonicalIdentifier::generate()->value, 'user', $actor->account->value,
                $owner->id->value, 'normal_sessions', $operation, 'state', $record->value,
                'Active', new \DateTimeImmutable('-1 minute'), null), $root->account, 'Exact operation Clearance', $authority);
        };
        $access = new DataProtectionAccess($this->evaluator, new DatabaseClearanceResolver,
            new DatabaseEffectiveClassificationResolver($elements), $elements);
        $issue('sessions.view_other');
        $write = fn (array $records, string $operation = 'sessions.revoke_other') => $access->assertSessionWrite(
            $actor, $session, self::SECRET, $operation, $subject->account, $records);
        $this->deny(fn () => $write([$record]));
        $this->deny(fn () => $write([$record], 'sessions.view_other'));
        $issue('sessions.revoke_other');
        $write([$record]);
        $this->deny(fn () => $write([$otherRecord]));
        self::assertDatabaseHas('normal_sessions', ['id' => $record->value, 'state' => 'Active']);
    }

    public function test_administrative_session_revoke_rechecks_authority_and_clearance_and_records_exact_outcome(): void
    {
        [, $root, $rootSession] = $this->policyRoot();
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner);
        [$subject, $targetSession] = $this->account($owner);
        $this->grant($actor, 'sessions.revoke_other');
        $this->scopeRow($actor, $owner, 'Self');
        $elements = FoundationDataElements::registry();
        $writer = new SensitiveClearanceGovernance($elements);
        $authority = new AuthenticatedDataProtectionChange($this->evaluator,
            new ClearanceManagementCeilings($this->evaluator), $elements, $root, $rootSession, self::SECRET, $this);
        $writer->grant($owner, new SensitiveClearanceGrant(CanonicalIdentifier::generate()->value, 'user', $actor->account->value,
            $owner->id->value, 'normal_sessions', 'sessions.revoke_other', 'state', $targetSession->value,
            'Active', new \DateTimeImmutable('-1 minute'), null), $root->account, 'Exact session write Clearance', $authority);

        $access = new DataProtectionAccess($this->evaluator, new DatabaseClearanceResolver,
            new DatabaseEffectiveClassificationResolver($elements), $elements);
        $password = 'fixture-fresh-administration-password';
        DB::table('credential_identities')->where('user_id', $actor->account->value)->update([
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'established_at' => now(),
        ]);
        $outcomes = [];
        $safeguards = new class($outcomes) implements SessionAdministrationSafeguards
        {
            public array $outcomes;

            public function __construct(array &$outcomes)
            {
                $this->outcomes = &$outcomes;
            }

            public function verifyAndConsume(TrustedContext $actor, CanonicalIdentifier $session, string $secret,
                SessionAdministrationOperation $operation, CanonicalIdentifier $account, array $targets,
                CanonicalIdentifier $confirmation, ?CanonicalIdentifier $preview, string $reason,
                string $fingerprint, CanonicalIdentifier $attempt, array $conditionFacts): array
            {
                if ($operation !== SessionAdministrationOperation::RevokeSelected || count($targets) !== 1
                    || $confirmation->value === '' || $reason === '' || $fingerprint === ''
                    || $conditionFacts !== ['target_count' => 1]) {
                    throw new \LogicException('Invalid exact session safeguards fixture.');
                }

                DB::table('mandatory_audit')->insert([
                    'id' => CanonicalIdentifier::generate()->value,
                    'attempt_id' => $attempt->value,
                    'owner' => 'security',
                    'event' => 'sessions.bulk_revoke',
                    'actor_key' => $actor->account->value,
                    'context_key' => $account->value,
                    'facts' => json_encode(['targets' => [[
                        'session' => CanonicalIdentifier::generate()->value,
                        'outcome' => 'revoked',
                        'expected_generation' => 999,
                        'actual_generation' => 999,
                    ]]], JSON_THROW_ON_ERROR),
                    'occurred_at' => now(),
                ]);

                return [
                    'proof' => CanonicalIdentifier::generate(),
                    'approval' => null,
                    'riskConfirmation' => null,
                ];
            }

            public function validateOutcomes(TrustedContext $actor, CanonicalIdentifier $account,
                SessionAdministrationOperation $operation, CanonicalIdentifier $attempt, array $evidence,
                array $outcomes, string $reason): void
            {
                $this->outcomes = $outcomes;
            }
        };
        $events = new EventRegistry;
        $execution = new ExecutionTransaction($events);
        $eventCapture = new SessionAdministrationEventCapture($execution, $events);
        $service = new AdministrativeSessionOperations($this->evaluator, $access, $safeguards, $this->sessionLedger,
            $execution, $this->registry, new SessionAdministrationHistory, $eventCapture);
        $generation = (int) DB::table('normal_sessions')->where('id', $targetSession->value)->value('generation');
        $command = new SessionAdministrationCommand(SessionAdministrationOperation::RevokeSelected, $subject->account,
            [new SessionAdministrationTarget($targetSession, $generation)], 'Confirmed administrative revocation',
            'request-'.CanonicalIdentifier::generate()->value, CanonicalIdentifier::generate(), new SessionAdministrationProof($password, null));

        SecurityChangeFence::acquire();
        $intent = $command->intent();
        $contexts = new SessionAdministrationApprovalContext($this->evaluator);
        $request = $contexts->current($actor->account, $owner, $intent->operation, $intent->account, $intent->targets);
        $reviewers = new SessionAdministrationReviewerBinding(
            new SessionAdministrationReviewerCandidates(new ApprovalReviewerSelectors, $this->evaluator),
            $access, $this->evaluator, $owner, $request, $intent->operation, $intent->account, $intent->targets);
        $approval = new SessionAdministrationApprovalOperation($intent, $actor->account, $owner, $contexts, $reviewers, $service);
        $registry = new ApprovalOperationRegistry;
        $registry->register($approval);
        self::assertSame($intent->operation->value, $approval->identity());
        self::assertEquals($intent->operation->conditionParameters(), $registry->conditionParameters($approval->identity()));
        $approval->validateRequest($request, $intent->payload());
        $approval->revalidate($request, $intent->payload());
        self::assertSame($request->actorReference, $approval->currentRequesterContext($request, $actor->account->value)?->actorReference);
        foreach ([
            fn () => $approval->validateRequest($request, new SessionAdministrationIntent(
                $intent->operation, $intent->account, $intent->targets, 'Different reason')->payload()),
            fn () => $approval->execute($request, $intent->payload(), CanonicalIdentifier::generate()->value),
        ] as $denied) {
            try {
                $denied();
                self::fail('Incomplete Session approval operation was admitted.');
            } catch (ApprovalSecureError) {
                self::addToAssertionCount(1);
            }
        }
        $gateway = new SessionAdministrationApprovalGateway(
            new ApprovalService(new ApprovalPolicyResolver, $execution, new AttemptReconciler, $registry), $this->evaluator, $access,
            $this->sessionLedger);
        $input = new ApprovalRequestInput(hash('sha256', CanonicalIdentifier::generate()->value), $request,
            $intent->payload(), CarbonImmutable::now(), CarbonImmutable::now()->addMinutes(5), $actor->account->value);
        $this->deny(fn () => $gateway->submit($actor, $session, 'wrong-session-secret', $approval, $intent, $input, $command->freshProof));
        self::assertFalse($gateway->submit($actor, $session, self::SECRET, $approval, $intent, $input, $command->freshProof)->requestCreated);

        $result = $service->revoke($actor, $session, self::SECRET, $command);

        self::assertSame('Revoked', DB::table('normal_sessions')->where('id', $targetSession->value)->value('state'));
        self::assertSame([[
            'session' => $targetSession->value,
            'outcome' => 'revoked',
            'expected_generation' => $generation,
            'actual_generation' => $generation,
        ]], $outcomes);
        self::assertSame('committed', DB::table('execution_attempts')->where('id', $result->attempt->value)->value('status'));
        self::assertDatabaseHas('mandatory_audit', ['attempt_id' => $result->attempt->value, 'event' => 'sessions.revoke_other']);
        $outbox = DB::table('durable_outbox')->where('attempt_id', $result->attempt->value)->where('owner', 'security')->first();
        self::assertNotNull($outbox);
        self::assertSame(SessionAdministrationEventCapture::EVENT, $outbox->event);
        self::assertSame([
            'account' => $subject->account->value,
            'session' => $targetSession->value,
            'operation' => 'sessions.revoke_other',
        ], json_decode($outbox->payload, true, 512, JSON_THROW_ON_ERROR));
        $auditFacts = DB::table('mandatory_audit')->where('attempt_id', $result->attempt->value)->where('owner', 'security')
            ->where('event', 'sessions.revoke_other')->where('actor_key', $actor->account->value)
            ->where('context_key', $subject->account->value)->value('facts');
        $auditFacts = is_string($auditFacts) ? json_decode($auditFacts, true, 512, JSON_THROW_ON_ERROR) : null;
        self::assertIsArray($auditFacts);
        self::assertSame('not_applicable', $auditFacts['subscription_entitlement_applicability'] ?? null);
        self::assertArrayNotHasKey('entitlement_decision', $auditFacts);
        self::assertSame(SessionAdministrationSubscriptionEntitlement::NotApplicable,
            SessionAdministrationOperation::RevokeSelected->subscriptionEntitlement());
        self::assertDatabaseHas('session_security_history', [
            'attempt_id' => $result->attempt->value,
            'account_id' => $subject->account->value,
            'session_id' => $targetSession->value,
            'outcome' => 'revoked',
            'expected_generation' => $generation,
            'actual_generation' => $generation,
        ]);
        $this->grant($actor, 'security_history.view_other');
        $historyId = CanonicalIdentifier::fromString((string) DB::table('session_security_history')
            ->where('attempt_id', $result->attempt->value)->value('id'));
        foreach (['id', 'session_id', 'operation', 'outcome', 'expected_generation', 'actual_generation', 'recorded_at'] as $field) {
            $writer->grant($owner, new SensitiveClearanceGrant(CanonicalIdentifier::generate()->value, 'user',
                $actor->account->value, $owner->id->value, 'session_security_history', 'security_history.view_other',
                $field, $historyId->value, 'Active', new \DateTimeImmutable('-1 minute'), null),
                $root->account, 'Exact security history projection clearance', $authority);
        }
        $history = $access->sessionHistoryProjection($actor, $session, self::SECRET, $subject->account, [$historyId]);
        self::assertCount(1, $history);
        self::assertSame([
            'id' => $historyId->value,
            'session' => $targetSession->value,
            'operation' => 'sessions.revoke_other',
            'outcome' => 'revoked',
            'expected_generation' => (string) $generation,
            'actual_generation' => (string) $generation,
            'recorded_at' => $history[0]['recorded_at'],
        ], $history[0]);
        self::assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?\+00:00$/',
            $history[0]['recorded_at'],
        );
        try {
            DB::transaction(function () use ($result): void {
                DB::table('session_security_history')->where('attempt_id', $result->attempt->value)->update(['reason' => 'tampered']);
            });
            self::fail('Session security history mutation was accepted.');
        } catch (QueryException) {
            self::addToAssertionCount(1);
        }
        $wrongReplayProof = new SessionAdministrationCommand(SessionAdministrationOperation::RevokeSelected, $subject->account,
            [new SessionAdministrationTarget($targetSession, $generation)], 'Confirmed administrative revocation',
            $command->requestKey, $command->confirmation, new SessionAdministrationProof('incorrect-fresh-password', null));
        try {
            $service->revoke($actor, $session, self::SECRET, $wrongReplayProof);
            self::fail('Administrative replay without fresh authentication was accepted.');
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
        self::assertSame(1, DB::table('session_security_history')->where('attempt_id', $result->attempt->value)->count());

        $replay = $service->revoke($actor, $session, self::SECRET, $command);
        self::assertSame($result->attempt->value, $replay->attempt->value);
        self::assertSame(1, DB::table('session_security_history')->where('attempt_id', $result->attempt->value)->count());
        self::assertSame(1, DB::table('durable_outbox')->where('attempt_id', $result->attempt->value)->count());
        self::assertSame('revoked', $result->outcomes[0]['outcome']);
        self::assertSame($targetSession->value, $result->outcomes[0]['session']->value);
    }

    public function test_session_gateway_preserves_durable_uncertainty_after_secure_denial(): void
    {
        [, $root, $rootSession] = $this->policyRoot();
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
            $root->account, 'Exact uncertain Session Clearance', $authority);
        $protection = new DataProtectionAccess($this->evaluator, new DatabaseClearanceResolver,
            new DatabaseEffectiveClassificationResolver($elements), $elements);
        $password = 'fixture-uncertain-session-password';
        DB::table('credential_identities')->where('user_id', $actor->account->value)->update([
            'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'established_at' => now(),
        ]);
        $generation = (int) DB::table('normal_sessions')->where('id', $target->value)->value('generation');
        $intent = new SessionAdministrationIntent($operation, $subject->account,
            [new SessionAdministrationTarget($target, $generation)], 'Preserve uncertain security attempt');
        $safeguards = new class implements SessionAdministrationSafeguards
        {
            public function verifyAndConsume(TrustedContext $actor, CanonicalIdentifier $session, string $secret,
                SessionAdministrationOperation $operation, CanonicalIdentifier $account, array $targets,
                CanonicalIdentifier $confirmation, ?CanonicalIdentifier $preview, string $reason,
                string $fingerprint, CanonicalIdentifier $attempt, array $conditionFacts): array
            {
                throw new UncertainExecution;
            }

            public function validateOutcomes(TrustedContext $actor, CanonicalIdentifier $account,
                SessionAdministrationOperation $operation, CanonicalIdentifier $attempt, array $evidence,
                array $outcomes, string $reason): void {}
        };
        $events = new EventRegistry;
        $execution = new ExecutionTransaction($events);
        $writer = new AdministrativeSessionOperations($this->evaluator, $protection, $safeguards, $this->sessionLedger,
            $execution, $this->registry, new SessionAdministrationHistory,
            new SessionAdministrationEventCapture($execution, $events));
        $contexts = new SessionAdministrationApprovalContext($this->evaluator);
        $request = DB::transaction(function () use ($contexts, $actor, $owner, $operation, $subject, $intent): ApprovalResolutionContext {
            SecurityChangeFence::acquire();

            return $contexts->current($actor->account, $owner, $operation, $subject->account, $intent->targets);
        }, 3);
        $reviewers = new SessionAdministrationReviewerBinding(
            new SessionAdministrationReviewerCandidates(new ApprovalReviewerSelectors, $this->evaluator),
            $protection, $this->evaluator, $owner, $request, $operation, $subject->account, $intent->targets);
        $bound = new SessionAdministrationApprovalOperation($intent, $actor->account, $owner, $contexts, $reviewers, $writer,
            new SessionAdministrationExecutionBinding($actor, $session, self::SECRET,
                new SessionAdministrationProof($password, null), CanonicalIdentifier::generate(), null));
        try {
            $bound->execute($request, $intent->payload(), 'not-a-canonical-id');
            self::fail('Malformed Session approval attempt ID was accepted.');
        } catch (ApprovalSecureError) {
            self::addToAssertionCount(1);
        }
        $approvalRegistry = new ApprovalOperationRegistry;
        $approvalRegistry->register($bound);
        $gateway = new SessionAdministrationApprovalGateway(
            new ApprovalService(new ApprovalPolicyResolver, $execution, new AttemptReconciler, $approvalRegistry),
            $this->evaluator, $protection, $this->sessionLedger);
        $requestKey = hash('sha256', CanonicalIdentifier::generate()->value);

        try {
            $this->invokeGateway(fn (): string => $gateway->executeDirect(
                $actor, $session, self::SECRET, $bound, $intent, $request, $requestKey));
            self::fail('An uncertain Session mutation was reported as committed.');
        } catch (ApprovalSecureError) {
            self::addToAssertionCount(1);
        }

        $attempt = DB::table('execution_attempts')->where('owner', 'Approval')->where('request_key', $requestKey)->first();
        self::assertNotNull($attempt);
        self::assertSame('uncertain', $attempt->status);
        self::assertSame([$intent->effectKeys()[0]], json_decode((string) $attempt->effect_keys, true, 512, JSON_THROW_ON_ERROR));
        self::assertSame('Active', DB::table('normal_sessions')->where('id', $target->value)->value('state'));
        self::assertSame(0, DB::table('mandatory_audit')->where('attempt_id', $attempt->id)->count());
    }

    public function test_session_safeguards_reject_malformed_nested_approval_attempt_key(): void
    {
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner);
        [$subject, $target] = $this->account($owner);
        $operation = SessionAdministrationOperation::RevokeSelected;
        $this->grant($actor, $operation->value);
        $this->scopeRow($actor, $owner, 'Self');

        $generation = (int) DB::table('normal_sessions')->where('id', $target->value)->value('generation');
        $intent = new SessionAdministrationIntent($operation, $subject->account,
            [new SessionAdministrationTarget($target, $generation)], 'Reject malformed envelope');
        $attempt = CanonicalIdentifier::generate();
        $fingerprint = hash('sha256', 'malformed-session-approval-envelope');
        DB::table('execution_attempts')->insert([
            'id' => $attempt->value,
            'owner' => 'security',
            'operation' => $operation->value,
            'context_key' => $subject->account->value,
            'request_key' => 'approval:not-a-canonical-id',
            'fingerprint' => $fingerprint,
            'status' => 'pending',
            'created_at' => now(),
        ]);

        $safeguards = new DatabaseSessionAdministrationSafeguards(
            $this->evaluator,
            new DataProtectionAccess($this->evaluator, new DatabaseClearanceResolver,
                new DatabaseEffectiveClassificationResolver(FoundationDataElements::registry()), FoundationDataElements::registry()),
            new SessionAdministrationApprovalContext($this->evaluator),
            new ApprovalPolicyResolver,
            $this->sessionLedger,
        );

        SecurityChangeFence::acquire();
        try {
            $safeguards->verifyAndConsume($actor, $session, self::SECRET, $operation, $subject->account,
                $intent->targets, CanonicalIdentifier::generate(), null, $intent->reason, $fingerprint, $attempt,
                $operation->conditionFacts(count($intent->targets)));
            self::fail('Malformed nested Session Approval attempt key was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Session administration Approval envelope unavailable.', $exception->getMessage());
        }
    }

    public function test_session_safeguards_reject_malformed_persisted_confirmation_id(): void
    {
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner);
        [$subject, $target] = $this->account($owner);
        $operation = SessionAdministrationOperation::RevokeSelected;
        $this->grant($actor, $operation->value);
        $this->scopeRow($actor, $owner, 'Self');
        $generation = (int) DB::table('normal_sessions')->where('id', $target->value)->value('generation');
        $intent = new SessionAdministrationIntent($operation, $subject->account,
            [new SessionAdministrationTarget($target, $generation)], 'Reject malformed persisted confirmation');
        $safeguards = new DatabaseSessionAdministrationSafeguards(
            $this->evaluator,
            new DataProtectionAccess($this->evaluator, new DatabaseClearanceResolver,
                new DatabaseEffectiveClassificationResolver(FoundationDataElements::registry()), FoundationDataElements::registry()),
            new SessionAdministrationApprovalContext($this->evaluator),
            new ApprovalPolicyResolver,
            $this->sessionLedger,
        );
        $confirmation = CanonicalIdentifier::generate();
        $malformedId = $confirmation->value;
        $malformedId[14] = '4';
        DB::table('session_administration_confirmations')->insert([
            'id' => $malformedId, 'confirmation_id' => $confirmation->value,
            'actor_id' => $actor->account->value, 'actor_session_id' => $session->value,
            'account_id' => $subject->account->value, 'operation' => $operation->value,
            'frozen_payload' => json_encode($intent->payload(), JSON_THROW_ON_ERROR),
            'payload_hash' => hash('sha256', json_encode($intent->payload(), JSON_THROW_ON_ERROR)),
            'session_binding_hash' => str_repeat('0', 64),
            'prepared_at' => now(), 'expires_at' => now()->addMinutes(5),
        ]);
        try {
            $safeguards->confirm($actor, $session, self::SECRET, $confirmation, true);
            self::fail('Malformed persisted Session confirmation ID was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Session administration confirmation unavailable.', $exception->getMessage());
        }
        self::assertDatabaseHas('session_administration_confirmations', [
            'confirmation_id' => $confirmation->value, 'confirmed_at' => null,
        ]);
    }

    public function test_configured_session_approval_executes_only_after_independent_review_with_database_safeguards(): void
    {
        [, $root, $rootSession] = $this->policyRoot();
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner);
        [$subject, $target] = $this->account($owner);
        $operation = SessionAdministrationOperation::RevokeSelected;
        $actorGrant = $this->grant($actor, $operation->value);
        $this->scopeRow($actor, $owner, 'Self');
        $elements = FoundationDataElements::registry();
        $authority = new AuthenticatedDataProtectionChange($this->evaluator,
            new ClearanceManagementCeilings($this->evaluator), $elements, $root, $rootSession, self::SECRET, $this);
        (new SensitiveClearanceGovernance($elements))->grant($owner,
            new SensitiveClearanceGrant(CanonicalIdentifier::generate()->value, 'user', $actor->account->value,
                $owner->id->value, 'normal_sessions', $operation->value, 'state', $target->value,
                'Active', new \DateTimeImmutable('-1 minute'), null),
            $root->account, 'Exact administrative Session Clearance', $authority);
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
        $factory = new SessionAdministrationApprovals($this->evaluator, $protection, $this->sessionLedger, $contexts,
            new SessionAdministrationReviewerCandidates(new ApprovalReviewerSelectors, $this->evaluator), $writer, $execution);
        [$gateway, $bound, $resolved] = $factory->bind($actor->account, $owner, $intent,
            new SessionAdministrationExecutionBinding($actor, $session, self::SECRET,
                new SessionAdministrationProof($password, null), $prepared->confirmation, $prepared->preview));
        self::assertEquals($request, $resolved);
        foreach ([$session, $target] as $substitute) {
            $changed = new SessionAdministrationIntent($operation, $subject->account,
                [new SessionAdministrationTarget($substitute, $substitute == $target ? $generation + 1 : $generation)], $intent->reason);
            $this->approvalDenied(fn () => new SessionAdministrationApprovalOperation($changed, $actor->account,
                $owner, $contexts, $reviewers, $writer));
        }
        [$reviewer, $reviewSession] = $this->account($owner);
        $actorProof = new SessionAdministrationProof($password, null);
        $reviewProof = new SessionAdministrationProof('session-review-fixture', null);
        DB::table('credential_identities')->where('user_id', $reviewer->account->value)->update([
            'password_hash' => password_hash($reviewProof->password, PASSWORD_BCRYPT, ['cost' => 4]), 'established_at' => now(),
        ]);
        $reviewerGrant = $this->grant($reviewer, $operation->reviewPermission());
        $this->scopeRow($reviewer, $owner, 'Self');
        foreach (['id', 'state', 'generation'] as $field) {
            (new SensitiveClearanceGovernance($elements))->grant($owner,
                new SensitiveClearanceGrant(CanonicalIdentifier::generate()->value, 'user', $reviewer->account->value,
                    $owner->id->value, 'normal_sessions', $operation->reviewPermission(), $field, $target->value,
                    'Active', new \DateTimeImmutable('-1 minute'), null),
                $root->account, 'Exact configured reviewer Clearance', $authority);
        }
        $policy = new ApprovalPolicy(CanonicalIdentifier::generate()->value, $owner->id->value,
            $owner->type, $owner->id->value, ApprovalPolicySource::BUSINESS, null, $operation->value, [], [],
            [new ApprovalStage('review', 0, 1, [['kind' => 'user', 'reference' => $reviewer->account->value]])],
            1, ApprovalPolicyState::ACTIVE, $root->account->value);
        (new ApprovalPolicyStore)->create($policy, $root->account->value, 'Configured Session review');
        $variant = function (string $reason) use ($operation, $subject, $intent, $actor, $owner, $contexts, $reviewers, $writer, $execution, $protection): array {
            $variantIntent = new SessionAdministrationIntent($operation, $subject->account, $intent->targets, $reason);
            $variantOperation = new SessionAdministrationApprovalOperation($variantIntent, $actor->account, $owner, $contexts, $reviewers, $writer);
            $variantRegistry = new ApprovalOperationRegistry;
            $variantRegistry->register($variantOperation);
            $variantGateway = new SessionAdministrationApprovalGateway(
                new ApprovalService(new ApprovalPolicyResolver, $execution, new AttemptReconciler, $variantRegistry),
                $this->evaluator, $protection, $this->sessionLedger);

            return [$variantIntent, $variantOperation, $variantGateway,
                $contexts->current($actor->account, $owner, $operation, $subject->account, $intent->targets)];
        };

        [$staleIntent, $staleOperation, $staleGateway, $staleRequest] = $variant('Stale reviewer authority');
        $staleReviewer = $staleGateway->submit($actor, $session, self::SECRET, $staleOperation, $staleIntent,
            new ApprovalRequestInput(hash('sha256', CanonicalIdentifier::generate()->value), $staleRequest,
                $staleIntent->payload(), CarbonImmutable::now(), CarbonImmutable::now()->addMinutes(5), $actor->account->value), $actorProof);
        self::assertNotNull($staleReviewer->requestId);
        DB::table('authorization_direct_grants')->where('id', $reviewerGrant)->update(['ended_at' => now()]);
        try {
            $staleGateway->decide($reviewer, $reviewSession, self::SECRET, $staleOperation, $staleRequest,
                $staleReviewer->requestId, ApprovalDecision::APPROVE, $reviewProof);
            self::fail('A reviewer whose current Review Permission was revoked was accepted.');
        } catch (ApprovalSecureError) {
            self::addToAssertionCount(1);
        }
        self::assertSame(ApprovalRequestState::PENDING->value,
            DB::table('approval_requests')->where('id', $staleReviewer->requestId)->value('state'));
        $this->grant($reviewer, $operation->reviewPermission());
        $staleGateway->withdraw($actor, $session, self::SECRET, $staleOperation, $staleRequest, $staleReviewer->requestId);
        self::assertSame(ApprovalRequestState::WITHDRAWN->value,
            DB::table('approval_requests')->where('id', $staleReviewer->requestId)->value('state'));

        [$stalePolicyIntent, $stalePolicyOperation, $stalePolicyGateway, $stalePolicyRequest] = $variant('Stale policy state');
        $stalePolicy = $stalePolicyGateway->submit($actor, $session, self::SECRET, $stalePolicyOperation, $stalePolicyIntent,
            new ApprovalRequestInput(hash('sha256', CanonicalIdentifier::generate()->value), $stalePolicyRequest,
                $stalePolicyIntent->payload(), CarbonImmutable::now(), CarbonImmutable::now()->addMinutes(5), $actor->account->value), $actorProof);
        self::assertNotNull($stalePolicy->requestId);
        $policyStore = new ApprovalPolicyStore;
        $policyStore->transition($policy->id, ApprovalPolicyState::INACTIVE, $root->account->value, 'Stale policy regression');
        self::assertSame(ApprovalRequestState::INVALIDATED->value,
            DB::table('approval_requests')->where('id', $stalePolicy->requestId)->value('state'));
        try {
            $stalePolicyGateway->decide($reviewer, $reviewSession, self::SECRET, $stalePolicyOperation, $stalePolicyRequest,
                $stalePolicy->requestId, ApprovalDecision::APPROVE, $reviewProof);
            self::fail('A policy-invalidated request was allowed to receive a later decision.');
        } catch (ApprovalSecureError) {
            self::addToAssertionCount(1);
        }
        $policyStore->transition($policy->id, ApprovalPolicyState::ACTIVE, $root->account->value, 'Restore policy regression fixture');
        $policy = $policyStore->get($policy->id);

        [$cutoffIntent, $cutoffOperation, $cutoffGateway, $cutoffRequest] = $variant('Short approval cutoff');
        // Leave enough real-time margin for instrumented full-suite execution;
        // expiry is asserted explicitly at the stored deadline below.
        $cutoffDeadline = CarbonImmutable::now()->addMinute();
        $cutoff = $cutoffGateway->submit($actor, $session, self::SECRET, $cutoffOperation, $cutoffIntent,
            new ApprovalRequestInput(hash('sha256', CanonicalIdentifier::generate()->value), $cutoffRequest,
                $cutoffIntent->payload(), CarbonImmutable::now(), $cutoffDeadline, $actor->account->value), $actorProof);
        self::assertNotNull($cutoff->requestId);
        CarbonImmutable::setTestNow($cutoffDeadline->addSecond());
        try {
            self::assertSame(ApprovalRequestState::EXPIRED, $cutoffGateway->decide($reviewer, $reviewSession, self::SECRET,
                $cutoffOperation, $cutoffRequest, $cutoff->requestId, ApprovalDecision::APPROVE, $reviewProof));
        } finally {
            CarbonImmutable::setTestNow();
        }
        $cutoffEvent = DB::table('approval_request_terminal_events')->where('request_id', $cutoff->requestId)->first();
        self::assertNotNull($cutoffEvent);
        self::assertSame('expired', $cutoffEvent->candidate_state);
        self::assertSame('expired_at_decision', $cutoffEvent->reason);
        self::assertSame($cutoffDeadline->format('Y-m-d H:i:s'), CarbonImmutable::parse($cutoffEvent->effective_at)->format('Y-m-d H:i:s'));

        [$authorityLossIntent, $authorityLossOperation, $authorityLossGateway, $authorityLossRequest] = $variant('Authenticated expiry after authority loss');
        $authorityLossDeadline = CarbonImmutable::now()->addMinute();
        $authorityLoss = $authorityLossGateway->submit($actor, $session, self::SECRET, $authorityLossOperation, $authorityLossIntent,
            new ApprovalRequestInput(hash('sha256', CanonicalIdentifier::generate()->value), $authorityLossRequest,
                $authorityLossIntent->payload(), CarbonImmutable::now(), $authorityLossDeadline, $actor->account->value), $actorProof);
        self::assertNotNull($authorityLoss->requestId);
        [$withdrawalIntent, $withdrawalOperation, $withdrawalGateway, $withdrawalRequest] = $variant('Withdrawal authority boundary');
        $withdrawal = $withdrawalGateway->submit($actor, $session, self::SECRET, $withdrawalOperation, $withdrawalIntent,
            new ApprovalRequestInput(hash('sha256', CanonicalIdentifier::generate()->value), $withdrawalRequest,
                $withdrawalIntent->payload(), CarbonImmutable::now(), CarbonImmutable::now()->addMinutes(5), $actor->account->value), $actorProof);
        self::assertNotNull($withdrawal->requestId);
        DB::table('authorization_direct_grants')->where('id', $actorGrant)->update(['ended_at' => now()]);
        CarbonImmutable::setTestNow($authorityLossDeadline->addSecond());
        try {
            $authorityLossGateway->expire($actor, $session, self::SECRET, $authorityLossOperation, $authorityLossRequest, $authorityLoss->requestId);
        } finally {
            CarbonImmutable::setTestNow();
        }
        self::assertSame(ApprovalRequestState::EXPIRED->value,
            DB::table('approval_requests')->where('id', $authorityLoss->requestId)->value('state'));
        $authorityLossEvent = DB::table('approval_request_terminal_events')->where('request_id', $authorityLoss->requestId)->first();
        self::assertNotNull($authorityLossEvent);
        self::assertSame('expired', $authorityLossEvent->candidate_state);
        self::assertSame('expired', $authorityLossEvent->reason);
        self::assertSame($authorityLossDeadline->format('Y-m-d H:i:s'),
            CarbonImmutable::parse($authorityLossEvent->effective_at)->format('Y-m-d H:i:s'));
        try {
            $withdrawalGateway->withdraw($actor, $session, self::SECRET, $withdrawalOperation, $withdrawalRequest, $withdrawal->requestId);
            self::fail('Withdrawal retained ordinary authority after its current grant was revoked.');
        } catch (ApprovalSecureError) {
            self::addToAssertionCount(1);
        }
        self::assertSame(0, DB::table('approval_request_terminal_events')->where('request_id', $withdrawal->requestId)->count());
        $this->grant($actor, $operation->value);
        $withdrawalGateway->withdraw($actor, $session, self::SECRET, $withdrawalOperation, $withdrawalRequest, $withdrawal->requestId);
        self::assertSame(ApprovalRequestState::WITHDRAWN->value,
            DB::table('approval_requests')->where('id', $withdrawal->requestId)->value('state'));
        self::assertSame('withdrawn', DB::table('approval_request_terminal_events')->where('request_id', $withdrawal->requestId)->value('candidate_state'));

        // Expire after the real writer has changed the target but before Approval can commit.
        $deadline = CarbonImmutable::now()->addMinute();
        $lateKey = hash('sha256', CanonicalIdentifier::generate()->value);
        $late = $gateway->submit($actor, $session, self::SECRET, $bound, $intent,
            new ApprovalRequestInput($lateKey, $request, $intent->payload(), CarbonImmutable::now(), $deadline,
                $actor->account->value), $actorProof);
        self::assertNotNull($late->requestId);
        $this->approvalDenied(fn () => $gateway->decide($reviewer, $reviewSession,
            self::SECRET, $bound, $request, 'not-a-canonical-id', ApprovalDecision::APPROVE, $reviewProof));
        self::assertSame(ApprovalRequestState::APPROVED, $gateway->decide($reviewer, $reviewSession,
            self::SECRET, $bound, $request, $late->requestId, ApprovalDecision::APPROVE, $reviewProof));
        $advanced = false;
        DB::listen(static function (QueryExecuted $query) use (&$advanced, $deadline): void {
            if (! $advanced && str_starts_with($query->sql, 'insert into "session_security_history"')) {
                $advanced = true;
                CarbonImmutable::setTestNow($deadline);
            }
        });
        try {
            $this->approvalDenied(fn () => $gateway->executeApproved($actor, $session, self::SECRET, $bound, $intent, $request, $late->requestId));
            self::assertTrue($advanced);
        } finally {
            CarbonImmutable::setTestNow();
        }
        self::assertDatabaseHas('approval_requests', ['id' => $late->requestId, 'state' => 'expired']);
        self::assertDatabaseMissing('execution_attempts', ['request_key' => $lateKey]);
        self::assertDatabaseHas('normal_sessions', ['id' => $target->value, 'state' => 'Active']);
        self::assertDatabaseMissing('session_security_history', ['session_id' => $target->value]);
        self::assertDatabaseHas('session_administration_confirmations', [
            'confirmation_id' => $prepared->confirmation->value, 'consumed_by_attempt' => null, 'proof_id' => null,
        ]);

        $input = new ApprovalRequestInput(hash('sha256', CanonicalIdentifier::generate()->value), $request,
            $intent->payload(), CarbonImmutable::now(), CarbonImmutable::now()->addMinutes(5), $actor->account->value);
        $this->approvalDenied(fn () => $gateway->submit($actor, $session, self::SECRET, $bound, $intent, $input, $reviewProof));
        $submitted = $this->invokeGateway(fn (): ApprovalSubmission => $gateway->submit(
            $actor, $session, self::SECRET, $bound, $intent, $input, $actorProof));
        self::assertTrue($submitted->requestCreated);
        self::assertNotNull($submitted->requestId);
        $this->approvalDenied(fn () => $gateway->executeApproved($actor, $session, self::SECRET,
            $bound, $intent, $request, 'not-a-canonical-id'));
        $this->approvalDenied(fn () => $gateway->decide($reviewer, $reviewSession, self::SECRET,
            $bound, $request, $submitted->requestId, ApprovalDecision::APPROVE, $actorProof));
        self::assertSame(ApprovalRequestState::APPROVED, $gateway->decide($reviewer, $reviewSession,
            self::SECRET, $bound, $request, $submitted->requestId, ApprovalDecision::APPROVE, $reviewProof));
        self::assertSame('Active', DB::table('normal_sessions')->where('id', $target->value)->value('state'));
        $interrupt = true;
        DB::listen(static function (QueryExecuted $query) use (&$interrupt): void {
            if ($interrupt && str_starts_with($query->sql, 'insert into "session_security_history"')) {
                $interrupt = false;
                throw new UncertainExecution;
            }
        });
        $execute = fn (bool $retry) => $gateway->executeApproved($actor, $session, self::SECRET, $bound, $intent, $request,
            $submitted->requestId, $retry);
        $this->approvalDenied(fn () => $execute(false));
        self::assertFalse($interrupt);
        self::assertDatabaseMissing('session_security_history', ['session_id' => $target->value]);
        self::assertSame('no_success', $gateway->reconcile($actor, $session, self::SECRET, $bound, $request,
            $submitted->requestId, true)->outcome);
        $this->approvalDenied(fn () => $execute(false));
        $outcome = $execute(true);
        self::assertSame($outcome, $gateway->executeApproved($actor, $session, self::SECRET, $bound, $intent, $request, $submitted->requestId));
        self::assertDatabaseHas('approval_requests', ['id' => $submitted->requestId, 'state' => 'completed']);
        self::assertDatabaseHas('normal_sessions', ['id' => $target->value, 'state' => 'Revoked']);
        self::assertDatabaseHas('session_administration_confirmations', [
            'confirmation_id' => $prepared->confirmation->value, 'consumed_by_attempt' => $outcome,
        ]);
        self::assertSame(1, DB::table('session_security_history')->where('attempt_id', $outcome)->count());
        self::assertSame(1, DB::table('mandatory_audit')->where('attempt_id', $outcome)->where('owner', 'security')->count());
        self::assertSame(1, DB::table('execution_attempts')->where('owner', 'Approval')
            ->where('outcome_key', $outcome)->where('status', 'committed')->count());
        DB::beginTransaction();
        try {
            self::assertSame(1, DB::table('durable_outbox')->where('attempt_id', $outcome)->update([
                'payload' => json_encode(['session' => $session->value, 'account' => $subject->account->value,
                    'operation' => $operation->value], JSON_THROW_ON_ERROR),
            ]));
            $this->approvalDenied(fn () => $execute(false));
        } finally {
            DB::rollBack();
        }
        $innerAudit = DB::table('mandatory_audit')->where('attempt_id', $outcome)->where('owner', 'security')->first();
        self::assertNotNull($innerAudit);
        DB::table('mandatory_audit')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'attempt_id' => $outcome, 'owner' => $innerAudit->owner,
            'event' => 'sessions.conflicting_audit', 'actor_key' => $innerAudit->actor_key,
            'context_key' => $innerAudit->context_key, 'facts' => $innerAudit->facts, 'occurred_at' => now(),
        ]);
        $this->approvalDenied(fn () => $gateway->executeApproved($actor, $session, self::SECRET, $bound, $intent, $request, $submitted->requestId));
    }

    public function test_production_bulk_session_safeguards_bind_preview_and_exact_targets(): void
    {
        [, $root, $rootSession] = $this->policyRoot();
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner);
        [$subject, $first] = $this->account($owner);
        $identity = DB::table('normal_sessions')->where('id', $first->value)->value('identity_id');
        $now = now();
        $targetSessions = [$first];
        for ($index = 1; $index < 16; $index++) {
            $target = CanonicalIdentifier::generate();
            $targetSessions[] = $target;
            DB::table('normal_sessions')->insert([
                'id' => $target->value, 'identity_id' => $identity, 'client' => 'web', 'host_key' => 'fixture.example.test',
                'host_generation' => 1, 'secret_verifier' => $this->verifier->digest($target->value, self::SECRET),
                'state' => 'Active', 'mfa_proved' => false, 'credential_generation' => 1,
                'authenticated_at' => $now, 'last_activity_at' => $now,
                'idle_deadline' => $now->copy()->addMinutes(30), 'absolute_deadline' => $now->copy()->addHours(12),
            ]);
        }
        $operation = SessionAdministrationOperation::BulkRevoke;
        $this->grant($actor, $operation->value);
        $this->scopeRow($actor, $owner, 'Self');
        $elements = FoundationDataElements::registry();
        $authority = new AuthenticatedDataProtectionChange($this->evaluator,
            new ClearanceManagementCeilings($this->evaluator), $elements, $root, $rootSession, self::SECRET, $this);
        $clearance = new SensitiveClearanceGovernance($elements);
        foreach ($targetSessions as $target) {
            $clearance->grant($owner, new SensitiveClearanceGrant(CanonicalIdentifier::generate()->value, 'user',
                $actor->account->value, $owner->id->value, 'normal_sessions', $operation->value, 'state', $target->value,
                'Active', new \DateTimeImmutable('-1 minute'), null),
                $root->account, 'Exact bulk Session Clearance', $authority);
        }
        $protection = new DataProtectionAccess($this->evaluator, new DatabaseClearanceResolver,
            new DatabaseEffectiveClassificationResolver($elements), $elements);
        $password = 'fixture-qualified-bulk-password';
        DB::table('credential_identities')->where('user_id', $actor->account->value)->update([
            'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'established_at' => now(),
        ]);
        $targets = [];
        foreach ($targetSessions as $target) {
            $targets[] = new SessionAdministrationTarget($target,
                (int) DB::table('normal_sessions')->where('id', $target->value)->value('generation'));
        }
        $intent = new SessionAdministrationIntent($operation, $subject->account, $targets, 'Explicit bulk risk confirmation');
        $contexts = new SessionAdministrationApprovalContext($this->evaluator);
        $safeguards = new DatabaseSessionAdministrationSafeguards($this->evaluator, $protection, $contexts, new ApprovalPolicyResolver, $this->sessionLedger);
        $oversized = array_map(static fn (): SessionAdministrationTarget => new SessionAdministrationTarget(
            CanonicalIdentifier::generate(), 1), range(1, 17));
        $this->deny(fn () => $safeguards->prepare($actor, $session, self::SECRET,
            new SessionAdministrationIntent($operation, $subject->account, $oversized, 'Too many selected targets')));
        $prepared = $safeguards->prepare($actor, $session, self::SECRET, $intent);
        self::assertNotNull($prepared->preview);
        $safeguards->confirm($actor, $session, self::SECRET, $prepared->confirmation, true);
        $events = new EventRegistry;
        $execution = new ExecutionTransaction($events);
        $writer = new AdministrativeSessionOperations($this->evaluator, $protection, $safeguards, $this->sessionLedger,
            $execution, $this->registry, new SessionAdministrationHistory,
            new SessionAdministrationEventCapture($execution, $events));
        SecurityChangeFence::acquire();
        $request = $contexts->current($actor->account, $owner, $operation, $subject->account, $intent->targets);
        $reviewers = new SessionAdministrationReviewerBinding(
            new SessionAdministrationReviewerCandidates(new ApprovalReviewerSelectors, $this->evaluator),
            $protection, $this->evaluator, $owner, $request, $operation, $subject->account, $intent->targets);
        $binding = new SessionAdministrationExecutionBinding($actor, $session, self::SECRET,
            new SessionAdministrationProof($password, null), $prepared->confirmation, CanonicalIdentifier::generate());
        $bound = new SessionAdministrationApprovalOperation($intent, $actor->account, $owner, $contexts, $reviewers, $writer, $binding);
        $registry = new ApprovalOperationRegistry;
        $registry->register($bound);
        $gateway = new SessionAdministrationApprovalGateway(
            new ApprovalService(new ApprovalPolicyResolver, $execution, new AttemptReconciler, $registry),
            $this->evaluator, $protection, $this->sessionLedger);
        $this->deny(fn () => $gateway->executeDirect($actor, $session, self::SECRET, $bound, $intent, $request,
            hash('sha256', CanonicalIdentifier::generate()->value)));
        self::assertSame(0, DB::table('session_security_history')->whereIn('session_id', array_map(
            static fn (CanonicalIdentifier $target): string => $target->value, $targetSessions))->count());
        $bound = new SessionAdministrationApprovalOperation($intent, $actor->account, $owner, $contexts, $reviewers, $writer,
            new SessionAdministrationExecutionBinding($actor, $session, self::SECRET,
                new SessionAdministrationProof($password, null), $prepared->confirmation, $prepared->preview));
        $registry = new ApprovalOperationRegistry;
        $registry->register($bound);
        $gateway = new SessionAdministrationApprovalGateway(
            new ApprovalService(new ApprovalPolicyResolver, $execution, new AttemptReconciler, $registry),
            $this->evaluator, $protection, $this->sessionLedger);
        // Advance the clock immediately after the first actual target write.
        $writes = 0;
        $duringBatch = true;
        DB::listen(static function (QueryExecuted $query) use (&$writes, &$duringBatch): void {
            if ($duringBatch && str_starts_with($query->sql, 'update "normal_sessions"')) {
                $writes++;
                CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinutes(6));
            }
        });
        $expiredKey = hash('sha256', CanonicalIdentifier::generate()->value);
        try {
            $this->deny(fn () => $gateway->executeDirect($actor, $session, self::SECRET, $bound, $intent, $request, $expiredKey));
            self::assertSame(1, $writes);
        } finally {
            $duringBatch = false;
            CarbonImmutable::setTestNow();
        }
        self::assertSame(16, DB::table('normal_sessions')->where('identity_id', $identity)->where('state', 'Active')->count());
        self::assertDatabaseMissing('execution_attempts', ['request_key' => $expiredKey]);
        self::assertDatabaseMissing('session_security_history', ['account_id' => $subject->account->value]);
        self::assertDatabaseHas('session_administration_confirmations', [
            'confirmation_id' => $prepared->confirmation->value, 'consumed_by_attempt' => null, 'proof_id' => null,
        ]);
        $result = $gateway->executeDirect($actor, $session, self::SECRET, $bound, $intent, $request,
            hash('sha256', CanonicalIdentifier::generate()->value));
        self::assertSame(16, DB::table('session_security_history')->where('attempt_id', $result)->where('outcome', 'revoked')->count());
        self::assertSame(16, DB::table('durable_outbox')->where('attempt_id', $result)->where('owner', 'security')->count());
        self::assertSame($result, DB::table('session_administration_confirmations')
            ->where('confirmation_id', $prepared->confirmation->value)->value('consumed_by_attempt'));
        $consumedConfirmation = DB::table('session_administration_confirmations')
            ->where('confirmation_id', $prepared->confirmation->value)->first(['proof_id']);
        self::assertNotNull($consumedConfirmation);
        $actualOutcomes = array_map(static fn (CanonicalIdentifier $target): array => [
            'session' => $target->value, 'outcome' => 'revoked', 'expected_generation' => 1, 'actual_generation' => 1,
        ], $targetSessions);
        DB::transaction(function () use ($safeguards, $actor, $subject, $operation, $result, $consumedConfirmation, $actualOutcomes): void {
            SecurityChangeFence::acquire();
            $evidence = ['proof' => CanonicalIdentifier::fromString($consumedConfirmation->proof_id), 'approval' => null,
                'riskConfirmation' => CanonicalIdentifier::generate()];
            $invalid = $actualOutcomes;
            $invalid[0]['actual_generation'] = 2;
            $this->deny(fn () => $safeguards->validateOutcomes($actor, $subject->account, $operation,
                CanonicalIdentifier::fromString($result), $evidence, $invalid, 'Explicit bulk risk confirmation'));
            $invalid = $actualOutcomes;
            $invalid[0]['outcome'] = 'completed';
            $this->deny(fn () => $safeguards->validateOutcomes($actor, $subject->account, $operation,
                CanonicalIdentifier::fromString($result), $evidence, $invalid, 'Explicit bulk risk confirmation'));
        }, 3);
    }

    public function test_session_revocation_event_and_attempt_roll_back_together(): void
    {
        $events = new EventRegistry;
        $execution = new ExecutionTransaction($events);
        $capture = new SessionAdministrationEventCapture($execution, $events);
        $actor = CanonicalIdentifier::generate();
        $account = CanonicalIdentifier::generate();
        $session = CanonicalIdentifier::generate();
        $requestKey = 'rollback-'.CanonicalIdentifier::generate()->value;
        $outboxCount = DB::table('durable_outbox')->count();

        try {
            $execution->execute('security', SessionAdministrationOperation::RevokeSelected->value, $account->value,
                $requestKey, hash('sha256', $requestKey), $actor->value,
                function (string $attemptId) use ($capture, $account, $session): never {
                    $capture->record(CanonicalIdentifier::fromString($attemptId), $account,
                        SessionAdministrationOperation::RevokeSelected, [[
                            'session' => $session->value,
                            'outcome' => 'revoked',
                            'expected_generation' => 1,
                            'actual_generation' => 1,
                        ]]);

                    throw new \RuntimeException('Injected post-capture failure.');
                });
            self::fail('A failed operation committed its event capture.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Injected post-capture failure.', $exception->getMessage());
        }

        self::assertSame($outboxCount, DB::table('durable_outbox')->count());
        self::assertDatabaseMissing('execution_attempts', ['request_key' => $requestKey]);
    }

    public function test_administrative_expiry_uses_current_session_policy_even_before_persisted_deadlines(): void
    {
        $this->test_bulk_session_revoke_reports_expired_terminal_stale_and_revoked_targets_exactly(true);
    }

    public function test_bulk_session_revoke_reports_expired_terminal_stale_and_revoked_targets_exactly(bool $policyExpiry = false): void
    {
        [, $root, $rootSession] = $this->policyRoot();
        $owner = $this->business('organization');
        [$actor, $session] = $this->account($owner);
        [$subject, $activeSession] = $this->account($owner);
        $identity = (string) DB::table('account_session_identities')->where('user_id', $subject->account->value)->value('id');
        $now = now();
        $expiredSession = CanonicalIdentifier::generate();
        $terminalSession = CanonicalIdentifier::generate();
        $staleSession = CanonicalIdentifier::generate();
        foreach ([$expiredSession, $terminalSession, $staleSession] as $id) {
            DB::table('normal_sessions')->insert([
                'id' => $id->value, 'identity_id' => $identity, 'client' => 'web', 'host_key' => 'fixture.example.test', 'host_generation' => 1,
                'secret_verifier' => $this->verifier->digest($id->value, self::SECRET), 'state' => 'Active', 'mfa_proved' => false,
                'credential_generation' => 1, 'authenticated_at' => $policyExpiry && $id->value === $expiredSession->value ? $now->copy()->subDay() : $now,
                'last_activity_at' => $policyExpiry && $id->value === $expiredSession->value ? $now->copy()->subDay() : $now,
                'idle_deadline' => $now->copy()->addMinutes(30), 'absolute_deadline' => $now->copy()->addHours(12),
            ]);
        }
        if (! $policyExpiry) {
            DB::table('normal_sessions')->where('id', $expiredSession->value)->update(['idle_deadline' => $now->copy()->subMinute()]);
        }
        DB::table('normal_sessions')->where('id', $terminalSession->value)->update([
            'state' => 'Revoked', 'end_reason' => 'Existing terminal fixture', 'ended_at' => $now,
        ]);

        $this->grant($actor, 'sessions.bulk_revoke');
        $this->scopeRow($actor, $owner, 'Self');
        $elements = FoundationDataElements::registry();
        $writer = new SensitiveClearanceGovernance($elements);
        $authority = new AuthenticatedDataProtectionChange($this->evaluator,
            new ClearanceManagementCeilings($this->evaluator), $elements, $root, $rootSession, self::SECRET, $this);
        foreach ([$activeSession, $expiredSession, $terminalSession, $staleSession] as $record) {
            $writer->grant($owner, new SensitiveClearanceGrant(CanonicalIdentifier::generate()->value, 'user', $actor->account->value,
                $owner->id->value, 'normal_sessions', 'sessions.bulk_revoke', 'state', $record->value,
                'Active', new \DateTimeImmutable('-1 minute'), null), $root->account, 'Exact bulk Session write Clearance', $authority);
        }

        $access = new DataProtectionAccess($this->evaluator, new DatabaseClearanceResolver,
            new DatabaseEffectiveClassificationResolver($elements), $elements);
        $password = 'fixture-fresh-bulk-administration-password';
        DB::table('credential_identities')->where('user_id', $actor->account->value)->update([
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'established_at' => now(),
        ]);
        $recorded = [];
        $safeguards = new class($recorded) implements SessionAdministrationSafeguards
        {
            public array $recorded;

            public function __construct(array &$recorded)
            {
                $this->recorded = &$recorded;
            }

            public function verifyAndConsume(TrustedContext $actor, CanonicalIdentifier $session, string $secret,
                SessionAdministrationOperation $operation, CanonicalIdentifier $account, array $targets,
                CanonicalIdentifier $confirmation, ?CanonicalIdentifier $preview, string $reason,
                string $fingerprint, CanonicalIdentifier $attempt, array $conditionFacts): array
            {
                if ($operation !== SessionAdministrationOperation::BulkRevoke || $targets === [] || $preview === null
                    || $confirmation->value === '' || $fingerprint === ''
                    || $conditionFacts !== ['target_count' => count($targets)]) {
                    throw new \LogicException('Invalid bulk Session safeguards fixture.');
                }

                return [
                    'proof' => CanonicalIdentifier::generate(),
                    'approval' => null,
                    'riskConfirmation' => CanonicalIdentifier::generate(),
                ];
            }

            public function validateOutcomes(TrustedContext $actor, CanonicalIdentifier $account,
                SessionAdministrationOperation $operation, CanonicalIdentifier $attempt, array $evidence,
                array $outcomes, string $reason): void
            {
                $this->recorded = $outcomes;
            }
        };
        $events = new EventRegistry;
        $execution = new ExecutionTransaction($events);
        $eventCapture = new SessionAdministrationEventCapture($execution, $events);
        $service = new AdministrativeSessionOperations($this->evaluator, $access, $safeguards, $this->sessionLedger,
            $execution, $this->registry, new SessionAdministrationHistory, $eventCapture);
        $targets = [
            new SessionAdministrationTarget($activeSession, 1),
            new SessionAdministrationTarget($expiredSession, 1),
            new SessionAdministrationTarget($terminalSession, 1),
            new SessionAdministrationTarget($staleSession, 2),
        ];
        $command = new SessionAdministrationCommand(SessionAdministrationOperation::BulkRevoke, $subject->account, $targets,
            'Revoke explicit security selection', 'request-'.CanonicalIdentifier::generate()->value,
            CanonicalIdentifier::generate(), new SessionAdministrationProof($password, null), CanonicalIdentifier::generate());

        $result = $service->revoke($actor, $session, self::SECRET, $command);

        self::assertSame(['Revoked', 'Expired', 'Revoked', 'Active'], array_map(
            static fn (CanonicalIdentifier $id): string => (string) DB::table('normal_sessions')->where('id', $id->value)->value('state'),
            [$activeSession, $expiredSession, $terminalSession, $staleSession],
        ));
        $recordedOutcomes = array_column($recorded, 'outcome', 'session');
        $recordedExpectedGenerations = array_column($recorded, 'expected_generation', 'session');
        $recordedActualGenerations = array_column($recorded, 'actual_generation', 'session');
        $resultOutcomes = [];
        foreach ($result->outcomes as $outcome) {
            $resultOutcomes[$outcome['session']->value] = $outcome['outcome'];
        }
        ksort($recordedOutcomes);
        ksort($recordedExpectedGenerations);
        ksort($recordedActualGenerations);
        ksort($resultOutcomes);
        $expectedOutcomes = [
            $activeSession->value => 'revoked',
            $expiredSession->value => 'expired',
            $terminalSession->value => 'already_terminal',
            $staleSession->value => 'denied_ineligible',
        ];
        $expectedGenerations = [
            $activeSession->value => 1,
            $expiredSession->value => 1,
            $terminalSession->value => 1,
            $staleSession->value => 2,
        ];
        $actualGenerations = array_fill_keys(array_keys($expectedGenerations), 1);
        ksort($expectedOutcomes);
        ksort($expectedGenerations);
        ksort($actualGenerations);
        self::assertSame($expectedOutcomes, $recordedOutcomes);
        self::assertSame(1, DB::table('durable_outbox')->where('attempt_id', $result->attempt->value)->count());
        $outboxPayload = DB::table('durable_outbox')->where('attempt_id', $result->attempt->value)->value('payload');
        self::assertSame([
            'account' => $subject->account->value,
            'session' => $activeSession->value,
            'operation' => 'sessions.bulk_revoke',
        ], json_decode((string) $outboxPayload, true, 512, JSON_THROW_ON_ERROR));
        $auditFacts = DB::table('mandatory_audit')->where('attempt_id', $result->attempt->value)->value('facts');
        $auditFacts = is_string($auditFacts) ? json_decode($auditFacts, true, 512, JSON_THROW_ON_ERROR) : null;
        self::assertIsArray($auditFacts);
        self::assertSame('not_applicable', $auditFacts['subscription_entitlement_applicability'] ?? null);
        self::assertArrayNotHasKey('entitlement_decision', $auditFacts);
        self::assertSame(SessionAdministrationSubscriptionEntitlement::NotApplicable,
            SessionAdministrationOperation::BulkRevoke->subscriptionEntitlement());
        self::assertSame(4, DB::table('session_security_history')->where('attempt_id', $result->attempt->value)->count());
        self::assertSame($expectedOutcomes, DB::table('session_security_history')->where('attempt_id', $result->attempt->value)
            ->pluck('outcome', 'session_id')->all());
        self::assertSame($expectedGenerations, $recordedExpectedGenerations);
        self::assertSame($actualGenerations, $recordedActualGenerations);
        self::assertSame($expectedOutcomes, $resultOutcomes);
    }

    private function pendingAccount(RoleOwner $draft, bool $designate = true): CanonicalIdentifier
    {
        $account = CanonicalIdentifier::generate();
        DB::table('user_masters')->insert(['id' => $account->value, 'email' => $account->value.'@example.test']);
        DB::table('customer_account_bindings')->insert(['user_id' => $account->value, 'organization_id' => $draft->id->value, 'created_at' => now()]);
        DB::table('credential_identities')->insert(['user_id' => $account->value]);
        if ($designate) {
            DB::table('administrative_designations')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'context_kind' => 'customer', 'business_id' => $draft->id->value,
                'account_id' => $account->value, 'created_at' => now(),
            ]);
        }

        return $account;
    }

    private function business(string $kind, ?RoleOwner $parent = null, ?RoleOwner $provider = null, bool $active = true, ?CanonicalIdentifier $id = null): RoleOwner
    {
        $owner = new RoleOwner($kind, $id ?? CanonicalIdentifier::generate());
        $professional = CanonicalIdentifier::generate()->value;
        $legal = CanonicalIdentifier::generate()->value;
        DB::table('business_legal_identities')->insert(['id' => $legal, 'legal_name' => 'Fixture', 'legal_form' => 'Company']);
        DB::table('business_professional_identities')->insert(['id' => $professional, 'legal_identity_id' => $legal, 'trading_name' => 'Fixture']);
        DB::table('business_entities')->insert([
            'id' => $owner->id->value, 'kind' => $kind, 'parent_organization_id' => $parent?->id->value,
            'professional_identity_id' => $professional, 'state' => 'Draft', 'version' => 1,
        ]);
        if ($kind === 'organization') {
            DB::table('tenant_contexts')->insert(['id' => CanonicalIdentifier::generate()->value, 'organization_id' => $owner->id->value, 'created_at' => now()]);
            DB::table('service_provider_relationships')->insert([
                'organization_id' => $owner->id->value, 'provider_kind' => $provider === null ? 'main' : 'sub',
                'sub_portal_id' => $provider?->id->value, 'version' => 1, 'effective_at' => now(),
            ]);
        }
        if ($active) {
            DB::table('business_entities')->where('id', $owner->id->value)->update([
                'state' => 'Active', 'version' => 2, 'lifecycle_operation_id' => CanonicalIdentifier::generate()->value,
                'lifecycle_actor' => 'Fixture', 'lifecycle_reason' => 'Fixture activation', 'lifecycle_effective_at' => now(),
            ]);
        }

        return $owner;
    }

    /** @return array{TrustedContext, CanonicalIdentifier} */
    private function account(RoleOwner $owner, bool $mfa = false): array
    {
        $account = CanonicalIdentifier::generate();
        $identity = CanonicalIdentifier::generate()->value;
        $session = CanonicalIdentifier::generate();
        $op = CanonicalIdentifier::generate()->value;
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
            'operation_id' => $op, 'user_id' => $account->value, 'prior_state' => 'Pending Verification', 'next_state' => 'Active',
            'version' => 2, 'actor_reference' => 'Fixture', 'reason' => 'Fixture activation', 'effective_at' => $now, 'recorded_at' => $now,
        ]);
        DB::table('user_masters')->where('id', $account->value)->update([
            'state' => 'Active', 'version' => 2, 'email_verified' => true, 'lifecycle_operation_id' => $op,
            'lifecycle_actor' => 'Fixture', 'lifecycle_reason' => 'Fixture activation', 'lifecycle_at' => $now,
        ]);
        DB::table('account_session_identities')->insert([
            'id' => $identity, 'user_id' => $account->value, 'context_kind' => $kind, 'business_id' => $owner->id->value, 'created_at' => $now,
        ]);
        DB::table('normal_sessions')->insert([
            'id' => $session->value, 'identity_id' => $identity, 'client' => 'web', 'host_key' => 'fixture.example.test', 'host_generation' => 1,
            'secret_verifier' => $this->verifier->digest($session->value, self::SECRET), 'state' => 'Active', 'mfa_proved' => $mfa,
            'credential_generation' => 1, 'authenticated_at' => $now,
            'last_activity_at' => $now,
            'idle_deadline' => $now->copy()->addMinutes(30), 'absolute_deadline' => $now->copy()->addHours(12),
        ]);

        return [TrustedContext::fromVerifiedFacts($account, $account, $owner->type, $owner->id, 'operate'), $session];
    }

    private function portal(): RoleOwner
    {
        $portal = new RoleOwner('main', CanonicalIdentifier::generate());
        $target = CanonicalIdentifier::generate()->value;
        $owner = CanonicalIdentifier::generate()->value;
        $set = CanonicalIdentifier::generate()->value;
        DB::table('installation_controls')->insert(['target_id' => $target, 'state' => 'uninitialized', 'generation' => 1]);
        DB::table('owner_masters')->insert(['id' => $owner, 'owner_type' => 'individual', 'official_name' => 'Fixture', 'version' => 1]);
        DB::table('ownership_sets')->insert([
            'id' => $set, 'business_type' => 'main', 'business_id' => $portal->id->value, 'version' => 1,
        ]);
        DB::table('ownership_links')->insert(['id' => CanonicalIdentifier::generate()->value, 'set_id' => $set, 'owner_id' => $owner, 'created_at' => now()]);
        DB::table('main_portal_identity')->insert([
            'slot' => 1, 'id' => $portal->id->value, 'target_id' => $target, 'ownership_set_id' => $set,
            'legal_name' => 'Fixture', 'legal_form' => 'Company', 'created_at' => now(),
        ]);
        DB::table('main_portal_professional_identity')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'portal_id' => $portal->id->value,
            'trading_name' => 'Fixture', 'association_reference' => 'Fixture', 'created_at' => now(),
        ]);

        return $portal;
    }

    private function installRoot(RoleOwner $portal, TrustedContext $root): CanonicalIdentifier
    {
        $target = DB::table('main_portal_identity')->where('id', $portal->id->value)->value('target_id');
        $role = CanonicalIdentifier::generate();
        DB::table('protected_root_identity')->insert([
            'slot' => 1, 'portal_id' => $portal->id->value, 'account_id' => $root->account->value,
            'role_id' => $role->value, 'assignment_id' => CanonicalIdentifier::generate()->value, 'created_at' => now(),
        ]);
        DB::table('installation_controls')->where('target_id', $target)->update(['state' => 'preparing', 'generation' => 2]);
        $now = now();
        DB::table('deployment_secrets')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'target_id' => $target, 'generation' => 2,
            'operator_reference' => 'Fixture', 'verifier_reference' => 'Fixture', 'state' => 'issued',
            'issued_at' => $now, 'expires_at' => $now->copy()->addMinutes(15),
        ]);
        DB::table('deployment_secrets')->where('target_id', $target)->update(['state' => 'consumed', 'consumed_at' => now()]);
        DB::table('installation_controls')->where('target_id', $target)->update(['state' => 'installed', 'installed_at' => now()]);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        DB::statement('SET CONSTRAINTS ALL DEFERRED');

        return $role;
    }

    private function scopeRow(TrustedContext $actor, RoleOwner $target, string $selector, ?CanonicalIdentifier $assignment = null, bool $excluded = false): void
    {
        DB::table('authorization_scope_mappings')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'account_id' => $actor->account->value,
            'context_id' => $actor->context->value, 'target_id' => $target->id->value, 'selector' => $selector,
            'initial_assignment_id' => $assignment?->value, 'excluded' => $excluded, 'created_at' => now(),
        ]);
    }

    private function grant(TrustedContext $actor, string $key, string $capability = 'use'): string
    {
        [$permission] = $this->catalogue->permissionIds([$key]);
        $id = CanonicalIdentifier::generate()->value;
        DB::table('authorization_direct_grants')->insert([
            'id' => $id, 'account_id' => $actor->account->value, 'context_id' => $actor->context->value,
            'permission_id' => $permission, 'capability' => $capability, 'created_at' => now(),
        ]);

        return $id;
    }

    private function associate(TrustedContext $actor, RoleOwner $unit): void
    {
        DB::table('user_business_associations')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'user_id' => $actor->account->value,
            'unit_id' => $unit->id->value, 'created_at' => now(),
        ]);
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
}

// Exercise real reservation conversion without claiming a qualified Subscription or Route.
final class CreationCapacityFixture implements CreationPrerequisites
{
    public bool $omitReservation = false;

    public bool $substituteSubject = false;

    private bool $convert = false;

    public function enableConversion(): void
    {
        $this->convert = true;
    }

    public bool $omitEntity = false;

    public bool $extraUser = false;

    public bool $wrongUser = false;

    /** @var array<string,string> */
    private array $reservations = [];

    public function assertCurrentCreator(TrustedContext $actor, CreationPlan $plan): void {}

    public function assertCommercialBeforeAccount(CreationPlan $plan, CanonicalIdentifier $business, string $attempt): ?CreationCapacity
    {
        $this->reservations = [];
        $customer = $plan->kind === BusinessKind::Organization && DB::table('service_provider_relationships')
            ->where('organization_id', $business->value)->where('provider_kind', 'sub')->exists();
        $pools = new CreationCapacity($plan->reuseAccount === null ? 'fixture-first-account' : null,
            $customer ? 'fixture-provider-customer' : null, $plan->kind->isUnit() ? 'fixture-combined-units' : null);
        if ($this->omitReservation) {
            return null;
        }
        $ledger = new CapacityReservation;
        $entity = $pools->businessUnit ?? $pools->providerCustomer;
        if ($entity !== null && ! $this->omitEntity) {
            $this->reservations[$entity] = $ledger->reserve($entity, $business->value, $attempt, 60);
        }
        if ($pools->user !== null || $this->extraUser) {
            $this->reservations['fixture-first-account'] = $ledger->reserve('fixture-first-account',
                $this->wrongUser ? 'unrelated-user' : ($plan->accountBinding ?? $plan->reuseAccount->value), $attempt, 60);
        }

        return $pools;
    }

    public function assertCompleteAuthorityAndCapacity(CreationPlan $plan, CanonicalIdentifier $business, CanonicalIdentifier $account, string $attempt): void
    {
        if ($this->convert) {
            foreach ($this->reservations as $pool => $reservation) {
                (new CapacityReservation)->convert($pool, $reservation, $attempt);
                if ($this->substituteSubject) {
                    DB::table('capacity_allocations')->where('id', $reservation)->update(['subject_key' => 'another-target']);
                }
            }
        }
    }
}
