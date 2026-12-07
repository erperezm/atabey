<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Test-only table that follows the project isolation convention (ADR 0007): project_id on the
 * row and a composite unique index (project_id, code). It exists so the isolation machinery can
 * be tested before the first real business table. It is never part of the delivered package.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('isolation_widgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('isolation_widgets');
    }
};
