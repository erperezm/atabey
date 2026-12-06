<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_endpoint_reports_ok_and_the_app_version(): void
    {
        config(['atabey.version' => '1.2.3']);

        $this->getJson('/api/health')
            ->assertOk()
            ->assertExactJson(['status' => 'ok', 'version' => '1.2.3']);
    }

    public function test_health_endpoint_needs_no_authentication(): void
    {
        $this->getJson('/api/health')->assertOk();
    }
}
