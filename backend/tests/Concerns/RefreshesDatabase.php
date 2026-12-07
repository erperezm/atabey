<?php

namespace Tests\Concerns;

use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Laravel's RefreshDatabase, plus the test-only tables of tests/Support/migrations next to the
 * real migrations. Use it instead of RefreshDatabase in every test that touches the database,
 * so the shared database always has the same tables whatever test runs first.
 */
trait RefreshesDatabase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    protected function migrateFreshUsing()
    {
        return [
            '--drop-views' => $this->shouldDropViews(),
            '--drop-types' => $this->shouldDropTypes(),
            '--seed' => $this->shouldSeed(),
            '--path' => [database_path('migrations'), base_path('tests/Support/migrations')],
            '--realpath' => true,
        ];
    }
}
