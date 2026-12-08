<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The rate of each day: how many pesos one US dollar costs (ATB-2.7).
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('rate_date');
            $table->decimal('dop_per_usd', 15, 6);
            $table->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'rate_date']);
        });

        // Every set or change, kept forever: who, when, from what to what. It stands in for the
        // audit log until ATB-9.3 exists, which will take these entries over.
        Schema::create('exchange_rate_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('rate_date');
            $table->decimal('old_rate', 15, 6)->nullable();
            $table->decimal('new_rate', 15, 6);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['project_id', 'rate_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rate_changes');
        Schema::dropIfExists('exchange_rates');
    }
};
