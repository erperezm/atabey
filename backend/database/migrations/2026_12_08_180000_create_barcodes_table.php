<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Barcodes of a product: of the unit itself (no packaging) or of one packaging (ATB-3.7).
        Schema::create('barcodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            // Empty: the base unit. A removed packaging takes its barcodes with it.
            $table->foreignId('packaging_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('code', 48);
            $table->timestamps();

            // One reading identifies exactly one thing in the project.
            $table->unique(['project_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barcodes');
    }
};
