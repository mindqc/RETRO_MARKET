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
        Schema::table('wallet_transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('wallet_transactions', 'bank_account_id')) {
                $table->foreignId('bank_account_id')
                    ->nullable()
                    ->after('escrow_transaction_id')
                    ->constrained('seller_bank_accounts')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('wallet_transactions', 'status')) {
                $table->string('status', 25)
                    ->default('COMPLETED')
                    ->after('entry_type');
            }
        });

        if (DB::getDriverName() === 'pgsql') {
            // Allow NULL order_id & escrow_transaction_id for standalone WITHDRAWAL ledger rows
            // while keeping PostgreSQL UNIQUE constraints intact for non-null order credits.
            DB::statement('ALTER TABLE wallet_transactions ALTER COLUMN order_id DROP NOT NULL;');
            DB::statement('ALTER TABLE wallet_transactions ALTER COLUMN escrow_transaction_id DROP NOT NULL;');

            // Relax & update immutable ledger CHECK constraints to support WITHDRAWAL & DEBIT entries
            DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS chk_wallet_tx_entry_type;');
            DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS chk_wallet_tx_amount_pos;');
            DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS chk_wallet_tx_balance_math;');
            DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS chk_wallet_tx_bal_after;');
            DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS chk_wallet_tx_status;');

            DB::statement("ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_entry_type CHECK (entry_type IN ('CREDIT', 'DEBIT', 'WITHDRAWAL'));");
            DB::statement("ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_amount_pos CHECK ((entry_type = 'CREDIT' AND amount > 0.00) OR (entry_type IN ('DEBIT', 'WITHDRAWAL') AND amount <> 0.00));");
            DB::statement("ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_balance_math CHECK ((entry_type = 'CREDIT' AND balance_after = balance_before + amount) OR (entry_type IN ('DEBIT', 'WITHDRAWAL') AND balance_after = balance_before - ABS(amount)));");
            DB::statement('ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_bal_after CHECK (balance_after >= 0.00);');
            DB::statement("ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_status CHECK (status IN ('PENDING', 'COMPLETED', 'FAILED'));");
        } else {
            Schema::table('wallet_transactions', function (Blueprint $table) {
                $table->unsignedBigInteger('order_id')->nullable()->change();
                $table->unsignedBigInteger('escrow_transaction_id')->nullable()->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS chk_wallet_tx_status;');
            DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS chk_wallet_tx_bal_after;');
            DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS chk_wallet_tx_balance_math;');
            DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS chk_wallet_tx_amount_pos;');
            DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS chk_wallet_tx_entry_type;');

            DB::statement("ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_entry_type CHECK (entry_type IN ('CREDIT'));");
            DB::statement('ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_amount_pos CHECK (amount > 0.00);');
            DB::statement('ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_balance_math CHECK (balance_after = balance_before + amount);');
        }

        Schema::table('wallet_transactions', function (Blueprint $table) {
            if (Schema::hasColumn('wallet_transactions', 'bank_account_id')) {
                $table->dropConstrainedForeignId('bank_account_id');
            }
            if (Schema::hasColumn('wallet_transactions', 'status')) {
                $table->dropColumn('status');
            }
        });
    }
};
