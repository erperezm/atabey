<?php

use App\Models\Project;
use App\Shrinkage\DefaultShrinkageReasons;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Why goods are lost (ATB-7.4): a list each project can edit.
        Schema::create('shrinkage_reasons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->timestamps();

            $table->unique(['project_id', 'name']);
        });

        // Goods that left the stock without a sale. The movement in the ledger points back here;
        // the cost of what was lost is kept as it was, for the shrinkage indicators.
        Schema::create('shrinkages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->foreignId('shrinkage_reason_id')->constrained('shrinkage_reasons')->restrictOnDelete();
            $table->quantity('quantity');
            $table->unitAmount('unit_cost');
            $table->total('total_cost');
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'created_at']);
            $table->index(['project_id', 'batch_id']);
            $table->index(['project_id', 'shrinkage_reason_id']);
        });

        Project::query()->each(fn (Project $project) => app(DefaultShrinkageReasons::class)->ensureFor($project));
    }

    public function down(): void
    {
        Schema::dropIfExists('shrinkages');
        Schema::dropIfExists('shrinkage_reasons');
    }
};
