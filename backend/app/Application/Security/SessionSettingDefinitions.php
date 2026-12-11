<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Configuration\SettingDefinition;
use App\Shared\Configuration\TypedConfiguration;

/** Source-approved SES defaults for the canonical initialization inventory (MPI.R004). */
final class SessionSettingDefinitions
{
    public static function register(TypedConfiguration $configuration): void
    {
        $defaults = [
            'session.web_limit' => [SessionPolicy::DEFAULT_WEB, 'SES.R013'],
            'session.desktop_limit' => [SessionPolicy::DEFAULT_DESKTOP, 'SES.R013'],
            'session.mobile_limit' => [SessionPolicy::DEFAULT_MOBILE, 'SES.R013'],
            'session.overall_limit' => [SessionPolicy::DEFAULT_OVERALL, 'SES.R013'],
            'session.idle_minutes' => [SessionPolicy::DEFAULT_IDLE_MINUTES, 'SES.R016'],
            'session.absolute_minutes' => [SessionPolicy::DEFAULT_ABSOLUTE_MINUTES, 'SES.R016'],
            'session.access_token_minutes' => [15, 'SES.R016'],
        ];

        foreach ($defaults as $key => [$default, $source]) {
            $configuration->register(new SettingDefinition(
                key: $key,
                owner: 'security',
                source: 'Group 04 / '.$source,
                type: 'int',
                default: $default,
                contexts: ['main', 'provider', 'organization', 'unit'],
                inheritable: true,
                overridable: true,
                version: 1,
                minimum: 1,
                authority: 'SES.R010, SES.R018',
                acceptance: 'SES.S022',
            ));
        }
    }
}
