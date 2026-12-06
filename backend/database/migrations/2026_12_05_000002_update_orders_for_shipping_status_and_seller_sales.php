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
        // 1. Allow 'SHIPPING' alongside 'SHIPPED' in orders & disputes CHECK constraints
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_order_status;');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT chk_orders_order_status CHECK (order_status IN ('PENDING_PAYMENT', 'CONFIRMED', 'PAID', 'PREPARING', 'SHIPPING', 'SHIPPED', 'DELIVERED', 'COMPLETED', 'CANCELLED', 'REFUNDED', 'REFUND_PENDING'));");

        DB::statement('ALTER TABLE disputes DROP CONSTRAINT IF EXISTS chk_disputes_opened_status;');
        DB::statement("ALTER TABLE disputes ADD CONSTRAINT chk_disputes_opened_status CHECK (opened_at_order_status IN ('SHIPPING', 'SHIPPED', 'DELIVERED'));");

        // 2. Track cumulative seller sales revenue on seller_profiles (for both Escrow & COD completed orders)
        if (! Schema::hasColumn('seller_profiles', 'total_sales')) {
            Schema::table('seller_profiles', function (Blueprint $table) {
                $table->decimal('total_sales', 15, 2)->default(0.00)->after('completed_orders_count');
            });
        }

        DB::statement('ALTER TABLE seller_profiles DROP CONSTRAINT IF EXISTS chk_seller_total_sales_non_negative;');
        DB::statement('ALTER TABLE seller_profiles ADD CONSTRAINT chk_seller_total_sales_non_negative CHECK (total_sales >= 0.00);');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE seller_profiles DROP CONSTRAINT IF EXISTS chk_seller_total_sales_non_negative;');

        if (Schema::hasColumn('seller_profiles', 'total_sales')) {
            Schema::table('seller_profiles', function (Blueprint $table) {
                $table->dropColumn('total_sales');
            });
        }

        DB::statement('ALTER TABLE disputes DROP CONSTRAINT IF EXISTS chk_disputes_opened_status;');
        DB::statement("ALTER TABLE disputes ADD CONSTRAINT chk_disputes_opened_status CHECK (opened_at_order_status IN ('SHIPPED', 'DELIVERED'));");

        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_order_status;');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT chk_orders_order_status CHECK (order_status IN ('PENDING_PAYMENT', 'CONFIRMED', 'PAID', 'PREPARING', 'SHIPPED', 'DELIVERED', 'COMPLETED', 'CANCELLED', 'REFUNDED', 'REFUND_PENDING'));");
    }
};
