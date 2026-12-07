<?php

namespace App\Scheduling;

use Carbon\CarbonImmutable;

/**
 * Proves that the hosting's cron job really runs `schedule:run` every minute (ATB-0.17).
 *
 * The scheduler calls {@see self::beat()} once a minute. The file keeps the last two beats, so the
 * installer and the admin can tell "never ran", "stopped" and "runs only every 15 minutes", which
 * some shared hosting plans impose as the shortest cron interval.
 *
 * A file is used on purpose: it works before the installation has created any table.
 */
class SchedulerHeartbeat
{
    /** A beat older than this means the cron job stopped (it should come every 60 seconds). */
    private const STALE_AFTER = 180;

    /** Beats further apart than this mean the hosting runs the job less often than every minute. */
    private const MAX_INTERVAL = 90;

    public function __construct(private readonly string $path) {}

    public static function fromConfig(): self
    {
        return new self((string) config('atabey.scheduler.heartbeat_path'));
    }

    /** Records that the scheduler is running right now. */
    public function beat(?CarbonImmutable $now = null): void
    {
        $now ??= CarbonImmutable::now();
        $last = $this->read()['last'] ?? null;

        file_put_contents(
            $this->path,
            json_encode(['last' => $now->getTimestamp(), 'previous' => $last], JSON_THROW_ON_ERROR),
            LOCK_EX,
        );
    }

    /**
     * What the screens show.
     *
     * - `last_run_at`: ISO 8601 time of the last beat, null if it never ran.
     * - `healthy`: it ran in the last three minutes.
     * - `every_minute`: the last two beats were about a minute apart; null while there is only one.
     * - `cron_command`: the line to paste in cPanel (Cron Jobs, once per minute).
     *
     * @return array{last_run_at: string|null, healthy: bool, every_minute: bool|null, cron_command: string}
     */
    public function status(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $beats = $this->read();
        $last = $beats['last'] ?? null;
        $previous = $beats['previous'] ?? null;

        return [
            'last_run_at' => $last === null ? null : CarbonImmutable::createFromTimestamp($last, config('app.timezone'))->toIso8601String(),
            'healthy' => $last !== null && $now->getTimestamp() - $last <= self::STALE_AFTER,
            'every_minute' => $last !== null && $previous !== null ? $last - $previous <= self::MAX_INTERVAL : null,
            'cron_command' => CronCommand::forThisServer(),
        ];
    }

    /** @return array{last?: int, previous?: int|null} */
    private function read(): array
    {
        $contents = is_file($this->path) ? file_get_contents($this->path) : false;
        $data = $contents === false ? null : json_decode($contents, true);

        return is_array($data) && is_int($data['last'] ?? null) ? $data : [];
    }
}
