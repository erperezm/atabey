<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What arrived from a supplier (ATB-5.1). A draft changes nothing in inventory; confirming
        // it (ATB-5.5) creates the batches.
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            // draft, confirmed or voided. The number is handed out when it is confirmed.
            $table->string('status', 12)->default('draft');
            $table->unsignedBigInteger('number')->nullable();
            $table->date('purchase_date');
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            // The number the supplier gave to its own invoice.
            $table->string('supplier_invoice', 40)->nullable();
            // batch or container.
            $table->string('kind', 12);
            // cash, or credit (which will create a payable, ATB-10.1).
            $table->string('payment_terms', 10);
            $table->date('due_date')->nullable();
            // Country or port the goods come from.
            $table->string('origin', 80)->nullable();
            // The document's currency and the rate used to reach pesos (1 for pesos).
            $table->documentCurrency();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'number']);
            $table->index(['project_id', 'purchase_date']);
            $table->index(['project_id', 'status']);
        });

        Schema::create('purchase_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            // Lines keep the order they were typed in.
            $table->unsignedSmallInteger('position');
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            // The way it came packed; empty means the base unit. Quantity and cost are per that unit.
            $table->foreignId('packaging_id')->nullable()->constrained('packagings')->restrictOnDelete();
            $table->quantity('quantity');
            // Cost of one package (or of one base unit) in the document's currency.
            $table->unitAmount('unit_cost');
            $table->string('batch_number', 60)->nullable();
            // Required when the product tracks expiry.
            $table->date('expiry_date')->nullable();
            // Where it will be kept once confirmed; the location says the warehouse.
            $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
            $table->timestamps();

            $table->index(['purchase_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_lines');
        Schema::dropIfExists('purchases');
    }
};
