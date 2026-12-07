<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\SchedulerHeartbeat;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class SchedulerTest extends TestCase
{
    public function test_the_heartbeat_task_is_scheduled_every_minute(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => $e->description === 'scheduler-heartbeat');

        $this->assertNotNull($event);
        $this->assertSame('* * * * *', $event->expression);
    }

    public function test_running_the_scheduler_records_a_beat(): void
    {
        $path = sys_get_temp_dir().'/atabey-heartbeat-'.bin2hex(random_bytes(4));
        config(['atabey.scheduler.heartbeat_path' => $path]);

        try {
            $this->artisan('schedule:run')->assertSuccessful();

            $this->assertTrue(app(SchedulerHeartbeat::class)->status()['healthy']);
        } finally {
            @unlink($path);
        }
    }
}
