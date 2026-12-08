<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The products a project buys, stores and sells (ATB-3.3).
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name', 160);
            // A category or unit that has products cannot be deleted.
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            // Kilograms of one unit; used to prorate shared costs by weight.
            $table->decimal('weight_per_unit', 12, 3)->nullable();
            $table->boolean('itbis_applies')->default(true);
            $table->boolean('tracks_expiry')->default(false);
            $table->decimal('min_stock', 14, 3)->default(0);
            // Own profit percentage; empty means the project's default applies.
            $table->decimal('profit_percent', 5, 2)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            // Deleted products stay in the table so their code can never be reused.
            $table->softDeletes();

            $table->unique(['project_id', 'code']);
            $table->index(['project_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
