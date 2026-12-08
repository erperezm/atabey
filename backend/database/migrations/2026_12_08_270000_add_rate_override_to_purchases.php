<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // True when an admin typed the rate of this one document instead of the rate of the day
        // (ATB-5.2). Such a rate stays when someone else edits the draft later.
        Schema::table('purchases', function (Blueprint $table) {
            $table->boolean('rate_overridden')->default(false)->after('exchange_rate');
        });
    }

    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropColumn('rate_overridden');
        });
    }
};
