<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Authorization\CentralAuthorization;
use App\Application\Authorization\FoundationAuthorization;
use App\Application\Communication\DatabaseRecoveryNoticeDispatchAdmission;
use App\Application\Communication\MailjetEmailProviderAdapter;
use App\Application\Communication\MailjetProviderConfigurationQualificationProbe;
use App\Application\Communication\ProviderAdapterCapability;
use App\Application\Communication\ProviderAdapterDefinition;
use App\Application\Communication\ProviderAdapterRegistry;
use App\Application\Communication\ProviderChannel;
use App\Application\Communication\ProviderEmailCredentialResolver;
use App\Application\Communication\NotificationProviderEmailWorker;
use App\Application\Communication\NotificationProviderEmailEvidenceAccess;
use App\Application\Communication\FailClosedNotificationProviderEmailEvidenceAccess;
use App\Application\Communication\NotificationProviderEmailEvidenceWorker;
use App\Application\Communication\RecoveryNoticeDispatchAdmission;
use App\Application\Communication\RecoveryNoticeAttemptLedger;
use App\Application\Communication\RecoveryNoticeProviderAccess;
use App\Application\Communication\FailClosedRecoveryNoticeProviderAccess;
use App\Application\Communication\RecoveryNoticeProviderOutcomeAuditor;
use App\Application\Communication\RecoveryNoticeProviderWorker;
use App\Application\Communication\RuntimeProviderEmailCredentialResolver;
use App\Application\Communication\SmtpEmailProviderAdapter;
use App\Application\Communication\SymfonySmtpEmailTransportFactory;
use App\Application\Communication\ZohoCpaasEmailEvidenceAdapter;
use App\Application\Communication\ZohoCpaasEmailProviderAdapter;
use App\Application\Configuration\ConfigurationInitialization;
use App\Application\Configuration\MainPortalConfigurationGateway;
use App\Application\Configuration\MainPortalConfigurationGatewayContract;
use App\Application\Configuration\DatabaseConfigurationSafeguards;
use App\Application\Configuration\PlatformSettingDefinitions;
use App\Application\Configuration\SecurityPolicySafeguards;
use App\Application\Configuration\SecuritySettings;
use App\Application\Configuration\SessionPolicySafeguards;
use App\Application\DataProtection\DatabaseClearanceResolver;
use App\Application\DataProtection\DatabaseEffectiveClassificationResolver;
use App\Application\DataProtection\DataProtectionAccess;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\OperationRegistry;
use App\Application\Execution\RequestAttributeTrustedIngressProvider;
use App\Application\Execution\TrustedIngressProvider;
use App\Application\Installation\DeploymentSecretVerifier;
use App\Application\Installation\FailClosedProtectedInstallationFinalizationReadiness;
use App\Application\Installation\FailClosedProtectedInstallationReadinessEvidenceProvider;
use App\Application\Installation\HmacDeploymentSecretVerifier;
use App\Application\Installation\MainPortalOperationalOverview;
use App\Application\Installation\MainPortalOperationalOverviewContract;
use App\Application\Installation\ProtectedConsoleAuthority;
use App\Application\Installation\ProtectedConsoleOwnerRecoveryContract;
use App\Application\Installation\ProtectedConsoleSessionRevocationContract;
use App\Application\Installation\ProtectedInstallationAttempt;
use App\Application\Installation\ProtectedInstallationAttemptContract;
use App\Application\Installation\ProtectedInstallationContext;
use App\Application\Installation\ProtectedInstallationFinalizationAdmission;
use App\Application\Installation\ProtectedInstallationFinalizationAdmissionContract;
use App\Application\Installation\ProtectedInstallationFinalizationReadiness;
use App\Application\Installation\ProtectedInstallationCredentialMaterialProvider;
use App\Application\Installation\ProtectedInstallationReadinessEvidenceProvider;
use App\Application\Installation\DatabaseInstallationOwnerCredentialMaterialProvider;
use App\Application\Installation\FailClosedInstallationOwnerChannel;
use App\Application\Installation\InstallationOwnerChannel;
use App\Application\Installation\InstallationOwnerSetup;
use App\Application\Installation\ProtectedInstallationOwnerSetupContract;
use App\Application\Installation\ProtectedInstallationStaging;
use App\Application\Installation\ProtectedInstallationStagingContract;
use App\Application\Installation\ProtectedOwnerHandover;
use App\Application\Installation\RequestAttributeProtectedConsoleAuthority;
use App\Application\Installation\RequestAttributeProtectedConsoleOwnerRecovery;
use App\Application\Installation\RequestAttributeProtectedConsoleSessionRevocation;
use App\Application\Installation\RequestAttributeProtectedInstallationContext;
use App\Application\Installation\RequestAttributeProtectedOwnerHandover;
use App\Application\Security\CredentialSetupDefinitions;
use App\Application\Security\BreachChecker;
use App\Application\Security\FailClosedBreachChecker;
use App\Application\Security\CredentialSetupPolicyResolver;
use App\Application\Security\DatabaseSessionAdministrationSafeguards;
use App\Application\Security\MainPortalSessionAdministrationGateway;
use App\Application\Security\MainPortalSessionAdministrationGatewayContract;
use App\Application\Security\MainPortalSessionGateway;
use App\Application\Security\MainPortalSessionGatewayContract;
use App\Application\Security\MainPortalSessionOperations;
use App\Application\Security\MandatoryMfaPolicyResolver;
use App\Application\Security\NonSessionSecurityDefinitions;
use App\Application\Security\PasswordPolicyResolver;
use App\Application\Security\RequestAttributeSessionBindingProvider;
use App\Application\Security\SecurityEventContracts;
use App\Application\Security\SessionAdministrationSafeguards;
use App\Application\Security\SessionBindingProvider;
use App\Application\Security\SessionLedger;
use App\Application\Security\SessionSettingDefinitions;
use App\Application\Security\SetupSessionValidityResolver;
use App\Application\Security\TotpChallengePolicyResolver;
use App\Application\Storage\FailClosedObjectStorageAdapter;
use App\Application\Storage\FailClosedObjectStorageContentScanner;
use App\Application\Storage\FailClosedObjectStorageAccessAuthorizer;
use App\Application\Storage\ObjectStorageAdapter;
use App\Application\Storage\ObjectStorageAccessAuthorizer;
use App\Application\Storage\ObjectStorageContentScanner;
use App\Application\Storage\DatabaseObjectStorageMetadataRepository;
use App\Application\Storage\ObjectStorageMetadataRepository;
use App\Application\Storage\FailClosedObjectStorageUsageAccessAuthorizer;
use App\Application\Storage\FailClosedObjectStorageLogicalDatabaseUsageReader;
use App\Application\Storage\DatabaseObjectStorageUsageReader;
use App\Application\Storage\DatabaseObjectStorageLogicalFileUsageReader;
use App\Application\Storage\ObjectStorageLogicalFileUsageReader;
use App\Application\Storage\ObjectStorageLogicalDatabaseUsageReader;
use App\Application\Storage\ObjectStorageUsageAccessAuthorizer;
use App\Application\Storage\ObjectStorageUsageReader;
use App\Shared\Configuration\TypedConfiguration;
use App\Shared\DataGovernance\DataElementRegistry;
use App\Shared\DataGovernance\FoundationDataElements;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(SymfonySmtpEmailTransportFactory::class);
        $this->app->singleton(ProviderAdapterRegistry::class, static function (Application $app): ProviderAdapterRegistry {
            $registry = new ProviderAdapterRegistry;
            $registry->register(new ProviderAdapterDefinition(
                SmtpEmailProviderAdapter::IDENTITY,
                SmtpEmailProviderAdapter::VERSION,
                [ProviderChannel::Email->value => [ProviderAdapterCapability::Dispatch]],
                emailAdapter: new SmtpEmailProviderAdapter($app->make(SymfonySmtpEmailTransportFactory::class)),
            ));
            $registry->register(new ProviderAdapterDefinition(
                ZohoCpaasEmailProviderAdapter::IDENTITY,
                ZohoCpaasEmailProviderAdapter::VERSION,
                [ProviderChannel::Email->value => [
                    ProviderAdapterCapability::Dispatch,
                    ProviderAdapterCapability::IdempotentSubmission,
                    ProviderAdapterCapability::StatusInquiry,
                ]],
                emailAdapter: new ZohoCpaasEmailProviderAdapter($app->make(Factory::class)),
                emailEvidenceAdapter: new ZohoCpaasEmailEvidenceAdapter($app->make(Factory::class)),
            ));
            $registry->register(new ProviderAdapterDefinition(
                MailjetEmailProviderAdapter::IDENTITY,
                MailjetEmailProviderAdapter::VERSION,
                [ProviderChannel::Email->value => [ProviderAdapterCapability::Dispatch]],
                configurationQualificationProbe: new MailjetProviderConfigurationQualificationProbe(
                    $app->make(Factory::class), $app->make(ProviderEmailCredentialResolver::class)),
                emailAdapter: new MailjetEmailProviderAdapter($app->make(Factory::class)),
            ));

            return $registry;
        });
        $this->app->bind(RecoveryNoticeDispatchAdmission::class, DatabaseRecoveryNoticeDispatchAdmission::class);
        $this->app->bind(RecoveryNoticeProviderAccess::class, FailClosedRecoveryNoticeProviderAccess::class);
        $this->app->singleton(RecoveryNoticeAttemptLedger::class, static fn (Application $app): RecoveryNoticeAttemptLedger =>
            new RecoveryNoticeAttemptLedger(
                $app->make(RecoveryNoticeDispatchAdmission::class),
                $app->make(RecoveryNoticeProviderOutcomeAuditor::class),
            ));
        // The worker is composable, but its default provider access remains
        // fail-closed until an independently qualified runtime binding exists.
        $this->app->singleton(RecoveryNoticeProviderWorker::class);
        // Generic notification dispatch remains a non-serving composition
        // boundary until an authorized message/recipient producer is wired.
        $this->app->singleton(NotificationProviderEmailWorker::class);
        $this->app->bind(NotificationProviderEmailEvidenceAccess::class,
            FailClosedNotificationProviderEmailEvidenceAccess::class);
        // Generic evidence reconciliation is composable, but remains fail-closed
        // until a trusted recipient/connection evidence binding is qualified.
        $this->app->singleton(NotificationProviderEmailEvidenceWorker::class);
        $this->app->bind(ProviderEmailCredentialResolver::class, RuntimeProviderEmailCredentialResolver::class);
        $this->app->bind(TrustedIngressProvider::class, RequestAttributeTrustedIngressProvider::class);
        $this->app->bind(ProtectedConsoleAuthority::class, RequestAttributeProtectedConsoleAuthority::class);
        $this->app->bind(ProtectedInstallationContext::class, RequestAttributeProtectedInstallationContext::class);
        $this->app->bind(ProtectedInstallationFinalizationReadiness::class,
            FailClosedProtectedInstallationFinalizationReadiness::class);
        $this->app->bind(ProtectedInstallationReadinessEvidenceProvider::class,
            FailClosedProtectedInstallationReadinessEvidenceProvider::class);
        // This provider reads only completed owner setup evidence. Readiness
        // remains fail-closed and no route consumes it until the full boundary
        // is explicitly wired and qualified.
        $this->app->bind(ProtectedInstallationCredentialMaterialProvider::class,
            DatabaseInstallationOwnerCredentialMaterialProvider::class);
        $this->app->bind(InstallationOwnerChannel::class, FailClosedInstallationOwnerChannel::class);
        $this->app->bind(ProtectedInstallationOwnerSetupContract::class, InstallationOwnerSetup::class);
        $this->app->bind(MainPortalConfigurationGatewayContract::class, MainPortalConfigurationGateway::class);
        $this->app->bind(BreachChecker::class, FailClosedBreachChecker::class);
        $this->app->bind(ProtectedInstallationFinalizationAdmissionContract::class,
            ProtectedInstallationFinalizationAdmission::class);
        $this->app->bind(ProtectedInstallationAttemptContract::class, ProtectedInstallationAttempt::class);
        $this->app->bind(ProtectedInstallationStagingContract::class, ProtectedInstallationStaging::class);
        $this->app->bind(ProtectedConsoleSessionRevocationContract::class, RequestAttributeProtectedConsoleSessionRevocation::class);
        $this->app->bind(ProtectedConsoleOwnerRecoveryContract::class, RequestAttributeProtectedConsoleOwnerRecovery::class);
        $this->app->bind(ProtectedOwnerHandover::class, RequestAttributeProtectedOwnerHandover::class);
        $this->app->bind(SessionBindingProvider::class, RequestAttributeSessionBindingProvider::class);
        $this->app->bind(MainPortalSessionOperations::class, SessionLedger::class);
        $this->app->bind(MainPortalSessionGatewayContract::class, MainPortalSessionGateway::class);
        $this->app->bind(MainPortalSessionAdministrationGatewayContract::class, MainPortalSessionAdministrationGateway::class);
        $this->app->bind(MainPortalOperationalOverviewContract::class, MainPortalOperationalOverview::class);
        $this->app->singleton(RecoveryNoticeProviderOutcomeAuditor::class);
        $this->app->singleton(EventRegistry::class, static function (): EventRegistry {
            $events = new EventRegistry;
            SecurityEventContracts::register($events);

            return $events;
        });
        $this->app->singleton(DataElementRegistry::class, static fn (): DataElementRegistry => FoundationDataElements::registry());
        $this->app->singleton(DatabaseClearanceResolver::class,
            static fn (Application $app): DatabaseClearanceResolver => new DatabaseClearanceResolver(
                elements: $app->make(DataElementRegistry::class)));
        $this->app->singleton(DatabaseEffectiveClassificationResolver::class,
            static fn (Application $app): DatabaseEffectiveClassificationResolver => new DatabaseEffectiveClassificationResolver(
                $app->make(DataElementRegistry::class),
            ));
        $this->app->singleton(DataProtectionAccess::class,
            static fn (Application $app): DataProtectionAccess => new DataProtectionAccess(
                $app->make(CentralAuthorization::class),
                $app->make(DatabaseClearanceResolver::class),
                $app->make(DatabaseEffectiveClassificationResolver::class),
                $app->make(DataElementRegistry::class),
            ));

        $this->app->singleton(TypedConfiguration::class, static function (): TypedConfiguration {
            $configuration = new TypedConfiguration;
            PlatformSettingDefinitions::register($configuration);
            SessionSettingDefinitions::register($configuration);
            NonSessionSecurityDefinitions::register($configuration);
            CredentialSetupDefinitions::register($configuration);

            return $configuration;
        });
        $this->app->singleton(OperationRegistry::class, static function (Application $app): OperationRegistry {
            $operations = new OperationRegistry($app->make(TypedConfiguration::class));
            FoundationAuthorization::register($operations);

            return $operations;
        });
        $this->app->bind(PasswordPolicyResolver::class, SecuritySettings::class);
        $this->app->bind(MandatoryMfaPolicyResolver::class, SecuritySettings::class);
        $this->app->bind(SetupSessionValidityResolver::class, SecuritySettings::class);
        $this->app->bind(TotpChallengePolicyResolver::class, SecuritySettings::class);
        $this->app->bind(CredentialSetupPolicyResolver::class, ConfigurationInitialization::class);
        $this->app->bind(SessionAdministrationSafeguards::class, DatabaseSessionAdministrationSafeguards::class);
        $this->app->bind(SessionPolicySafeguards::class, DatabaseConfigurationSafeguards::class);
        $this->app->bind(SecurityPolicySafeguards::class, DatabaseConfigurationSafeguards::class);
        $this->app->bind(DeploymentSecretVerifier::class, HmacDeploymentSecretVerifier::class);
        // Object storage remains non-serving until an adapter, destination and
        // scanner are independently qualified under the storage contract.
        $this->app->bind(ObjectStorageAdapter::class, FailClosedObjectStorageAdapter::class);
        $this->app->bind(ObjectStorageContentScanner::class, FailClosedObjectStorageContentScanner::class);
        $this->app->bind(ObjectStorageAccessAuthorizer::class, FailClosedObjectStorageAccessAuthorizer::class);
        $this->app->bind(ObjectStorageUsageAccessAuthorizer::class, FailClosedObjectStorageUsageAccessAuthorizer::class);
        $this->app->bind(ObjectStorageMetadataRepository::class, DatabaseObjectStorageMetadataRepository::class);
        // File-byte attribution is implemented, but its access boundary still
        // resolves to the fail-closed authorizer until the storage capability
        // is independently qualified. Combined usage remains fail-closed until
        // an approved logical database-byte reader exists.
        $this->app->bind(ObjectStorageLogicalFileUsageReader::class, DatabaseObjectStorageLogicalFileUsageReader::class);
        $this->app->bind(ObjectStorageLogicalDatabaseUsageReader::class, FailClosedObjectStorageLogicalDatabaseUsageReader::class);
        $this->app->bind(ObjectStorageUsageReader::class, DatabaseObjectStorageUsageReader::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        config()->set('database.connections', [
            'pgsql' => config('database.connections.pgsql'),
        ]);
    }
}
