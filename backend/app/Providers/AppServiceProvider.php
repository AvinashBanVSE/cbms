<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Configuration\PlatformSettingDefinitions;
use App\Application\Security\CredentialSetupDefinitions;
use App\Application\Security\NonSessionSecurityDefinitions;
use App\Application\Security\SessionSettingDefinitions;
use App\Shared\Configuration\TypedConfiguration;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(TypedConfiguration::class, static function (): TypedConfiguration {
            $configuration = new TypedConfiguration;
            PlatformSettingDefinitions::register($configuration);
            SessionSettingDefinitions::register($configuration);
            NonSessionSecurityDefinitions::register($configuration);
            CredentialSetupDefinitions::register($configuration);

            return $configuration;
        });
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
