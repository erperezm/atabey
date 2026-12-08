<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The ways a product is packed: a box of 10 bottles, a pallet of 500 (ATB-3.6).
        // Stock is always kept in the base unit of the product, never in a packaging.
        Schema::create('packagings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            // How many base units one packaging holds.
            $table->quantity('factor');
            // Own sale price in pesos; empty means unit price x factor.
            $table->unitAmount('sale_price')->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('packagings');
    }
};
