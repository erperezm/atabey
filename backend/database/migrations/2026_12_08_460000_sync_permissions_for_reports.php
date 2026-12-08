<?php

use App\Projects\PermissionSync;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Existing projects get the permission to read the cost reports (ATB-12.1, ATB-12.2).
        app(PermissionSync::class)->all();
    }

    public function down(): void
    {
        // Nothing to undo: a permission nobody uses does no harm.
    }
};
