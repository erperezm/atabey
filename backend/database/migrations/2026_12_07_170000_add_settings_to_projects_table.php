<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            // Defaults the project admin sets for the whole business (ATB-2.6).
            $table->string('profit_method', 10)->default('margin')->after('archived_at');
            $table->decimal('profit_percent', 5, 2)->default(30)->after('profit_method');
            $table->decimal('itbis_rate', 5, 2)->default(18)->after('profit_percent');
            $table->boolean('prices_include_itbis')->default(false)->after('itbis_rate');
            $table->string('proration_method', 10)->default('quantity')->after('prices_include_itbis');
            $table->unsignedSmallInteger('expiry_warning_days')->default(30)->after('proration_method');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn([
                'profit_method', 'profit_percent', 'itbis_rate',
                'prices_include_itbis', 'proration_method', 'expiry_warning_days',
            ]);
        });
    }
};
