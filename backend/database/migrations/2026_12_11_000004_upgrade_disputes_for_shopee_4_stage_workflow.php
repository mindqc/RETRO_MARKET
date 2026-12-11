<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Upgrade disputes schema & constraints for the 4-stage Shopee-style return/refund workflow.
     */
    public function up(): void
    {
        if (Schema::hasTable('disputes')) {
            Schema::table('disputes', function (Blueprint $table) {
                if (! Schema::hasColumn('disputes', 'evidence_requested_from')) {
                    $table->string('evidence_requested_from', 20)->nullable()->after('status');
                }
                if (! Schema::hasColumn('disputes', 'evidence_request_note')) {
                    $table->text('evidence_request_note')->nullable()->after('evidence_requested_from');
                }
                if (! Schema::hasColumn('disputes', 'seller_offer_amount')) {
                    $table->decimal('seller_offer_amount', 15, 2)->nullable()->after('partial_refund_to_buyer');
                }
                if (! Schema::hasColumn('disputes', 'seller_offer_note')) {
                    $table->text('seller_offer_note')->nullable()->after('seller_offer_amount');
                }
                if (! Schema::hasColumn('disputes', 'return_tracking_code')) {
                    $table->string('return_tracking_code', 100)->nullable()->after('seller_offer_note');
                }
                if (! Schema::hasColumn('disputes', 'return_shipped_at')) {
                    $table->timestampTz('return_shipped_at')->nullable()->after('return_tracking_code');
                }
                if (! Schema::hasColumn('disputes', 'return_deadline_at')) {
                    $table->timestampTz('return_deadline_at')->nullable()->after('return_shipped_at');
                }
                if (! Schema::hasColumn('disputes', 'return_delivered_at')) {
                    $table->timestampTz('return_delivered_at')->nullable()->after('return_deadline_at');
                }
                if (! Schema::hasColumn('disputes', 'seller_dispute_deadline_at')) {
                    $table->timestampTz('seller_dispute_deadline_at')->nullable()->after('return_delivered_at');
                }
                if (! Schema::hasColumn('disputes', 'seller_counter_reason')) {
                    $table->text('seller_counter_reason')->nullable()->after('seller_dispute_deadline_at');
                }
                if (! Schema::hasColumn('disputes', 'seller_counter_video_url')) {
                    $table->string('seller_counter_video_url', 500)->nullable()->after('seller_counter_reason');
                }
            });
        }

        if (DB::getDriverName() === 'pgsql') {
            $allDisputeStatuses = "'OPEN', 'UNDER_REVIEW', 'NEED_MORE_INFO', 'NEED_MORE_EVIDENCE', 'INSTANT_REFUNDED', 'RETURN_APPROVED', 'PARTIAL_OFFERED', 'WAITING_FOR_RETURN', 'RETURNING', 'RETURN_DELIVERED', 'SELLER_DISPUTING', 'REFUNDED', 'COMPENSATED', 'REJECTED', 'CANCELLED', 'CLOSED', 'RESOLVED'";

            if (Schema::hasTable('disputes')) {
                DB::statement('ALTER TABLE disputes ALTER COLUMN status TYPE VARCHAR(40);');
                DB::statement('ALTER TABLE disputes ALTER COLUMN admin_verdict TYPE VARCHAR(50);');

                DB::statement('ALTER TABLE disputes DROP CONSTRAINT IF EXISTS chk_disputes_status;');
                DB::statement("ALTER TABLE disputes ADD CONSTRAINT chk_disputes_status CHECK (status IN ({$allDisputeStatuses}));");

                DB::statement('ALTER TABLE disputes DROP CONSTRAINT IF EXISTS chk_disputes_verdict;');
                DB::statement("ALTER TABLE disputes ADD CONSTRAINT chk_disputes_verdict CHECK (admin_verdict IS NULL OR admin_verdict IN (
                    'APPROVE_BUYER_REFUND', 'RELEASE_TO_SELLER', 'PARTIAL_REFUND',
                    'INSTANT_REFUND', 'RETURN_APPROVED', 'REJECT_DISPUTE',
                    'COMPENSATE_SELLER', 'KEEP_BUYER_REFUND',
                    'BUYER_ACCEPTED_PARTIAL', 'SELLER_ACCEPTED_FULL_REFUND',
                    'SELLER_CONFIRMED_RETURN', 'RETURN_EXPIRED_CANCELLED'
                ));");

                DB::statement('ALTER TABLE disputes DROP CONSTRAINT IF EXISTS chk_disputes_evidence_requested_from;');
                DB::statement("ALTER TABLE disputes ADD CONSTRAINT chk_disputes_evidence_requested_from CHECK (evidence_requested_from IS NULL OR evidence_requested_from IN ('BUYER', 'SELLER', 'BOTH'));");

                DB::statement("CREATE INDEX IF NOT EXISTS idx_disputes_return_expiry ON disputes(status, return_deadline_at ASC) WHERE status = 'WAITING_FOR_RETURN';");
            }

            if (Schema::hasTable('orders')) {
                DB::statement('ALTER TABLE orders ALTER COLUMN dispute_status TYPE VARCHAR(40);');
                DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_dispute_status;');
                DB::statement("ALTER TABLE orders ADD CONSTRAINT chk_orders_dispute_status CHECK (dispute_status IN ('NONE', {$allDisputeStatuses}));");
            }

            if (Schema::hasTable('dispute_evidences')) {
                DB::statement('ALTER TABLE dispute_evidences ALTER COLUMN evidence_type TYPE VARCHAR(40);');
                DB::statement('ALTER TABLE dispute_evidences DROP CONSTRAINT IF EXISTS chk_dispute_ev_role;');
                DB::statement("ALTER TABLE dispute_evidences ADD CONSTRAINT chk_dispute_ev_role CHECK (uploader_role IN ('BUYER', 'SELLER', 'SUPPORT', 'MODERATOR', 'ADMIN', 'SYSTEM'));");

                DB::statement('ALTER TABLE dispute_evidences DROP CONSTRAINT IF EXISTS chk_dispute_ev_type;');
                DB::statement("ALTER TABLE dispute_evidences ADD CONSTRAINT chk_dispute_ev_type CHECK (evidence_type IN (
                    'BUYER_PROOF', 'SELLER_COUNTER_PROOF', 'STAFF_REQUEST_NOTE',
                    'BUYER_ADDITIONAL_EVIDENCE', 'SELLER_ADDITIONAL_EVIDENCE',
                    'SELLER_OFFER', 'RETURN_SHIPPED', 'SELLER_RETURN_COUNTER',
                    'SELLER_COUNTER_DISPUTE', 'SYSTEM_LOG'
                ));");
            }

            if (Schema::hasTable('wallet_transactions')) {
                DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS chk_wallet_tx_entry_type;');
                DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS chk_wallet_tx_amount_pos;');
                DB::statement('ALTER TABLE wallet_transactions DROP CONSTRAINT IF EXISTS chk_wallet_tx_balance_math;');

                DB::statement("ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_entry_type CHECK (entry_type IN ('CREDIT', 'DISPUTE_COMPENSATION', 'DEBIT', 'WITHDRAWAL', 'DISPUTE_CLAWBACK', 'REFUND_DEDUCTION'));");
                DB::statement("ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_amount_pos CHECK ((entry_type IN ('CREDIT', 'DISPUTE_COMPENSATION') AND amount > 0.00) OR (entry_type IN ('DEBIT', 'WITHDRAWAL', 'DISPUTE_CLAWBACK', 'REFUND_DEDUCTION') AND amount <> 0.00));");
                DB::statement("ALTER TABLE wallet_transactions ADD CONSTRAINT chk_wallet_tx_balance_math CHECK ((entry_type IN ('CREDIT', 'DISPUTE_COMPENSATION') AND balance_after = balance_before + amount) OR (entry_type IN ('DEBIT', 'WITHDRAWAL', 'DISPUTE_CLAWBACK', 'REFUND_DEDUCTION') AND balance_after = balance_before - ABS(amount)));");
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS idx_disputes_return_expiry;');

            if (Schema::hasTable('disputes')) {
                DB::statement('ALTER TABLE disputes DROP CONSTRAINT IF EXISTS chk_disputes_evidence_requested_from;');
            }
        }

        if (Schema::hasTable('disputes')) {
            Schema::table('disputes', function (Blueprint $table) {
                $columns = [
                    'evidence_requested_from',
                    'evidence_request_note',
                    'seller_offer_amount',
                    'seller_offer_note',
                    'return_tracking_code',
                    'return_shipped_at',
                    'return_deadline_at',
                    'return_delivered_at',
                    'seller_dispute_deadline_at',
                    'seller_counter_reason',
                    'seller_counter_video_url',
                ];

                $existing = array_values(array_filter(
                    $columns,
                    static fn (string $col): bool => Schema::hasColumn('disputes', $col)
                ));

                if (! empty($existing)) {
                    $table->dropColumn($existing);
                }
            });
        }
    }
};
