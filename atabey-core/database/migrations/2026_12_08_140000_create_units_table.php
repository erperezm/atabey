<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Units of measure of a project: bag, liter, kg, gallon… (ATB-3.2).
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('symbol', 12);
            $table->timestamps();

            // The collation ignores case: "Kg" and "kg" are the same symbol.
            $table->unique(['project_id', 'name']);
            $table->unique(['project_id', 'symbol']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
    }
};
