<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What confirming a purchase leaves on each line (ATB-5.5): the batch it created, the
        // final cost of one base unit in pesos, and the price and margin the project would suggest.
        Schema::table('purchase_lines', function (Blueprint $table) {
            $table->foreignId('batch_id')->nullable()->after('location_id')->constrained('batches')->restrictOnDelete();
            $table->unitAmount('final_unit_cost')->nullable()->after('batch_id');
            $table->unitAmount('suggested_price')->nullable()->after('final_unit_cost');
            // Percent of the suggested price that is profit.
            $table->decimal('expected_margin', 7, 2)->nullable()->after('suggested_price');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_lines', function (Blueprint $table) {
            $table->dropForeign(['batch_id']);
            $table->dropColumn(['batch_id', 'final_unit_cost', 'suggested_price', 'expected_margin']);
        });
    }
};
