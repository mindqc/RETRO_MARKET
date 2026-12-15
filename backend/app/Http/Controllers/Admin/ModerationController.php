<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuctionStatus;
use App\Enums\ProductCondition;
use App\Enums\ProductStatus;
use App\Http\Controllers\Admin\Concerns\HandlesTimeFilter;
use App\Http\Controllers\Controller;
use App\Models\Auction;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductModerationLog;
use App\Models\User;
use App\Services\Governance\AuditLogService;
use App\Services\Governance\ProductModerationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class ModerationController extends Controller
{
    use HandlesTimeFilter;

    public function __construct(
        protected ProductModerationService $moderationService,
        protected AuditLogService $auditLogService
    ) {}

    /**
     * Display the Product Moderation Queue (Screen A-MD-01).
     */
    public function productQueue(Request $request): View
    {
        $activeTab = $request->input('tab');
        if (! in_array($activeTab, ['buy_now', 'auction', 'history'], true)) {
            $activeTab = 'all';
        }

        $buyNowCount = Product::query()
            ->where('status', ProductStatus::PENDING_REVIEW)
            ->where('listing_type', 'FIXED_PRICE')
            ->count();

        $auctionCount = Product::query()
            ->where('status', ProductStatus::PENDING_REVIEW)
            ->where('listing_type', 'AUCTION')
            ->count();

        $historyCount = Product::query()
            ->whereIn('status', [ProductStatus::APPROVED, ProductStatus::REJECTED])
            ->count();

        if ($activeTab === 'history') {
            $reviewedAtExpr = "COALESCE(
                (SELECT MAX(pml.created_at) FROM product_moderation_logs pml WHERE pml.product_id = products.id AND pml.action IN ('APPROVED', 'REJECTED')),
                products.approved_at,
                products.updated_at
            )";

            $query = Product::query()
                ->with([
                    'seller',
                    'category',
                    'brand',
                    'images',
                    'moderationLogs' => fn ($q) => $q->with('moderator')
                        ->whereIn('action', ['APPROVED', 'REJECTED'])
                        ->latest('id'),
                ])
                ->whereIn('status', [ProductStatus::APPROVED, ProductStatus::REJECTED]);

            // Filter: Search (code, title, seller name/email)
            if ($search = trim((string) $request->input('search', ''))) {
                $query->where(function ($q) use ($search) {
                    $q->where('title', 'ilike', "%{$search}%")
                        ->orWhere('product_code', 'ilike', "%{$search}%")
                        ->orWhereHas('seller', fn ($sq) => $sq->where('display_name', 'ilike', "%{$search}%")->orWhere('email', 'ilike', "%{$search}%"));
                });
            }

            // Filter: Month (YYYY-MM) by moderation timestamp in Asia/Ho_Chi_Minh
            $month = trim((string) $request->input('month', ''));
            if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1) {
                $appTimezone = config('app.timezone', 'UTC');
                $startOfMonth = Carbon::createFromFormat('Y-m', $month, 'Asia/Ho_Chi_Minh')
                    ->startOfMonth()
                    ->timezone($appTimezone);
                $endOfMonth = Carbon::createFromFormat('Y-m', $month, 'Asia/Ho_Chi_Minh')
                    ->endOfMonth()
                    ->timezone($appTimezone);

                $query->whereRaw("({$reviewedAtExpr}) BETWEEN ? AND ?", [$startOfMonth, $endOfMonth]);
            }

            // Filter: Sale Type (Mua ngay / Đấu giá)
            $saleType = trim((string) $request->input('sale_type', ''));
            if (in_array($saleType, ['buy_now', 'FIXED_PRICE'], true)) {
                $query->where('listing_type', 'FIXED_PRICE');
            } elseif (in_array($saleType, ['auction', 'AUCTION'], true)) {
                $query->where('listing_type', 'AUCTION');
            }

            // Filter: Moderation Result (Đã duyệt / Từ chối)
            $result = trim((string) $request->input('result', ''));
            if (in_array(strtoupper($result), ['APPROVED'], true)) {
                $query->where('status', ProductStatus::APPROVED);
            } elseif (in_array(strtoupper($result), ['REJECTED'], true)) {
                $query->where('status', ProductStatus::REJECTED);
            }

            // Filter: Date range (date_from / date_to)
            $this->applyRawDateRangeFilter($query, $request, $reviewedAtExpr);

            $sortDirection = $this->resolveSortDirection($request);
            $sqlDir = strtoupper($sortDirection);

            $products = $query
                ->orderByRaw("({$reviewedAtExpr}) {$sqlDir}, products.id {$sqlDir}")
                ->paginate(12)
                ->withQueryString();

            $approverIds = $products->getCollection()
                ->pluck('approved_by')
                ->filter()
                ->unique()
                ->values();

            $approvers = $approverIds->isNotEmpty()
                ? User::whereIn('id', $approverIds)->get()->keyBy('id')
                : collect();

            $products->getCollection()->transform(function (Product $product) use ($approvers) {
                $latestLog = $product->moderationLogs->first();
                $reviewedAt = $latestLog?->created_at ?? $product->approved_at ?? $product->updated_at;
                $approver = $product->approved_by ? $approvers->get($product->approved_by) : null;

                $product->setAttribute(
                    'moderated_at',
                    $reviewedAt ? Carbon::parse($reviewedAt)->timezone('Asia/Ho_Chi_Minh') : null
                );
                $product->setAttribute(
                    'moderator_name',
                    $latestLog?->moderator?->display_name ?? $approver?->display_name ?? 'Hệ thống'
                );
                $product->setAttribute(
                    'moderation_note',
                    $latestLog?->reason ?? $product->rejection_reason ?? null
                );
                $product->setAttribute(
                    'moderation_result',
                    $product->status === ProductStatus::REJECTED ? 'REJECTED' : 'APPROVED'
                );

                return $product;
            });
        } else {
            $statusFilter = strtoupper(trim((string) $request->input('status', '')));

            $query = Product::query()
                ->with(['seller', 'category', 'brand', 'images']);

            if ($statusFilter === 'ALL') {
                $query->where('status', '!=', ProductStatus::DRAFT->value);
            } elseif (in_array($statusFilter, [
                ProductStatus::PENDING_REVIEW->value,
                ProductStatus::APPROVED->value,
                ProductStatus::REJECTED->value,
                ProductStatus::HIDDEN->value,
                ProductStatus::SOLD->value,
            ], true)) {
                $query->where('status', $statusFilter);
            } else {
                $query->where('status', ProductStatus::PENDING_REVIEW);
            }

            // Filter: Search (code, title, seller name/email)
            if ($search = trim((string) $request->input('search', ''))) {
                $query->where(function ($q) use ($search) {
                    $q->where('title', 'ilike', "%{$search}%")
                        ->orWhere('product_code', 'ilike', "%{$search}%")
                        ->orWhereHas('seller', fn ($sq) => $sq->where('display_name', 'ilike', "%{$search}%")->orWhere('email', 'ilike', "%{$search}%"));
                });
            }

            // Filter: Tab or Listing Type
            if ($activeTab === 'buy_now') {
                $query->where('listing_type', 'FIXED_PRICE');
            } elseif ($activeTab === 'auction') {
                $query->where('listing_type', 'AUCTION');
            } elseif ($listingType = $request->input('listing_type')) {
                $query->where('listing_type', $listingType);
            }

            // Filter: Condition (5 levels)
            if ($condition = $request->input('condition')) {
                $query->where('condition', $condition);
            }

            // Filter: Category
            if ($categoryId = $request->input('category_id')) {
                $query->where('category_id', $categoryId);
            }

            // Filter: Brand
            if ($brandId = $request->input('brand_id')) {
                $query->where('brand_id', $brandId);
            }

            // Filter: Date range (date_from / date_to)
            $this->applyDateRangeFilter($query, $request, 'created_at');

            $sortDirection = $this->resolveSortDirection($request);

            $products = $query
                ->orderBy('created_at', $sortDirection)
                ->orderBy('id', $sortDirection)
                ->paginate(12)
                ->withQueryString();
        }

        $categories = Category::whereNull('parent_id')->with('children')->orderBy('name')->get();
        $brands = Brand::orderBy('name')->get();
        $conditions = ProductCondition::cases();

        return view('admin.moderation.products.index', [
            'products' => $products,
            'categories' => $categories,
            'brands' => $brands,
            'conditions' => $conditions,
            'activeTab' => $activeTab,
            'buyNowCount' => $buyNowCount,
            'auctionCount' => $auctionCount,
            'historyCount' => $historyCount,
            'filters' => $request->only([
                'tab',
                'status',
                'search',
                'listing_type',
                'condition',
                'category_id',
                'brand_id',
                'month',
                'sale_type',
                'result',
                'date_from',
                'date_to',
                'sort_dir',
            ]),
        ]);
    }

    /**
     * Build the 5 mandatory moderation criteria for a product (single source of truth for View & Controller).
     *
     * @return array<string, string>
     */
    protected function moderationCriteriaFor(Product $product): array
    {
        $criteria = [
            'real_photos' => 'Ảnh thật, rõ nét, không dùng ảnh mạng.',
            'authenticity_proof_photos' => 'Ảnh tem mác và ảnh định danh (giấy tên shop + ngày đăng) rõ ràng, khớp với sản phẩm.',
            'matched_details' => 'Mô tả, phân loại và độ mới (%) khớp với ảnh.',
            'authentic_item' => 'Không phải hàng giả, hàng nhái hoặc hàng cấm.',
        ];

        if ($product->listing_type === 'AUCTION') {
            $criteria['auction_terms'] = 'Giá khởi điểm, bước giá và thời gian phiên đấu giá hợp lý.';
        } else {
            $criteria['reasonable_price'] = 'Giá bán niêm yết hợp lý.';
        }

        return $criteria;
    }

    /**
     * Display Product Moderation Detail with Split-Pane Evidence & Defect Inspection (Screen A-MD-02).
     */
    public function productDetail(int $id): View
    {
        $product = Product::with([
            'seller.profile',
            'seller.sellerProfile',
            'category',
            'brand',
            'images',
            'moderationLogs' => fn ($q) => $q->with('moderator')->latest('id'),
        ])->findOrFail($id);

        $defectImages = $product->images
            ->filter(static function ($img): bool {
                $type = strtoupper((string) ($img->image_type ?? $img->type ?? ''));

                return in_array($type, ['DEFECT_CLOSEUP', 'DEFECT', 'DEFECT_IMAGE', 'DEFECT_PHOTO'], true);
            })
            ->sortBy(static fn ($img) => [(int) ($img->sort_order ?? 0), (int) $img->id])
            ->values();

        return view('admin.moderation.products.show', [
            'product' => $product,
            'defectImages' => $defectImages,
            'moderationCriteria' => $this->moderationCriteriaFor($product),
        ]);
    }

    /**
     * Approve product listing (DEC-05).
     */
    public function approve(Request $request, int $id): RedirectResponse
    {
        $product = Product::findOrFail($id);

        $criteriaMap = $this->moderationCriteriaFor($product);
        $requiredKeys = array_keys($criteriaMap);

        $validated = $request->validate([
            'verification_level' => ['nullable', 'string', 'in:COMMUNITY_REPORTED,MODERATOR_REVIEWED,EXPERT_VERIFIED'],
            'reason' => ['nullable', 'string', 'max:500'],
            'criteria_eval' => ['nullable', 'array'],
            'criteria_checked' => ['nullable', 'array'],
        ]);

        $passedKeys = [];
        $criteriaEval = $request->input('criteria_eval');
        if (is_array($criteriaEval) && $criteriaEval !== []) {
            foreach ($requiredKeys as $key) {
                $val = strtolower(trim((string) ($criteriaEval[$key] ?? '')));
                if (in_array($val, ['yes', 'pass', '1', 'true'], true)) {
                    $passedKeys[] = $key;
                }
            }
        } else {
            $criteriaChecked = $request->input('criteria_checked', []);
            if (is_array($criteriaChecked)) {
                $checkedLookup = array_flip(array_map('strval', $criteriaChecked));
                foreach ($requiredKeys as $key) {
                    if (isset($checkedLookup[$key])) {
                        $passedKeys[] = $key;
                    }
                }
            }
        }

        if (count($passedKeys) !== count($requiredKeys)) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors([
                    'criteria_eval' => 'Vui lòng đánh giá "Có" đầy đủ tất cả 5 tiêu chuẩn kiểm duyệt bắt buộc trước khi duyệt.',
                ]);
        }

        /** @var \App\Models\User|null $user */
        $user = Auth::guard('web')->user() ?? $request->user();

        $previousStatus = $product->status instanceof \BackedEnum
            ? (string) $product->status->value
            : (string) $product->status;
        $previousVerificationLevel = $product->verification_level;
        $verificationLevel = $validated['verification_level'] ?? 'MODERATOR_REVIEWED';
        $reason = trim((string) ($validated['reason'] ?? '')) ?: 'Sản phẩm đã được kiểm duyệt đạt chuẩn chất lượng.';
        $reviewedAt = now('Asia/Ho_Chi_Minh');
        $logCountBefore = ProductModerationLog::where('product_id', $product->id)->count();
        $latestAuditLogIdBefore = (int) (AuditLog::max('id') ?? 0);

        $this->moderationService->approveProduct(
            moderator: $user,
            product: $product,
            verificationLevel: $verificationLevel,
            reason: $reason
        );

        $product->refresh();
        $productDirty = false;
        if (! $product->approved_at) {
            $product->approved_at = $reviewedAt;
            $productDirty = true;
        }
        if (! $product->approved_by) {
            $product->approved_by = $user->id;
            $productDirty = true;
        }
        if ($productDirty) {
            $product->save();
        }

        if (ProductModerationLog::where('product_id', $product->id)->count() <= $logCountBefore) {
            ProductModerationLog::create([
                'product_id' => $product->id,
                'moderator_id' => $user->id,
                'action' => 'APPROVED',
                'previous_status' => $previousStatus,
                'new_status' => ProductStatus::APPROVED->value,
                'verification_level_assigned' => $verificationLevel,
                'reason' => $reason,
                'created_at' => $reviewedAt,
                'updated_at' => $reviewedAt,
            ]);
        }

        $auditLogged = AuditLog::query()
            ->where('id', '>', $latestAuditLogIdBefore)
            ->where('target_id', $product->id)
            ->whereIn('target_type', ['products', 'product', Product::class])
            ->exists();

        if (! $auditLogged) {
            $this->auditLogService->record(
                actor: $user,
                action: 'PRODUCT_APPROVED',
                targetType: 'products',
                targetId: $product->id,
                reason: "Duyệt sản phẩm {$product->product_code} ({$product->title}): {$reason}",
                oldValues: [
                    'status' => $previousStatus,
                    'verification_level' => $previousVerificationLevel,
                ],
                newValues: [
                    'status' => ProductStatus::APPROVED->value,
                    'verification_level' => $verificationLevel,
                    'product_code' => $product->product_code,
                    'title' => $product->title,
                    'listing_type' => $product->listing_type,
                ],
                ipAddress: $request->ip()
            );
        }

        $activatedAuction = null;
        if (strtoupper((string) $product->listing_type) === 'AUCTION') {
            $auction = Auction::query()
                ->where('product_id', $product->id)
                ->latest('id')
                ->first();

            if ($auction !== null) {
                $launchMode = strtoupper(trim((string) ($auction->launch_mode ?? Auction::LAUNCH_MODE_IMMEDIATE)));

                $durationMinutes = (int) ($auction->duration_minutes ?? 0);
                if ($durationMinutes <= 0 && $auction->auction_starts_at && $auction->auction_ends_at) {
                    $computedMinutes = (int) round(
                        Carbon::parse($auction->auction_starts_at)
                            ->diffInMinutes(Carbon::parse($auction->auction_ends_at), false)
                    );
                    if ($computedMinutes > 0) {
                        $durationMinutes = $computedMinutes;
                    }
                }
                if ($durationMinutes <= 0) {
                    $durationMinutes = 15;
                }

                if ($launchMode === Auction::LAUNCH_MODE_MANUAL) {
                    $auction->status = AuctionStatus::SCHEDULED;
                    $auction->duration_minutes = $durationMinutes;
                    $auction->save();
                } else {
                    $activatedAt = now(Auction::AUCTION_TIMEZONE);
                    $auction->status = AuctionStatus::LIVE;
                    $auction->auction_starts_at = $activatedAt;
                    $auction->auction_ends_at = $activatedAt->copy()->addMinutes($durationMinutes);
                    $auction->duration_minutes = $durationMinutes;
                    $auction->save();
                }

                $activatedAuction = $auction;
            }
        }

        $this->clearMarketplaceCaches($product, $activatedAuction);

        $notificationMessage = "Sản phẩm {$product->title} đã được kiểm duyệt và đăng lên app.";
        $productsManageUrl = route('admin.products.index');

        if (\Illuminate\Support\Facades\Schema::hasTable('notifications')) {
            $notificationColumns = \Illuminate\Support\Facades\Schema::getColumnListing('notifications');
            $adminUsers = User::query()
                ->whereRaw('LOWER(CAST(role AS TEXT)) = ?', ['admin'])
                ->get(['id']);

            if ($adminUsers->isNotEmpty()) {
                $now = now('Asia/Ho_Chi_Minh');
                $listingType = strtoupper((string) ($product->listing_type ?? 'FIXED_PRICE'));
                $payloadData = [
                    'title' => 'Sản phẩm đã được kiểm duyệt',
                    'message' => $notificationMessage,
                    'body' => $notificationMessage,
                    'product_id' => $product->id,
                    'product_code' => $product->product_code,
                    'listing_type' => $listingType,
                    'url' => $productsManageUrl,
                ];
                if ($listingType === 'AUCTION' && $activatedAuction !== null) {
                    $payloadData['auction_id'] = $activatedAuction->id;
                }

                $notificationType = 'SYSTEM';
                if (enum_exists(\App\Enums\NotificationType::class) && is_subclass_of(\App\Enums\NotificationType::class, \BackedEnum::class)) {
                    $typeMap = [];
                    foreach (\App\Enums\NotificationType::cases() as $case) {
                        $typeMap[strtoupper((string) $case->value)] = (string) $case->value;
                    }

                    foreach (['PRODUCT_APPROVED', 'MODERATION', 'PRODUCT', 'SYSTEM', 'GENERAL'] as $candidate) {
                        if (isset($typeMap[$candidate])) {
                            $notificationType = $typeMap[$candidate];
                            break;
                        }
                    }

                    if (! in_array($notificationType, $typeMap, true) && $typeMap !== []) {
                        $notificationType = reset($typeMap);
                    }
                }

                $isPolymorphic = in_array('notifiable_id', $notificationColumns, true);

                foreach ($adminUsers as $adminUser) {
                    $candidateRow = $isPolymorphic
                        ? [
                            'id' => (string) \Illuminate\Support\Str::uuid(),
                            'type' => 'product_approved',
                            'notifiable_type' => User::class,
                            'notifiable_id' => $adminUser->id,
                            'data' => json_encode($payloadData, JSON_UNESCAPED_UNICODE),
                            'read_at' => null,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]
                        : [
                            'user_id' => $adminUser->id,
                            'type' => $notificationType,
                            'title' => 'Sản phẩm đã được kiểm duyệt',
                            'body' => $notificationMessage,
                            'message' => $notificationMessage,
                            'content' => $notificationMessage,
                            'data' => json_encode($payloadData, JSON_UNESCAPED_UNICODE),
                            'action_url' => $productsManageUrl,
                            'url' => $productsManageUrl,
                            'link' => $productsManageUrl,
                            'reference_type' => 'PRODUCT',
                            'reference_id' => $product->id,
                            'is_read' => false,
                            'read_at' => null,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];

                    $insertRow = array_intersect_key($candidateRow, array_flip($notificationColumns));

                    if ($insertRow !== []) {
                        try {
                            \Illuminate\Support\Facades\DB::table('notifications')->insert($insertRow);
                        } catch (\Throwable $e) {
                            report($e);
                        }
                    }
                }
            }
        }

        return redirect()->route('admin.moderation.products.index')
            ->with('success', "Đã duyệt và xuất bản sản phẩm '{$product->title}' thành công.");
    }

    /**
     * Reject product listing with mandatory reason (DEC-05).
     */
    public function reject(Request $request, int $id): RedirectResponse
    {
        $product = Product::findOrFail($id);

        if (! $request->filled('reason') && $request->filled('reject_reason')) {
            $request->merge(['reason' => $request->input('reject_reason')]);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'criteria_eval' => ['nullable', 'array'],
        ], [
            'reason.required' => 'Bắt buộc phải nhập lý do khi từ chối sản phẩm (DEC-05).',
            'reason.min' => 'Lý do từ chối phải chứa tối thiểu 5 ký tự để hướng dẫn người bán sửa bài.',
            'reason.max' => 'Lý do từ chối không được vượt quá 1000 ký tự.',
        ]);

        $criteriaMap = $this->moderationCriteriaFor($product);
        $failedCriteria = [];
        $criteriaEval = $request->input('criteria_eval');
        if (is_array($criteriaEval)) {
            foreach ($criteriaMap as $key => $label) {
                $val = strtolower(trim((string) ($criteriaEval[$key] ?? '')));
                if (in_array($val, ['no', 'fail', '0', 'false'], true)) {
                    $failedCriteria[$key] = $label;
                }
            }
        }

        /** @var \App\Models\User|null $user */
        $user = Auth::guard('web')->user() ?? $request->user();

        $previousStatus = $product->status instanceof \BackedEnum
            ? (string) $product->status->value
            : (string) $product->status;
        $reason = trim($validated['reason']);
        $reviewedAt = now('Asia/Ho_Chi_Minh');
        $logCountBefore = ProductModerationLog::where('product_id', $product->id)->count();
        $latestAuditLogIdBefore = (int) (AuditLog::max('id') ?? 0);

        $this->moderationService->rejectOrHideProduct(
            moderator: $user,
            product: $product,
            action: 'REJECTED',
            reason: $reason
        );

        $product->refresh();
        if ($product->rejection_reason !== $reason) {
            $product->rejection_reason = $reason;
            $product->save();
        }

        if (ProductModerationLog::where('product_id', $product->id)->count() <= $logCountBefore) {
            ProductModerationLog::create([
                'product_id' => $product->id,
                'moderator_id' => $user->id,
                'action' => 'REJECTED',
                'previous_status' => $previousStatus,
                'new_status' => ProductStatus::REJECTED->value,
                'verification_level_assigned' => $product->verification_level ?? 'UNVERIFIED',
                'reason' => $reason,
                'created_at' => $reviewedAt,
                'updated_at' => $reviewedAt,
            ]);
        }

        $auditLogged = AuditLog::query()
            ->where('id', '>', $latestAuditLogIdBefore)
            ->where('target_id', $product->id)
            ->whereIn('target_type', ['products', 'product', Product::class])
            ->exists();

        if (! $auditLogged) {
            $newValues = [
                'status' => ProductStatus::REJECTED->value,
                'product_code' => $product->product_code,
                'title' => $product->title,
                'rejection_reason' => $reason,
            ];
            if ($failedCriteria !== []) {
                $newValues['failed_criteria'] = array_values($failedCriteria);
            }

            $this->auditLogService->record(
                actor: $user,
                action: 'PRODUCT_REJECTED',
                targetType: 'products',
                targetId: $product->id,
                reason: "Từ chối sản phẩm {$product->product_code} ({$product->title}): {$reason}",
                oldValues: [
                    'status' => $previousStatus,
                ],
                newValues: $newValues,
                ipAddress: $request->ip()
            );
        }

        return redirect()->route('admin.moderation.products.index')
            ->with('success', "Đã từ chối bài đăng '{$product->title}'. Lý do đã được gửi tới người bán.");
    }

    /**
     * Invalidate marketplace feed, product listing, and auction caches immediately after moderation changes.
     */
    protected function clearMarketplaceCaches(Product $product, ?Auction $auction = null): void
    {
        try {
            $cacheKeys = [
                'home_feed',
                'home:feed',
                'home:auctions',
                'home:live_auctions',
                'api:home',
                'api:v1:home',
                'products:latest',
                'products:featured',
                'products:list',
                'catalog:taxonomy',
                'auctions:live',
                'auctions:list',
                'auctions:hub',
                'auctions:upcoming',
                "product:{$product->id}",
                "products:{$product->id}",
            ];

            if ($auction !== null) {
                $cacheKeys[] = "auction:{$auction->id}";
                $cacheKeys[] = "auctions:{$auction->id}";
            }

            foreach ($cacheKeys as $key) {
                Cache::forget($key);
            }

            if (Cache::getStore() instanceof \Illuminate\Cache\TaggableStore) {
                Cache::tags(['home', 'products', 'auctions', 'catalog'])->flush();
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
