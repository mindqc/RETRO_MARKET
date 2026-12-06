<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'tracking_step')) {
                $table->smallInteger('tracking_step')->default(0)->after('order_status');
            }
            if (! Schema::hasColumn('orders', 'tracking_events')) {
                $table->jsonb('tracking_events')->nullable()->after('tracking_step');
            }
        });

        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_tracking_step_range;');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT chk_orders_tracking_step_range CHECK (tracking_step >= 0 AND tracking_step <= 5);');

        // Backfill existing shipping/delivered/completed orders to consistent tracking steps
        DB::table('orders')
            ->whereIn('order_status', ['SHIPPING', 'SHIPPED'])
            ->where('tracking_step', 0)
            ->update(['tracking_step' => 1]);

        DB::table('orders')
            ->whereIn('order_status', ['DELIVERED', 'COMPLETED'])
            ->where('tracking_step', '<', 5)
            ->update(['tracking_step' => 5]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_tracking_step_range;');

        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'tracking_events')) {
                $table->dropColumn('tracking_events');
            }
            if (Schema::hasColumn('orders', 'tracking_step')) {
                $table->dropColumn('tracking_step');
            }
        });
    }
};
