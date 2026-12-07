<?php

use App\Projects\PermissionSync;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Projects that existed before permissions: give them their roles and assignments (ATB-2.4).
        app(PermissionSync::class)->all();
    }

    public function down(): void
    {
        // Nothing to undo: the tables are dropped by the create-permission-tables migration.
    }
};
