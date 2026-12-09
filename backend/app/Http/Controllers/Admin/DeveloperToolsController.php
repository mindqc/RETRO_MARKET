<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Governance\PlatformConfigService;
use App\Services\Governance\SystemDevToolsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DeveloperToolsController extends Controller
{
    /**
     * System & governance tables that must NEVER be truncated during App Data reset.
     *
     * @var array<int, string>
     */
    private const PROTECTED_TABLES = [
        'audit_logs',
        'users',
        'categories',
        'brands',
        'system_settings',
        'platform_settings',
        'settings',
        'wallets',
        'migrations',
        'sessions',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'password_reset_tokens',
        'personal_access_tokens',
        'roles',
        'permissions',
        'role_permissions',
        'admin_roles',
        'admin_permissions',
        'model_has_roles',
        'model_has_permissions',
        'role_has_permissions',
    ];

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

    public function __construct(
        protected SystemDevToolsService $devToolsService,
        protected PlatformConfigService $configService
    ) {}

    /**
     * Check Dual-Gate Security (Admin Role + DEMO_MODE=true).
     */
    protected function ensureDualGate(Request $request): void
    {
        if (!config('retromarket.demo_mode', false)) {
            abort(403, 'Công cụ Developer Tools chỉ khả dụng khi hệ thống chạy ở chế độ DEMO_MODE=true (ADR-05).');
        }

        if (!$request->user()?->isAdmin()) {
            abort(403, 'Chỉ Quản trị viên cấp cao (Admin) mới có quyền truy cập và thao tác trên Developer Tools.');
        }
    }

    /**
     * Display Developer Tools & Manual Job Triggers (Screen A-DT-01).
     */
    public function index(Request $request): View
    {
        $this->ensureDualGate($request);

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

        return view('admin.dev_tools.index', compact('jobs', 'demoTimers', 'recentTriggers'));
    }

    /**
     * Trigger a background job manually (Admin only in DEMO_MODE=true).
     */
    public function trigger(Request $request): RedirectResponse
    {
        $this->ensureDualGate($request);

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
     * Reset only App transactional/listing tables (strictly preserving audit_logs, users,
     * categories, brands, and system_settings), then re-seed sample App data.
     */
    public function resetAppData(Request $request): RedirectResponse
    {
        $this->ensureDualGate($request);

        if ($request->input('pin') !== '123456') {
            return redirect()->route('admin.dev_tools.index')
                ->with('error', 'Mã PIN xác nhận không chính xác. Đã hủy thao tác khôi phục.');
        }

        try {
            $driver = DB::getDriverName();
            $allTables = $this->listDatabaseTables($driver);

            $tablesToTruncate = array_values(array_filter(
                $allTables,
                static fn (string $table): bool => !in_array($table, self::PROTECTED_TABLES, true)
                    && preg_match('/^[a-zA-Z0-9_]+$/', $table) === 1
            ));

            if (!empty($tablesToTruncate)) {
                if ($driver === 'pgsql') {
                    $quotedTables = implode(', ', array_map(
                        static fn (string $table): string => '"' . $table . '"',
                        $tablesToTruncate
                    ));
                    DB::statement("TRUNCATE TABLE {$quotedTables} RESTART IDENTITY");
                } else {
                    Schema::disableForeignKeyConstraints();
                    try {
                        foreach ($tablesToTruncate as $table) {
                            DB::table($table)->truncate();
                        }
                    } finally {
                        Schema::enableForeignKeyConstraints();
                    }
                }
            }

            // Reset preserved user wallet balances to 0 if the wallets table exists
            if (Schema::hasTable('wallets')) {
                $walletColumns = Schema::getColumnListing('wallets');
                $walletReset = [];
                foreach (['balance', 'available_balance', 'pending_balance', 'frozen_balance'] as $col) {
                    if (in_array($col, $walletColumns, true)) {
                        $walletReset[$col] = 0;
                    }
                }
                if (!empty($walletReset)) {
                    if (in_array('updated_at', $walletColumns, true)) {
                        $walletReset['updated_at'] = now();
                    }
                    DB::table('wallets')->update($walletReset);
                }
            }

            // Re-seed App sample data
            $seedMessage = 'đã seed lại dữ liệu mẫu App';
            try {
                Artisan::call('db:seed', ['--force' => true]);
            } catch (\Throwable) {
                $createdCount = $this->insertSampleProducts($request, [
                    [
                        'title' => 'Áo khoác Denim Levi\'s Vintage 90s Wash Nhẹ',
                        'price' => 580000,
                        'condition' => 'LIKE_NEW',
                        'status' => 'APPROVED',
                        'defect_info' => 'Bạc màu tự nhiên nhẹ ở cổ tay, cúc đồng nguyên bản còn rất đẹp.',
                        'image_url' => 'https://images.unsplash.com/photo-1576995853123-5a10305d93c0?auto=format&fit=crop&w=900&q=80',
                        'label_image_url' => self::SAMPLE_LABEL_IMAGES[0],
                        'verification_image_url' => self::SAMPLE_VERIFICATION_IMAGES[0],
                        'authenticity_committed' => true,
                    ],
                    [
                        'title' => 'Túi đeo chéo Da Thật Retro Khóa Đồng Cổ',
                        'price' => 750000,
                        'condition' => 'GOOD',
                        'status' => 'APPROVED',
                        'defect_info' => 'Có vết xước mảnh 1cm ở mặt đáy túi, lớp lót bên trong sạch sẽ.',
                        'image_url' => 'https://images.unsplash.com/photo-1548036328-c9fa89d128fa?auto=format&fit=crop&w=900&q=80',
                        'label_image_url' => self::SAMPLE_LABEL_IMAGES[1],
                        'verification_image_url' => self::SAMPLE_VERIFICATION_IMAGES[1],
                        'authenticity_committed' => true,
                    ],
                    [
                        'title' => 'Áo len Cardigan Giáng Sinh Họa Tiết Bắc Âu',
                        'price' => 390000,
                        'condition' => 'LIKE_NEW',
                        'status' => 'PENDING',
                        'defect_info' => 'Không xù lông, không rách, khuy gỗ còn đủ nguyên vẹn.',
                        'image_url' => 'https://images.unsplash.com/photo-1620799140408-edc6dcb6d633?auto=format&fit=crop&w=900&q=80',
                        'label_image_url' => self::SAMPLE_LABEL_IMAGES[2],
                        'verification_image_url' => self::SAMPLE_VERIFICATION_IMAGES[2],
                        'authenticity_committed' => true,
                    ],
                ]);
                $seedMessage = "đã khởi tạo lại {$createdCount} sản phẩm mẫu App";
            }

            // Guarantee every seeded product (especially PENDING ones) has complete verification records
            $this->ensureSeededProductsHaveVerificationData();

            $this->recordDevToolsAudit(
                $request,
                'DEVTOOLS_RESET_APP_DATA',
                [
                    'action_key' => 'RESET_APP_DATA',
                    'truncated_tables_count' => count($tablesToTruncate),
                    'preserved_tables' => ['audit_logs', 'users', 'categories', 'brands', 'system_settings'],
                ],
                'Khôi phục dữ liệu mẫu của App'
            );

            return redirect()->route('admin.dev_tools.index')
                ->with('success', "Đã làm mới dữ liệu App (giữ nguyên audit_logs, users, categories, brands, system_settings) và {$seedMessage}.");
        } catch (\Throwable $e) {
            return redirect()->route('admin.dev_tools.index')
                ->with('error', 'Không thể đặt lại dữ liệu App: ' . $e->getMessage());
        }
    }

    /**
     * Reopen and extend sample auctions by 2 hours without deleting other data.
     */
    public function reopenAuctions(Request $request): RedirectResponse
    {
        $this->ensureDualGate($request);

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
     * Fast-forward all currently LIVE auctions so they end in 3 minutes for demo purposes.
     */
    public function fastForwardAuctions(Request $request): RedirectResponse
    {
        $this->ensureDualGate($request);

        try {
            if (!Schema::hasTable('auctions')) {
                return redirect()->route('admin.dev_tools.index')
                    ->with('error', 'Không tìm thấy bảng auctions trong cơ sở dữ liệu.');
            }

            $now = now();
            $endsAt = $now->copy()->addMinutes(3);
            $auctionColumns = Schema::getColumnListing('auctions');
            $updatedCount = 0;

            DB::transaction(function () use ($now, $endsAt, $auctionColumns, &$updatedCount): void {
                $hasStatus = in_array('status', $auctionColumns, true);
                $hasProductId = in_array('product_id', $auctionColumns, true);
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

                $query = DB::table('auctions');
                if ($hasStatus) {
                    $query->where('status', 'LIVE');
                }
                $liveAuctions = $query->get($selectColumns);

                if ($liveAuctions->isEmpty()) {
                    return;
                }

                $productPrices = [];
                if ($hasProductId && Schema::hasTable('products')) {
                    $productIds = $liveAuctions->pluck('product_id')
                        ->filter(static fn ($id): bool => $id !== null)
                        ->unique()
                        ->values()
                        ->all();
                    $productColumns = Schema::getColumnListing('products');
                    if (!empty($productIds) && in_array('price', $productColumns, true)) {
                        $productPrices = DB::table('products')
                            ->whereIn('id', $productIds)
                            ->pluck('price', 'id')
                            ->all();
                    }
                }

                foreach ($liveAuctions as $auction) {
                    $candidate = [
                        'ends_at' => $endsAt,
                        'updated_at' => $now,
                    ];

                    $resolvedStartingPrice = $hasStartingPrice ? (float) ($auction->starting_price ?? 0) : 0.0;
                    if ($hasStartingPrice && $resolvedStartingPrice <= 0) {
                        $productPrice = ($hasProductId && $auction->product_id !== null)
                            ? (float) ($productPrices[$auction->product_id] ?? 0)
                            : 0.0;
                        $resolvedStartingPrice = $productPrice > 0 ? $productPrice : 250000.0;
                        $candidate['starting_price'] = $resolvedStartingPrice;
                    }

                    if ($hasCurrentPrice) {
                        $currentPrice = (float) ($auction->current_price ?? 0);
                        if ($currentPrice <= 0) {
                            $candidate['current_price'] = $resolvedStartingPrice > 0 ? $resolvedStartingPrice : 250000.0;
                        }
                    }

                    $payload = array_intersect_key($candidate, array_flip($auctionColumns));
                    if (!empty($payload)) {
                        $updatedCount += DB::table('auctions')
                            ->where('id', $auction->id)
                            ->update($payload);
                    }
                }
            });

            $this->recordDevToolsAudit(
                $request,
                'DEVTOOLS_FAST_FORWARD_AUCTIONS',
                [
                    'action_key' => 'FAST_FORWARD_AUCTIONS',
                    'fast_forwarded_auctions' => $updatedCount,
                    'ends_at' => $endsAt->toDateTimeString(),
                ],
                'Tua nhanh tất cả phiên đấu giá đang diễn ra xuống còn 3 phút'
            );

            return redirect()->route('admin.dev_tools.index')
                ->with('success', 'Đã tua nhanh tất cả phiên đấu giá đang diễn ra xuống còn 3 phút.')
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
     * List all table names in the current database schema.
     *
     * @return array<int, string>
     */
    protected function listDatabaseTables(string $driver): array
    {
        if ($driver === 'pgsql') {
            return collect(DB::select('SELECT tablename FROM pg_tables WHERE schemaname = current_schema()'))
                ->pluck('tablename')
                ->map(static fn ($name): string => (string) $name)
                ->all();
        }

        return array_map(
            static fn (string $table): string => str_contains($table, '.')
                ? substr($table, strrpos($table, '.') + 1)
                : $table,
            Schema::getTableListing()
        );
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
                'listing_type' => 'FIXED_PRICE',
                'price' => $item['price'],
                'quantity' => 1,
                'stock_quantity' => 1,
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
