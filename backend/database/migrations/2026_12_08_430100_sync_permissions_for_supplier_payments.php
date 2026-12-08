<?php

use App\Projects\PermissionSync;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Existing projects get the permissions to pay suppliers (ATB-10.2).
        app(PermissionSync::class)->all();
    }

    public function down(): void
    {
        // Nothing to undo: a permission nobody uses does no harm.
    }
};
