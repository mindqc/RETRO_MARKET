<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DisputeStatus;
use App\Enums\EscrowStatus;
use App\Enums\OrderStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Http\Controllers\Admin\Concerns\HandlesTimeFilter;
use App\Http\Controllers\Controller;
use App\Models\EscrowTransaction;
use App\Models\Order;
use App\Models\SellerProfile;
use App\Models\WalletTransaction;
use App\Services\Escrow\EscrowReleaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EscrowLedgerController extends Controller
{
    use HandlesTimeFilter;

    public function __construct(
        protected EscrowReleaseService $escrowReleaseService
    ) {}

    /**
     * Display Immutable Escrow & Wallet Ledger Explorer with Zero Drift Reconciliation (Screen A-ES-01).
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

        $sortDirection = $this->resolveSortDirection($request);
        $sqlDir = strtoupper($sortDirection);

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

            // Filter: Date range (date_from / date_to)
            $this->applyDateRangeFilter($walletQuery, $request, 'created_at');

            $walletTransactions = $walletQuery
                ->orderBy('created_at', $sortDirection)
                ->orderBy('id', $sortDirection)
                ->paginate(15)
                ->withQueryString();
        } else {
            $ordersQuery = Order::query()
                ->whereHas('escrowTransactions')
                ->with([
                    'buyer',
                    'seller',
                    'dispute',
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

            // Filter: Date range by latest escrow transaction timestamp of the order
            $latestEscrowTxExpr = '(SELECT MAX(et.created_at) FROM escrow_transactions et WHERE et.order_id = orders.id)';
            $this->applyRawDateRangeFilter($ordersQuery, $request, $latestEscrowTxExpr);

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
                    "{$latestEscrowTxExpr} {$sqlDir} NULLS LAST"
                )
                ->orderByRaw(
                    "(SELECT MAX(et.id) FROM escrow_transactions et WHERE et.order_id = orders.id) {$sqlDir} NULLS LAST"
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

                $orderStatusValue = $order->order_status instanceof OrderStatus
                    ? $order->order_status->value
                    : strtoupper((string) $order->order_status);
                $orderEscrowStatusValue = $order->escrow_status instanceof EscrowStatus
                    ? $order->escrow_status->value
                    : strtoupper((string) $order->escrow_status);
                $orderDisputeStatusValue = $order->dispute_status instanceof DisputeStatus
                    ? $order->dispute_status->value
                    : strtoupper((string) $order->dispute_status);
                $activeDisputeStatus = $order->dispute
                    ? ($order->dispute->status instanceof DisputeStatus
                        ? $order->dispute->status->value
                        : strtoupper((string) $order->dispute->status))
                    : null;

                $hasTerminalEscrowTx = $txs->contains(static function (EscrowTransaction $t): bool {
                    return in_array(
                        strtoupper((string) $t->transaction_type),
                        ['RELEASE', 'FULL_REFUND', 'PARTIAL_REFUND', 'REFUND'],
                        true
                    );
                });
                $hasOpenDispute = $orderDisputeStatusValue !== DisputeStatus::NONE->value
                    || $order->escrow_frozen_at !== null
                    || in_array($activeDisputeStatus, [DisputeStatus::OPEN->value, DisputeStatus::NEED_MORE_INFO->value], true);

                $canManualRelease = $orderStatusValue === OrderStatus::COMPLETED->value
                    && $orderEscrowStatusValue === EscrowStatus::HELD->value
                    && $latestType === 'HOLD'
                    && ! $hasTerminalEscrowTx
                    && ! $hasOpenDispute;

                $order->setAttribute('escrow_summary', [
                    'status' => $latestType,
                    'order_status' => $orderStatusValue,
                    'can_manual_release' => $canManualRelease,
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

    /**
     * Manually approve and release HELD Escrow funds for a COMPLETED order without open disputes.
     * Accessible to both Admin and Moderator.
     */
    public function release(Request $request, Order $order): RedirectResponse
    {
        $actor = $request->user();
        if (! $actor || (! $actor->isAdmin() && ! $actor->isModerator())) {
            abort(403, 'Bạn không có quyền duyệt giải ngân Escrow.');
        }

        $orderStatusValue = $order->order_status instanceof OrderStatus
            ? $order->order_status->value
            : strtoupper((string) $order->order_status);
        $escrowStatusValue = $order->escrow_status instanceof EscrowStatus
            ? $order->escrow_status->value
            : strtoupper((string) $order->escrow_status);
        $disputeStatusValue = $order->dispute_status instanceof DisputeStatus
            ? $order->dispute_status->value
            : strtoupper((string) $order->dispute_status);

        if ($orderStatusValue !== OrderStatus::COMPLETED->value) {
            return redirect()->back()->with('error', "Đơn #{$order->order_code} chưa ở trạng thái Hoàn thành nên chưa thể duyệt giải ngân.");
        }

        $hasTerminalEscrowTx = EscrowTransaction::where('order_id', $order->id)
            ->whereRaw("UPPER(CAST(transaction_type AS TEXT)) IN ('RELEASE', 'FULL_REFUND', 'PARTIAL_REFUND', 'REFUND')")
            ->exists();

        if ($escrowStatusValue !== EscrowStatus::HELD->value || $hasTerminalEscrowTx) {
            return redirect()->back()->with('error', "Đơn #{$order->order_code} không còn ở trạng thái Tạm giữ (HOLD) để giải ngân.");
        }

        $hasOpenDispute = $disputeStatusValue !== DisputeStatus::NONE->value
            || $order->escrow_frozen_at !== null
            || $order->dispute()
                ->whereIn('status', [DisputeStatus::OPEN->value, DisputeStatus::NEED_MORE_INFO->value])
                ->exists();

        if ($hasOpenDispute) {
            return redirect()->back()->with('error', "Đơn #{$order->order_code} đang có khiếu nại nên không thể duyệt giải ngân.");
        }

        $roleLabel = $actor->isAdmin() ? 'Admin' : 'Moderator';
        $actorName = trim((string) ($actor->display_name ?: $actor->full_name ?: $actor->email));

        try {
            $this->escrowReleaseService->releaseCompletedOrderEscrow(
                $order,
                $actor,
                "Duyệt giải ngân thủ công bởi {$roleLabel} {$actorName}"
            );

            return redirect()->back()->with('success', "Đã duyệt giải ngân thành công đơn #{$order->order_code} vào số dư ví khả dụng của người bán.");
        } catch (InvalidStateTransitionException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Không thể giải ngân đơn hàng lúc này: ' . $e->getMessage());
        }
    }
}
