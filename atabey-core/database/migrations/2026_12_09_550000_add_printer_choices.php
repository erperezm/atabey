<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The paper an agent's printer takes: the 80 mm ticket or the letter page (ATB-13.16).
        Schema::table('print_agents', function (Blueprint $table) {
            $table->string('format', 10)->default('ticket')->after('alias');
        });
        // A job keeps the format its printer had when it was queued.
        Schema::table('print_jobs', function (Blueprint $table) {
            $table->string('format', 10)->default('ticket')->after('status');
        });
        // The printer a member uses by default inside one project. If the agent is deleted the
        // member simply has none.
        Schema::table('project_user', function (Blueprint $table) {
            $table->foreignId('print_agent_id')->nullable()->constrained('print_agents')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('project_user', function (Blueprint $table) {
            $table->dropConstrainedForeignId('print_agent_id');
        });
        Schema::table('print_jobs', function (Blueprint $table) {
            $table->dropColumn('format');
        });
        Schema::table('print_agents', function (Blueprint $table) {
            $table->dropColumn('format');
        });
    }
};
