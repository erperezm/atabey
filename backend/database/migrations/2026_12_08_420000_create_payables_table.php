<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the business owes a supplier for a purchase or an expense bought on credit (ATB-10.1).
        Schema::create('payables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            // The document that created the debt: a purchase or an expense (morph map names).
            $table->string('source_type', 20);
            $table->unsignedBigInteger('source_id');
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->date('issued_on');
            $table->date('due_date');
            // The debt stays in the currency of the invoice; the payments reduce it (ATB-10.2).
            $table->string('currency', 3);
            $table->total('amount');
            $table->total('amount_paid')->default(0);
            // open, paid or voided (the document it came from was voided).
            $table->string('status', 10)->default('open');
            $table->timestamps();

            $table->unique(['source_type', 'source_id']);
            $table->index(['project_id', 'status', 'due_date']);
            $table->index(['project_id', 'supplier_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payables');
    }
};
