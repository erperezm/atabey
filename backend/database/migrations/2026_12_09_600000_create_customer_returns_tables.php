<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A partial or full return of a sale (ATB-8.4): the goods go back to their batch and the
        // customer's balance, or the money handed back, is adjusted. The sale itself is not touched.
        Schema::create('customer_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('number');
            $table->foreignId('sale_id')->constrained('sales')->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->restrictOnDelete();
            $table->date('returned_on');
            $table->string('reason', 255);
            // Without ITBIS, the ITBIS and what the customer gets back in all; the cost of the goods
            // that came back into stock.
            $table->total('subtotal');
            $table->total('itbis_total');
            $table->total('total');
            $table->total('cost_total');
            // How the total was settled: taken off what the customer still owed on the sale, and
            // handed back in money (with how). The two add up to the total.
            $table->total('balance_applied');
            $table->total('refunded');
            $table->string('refund_method', 10)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'number']);
            $table->index(['project_id', 'sale_id']);
            $table->index(['project_id', 'returned_on']);
        });

        Schema::create('customer_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_return_id')->constrained('customer_returns')->cascadeOnDelete();
            $table->foreignId('sale_line_id')->constrained('sale_lines')->restrictOnDelete();
            // In the unit the line was sold in, and the same in base units.
            $table->quantity('quantity');
            $table->quantity('base_quantity');
            $table->total('net_amount');
            $table->total('itbis_amount');
            $table->total('total');
            $table->total('cost');
            $table->timestamps();

            $table->index(['project_id', 'sale_line_id']);
        });

        // How much of what a line took from a batch has come back, so a batch never gets back more
        // than it gave.
        Schema::table('sale_line_batches', function (Blueprint $table) {
            $table->quantity('returned_quantity')->default(0)->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('sale_line_batches', function (Blueprint $table) {
            $table->dropColumn('returned_quantity');
        });
        Schema::dropIfExists('customer_return_lines');
        Schema::dropIfExists('customer_returns');
    }
};
