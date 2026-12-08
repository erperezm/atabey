<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Places inside the project's warehouse where batches are kept (ATB-7.1): a shelf, an
        // aisle, an annex. Stock is always counted per location, so a second warehouse can be
        // added later as a parent of locations without touching the stock tables.
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('description', 255)->nullable();
            // The "General" location every project starts with: where goods go when nobody says.
            $table->boolean('is_default')->default(false);
            // An inactive location keeps its history but receives no new stock.
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['project_id', 'name']);
        });

        // Projects that already exist get theirs now; new ones get it when they are created.
        // Plain queries on purpose: a migration must not depend on code that changes later.
        $now = now();
        foreach (DB::table('projects')->pluck('id') as $projectId) {
            DB::table('locations')->insert([
                'project_id' => $projectId, 'name' => 'General', 'is_default' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('locations');
    }
};
