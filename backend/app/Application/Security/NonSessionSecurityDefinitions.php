<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Configuration\SettingDefinition;
use App\Shared\Configuration\TypedConfiguration;

/** Approved ordinary security policy inputs; immutable controls remain in their owning mechanisms. */
final class NonSessionSecurityDefinitions
{
    public static function register(TypedConfiguration $configuration): void
    {
        foreach ([
            'password.minimum' => ['int', 8, 8, null, 'Master §15.11.2'],
            'password.maximum' => ['int', 128, 64, null, 'Master §15.11.2'],
            'password.history' => ['int', 5, 5, 10, 'Master §15.11.2'],
            'password.uppercase' => ['bool', false, null, null, 'Master §15.11.2'],
            'password.lowercase' => ['bool', false, null, null, 'Master §15.11.2'],
            'password.number' => ['bool', false, null, null, 'Master §15.11.2'],
            'password.special' => ['bool', false, null, null, 'Master §15.11.2'],
            'login.email_enabled' => ['bool', true, null, null, 'Master §15.11.3'],
            'login.mobile_enabled' => ['bool', false, null, null, 'Master §15.11.3'],
            'login.username_enabled' => ['bool', false, null, null, 'Master §15.11.3'],
            'mfa.mandatory' => ['bool', false, null, null, 'Master §15.11.5'],
        ] as $key => [$type, $default, $minimum, $maximum, $source]) {
            $configuration->register(new SettingDefinition(
                key: $key, owner: 'security', source: $source, type: $type,
                default: $default, contexts: ['main', 'provider', 'organization', 'unit'],
                inheritable: true, overridable: true, version: 1,
                minimum: $minimum, maximum: $maximum,
                authority: 'Master §§10.5–10.8', acceptance: 'Group 04 security policy',
            ));
        }

        foreach ([
            'mfa.challenge_attempts' => [5, 3, 5],
            'mfa.challenge_window_seconds' => [60, 60, 300],
        ] as $key => [$default, $minimum, $maximum]) {
            $configuration->register(new SettingDefinition(
                key: $key, owner: 'security', source: 'Master §15.11.5', type: 'int', default: $default,
                contexts: ['main'], inheritable: false, overridable: false, version: 1,
                minimum: $minimum, maximum: $maximum,
                authority: 'Main Portal only; account-wide TOTP challenge security control',
                acceptance: 'Group 04 TOTP challenge rate limit',
            ));
        }
    }
}
