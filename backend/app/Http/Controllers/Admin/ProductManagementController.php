<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProductCondition;
use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\Governance\ProductModerationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class ProductManagementController extends Controller
{
    public function __construct(
        protected ProductModerationService $moderationService
    ) {}

    /**
     * Display Master Product Inventory for live/on-app products (Screen A-PR-01).
     */
    public function index(Request $request): View
    {
        $excludedStatuses = [
            ProductStatus::DRAFT->value,
            ProductStatus::PENDING_REVIEW->value,
            ProductStatus::REJECTED->value,
        ];

        $hasDiscountColumn = Schema::hasColumn('products', 'discount_percent');

        $query = Product::query()
            ->with(['seller', 'category', 'brand', 'images'])
            ->whereNotIn('status', $excludedStatuses);

        // Filter: Status (on-app statuses only)
        if ($status = trim((string) $request->input('status', ''))) {
            $normalizedStatus = match (strtoupper($status)) {
                'ACTIVE', 'AVAILABLE', 'APPROVED' => ProductStatus::APPROVED->value,
                default => strtoupper($status),
            };

            if (! in_array($normalizedStatus, $excludedStatuses, true)) {
                $query->where('status', $normalizedStatus);
            }
        }

        // Filter: Seller
        if ($sellerId = $request->input('seller_id')) {
            $query->where('seller_id', $sellerId);
        }

        // Filter: Discount (all / has_discount / no_discount)
        $discount = trim((string) $request->input('discount', 'all'));
        if ($hasDiscountColumn) {
            if ($discount === 'has_discount') {
                $query->where('discount_percent', '>', 0);
            } elseif ($discount === 'no_discount') {
                $query->where(function ($q) {
                    $q->whereNull('discount_percent')
                        ->orWhere('discount_percent', '<=', 0);
                });
            }
        }

        // Filter: Condition (5 levels)
        if ($condition = $request->input('condition')) {
            $query->where('condition', $condition);
        }

        // Filter: Listing Type
        if ($listingType = $request->input('listing_type')) {
            $query->where('listing_type', $listingType);
        }

        // Filter: Category
        if ($categoryId = $request->input('category_id')) {
            $query->where('category_id', $categoryId);
        }

        // Filter: Brand
        if ($brandId = $request->input('brand_id')) {
            $query->where('brand_id', $brandId);
        }

        // Filter: Search (code, title, seller)
        if ($search = trim($request->input('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'ilike', "%{$search}%")
                    ->orWhere('product_code', 'ilike', "%{$search}%")
                    ->orWhereHas('seller', function ($sq) use ($search) {
                        $sq->where('display_name', 'ilike', "%{$search}%")
                            ->orWhere('email', 'ilike', "%{$search}%");
                    });
            });
        }

        $products = $query->latest('id')->paginate(15)->withQueryString();

        $sellerIds = Product::query()
            ->whereNotIn('status', $excludedStatuses)
            ->distinct()
            ->pluck('seller_id')
            ->filter();

        $sellers = User::query()
            ->whereIn('id', $sellerIds)
            ->orderBy('display_name')
            ->get(['id', 'display_name', 'email']);

        $categories = Category::whereNull('parent_id')->with('children')->orderBy('name')->get();
        $brands = Brand::orderBy('name')->get();
        $conditions = ProductCondition::cases();
        $statuses = array_values(array_filter(
            ProductStatus::cases(),
            static fn (ProductStatus $case): bool => ! in_array($case->value, $excludedStatuses, true)
        ));

        $stats = [
            'selling' => Product::query()
                ->where('status', ProductStatus::APPROVED)
                ->count(),
            'discounted' => $hasDiscountColumn
                ? Product::query()
                    ->whereNotIn('status', $excludedStatuses)
                    ->where('discount_percent', '>', 0)
                    ->count()
                : 0,
            'hidden' => Product::query()
                ->where('status', ProductStatus::HIDDEN)
                ->count(),
            'sold' => Product::query()
                ->where('status', ProductStatus::SOLD)
                ->count(),
        ];

        return view('admin.products.index', [
            'products' => $products,
            'sellers' => $sellers,
            'categories' => $categories,
            'brands' => $brands,
            'conditions' => $conditions,
            'statuses' => $statuses,
            'stats' => $stats,
            'filters' => $request->only([
                'status',
                'seller_id',
                'discount',
                'condition',
                'listing_type',
                'category_id',
                'brand_id',
                'search',
            ]),
        ]);
    }

    /**
     * View detailed product record and full moderation logs.
     */
    public function show(int $id): View
    {
        $product = Product::with([
            'seller.profile',
            'category',
            'brand',
            'images',
            'moderationLogs' => fn ($q) => $q->with('moderator')->latest('id'),
        ])->findOrFail($id);

        return view('admin.products.show', [
            'product' => $product,
        ]);
    }

    /**
     * Update product promotion discount percentage (0-50%) and featured flag.
     */
    public function updatePromotion(Request $request, int $id): RedirectResponse
    {
        $product = Product::findOrFail($id);

        $validated = $request->validate([
            'discount_percent' => ['required', 'integer', 'min:0', 'max:50'],
            'is_featured' => ['nullable'],
        ], [
            'discount_percent.required' => 'Vui lòng nhập phần trăm giảm giá.',
            'discount_percent.integer' => 'Phần trăm giảm giá phải là số nguyên.',
            'discount_percent.min' => 'Phần trăm giảm giá tối thiểu là 0%.',
            'discount_percent.max' => 'Phần trăm giảm giá tối đa là 50%.',
        ]);

        $product->update([
            'discount_percent' => (int) $validated['discount_percent'],
            'is_featured' => $request->boolean('is_featured'),
        ]);

        return back()->with('success', "Đã cập nhật ưu đãi cho sản phẩm '{$product->title}' thành công.");
    }

    /**
     * Administratively hide violating product listing (BR-PR-04).
     */
    public function hide(Request $request, int $id): RedirectResponse
    {
        $product = Product::findOrFail($id);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'reason.required' => 'Bắt buộc phải nhập lý do khi ẩn sản phẩm.',
            'reason.min' => 'Lý do phải có tối thiểu 5 ký tự.',
        ]);

        /** @var \App\Models\User $user */
        $user = Auth::guard('web')->user();

        $this->moderationService->rejectOrHideProduct(
            moderator: $user,
            product: $product,
            action: 'HIDDEN',
            reason: $validated['reason']
        );

        return back()->with('success', "Đã tạm ẩn sản phẩm '{$product->title}' do vi phạm chính sách.");
    }

    /**
     * Restore visibility of previously hidden product.
     */
    public function unhide(Request $request, int $id): RedirectResponse
    {
        $product = Product::findOrFail($id);

        /** @var \App\Models\User $user */
        $user = Auth::guard('web')->user();

        $this->moderationService->approveProduct(
            moderator: $user,
            product: $product,
            verificationLevel: $product->verification_level ?? 'MODERATOR_REVIEWED',
            reason: $request->input('reason', 'Khôi phục hiển thị sản phẩm sau khi rà soát tuân thủ.')
        );

        return back()->with('success', "Đã khôi phục hiển thị sản phẩm '{$product->title}'.");
    }
}
