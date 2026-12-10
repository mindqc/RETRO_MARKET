<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\InvalidStateTransitionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Product\StoreProductRequest;
use App\Http\Requests\Api\V1\Product\UpdateProductRequest;
use App\Http\Resources\Api\V1\ProductDetailResource;
use App\Http\Resources\Api\V1\ProductSummaryResource;
use App\Models\Product;
use App\Services\Product\SellerProductService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SellerProductController extends Controller
{
    public function __construct(
        protected SellerProductService $sellerProductService
    ) {}

    /**
     * Get seller dashboard metrics and action item counters (M-SL-01).
     */
    public function dashboard(Request $request): JsonResponse
    {
        $metrics = $this->sellerProductService->getSellerDashboardMetrics($request->user());

        return ApiResponse::success(
            $metrics,
            'Lấy dữ liệu bảng điều khiển người bán thành công.'
        );
    }

    /**
     * List all seller listings (M-SL-02).
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('per_page', 12), 1), 100);
        $products = $this->sellerProductService->listSellerProducts(
            $request->user(),
            $request->only(['status', 'listing_type', 'filter', 'tab', 'is_auction', 'q']),
            $perPage
        );

        return ApiResponse::paginated(
            $products,
            ProductSummaryResource::collection($products->items()),
            'Lấy danh sách bài đăng thành công.'
        );
    }

    /**
     * Create a new product listing (M-SL-03).
     */
    public function store(StoreProductRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $imageFiles = $this->normalizeUploadedFiles($request->file('images', []));
        $labelImageFile = $request->file('label_image')
            ?? ($request->hasFile('label_image_url') ? $request->file('label_image_url') : null);
        $verificationImageFile = $request->file('verification_image')
            ?? ($request->hasFile('verification_image_url') ? $request->file('verification_image_url') : null);

        $isSubmittingForReview = $this->isSubmittingForPendingReview($request, $validated);
        $validated['submit_for_review'] = $isSubmittingForReview;

        if ($isSubmittingForReview) {
            $hasProductImages = ! empty($imageFiles)
                || $this->hasNonEmptyStringList($validated['image_urls'] ?? $request->input('image_urls'))
                || $this->hasNonEmptyStringList($validated['images'] ?? null);
            $hasLabelImage = $labelImageFile !== null
                || $this->hasNonEmptyString($validated['label_image_url'] ?? $request->input('label_image_url'));
            $hasVerificationImage = $verificationImageFile !== null
                || $this->hasNonEmptyString($validated['verification_image_url'] ?? $request->input('verification_image_url'));
            $isAuthenticityCommitted = filter_var(
                $validated['authenticity_committed'] ?? $request->input('authenticity_committed', false),
                FILTER_VALIDATE_BOOLEAN
            );

            if (! $hasProductImages || ! $hasLabelImage || ! $hasVerificationImage || ! $isAuthenticityCommitted) {
                return ApiResponse::error(
                    'Vui lòng tải lên đầy đủ ảnh sản phẩm, ảnh xác thực, ảnh định danh và xác nhận cam kết hàng thật trước khi gửi kiểm duyệt.',
                    422
                );
            }
        }

        $product = $this->sellerProductService->createListing(
            $request->user(),
            $validated,
            $imageFiles,
            $labelImageFile,
            $verificationImageFile
        );

        return ApiResponse::created(
            new ProductDetailResource($product),
            $isSubmittingForReview
                ? 'Đăng bán sản phẩm thành công.'
                : 'Lưu bản nháp sản phẩm thành công.'
        );
    }

    /**
     * Update product listing or resubmit rejected listing (M-SL-04).
     */
    public function update(UpdateProductRequest $request, int $id): JsonResponse
    {
        $product = Product::with('images')->findOrFail($id);

        if ((int) $product->seller_id !== (int) $request->user()->id) {
            return ApiResponse::error('Bạn không có quyền chỉnh sửa bài đăng này.', 403);
        }

        if ($product->isLockedAuctionListing()) {
            return ApiResponse::error('Sản phẩm đấu giá đã đăng không thể chỉnh sửa hoặc ẩn.', 422);
        }

        $validated = $request->validated();
        if (! array_key_exists('brand_name', $validated) && $request->filled('brand_name')) {
            $validated['brand_name'] = trim((string) $request->input('brand_name'));
        }
        if (! array_key_exists('condition_percent', $validated) && $request->filled('condition_percent')) {
            $rawPercent = $request->input('condition_percent');
            if (is_numeric($rawPercent)) {
                $validated['condition_percent'] = max(1, min(100, (int) $rawPercent));
            }
        }
        if (! array_key_exists('color', $validated) && $request->has('color')) {
            $trimmedColor = trim((string) $request->input('color'));
            $validated['color'] = $trimmedColor === '' ? null : mb_substr($trimmedColor, 0, 60);
        }
        if (
            ! array_key_exists('total_quantity', $validated)
            && ! array_key_exists('quantity', $validated)
            && ! array_key_exists('stock', $validated)
            && $request->filled('stock')
        ) {
            $validated['stock'] = max(1, (int) $request->input('stock'));
        }
        $imageFiles = $this->normalizeUploadedFiles($request->file('images', []));
        $labelImageFile = $request->file('label_image')
            ?? ($request->hasFile('label_image_url') ? $request->file('label_image_url') : null);
        $verificationImageFile = $request->file('verification_image')
            ?? ($request->hasFile('verification_image_url') ? $request->file('verification_image_url') : null);

        if ($labelImageFile !== null) {
            $storedPath = $labelImageFile->store('products/verification', 'public');
            $validated['label_image_url'] = '/api/v1/media/' . ltrim($storedPath, '/');
        }
        if ($verificationImageFile !== null) {
            $storedPath = $verificationImageFile->store('products/verification', 'public');
            $validated['verification_image_url'] = '/api/v1/media/' . ltrim($storedPath, '/');
        }

        if ($this->isSubmittingForPendingReview($request, $validated, $product)) {
            $hasProductImages = ! empty($imageFiles)
                || $this->hasNonEmptyStringList($validated['image_urls'] ?? $request->input('image_urls'))
                || $product->images->isNotEmpty();

            $incomingLabelUrl = $validated['label_image_url'] ?? $request->input('label_image_url');
            $hasLabelImage = $labelImageFile !== null
                || $this->hasNonEmptyString($incomingLabelUrl)
                || (! array_key_exists('label_image_url', $validated) && $this->hasNonEmptyString($product->label_image_url));

            $incomingVerificationUrl = $validated['verification_image_url'] ?? $request->input('verification_image_url');
            $hasVerificationImage = $verificationImageFile !== null
                || $this->hasNonEmptyString($incomingVerificationUrl)
                || (! array_key_exists('verification_image_url', $validated) && $this->hasNonEmptyString($product->verification_image_url));

            $rawCommitted = array_key_exists('authenticity_committed', $validated)
                ? $validated['authenticity_committed']
                : ($request->has('authenticity_committed')
                    ? $request->input('authenticity_committed')
                    : $product->authenticity_committed);
            $isAuthenticityCommitted = filter_var($rawCommitted, FILTER_VALIDATE_BOOLEAN);

            if (! $hasProductImages || ! $hasLabelImage || ! $hasVerificationImage || ! $isAuthenticityCommitted) {
                return ApiResponse::error(
                    'Vui lòng tải lên đầy đủ ảnh xác thực, ảnh định danh và xác nhận cam kết hàng thật trước khi gửi kiểm duyệt.',
                    422
                );
            }
        }

        $updatedProduct = $this->sellerProductService->updateOrResubmitListing(
            $request->user(),
            $product,
            $validated,
            $imageFiles
        );

        return ApiResponse::success(
            new ProductDetailResource($updatedProduct),
            'Cập nhật bài đăng thành công.'
        );
    }

    /**
     * Change listing visibility/status (APPROVED <-> HIDDEN, ARCHIVED, DRAFT) or quick-update price & stock.
     * PATCH /api/v1/seller/products/{id}/status
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:APPROVED,HIDDEN,ARCHIVED,DRAFT'],
            'price' => ['nullable', 'numeric', 'min:1000'],
            'available_quantity' => ['nullable', 'integer', 'min:0'],
            'total_quantity' => ['nullable', 'integer', 'min:0'],
            'stock_quantity' => ['nullable', 'integer', 'min:0'],
        ]);

        if (
            ! array_key_exists('status', $validated)
            && ! array_key_exists('price', $validated)
            && ! array_key_exists('available_quantity', $validated)
            && ! array_key_exists('total_quantity', $validated)
            && ! array_key_exists('stock_quantity', $validated)
        ) {
            return ApiResponse::error('Vui lòng cung cấp trạng thái, giá hoặc tồn kho cần cập nhật.', 422);
        }

        $product = Product::findOrFail($id);

        if ((int) $product->seller_id !== (int) $request->user()->id) {
            return ApiResponse::error('Bạn không có quyền thay đổi sản phẩm này.', 403);
        }

        if ($product->isLockedAuctionListing()) {
            return ApiResponse::error('Sản phẩm đấu giá đã đăng không thể chỉnh sửa hoặc ẩn.', 422);
        }

        $updated = $this->sellerProductService->quickUpdateSellerProduct(
            $request->user(),
            $product,
            $validated
        );

        return ApiResponse::success(
            new ProductDetailResource($updated),
            'Cập nhật sản phẩm thành công.'
        );
    }

    /**
     * Allow seller to manually start an approved SCHEDULED auction.
     * POST /api/v1/seller/products/{id}/start-auction
     */
    public function startAuction(Request $request, int $id): JsonResponse
    {
        try {
            $auction = $this->sellerProductService->startSellerAuction($request->user(), $id);
        } catch (InvalidStateTransitionException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }

        $auctionStatus = $auction->status instanceof \BackedEnum
            ? (string) $auction->status->value
            : (string) $auction->status;

        $auctionData = [
            'id' => $auction->id,
            'auction_code' => $auction->auction_code,
            'product_id' => $auction->product_id,
            'seller_id' => $auction->seller_id,
            'session_id' => $auction->session_id,
            'status' => $auctionStatus,
            'launch_mode' => strtoupper((string) ($auction->launch_mode ?? 'IMMEDIATE')),
            'duration_minutes' => (int) ($auction->duration_minutes ?? 15),
            'starting_price' => (float) $auction->starting_price,
            'min_bid_increment' => (float) $auction->min_bid_increment,
            'reserve_price' => $auction->reserve_price !== null ? (float) $auction->reserve_price : null,
            'current_highest_bid' => (float) ($auction->current_highest_bid ?? $auction->starting_price),
            'bid_count' => (int) $auction->bid_count,
            'auction_starts_at' => $auction->auction_starts_at?->toIso8601String(),
            'auction_ends_at' => $auction->auction_ends_at?->toIso8601String(),
        ];

        return ApiResponse::success(
            [
                'auction' => $auctionData,
                ...$auctionData,
            ],
            'Mở phiên đấu giá thành công.'
        );
    }

    /**
     * Determine whether the create/update request will submit the listing into PENDING moderation.
     *
     * @param  array<string, mixed>  $validated
     */
    protected function isSubmittingForPendingReview(
        Request $request,
        array $validated,
        ?Product $existingProduct = null
    ): bool {
        $saveAsDraft = filter_var(
            $validated['save_as_draft'] ?? $request->input('save_as_draft', false),
            FILTER_VALIDATE_BOOLEAN
        );
        if ($saveAsDraft) {
            return false;
        }

        $requestedStatus = strtoupper(trim((string) ($validated['status'] ?? $request->input('status', ''))));
        if ($requestedStatus === 'DRAFT' || $requestedStatus === 'HIDDEN' || $requestedStatus === 'ARCHIVED') {
            return false;
        }

        if (in_array($requestedStatus, ['PENDING', 'PENDING_REVIEW'], true)) {
            return true;
        }

        if ($existingProduct === null) {
            // New listings default to PENDING moderation unless explicitly saved as DRAFT
            return $requestedStatus === '';
        }

        $resubmit = filter_var(
            $validated['resubmit'] ?? $request->input('resubmit', false),
            FILTER_VALIDATE_BOOLEAN
        );
        if ($resubmit) {
            return true;
        }

        $currentStatus = $existingProduct->status instanceof \BackedEnum
            ? strtoupper((string) $existingProduct->status->value)
            : strtoupper((string) $existingProduct->status);

        return in_array($currentStatus, ['PENDING', 'PENDING_REVIEW', 'REJECTED'], true);
    }

    /**
     * @return array<int, mixed>
     */
    protected function normalizeUploadedFiles(mixed $files): array
    {
        if ($files === null) {
            return [];
        }

        if (is_array($files)) {
            return array_values(array_filter($files, static fn ($file): bool => $file !== null));
        }

        return [$files];
    }

    protected function hasNonEmptyString(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }

    protected function hasNonEmptyStringList(mixed $value): bool
    {
        if (! is_array($value)) {
            return false;
        }

        foreach ($value as $item) {
            if ($this->hasNonEmptyString($item)) {
                return true;
            }
        }

        return false;
    }
}
