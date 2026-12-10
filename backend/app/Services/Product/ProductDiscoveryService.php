<?php

namespace App\Services\Product;

use App\Enums\ProductStatus;
use App\Exceptions\ResourceNotAvailableException;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ProductDiscoveryService
{
    /**
     * Search and filter approved public products with multi-criteria on PostgreSQL 18 (M-DS-02 / BR-PR-02).
     */
    public function searchPublicProducts(array $filters, ?User $viewer = null, int $perPage = 12): LengthAwarePaginator
    {
        $query = Product::query()
            ->where('status', ProductStatus::APPROVED)
            ->where('available_quantity', '>', 0)
            ->with(['primaryImage', 'seller.profile', 'seller.sellerProfile', 'category', 'brand', 'activeAuction', 'latestAuction']);

        // 1. Text Search strictly in products.title, category.name, and brand.name (exclude description & defect_description)
        $rawKeyword = trim((string) (
            $filters['q']
            ?? $filters['keyword']
            ?? $filters['search']
            ?? ''
        ));
        if ($rawKeyword !== '') {
            $kw = '%' . $rawKeyword . '%';
            $query->where(function ($q) use ($kw) {
                $q->where('products.title', 'ILIKE', $kw)
                    ->orWhereHas('category', fn ($cq) => $cq->where('name', 'ILIKE', $kw))
                    ->orWhereHas('brand', fn ($bq) => $bq->where('name', 'ILIKE', $kw));
            });
        }

        // 2. Category Filter (including all child categories)
        if (! empty($filters['category_id'])) {
            $catId = (int) $filters['category_id'];
            $childIds = Category::where('parent_id', $catId)->pluck('id')->toArray();
            $allCategoryIds = array_merge([$catId], $childIds);
            $query->whereIn('category_id', $allCategoryIds);
        }

        // 3. Brand Filter (independent of category_id and keyword)
        $brandId = isset($filters['brand_id']) && $filters['brand_id'] !== ''
            ? (int) $filters['brand_id']
            : null;
        $query->when($brandId !== null && $brandId > 0, fn ($q) => $q->where('brand_id', $brandId));

        // 4. Listing Type Filter (FIXED_PRICE, AUCTION)
        if (! empty($filters['listing_type'])) {
            $query->where('listing_type', strtoupper($filters['listing_type']));
        }

        // 5. Condition Filter (LIKE_NEW, GOOD, FAIR, VINTAGE_WORN)
        if (! empty($filters['condition'])) {
            $query->where('condition', $filters['condition']);
        }

        // 6. Verification Level
        if (! empty($filters['verification_level'])) {
            $query->where('verification_level', $filters['verification_level']);
        }

        // 7. Price Range Filter
        if (isset($filters['min_price']) && is_numeric($filters['min_price'])) {
            $query->where('price', '>=', (float) $filters['min_price']);
        }
        if (isset($filters['max_price']) && is_numeric($filters['max_price'])) {
            $query->where('price', '<=', (float) $filters['max_price']);
        }

        // 8. Sorting (prioritize FIXED_PRICE on default newest listing when listing_type is unspecified)
        match ($filters['sort'] ?? 'newest') {
            'price_asc' => $query->orderBy('price', 'asc')->orderByDesc('id'),
            'price_desc' => $query->orderBy('price', 'desc')->orderByDesc('id'),
            'popular' => $query->orderByDesc('favorite_count')->orderByDesc('id'),
            default => (empty($filters['listing_type'])
                ? $query->orderByRaw("CASE WHEN listing_type = 'FIXED_PRICE' THEN 0 ELSE 1 END")
                    ->orderByDesc('approved_at')
                    ->orderByDesc('id')
                : $query->orderByDesc('approved_at')->orderByDesc('id')),
        };

        $products = $query->paginate($perPage);

        // Attach viewer flags (is_favorited, is_owner)
        if ($viewer) {
            $favoritedIds = $viewer->favorites()->pluck('product_id')->flip()->toArray();
            $products->getCollection()->each(function (Product $product) use ($favoritedIds, $viewer) {
                $product->is_favorited = isset($favoritedIds[$product->id]);
                $product->is_owner = ($product->seller_id === $viewer->id);
            });
        } else {
            $products->getCollection()->each(function (Product $product) {
                $product->is_favorited = false;
                $product->is_owner = false;
            });
        }

        return $products;
    }

    /**
     * Get detailed product information with access control on unapproved items (M-PR-01 / BR-PR-02).
     *
     * @throws ResourceNotAvailableException
     */
    public function getProductDetail(int $productId, ?User $viewer = null): array
    {
        $product = Product::query()
            ->with([
                'images' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('sort_order'),
                'seller.profile',
                'seller.sellerProfile',
                'category',
                'brand',
                'activeAuction',
                'latestAuction',
                'moderationLogs.moderator',
            ])
            ->find($productId);

        if (! $product) {
            throw new ResourceNotAvailableException('Sản phẩm yêu cầu không tồn tại hoặc đã bị xóa.');
        }

        $status = $product->status instanceof ProductStatus ? $product->status->value : (string) $product->status;

        // Unapproved products (DRAFT, PENDING_REVIEW, REJECTED, HIDDEN) are only visible to owner or internal staff
        if (! in_array($status, ['APPROVED', 'SOLD'], true)) {
            $canView = $viewer && ($viewer->id === $product->seller_id || $viewer->isInternalStaff());
            if (! $canView) {
                throw new ResourceNotAvailableException('Sản phẩm này chưa được phê duyệt hoặc đang tạm ẩn.');
            }
        }

        $isOwner = $viewer ? ($viewer->id === $product->seller_id) : false;
        $isFavorited = $viewer ? $viewer->favorites()->where('product_id', $product->id)->exists() : false;
        $canViewLogs = $isOwner || ($viewer && $viewer->isInternalStaff());

        // Related Products (up to 4 approved in-stock products in the same category & listing type)
        $relatedProducts = Product::query()
            ->where('category_id', $product->category_id)
            ->where('id', '!=', $product->id)
            ->where('status', ProductStatus::APPROVED)
            ->where('listing_type', $product->listing_type)
            ->where('available_quantity', '>', 0)
            ->with(['primaryImage', 'seller.profile', 'seller.sellerProfile'])
            ->latest('approved_at')
            ->limit(4)
            ->get();

        return [
            'product' => $product,
            'is_owner' => $isOwner,
            'is_favorited' => $isFavorited,
            'can_view_logs' => $canViewLogs,
            'related_products' => $relatedProducts,
        ];
    }
}
