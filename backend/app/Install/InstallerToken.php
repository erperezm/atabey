<?php

namespace App\Install;

/**
 * The secret that opens the installer.
 *
 * It lives in a file inside the core (outside public_html), created by hand, so only whoever
 * can write files on the server can start an installation. Changing the content of the file
 * is also how a locked installer is opened again for an update.
 */
class InstallerToken
{
    public function __construct(private readonly string $path, private readonly int $minLength) {}

    public static function fromConfig(): self
    {
        return new self(config('atabey.install.token_path'), (int) config('atabey.install.token_min_length'));
    }

    /** True when the file exists and holds a long enough secret. */
    public function isConfigured(): bool
    {
        return strlen($this->value()) >= $this->minLength;
    }

    public function matches(string $given): bool
    {
        return $this->isConfigured() && hash_equals($this->value(), $given);
    }

    /** Fingerprint stored in the install record, so the secret itself is never copied. */
    public function fingerprint(): string
    {
        return hash('sha256', $this->value());
    }

    public function minLength(): int
    {
        return $this->minLength;
    }

    private function value(): string
    {
        if (! is_file($this->path) || ! is_readable($this->path)) {
            return '';
        }

        return trim((string) file_get_contents($this->path));
    }
}
