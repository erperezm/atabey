<?php

namespace App\Backup;

use App\Models\Project;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use stdClass;

/**
 * Writes the data of one project as a SQL script (ATB-0.16), on top of the hosting's own backups.
 *
 * It does not use `mysqldump`, which shared hosting often forbids. The script holds the `projects`
 * row, its memberships and every row of every table that has a `project_id` column (the isolation
 * convention of ADR 0007), so new business tables are included without touching this class.
 * Rows of other projects are never read.
 *
 * Users are not part of it: their accounts belong to the platform, not to a project. The
 * memberships keep the user ids, so a restore needs the same users to exist.
 */
class ProjectDump
{
    /**
     * Tables that have a `project_id` but are not data to restore: the membership table is written
     * explicitly, and the permission tables are rebuilt from the memberships by
     * `atabey:sync-permissions` (ATB-2.4).
     */
    /**
     * Tables that are never deleted, so their rows may still be there when a backup is restored
     * into the same database. They are inserted with IGNORE to skip what already exists (the
     * audit log, ATB-9.3).
     */
    private const APPEND_ONLY = ['activity_log'];

    private const SKIPPED = ['project_user', 'roles', 'model_has_roles', 'model_has_permissions'];

    /** Rows read and written at a time, to keep memory flat on large tables. */
    private const CHUNK = 500;

    public function __construct(private readonly ?string $connection = null) {}

    /**
     * Streams the script in pieces to the callback.
     *
     * @param  Closure(string): void  $emit
     */
    public function write(Project $project, Closure $emit): void
    {
        $db = $this->db();

        $emit("-- Atabey project backup\n");
        $emit('-- Project: '.str_replace(["\r", "\n"], ' ', $project->name)." (id {$project->getKey()})\n");
        $emit('-- Version: '.config('atabey.version')."\n");
        $emit('-- Created: '.now()->toIso8601String()."\n\n");
        $emit("SET FOREIGN_KEY_CHECKS = 0;\n\n");

        $this->table($db, 'projects', 'id', $project->getKey(), $emit);
        $this->table($db, 'project_user', 'project_id', $project->getKey(), $emit);

        foreach ($this->projectTables($db) as $table) {
            $this->table($db, $table, 'project_id', $project->getKey(), $emit);
        }

        $emit("SET FOREIGN_KEY_CHECKS = 1;\n");
    }

    /**
     * Tables owned by a project: the ones with a `project_id` column, except the membership table
     * that is written explicitly.
     *
     * @return list<string>
     */
    private function projectTables(Connection $db): array
    {
        $tables = [];

        foreach ($db->getSchemaBuilder()->getTables() as $table) {
            $name = $table['name'];

            if (! in_array($name, self::SKIPPED, true) && Schema::connection($this->connection)->hasColumn($name, 'project_id')) {
                $tables[] = $name;
            }
        }

        sort($tables);

        return $tables;
    }

    /**
     * @param  Closure(string): void  $emit
     */
    private function table(Connection $db, string $table, string $column, int|string $value, Closure $emit): void
    {
        $query = $db->table($table)->where($column, $value);
        $hasId = Schema::connection($this->connection)->hasColumn($table, 'id');

        if (! $hasId) {
            $this->rows($db, $table, $query->get(), $emit);

            return;
        }

        $query->orderBy('id')->chunkById(self::CHUNK, fn ($rows) => $this->rows($db, $table, $rows, $emit));
    }

    /**
     * One INSERT with a row per record.
     *
     * @param  iterable<int, stdClass>  $rows
     * @param  Closure(string): void  $emit
     */
    private function rows(Connection $db, string $table, iterable $rows, Closure $emit): void
    {
        $columns = null;
        $values = [];

        foreach ($rows as $row) {
            $record = (array) $row;
            $columns ??= implode(', ', array_map(fn (string $c) => $this->identifier($c), array_keys($record)));
            $values[] = '('.implode(', ', array_map(fn (mixed $v) => $this->literal($db, $v), $record)).')';
        }

        if ($columns !== null) {
            $emit(($this->appendOnly($table) ? 'INSERT IGNORE INTO ' : 'INSERT INTO ')."{$this->identifier($table)} ({$columns}) VALUES\n".implode(",\n", $values).";\n\n");
        }
    }

    private function appendOnly(string $table): bool
    {
        return in_array($table, self::APPEND_ONLY, true);
    }

    private function identifier(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }

    /** A value as a SQL literal. Text that is not valid UTF-8 (binary data) is written as hex. */
    private function literal(Connection $db, mixed $value): string
    {
        return match (true) {
            $value === null => 'NULL',
            is_bool($value) => $value ? '1' : '0',
            is_int($value), is_float($value) => (string) $value,
            ! mb_check_encoding((string) $value, 'UTF-8') => '0x'.bin2hex((string) $value),
            default => (string) $db->getPdo()->quote((string) $value),
        };
    }

    private function db(): Connection
    {
        return DB::connection($this->connection);
    }
}
