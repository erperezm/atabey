<?php

namespace Tests\Unit\Logs;

use App\Logs\ErrorLogReader;
use Tests\TestCase;

class ErrorLogReaderTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/atabey-logs-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        rmdir($this->dir);
        parent::tearDown();
    }

    public function test_it_returns_errors_newest_first_across_daily_files(): void
    {
        $this->log('laravel-2026-12-06.log', "[2026-12-06 08:00:00] production.ERROR: Yesterday\n");
        $this->log('laravel-2026-12-07.log', "[2026-12-07 09:00:00] production.ERROR: Morning\n[2026-12-07 10:00:00] production.CRITICAL: Noon\n");

        $messages = array_column($this->reader()->latest(), 'message');

        $this->assertSame(['Noon', 'Morning', 'Yesterday'], $messages);
    }

    public function test_it_skips_levels_below_error(): void
    {
        $this->log('laravel.log', "[2026-12-07 09:00:00] production.INFO: Fine\n[2026-12-07 09:01:00] production.WARNING: Careful\n[2026-12-07 09:02:00] production.ERROR: Broken\n");

        $entries = $this->reader()->latest();

        $this->assertCount(1, $entries);
        $this->assertSame('ERROR', $entries[0]['level']);
    }

    public function test_a_multi_line_entry_keeps_its_stack_trace_in_the_details(): void
    {
        $this->log('laravel.log', "[2026-12-07 09:00:00] production.ERROR: Division by zero {\"exception\":\"[object]\"}\n[stacktrace]\n#0 /app/Foo.php(12): bar()\n#1 {main}\n[2026-12-07 09:05:00] production.ERROR: Next\n");

        $entries = $this->reader()->latest();

        $this->assertSame('Next', $entries[0]['message']);
        $this->assertStringStartsWith('Division by zero', $entries[1]['message']);
        $this->assertStringContainsString('#0 /app/Foo.php(12): bar()', $entries[1]['details']);
        $this->assertStringNotContainsString('Next', $entries[1]['details']);
    }

    public function test_it_honours_the_limit(): void
    {
        $this->log('laravel.log', implode('', array_map(
            fn (int $i) => sprintf("[2026-12-07 09:%02d:00] production.ERROR: Error %d\n", $i, $i),
            range(1, 10),
        )));

        $this->assertSame(['Error 10', 'Error 9', 'Error 8'], array_column($this->reader()->latest(3), 'message'));
    }

    public function test_timestamps_carry_the_application_time_zone(): void
    {
        config(['app.timezone' => 'America/Santo_Domingo']);
        $this->log('laravel.log', "[2026-12-07 09:00:00] production.ERROR: Broken\n");

        $this->assertSame('2026-12-07T09:00:00-04:00', $this->reader()->latest()[0]['timestamp']);
    }

    public function test_empty_and_missing_logs_give_an_empty_list(): void
    {
        $this->assertSame([], $this->reader()->latest());

        $this->log('laravel.log', '');
        $this->assertSame([], $this->reader()->latest());

        $this->assertSame([], (new ErrorLogReader($this->dir.'/missing'))->latest());
    }

    public function test_a_huge_log_is_read_from_its_end_only(): void
    {
        // About 2 MB of old errors, then one recent error: the cut falls inside the old part.
        $old = str_repeat("[2026-12-01 00:00:00] production.ERROR: Old error with some padding to make the line longer\n", 25_000);
        $this->log('laravel.log', $old."[2026-12-07 09:00:00] production.ERROR: Recent\n");

        $entries = $this->reader()->latest(2);

        $this->assertSame('Recent', $entries[0]['message']);
        $this->assertStringStartsWith('Old error', $entries[1]['message']);
    }

    private function reader(): ErrorLogReader
    {
        return new ErrorLogReader($this->dir);
    }

    private function log(string $name, string $contents): void
    {
        file_put_contents($this->dir.'/'.$name, $contents);
    }
}
