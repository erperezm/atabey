<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('print_jobs', function (Blueprint $table) {
            // When the job started waiting for the agent; a retry starts the wait again (ATB-13.17).
            $table->timestamp('queued_at')->nullable()->after('claimed_at');
            // A reprint of an invoice that was already printed: the page says it is a copy.
            $table->boolean('is_copy')->default(false)->after('format');
        });
        DB::table('print_jobs')->update(['queued_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('print_jobs', function (Blueprint $table) {
            $table->dropColumn(['queued_at', 'is_copy']);
        });
    }
};
