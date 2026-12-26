<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Configuration\ConfigurationInitialization;
use App\Application\Execution\InitializationInventory;
use App\Application\Execution\OperationRegistry;
use App\Application\Execution\RegisteredOperation;
use App\Application\Security\CredentialSetupMode;
use App\Shared\Configuration\EffectiveSetting;
use App\Shared\Configuration\TypedConfiguration;
use InvalidArgumentException;
use Tests\TestCase;

final class ConfigurationInitializationTest extends TestCase
{
    public function test_ordinary_defaults_are_registered_and_protected_selection_is_explicit(): void
    {
        $configuration = app(TypedConfiguration::class);
        $mode = $configuration->resolve('credential.setup_mode', 'provider');
        $channel = $configuration->resolve('credential.setup_channel', 'provider');
        self::assertSame(['mode' => 'otp', 'temporary_password_channel' => null, 'otp_channel' => 'email'], app(ConfigurationInitialization::class)->ordinarySetup([
            'credential.setup_mode' => $mode, 'credential.setup_channel' => $channel,
        ]));
        self::assertSame('both', CredentialSetupMode::requireExplicit('both_required')->ordinaryMode());
        self::assertSame('temporary', CredentialSetupMode::requireExplicit('temporary_password')->ordinaryMode());
        $this->expectException(InvalidArgumentException::class);
        CredentialSetupMode::requireExplicit('');
    }

    public function test_setup_rejects_missing_current_policy_and_invalid_mode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(ConfigurationInitialization::class)->ordinarySetup([]);
    }

    public function test_registered_mode_rejects_unsupported_override(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(TypedConfiguration::class)->resolve('credential.setup_mode', 'main', local: ['value' => 'none', 'version' => 1]);
    }

    public function test_both_required_keeps_temporary_email_and_selects_configured_otp_channel(): void
    {
        $configuration = app(TypedConfiguration::class);
        self::assertSame(['mode' => 'both', 'temporary_password_channel' => 'email', 'otp_channel' => 'sms'], app(ConfigurationInitialization::class)->ordinarySetup([
            'credential.setup_mode' => $configuration->resolve('credential.setup_mode', 'main', local: ['value' => 'both_required', 'version' => 1]),
            'credential.setup_channel' => $configuration->resolve('credential.setup_channel', 'main', local: ['value' => 'sms', 'version' => 1]),
        ]));
    }

    public function test_temporary_password_remains_email_only_when_configured_otp_channel_is_sms(): void
    {
        $configuration = app(TypedConfiguration::class);
        self::assertSame(['mode' => 'temporary', 'temporary_password_channel' => 'email', 'otp_channel' => null],
            app(ConfigurationInitialization::class)->ordinarySetup([
                'credential.setup_mode' => $configuration->resolve('credential.setup_mode', 'main', local: ['value' => 'temporary_password', 'version' => 1]),
                'credential.setup_channel' => $configuration->resolve('credential.setup_channel', 'main', local: ['value' => 'sms', 'version' => 1]),
            ]));
    }

    public function test_operation_prerequisites_read_only_registered_dependencies_and_reject_stale_values(): void
    {
        $configuration = app(TypedConfiguration::class);
        $operations = new OperationRegistry($configuration);
        $operations->register(new RegisteredOperation('fixture.setup', 'security', 'Master §15.11.4', ['provider'],
            ['credential.setup_mode', 'credential.setup_channel']));
        $inventory = new InitializationInventory($configuration, $operations);
        $reads = [];
        $values = $inventory->currentPrerequisites('fixture.setup', 'provider', function (string $key) use ($configuration, &$reads): EffectiveSetting {
            $reads[] = $key;

            return $configuration->resolve($key, 'provider');
        });
        self::assertSame(['credential.setup_mode', 'credential.setup_channel'], $reads);
        self::assertSame('email', $values['credential.setup_channel']->value);
        $this->expectException(InvalidArgumentException::class);
        $inventory->currentPrerequisites('fixture.setup', 'provider',
            static fn (string $key): EffectiveSetting => new EffectiveSetting($key, 'email', 'override', 2, 1));
    }

    public function test_operation_prerequisite_projection_is_fail_closed_and_not_authorization(): void
    {
        $configuration = app(TypedConfiguration::class);
        $operations = new OperationRegistry($configuration);
        $operations->register(new RegisteredOperation('fixture.setup', 'security', 'Master §15.11.4', ['main'],
            ['credential.setup_mode', 'credential.setup_channel']));
        $inventory = new InitializationInventory($configuration, $operations);
        $resolved = $inventory->prerequisiteProjection('fixture.setup', 'main',
            static fn (string $key): EffectiveSetting => $configuration->resolve($key, 'main'));

        self::assertSame('satisfied', $resolved['state']);
        self::assertSame(['credential.setup_mode', 'credential.setup_channel'], array_column($resolved['prerequisites'], 'key'));
        self::assertSame(['resolved', 'resolved'], array_column($resolved['prerequisites'], 'state'));
        self::assertSame(1, $resolved['prerequisites'][0]['valueVersion']);

        $unavailable = $inventory->prerequisiteProjection('fixture.setup', 'main',
            static fn (string $key): EffectiveSetting => throw new InvalidArgumentException('Current fact unavailable.'));
        self::assertSame('unsatisfied', $unavailable['state']);
        self::assertSame(['unavailable', 'unavailable'], array_column($unavailable['prerequisites'], 'state'));
    }
}
