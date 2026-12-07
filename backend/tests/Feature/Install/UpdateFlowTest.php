<?php

namespace Tests\Feature\Install;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class UpdateFlowTest extends InstallerTestCase
{
    private function install(): void
    {
        $this->writeToken();
        $this->postJson('/api/install', $this->installPayload(), $this->tokenHeader())->assertCreated();
    }

    public function test_changing_the_token_opens_the_installer_for_an_update(): void
    {
        $this->install();
        $this->writeToken('another-very-long-secret-token');

        $this->getJson('/api/install/status')
            ->assertJsonPath('state', 'ready_to_update')
            ->assertJsonPath('installed_version', config('atabey.version'));
    }

    public function test_update_runs_only_the_pending_migrations_and_locks_again(): void
    {
        $this->install();
        $newToken = 'another-very-long-secret-token';
        $this->writeToken($newToken);

        // Simulate an old install: one migration not run yet and an older version in the record.
        $pending = '2026_12_06_200000_add_is_platform_admin_to_users_table';
        DB::table('migrations')->where('migration', $pending)->delete();
        Schema::table('users', fn ($table) => $table->dropColumn('is_platform_admin'));
        $record = $this->dir.'/storage/app/installed.json';
        file_put_contents($record, json_encode(['version' => '0.0.1'] + json_decode((string) file_get_contents($record), true)));

        $this->postJson('/api/install/update', [], $this->tokenHeader($newToken))
            ->assertOk()
            ->assertExactJson(['from' => '0.0.1', 'to' => config('atabey.version')]);

        $this->assertTrue(Schema::hasColumn('users', 'is_platform_admin'));
        $this->assertDatabaseHas('migrations', ['migration' => $pending]);
        $this->getJson('/api/install/status')
            ->assertJsonPath('state', 'locked')
            ->assertJsonPath('installed_version', config('atabey.version'));
    }

    public function test_update_cannot_run_before_installing(): void
    {
        $this->writeToken();

        $this->postJson('/api/install/update', [], $this->tokenHeader())
            ->assertStatus(409)
            ->assertJsonPath('code', 'not_installed');
    }

    public function test_the_old_token_does_not_open_an_update(): void
    {
        $this->install();
        $this->writeToken('another-very-long-secret-token');

        $this->postJson('/api/install/update', [], $this->tokenHeader())->assertForbidden();
    }
}
