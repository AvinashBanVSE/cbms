<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_api_health_endpoint_responds(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJson(['status' => 'ok']);
    }

    public function test_unknown_api_version_is_not_exposed(): void
    {
        $this->getJson('/api/v2/health')
            ->assertNotFound();
    }

    public function test_unknown_api_route_returns_json_not_html(): void
    {
        $this->getJson('/api/v1/not-a-route')
            ->assertNotFound()
            ->assertHeader('content-type', 'application/json');
    }
}
