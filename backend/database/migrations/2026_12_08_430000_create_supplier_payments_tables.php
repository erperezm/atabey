<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Money paid to a supplier, applied to one or more of its debts (ATB-10.2).
        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('number');
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->date('paid_on');
            $table->string('method', 10);
            $table->string('reference', 60)->nullable();
            // What was handed over, in its currency, the rate of the day used to convert (1 when
            // no dollars are involved) and its value in pesos.
            $table->string('currency', 3);
            $table->rate('exchange_rate');
            $table->total('amount');
            $table->total('amount_dop');
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'number']);
            $table->index(['project_id', 'paid_on']);
            $table->index(['project_id', 'supplier_id']);
        });

        // How much of a payment went to each debt.
        Schema::create('supplier_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_payment_id')->constrained('supplier_payments')->cascadeOnDelete();
            $table->foreignId('payable_id')->constrained('payables')->restrictOnDelete();
            // Taken off the debt, in the currency of the debt.
            $table->total('applied');
            // The same amount in the currency of the payment.
            $table->total('paid');
            // In pesos, what the dollars cost now against what they cost when invoiced: positive
            // is a loss, negative a gain. Always zero for a debt in pesos.
            $table->total('exchange_difference');
            $table->timestamps();

            $table->index('payable_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payment_allocations');
        Schema::dropIfExists('supplier_payments');
    }
};
