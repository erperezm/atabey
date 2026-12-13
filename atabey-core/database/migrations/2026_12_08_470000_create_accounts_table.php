<?php

use App\Accounting\DefaultChart;
use App\Models\Project;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The chart of accounts of each project (ATB-16.1): one set of books per project.
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('code', 10);
            $table->string('name', 120);
            $table->string('name_en', 120)->nullable();
            $table->string('type', 10);
            $table->foreignId('parent_id')->nullable()->constrained('accounts')->restrictOnDelete();
            // Part of the catalog every project starts with: its code and type are fixed.
            $table->boolean('is_system')->default(false);
            // An inactive account keeps its history but receives no new entries.
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['project_id', 'code']);
        });

        // Projects that already exist get the catalog now; new ones get it when created.
        Project::query()->each(fn (Project $project) => app(DefaultChart::class)->ensureFor($project));
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
