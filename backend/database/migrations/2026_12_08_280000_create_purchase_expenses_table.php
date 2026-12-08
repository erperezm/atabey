<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Costs that come with a purchase, such as freight or customs (ATB-5.3). Proration over the
        // lines (ATB-5.4) and the payable of a supplier (ATB-10.1) build on these rows.
        Schema::create('purchase_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            // The type is one of the project's own expense categories.
            $table->foreignId('expense_category_id')->constrained('expense_categories')->restrictOnDelete();
            $table->string('description', 255);
            // The party that charged it, when it is not the purchase's supplier.
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->restrictOnDelete();
            // The amount in its own currency, the rate used (1 for pesos) and its value in pesos.
            $table->documentCurrency();
            $table->total('amount');
            $table->total('amount_dop');
            $table->timestamps();

            $table->index(['purchase_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_expenses');
    }
};
