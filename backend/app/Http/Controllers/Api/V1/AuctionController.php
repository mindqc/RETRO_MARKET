<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AuctionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auction\PlaceBidRequest;
use App\Http\Requests\Api\V1\Auction\RelistAuctionRequest;
use App\Http\Resources\Api\V1\AuctionBidResource;
use App\Http\Resources\Api\V1\AuctionCardResource;
use App\Http\Resources\Api\V1\AuctionDetailResource;
use App\Http\Resources\Api\V1\OrderResource;
use App\Models\Product;
use App\Models\User;
use App\Services\Auction\AuctionBiddingService;
use App\Services\Auction\AuctionLifecycleService;
use App\Services\Auction\AuctionQueryService;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuctionController extends Controller
{
    public function __construct(
        protected AuctionQueryService $queryService,
        protected AuctionBiddingService $biddingService,
        protected AuctionLifecycleService $lifecycleService
    ) {}

    /**
     * List auctions for Hub tabs: live, ending_soon, upcoming, completed (M-AC-01).
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->input('per_page', 12);
        $paginator = $this->queryService->listHubAuctions($request->all(), $request->user(), $perPage);

        return ApiResponse::paginated(
            $paginator,
            AuctionCardResource::collection($paginator->items()),
            'Lấy danh sách phiên đấu giá thành công.'
        );
    }

    /**
     * Create a new live/active auction directly (POST /api/v1/auctions).
     * Persists status = ACTIVE, current_highest_bid = starting_price, valid end_time,
     * and returns the complete auction room payload with the real database id.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'title' => ['required_without:product_id', 'nullable', 'string', 'min:5', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category_id' => ['nullable', 'integer'],
            'brand_id' => ['nullable', 'integer'],
            'condition' => ['nullable', 'string', 'in:NEW_WITH_TAGS,LIKE_NEW,GOOD,FAIR,VINTAGE_WORN'],
            'defect_info' => ['nullable', 'string', 'max:2000'],
            'starting_price' => ['required', 'numeric', 'min:1000'],
            'min_bid_increment' => ['nullable', 'numeric', 'min:1000'],
            'reserve_price' => ['nullable', 'numeric', 'gte:starting_price'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:10080'],
            'end_time' => ['nullable', 'date'],
            'auction_ends_at' => ['nullable', 'date'],
            'auction_starts_at' => ['nullable', 'date'],
            'session_id' => ['nullable', 'integer'],
            'image_urls' => ['nullable', 'array'],
            'image_urls.*' => ['nullable', 'string', 'max:500'],
            'images' => ['nullable', 'array', 'max:10'],
            'images.*' => ['file', 'image', 'max:5120'],
        ]);

        $uploadedFiles = $request->file('images', []);
        if (! is_array($uploadedFiles)) {
            $uploadedFiles = $uploadedFiles ? [$uploadedFiles] : [];
        }

        $auction = $this->lifecycleService->createAuction(
            $request->user(),
            $validated,
            $uploadedFiles
        );

        $room = $this->queryService->getAuctionRoomDetail($auction->id, $request->user());
        $payload = array_merge(['id' => $auction->id], $this->buildRoomPayload($room, $request->user()));

        return ApiResponse::created(
            $payload,
            'Tạo phiên đấu giá thành công.'
        );
    }

    /**
     * List user's personal auction tabs: participating, watchlist, won (M-AC-02).
     */
    public function mine(Request $request): JsonResponse
    {
        $tab = $request->input('tab', 'participating');
        $perPage = (int) $request->input('per_page', 12);
        $paginator = $this->queryService->listMyAuctions($request->user(), $tab, $perPage);

        return ApiResponse::paginated(
            $paginator,
            AuctionCardResource::collection($paginator->items()),
            'Lấy danh sách hoạt động đấu giá cá nhân thành công.'
        );
    }

    /**
     * Get auction room detail (M-AC-03).
     * Guarantees expired LIVE/ACTIVE auctions are finalized immediately before returning room state.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $viewer = $request->user();
        $this->lifecycleService->finalizeIfExpired($id, $viewer);
        $room = $this->queryService->getAuctionRoomDetail($id, $viewer);
        $payload = $this->buildRoomPayload($room, $viewer);

        return ApiResponse::success(
            $payload,
            'Lấy chi tiết phòng đấu giá thành công.'
        );
    }

    /**
     * Explicitly trigger idempotent settlement for an expired auction and return synchronized room state.
     */
    public function settle(Request $request, int $id): JsonResponse
    {
        $viewer = $request->user();
        $this->lifecycleService->finalizeIfExpired($id, $viewer);
        $room = $this->queryService->getAuctionRoomDetail($id, $viewer);
        $payload = $this->buildRoomPayload($room, $viewer);

        $message = match ($payload['status']) {
            'ENDED', 'COMPLETED' => 'Phiên đấu giá đã được chốt thành công. Sản phẩm đang chờ người thắng thanh toán trong vòng 12 giờ.',
            'UNSOLD', 'ENDED_UNSOLD' => 'Phiên đấu giá đã kết thúc không có người mua hợp lệ.',
            'WINNER_DEFAULTED' => 'Đơn hàng thắng đấu giá đã quá hạn thanh toán 12 giờ.',
            default => 'Phiên đấu giá chưa đến thời điểm chốt.',
        };

        return ApiResponse::success($payload, $message);
    }

    /**
     * Build a consistent auction room payload with ISO-8601 Asia/Ho_Chi_Minh timestamps and role-scoped order visibility.
     */
    protected function buildRoomPayload(array $room, ?User $viewer): array
    {
        $auction = $room['auction'];
        $statusVal = $auction->status instanceof AuctionStatus
            ? $auction->status->value
            : (string) $auction->status;
        $isWinner = ($viewer !== null && $auction->winner_id !== null && (int) $viewer->id === (int) $auction->winner_id);
        $isStaff = ($viewer !== null && $viewer->isInternalStaff());
        $canViewOrder = $room['is_owner'] || $isWinner || $isStaff;

        $now = now(AuctionLifecycleService::AUCTION_TIMEZONE);
        $order = null;
        if ($canViewOrder) {
            $order = $auction->relationLoaded('order') ? $auction->order : $auction->order()->first();
        }

        $hasWinner = $auction->winner_id !== null
            && in_array($statusVal, [AuctionStatus::ENDED->value, AuctionStatus::COMPLETED->value], true);

        $calculatedDeadline = $hasWinner
            ? $this->lifecycleService->calculatePaymentDeadline($auction)
            : null;

        if ($order) {
            $winnerOrderStatus = $order->order_status?->value ?? (string) $order->order_status;
            $deadlineCarbon = $order->payment_expires_at !== null
                ? Carbon::instance($order->payment_expires_at)->copy()->setTimezone(AuctionLifecycleService::AUCTION_TIMEZONE)
                : $calculatedDeadline;
        } elseif ($hasWinner) {
            $winnerOrderStatus = 'PENDING_PAYMENT';
            $deadlineCarbon = $calculatedDeadline;
        } else {
            $winnerOrderStatus = null;
            $deadlineCarbon = null;
        }

        $paymentDeadline = $deadlineCarbon?->toIso8601String();
        $remainingPaymentSeconds = ($winnerOrderStatus === 'PENDING_PAYMENT' && $deadlineCarbon !== null)
            ? max(0, $deadlineCarbon->getTimestamp() - $now->getTimestamp())
            : 0;
        $userParticipation = $room['user_participation'] ?? ($isWinner ? 'WINNER' : 'SPECTATOR');

        return [
            'auction' => new AuctionDetailResource($auction),
            'status' => $statusVal,
            'user_participation' => $userParticipation,
            'winner_id' => $auction->winner_id,
            'winner_order_id' => $order?->id,
            'winner_order_status' => $winnerOrderStatus,
            'payment_deadline' => $paymentDeadline,
            'remaining_payment_seconds' => $remainingPaymentSeconds,
            'server_time' => $now->toIso8601String(),
            'minimum_next_bid' => $room['minimum_next_bid'],
            'has_reserve_price' => $room['has_reserve_price'],
            'reserve_price_met' => $room['reserve_price_met'],
            'reserve_price' => $room['reserve_price'],
            'is_owner' => $room['is_owner'],
            'is_watching' => $room['is_watching'],
            'is_leading' => $room['is_leading'],
            'recent_bids' => AuctionBidResource::collection($room['recent_bids']),
        ];
    }

    /**
     * List all bids of an auction with pagination.
     */
    public function bids(Request $request, int $id): JsonResponse
    {
        $perPage = (int) $request->input('per_page', 20);
        $paginator = $this->queryService->listAuctionBids($id, $perPage);

        return ApiResponse::paginated(
            $paginator,
            AuctionBidResource::collection($paginator->items()),
            'Lấy lịch sử đặt giá thành công.'
        );
    }

    /**
     * Place a concurrent bid on an active auction (M-AC-04 / BR-AU-03).
     */
    public function placeBid(PlaceBidRequest $request, int $id): JsonResponse
    {
        $result = $this->biddingService->placeBid(
            $request->user(),
            $id,
            $request->input('bid_amount')
        );

        $auction = $result['auction'];
        $auction->loadMissing([
            'product.images',
            'product.primaryImage',
            'product.category',
            'product.brand',
            'seller.profile',
            'seller.sellerProfile',
            'leadingBidder.profile',
            'session',
        ]);

        return ApiResponse::success(
            [
                'auction' => new AuctionDetailResource($auction),
                'bid' => new AuctionBidResource($result['bid']),
                'triggered_anti_sniping' => $result['triggered_anti_sniping'],
                'extended' => $result['extended'],
                'new_end_time' => $result['new_end_time'],
            ],
            $result['triggered_anti_sniping']
                ? 'Đặt giá thành công! Thời gian phiên đấu giá đã được tự động gia hạn (Anti-Sniping).'
                : 'Đặt giá thành công!'
        );
    }

    /**
     * Toggle watch / unwatch an auction (M-AC-01 / Watchlist).
     */
    public function toggleWatch(Request $request, int $id): JsonResponse
    {
        $result = $this->queryService->toggleWatch($request->user(), $id);

        $msg = $result['is_watching']
            ? 'Đã thêm phiên đấu giá vào danh sách theo dõi.'
            : 'Đã hủy theo dõi phiên đấu giá.';

        return ApiResponse::success($result, $msg);
    }

    /**
     * Seller closes an auction early (M-AC-05 / BR-AU-05 / AF-06).
     */
    public function closeEarly(Request $request, int $id): JsonResponse
    {
        $result = $this->lifecycleService->closeEarlyBySeller($request->user(), $id);
        $auction = $result['auction'];
        $order = $result['order'];
        $now = now(AuctionLifecycleService::AUCTION_TIMEZONE);
        $statusVal = $auction->status instanceof AuctionStatus ? $auction->status->value : (string) $auction->status;
        $deadlineCarbon = ($order && $order->payment_expires_at !== null)
            ? Carbon::instance($order->payment_expires_at)->copy()->setTimezone(AuctionLifecycleService::AUCTION_TIMEZONE)
            : $this->lifecycleService->calculatePaymentDeadline($auction);
        $orderStatus = $order
            ? ($order->order_status?->value ?? (string) $order->order_status)
            : ($auction->winner_id !== null ? 'PENDING_PAYMENT' : null);
        $remainingPaymentSeconds = ($orderStatus === 'PENDING_PAYMENT' && $deadlineCarbon !== null)
            ? max(0, $deadlineCarbon->getTimestamp() - $now->getTimestamp())
            : 0;

        return ApiResponse::success(
            [
                'auction' => new AuctionDetailResource($auction),
                'order' => $order ? new OrderResource($order) : null,
                'status' => $statusVal,
                'winner_id' => $auction->winner_id,
                'winner_order_id' => $order?->id,
                'winner_order_status' => $orderStatus,
                'payment_deadline' => $deadlineCarbon?->toIso8601String(),
                'remaining_payment_seconds' => $remainingPaymentSeconds,
                'server_time' => $now->toIso8601String(),
            ],
            'Chốt phiên sớm thành công. Sản phẩm đang chờ người thắng thanh toán trong vòng 12 giờ.'
        );
    }

    /**
     * Seller relists a product for auction after ENDED_UNSOLD or WINNER_DEFAULTED (DEC-02 / AF-09).
     */
    public function relistProduct(RelistAuctionRequest $request, int $id): JsonResponse
    {
        $product = Product::findOrFail($id);
        $newAuction = $this->lifecycleService->relistAuctionProduct(
            $request->user(),
            $product,
            $request->validated()
        );

        return ApiResponse::created(
            new AuctionDetailResource($newAuction),
            'Đăng lại sản phẩm đấu giá thành công.'
        );
    }
}
