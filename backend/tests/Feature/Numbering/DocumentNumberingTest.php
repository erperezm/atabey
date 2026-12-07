<?php

namespace Tests\Feature\Numbering;

use App\Models\Project;
use App\Numbering\DocumentNumbering;
use App\Numbering\DocumentType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

class DocumentNumberingTest extends TestCase
{
    use RefreshesDatabase;

    public function test_numbers_start_at_one_and_grow_by_one(): void
    {
        $project = Project::factory()->create();
        $numbering = new DocumentNumbering;

        $this->assertSame(1, $numbering->next($project, DocumentType::Invoice));
        $this->assertSame(2, $numbering->next($project, DocumentType::Invoice));
        $this->assertSame(3, $numbering->next($project->id, DocumentType::Invoice));
    }

    public function test_every_project_and_type_has_its_own_sequence(): void
    {
        [$a, $b] = Project::factory()->count(2)->create();
        $numbering = new DocumentNumbering;

        $numbering->next($a, DocumentType::Invoice);
        $numbering->next($a, DocumentType::Invoice);

        $this->assertSame(1, $numbering->next($a, DocumentType::Purchase));
        $this->assertSame(1, $numbering->next($b, DocumentType::Invoice));
        $this->assertSame(3, $numbering->next($a, DocumentType::Invoice));
    }

    public function test_a_rolled_back_save_leaves_no_gap(): void
    {
        $project = Project::factory()->create();
        $numbering = new DocumentNumbering;
        $numbering->next($project, DocumentType::Payment);

        try {
            DB::transaction(function () use ($numbering, $project) {
                $this->assertSame(2, $numbering->next($project, DocumentType::Payment));

                throw new RuntimeException('The document could not be saved.');
            });
        } catch (RuntimeException) {
            // Expected: the whole transaction, counter included, is undone.
        }

        $this->assertSame(2, $numbering->next($project, DocumentType::Payment));
    }

    public function test_references_are_padded_and_prefixed_by_type(): void
    {
        $this->assertSame('INV-000042', DocumentType::Invoice->reference(42));
        $this->assertSame('PUR-000001', DocumentType::Purchase->reference(1));
        $this->assertSame('PAY-1234567', DocumentType::Payment->reference(1234567));
    }

    /**
     * The acceptance criterion: two people saving at once never get the same number.
     *
     * Two real connections stand in for two requests. The first reserves a number and keeps its
     * transaction open; the second must wait for it (here: give up after the lock timeout), and
     * only gets the next number once the first has committed.
     */
    public function test_a_second_request_waits_for_the_first_one(): void
    {
        $default = config('database.default');
        config([
            'database.connections.sequence_a' => config("database.connections.$default"),
            'database.connections.sequence_b' => config("database.connections.$default"),
        ]);

        $a = DB::connection('sequence_a');
        $b = DB::connection('sequence_b');
        $b->statement('SET SESSION innodb_lock_wait_timeout = 1');

        // Committed rows, so that both connections can see them (the test's own transaction is not shared).
        $projectId = $a->table('projects')->insertGetId(['name' => 'Concurrency check', 'created_at' => now(), 'updated_at' => now()]);

        try {
            $first = new DocumentNumbering('sequence_a');
            $second = new DocumentNumbering('sequence_b');
            $first->next($projectId, DocumentType::Invoice); // creates the counter and commits: 1

            $a->beginTransaction();
            $this->assertSame(2, $first->next($projectId, DocumentType::Invoice));

            try {
                $second->next($projectId, DocumentType::Invoice);
                $this->fail('The second request got a number while the first still held the counter.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('Lock wait timeout', $e->getMessage());
            }

            $a->commit();

            $this->assertSame(3, $second->next($projectId, DocumentType::Invoice));
        } finally {
            if ($a->transactionLevel() > 0) {
                $a->rollBack();
            }
            $a->table('projects')->where('id', $projectId)->delete(); // cascades to the counters
            DB::purge('sequence_a');
            DB::purge('sequence_b');
        }
    }
}
