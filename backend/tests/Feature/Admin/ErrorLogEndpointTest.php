<?php

namespace Tests\Feature\Admin;

use App\Logs\ErrorLogReader;
use App\Models\User;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

class ErrorLogEndpointTest extends TestCase
{
    use RefreshesDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/atabey-logs-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        file_put_contents($this->dir.'/laravel.log', "[2026-12-07 09:00:00] production.ERROR: Broken\n#0 {main}\n");
        $this->app->bind(ErrorLogReader::class, fn () => new ErrorLogReader($this->dir));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        rmdir($this->dir);
        parent::tearDown();
    }

    public function test_the_platform_admin_sees_the_latest_errors(): void
    {
        $this->actingAs(User::factory()->platformAdmin()->create())
            ->getJson('/api/admin/error-log')
            ->assertOk()
            ->assertJsonPath('data.0.level', 'ERROR')
            ->assertJsonPath('data.0.message', 'Broken')
            ->assertJsonPath('data.0.details', '#0 {main}');
    }

    public function test_other_users_are_refused(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/api/admin/error-log')
            ->assertForbidden();
    }

    public function test_guests_are_refused(): void
    {
        $this->getJson('/api/admin/error-log')->assertUnauthorized();
    }

    public function test_the_limit_is_kept_within_bounds(): void
    {
        $this->actingAs(User::factory()->platformAdmin()->create())
            ->getJson('/api/admin/error-log?limit=0')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }
}
