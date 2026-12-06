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
            if (! Schema::hasColumn('orders', 'shipping_method')) {
                $table->string('shipping_method', 20)->default('FAST')->after('payment_method');
            }
            if (! Schema::hasColumn('orders', 'voucher_code')) {
                $table->string('voucher_code', 50)->nullable()->after('shipping_fee');
            }
            if (! Schema::hasColumn('orders', 'discount_amount')) {
                $table->decimal('discount_amount', 15, 2)->default(0.00)->after('voucher_code');
            }
            if (! Schema::hasColumn('orders', 'note')) {
                $table->text('note')->nullable()->after('shipping_address_snapshot');
            }
        });

        // Allow non-zero shipping fee (FAST: 25,000 VND / EXPRESS: 55,000 VND)
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_shipping_zero;');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_shipping_non_neg;');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT chk_orders_shipping_non_neg CHECK (shipping_fee >= 0.00);');

        // Shipping method & discount amount constraints
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_shipping_method;');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT chk_orders_shipping_method CHECK (shipping_method IN ('FAST', 'EXPRESS'));");

        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_discount_non_neg;');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT chk_orders_discount_non_neg CHECK (discount_amount >= 0.00);');

        // Allow VNPAY, BANK_TRANSFER, VIETQR, COD payment methods
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_payment_method;');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT chk_orders_payment_method CHECK (payment_method IN ('VIETQR', 'BANK_TRANSFER', 'VNPAY', 'COD'));");

        // Update total equation to include shipping_fee and discount_amount
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_total_equation;');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT chk_orders_total_equation CHECK (total_amount >= 0.00 AND total_amount = GREATEST(0.00, item_subtotal + shipping_fee + buyer_protection_fee - discount_amount));');

        // Allow 0.00 payment amount if voucher fully covers order total
        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS chk_payments_amount_pos;');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT chk_payments_amount_pos CHECK (amount >= 0.00);');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS chk_payments_amount_pos;');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT chk_payments_amount_pos CHECK (amount > 0.00);');

        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_total_equation;');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT chk_orders_total_equation CHECK (total_amount = item_subtotal + shipping_fee + buyer_protection_fee);');

        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_payment_method;');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT chk_orders_payment_method CHECK (payment_method IN ('VIETQR', 'VNPAY', 'COD'));");

        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_discount_non_neg;');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_shipping_method;');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_shipping_non_neg;');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT chk_orders_shipping_zero CHECK (shipping_fee = 0.00);');

        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'note')) {
                $table->dropColumn('note');
            }
            if (Schema::hasColumn('orders', 'discount_amount')) {
                $table->dropColumn('discount_amount');
            }
            if (Schema::hasColumn('orders', 'voucher_code')) {
                $table->dropColumn('voucher_code');
            }
            if (Schema::hasColumn('orders', 'shipping_method')) {
                $table->dropColumn('shipping_method');
            }
        });
    }
};
