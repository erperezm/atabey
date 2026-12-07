<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seeds the sample data for local work and end-to-end tests.
     *
     * Real installations are created by the web installer (ATB-0.8), which runs only migrations,
     * so this seeder never runs there.
     */
    public function run(): void
    {
        $this->call(DemoSeeder::class);
    }
}
