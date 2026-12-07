<?php

namespace Tests\Unit\Scheduling;

use App\Scheduling\CronCommand;
use App\Scheduling\SchedulerHeartbeat;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class SchedulerHeartbeatTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = sys_get_temp_dir().'/atabey-heartbeat-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
        parent::tearDown();
    }

    public function test_before_the_first_run_it_is_not_healthy(): void
    {
        $status = (new SchedulerHeartbeat($this->path))->status();

        $this->assertNull($status['last_run_at']);
        $this->assertFalse($status['healthy']);
        $this->assertNull($status['every_minute']);
    }

    public function test_a_recent_beat_is_healthy(): void
    {
        $now = CarbonImmutable::parse('2026-12-07 10:00:00');
        $heartbeat = new SchedulerHeartbeat($this->path);
        $heartbeat->beat($now);

        $status = $heartbeat->status($now->addSeconds(100));

        $this->assertTrue($status['healthy']);
        $this->assertStringStartsWith('2026-12-07T10:00:00', (string) $status['last_run_at']);
        $this->assertNull($status['every_minute'], 'one beat cannot tell the interval');
    }

    public function test_it_is_unhealthy_when_the_cron_job_stopped(): void
    {
        $now = CarbonImmutable::parse('2026-12-07 10:00:00');
        $heartbeat = new SchedulerHeartbeat($this->path);
        $heartbeat->beat($now);

        $this->assertFalse($heartbeat->status($now->addMinutes(4))['healthy']);
    }

    public function test_it_tells_apart_every_minute_from_every_fifteen(): void
    {
        $start = CarbonImmutable::parse('2026-12-07 10:00:00');

        $perMinute = new SchedulerHeartbeat($this->path);
        $perMinute->beat($start);
        $perMinute->beat($start->addMinute());
        $this->assertTrue($perMinute->status($start->addMinute())['every_minute']);

        $slow = new SchedulerHeartbeat($this->path);
        $slow->beat($start->addMinutes(16));
        $this->assertFalse($slow->status($start->addMinutes(16))['every_minute']);
    }

    public function test_a_corrupt_file_counts_as_never_ran(): void
    {
        file_put_contents($this->path, 'not json');

        $this->assertNull((new SchedulerHeartbeat($this->path))->status()['last_run_at']);
    }

    public function test_the_cron_line_runs_the_scheduler_every_minute_from_the_core(): void
    {
        $line = (new SchedulerHeartbeat($this->path))->status()['cron_command'];

        $this->assertStringStartsWith('* * * * * cd ', $line);
        $this->assertStringContainsString(escapeshellarg(base_path()), $line);
        $this->assertStringContainsString('artisan schedule:run >> /dev/null 2>&1', $line);
    }

    public function test_the_php_binary_follows_the_cpanel_version(): void
    {
        $this->assertSame('/opt/cpanel/ea-php84/root/usr/bin/php', CronCommand::phpBinary('/opt/cpanel/ea-php84/root/usr/bin/lsphp'));
        $this->assertSame('/usr/local/bin/php', CronCommand::phpBinary('/usr/bin/php-cgi'));
    }
}
