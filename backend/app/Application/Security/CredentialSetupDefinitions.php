<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Configuration\SettingDefinition;
use App\Shared\Configuration\TypedConfiguration;

/** Approved ordinary defaults. Protected installation uses explicit input. */
final class CredentialSetupDefinitions
{
    public static function register(TypedConfiguration $configuration): void
    {
        foreach ([
            'credential.setup_mode' => [CredentialSetupMode::Otp->value, array_column(CredentialSetupMode::cases(), 'value')],
            // This setting selects the OTP channel. Initial Temporary Password delivery remains Email-only.
            'credential.setup_channel' => ['email', array_column(RecoveryChannel::cases(), 'value')],
        ] as $key => [$default, $allowed]) {
            $configuration->register(new SettingDefinition(
                key: $key, owner: 'security', source: 'Master §15.11.4',
                type: 'string', default: $default, contexts: ['main', 'provider', 'organization', 'unit'],
                inheritable: true, overridable: true, version: 1,
                authority: 'Master §10.8; ordinary effective policy before account setup',
                acceptance: 'MPI.R004, MPI.R007, SPI.R006, OIP.R007, BUI.R013',
                allowedValues: $allowed,
            ));
        }

        foreach (['credential.temporary_password_minutes', 'credential.setup_session_minutes'] as $key) {
            $configuration->register(new SettingDefinition(
                key: $key, owner: 'security', source: 'Master §15.11.4', type: 'int', default: 15,
                contexts: ['main', 'provider', 'organization', 'unit'], inheritable: true, overridable: true,
                version: 1, minimum: 5, maximum: 15,
                authority: 'Main Portal security governance; exact applicable scope and approved eligibility',
                acceptance: 'Group 04 restricted initial credential establishment',
            ));
        }
    }
}
