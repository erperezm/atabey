<?php

namespace App\Install;

use Carbon\CarbonImmutable;

/**
 * Small JSON file written when an installation or an update finishes.
 *
 * It is a file, not a database row, because the installer must be able to tell "installed
 * or not" before any database is configured.
 */
class InstallRecord
{
    public function __construct(private readonly string $path) {}

    public static function fromConfig(): self
    {
        return new self(config('atabey.install.record_path'));
    }

    public function exists(): bool
    {
        return $this->read() !== null;
    }

    public function version(): ?string
    {
        return $this->read()['version'] ?? null;
    }

    public function tokenFingerprint(): ?string
    {
        return $this->read()['token_fingerprint'] ?? null;
    }

    public function write(string $version, string $tokenFingerprint): void
    {
        $existing = $this->read() ?? [];
        $now = CarbonImmutable::now()->toIso8601String();

        $data = [
            'version' => $version,
            'token_fingerprint' => $tokenFingerprint,
            'installed_at' => $existing['installed_at'] ?? $now,
            'updated_at' => $now,
        ];

        if (! is_dir(dirname($this->path))) {
            mkdir(dirname($this->path), 0775, true);
        }

        if (file_put_contents($this->path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) {
            throw new InstallerException('cannot_write_record', 500);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function read(): ?array
    {
        if (! is_file($this->path)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($this->path), true);

        return is_array($data) ? $data : null;
    }
}
