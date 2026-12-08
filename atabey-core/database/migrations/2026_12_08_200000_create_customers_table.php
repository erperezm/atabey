<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The people and companies a project sells to (ATB-4.2).
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            // Optional: a fiscal receipt that needs it (E15) asks for it at that moment.
            $table->string('document_type', 10)->nullable();
            $table->string('document_number', 11)->nullable();
            $table->string('name', 160);
            $table->string('email', 160)->nullable();
            // Phones are stored in E.164 form (+18095550101).
            $table->string('phone', 20)->nullable();
            $table->string('whatsapp', 20)->nullable();
            // The @username or chat the Telegram bot is linked to.
            $table->string('telegram', 64)->nullable();
            // Channels the customer wants documents on: any of whatsapp, telegram, email.
            $table->json('preferred_channels');
            $table->unsignedSmallInteger('credit_days')->default(0);
            // In the project's base currency; null means no limit.
            $table->total('credit_limit')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            // Several customers may have no document (NULLs do not collide); a number is never repeated.
            $table->unique(['project_id', 'document_number']);
            $table->index(['project_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
