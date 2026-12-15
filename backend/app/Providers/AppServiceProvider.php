<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Authorization\FoundationAuthorization;
use App\Application\Configuration\ConfigurationInitialization;
use App\Application\Configuration\PlatformSettingDefinitions;
use App\Application\Configuration\SecuritySettings;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\OperationRegistry;
use App\Application\Installation\DeploymentSecretVerifier;
use App\Application\Installation\HmacDeploymentSecretVerifier;
use App\Application\Security\CredentialSetupDefinitions;
use App\Application\Security\CredentialSetupPolicyResolver;
use App\Application\Security\DatabaseSessionAdministrationSafeguards;
use App\Application\Security\MandatoryMfaPolicyResolver;
use App\Application\Security\NonSessionSecurityDefinitions;
use App\Application\Security\PasswordPolicyResolver;
use App\Application\Security\SessionAdministrationEventCapture;
use App\Application\Security\SessionAdministrationSafeguards;
use App\Application\Security\SessionSettingDefinitions;
use App\Application\Security\SetupSessionValidityResolver;
use App\Application\Security\TotpChallengePolicyResolver;
use App\Shared\Configuration\TypedConfiguration;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(EventRegistry::class, static function (): EventRegistry {
            $events = new EventRegistry;
            $events->register(SessionAdministrationEventCapture::EVENT, 'security');

            return $events;
        });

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
        $this->app->bind(DeploymentSecretVerifier::class, HmacDeploymentSecretVerifier::class);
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
