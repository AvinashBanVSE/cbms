<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\InitializationInventory;
use App\Shared\Configuration\TypedConfiguration;
use InvalidArgumentException;
use Tests\TestCase;

final class SessionSettingDefinitionsTest extends TestCase
{
    public function test_inventory_uses_source_approved_session_defaults(): void
    {
        $entries = array_column(array_filter(
            app(InitializationInventory::class)->settings('main'),
            static fn (array $entry): bool => str_starts_with($entry['key'], 'session.'),
        ), null, 'key');
        $this->assertSame([
            'session.web_limit' => 3,
            'session.desktop_limit' => 2,
            'session.mobile_limit' => 1,
            'session.overall_limit' => 6,
            'session.idle_minutes' => 30,
            'session.absolute_minutes' => 720,
            'session.access_token_minutes' => 15,
        ], array_column($entries, 'default', 'key'));
        $this->assertSame('Group 04 / SES.R013', $entries['session.web_limit']['source']);
        $this->assertSame('Group 04 / SES.R016', $entries['session.access_token_minutes']['source']);
        $this->assertSame('default', $entries['session.idle_minutes']['effectiveSource']);
    }

    public function test_fixed_platform_boundaries_are_available_in_each_inventory_and_cannot_be_overridden(): void
    {
        $inventory = app(InitializationInventory::class);
        foreach (['main', 'provider', 'organization', 'unit'] as $context) {
            $entries = array_filter($inventory->settings($context), static fn (array $entry): bool => $entry['initialCategory'] === 'fixed');
            $this->assertSame([
                'platform.country' => 'India',
                'platform.currency' => 'INR',
                'platform.currency_symbol' => '₹',
                'platform.time_zone' => 'Asia/Kolkata',
                'platform.ui_language' => 'English',
                'platform.communication_language' => 'English',
                'platform.system_calendar' => 'Gregorian',
                'platform.number_grouping' => 'Indian',
                'platform.measurement_system' => 'Metric',
            ], array_column($entries, 'effective', 'key'));
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid setting override.');
        app(TypedConfiguration::class)->resolve('platform.currency', 'main', local: ['value' => 'USD', 'version' => 1]);
    }
}
