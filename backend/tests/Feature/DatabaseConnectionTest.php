<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Integration tests run against a real MariaDB, the same engine as production,
 * so SQL differences from SQLite never hide a bug.
 */
class DatabaseConnectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_tests_run_against_mariadb(): void
    {
        $this->assertSame('mariadb', DB::connection()->getDriverName());
    }

    public function test_migrations_create_the_base_tables(): void
    {
        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('sessions'));
        $this->assertTrue(Schema::hasTable('cache'));
    }
}
