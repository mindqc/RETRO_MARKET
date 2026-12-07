<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProductCondition;
use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\Governance\ProductModerationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ModerationController extends Controller
{
    public function __construct(
        protected ProductModerationService $moderationService
    ) {}

    /**
     * Display the Product Moderation Queue (Screen A-MD-01).
     */
    public function productQueue(Request $request): View
    {
        $activeTab = $request->input('tab');
        if (! in_array($activeTab, ['buy_now', 'auction'], true)) {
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

        $query = Product::query()
            ->with(['seller', 'category', 'brand', 'images'])
            ->where('status', ProductStatus::PENDING_REVIEW);

        // Filter: Search (code or title)
        if ($search = trim($request->input('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'ilike', "%{$search}%")
                    ->orWhere('product_code', 'ilike', "%{$search}%");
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

        $products = $query->latest('id')->paginate(12)->withQueryString();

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
            'filters' => $request->only(['tab', 'search', 'listing_type', 'condition', 'category_id', 'brand_id']),
        ]);
    }

    /**
     * Display Product Moderation Detail with Split-Pane Evidence & Defect Inspection (Screen A-MD-02).
     */
    public function productDetail(int $id): View
    {
        $product = Product::with([
            'seller.profile',
            'category',
            'brand',
            'images',
            'moderationLogs' => fn ($q) => $q->with('moderator')->latest('id'),
        ])->findOrFail($id);

        return view('admin.moderation.products.show', [
            'product' => $product,
        ]);
    }

    /**
     * Approve product listing (DEC-05).
     */
    public function approve(Request $request, int $id): RedirectResponse
    {
        $product = Product::findOrFail($id);

        $expectedCriteriaCount = $product->listing_type === 'AUCTION' ? 5 : 4;

        $validated = $request->validate([
            'verification_level' => ['nullable', 'string', 'in:COMMUNITY_REPORTED,MODERATOR_REVIEWED,EXPERT_VERIFIED'],
            'reason' => ['nullable', 'string', 'max:500'],
            'criteria_checked' => ['required', 'array', "size:{$expectedCriteriaCount}"],
            'criteria_checked.*' => ['required', 'string', 'distinct'],
        ], [
            'criteria_checked.required' => 'Vui lòng xác nhận đầy đủ các tiêu chuẩn kiểm duyệt bắt buộc.',
            'criteria_checked.array' => 'Vui lòng xác nhận đầy đủ các tiêu chuẩn kiểm duyệt bắt buộc.',
            'criteria_checked.size' => 'Vui lòng xác nhận đầy đủ tất cả tiêu chuẩn kiểm duyệt bắt buộc trước khi duyệt.',
        ]);

        /** @var \App\Models\User $user */
        $user = Auth::guard('web')->user();

        $this->moderationService->approveProduct(
            moderator: $user,
            product: $product,
            verificationLevel: $validated['verification_level'] ?? 'MODERATOR_REVIEWED',
            reason: $validated['reason'] ?? 'Sản phẩm đã được kiểm duyệt đạt chuẩn chất lượng.'
        );

        if (method_exists($product, 'auction')) {
            $auction = $product->auction()->first();

            if ($auction !== null) {
                $statusEnumClass = $auction->status instanceof \BackedEnum
                    ? $auction->status::class
                    : (enum_exists(\App\Enums\AuctionStatus::class) ? \App\Enums\AuctionStatus::class : null);

                $currentStatus = $auction->status instanceof \BackedEnum
                    ? (string) $auction->status->value
                    : (string) $auction->status;

                if (in_array(strtoupper($currentStatus), ['PENDING_REVIEW', 'PENDING', 'PENDING_APPROVAL'], true)) {
                    $startsAt = $auction->starts_at ?? $auction->start_time ?? $auction->auction_starts_at ?? null;
                    $isUpcoming = $startsAt !== null && now()->lt(\Illuminate\Support\Carbon::parse($startsAt));

                    $preferredStatuses = $isUpcoming
                        ? ['SCHEDULED', 'UPCOMING', 'ACTIVE', 'LIVE', 'OPEN']
                        : ['ACTIVE', 'LIVE', 'OPEN', 'ONGOING', 'RUNNING', 'SCHEDULED'];

                    $targetStatus = $isUpcoming ? 'SCHEDULED' : 'ACTIVE';

                    if ($statusEnumClass !== null && is_subclass_of($statusEnumClass, \BackedEnum::class)) {
                        $caseMap = [];
                        foreach ($statusEnumClass::cases() as $case) {
                            $caseMap[strtoupper((string) $case->value)] = $case;
                        }

                        foreach ($preferredStatuses as $candidate) {
                            if (isset($caseMap[$candidate])) {
                                $targetStatus = $caseMap[$candidate];
                                break;
                            }
                        }
                    }

                    $auction->status = $targetStatus;
                    $auction->save();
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

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'reason.required' => 'Bắt buộc phải nhập lý do khi từ chối sản phẩm (DEC-05).',
            'reason.min' => 'Lý do từ chối phải chứa tối thiểu 5 ký tự để hướng dẫn người bán sửa bài.',
        ]);

        /** @var \App\Models\User $user */
        $user = Auth::guard('web')->user();

        $this->moderationService->rejectOrHideProduct(
            moderator: $user,
            product: $product,
            action: 'REJECTED',
            reason: $validated['reason']
        );

        return redirect()->route('admin.moderation.products.index')
            ->with('success', "Đã từ chối bài đăng '{$product->title}'. Lý do đã được gửi tới người bán.");
    }
}
