<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // General expenses that do not come from a purchase (ATB-5.8).
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            // draft, confirmed or voided. The number is handed out when it is confirmed, so a
            // draft that is thrown away leaves no gap in the sequence.
            $table->string('status', 12)->default('draft');
            $table->unsignedBigInteger('number')->nullable();
            $table->date('expense_date');
            $table->foreignId('expense_category_id')->constrained('expense_categories')->restrictOnDelete();
            $table->string('description', 255);
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->restrictOnDelete();
            // The number of the supplier's receipt (NCF) and the DGII 606 expense type, 01 to 11.
            $table->string('receipt_number', 40)->nullable();
            $table->char('type_606', 2)->nullable();
            // cash, or credit (which will create a payable, ATB-10.1).
            $table->string('payment_terms', 10);
            $table->date('due_date')->nullable();
            // The amount in its own currency, the rate used (1 for pesos) and its value in pesos.
            $table->documentCurrency();
            $table->total('amount');
            $table->total('amount_dop');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'number']);
            $table->index(['project_id', 'expense_date']);
            $table->index(['project_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
