<?php

namespace Tests\Feature\Install;

class SchedulerCheckTest extends InstallerTestCase
{
    public function test_it_needs_the_installer_token(): void
    {
        $this->writeToken();

        $this->postJson('/api/install/scheduler')->assertForbidden()->assertJsonPath('code', 'invalid_token');
    }

    public function test_it_reports_the_cron_line_and_whether_the_job_runs(): void
    {
        $this->writeToken();
        config(['atabey.scheduler.heartbeat_path' => sys_get_temp_dir().'/atabey-missing-'.bin2hex(random_bytes(4))]);

        $this->postJson('/api/install/scheduler', [], $this->tokenHeader())
            ->assertOk()
            ->assertJsonPath('healthy', false)
            ->assertJsonPath('last_run_at', null)
            ->assertJsonPath('every_minute', null)
            ->assertJsonStructure(['cron_command']);
    }
}
