<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AuctionStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Order\AddCartItemRequest;
use App\Http\Requests\Api\V1\Order\UpdateCartItemRequest;
use App\Models\Auction;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\User;
use App\Services\Auction\AuctionLifecycleService;
use App\Services\Order\CartService;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class CartController extends Controller
{
    private const AUCTION_TIMEZONE = AuctionLifecycleService::AUCTION_TIMEZONE;

    private const PAYMENT_DEADLINE_HOURS = AuctionLifecycleService::PAYMENT_DEADLINE_HOURS;

    public function __construct(
        protected CartService $cartService
    ) {}

    /**
     * Get grouped cart contents separated by store (M-CR-01),
     * including unexpired won auctions (12-hour payment window in Asia/Ho_Chi_Minh).
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $result = $this->cartService->getGroupedCart($user);
        $now = now(self::AUCTION_TIMEZONE);

        $activeWonAuctions = $this->getActiveWonAuctionsForUser($user, $now);

        // Index seller_groups by seller_id for clean merging
        $groupsBySellerId = [];
        $wonByProductId = $activeWonAuctions->keyBy('product_id');
        $mergedAuctionIds = [];

        foreach ($result['seller_groups'] ?? [] as $group) {
            $sellerId = (int) ($group['seller']['id'] ?? 0);
            $updatedItems = [];

            foreach ($group['items'] ?? [] as $item) {
                $productId = (int) ($item['product_id'] ?? 0);
                if ($wonByProductId->has($productId)) {
                    /** @var Auction $auction */
                    $auction = $wonByProductId->get($productId);
                    $updatedItems[] = $this->formatAuctionCartItem($auction, $now, $item['id'] ?? null);
                    $mergedAuctionIds[$auction->id] = true;
                } else {
                    $item['is_auction_item'] = false;
                    $item['auction_id'] = null;
                    $item['payment_deadline'] = null;
                    $item['unit_price'] = (float) ($item['price'] ?? 0);
                    $item['can_delete'] = true;
                    $updatedItems[] = $item;
                }
            }

            $group['items'] = $updatedItems;
            $groupsBySellerId[$sellerId] = $group;
        }

        $auctionItems = [];

        foreach ($activeWonAuctions as $auction) {
            $formatted = $this->formatAuctionCartItem($auction, $now);
            $auctionItems[] = $formatted;

            if (isset($mergedAuctionIds[$auction->id])) {
                continue;
            }

            $seller = $auction->seller;
            $sellerId = (int) $auction->seller_id;

            if (! isset($groupsBySellerId[$sellerId])) {
                $groupsBySellerId[$sellerId] = [
                    'seller' => [
                        'id' => $sellerId,
                        'display_name' => $seller?->display_name,
                        'shop_slug' => $seller?->sellerProfile?->shop_slug,
                        'avatar_url' => $seller?->profile?->avatar_url,
                        'trust_score' => (float) ($seller?->sellerProfile?->trust_score ?? 100.0),
                    ],
                    'items' => [],
                    'seller_subtotal' => 0.0,
                ];
            }

            $groupsBySellerId[$sellerId]['items'][] = $formatted;
        }

        // Recalculate totals accurately across all regular + won auction items
        $totalItemsCount = 0;
        $selectedCount = 0;
        $selectedSubtotal = 0.0;

        foreach ($groupsBySellerId as $sellerId => $group) {
            $sellerSubtotal = 0.0;

            foreach ($group['items'] as $item) {
                $qty = (int) ($item['quantity'] ?? 1);
                $lineTotal = round((float) ($item['line_total'] ?? ((float) ($item['unit_price'] ?? 0) * $qty)), 2);
                $sellerSubtotal = round($sellerSubtotal + $lineTotal, 2);
                $totalItemsCount += $qty;

                if (! empty($item['is_selected']) && ! empty($item['is_available'])) {
                    $selectedCount += $qty;
                    $selectedSubtotal = round($selectedSubtotal + $lineTotal, 2);
                }
            }

            $groupsBySellerId[$sellerId]['seller_subtotal'] = (float) $sellerSubtotal;
        }

        $result['total_items_count'] = $totalItemsCount;
        $result['selected_items_count'] = $selectedCount;
        $result['selected_subtotal'] = (float) $selectedSubtotal;
        $result['seller_groups'] = array_values($groupsBySellerId);
        $result['auction_items'] = $auctionItems;

        return ApiResponse::success($result, 'Lấy danh sách giỏ hàng thành công.');
    }

    /**
     * Add product to cart (M-CR-01 / OF-01).
     */
    public function storeItem(AddCartItemRequest $request): JsonResponse
    {
        $item = $this->cartService->addItem(
            $request->user(),
            (int) $request->input('product_id'),
            (int) $request->input('quantity', 1)
        );

        return ApiResponse::created($item, 'Thêm sản phẩm vào giỏ hàng thành công.');
    }

    /**
     * Update quantity or selected status of cart item.
     * Blocks changing quantity on unexpired won auction items.
     */
    public function updateItem(UpdateCartItemRequest $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $lockedAuction = $this->findLockedAuctionForCartItemAction($user, $id, $request);
        if ($lockedAuction !== null) {
            if (array_key_exists('quantity', $validated) || $request->has('quantity')) {
                return ApiResponse::error(
                    'AUCTION_ITEM_QUANTITY_LOCKED',
                    'Không thể thay đổi số lượng sản phẩm thắng đấu giá khi còn hạn thanh toán 12 giờ.',
                    422
                );
            }

            // If this is a virtual won-auction item (no cart_items row), block direct cart mutation
            $cart = Cart::where('user_id', $user->id)->first();
            $hasCartItemRow = $cart !== null && $id > 0 && CartItem::where('cart_id', $cart->id)->where('id', $id)->exists();
            if (! $hasCartItemRow) {
                return ApiResponse::error(
                    'AUCTION_ITEM_LOCKED',
                    'Không thể chỉnh sửa sản phẩm thắng đấu giá khi còn hạn thanh toán 12 giờ.',
                    422
                );
            }
        }

        $item = $this->cartService->updateItem(
            $user,
            $id,
            $validated
        );

        return ApiResponse::success($item, 'Cập nhật món đồ trong giỏ hàng thành công.');
    }

    /**
     * Remove item from cart.
     * Blocks deleting unexpired won auction items.
     */
    public function destroyItem(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $lockedAuction = $this->findLockedAuctionForCartItemAction($user, $id, $request);
        if ($lockedAuction !== null) {
            return ApiResponse::error(
                'AUCTION_ITEM_DELETE_FORBIDDEN',
                'Không thể xóa sản phẩm thắng đấu giá khỏi giỏ hàng khi còn hạn thanh toán 12 giờ.',
                422
            );
        }

        $this->cartService->removeItem($user, $id);

        return ApiResponse::success(null, 'Xóa sản phẩm khỏi giỏ hàng thành công.');
    }

    /**
     * Query all auctions won by the user that are still within their 12-hour payment deadline
     * and awaiting checkout/payment.
     *
     * @return Collection<int, Auction>
     */
    protected function getActiveWonAuctionsForUser(User $user, Carbon $now): Collection
    {
        $auctions = Auction::query()
            ->where('winner_id', $user->id)
            ->whereIn('status', [AuctionStatus::ENDED->value, AuctionStatus::COMPLETED->value])
            ->with([
                'product.primaryImage',
                'product.images',
                'product.category',
                'seller.profile',
                'seller.sellerProfile',
                'order',
            ])
            ->orderByDesc('closed_at')
            ->orderByDesc('id')
            ->get();

        return $auctions->filter(function (Auction $auction) use ($now): bool {
            return $this->isUnexpiredAwaitingPaymentAuction($auction, $now);
        })->values();
    }

    /**
     * Check whether a won auction is still awaiting payment within its 12-hour deadline.
     */
    protected function isUnexpiredAwaitingPaymentAuction(Auction $auction, Carbon $now): bool
    {
        if (! $auction->product) {
            return false;
        }

        $statusVal = $auction->status instanceof AuctionStatus
            ? $auction->status->value
            : (string) $auction->status;

        if (! in_array($statusVal, [AuctionStatus::ENDED->value, AuctionStatus::COMPLETED->value], true)) {
            return false;
        }

        if ($auction->order !== null) {
            $orderStatus = $auction->order->order_status instanceof OrderStatus
                ? $auction->order->order_status->value
                : (string) $auction->order->order_status;
            $paymentStatus = $auction->order->payment_status instanceof PaymentStatus
                ? $auction->order->payment_status->value
                : (string) $auction->order->payment_status;

            if ($orderStatus !== OrderStatus::PENDING_PAYMENT->value || $paymentStatus !== PaymentStatus::UNPAID->value) {
                return false;
            }
        }

        $deadline = $this->resolveAuctionPaymentDeadline($auction);

        return $deadline !== null && $deadline->gt($now);
    }

    /**
     * Resolve payment_deadline = auction_ends_at + 12 hours in Asia/Ho_Chi_Minh timezone.
     */
    protected function resolveAuctionPaymentDeadline(Auction $auction): ?Carbon
    {
        $baseTime = $auction->auction_ends_at ?? $auction->closed_at;
        if (! $baseTime) {
            return null;
        }

        return Carbon::instance($baseTime)
            ->copy()
            ->setTimezone(self::AUCTION_TIMEZONE)
            ->addHours(self::PAYMENT_DEADLINE_HOURS);
    }

    /**
     * Format a won auction as a locked cart item payload.
     */
    protected function formatAuctionCartItem(Auction $auction, Carbon $now, ?int $existingCartItemId = null): array
    {
        $product = $auction->product;
        $deadline = $this->resolveAuctionPaymentDeadline($auction);
        $unitPrice = round(
            (float) ((float) $auction->current_highest_bid > 0 ? $auction->current_highest_bid : $auction->starting_price),
            2
        );
        $primaryImageUrl = $product->primaryImage?->image_url
            ?? $product->images?->first()?->image_url;

        return [
            'id' => $existingCartItemId ?? -$auction->id,
            'is_auction_item' => true,
            'auction_id' => $auction->id,
            'auction_code' => $auction->auction_code,
            'payment_deadline' => $deadline?->toIso8601String(),
            'remaining_payment_seconds' => $deadline !== null
                ? max(0, $deadline->getTimestamp() - $now->getTimestamp())
                : 0,
            'unit_price' => $unitPrice,
            'price' => $unitPrice,
            'quantity' => 1,
            'can_delete' => false,
            'product_id' => $product->id,
            'product_code' => $product->product_code,
            'title' => $product->title,
            'slug' => $product->slug,
            'condition' => $product->condition?->value ?? (string) $product->condition,
            'available_quantity' => 1,
            'stock_quantity' => 1,
            'is_sold_out' => false,
            'is_selected' => true,
            'is_available' => true,
            'primary_image_url' => $primaryImageUrl,
            'line_total' => $unitPrice,
        ];
    }

    /**
     * Determine whether an update/delete cart item request targets an unexpired won auction owned by the user.
     */
    protected function findLockedAuctionForCartItemAction(User $user, int $id, Request $request): ?Auction
    {
        $now = now(self::AUCTION_TIMEZONE);
        $activeWonAuctions = $this->getActiveWonAuctionsForUser($user, $now);

        if ($activeWonAuctions->isEmpty()) {
            return null;
        }

        // 1. Explicit auction_id in request payload/query
        if ($request->filled('auction_id')) {
            $requestedAuctionId = (int) $request->input('auction_id');
            $matched = $activeWonAuctions->firstWhere('id', $requestedAuctionId);
            if ($matched !== null) {
                return $matched;
            }
        }

        // 2. Virtual auction item ID (-auction_id)
        if ($id < 0) {
            return $activeWonAuctions->firstWhere('id', abs($id));
        }

        // 3. Existing cart_items row belonging to the user whose product is an active won auction
        $cart = Cart::where('user_id', $user->id)->first();
        if ($cart !== null) {
            $cartItem = CartItem::where('cart_id', $cart->id)->where('id', $id)->first();
            if ($cartItem !== null) {
                return $activeWonAuctions->firstWhere('product_id', (int) $cartItem->product_id);
            }
        }

        // 4. Fallback: caller passed positive auction_id directly when no matching cart_items row exists
        return $activeWonAuctions->firstWhere('id', $id);
    }
}

