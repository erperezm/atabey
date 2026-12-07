<?php

namespace App\Logs;

use Carbon\CarbonImmutable;

/**
 * Reads the latest errors from the application's log files (ATB-0.14).
 *
 * Hosting without SSH gives no way to open `storage/logs`, so the admin screen shows the newest
 * error entries instead. Only the end of each file is read, newest file first, so a large log
 * never loads into memory.
 */
class ErrorLogReader
{
    /** Levels shown, from the least to the most serious (Monolog names). */
    public const LEVELS = ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'];

    /** Bytes read from the end of every file. */
    private const TAIL_BYTES = 1_048_576;

    private const MAX_MESSAGE = 500;

    private const MAX_DETAILS = 4000;

    public function __construct(private readonly string $directory) {}

    public static function fromConfig(): self
    {
        return new self((string) config('atabey.logs.path'));
    }

    /**
     * The newest error entries first.
     *
     * @return list<array{timestamp: string, level: string, message: string, details: string}>
     */
    public function latest(int $limit = 50): array
    {
        $entries = [];

        foreach ($this->files() as $file) {
            foreach (array_reverse($this->parse($this->tail($file))) as $entry) {
                if (in_array($entry['level'], self::LEVELS, true)) {
                    $entries[] = $entry;
                }
            }

            if (count($entries) >= $limit) {
                break;
            }
        }

        return array_slice($entries, 0, $limit);
    }

    /**
     * Log files, newest first (daily files carry the date in their name, so the name sorts).
     *
     * @return list<string>
     */
    private function files(): array
    {
        $files = glob(rtrim($this->directory, '/\\').'/*.log') ?: [];
        rsort($files);

        return $files;
    }

    /** The last bytes of a file, cut at the first complete line when the file is longer. */
    private function tail(string $file): string
    {
        $size = (int) filesize($file);
        $handle = fopen($file, 'rb');

        if ($handle === false || $size === 0) {
            return '';
        }

        try {
            $offset = max(0, $size - self::TAIL_BYTES);
            fseek($handle, $offset);
            $text = (string) stream_get_contents($handle);
        } finally {
            fclose($handle);
        }

        // Drop the partial entry at the cut; the next header line starts a whole one.
        if ($offset > 0 && preg_match('/^\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\]/m', $text, $m, PREG_OFFSET_CAPTURE)) {
            $text = substr($text, $m[0][1]);
        }

        return $text;
    }

    /**
     * Splits log text into entries, oldest first.
     *
     * @return list<array{timestamp: string, level: string, message: string, details: string}>
     */
    private function parse(string $text): array
    {
        $parts = preg_split('/^(?=\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\] )/m', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $entries = [];

        foreach ($parts as $part) {
            if (! preg_match('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] [\w-]+\.(\w+): (.*)$/s', $part, $m)) {
                continue;
            }

            [$headline, $details] = array_pad(explode("\n", trim($m[3]), 2), 2, '');

            $entries[] = [
                'timestamp' => CarbonImmutable::parse($m[1], config('app.timezone'))->toIso8601String(),
                'level' => strtoupper($m[2]),
                'message' => mb_substr($headline, 0, self::MAX_MESSAGE),
                'details' => mb_substr(trim($details), 0, self::MAX_DETAILS),
            ];
        }

        return $entries;
    }
}
