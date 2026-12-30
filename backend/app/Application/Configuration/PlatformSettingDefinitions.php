<?php

declare(strict_types=1);

namespace App\Application\Configuration;

use App\Shared\Configuration\SettingDefinition;
use App\Shared\Configuration\TypedConfiguration;
use App\Shared\Time\CanonicalTime;

/** Fixed product boundaries included in the source-linked MPI.R004 inventory. */
final class PlatformSettingDefinitions
{
    public static function register(TypedConfiguration $configuration): void
    {
        foreach ([
            'platform.country' => 'India',
            'platform.currency' => 'INR',
            'platform.currency_symbol' => '₹',
            'platform.time_zone' => CanonicalTime::DISPLAY_TIME_ZONE,
            'platform.ui_language' => 'English',
            'platform.communication_language' => 'English',
            'platform.system_calendar' => 'Gregorian',
            'platform.number_grouping' => 'Indian',
            'platform.measurement_system' => 'Metric',
        ] as $key => $value) {
            $configuration->register(new SettingDefinition(
                key: $key,
                owner: 'platform',
                source: 'Master §§6B.2, 6B.5',
                type: 'string',
                default: $value,
                contexts: ['main', 'provider', 'organization', 'unit'],
                inheritable: false,
                overridable: false,
                version: 1,
                initialCategory: 'fixed',
                authority: 'Stable Core',
                acceptance: 'MPI.R004, SPI.R007, OIP.R008, BUI.R013',
                allowedValues: [$value],
            ));
        }

        foreach ([
            'platform.date_display_format' => 'DD/MM/YYYY',
            'platform.time_display_format' => '12-hour AM/PM',
            'platform.week_start_day' => 'Monday',
            'platform.general_working_week' => 'Monday-Saturday',
            'platform.general_weekly_holiday' => 'Sunday',
            'platform.financial_year' => 'April-March',
        ] as $key => $value) {
            $configuration->register(new SettingDefinition(
                key: $key,
                owner: 'platform',
                source: 'Master §6B.3(B), §6B.3(F)',
                type: 'string',
                default: $value,
                contexts: ['main', 'provider', 'organization', 'unit'],
                inheritable: false,
                overridable: false,
                version: 1,
                initialCategory: 'approved-default',
                authority: 'Stable Core',
                acceptance: 'MPI.R004, MPI.R006–R007',
            ));
        }

        $configuration->register(new SettingDefinition(
            key: 'platform.amount_decimal_places',
            owner: 'platform',
            source: 'Master §6B.3(C)',
            type: 'int',
            default: 2,
            contexts: ['main', 'provider', 'organization', 'unit'],
            inheritable: false,
            overridable: false,
            version: 1,
            initialCategory: 'approved-default',
            authority: 'Stable Core',
            acceptance: 'MPI.R004, MPI.R006–R007',
        ));

        $configuration->register(new SettingDefinition(
            key: 'platform.negative_amount_format',
            owner: 'platform',
            source: 'Master §6B.3(C)',
            type: 'string',
            default: 'minus-sign',
            contexts: ['main', 'provider', 'organization', 'unit'],
            inheritable: false,
            overridable: false,
            version: 1,
            initialCategory: 'approved-default',
            authority: 'Stable Core',
            acceptance: 'MPI.R004, MPI.R006–R007',
            allowedValues: ['minus-sign'],
        ));
    }
}
