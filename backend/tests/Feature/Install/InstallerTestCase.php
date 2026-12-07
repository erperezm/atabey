<?php

namespace Tests\Feature\Install;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Base for the installer tests. They run against the real test database, which is emptied
 * before and after each test (the installer only works on an empty database), and write
 * the token, .env and record files to a temporary folder instead of the real core.
 */
abstract class InstallerTestCase extends TestCase
{
    protected const TOKEN = 'a-very-long-secret-token-for-tests';

    protected string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/atabey-install-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/storage/app', 0775, true);
        copy(base_path('.env.example'), $this->dir.'/.env.example');

        config([
            'atabey.install.token_path' => $this->dir.'/install.token',
            'atabey.install.record_path' => $this->dir.'/storage/app/installed.json',
            'atabey.install.env_path' => $this->dir.'/.env',
            'atabey.install.env_example_path' => $this->dir.'/.env.example',
            'atabey.install.cache_config' => false,
        ]);

        $this->dropAllTables();
        // The token limiter counts attempts in the file cache.
        Cache::store('file')->flush();
    }

    protected function tearDown(): void
    {
        $this->dropAllTables();
        $this->removeDirectory($this->dir);
        // The database was emptied: the next RefreshDatabase test must migrate it again.
        RefreshDatabaseState::$migrated = false;

        parent::tearDown();
    }

    protected function writeToken(string $token = self::TOKEN): void
    {
        file_put_contents($this->dir.'/install.token', $token."\n");
    }

    /** @return array<string, string> */
    protected function tokenHeader(string $token = self::TOKEN): array
    {
        return ['X-Install-Token' => $token];
    }

    /** @return array<string, mixed> */
    protected function installPayload(): array
    {
        return [
            'database' => [
                'host' => config('database.connections.mariadb.host'),
                'port' => (int) config('database.connections.mariadb.port'),
                'database' => config('database.connections.mariadb.database'),
                'username' => config('database.connections.mariadb.username'),
                'password' => config('database.connections.mariadb.password'),
            ],
            'app_url' => 'https://atabey.example.com/app/',
            'locale' => 'es',
            'admin' => [
                'name' => 'Ernie',
                'email' => 'admin@example.com',
                'password' => 'a-strong-pass-1',
            ],
        ];
    }

    private function dropAllTables(): void
    {
        DB::purge();
        Schema::dropAllTables();
    }

    private function removeDirectory(string $path): void
    {
        foreach (glob($path.'/{,.}*', GLOB_BRACE) ?: [] as $item) {
            if (in_array(basename($item), ['.', '..'], true)) {
                continue;
            }
            is_dir($item) ? $this->removeDirectory($item) : unlink($item);
        }
        rmdir($path);
    }
}
