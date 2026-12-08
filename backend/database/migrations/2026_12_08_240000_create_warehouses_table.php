<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A project can keep goods in several warehouses and move them between them (ATB-7.1).
        // Locations (shelves, aisles) now belong to a warehouse; stock is counted per location.
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('description', 255)->nullable();
            // The warehouse every project starts with: it cannot be deleted or switched off.
            $table->boolean('is_default')->default(false);
            // An inactive warehouse keeps its history but receives no new stock.
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['project_id', 'name']);
        });

        Schema::table('locations', function (Blueprint $table) {
            $table->foreignId('warehouse_id')->nullable()->after('project_id')->constrained()->restrictOnDelete();
        });

        // Every existing project gets its main warehouse, holding the locations it already had.
        // Plain queries on purpose: a migration must not depend on code that changes later.
        $now = now();
        foreach (DB::table('projects')->pluck('id') as $projectId) {
            $warehouseId = DB::table('warehouses')->insertGetId([
                'project_id' => $projectId, 'name' => 'Main warehouse', 'is_default' => true,
                'active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('locations')->where('project_id', $projectId)->update(['warehouse_id' => $warehouseId]);
        }

        Schema::table('locations', function (Blueprint $table) {
            // The project's foreign key leaned on the old unique index; give it its own.
            $table->index('project_id');
            $table->dropUnique(['project_id', 'name']);
            $table->unsignedBigInteger('warehouse_id')->nullable(false)->change();
            // Names repeat across warehouses ("General", "Aisle 1"), never inside one.
            $table->unique(['warehouse_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            // The foreign key leans on the unique index, so it goes first.
            $table->dropForeign(['warehouse_id']);
            $table->dropUnique(['warehouse_id', 'name']);
            $table->dropColumn('warehouse_id');
            $table->unique(['project_id', 'name']);
            $table->dropIndex(['project_id']);
        });
        Schema::dropIfExists('warehouses');
    }
};
