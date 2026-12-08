<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A batch: one lot of a product that came in together, with its own cost and expiry (ADR 0008).
        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            // The number printed on the goods; products that do not use one leave it empty.
            $table->string('batch_number', 60)->nullable();
            $table->date('expiry_date')->nullable();
            // Final cost of one base unit in pesos, expenses included (ATB-5.4).
            $table->unitAmount('unit_cost');
            $table->timestamps();

            $table->index(['project_id', 'product_id']);
            $table->index(['project_id', 'expiry_date']);
        });

        // How much of a batch is in each location. Only the ledger service changes it, always
        // together with a movement, inside one transaction holding a lock on the row (ADR 0008).
        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->quantity('quantity')->default(0);
            $table->timestamps();

            $table->unique(['batch_id', 'location_id']);
            $table->index(['project_id', 'location_id']);
        });

        // Every change of stock, never edited or deleted: the history behind the balances.
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            // receipt, issue, transfer_in, transfer_out, shrinkage or adjustment.
            $table->string('type', 16);
            // Signed: positive adds to the location, negative takes away.
            $table->quantity('quantity');
            // What the location held after this movement, so a kardex needs no recalculation.
            $table->quantity('balance_after');
            // The document that caused it (a purchase, a sale…), when there is one.
            $table->string('source_type', 40)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['project_id', 'batch_id']);
            $table->index(['project_id', 'created_at']);
            $table->index(['source_type', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_balances');
        Schema::dropIfExists('batches');
    }
};
