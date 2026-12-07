<?php

namespace App\Numbering;

use App\Models\Project;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Hands out the next sequential number for a document type inside a project (ATB-0.12).
 *
 * Numbers start at 1 and never repeat or skip, even when two people save at the same moment:
 * the counter row is read with `SELECT ... FOR UPDATE`, so a second request waits until the
 * first one finishes.
 *
 * Call {@see self::next()} inside the same database transaction that saves the document. If that
 * transaction rolls back, the counter rolls back with it and the number is handed out again, so
 * a failed save leaves no gap. Called on its own, it opens a transaction of its own.
 */
class DocumentNumbering
{
    private const TABLE = 'document_sequences';

    /**
     * @param  string|null  $connection  Database connection to use; the default one when null.
     */
    public function __construct(private readonly ?string $connection = null) {}

    /** Reserves and returns the next number for the project and document type. */
    public function next(Project|int $project, DocumentType $type): int
    {
        $projectId = $project instanceof Project ? $project->getKey() : $project;
        $db = $this->db();

        return $db->transaction(function () use ($db, $projectId, $type): int {
            $key = ['project_id' => $projectId, 'type' => $type->value];

            $last = $this->lockedCounter($db, $key);

            if ($last === null) {
                // First document of this type: create the counter, then lock it like any other.
                // Only done when the row is missing, so the steady state never takes this path.
                $db->table(self::TABLE)->insertOrIgnore($key + [
                    'last_number' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $last = $this->lockedCounter($db, $key) ?? 0;
            }

            $next = $last + 1;
            $db->table(self::TABLE)->where($key)->update(['last_number' => $next, 'updated_at' => now()]);

            return $next;
        });
    }

    /**
     * Reads the counter and keeps its row locked until the transaction ends.
     *
     * @param  array{project_id: int, type: string}  $key
     */
    private function lockedCounter(ConnectionInterface $db, array $key): ?int
    {
        $value = $db->table(self::TABLE)->where($key)->lockForUpdate()->value('last_number');

        return $value === null ? null : (int) $value;
    }

    private function db(): ConnectionInterface
    {
        return DB::connection($this->connection);
    }
}
