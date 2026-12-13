<?php

use App\Accounting\MappedAccounts;
use App\Models\Project;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which account does each job when operations are posted (ATB-16.2).
        Schema::create('account_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('role', 40);
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'role']);
        });

        // Projects that already exist get the defaults now; new ones get them when created.
        Project::query()->each(fn (Project $project) => app(MappedAccounts::class)->ensureDefaultsFor($project));
    }

    public function down(): void
    {
        Schema::dropIfExists('account_mappings');
    }
};
