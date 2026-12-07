<?php

namespace App\Install;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Installs and updates Atabey from the browser (ATB-0.8).
 *
 * This is the only code that writes the .env file, runs migrations on request and creates
 * the first platform administrator. It never returns driver or file details: failures are
 * logged and shown as a translation key.
 */
class Installer
{
    public function __construct(
        private readonly RequirementsChecker $requirements,
        private readonly InstallerToken $token,
        private readonly InstallRecord $record,
    ) {}

    public function state(): InstallState
    {
        if (! $this->token->isConfigured()) {
            return InstallState::TokenMissing;
        }

        if (! $this->record->exists()) {
            return InstallState::ReadyToInstall;
        }

        return $this->record->tokenFingerprint() === $this->token->fingerprint()
            ? InstallState::Locked
            : InstallState::ReadyToUpdate;
    }

    /**
     * What the browser may know without the token.
     *
     * @return array{state: string, version: string, installed_version: string|null, token_min_length: int}
     */
    public function status(): array
    {
        return [
            'state' => $this->state()->value,
            'version' => $this->version(),
            'installed_version' => $this->record->version(),
            'token_min_length' => $this->token->minLength(),
        ];
    }

    /**
     * @return array{passes: bool, checks: list<array{key: string, label: string, ok: bool, detail: string}>}
     */
    public function requirements(): array
    {
        $this->requireState(InstallState::ReadyToInstall);

        return ['passes' => $this->requirements->passes(), 'checks' => $this->requirements->check()];
    }

    /**
     * Checks that the connection works and that the database is empty.
     *
     * @return array{server_version: string}
     */
    public function testDatabase(DatabaseSettings $database): array
    {
        $this->requireState(InstallState::ReadyToInstall);

        $pdo = $database->connect();

        if ($pdo->query('SHOW TABLES')->fetch() !== false) {
            throw new InstallerException('database_not_empty', 409);
        }

        return ['server_version' => (string) $pdo->getAttribute(\PDO::ATTR_SERVER_VERSION)];
    }

    /**
     * Runs the whole installation. When something fails after the database was touched,
     * the tables and the .env file created here are removed, so it can be tried again.
     *
     * @param  array{name: string, email: string, password: string}  $admin
     * @return array{version: string}
     */
    public function install(DatabaseSettings $database, array $admin, string $appUrl, string $locale): array
    {
        $this->requireState(InstallState::ReadyToInstall);

        if (! $this->requirements->passes()) {
            throw new InstallerException('requirements_failed', 422);
        }

        $this->testDatabase($database);

        $envPath = (string) config('atabey.install.env_path');
        $createdEnv = false;
        $migrated = false;

        try {
            $key = 'base64:'.base64_encode(random_bytes(32));
            $this->useDatabase($database, $key);

            Artisan::call('migrate', ['--force' => true]);
            $migrated = true;

            // is_platform_admin is not mass assignable on purpose; only the installer sets it.
            (new User($admin))->forceFill(['is_platform_admin' => true])->save();

            $this->writeEnv($envPath, $database, $key, $appUrl, $locale);
            $createdEnv = true;

            $this->cacheConfig();
            $this->record->write($this->version(), $this->token->fingerprint());
        } catch (Throwable $e) {
            Log::error('Web installer failed', ['exception' => $e]);
            $this->rollback($migrated, $createdEnv, $envPath);

            throw $e instanceof InstallerException ? $e : new InstallerException('install_failed', 500);
        }

        return ['version' => $this->version()];
    }

    /**
     * Runs only the migrations that were not run yet, with the database already configured.
     *
     * @return array{from: string|null, to: string}
     */
    public function update(): array
    {
        $this->requireState(InstallState::ReadyToUpdate);

        $from = $this->record->version();

        try {
            Artisan::call('migrate', ['--force' => true]);
            // A release may add permissions: bring every project's roles up to date (ATB-2.4).
            Artisan::call('atabey:sync-permissions');
            $this->cacheConfig();
            $this->record->write($this->version(), $this->token->fingerprint());
        } catch (Throwable $e) {
            Log::error('Web updater failed', ['exception' => $e]);

            throw new InstallerException('update_failed', 500);
        }

        return ['from' => $from, 'to' => $this->version()];
    }

    /**
     * Version of the code on disk. It reads the VERSION file directly because, after uploading a
     * new core over an old one, a cached config can still hold the previous number.
     */
    private function version(): string
    {
        $file = base_path('VERSION');

        return is_file($file) ? trim((string) file_get_contents($file)) : (string) config('atabey.version');
    }

    private function requireState(InstallState $expected): void
    {
        $state = $this->state();

        if ($state === $expected) {
            return;
        }

        throw match ($state) {
            InstallState::TokenMissing => new InstallerException('token_missing', 503),
            InstallState::Locked => new InstallerException('installer_locked', 409),
            InstallState::ReadyToInstall => new InstallerException('not_installed', 409),
            InstallState::ReadyToUpdate => new InstallerException('already_installed', 409),
        };
    }

    /** Points this request at the database typed in the wizard, since .env does not exist yet. */
    private function useDatabase(DatabaseSettings $database, string $key): void
    {
        Config::set('database.connections.mariadb', $database->toConnectionConfig());
        Config::set('database.default', 'mariadb');
        Config::set('app.key', $key);
        DB::purge('mariadb');
    }

    private function writeEnv(string $path, DatabaseSettings $database, string $key, string $appUrl, string $locale): void
    {
        $template = (string) @file_get_contents((string) config('atabey.install.env_example_path'));
        $host = (string) parse_url($appUrl, PHP_URL_HOST);
        $port = parse_url($appUrl, PHP_URL_PORT);

        $contents = EnvFile::render($template, [
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'APP_KEY' => $key,
            'APP_URL' => $appUrl,
            'APP_LOCALE' => $locale,
            'APP_TIMEZONE' => (string) config('atabey.install.timezone'),
            // One file per day, so the admin screen can show the latest errors without SSH.
            'LOG_STACK' => 'daily',
            'LOG_LEVEL' => 'warning',
            'DB_CONNECTION' => 'mariadb',
            'DB_HOST' => $database->host,
            'DB_PORT' => (string) $database->port,
            'DB_DATABASE' => $database->database,
            'DB_USERNAME' => $database->username,
            'DB_PASSWORD' => $database->password,
            'SESSION_DRIVER' => 'database',
            'SESSION_SECURE_COOKIE' => str_starts_with($appUrl, 'https://') ? 'true' : 'false',
            'CACHE_STORE' => 'database',
            'QUEUE_CONNECTION' => 'sync',
            'SANCTUM_STATEFUL_DOMAINS' => $port ? "{$host}:{$port}" : $host,
        ]);

        if (@file_put_contents($path, $contents, LOCK_EX) === false) {
            throw new InstallerException('cannot_write_env', 500);
        }

        @chmod($path, 0600);
    }

    /** Freezes the config so the next requests read the new .env (skipped in tests). */
    private function cacheConfig(): void
    {
        if (config('atabey.install.cache_config')) {
            Artisan::call('config:cache');
        }
    }

    private function rollback(bool $migrated, bool $createdEnv, string $envPath): void
    {
        try {
            if ($migrated) {
                Artisan::call('migrate:reset', ['--force' => true]);
            }
            if ($createdEnv && is_file($envPath)) {
                unlink($envPath);
            }
        } catch (Throwable $e) {
            Log::error('Web installer rollback failed', ['exception' => $e]);
        }
    }
}
