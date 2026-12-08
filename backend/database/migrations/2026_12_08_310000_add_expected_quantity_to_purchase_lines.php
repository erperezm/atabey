<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the supplier's invoice says arrives, to compare with what was received (ATB-5.6).
        Schema::table('purchase_lines', function (Blueprint $table) {
            $table->quantity('expected_quantity')->nullable()->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_lines', fn (Blueprint $table) => $table->dropColumn('expected_quantity'));
    }
};
