<?php

use App\Models\Project;
use App\Parties\InternalCustomer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            // The one customer a project has for its own consumption (ATB-4.3).
            $table->boolean('is_internal')->default(false)->after('active');
        });

        // Projects that already exist get theirs now; new ones get it when they are created.
        Project::query()->each(fn (Project $project) => app(InternalCustomer::class)->ensureFor($project));
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('is_internal');
        });
    }
};
