<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            // What the platform admin records about each business (ATB-2.1).
            $table->text('description')->nullable()->after('name');
            $table->string('tax_id', 11)->nullable()->after('description'); // RNC (9 digits) or cédula (11)
            $table->string('address')->nullable()->after('tax_id');
            $table->char('base_currency', 3)->default('DOP')->after('address');
            // An archived project is read-only and hidden from the selector.
            $table->timestamp('archived_at')->nullable()->after('base_currency');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['description', 'tax_id', 'address', 'base_currency', 'archived_at']);
        });
    }
};
