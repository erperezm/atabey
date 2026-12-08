<?php

use App\Expenses\DefaultExpenseCategories;
use App\Models\Project;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the business spends on besides what it buys to sell (ATB-5.8): rent, electricity…
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->timestamps();

            $table->unique(['project_id', 'name']);
        });

        // Projects that already exist get the usual ones now; new ones get them when created.
        Project::query()->each(fn (Project $project) => app(DefaultExpenseCategories::class)->ensureFor($project));
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_categories');
    }
};
