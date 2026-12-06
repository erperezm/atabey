<?php

namespace Tests\Feature\Install;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class InstallFlowTest extends InstallerTestCase
{
    public function test_status_says_the_token_is_missing_when_there_is_no_token_file(): void
    {
        $this->getJson('/api/install/status')
            ->assertOk()
            ->assertJsonPath('state', 'token_missing')
            ->assertJsonPath('token_min_length', 20);
    }

    public function test_a_short_token_does_not_enable_the_installer(): void
    {
        $this->writeToken('too-short');

        $this->getJson('/api/install/status')->assertJsonPath('state', 'token_missing');
    }

    public function test_status_is_ready_to_install_with_a_valid_token_file(): void
    {
        $this->writeToken();

        $this->getJson('/api/install/status')
            ->assertOk()
            ->assertJsonPath('state', 'ready_to_install')
            ->assertJsonPath('installed_version', null);
    }

    public function test_requirements_need_the_token(): void
    {
        $this->writeToken();

        $this->postJson('/api/install/requirements')->assertForbidden()->assertJsonPath('code', 'invalid_token');
        $this->postJson('/api/install/requirements', [], $this->tokenHeader('wrong-token-wrong-token'))->assertForbidden();
    }

    public function test_requirements_answer_is_translated_when_the_token_file_is_missing(): void
    {
        $this->postJson('/api/install/requirements', [], ['X-Install-Token' => 'x', 'Accept-Language' => 'es'])
            ->assertStatus(503)
            ->assertJsonPath('code', 'token_missing')
            ->assertJsonPath('message', __('installer.token_missing', [], 'es'));
    }

    public function test_requirements_list_the_checks(): void
    {
        $this->writeToken();

        $this->postJson('/api/install/requirements', [], $this->tokenHeader())
            ->assertOk()
            ->assertJsonStructure(['passes', 'checks' => [['key', 'label', 'ok', 'detail']]])
            ->assertJsonFragment(['key' => 'php_version']);
    }

    public function test_the_token_is_limited_after_too_many_wrong_guesses(): void
    {
        $this->writeToken();

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/install/requirements', [], $this->tokenHeader('wrong-token-wrong-token'))->assertForbidden();
        }

        $this->postJson('/api/install/requirements', [], $this->tokenHeader())
            ->assertStatus(429)
            ->assertJsonPath('code', 'too_many_attempts');
    }

    public function test_database_test_accepts_an_empty_database(): void
    {
        $this->writeToken();

        $this->postJson('/api/install/database', $this->installPayload()['database'], $this->tokenHeader())
            ->assertOk()
            ->assertJsonStructure(['server_version']);
    }

    public function test_database_test_fails_with_a_generic_message_for_wrong_credentials(): void
    {
        $this->writeToken();
        $database = ['password' => 'definitely-wrong-password'] + $this->installPayload()['database'];

        $response = $this->postJson('/api/install/database', $database, $this->tokenHeader())
            ->assertUnprocessable()
            ->assertJsonPath('code', 'database_connection_failed');

        $this->assertStringNotContainsString('definitely-wrong-password', $response->getContent());
    }

    public function test_database_test_rejects_a_database_with_tables(): void
    {
        $this->writeToken();
        Schema::create('leftover', fn ($table) => $table->id());

        $this->postJson('/api/install/database', $this->installPayload()['database'], $this->tokenHeader())
            ->assertStatus(409)
            ->assertJsonPath('code', 'database_not_empty');
    }

    public function test_install_validates_the_form(): void
    {
        $this->writeToken();

        $this->postJson('/api/install', ['admin' => ['password' => 'short']], $this->tokenHeader())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['database', 'app_url', 'locale', 'admin.name', 'admin.email', 'admin.password']);
    }

    public function test_install_runs_migrations_creates_the_admin_and_writes_the_env_file(): void
    {
        $this->writeToken();

        $this->postJson('/api/install', $this->installPayload(), $this->tokenHeader())
            ->assertCreated()
            ->assertJsonPath('version', config('atabey.version'));

        $this->assertTrue(Schema::hasTable('users'));

        $admin = User::query()->where('email', 'admin@example.com')->firstOrFail();
        $this->assertTrue($admin->is_platform_admin);
        $this->assertTrue(Hash::check('a-strong-pass-1', $admin->password));

        $env = (string) file_get_contents($this->dir.'/.env');
        $this->assertStringContainsString('APP_ENV=production', $env);
        $this->assertStringContainsString('APP_DEBUG=false', $env);
        $this->assertStringContainsString('APP_URL=https://atabey.example.com/app', $env);
        $this->assertStringContainsString('SANCTUM_STATEFUL_DOMAINS=atabey.example.com', $env);
        $this->assertStringContainsString('SESSION_SECURE_COOKIE=true', $env);
        $this->assertStringContainsString('QUEUE_CONNECTION=sync', $env);
        $this->assertMatchesRegularExpression('/^APP_KEY=base64:.{44}$/m', $env);
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->dir.'/.env')), -4));

        $record = json_decode((string) file_get_contents($this->dir.'/storage/app/installed.json'), true);
        $this->assertSame(config('atabey.version'), $record['version']);
        $this->assertStringNotContainsString(self::TOKEN, (string) file_get_contents($this->dir.'/storage/app/installed.json'));
    }

    public function test_the_installer_locks_itself_after_installing(): void
    {
        $this->writeToken();
        $this->postJson('/api/install', $this->installPayload(), $this->tokenHeader())->assertCreated();

        $this->getJson('/api/install/status')->assertJsonPath('state', 'locked');
        $this->postJson('/api/install', $this->installPayload(), $this->tokenHeader())
            ->assertStatus(409)
            ->assertJsonPath('code', 'installer_locked');
        $this->postJson('/api/install/update', [], $this->tokenHeader())
            ->assertStatus(409)
            ->assertJsonPath('code', 'installer_locked');
    }

    public function test_a_failed_install_is_undone_and_can_be_tried_again(): void
    {
        $this->writeToken();
        // The record cannot be written: its parent "folder" is a regular file.
        file_put_contents($this->dir.'/blocker', 'x');
        config(['atabey.install.record_path' => $this->dir.'/blocker/installed.json']);

        $this->postJson('/api/install', $this->installPayload(), $this->tokenHeader())->assertStatus(500);

        $this->assertFalse(Schema::hasTable('users'));
        $this->assertFileDoesNotExist($this->dir.'/.env');
        $this->getJson('/api/install/status')->assertJsonPath('state', 'ready_to_install');
    }

    public function test_install_stops_when_the_requirements_fail(): void
    {
        $this->writeToken();
        config(['atabey.install.min_php_version' => '99.0.0']);

        $this->postJson('/api/install', $this->installPayload(), $this->tokenHeader())
            ->assertUnprocessable()
            ->assertJsonPath('code', 'requirements_failed');

        $this->assertFileDoesNotExist($this->dir.'/.env');
    }
}
