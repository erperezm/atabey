<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // A deactivated user keeps their history but cannot sign in (ATB-1.1, ATB-2.5).
            $table->boolean('is_active')->default(true)->after('is_platform_admin');
            // The project the user worked in last, opened after signing in (ATB-1.1).
            $table->foreignId('last_project_id')->nullable()->after('is_active')
                ->constrained('projects')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('last_project_id');
            $table->dropColumn('is_active');
        });
    }
};
