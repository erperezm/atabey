<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a sale has been paid and, on credit, when the rest falls due (ATB-13.6, ATB-11.1).
        Schema::table('sales', function (Blueprint $table) {
            $table->date('due_date')->nullable()->after('payment_type');
            $table->total('amount_paid')->default(0)->after('total');
        });

        // Money received from customers. The one taken at the till when a cash sale is processed
        // points to its sale; collections on credit sales come with ATB-11.2.
        Schema::create('customer_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('number');
            // Empty is a walk-in customer.
            $table->foreignId('customer_id')->nullable()->constrained('customers')->restrictOnDelete();
            $table->foreignId('sale_id')->nullable()->constrained('sales')->restrictOnDelete();
            $table->date('paid_on');
            $table->string('method', 10);
            $table->string('reference', 60)->nullable();
            $table->total('amount');
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'number']);
            $table->index(['project_id', 'paid_on']);
            $table->index('sale_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_payments');
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['due_date', 'amount_paid']);
        });
    }
};
