<?php

use App\Projects\PermissionSync;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Projects that already exist get the permissions added since they were created
        // (warehouses, locations, stock…). Safe to repeat: it only adds what is missing.
        app(PermissionSync::class)->all();
    }

    public function down(): void
    {
        // Nothing to undo: a permission nobody uses does no harm.
    }
};
