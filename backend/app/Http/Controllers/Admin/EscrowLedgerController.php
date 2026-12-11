<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EscrowStatus;
use App\Http\Controllers\Controller;
use App\Models\EscrowTransaction;
use App\Models\Order;
use App\Models\SellerProfile;
use App\Models\WalletTransaction;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EscrowLedgerController extends Controller
{
    /**
     * Display Immutable Escrow & Wallet Ledger Explorer with Zero Drift Reconciliation (Screen A-ES-01).
     * STRICTLY READ-ONLY.
     */
    public function index(Request $request): View
    {
        // 1. Zero Ledger Drift Platform Reconciliation Totals
        $totalSellerWallet = (float) SellerProfile::sum('wallet_balance');
        $totalSellerEscrowHeld = (float) SellerProfile::sum('escrow_held_balance');
        $totalActiveOrdersHeld = (float) Order::where('escrow_status', EscrowStatus::HELD)->sum('item_subtotal');

        // Drift check between seller profile held balances and orders in HELD escrow
        $escrowDrift = abs(round($totalSellerEscrowHeld - $totalActiveOrdersHeld, 2));
        $isZeroDrift = ($escrowDrift === 0.00);

        // Platform Escrow Ledger Volume Statistics
        $ledgerStats = [
            'gross_volume' => (float) EscrowTransaction::sum('gross_amount'),
            'buyer_refunded' => (float) EscrowTransaction::sum('buyer_refunded_amount'),
            'seller_released' => (float) EscrowTransaction::sum('seller_released_amount'),
            'platform_fee_retained' => (float) EscrowTransaction::sum('platform_fee_retained'),
            'total_escrow_tx_count' => EscrowTransaction::count(),
            'total_escrow_orders_count' => Order::whereHas('escrowTransactions')->count(),
            'total_wallet_tx_count' => WalletTransaction::count(),
            'seller_wallet_total' => $totalSellerWallet,
            'seller_escrow_held_total' => $totalSellerEscrowHeld,
            'active_orders_held_total' => $totalActiveOrdersHeld,
            'escrow_drift' => $escrowDrift,
            'is_zero_drift' => $isZeroDrift,
        ];

        // 2. Tab Navigation: escrow (default) vs wallet
        $tab = $request->input('tab', 'escrow');

        $escrowOrders = null;
        $walletTransactions = null;

        if ($tab === 'wallet') {
            $walletQuery = WalletTransaction::query()
                ->with(['seller', 'order', 'escrowTransaction']);

            if ($entryType = $request->input('entry_type')) {
                if (strtoupper((string) $entryType) === 'DEBIT') {
                    $walletQuery->whereIn('entry_type', ['DEBIT', 'DISPUTE_CLAWBACK', 'REFUND_DEDUCTION']);
                } else {
                    $walletQuery->where('entry_type', $entryType);
                }
            }

            if ($search = $request->input('search')) {
                $walletQuery->where(function ($q) use ($search) {
                    $q->where('wallet_tx_code', 'ilike', "%{$search}%")
                        ->orWhereHas('order', fn ($oq) => $oq->where('order_code', 'ilike', "%{$search}%"))
                        ->orWhereHas('seller', fn ($sq) => $sq->where('display_name', 'ilike', "%{$search}%")->orWhere('email', 'ilike', "%{$search}%"));
                });
            }

            $walletTransactions = $walletQuery->orderByDesc('id')->paginate(15)->withQueryString();
        } else {
            $ordersQuery = Order::query()
                ->whereHas('escrowTransactions')
                ->with([
                    'buyer',
                    'seller',
                    'escrowTransactions' => fn ($q) => $q
                        ->with(['triggeredBy', 'walletTransaction'])
                        ->orderBy('created_at', 'asc')
                        ->orderBy('id', 'asc'),
                ]);

            if ($txType = strtoupper(trim((string) $request->input('transaction_type', '')))) {
                if ($txType === 'HOLD') {
                    $ordersQuery->whereRaw(
                        "NOT EXISTS (
                            SELECT 1
                            FROM escrow_transactions et
                            WHERE et.order_id = orders.id
                              AND UPPER(CAST(et.transaction_type AS TEXT)) IN ('RELEASE', 'FULL_REFUND', 'PARTIAL_REFUND', 'REFUND')
                        )"
                    );
                } elseif (in_array($txType, ['FULL_REFUND', 'REFUND'], true)) {
                    $ordersQuery->whereRaw(
                        "(SELECT UPPER(CAST(et.transaction_type AS TEXT))
                          FROM escrow_transactions et
                          WHERE et.order_id = orders.id
                          ORDER BY et.created_at DESC, et.id DESC
                          LIMIT 1) IN ('FULL_REFUND', 'REFUND')"
                    );
                } else {
                    $ordersQuery->whereRaw(
                        "(SELECT UPPER(CAST(et.transaction_type AS TEXT))
                          FROM escrow_transactions et
                          WHERE et.order_id = orders.id
                          ORDER BY et.created_at DESC, et.id DESC
                          LIMIT 1) = ?",
                        [$txType]
                    );
                }
            }

            if ($search = trim((string) $request->input('search', ''))) {
                $ordersQuery->where(function ($q) use ($search) {
                    $q->where('order_code', 'ilike', "%{$search}%")
                        ->orWhereHas('escrowTransactions', fn ($etq) => $etq->where('transaction_code', 'ilike', "%{$search}%"))
                        ->orWhereHas('buyer', fn ($bq) => $bq->where('display_name', 'ilike', "%{$search}%")->orWhere('email', 'ilike', "%{$search}%"))
                        ->orWhereHas('seller', fn ($sq) => $sq->where('display_name', 'ilike', "%{$search}%")->orWhere('email', 'ilike', "%{$search}%"));
                });
            }

            $escrowOrders = $ordersQuery
                ->orderByRaw(
                    "CASE
                        WHEN NOT EXISTS (
                            SELECT 1
                            FROM escrow_transactions et
                            WHERE et.order_id = orders.id
                              AND UPPER(CAST(et.transaction_type AS TEXT)) IN ('RELEASE', 'FULL_REFUND', 'PARTIAL_REFUND', 'REFUND')
                        ) THEN 0
                        ELSE 1
                    END ASC"
                )
                ->orderByRaw(
                    '(SELECT MAX(et.created_at) FROM escrow_transactions et WHERE et.order_id = orders.id) DESC NULLS LAST'
                )
                ->orderByRaw(
                    '(SELECT MAX(et.id) FROM escrow_transactions et WHERE et.order_id = orders.id) DESC NULLS LAST'
                )
                ->paginate(15)
                ->withQueryString();

            // Load any seller wallet DEBIT / DISPUTE_CLAWBACK adjustments linked to these orders
            $pageOrderIds = $escrowOrders->getCollection()->pluck('id')->all();
            $walletDebitsByOrder = empty($pageOrderIds)
                ? collect()
                : WalletTransaction::query()
                    ->whereIn('order_id', $pageOrderIds)
                    ->whereIn('entry_type', ['DEBIT', 'DISPUTE_CLAWBACK', 'REFUND_DEDUCTION'])
                    ->orderBy('created_at', 'asc')
                    ->orderBy('id', 'asc')
                    ->get()
                    ->groupBy('order_id');

            $escrowOrders->getCollection()->transform(function (Order $order) use ($walletDebitsByOrder): Order {
                $txs = $order->escrowTransactions;
                $latestTx = $txs->last();
                $holdTx = $txs->first(fn (EscrowTransaction $t) => strtoupper((string) $t->transaction_type) === 'HOLD');

                $latestType = strtoupper((string) ($latestTx?->transaction_type ?? 'HOLD'));
                if ($latestType === 'REFUND') {
                    $latestType = 'FULL_REFUND';
                }

                $grossAmount = (float) ((float) $order->total_amount > 0
                    ? $order->total_amount
                    : ($holdTx?->gross_amount ?? $latestTx?->gross_amount ?? 0));
                $sellerReleasedTotal = (float) $txs->sum(fn (EscrowTransaction $t) => (float) $t->seller_released_amount);
                $buyerRefundedTotal = (float) $txs->sum(fn (EscrowTransaction $t) => (float) $t->buyer_refunded_amount);
                $platformFeeTotal = (float) $txs->sum(fn (EscrowTransaction $t) => (float) $t->platform_fee_retained);
                $shippingFee = (float) ($order->shipping_fee ?? 0);

                $timeline = [];
                foreach ($txs as $tx) {
                    $type = strtoupper((string) $tx->transaction_type);
                    $timeline[] = [
                        'sort_ts' => $tx->created_at?->getTimestamp() ?? 0,
                        'sort_seq' => 0,
                        'sort_id' => (int) $tx->id,
                        'kind' => 'ESCROW',
                        'type' => $type,
                        'code' => (string) $tx->transaction_code,
                        'note' => (string) ($tx->note ?? ''),
                        'created_at' => $tx->created_at,
                        'gross_amount' => (float) $tx->gross_amount,
                        'item_subtotal_amount' => (float) $tx->item_subtotal_amount,
                        'buyer_protection_fee_amount' => (float) $tx->buyer_protection_fee_amount,
                        'seller_released_amount' => (float) $tx->seller_released_amount,
                        'buyer_refunded_amount' => (float) $tx->buyer_refunded_amount,
                        'platform_fee_retained' => (float) $tx->platform_fee_retained,
                        'shipping_fee' => $shippingFee,
                        'triggered_by' => $tx->triggeredBy?->display_name ?? $tx->triggeredBy?->full_name,
                    ];
                }

                foreach ($walletDebitsByOrder->get($order->id, collect()) as $wtx) {
                    $timeline[] = [
                        'sort_ts' => $wtx->created_at?->getTimestamp() ?? 0,
                        'sort_seq' => 1,
                        'sort_id' => (int) $wtx->id,
                        'kind' => 'WALLET_DEBIT',
                        'type' => 'WALLET_DEBIT',
                        'code' => (string) $wtx->wallet_tx_code,
                        'note' => (string) ($wtx->description ?: 'Cấn trừ số dư ví người bán do hoàn tiền sau giải ngân.'),
                        'created_at' => $wtx->created_at,
                        'amount' => abs((float) $wtx->amount),
                        'balance_before' => (float) $wtx->balance_before,
                        'balance_after' => (float) $wtx->balance_after,
                    ];
                }

                usort($timeline, static function (array $a, array $b): int {
                    return [$a['sort_ts'], $a['sort_seq'], $a['sort_id']]
                        <=> [$b['sort_ts'], $b['sort_seq'], $b['sort_id']];
                });

                $latestTimelineEvent = ! empty($timeline) ? $timeline[count($timeline) - 1] : null;
                $latestUpdatedAt = $latestTimelineEvent['created_at'] ?? $latestTx?->created_at ?? $order->updated_at;

                $order->setAttribute('escrow_summary', [
                    'status' => $latestType,
                    'latest_tx_code' => $latestTx?->transaction_code,
                    'gross_amount' => $grossAmount,
                    'seller_released_amount' => $sellerReleasedTotal,
                    'shipping_fee' => $shippingFee,
                    'buyer_refunded_amount' => $buyerRefundedTotal,
                    'platform_fee_retained' => $platformFeeTotal,
                    'updated_at' => $latestUpdatedAt,
                    'events_count' => count($timeline),
                    'timeline' => $timeline,
                ]);

                return $order;
            });
        }

        return view('admin.escrow.index', compact('tab', 'ledgerStats', 'escrowOrders', 'walletTransactions'));
    }
}
