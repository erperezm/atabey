<?php

namespace App\Install;

/**
 * Checks that the hosting can run Atabey before anything is written.
 */
class RequirementsChecker
{
    /** PHP extensions Laravel and Atabey need. */
    private const EXTENSIONS = ['ctype', 'fileinfo', 'gd', 'json', 'mbstring', 'openssl', 'pdo', 'pdo_mysql', 'tokenizer', 'xml', 'dom', 'simplexml', 'xmlreader', 'xmlwriter', 'zip', 'zlib'];

    /** Folders the web server must be able to write to. */
    private const WRITABLE = ['storage', 'storage/app', 'storage/framework', 'storage/logs', 'bootstrap/cache'];

    /**
     * @return list<array{key: string, label: string, ok: bool, detail: string}>
     */
    public function check(): array
    {
        $checks = [];
        $minimum = (string) config('atabey.install.min_php_version');

        $checks[] = [
            'key' => 'php_version',
            'label' => "PHP >= {$minimum}",
            'ok' => version_compare(PHP_VERSION, $minimum, '>='),
            'detail' => PHP_VERSION,
        ];

        foreach (self::EXTENSIONS as $extension) {
            $loaded = extension_loaded($extension);
            $checks[] = [
                'key' => 'ext_'.$extension,
                'label' => "PHP extension {$extension}",
                'ok' => $loaded,
                'detail' => $loaded ? 'ok' : 'missing',
            ];
        }

        foreach (self::WRITABLE as $folder) {
            $writable = is_dir(base_path($folder)) && is_writable(base_path($folder));
            $checks[] = [
                'key' => 'writable_'.str_replace('/', '_', $folder),
                'label' => "Writable folder {$folder}",
                'ok' => $writable,
                'detail' => $writable ? 'ok' : 'not writable',
            ];
        }

        // The installer creates .env in the core folder.
        $envPath = (string) config('atabey.install.env_path');
        $canCreateEnv = is_file($envPath) ? is_writable($envPath) : is_writable(dirname($envPath));
        $checks[] = [
            'key' => 'writable_env',
            'label' => 'Can create the .env file',
            'ok' => $canCreateEnv,
            'detail' => $canCreateEnv ? 'ok' : 'not writable',
        ];

        return $checks;
    }

    public function passes(): bool
    {
        return collect($this->check())->every(fn (array $check): bool => $check['ok']);
    }
}
