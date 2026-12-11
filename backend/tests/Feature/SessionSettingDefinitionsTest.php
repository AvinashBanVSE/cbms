<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Execution\InitializationInventory;
use App\Application\Execution\OperationRegistry;
use App\Application\Security\SessionSettingDefinitions;
use App\Shared\Configuration\TypedConfiguration;
use Tests\TestCase;

final class SessionSettingDefinitionsTest extends TestCase
{
    public function test_inventory_uses_source_approved_session_defaults(): void
    {
        $configuration = new TypedConfiguration;
        SessionSettingDefinitions::register($configuration);
        $inventory = new InitializationInventory($configuration, new OperationRegistry($configuration));

        $entries = array_column($inventory->settings('main'), null, 'key');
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
}
