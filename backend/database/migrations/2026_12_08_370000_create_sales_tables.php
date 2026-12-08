<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A sale (ATB-8.1): processed in one go, so it is never a draft. It is in pesos. Totals,
        // cost and profit are stored as they were worked out, so later price or cost changes
        // never move them.
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('number');
            // Sent by the screen once per invoice: a double tap returns the same sale.
            $table->string('idempotency_key', 64);
            // Empty is a walk-in customer.
            $table->foreignId('customer_id')->nullable()->constrained('customers')->restrictOnDelete();
            $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();
            // The warehouse the goods leave from.
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->date('sold_on');
            // cash, or credit (which becomes a receivable, ATB-11.1).
            $table->string('payment_type', 10);
            $table->string('note', 255)->nullable();
            // Price of the goods without ITBIS and after discounts, the discounts given, the ITBIS
            // and what the customer pays.
            $table->total('subtotal');
            $table->total('discount_total');
            $table->total('itbis_total');
            $table->total('total');
            // Cost of the goods sold and what is left over.
            $table->total('cost_total');
            $table->total('profit_total');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'number']);
            $table->unique(['project_id', 'idempotency_key']);
            $table->index(['project_id', 'sold_on']);
            $table->index(['project_id', 'customer_id']);
        });

        Schema::create('sale_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            // How it was sold; empty means the base unit. Quantity and price are per that unit.
            $table->foreignId('packaging_id')->nullable()->constrained('packagings')->restrictOnDelete();
            $table->quantity('quantity');
            // The same quantity in base units, which is what leaves the stock.
            $table->quantity('base_quantity');
            // The price as the project publishes it (with or without ITBIS), per package or unit.
            $table->unitAmount('unit_price');
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('itbis_rate', 5, 2);
            $table->total('discount_amount');
            $table->total('net_amount');
            $table->total('itbis_amount');
            $table->total('total');
            $table->total('cost');
            $table->timestamps();

            $table->index(['sale_id', 'position']);
            $table->index(['project_id', 'product_id']);
        });

        // Which batches a line took, and from where (ATB-8.2). One line can take from several.
        Schema::create('sale_line_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_line_id')->constrained('sale_lines')->cascadeOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->quantity('quantity');
            // Cost of one base unit of that batch when it was sold.
            $table->unitAmount('unit_cost');
            $table->timestamps();

            $table->index(['project_id', 'batch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_line_batches');
        Schema::dropIfExists('sale_lines');
        Schema::dropIfExists('sales');
    }
};
