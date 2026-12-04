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
        if (! Schema::hasColumn('orders', 'payment_method')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('payment_method', 30)->default('VIETQR')->after('order_source');
            });
        }

        // Replace hard unique constraint on orders.auction_id with a partial unique index
        // so cancelled/refunded auction orders allow creating a new order for the same auction_id
        // within the original 12-hour payment deadline.
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_auction_id_unique;');
        DB::statement('DROP INDEX IF EXISTS orders_auction_id_unique;');
        DB::statement("CREATE UNIQUE INDEX IF NOT EXISTS uq_orders_active_auction ON orders(auction_id) WHERE auction_id IS NOT NULL AND order_status NOT IN ('CANCELLED', 'REFUNDED', 'REFUND_PENDING');");

        // Allow COD 'CONFIRMED' and refund-initiated 'REFUND_PENDING' statuses in orders CHECK constraints
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_order_status;');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT chk_orders_order_status CHECK (order_status IN ('PENDING_PAYMENT', 'CONFIRMED', 'PAID', 'PREPARING', 'SHIPPED', 'DELIVERED', 'COMPLETED', 'CANCELLED', 'REFUNDED', 'REFUND_PENDING'));");

        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_payment_status;');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT chk_orders_payment_status CHECK (payment_status IN ('UNPAID', 'PAID', 'FAILED', 'EXPIRED', 'REFUNDED', 'REFUND_PENDING'));");

        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_escrow_status;');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT chk_orders_escrow_status CHECK (escrow_status IN ('NONE', 'HELD', 'RELEASED', 'REFUNDED', 'PARTIALLY_REFUNDED', 'REFUND_PENDING'));");

        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_payment_method;');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT chk_orders_payment_method CHECK (payment_method IN ('VIETQR', 'VNPAY', 'COD'));");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_payment_method;');

        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_escrow_status;');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT chk_orders_escrow_status CHECK (escrow_status IN ('NONE', 'HELD', 'RELEASED', 'REFUNDED', 'PARTIALLY_REFUNDED'));");

        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_payment_status;');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT chk_orders_payment_status CHECK (payment_status IN ('UNPAID', 'PAID', 'FAILED', 'EXPIRED', 'REFUNDED'));");

        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_order_status;');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT chk_orders_order_status CHECK (order_status IN ('PENDING_PAYMENT', 'PAID', 'PREPARING', 'SHIPPED', 'DELIVERED', 'COMPLETED', 'CANCELLED', 'REFUNDED'));");

        DB::statement('DROP INDEX IF EXISTS uq_orders_active_auction;');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_auction_id_unique UNIQUE (auction_id);');

        if (Schema::hasColumn('orders', 'payment_method')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('payment_method');
            });
        }
    }
};
