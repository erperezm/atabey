<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            // Days an invoice may be overdue before the customer's credit is suspended; null: never.
            $table->unsignedSmallInteger('suspend_after_days')->nullable()->default(30)->after('credit_limit');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('suspend_after_days');
        });
    }
};
