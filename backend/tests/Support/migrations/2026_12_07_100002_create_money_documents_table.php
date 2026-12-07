<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Test-only table that uses every money macro (ATB-0.10). Never part of the package. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('money_documents', function (Blueprint $table) {
            $table->id();
            $table->documentCurrency();
            $table->total('total');
            $table->unitAmount('unit_price');
            $table->quantity('quantity');
            $table->rate('discount_rate');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('money_documents');
    }
};
