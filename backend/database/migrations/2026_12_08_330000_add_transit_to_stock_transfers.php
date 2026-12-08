<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A transfer between warehouses has two steps (ATB-7.8): it leaves the origin and, later,
        // is received at the destination. In between the stock is in transit, held on the transfer.
        Schema::table('stock_transfers', function (Blueprint $table) {
            // completed (inside one warehouse), in_transit, received or cancelled.
            $table->string('status', 12)->default('completed')->after('quantity');
            $table->foreignId('to_warehouse_id')->nullable()->after('to_location_id')->constrained('warehouses')->restrictOnDelete();
            $table->timestamp('received_at')->nullable()->after('created_by');
            $table->foreignId('received_by')->nullable()->after('received_at')->constrained('users')->nullOnDelete();
            $table->index(['project_id', 'status']);
        });

        // The destination place is only known when the goods are received.
        Schema::table('stock_transfers', function (Blueprint $table) {
            $table->unsignedBigInteger('to_location_id')->nullable()->change();
        });

        // Moves made before this knew their destination warehouse through their place.
        DB::statement('UPDATE stock_transfers SET to_warehouse_id = (SELECT warehouse_id FROM locations WHERE locations.id = stock_transfers.to_location_id)');
    }

    public function down(): void
    {
        // Goods still in transit have no destination place to go back to.
        DB::table('stock_transfers')->whereNull('to_location_id')->delete();
        Schema::table('stock_transfers', function (Blueprint $table) {
            $table->unsignedBigInteger('to_location_id')->nullable(false)->change();
        });
        Schema::table('stock_transfers', function (Blueprint $table) {
            $table->dropIndex(['project_id', 'status']);
            $table->dropForeign(['to_warehouse_id']);
            $table->dropForeign(['received_by']);
            $table->dropColumn(['status', 'to_warehouse_id', 'received_at', 'received_by']);
        });
    }
};
