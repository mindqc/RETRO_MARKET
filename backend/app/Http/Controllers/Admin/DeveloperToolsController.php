<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auction;
use App\Models\AuditLog;
use App\Services\Governance\PlatformConfigService;
use App\Services\Governance\SystemDevToolsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DeveloperToolsController extends Controller
{

    /**
     * Curated close-up clothing tag / craftsmanship detail photos for label_image_url.
     *
     * @var array<int, string>
     */
    private const SAMPLE_LABEL_IMAGES = [
        'https://images.unsplash.com/photo-1558769132-cb1aea458c5e?auto=format&fit=crop&w=900&q=80',
        'https://images.unsplash.com/photo-1523381210434-271e8be1f52b?auto=format&fit=crop&w=900&q=80',
        'https://images.unsplash.com/photo-1489987707025-afc232f7ea0f?auto=format&fit=crop&w=900&q=80',
    ];

    /**
     * Curated real-world verification proof photos for verification_image_url.
     *
     * @var array<int, string>
     */
    private const SAMPLE_VERIFICATION_IMAGES = [
        'https://images.unsplash.com/photo-1556905055-8f358a7a47b2?auto=format&fit=crop&w=900&q=80',
        'https://images.unsplash.com/photo-1490481651871-ab68de25d43d?auto=format&fit=crop&w=900&q=80',
        'https://images.unsplash.com/photo-1512436991641-6745cdb1723f?auto=format&fit=crop&w=900&q=80',
    ];

    private const UNLOCK_SESSION_KEY = 'dev_tools_unlocked';

    public function __construct(
        protected SystemDevToolsService $devToolsService,
        protected PlatformConfigService $configService
    ) {}

    /**
     * Check Dual-Gate Security (Strict ADMIN Role + DEMO_MODE=true).
     */
    protected function ensureDualGate(Request $request): void
    {
        $user = $request->user();
        $roleValue = $user?->role instanceof \BackedEnum
            ? strtoupper((string) $user->role->value)
            : strtoupper((string) ($user?->role ?? ''));

        if (! $user || $roleValue !== 'ADMIN') {
            abort(403, 'Chỉ Quản trị viên cấp cao (Admin) mới có quyền truy cập và thao tác trên Công cụ chạy thử.');
        }

        if (! config('retromarket.demo_mode', false)) {
            abort(403, 'Công cụ Developer Tools chỉ khả dụng khi hệ thống chạy ở chế độ DEMO_MODE=true (ADR-05).');
        }
    }

    /**
     * Verify provided PIN against configured ADMIN_SECURITY_PIN in constant time.
     */
    protected function verifySecurityPin(?string $providedPin): bool
    {
        $expectedPin = (string) env('ADMIN_SECURITY_PIN', '123456');
        $cleanPin = trim((string) ($providedPin ?? ''));

        return $cleanPin !== '' && hash_equals($expectedPin, $cleanPin);
    }

    /**
     * Determine whether Dev Tools is currently unlocked in this admin session.
     */
    protected function isDevToolsUnlocked(Request $request): bool
    {
        return $request->session()->get(self::UNLOCK_SESSION_KEY) === true;
    }

    /**
     * Protect all POST actions inside Dev Demo against direct URL bypass when locked.
     */
    protected function ensureUnlockedOrPin(Request $request): ?RedirectResponse
    {
        if ($this->isDevToolsUnlocked($request)) {
            return null;
        }

        if ($this->verifySecurityPin($request->input('pin'))) {
            $request->session()->put(self::UNLOCK_SESSION_KEY, true);

            return null;
        }

        return redirect()->route('admin.dev_tools.index')
            ->with('error', 'Vui lòng xác thực mã PIN để mở khóa Công cụ chạy thử trước khi thao tác.');
    }

    /**
     * Verify Admin security PIN and unlock Dev Demo for the current session.
     */
    public function unlock(Request $request): RedirectResponse
    {
        $this->ensureDualGate($request);

        if (! $this->verifySecurityPin($request->input('pin'))) {
            return redirect()->route('admin.dev_tools.index')
                ->with('error', 'Mã PIN không chính xác.');
        }

        $request->session()->put(self::UNLOCK_SESSION_KEY, true);

        return redirect()->route('admin.dev_tools.index')
            ->with('success', 'Đã mở khóa Công cụ chạy thử.');
    }

    /**
     * Re-lock Dev Demo access in the current session.
     */
    public function lock(Request $request): RedirectResponse
    {
        $this->ensureDualGate($request);

        $request->session()->forget(self::UNLOCK_SESSION_KEY);

        return redirect()->route('admin.dev_tools.index')
            ->with('success', 'Đã khóa lại Công cụ chạy thử.');
    }

    /**
     * Display Developer Tools & Manual Job Triggers (Screen A-DT-01).
     */
    public function index(Request $request): View
    {
        $this->ensureDualGate($request);

        $isUnlocked = $this->isDevToolsUnlocked($request);
        if (! $isUnlocked) {
            return view('admin.dev_tools.index', [
                'isUnlocked' => false,
                'jobs' => [],
                'demoTimers' => [],
                'recentTriggers' => collect(),
            ]);
        }

        $jobs = [
            'OPEN_SCHEDULED_AUCTIONS' => [
                'name' => '1. Open Scheduled Auctions Job',
                'description' => 'Quét các phiên đấu giá SCHEDULED có starts_at <= hiện tại để chuyển sang LIVE.',
                'target' => 'OpenScheduledAuctionsJob / AuctionLifecycleService',
                'badge' => 'Auctions',
            ],
            'CLOSE_EXPIRED_AUCTIONS' => [
                'name' => '2. Close Expired Auctions Job',
                'description' => 'Quét các phiên đấu giá LIVE có ends_at <= hiện tại để chuyển sang COMPLETED (hoặc NO_BIDS) và tạo đơn hàng cho người thắng.',
                'target' => 'CloseExpiredAuctionsJob / AuctionLifecycleService',
                'badge' => 'Auctions',
            ],
            'EXPIRE_UNPAID_ORDERS' => [
                'name' => '3. Expire Unpaid Auction Orders Job',
                'description' => 'Hủy đơn hàng đấu giá quá hạn thanh toán (5 phút Demo / 30 phút Prod), đánh dấu WINNER_DEFAULTED và áp dụng chế tài.',
                'target' => 'ExpireUnpaidAuctionOrdersJob / OrderExpirationService',
                'badge' => 'Orders',
            ],
            'AUTO_COMPLETE_DELIVERED_ORDERS' => [
                'name' => '4. Auto Complete Delivered Orders Job',
                'description' => 'Quét các đơn hàng DELIVERED quá hạn giải ngân (2 phút Demo / 24h Prod) không có tranh chấp để chuyển sang COMPLETED và giải ngân ký quỹ.',
                'target' => 'AutoCompleteDeliveredOrdersJob / EscrowReleaseService',
                'badge' => 'Escrow',
            ],
            'RUN_ALL_LIFECYCLE_JOBS' => [
                'name' => '⚡ Chạy Toàn bộ 4 Chu trình Vòng đời (Run All Lifecycle Jobs)',
                'description' => 'Thực thi tuần tự cả 4 tác vụ trên trong một lệnh duy nhất theo đúng luồng nghiệp vụ end-to-end.',
                'target' => 'SystemDevToolsService::RUN_ALL_LIFECYCLE_JOBS',
                'badge' => 'Batch Orchestration',
            ],
        ];

        $demoTimers = [
            'demo_mode' => config('retromarket.demo_mode', false),
            'auction_payment_demo' => $this->configService->get('auction_payment_window_demo_sec', 300),
            'auction_payment_prod' => $this->configService->get('auction_payment_window_production_sec', 1800),
            'auto_complete_demo' => $this->configService->get('auto_complete_window_demo_sec', 120),
            'auto_complete_prod' => $this->configService->get('auto_complete_window_production_sec', 86400),
            'anti_sniping_demo' => $this->configService->get('anti_sniping_trigger_window_demo_sec', 10),
            'anti_sniping_prod' => $this->configService->get('anti_sniping_trigger_window_production_sec', 120),
        ];

        // Recent manual triggers
        $recentTriggers = AuditLog::whereIn('action', [
                'DEVTOOLS_MANUAL_JOB_TRIGGER',
                'DEVTOOLS_RESET_APP_DATA',
                'DEVTOOLS_SEED_PENDING_PRODUCTS',
                'DEVTOOLS_REOPEN_AUCTIONS',
                'DEVTOOLS_FAST_FORWARD_AUCTIONS',
            ])
            ->with('actor')
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        return view('admin.dev_tools.index', compact('isUnlocked', 'jobs', 'demoTimers', 'recentTriggers'));
    }

    /**
     * Trigger a background job manually (Admin only + PIN unlocked in DEMO_MODE=true).
     */
    public function trigger(Request $request): RedirectResponse
    {
        $this->ensureDualGate($request);
        if ($blocked = $this->ensureUnlockedOrPin($request)) {
            return $blocked;
        }

        $validated = $request->validate([
            'action_key' => 'required|string|in:OPEN_SCHEDULED_AUCTIONS,CLOSE_EXPIRED_AUCTIONS,EXPIRE_UNPAID_ORDERS,AUTO_COMPLETE_DELIVERED_ORDERS,RUN_ALL_LIFECYCLE_JOBS',
        ]);

        try {
            $result = $this->devToolsService->triggerJobAction(
                $request->user(),
                $validated['action_key']
            );

            return redirect()->route('admin.dev_tools.index')
                ->with('success', "Đã kích hoạt thủ công tác vụ [{$validated['action_key']}] thành công. Kết quả đã được ghi vào Audit Logs.")
                ->with('job_result', $result);
        } catch (\Exception $e) {
            return redirect()->route('admin.dev_tools.index')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Restore sample AUCTION listings to LIVE (-5m starts_at, +30m ends_at) with 0 bids while preserving FIXED_PRICE products.
     */
    public function resetAppData(Request $request): RedirectResponse
    {
        $this->ensureDualGate($request);
        if ($blocked = $this->ensureUnlockedOrPin($request)) {
            return $blocked;
        }

        try {
            if (!Schema::hasTable('products') || !Schema::hasTable('auctions')) {
                return redirect()->route('admin.dev_tools.index')
                    ->with('error', 'Không tìm thấy bảng products hoặc auctions trong cơ sở dữ liệu.');
            }

            $now = now(Auction::AUCTION_TIMEZONE);
            $nowIso = $now->toIso8601String();
            $startsAt = $now->copy()->subMinutes(5);
            $startsAtIso = $startsAt->toIso8601String();
            $endsAt = $now->copy()->addMinutes(30);
            $endsAtIso = $endsAt->toIso8601String();

            $productColumns = Schema::getColumnListing('products');
            $auctionColumns = Schema::getColumnListing('auctions');

            $createdAuctionProductsCount = 0;
            $updatedProductsCount = 0;
            $restoredAuctionsCount = 0;
            $clearedBidsCount = 0;

            DB::transaction(function () use (
                $request,
                $now,
                $nowIso,
                $startsAtIso,
                $endsAtIso,
                $productColumns,
                $auctionColumns,
                &$createdAuctionProductsCount,
                &$updatedProductsCount,
                &$restoredAuctionsCount,
                &$clearedBidsCount
            ): void {
                $hasListingType = in_array('listing_type', $productColumns, true);
                $hasProductDeletedAt = in_array('deleted_at', $productColumns, true);
                $hasProductPrice = in_array('price', $productColumns, true);
                $hasProductSellerId = in_array('seller_id', $productColumns, true);
                $hasProductUserId = in_array('user_id', $productColumns, true);

                $fetchAuctionProducts = static function () use (
                    $hasListingType,
                    $hasProductDeletedAt,
                    $hasProductPrice,
                    $hasProductSellerId,
                    $hasProductUserId
                ) {
                    $selectCols = ['id'];
                    if ($hasProductPrice) {
                        $selectCols[] = 'price';
                    }
                    if ($hasProductSellerId) {
                        $selectCols[] = 'seller_id';
                    }
                    if ($hasProductUserId) {
                        $selectCols[] = 'user_id';
                    }

                    $query = DB::table('products');
                    if ($hasListingType) {
                        $query->where('listing_type', 'AUCTION');
                    }
                    if ($hasProductDeletedAt) {
                        $query->whereNull('deleted_at');
                    }

                    return $query->orderBy('id')->get($selectCols);
                };

                $auctionProducts = $fetchAuctionProducts();

                // Ensure at least 3 sample AUCTION products exist
                if ($auctionProducts->count() < 3) {
                    $needed = 3 - $auctionProducts->count();
                    $sampleTemplates = [
                        [
                            'title' => 'Đồng hồ Cơ Vintage Seiko 5 Mặt Kem Cổ Điển',
                            'listing_type' => 'AUCTION',
                            'price' => 650000,
                            'condition' => 'LIKE_NEW',
                            'status' => 'APPROVED',
                            'defect_info' => 'Mặt kính có vết xước lông mèo rất nhỏ, máy cơ tự động chạy chuẩn giờ.',
                            'image_url' => 'https://images.unsplash.com/photo-1524592094714-0f0654e20314?auto=format&fit=crop&w=900&q=80',
                            'label_image_url' => self::SAMPLE_LABEL_IMAGES[0],
                            'verification_image_url' => self::SAMPLE_VERIFICATION_IMAGES[0],
                            'authenticity_committed' => true,
                        ],
                        [
                            'title' => 'Áo khoác Da Biker Retro Thập Niên 90 Form Rộng',
                            'listing_type' => 'AUCTION',
                            'price' => 890000,
                            'condition' => 'GOOD',
                            'status' => 'APPROVED',
                            'defect_info' => 'Da mềm tự nhiên có nếp gấp nhẹ ở khuỷu tay, khóa kéo kim loại còn chắc chắn.',
                            'image_url' => 'https://images.unsplash.com/photo-1551028719-00167b16eac5?auto=format&fit=crop&w=900&q=80',
                            'label_image_url' => self::SAMPLE_LABEL_IMAGES[1],
                            'verification_image_url' => self::SAMPLE_VERIFICATION_IMAGES[1],
                            'authenticity_committed' => true,
                        ],
                        [
                            'title' => 'Máy ảnh Film SLR Canon AE-1 Cổ Điển Kèm Lens 50mm',
                            'listing_type' => 'AUCTION',
                            'price' => 1250000,
                            'condition' => 'GOOD',
                            'status' => 'APPROVED',
                            'defect_info' => 'Ngoại hình đẹp sưu tầm, đo sáng hoạt động tốt, ống kính sạch trong.',
                            'image_url' => 'https://images.unsplash.com/photo-1526170375885-4d8ecf77b99f?auto=format&fit=crop&w=900&q=80',
                            'label_image_url' => self::SAMPLE_LABEL_IMAGES[2],
                            'verification_image_url' => self::SAMPLE_VERIFICATION_IMAGES[2],
                            'authenticity_committed' => true,
                        ],
                    ];

                    $createdAuctionProductsCount = $this->insertSampleProducts(
                        $request,
                        array_slice($sampleTemplates, 0, $needed)
                    );

                    $auctionProducts = $fetchAuctionProducts();
                }

                if ($auctionProducts->isEmpty()) {
                    return;
                }

                $auctionProductIds = $auctionProducts->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->values()
                    ->all();

                // Ensure all AUCTION products match public listing/visibility conditions
                $productCandidate = [
                    'listing_type' => 'AUCTION',
                    'status' => 'APPROVED',
                    'quantity' => 1,
                    'available_quantity' => 1,
                    'total_quantity' => 1,
                    'stock_quantity' => 1,
                    'is_active' => true,
                    'is_hidden' => false,
                    'is_visible' => true,
                    'approved_at' => $nowIso,
                    'updated_at' => $nowIso,
                ];
                $productUpdate = array_intersect_key($productCandidate, array_flip($productColumns));
                if (!empty($productUpdate)) {
                    $updatedProductsCount = DB::table('products')
                        ->whereIn('id', $auctionProductIds)
                        ->update($productUpdate);
                }

                $hasAuctionProductId = in_array('product_id', $auctionColumns, true);
                $hasAuctionStatus = in_array('status', $auctionColumns, true);
                $hasStartingPrice = in_array('starting_price', $auctionColumns, true);
                $hasMinBidIncrement = in_array('min_bid_increment', $auctionColumns, true);
                $defaultSellerId = $this->resolveDemoSellerId($request);

                // Pick only the latest auction (MAX(id)) per product_id to satisfy uq_auctions_active_product
                $latestAuctionIdByProduct = [];
                if ($hasAuctionProductId) {
                    $latestAuctionIdByProduct = DB::table('auctions')
                        ->selectRaw('product_id, MAX(id) as latest_id')
                        ->whereIn('product_id', $auctionProductIds)
                        ->groupBy('product_id')
                        ->pluck('latest_id', 'product_id')
                        ->map(static fn ($id): int => (int) $id)
                        ->all();
                }

                $existingLatestIds = array_values($latestAuctionIdByProduct);
                $existingLatestMap = [];
                if (!empty($existingLatestIds)) {
                    $selectAuctionCols = ['id'];
                    if ($hasStartingPrice) {
                        $selectAuctionCols[] = 'starting_price';
                    }
                    if ($hasMinBidIncrement) {
                        $selectAuctionCols[] = 'min_bid_increment';
                    }
                    $existingLatestMap = DB::table('auctions')
                        ->whereIn('id', $existingLatestIds)
                        ->get($selectAuctionCols)
                        ->keyBy('id')
                        ->all();
                }

                $restoredAuctionIds = [];

                foreach ($auctionProducts as $product) {
                    $productId = (int) $product->id;
                    $productPrice = $hasProductPrice ? (float) ($product->price ?? 0) : 0.0;
                    $latestAuctionId = $latestAuctionIdByProduct[$productId] ?? null;

                    if ($latestAuctionId !== null) {
                        // Mark older auctions for this product as ENDED before activating the latest one
                        if ($hasAuctionProductId && $hasAuctionStatus) {
                            $olderCandidate = [
                                'status' => 'ENDED',
                                'closed_at' => $nowIso,
                                'updated_at' => $nowIso,
                            ];
                            $olderPayload = array_intersect_key($olderCandidate, array_flip($auctionColumns));
                            if (!empty($olderPayload)) {
                                DB::table('auctions')
                                    ->where('product_id', $productId)
                                    ->where('id', '!=', $latestAuctionId)
                                    ->update($olderPayload);
                            }
                        }

                        $latestAuction = $existingLatestMap[$latestAuctionId] ?? null;
                        $resolvedStartingPrice = ($hasStartingPrice && $latestAuction !== null)
                            ? (float) ($latestAuction->starting_price ?? 0)
                            : 0.0;
                        if ($resolvedStartingPrice <= 0) {
                            $resolvedStartingPrice = $productPrice > 0 ? $productPrice : 250000.0;
                        }

                        $resolvedIncrement = ($hasMinBidIncrement && $latestAuction !== null)
                            ? (float) ($latestAuction->min_bid_increment ?? 0)
                            : 0.0;
                        if ($resolvedIncrement <= 0) {
                            $resolvedIncrement = 20000.0;
                        }

                        $auctionCandidate = [
                            'starting_price' => $resolvedStartingPrice,
                            'current_highest_bid' => $resolvedStartingPrice,
                            'current_price' => $resolvedStartingPrice,
                            'min_bid_increment' => $resolvedIncrement,
                            'status' => 'LIVE',
                            'auction_starts_at' => $startsAtIso,
                            'auction_ends_at' => $endsAtIso,
                            'starts_at' => $startsAtIso,
                            'ends_at' => $endsAtIso,
                            'leading_bidder_id' => null,
                            'highest_bidder_id' => null,
                            'winner_id' => null,
                            'winning_bid_id' => null,
                            'highest_bid_id' => null,
                            'bid_count' => 0,
                            'total_bids' => 0,
                            'extended_count' => 0,
                            'extension_count' => 0,
                            'last_extended_at' => null,
                            'closed_early_by_seller' => false,
                            'cancel_reason' => null,
                            'ended_at' => null,
                            'closed_at' => null,
                            'deleted_at' => null,
                            'updated_at' => $nowIso,
                        ];

                        $auctionUpdate = array_intersect_key($auctionCandidate, array_flip($auctionColumns));
                        if (!empty($auctionUpdate)) {
                            DB::table('auctions')
                                ->where('id', $latestAuctionId)
                                ->update($auctionUpdate);
                        }

                        $restoredAuctionIds[] = $latestAuctionId;
                        $restoredAuctionsCount++;
                    } else {
                        // Create a fresh LIVE auction if this AUCTION product has no auction record yet
                        $resolvedStartingPrice = $productPrice > 0 ? $productPrice : 250000.0;
                        $sellerId = (int) (($hasProductSellerId ? ($product->seller_id ?? null) : null)
                            ?? ($hasProductUserId ? ($product->user_id ?? null) : null)
                            ?? $defaultSellerId);

                        $newAuctionCandidate = [
                            'auction_code' => 'AUC-' . $now->format('Y') . '-' . strtoupper(Str::random(8)),
                            'product_id' => $productId,
                            'seller_id' => $sellerId,
                            'starting_price' => $resolvedStartingPrice,
                            'current_highest_bid' => $resolvedStartingPrice,
                            'current_price' => $resolvedStartingPrice,
                            'min_bid_increment' => 20000.0,
                            'min_increment' => 20000.0,
                            'bid_step' => 20000.0,
                            'step_price' => 20000.0,
                            'status' => 'LIVE',
                            'auction_starts_at' => $startsAtIso,
                            'auction_ends_at' => $endsAtIso,
                            'starts_at' => $startsAtIso,
                            'ends_at' => $endsAtIso,
                            'leading_bidder_id' => null,
                            'highest_bidder_id' => null,
                            'winner_id' => null,
                            'winning_bid_id' => null,
                            'highest_bid_id' => null,
                            'bid_count' => 0,
                            'watch_count' => 0,
                            'total_bids' => 0,
                            'extended_count' => 0,
                            'extension_count' => 0,
                            'last_extended_at' => null,
                            'closed_early_by_seller' => false,
                            'cancel_reason' => null,
                            'closed_at' => null,
                            'created_at' => $nowIso,
                            'updated_at' => $nowIso,
                        ];

                        $newAuctionPayload = array_intersect_key($newAuctionCandidate, array_flip($auctionColumns));
                        if (!empty($newAuctionPayload)) {
                            $newAuctionId = (int) DB::table('auctions')->insertGetId($newAuctionPayload);
                            $restoredAuctionIds[] = $newAuctionId;
                            $restoredAuctionsCount++;
                        }
                    }
                }

                // Clear old bids on all restored auctions so every auction starts cleanly at 0 bids
                if (!empty($restoredAuctionIds)) {
                    foreach (['auction_bids', 'bids'] as $bidTable) {
                        if (!Schema::hasTable($bidTable)) {
                            continue;
                        }
                        $bidColumns = Schema::getColumnListing($bidTable);
                        if (in_array('auction_id', $bidColumns, true)) {
                            $clearedBidsCount += DB::table($bidTable)
                                ->whereIn('auction_id', $restoredAuctionIds)
                                ->delete();
                        }
                    }
                }
            });

            $this->recordDevToolsAudit(
                $request,
                'DEVTOOLS_RESET_APP_DATA',
                [
                    'action_key' => 'RESET_APP_DATA',
                    'restored_auctions' => $restoredAuctionsCount,
                    'created_auction_products' => $createdAuctionProductsCount,
                    'products_updated' => $updatedProductsCount,
                    'cleared_bids' => $clearedBidsCount,
                    'starts_at' => $startsAtIso,
                    'ends_at' => $endsAtIso,
                ],
                'Khôi phục dữ liệu đấu giá mẫu'
            );

            return redirect()->route('admin.dev_tools.index')
                ->with('success', "Đã khôi phục {$restoredAuctionsCount} phiên đấu giá mẫu về trạng thái Đang diễn ra (30 phút). Các sản phẩm Mua ngay hiện có được giữ nguyên.")
                ->with('job_result', [
                    'restored_auctions' => $restoredAuctionsCount,
                    'created_auction_products' => $createdAuctionProductsCount,
                    'cleared_bids' => $clearedBidsCount,
                ]);
        } catch (\Throwable $e) {
            return redirect()->route('admin.dev_tools.index')
                ->with('error', 'Không thể khôi phục dữ liệu đấu giá mẫu: ' . $e->getMessage());
        }
    }

    /**
     * Reopen and extend sample auctions by 2 hours without deleting other data.
     */
    public function reopenAuctions(Request $request): RedirectResponse
    {
        $this->ensureDualGate($request);
        if ($blocked = $this->ensureUnlockedOrPin($request)) {
            return $blocked;
        }

        try {
            if (!Schema::hasTable('auctions')) {
                return redirect()->route('admin.dev_tools.index')
                    ->with('error', 'Không tìm thấy bảng auctions trong cơ sở dữ liệu.');
            }

            $now = now();
            $endsAt = $now->copy()->addHours(2);
            $auctionColumns = Schema::getColumnListing('auctions');

            $reopenedCount = 0;
            $updatedProductsCount = 0;

            DB::transaction(function () use ($now, $endsAt, $auctionColumns, &$reopenedCount, &$updatedProductsCount): void {
                $hasProductId = in_array('product_id', $auctionColumns, true);
                $hasStatus = in_array('status', $auctionColumns, true);

                if ($hasProductId) {
                    $activeByProduct = [];
                    if ($hasStatus) {
                        $activeByProduct = DB::table('auctions')
                            ->selectRaw('product_id, MAX(id) as latest_id')
                            ->whereNotNull('product_id')
                            ->whereIn('status', ['LIVE', 'SCHEDULED'])
                            ->groupBy('product_id')
                            ->pluck('latest_id', 'product_id')
                            ->all();
                    }

                    $activeProductIds = array_keys($activeByProduct);

                    $inactiveLatestIds = DB::table('auctions')
                        ->selectRaw('MAX(id) as latest_id')
                        ->whereNotNull('product_id')
                        ->when(!empty($activeProductIds), static function ($query) use ($activeProductIds): void {
                            $query->whereNotIn('product_id', $activeProductIds);
                        })
                        ->groupBy('product_id')
                        ->pluck('latest_id')
                        ->all();

                    $auctionIds = array_values(array_unique(array_map(
                        static fn ($id): int => (int) $id,
                        array_merge(array_values($activeByProduct), $inactiveLatestIds)
                    )));
                } else {
                    $latestId = DB::table('auctions')->max('id');
                    $auctionIds = $latestId ? [(int) $latestId] : [];
                }

                if (empty($auctionIds)) {
                    return;
                }

                $hasStartingPrice = in_array('starting_price', $auctionColumns, true);
                $hasCurrentPrice = in_array('current_price', $auctionColumns, true);

                $selectColumns = ['id'];
                if ($hasProductId) {
                    $selectColumns[] = 'product_id';
                }
                if ($hasStartingPrice) {
                    $selectColumns[] = 'starting_price';
                }
                if ($hasCurrentPrice) {
                    $selectColumns[] = 'current_price';
                }

                $auctions = DB::table('auctions')
                    ->whereIn('id', $auctionIds)
                    ->get($selectColumns);

                $productIds = $hasProductId
                    ? $auctions->pluck('product_id')->filter(static fn ($id): bool => $id !== null)->unique()->values()->all()
                    : [];

                $productPrices = [];
                if (Schema::hasTable('products') && !empty($productIds)) {
                    $productColumns = Schema::getColumnListing('products');
                    if (in_array('price', $productColumns, true)) {
                        $productPrices = DB::table('products')
                            ->whereIn('id', $productIds)
                            ->pluck('price', 'id')
                            ->all();
                    }
                }

                foreach ($auctions as $auction) {
                    $auctionCandidate = [
                        'status' => 'LIVE',
                        'starts_at' => $now,
                        'ends_at' => $endsAt,
                        'updated_at' => $now,
                    ];

                    $resolvedStartingPrice = $hasStartingPrice ? (float) ($auction->starting_price ?? 0) : 0.0;
                    if ($hasStartingPrice && $resolvedStartingPrice <= 0) {
                        $productPrice = ($hasProductId && $auction->product_id !== null)
                            ? (float) ($productPrices[$auction->product_id] ?? 0)
                            : 0.0;
                        $resolvedStartingPrice = $productPrice > 0 ? $productPrice : 250000.0;
                        $auctionCandidate['starting_price'] = $resolvedStartingPrice;
                    }

                    if ($hasCurrentPrice) {
                        $currentPrice = (float) ($auction->current_price ?? 0);
                        if ($currentPrice <= 0 || ($hasStartingPrice && $currentPrice < $resolvedStartingPrice)) {
                            $auctionCandidate['current_price'] = $resolvedStartingPrice > 0 ? $resolvedStartingPrice : 250000.0;
                        }
                    }

                    $auctionUpdate = array_intersect_key($auctionCandidate, array_flip($auctionColumns));
                    if (!empty($auctionUpdate)) {
                        $reopenedCount += DB::table('auctions')
                            ->where('id', $auction->id)
                            ->update($auctionUpdate);
                    }
                }

                if (Schema::hasTable('products') && !empty($productIds)) {
                    $productColumns = Schema::getColumnListing('products');
                    $productCandidate = [
                        'status' => 'APPROVED',
                        'is_hidden' => false,
                        'is_visible' => true,
                        'updated_at' => $now,
                    ];
                    $productUpdate = array_intersect_key($productCandidate, array_flip($productColumns));

                    if (!empty($productUpdate)) {
                        $updatedProductsCount = DB::table('products')
                            ->whereIn('id', $productIds)
                            ->update($productUpdate);
                    }
                }
            });

            $this->recordDevToolsAudit(
                $request,
                'DEVTOOLS_REOPEN_AUCTIONS',
                [
                    'action_key' => 'REOPEN_AUCTIONS',
                    'reopened_auctions' => $reopenedCount,
                    'products_updated' => $updatedProductsCount,
                    'ends_at' => $endsAt->toDateTimeString(),
                ],
                'Gia hạn và mở lại các phiên đấu giá mẫu thêm 2 giờ'
            );

            return redirect()->route('admin.dev_tools.index')
                ->with('success', 'Đã mở lại và gia hạn các phiên đấu giá mẫu thêm 2 giờ.')
                ->with('job_result', [
                    'reopened_auctions' => $reopenedCount,
                    'products_updated' => $updatedProductsCount,
                ]);
        } catch (\Throwable $e) {
            return redirect()->route('admin.dev_tools.index')
                ->with('error', 'Không thể mở lại phiên đấu giá mẫu: ' . $e->getMessage());
        }
    }

    /**
     * Fast-forward only currently LIVE auctions (of APPROVED AUCTION products) so they end in 3 minutes,
     * preserving existing products, bids, prices, and leading bidders.
     */
    public function fastForwardAuctions(Request $request): RedirectResponse
    {
        $this->ensureDualGate($request);
        if ($blocked = $this->ensureUnlockedOrPin($request)) {
            return $blocked;
        }

        try {
            if (!Schema::hasTable('auctions')) {
                return redirect()->route('admin.dev_tools.index')
                    ->with('error', 'Không tìm thấy bảng auctions trong cơ sở dữ liệu.');
            }

            $now = now(Auction::AUCTION_TIMEZONE);
            $nowIso = $now->toIso8601String();
            $endsAt = $now->copy()->addMinutes(3);
            $endsAtIso = $endsAt->toIso8601String();

            $auctionColumns = Schema::getColumnListing('auctions');
            $hasStatus = in_array('status', $auctionColumns, true);
            $hasDeletedAt = in_array('deleted_at', $auctionColumns, true);
            $hasProductId = in_array('product_id', $auctionColumns, true);
            $hasAuctionEndsAt = in_array('auction_ends_at', $auctionColumns, true);
            $hasEndsAt = in_array('ends_at', $auctionColumns, true);

            $liveAuctionIds = [];
            $updatedCount = 0;

            DB::transaction(function () use (
                $nowIso,
                $endsAtIso,
                $auctionColumns,
                $hasStatus,
                $hasDeletedAt,
                $hasProductId,
                $hasAuctionEndsAt,
                $hasEndsAt,
                &$liveAuctionIds,
                &$updatedCount
            ): void {
                $query = DB::table('auctions');

                if ($hasStatus) {
                    $query->where('auctions.status', 'LIVE');
                }
                if ($hasDeletedAt) {
                    $query->whereNull('auctions.deleted_at');
                }
                if ($hasAuctionEndsAt) {
                    $query->where('auctions.auction_ends_at', '>', $nowIso);
                } elseif ($hasEndsAt) {
                    $query->where('auctions.ends_at', '>', $nowIso);
                }

                if ($hasProductId && Schema::hasTable('products')) {
                    $productColumns = Schema::getColumnListing('products');
                    $query->join('products', 'products.id', '=', 'auctions.product_id');

                    if (in_array('status', $productColumns, true)) {
                        $query->where('products.status', 'APPROVED');
                    }
                    if (in_array('listing_type', $productColumns, true)) {
                        $query->where('products.listing_type', 'AUCTION');
                    }
                    if (in_array('deleted_at', $productColumns, true)) {
                        $query->whereNull('products.deleted_at');
                    }
                }

                $liveAuctionIds = $query
                    ->pluck('auctions.id')
                    ->map(static fn ($id): int => (int) $id)
                    ->values()
                    ->all();

                if (empty($liveAuctionIds)) {
                    return;
                }

                $candidate = [
                    'auction_ends_at' => $endsAtIso,
                    'ends_at' => $endsAtIso,
                    'updated_at' => $nowIso,
                ];
                $payload = array_intersect_key($candidate, array_flip($auctionColumns));

                if (!empty($payload)) {
                    $updatedCount = DB::table('auctions')
                        ->whereIn('id', $liveAuctionIds)
                        ->update($payload);
                }
            });

            if (empty($liveAuctionIds) || $updatedCount === 0) {
                return redirect()->route('admin.dev_tools.index')
                    ->with('warning', 'Hiện không có phiên đấu giá nào đang diễn ra để tua nhanh. Vui lòng bấm Khôi phục đấu giá mẫu trước.');
            }

            $this->recordDevToolsAudit(
                $request,
                'DEVTOOLS_FAST_FORWARD_AUCTIONS',
                [
                    'action_key' => 'FAST_FORWARD_AUCTIONS',
                    'fast_forwarded_auctions' => $updatedCount,
                    'auction_ids' => $liveAuctionIds,
                    'ends_at' => $endsAtIso,
                ],
                "Rút ngắn thời gian còn 3 phút cho {$updatedCount} phiên đấu giá đang diễn ra"
            );

            return redirect()->route('admin.dev_tools.index')
                ->with('success', "Đã rút ngắn thời gian còn 3 phút cho {$updatedCount} phiên đấu giá đang diễn ra (giữ nguyên sản phẩm và lượt trả giá).")
                ->with('job_result', [
                    'fast_forwarded_auctions' => $updatedCount,
                ]);
        } catch (\Throwable $e) {
            return redirect()->route('admin.dev_tools.index')
                ->with('error', 'Không thể tua nhanh phiên đấu giá: ' . $e->getMessage());
        }
    }

    /**
     * Seed sample PENDING_REVIEW products for quick moderation queue testing.
     */
    public function seedPendingProducts(Request $request): RedirectResponse
    {
        $this->ensureDualGate($request);
        if ($blocked = $this->ensureUnlockedOrPin($request)) {
            return $blocked;
        }

        try {
            $count = max(1, min(10, (int) $request->input('count', 3)));

            $templates = [
                [
                    'title' => 'Áo khoác Bomber Da Lộn Vintage Thập Niên 90',
                    'price' => 620000,
                    'condition' => 'LIKE_NEW',
                    'status' => 'PENDING',
                    'defect_info' => 'Sờn nhẹ phần bo tay áo, khóa kéo kim loại hoạt động trơn tru.',
                    'image_url' => 'https://images.unsplash.com/photo-1551028719-00167b16eac5?auto=format&fit=crop&w=900&q=80',
                    'label_image_url' => self::SAMPLE_LABEL_IMAGES[0],
                    'verification_image_url' => self::SAMPLE_VERIFICATION_IMAGES[0],
                    'authenticity_committed' => true,
                ],
                [
                    'title' => 'Máy ảnh Film Compact Olympus Retro Đời Cổ',
                    'price' => 1450000,
                    'condition' => 'GOOD',
                    'status' => 'PENDING',
                    'defect_info' => 'Thân máy có vài vết xước dăm theo thời gian, ống kính sạch không mốc.',
                    'image_url' => 'https://images.unsplash.com/photo-1526170375885-4d8ecf77b99f?auto=format&fit=crop&w=900&q=80',
                    'label_image_url' => self::SAMPLE_LABEL_IMAGES[1],
                    'verification_image_url' => self::SAMPLE_VERIFICATION_IMAGES[1],
                    'authenticity_committed' => true,
                ],
                [
                    'title' => 'Áo sơ mi Flannel Kẻ Caro Đỏ Rượu Ấm Áp',
                    'price' => 290000,
                    'condition' => 'LIKE_NEW',
                    'status' => 'PENDING',
                    'defect_info' => 'Vải cotton dày dặn, không bung chỉ, màu sắc còn rất tươi.',
                    'image_url' => 'https://images.unsplash.com/photo-1596755094514-f87e34085b2c?auto=format&fit=crop&w=900&q=80',
                    'label_image_url' => self::SAMPLE_LABEL_IMAGES[2],
                    'verification_image_url' => self::SAMPLE_VERIFICATION_IMAGES[2],
                    'authenticity_committed' => true,
                ],
            ];

            $items = [];
            for ($i = 0; $i < $count; $i++) {
                $base = $templates[$i % count($templates)];
                if ($i >= count($templates)) {
                    $base['title'] .= ' #' . ($i + 1);
                }
                $items[] = $base;
            }

            $createdCount = $this->insertSampleProducts($request, $items);

            $this->recordDevToolsAudit(
                $request,
                'DEVTOOLS_SEED_PENDING_PRODUCTS',
                [
                    'action_key' => 'SEED_PENDING_PRODUCTS',
                    'created_count' => $createdCount,
                ],
                'Nạp nhanh bài chờ kiểm duyệt'
            );

            return redirect()->route('admin.dev_tools.index')
                ->with('success', "Đã tạo thêm {$createdCount} sản phẩm mẫu ở trạng thái PENDING kèm đầy đủ hồ sơ xác thực để kiểm duyệt.");
        } catch (\Throwable $e) {
            return redirect()->route('admin.dev_tools.index')
                ->with('error', 'Không thể tạo sản phẩm mẫu chờ duyệt: ' . $e->getMessage());
        }
    }

    /**
     * Insert sample products safely using only columns present on the products table.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    protected function insertSampleProducts(Request $request, array $items): int
    {
        if (!Schema::hasTable('products')) {
            return 0;
        }

        $productColumns = Schema::getColumnListing('products');
        $sellerId = $this->resolveDemoSellerId($request);
        $categoryId = Schema::hasTable('categories')
            ? DB::table('categories')->orderBy('id')->value('id')
            : null;
        $brand = Schema::hasTable('brands')
            ? DB::table('brands')->orderBy('id')->first()
            : null;

        $hasProductImages = Schema::hasTable('product_images');
        $imageColumns = $hasProductImages ? Schema::getColumnListing('product_images') : [];

        $created = 0;
        $now = now();

        foreach ($items as $index => $item) {
            $title = (string) $item['title'];
            $slug = Str::slug($title) . '-' . Str::lower(Str::random(6));
            $sampleImage = (string) ($item['image_url'] ?? 'https://images.unsplash.com/photo-1551028719-00167b16eac5?auto=format&fit=crop&w=900&q=80');
            $labelImage = (string) ($item['label_image_url'] ?? self::SAMPLE_LABEL_IMAGES[$index % count(self::SAMPLE_LABEL_IMAGES)]);
            $verificationImage = (string) ($item['verification_image_url'] ?? self::SAMPLE_VERIFICATION_IMAGES[$index % count(self::SAMPLE_VERIFICATION_IMAGES)]);
            $authenticityCommitted = array_key_exists('authenticity_committed', $item)
                ? (bool) $item['authenticity_committed']
                : true;

            $candidate = [
                'product_code' => 'PRD-' . $now->format('Y') . '-' . strtoupper(Str::random(8)),
                'seller_id' => $sellerId,
                'user_id' => $sellerId,
                'category_id' => $categoryId,
                'brand_id' => $brand->id ?? null,
                'brand_name' => $brand->name ?? 'Vintage Curated',
                'title' => $title,
                'name' => $title,
                'slug' => $slug,
                'description' => 'Sản phẩm đồ si tuyển chọn phong cách vintage, đã kiểm tra chất lượng cơ bản và chụp ảnh thực tế.',
                'listing_type' => $item['listing_type'] ?? 'FIXED_PRICE',
                'price' => $item['price'],
                'quantity' => 1,
                'available_quantity' => 1,
                'total_quantity' => 1,
                'stock_quantity' => 1,
                'is_active' => true,
                'condition' => $item['condition'],
                'defect_info' => $item['defect_info'],
                'status' => $item['status'],
                'location' => 'Quận 1, TP. Hồ Chí Minh',
                'shipping_note' => 'SPX Express',
                'label_image_url' => $labelImage,
                'verification_image_url' => $verificationImage,
                'primary_image_url' => $sampleImage,
                'image_url' => $sampleImage,
                'authenticity_committed' => $authenticityCommitted,
                'submitted_at' => $now,
                'approved_at' => strtoupper((string) $item['status']) === 'APPROVED' ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $payload = array_intersect_key($candidate, array_flip($productColumns));
            $productId = DB::table('products')->insertGetId($payload);
            $created++;

            if ($hasProductImages && $productId) {
                $imageCandidate = [
                    'product_id' => $productId,
                    'image_url' => $sampleImage,
                    'url' => $sampleImage,
                    'path' => $sampleImage,
                    'is_primary' => true,
                    'sort_order' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $imagePayload = array_intersect_key($imageCandidate, array_flip($imageColumns));
                if (!empty($imagePayload)) {
                    DB::table('product_images')->insert($imagePayload);
                }
            }
        }

        return $created;
    }

    /**
     * Backfill label_image_url, verification_image_url, and authenticity_committed on seeded products.
     */
    protected function ensureSeededProductsHaveVerificationData(): void
    {
        if (!Schema::hasTable('products')) {
            return;
        }

        $columns = array_flip(Schema::getColumnListing('products'));
        $hasLabel = isset($columns['label_image_url']);
        $hasVerification = isset($columns['verification_image_url']);
        $hasCommitted = isset($columns['authenticity_committed']);

        if (!$hasLabel && !$hasVerification && !$hasCommitted) {
            return;
        }

        $selectColumns = ['id'];
        if ($hasLabel) {
            $selectColumns[] = 'label_image_url';
        }
        if ($hasVerification) {
            $selectColumns[] = 'verification_image_url';
        }
        if ($hasCommitted) {
            $selectColumns[] = 'authenticity_committed';
        }

        $products = DB::table('products')
            ->where(function ($query) use ($hasLabel, $hasVerification, $hasCommitted): void {
                if ($hasLabel) {
                    $query->orWhereNull('label_image_url')->orWhere('label_image_url', '');
                }
                if ($hasVerification) {
                    $query->orWhereNull('verification_image_url')->orWhere('verification_image_url', '');
                }
                if ($hasCommitted) {
                    $query->orWhereNull('authenticity_committed')->orWhere('authenticity_committed', false);
                }
            })
            ->orderBy('id')
            ->get($selectColumns);

        $now = now();
        foreach ($products as $index => $product) {
            $update = [];
            if ($hasLabel && trim((string) ($product->label_image_url ?? '')) === '') {
                $update['label_image_url'] = self::SAMPLE_LABEL_IMAGES[$index % count(self::SAMPLE_LABEL_IMAGES)];
            }
            if ($hasVerification && trim((string) ($product->verification_image_url ?? '')) === '') {
                $update['verification_image_url'] = self::SAMPLE_VERIFICATION_IMAGES[$index % count(self::SAMPLE_VERIFICATION_IMAGES)];
            }
            if ($hasCommitted && !filter_var($product->authenticity_committed ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $update['authenticity_committed'] = true;
            }

            if (!empty($update)) {
                if (isset($columns['updated_at'])) {
                    $update['updated_at'] = $now;
                }
                DB::table('products')->where('id', $product->id)->update($update);
            }
        }
    }

    /**
     * Resolve a regular user ID to own seeded products, falling back to the current admin.
     */
    protected function resolveDemoSellerId(Request $request): int
    {
        if (Schema::hasTable('users')) {
            $userColumns = Schema::getColumnListing('users');
            $query = DB::table('users');
            if (in_array('role', $userColumns, true)) {
                $regularUserId = (clone $query)->where('role', 'USER')->orderBy('id')->value('id');
                if ($regularUserId) {
                    return (int) $regularUserId;
                }
            }
            $firstUserId = $query->orderBy('id')->value('id');
            if ($firstUserId) {
                return (int) $firstUserId;
            }
        }

        return (int) $request->user()->id;
    }

    /**
     * Record a Developer Tools action in audit_logs safely.
     *
     * @param  array<string, mixed>  $metadata
     */
    protected function recordDevToolsAudit(
        Request $request,
        string $action,
        array $metadata = [],
        ?string $reason = null
    ): void {
        if (!Schema::hasTable('audit_logs')) {
            return;
        }

        try {
            $columns = Schema::getColumnListing('audit_logs');
            $now = now();
            $encodedMetadata = json_encode($metadata, JSON_UNESCAPED_UNICODE);
            $candidate = [
                'actor_id' => $request->user()?->id,
                'user_id' => $request->user()?->id,
                'action' => $action,
                'target_type' => 'SYSTEM',
                'target_id' => null,
                'entity_type' => 'SYSTEM',
                'entity_id' => null,
                'reason' => $reason,
                'new_values' => $encodedMetadata,
                'metadata' => $encodedMetadata,
                'details' => $encodedMetadata,
                'payload' => $encodedMetadata,
                'ip_address' => $request->ip(),
                'user_agent' => (string) $request->userAgent(),
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $payload = array_intersect_key($candidate, array_flip($columns));
            if (!empty($payload)) {
                DB::table('audit_logs')->insert($payload);
            }
        } catch (\Throwable) {
            // Do not block DevTools action if audit log schema differs
        }
    }
}
