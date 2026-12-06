<?php

namespace App\Install;

use PDO;
use PDOException;

/**
 * Connection data typed in the installer.
 */
final class DatabaseSettings
{
    public function __construct(
        public readonly string $host,
        public readonly int $port,
        public readonly string $database,
        public readonly string $username,
        #[\SensitiveParameter] public readonly string $password,
    ) {}

    /**
     * Connects and returns the PDO, so callers can ask the server about itself.
     *
     * @throws InstallerException when the connection fails
     */
    public function connect(): PDO
    {
        $dsn = "mysql:host={$this->host};port={$this->port};dbname={$this->database};charset=utf8mb4";

        try {
            return new PDO($dsn, $this->username, $this->password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 5,
            ]);
        } catch (PDOException) {
            // The driver message can echo the user name or host: show a generic one.
            throw new InstallerException('database_connection_failed');
        }
    }

    /**
     * Laravel connection definition for this database (MariaDB driver).
     *
     * @return array<string, mixed>
     */
    public function toConnectionConfig(): array
    {
        return array_merge(config('database.connections.mariadb'), [
            'host' => $this->host,
            'port' => (string) $this->port,
            'database' => $this->database,
            'username' => $this->username,
            'password' => $this->password,
            'url' => null,
        ]);
    }
}
