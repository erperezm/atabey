<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where the photo is kept in the private storage of the core (ATB-3.5). Empty: no photo.
        Schema::table('products', function (Blueprint $table) {
            $table->string('photo_path')->nullable()->after('active');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('photo_path');
        });
    }
};
