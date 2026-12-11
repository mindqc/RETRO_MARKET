<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuctionStatus;
use App\Enums\DisputeStatus;
use App\Enums\EscrowStatus;
use App\Enums\OrderStatus;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\Auction;
use App\Models\AuctionBid;
use App\Models\AuditLog;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductModerationLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DashboardController extends Controller
{
    private const DASHBOARD_TIMEZONE = 'Asia/Ho_Chi_Minh';

    /**
     * Order statuses counted toward GMV (paid / confirmed / active / completed, excluding cancelled & refunded).
     *
     * @var string[]
     */
    private const GMV_ELIGIBLE_STATUSES = [
        OrderStatus::CONFIRMED->value,
        OrderStatus::PAID->value,
        OrderStatus::PREPARING->value,
        OrderStatus::SHIPPING->value,
        OrderStatus::SHIPPED->value,
        OrderStatus::DELIVERED->value,
        OrderStatus::COMPLETED->value,
    ];

    /**
     * Order statuses currently in processing (awaiting preparation or in delivery).
     *
     * @var string[]
     */
    private const PROCESSING_ORDER_STATUSES = [
        OrderStatus::CONFIRMED->value,
        OrderStatus::PAID->value,
        OrderStatus::PREPARING->value,
        OrderStatus::SHIPPING->value,
        OrderStatus::SHIPPED->value,
        OrderStatus::DELIVERED->value,
    ];

    /**
     * Operational audit log actions visible to non-admin internal staff (Moderator / Support).
     * Excludes admin login/logout, system configuration, and staff role mutations.
     *
     * @var string[]
     */
    private const STAFF_OPERATIONAL_AUDIT_ACTIONS = [
        'PRODUCT_APPROVED',
        'PRODUCT_REJECTED',
        'PRODUCT_HIDDEN',
        'PRODUCT_UNHIDDEN',
        'AUCTION_CANCELLED',
        'DISPUTE_ASSIGNED',
        'DISPUTE_REQUEST_MORE_INFO',
        'DISPUTE_RESOLVED',
        'ORDER_STATUS_UPDATED',
        'REPORT_RESOLVED',
    ];

    /**
     * Display the Admin / Staff Dashboard (Screen A-DB-01).
     */
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = Auth::guard('web')->user();
        $tz = self::DASHBOARD_TIMEZONE;
        $now = now($tz);

        // Normalize time range query param: 7d | 30d | all (default: 30d)
        $rawRange = strtolower(trim((string) $request->query('range', '30d')));
        $range = in_array($rawRange, ['7d', '30d', 'all'], true) ? $rawRange : '30d';

        $startDate = match ($range) {
            '7d' => $now->copy()->subDays(6)->startOfDay(),
            '30d' => $now->copy()->subDays(29)->startOfDay(),
            default => null,
        };

        $rangeLabel = match ($range) {
            '7d' => '7 ngày qua',
            '30d' => '30 ngày qua',
            default => 'Toàn thời gian',
        };

        // Strict RBAC check aligned with UserRole enum ('admin') and uppercase fallback ('ADMIN')
        $roleValue = $user->role instanceof \BackedEnum
            ? strtoupper((string) $user->role->value)
            : strtoupper((string) $user->role);
        $isAdmin = $user->role === UserRole::ADMIN || $roleValue === 'ADMIN';

        // 1. Action Queue (real-time snapshots for both Admin and Staff)
        $liveAuctionsCount = Auction::whereIn('status', [
            AuctionStatus::LIVE->value,
            AuctionStatus::ACTIVE->value,
        ])->count();

        $actionQueue = [
            'pending_products' => Product::where('status', ProductStatus::PENDING_REVIEW)->count(),
            'open_disputes' => Dispute::whereIn('status', [
                DisputeStatus::OPEN->value,
                DisputeStatus::NEED_MORE_INFO->value,
            ])->count(),
            'live_auctions' => $liveAuctionsCount,
        ];

        // 2. Order & Platform Quality Metrics (scoped by time range)
        $ordersQuery = Order::query();
        if ($startDate !== null) {
            $ordersQuery->where('created_at', '>=', $startDate);
        }

        $totalOrders = (clone $ordersQuery)->count();
        $completedOrders = (clone $ordersQuery)->where('order_status', OrderStatus::COMPLETED)->count();
        $processingOrders = (clone $ordersQuery)->whereIn('order_status', self::PROCESSING_ORDER_STATUSES)->count();
        $cancelledOrders = (clone $ordersQuery)->whereIn('order_status', [
            OrderStatus::CANCELLED->value,
            OrderStatus::REFUNDED->value,
            OrderStatus::REFUND_PENDING->value,
        ])->count();
        $disputedOrders = (clone $ordersQuery)
            ->where('dispute_status', '!=', DisputeStatus::NONE->value)
            ->count();

        $completionRate = $totalOrders > 0
            ? round(($completedOrders / $totalOrders) * 100, 1)
            : 0.0;
        $disputeRate = $totalOrders > 0
            ? round(($disputedOrders / $totalOrders) * 100, 1)
            : 0.0;

        $orderMetrics = [
            'total_orders' => $totalOrders,
            'completed_orders' => $completedOrders,
            'processing_orders' => $processingOrders,
            'cancelled_orders' => $cancelledOrders,
            'disputed_orders' => $disputedOrders,
            'completion_rate' => $completionRate,
            'dispute_rate' => $disputeRate,
        ];

        // 3. Auction & Growth Metrics (scoped by time range where applicable)
        $auctionsQuery = Auction::query();
        if ($startDate !== null) {
            $auctionsQuery->where('created_at', '>=', $startDate);
        }

        $totalAuctions = (clone $auctionsQuery)->count();
        $soldAuctions = (clone $auctionsQuery)
            ->where(function ($q) {
                $q->whereNotNull('winner_id')
                    ->orWhereHas('order');
            })
            ->count();
        $auctionConversionRate = $totalAuctions > 0
            ? round(($soldAuctions / $totalAuctions) * 100, 1)
            : 0.0;

        $bidsQuery = AuctionBid::query();
        if ($startDate !== null) {
            $bidsQuery->where('created_at', '>=', $startDate);
        }
        $totalBids = $bidsQuery->count();

        $totalUsers = User::count();
        $activeUsers = User::where('status', UserStatus::ACTIVE)->count();
        $newUsersInRange = $startDate !== null
            ? User::where('created_at', '>=', $startDate)->count()
            : $totalUsers;

        $growthMetrics = [
            'total_auctions' => $totalAuctions,
            'live_auctions' => $liveAuctionsCount,
            'sold_auctions' => $soldAuctions,
            'total_bids' => $totalBids,
            'auction_conversion_rate' => $auctionConversionRate,
            'active_users' => $activeUsers,
            'total_users' => $totalUsers,
            'new_users_in_range' => $newUsersInRange,
        ];

        // 4. Sensitive Financial Metrics, Charts & Recent Activities (Strictly RBAC-isolated)
        $financialMetrics = null;
        $revenueChartData = null;
        $moderatorChartData = null;

        if ($isAdmin) {
            $gmvQuery = (clone $ordersQuery)->whereIn('order_status', self::GMV_ELIGIBLE_STATUSES);
            $gmv = (float) (clone $gmvQuery)->sum('total_amount');
            $gmvOrderCount = (clone $gmvQuery)->count();

            // Platform Revenue = SUM(orders.buyer_protection_fee) on COMPLETED orders
            $completedRevenueQuery = (clone $ordersQuery)->where('order_status', OrderStatus::COMPLETED);
            $platformRevenue = (float) (clone $completedRevenueQuery)->sum('buyer_protection_fee');
            $completedRevenueCount = (clone $completedRevenueQuery)->count();

            // Current live escrow balance held across active orders
            $escrowHoldingQuery = Order::where('escrow_status', EscrowStatus::HELD);
            $escrowHolding = (float) (clone $escrowHoldingQuery)->sum('total_amount');
            $escrowHoldingCount = (clone $escrowHoldingQuery)->count();

            $aov = $gmvOrderCount > 0 ? round($gmv / $gmvOrderCount, 0) : 0.0;

            $financialMetrics = [
                'gmv' => $gmv,
                'gmv_orders_count' => $gmvOrderCount,
                'platform_revenue' => $platformRevenue,
                'completed_revenue_orders_count' => $completedRevenueCount,
                'escrow_holding' => $escrowHolding,
                'escrow_holding_count' => $escrowHoldingCount,
                'aov' => $aov,
            ];

            $revenueChartData = $this->buildAdminRevenueChartData($range, $startDate, $now, $tz);

            $recentActivities = AuditLog::with('actor')
                ->latest('id')
                ->limit(10)
                ->get();
        } else {
            // Moderator / Support: never compute or expose financialMetrics, revenueChartData, or IP addresses
            $moderatorChartData = $this->buildStaffOperationalChartData($range, $startDate, $now, $tz, $orderMetrics);

            $recentActivities = AuditLog::with('actor')
                ->select([
                    'id',
                    'actor_id',
                    'actor_role',
                    'action',
                    'target_type',
                    'target_id',
                    'reason',
                    'created_at',
                ])
                ->whereIn('action', self::STAFF_OPERATIONAL_AUDIT_ACTIONS)
                ->latest('id')
                ->limit(10)
                ->get();
        }

        return view('admin.dashboard', [
            'user' => $user,
            'isAdmin' => $isAdmin,
            'range' => $range,
            'rangeLabel' => $rangeLabel,
            'actionQueue' => $actionQueue,
            'financialMetrics' => $financialMetrics,
            'orderMetrics' => $orderMetrics,
            'growthMetrics' => $growthMetrics,
            'revenueChartData' => $revenueChartData,
            'moderatorChartData' => $moderatorChartData,
            'recentActivities' => $recentActivities,
            'serverTime' => $now->format('d/m/Y H:i:s T'),
        ]);
    }

    /**
     * Build Admin-only combo time-series chart (GMV, Platform Revenue, Order Count)
     * and Fixed-Price vs. Auction order source Doughnut breakdown.
     *
     * @return array<string, mixed>
     */
    private function buildAdminRevenueChartData(
        string $range,
        ?Carbon $startDate,
        Carbon $now,
        string $tz
    ): array {
        $ordersQuery = Order::query()->select([
            'id',
            'order_status',
            'order_source',
            'auction_id',
            'total_amount',
            'buyer_protection_fee',
            'created_at',
        ]);

        if ($startDate !== null) {
            $ordersQuery->where('created_at', '>=', $startDate);
        }

        $orders = $ordersQuery->orderBy('created_at')->get();

        [$buckets, $bucketMode] = $this->initializeTimeBuckets(
            $range,
            $startDate,
            $now,
            $tz,
            $orders->first()?->created_at
        );

        $gmvSeries = array_fill_keys(array_keys($buckets), 0.0);
        $revenueSeries = array_fill_keys(array_keys($buckets), 0.0);
        $orderCountSeries = array_fill_keys(array_keys($buckets), 0);

        $fixedPriceOrders = 0;
        $auctionOrders = 0;

        foreach ($orders as $order) {
            $status = $order->order_status instanceof OrderStatus
                ? $order->order_status->value
                : (string) $order->order_status;

            $isAuction = strtoupper((string) ($order->order_source ?? '')) === 'AUCTION'
                || ! empty($order->auction_id);

            if ($isAuction) {
                $auctionOrders++;
            } else {
                $fixedPriceOrders++;
            }

            if ($order->created_at === null) {
                continue;
            }

            $key = $this->formatBucketKey(
                Carbon::instance($order->created_at)->setTimezone($tz),
                $bucketMode
            );

            if (! array_key_exists($key, $buckets)) {
                continue;
            }

            $orderCountSeries[$key]++;

            if (in_array($status, self::GMV_ELIGIBLE_STATUSES, true)) {
                $gmvSeries[$key] += (float) $order->total_amount;
            }

            if ($status === OrderStatus::COMPLETED->value) {
                $revenueSeries[$key] += (float) $order->buyer_protection_fee;
            }
        }

        return [
            'labels' => array_values($buckets),
            'gmv' => array_map(static fn (float $v): float => round($v, 0), array_values($gmvSeries)),
            'platform_revenue' => array_map(static fn (float $v): float => round($v, 0), array_values($revenueSeries)),
            'order_counts' => array_values($orderCountSeries),
            'source_breakdown' => [
                'labels' => ['Mua ngay', 'Đấu giá'],
                'counts' => [$fixedPriceOrders, $auctionOrders],
            ],
        ];
    }

    /**
     * Build non-financial Staff operational charts:
     * Daily Orders & Moderated Products counts + Order Status Doughnut distribution.
     *
     * @param  array<string, int|float>  $orderMetrics
     * @return array<string, mixed>
     */
    private function buildStaffOperationalChartData(
        string $range,
        ?Carbon $startDate,
        Carbon $now,
        string $tz,
        array $orderMetrics
    ): array {
        $ordersQuery = Order::query()->select(['id', 'created_at']);
        $moderationQuery = ProductModerationLog::query()->select(['id', 'created_at']);

        if ($startDate !== null) {
            $ordersQuery->where('created_at', '>=', $startDate);
            $moderationQuery->where('created_at', '>=', $startDate);
        }

        $orders = $ordersQuery->orderBy('created_at')->get();
        $moderations = $moderationQuery->orderBy('created_at')->get();

        $earliestCandidates = array_filter([
            $orders->first()?->created_at,
            $moderations->first()?->created_at,
        ]);
        $earliestDate = null;
        foreach ($earliestCandidates as $candidate) {
            $c = Carbon::instance($candidate);
            if ($earliestDate === null || $c->lt($earliestDate)) {
                $earliestDate = $c;
            }
        }

        [$buckets, $bucketMode] = $this->initializeTimeBuckets(
            $range,
            $startDate,
            $now,
            $tz,
            $earliestDate
        );

        $orderCountSeries = array_fill_keys(array_keys($buckets), 0);
        $moderationCountSeries = array_fill_keys(array_keys($buckets), 0);

        foreach ($orders as $order) {
            if ($order->created_at === null) {
                continue;
            }
            $key = $this->formatBucketKey(
                Carbon::instance($order->created_at)->setTimezone($tz),
                $bucketMode
            );
            if (array_key_exists($key, $orderCountSeries)) {
                $orderCountSeries[$key]++;
            }
        }

        foreach ($moderations as $modLog) {
            if ($modLog->created_at === null) {
                continue;
            }
            $key = $this->formatBucketKey(
                Carbon::instance($modLog->created_at)->setTimezone($tz),
                $bucketMode
            );
            if (array_key_exists($key, $moderationCountSeries)) {
                $moderationCountSeries[$key]++;
            }
        }

        return [
            'labels' => array_values($buckets),
            'order_counts' => array_values($orderCountSeries),
            'moderation_counts' => array_values($moderationCountSeries),
            'status_breakdown' => [
                'labels' => ['Hoàn tất', 'Đang xử lý', 'Đã hủy', 'Khiếu nại'],
                'counts' => [
                    (int) ($orderMetrics['completed_orders'] ?? 0),
                    (int) ($orderMetrics['processing_orders'] ?? 0),
                    (int) ($orderMetrics['cancelled_orders'] ?? 0),
                    (int) ($orderMetrics['disputed_orders'] ?? 0),
                ],
            ],
        ];
    }

    /**
     * Generate contiguous daily or monthly chart buckets covering the active range.
     *
     * @return array{0: array<string, string>, 1: string}
     */
    private function initializeTimeBuckets(
        string $range,
        ?Carbon $startDate,
        Carbon $now,
        string $tz,
        mixed $earliestTimestamp
    ): array {
        $end = $now->copy()->setTimezone($tz)->startOfDay();

        if ($range === '7d' || $range === '30d') {
            $cursor = ($startDate ?? $end->copy()->subDays(29))->copy()->setTimezone($tz)->startOfDay();
            $buckets = [];
            while ($cursor->lte($end)) {
                $buckets[$cursor->format('Y-m-d')] = $cursor->format('d/m');
                $cursor->addDay();
            }

            return [$buckets, 'day'];
        }

        // All-time range: use daily buckets when span <= 45 days, otherwise monthly buckets
        $first = $earliestTimestamp !== null
            ? Carbon::instance($earliestTimestamp)->setTimezone($tz)->startOfDay()
            : $end->copy()->subDays(29);

        if ($first->gt($end)) {
            $first = $end->copy()->subDays(6);
        }

        $spanDays = (int) $first->diffInDays($end);
        if ($spanDays <= 45) {
            $cursor = $first->copy();
            $buckets = [];
            while ($cursor->lte($end)) {
                $buckets[$cursor->format('Y-m-d')] = $cursor->format('d/m');
                $cursor->addDay();
            }

            return [$buckets, 'day'];
        }

        $cursor = $first->copy()->startOfMonth();
        $endMonth = $end->copy()->startOfMonth();
        $buckets = [];
        while ($cursor->lte($endMonth)) {
            $buckets[$cursor->format('Y-m')] = $cursor->format('m/Y');
            $cursor->addMonth();
        }

        return [$buckets, 'month'];
    }

    private function formatBucketKey(Carbon $timestamp, string $mode): string
    {
        return $mode === 'month'
            ? $timestamp->format('Y-m')
            : $timestamp->format('Y-m-d');
    }
}
