<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The people and companies a project buys from (ATB-4.1).
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            // 'cedula' (11 digits) or 'rnc' (9 digits); the number is kept as digits only.
            $table->string('document_type', 10);
            $table->string('document_number', 11);
            $table->string('name', 160);
            $table->string('contact_name', 120)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 160)->nullable();
            // The currency this supplier usually bills in.
            $table->char('currency', 3)->default('DOP');
            $table->unsignedSmallInteger('credit_days')->default(0);
            // Days between ordering and receiving, for reorder suggestions.
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            // The same RNC can belong to supplier lists of two projects, never twice in one.
            $table->unique(['project_id', 'document_number']);
            $table->index(['project_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
