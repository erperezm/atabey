<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // How the expenses of the purchase are shared among its lines (ATB-5.4).
        Schema::table('purchases', function (Blueprint $table) {
            $table->string('proration_method', 10)->default('quantity')->after('origin');
        });
        // The line's percent of the expenses; only used by the manual method.
        Schema::table('purchase_lines', function (Blueprint $table) {
            $table->decimal('proration_percent', 5, 2)->nullable()->after('location_id');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_lines', fn (Blueprint $table) => $table->dropColumn('proration_percent'));
        Schema::table('purchases', fn (Blueprint $table) => $table->dropColumn('proration_method'));
    }
};
