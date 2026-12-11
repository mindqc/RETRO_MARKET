<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Allow negative seller wallet balances for post-release dispute clawbacks,
     * add DISPUTE_CLAWBACK / REFUND_DEDUCTION ledger entry types,
     * replace the global unique constraint on wallet_transactions.order_id with a partial unique index for CREDIT rows,
     * and allow post-release PARTIAL_REFUND rows in escrow_transactions.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            // 1. Allow negative wallet_balance on seller_profiles (Shopee-style dispute clawback debt)
            DB::statement('ALTER TABLE seller_profiles DROP CONSTRAINT IF EXISTS chk_seller_wallet_non_negative;');

            // 2. Widen entry_type and allow multiple wallet ledger rows per order_id (e.g. CREDIT + DISPUTE_CLAWBACK)
            DB::statement('ALTER TABLE wallet_transactions ALTER COLUMN entry_type TYPE VARCHAR(30);');
            DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS wallet_transactions_order_id_unique;');
            DB::statement('DROP INDEX IF EXISTS wallet_transactions_order_id_unique;');
            DB::statement("CREATE UNIQUE INDEX IF NOT EXISTS uq_wallet_transactions_order_credit ON wallet_transactions(order_id) WHERE entry_type = 'CREDIT' AND order_id IS NOT NULL;");

            // 3. Relax CHECK constraints on wallet_transactions to support DISPUTE_CLAWBACK & negative balances
            DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS chk_wallet_tx_entry_type;');
            DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS chk_wallet_tx_amount_pos;');
            DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS chk_wallet_tx_bal_before;');
            DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS chk_wallet_tx_bal_after;');
            DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS chk_wallet_tx_balance_math;');

            DB::statement("ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_entry_type CHECK (entry_type IN ('CREDIT', 'DEBIT', 'WITHDRAWAL', 'DISPUTE_CLAWBACK', 'REFUND_DEDUCTION'));");
            DB::statement("ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_amount_pos CHECK ((entry_type = 'CREDIT' AND amount > 0.00) OR (entry_type IN ('DEBIT', 'WITHDRAWAL', 'DISPUTE_CLAWBACK', 'REFUND_DEDUCTION') AND amount <> 0.00));");
            DB::statement("ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_balance_math CHECK ((entry_type = 'CREDIT' AND balance_after = balance_before + amount) OR (entry_type IN ('DEBIT', 'WITHDRAWAL', 'DISPUTE_CLAWBACK', 'REFUND_DEDUCTION') AND balance_after = balance_before - ABS(amount)));");

            // 4. Allow post-release PARTIAL_REFUND in escrow_transactions (where seller_released_amount = 0 and platform_fee_retained = 0)
            DB::statement('ALTER TABLE escrow_transactions DROP CONSTRAINT IF EXISTS chk_escrow_accounting_balance;');
            DB::statement("ALTER TABLE escrow_transactions ADD CONSTRAINT chk_escrow_accounting_balance CHECK (
                (transaction_type = 'HOLD' AND seller_released_amount = 0.00 AND buyer_refunded_amount = 0.00 AND platform_fee_retained = 0.00) OR
                (transaction_type = 'RELEASE' AND seller_released_amount = item_subtotal_amount AND buyer_refunded_amount = 0.00 AND platform_fee_retained = buyer_protection_fee_amount) OR
                (transaction_type = 'FULL_REFUND' AND buyer_refunded_amount = gross_amount AND seller_released_amount = 0.00 AND platform_fee_retained = 0.00) OR
                (transaction_type = 'PARTIAL_REFUND' AND buyer_refunded_amount > 0.00 AND seller_released_amount > 0.00 AND (buyer_refunded_amount + seller_released_amount = item_subtotal_amount) AND platform_fee_retained = buyer_protection_fee_amount) OR
                (transaction_type = 'PARTIAL_REFUND' AND buyer_refunded_amount > 0.00 AND buyer_refunded_amount <= gross_amount AND seller_released_amount = 0.00 AND platform_fee_retained = 0.00)
            );");
        } else {
            Schema::table('wallet_transactions', function (Blueprint $table) {
                $table->string('entry_type', 30)->default('CREDIT')->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS uq_wallet_transactions_order_credit;');

            DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS chk_wallet_tx_balance_math;');
            DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS chk_wallet_tx_amount_pos;');
            DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS chk_wallet_tx_entry_type;');

            DB::statement("ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_entry_type CHECK (entry_type IN ('CREDIT', 'DEBIT', 'WITHDRAWAL'));");
            DB::statement("ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_amount_pos CHECK ((entry_type = 'CREDIT' AND amount > 0.00) OR (entry_type IN ('DEBIT', 'WITHDRAWAL') AND amount <> 0.00));");
            DB::statement("ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_balance_math CHECK ((entry_type = 'CREDIT' AND balance_after = balance_before + amount) OR (entry_type IN ('DEBIT', 'WITHDRAWAL') AND balance_after = balance_before - ABS(amount)));");
            DB::statement('ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_bal_after CHECK (balance_after >= 0.00);');

            DB::statement('ALTER TABLE escrow_transactions DROP CONSTRAINT IF EXISTS chk_escrow_accounting_balance;');
            DB::statement("ALTER TABLE escrow_transactions ADD CONSTRAINT chk_escrow_accounting_balance CHECK (
                (transaction_type = 'HOLD' AND seller_released_amount = 0.00 AND buyer_refunded_amount = 0.00 AND platform_fee_retained = 0.00) OR
                (transaction_type = 'RELEASE' AND seller_released_amount = item_subtotal_amount AND buyer_refunded_amount = 0.00 AND platform_fee_retained = buyer_protection_fee_amount) OR
                (transaction_type = 'FULL_REFUND' AND buyer_refunded_amount = gross_amount AND seller_released_amount = 0.00 AND platform_fee_retained = 0.00) OR
                (transaction_type = 'PARTIAL_REFUND' AND buyer_refunded_amount > 0.00 AND seller_released_amount > 0.00 AND (buyer_refunded_amount + seller_released_amount = item_subtotal_amount) AND platform_fee_retained = buyer_protection_fee_amount)
            );");

            DB::statement('ALTER TABLE seller_profiles ADD CONSTRAINT chk_seller_wallet_non_negative CHECK (wallet_balance >= 0.00);');
        }
    }
};
