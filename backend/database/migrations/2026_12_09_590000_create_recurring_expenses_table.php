<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Monthly expenses such as rent: each month the scheduler turns one into a draft (ATB-5.9).
        Schema::create('recurring_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expense_category_id')->constrained('expense_categories')->restrictOnDelete();
            $table->string('description', 255);
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->restrictOnDelete();
            $table->char('type_606', 2)->nullable();
            $table->string('payment_terms', 10);
            $table->char('currency', 3);
            $table->total('amount');
            // The day of the month the expense falls on, 1 to 28 so that every month has it.
            $table->unsignedTinyInteger('day_of_month');
            $table->boolean('active')->default(true);
            // The month (YYYY-MM) a draft was last created for, so a month never gets two.
            $table->char('last_generated_month', 7)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_expenses');
    }
};
