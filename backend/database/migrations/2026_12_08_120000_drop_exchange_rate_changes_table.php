<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The history of the daily rate now lives in the audit log (ATB-9.3), which records who
     * changed what for every audited model.
     */
    public function up(): void
    {
        Schema::dropIfExists('exchange_rate_changes');
    }

    public function down(): void
    {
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
};
