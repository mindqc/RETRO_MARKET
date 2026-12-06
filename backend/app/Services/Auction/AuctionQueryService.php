<?php

namespace App\Services\Auction;

use App\Enums\AuctionStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Auction;
use App\Models\AuctionBid;
use App\Models\AuctionWatch;
use App\Models\Order;
use App\Models\User;
use App\Services\Order\OrderExpirationService;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AuctionQueryService
{
    public function __construct(
        protected ?AuctionLifecycleService $lifecycleService = null,
        protected ?OrderExpirationService $orderExpirationService = null
    ) {
        $this->lifecycleService = $this->lifecycleService ?? app(AuctionLifecycleService::class);
        $this->orderExpirationService = $this->orderExpirationService ?? app(OrderExpirationService::class);
    }

    /**
     * List auctions for Auction Hub (M-AC-01) supporting tabs: live, ending_soon, upcoming, completed.
     */
    public function listHubAuctions(array $filters = [], ?User $viewer = null, int $perPage = 12): LengthAwarePaginator
    {
        $this->syncExpiredLiveAuctions();
        $this->syncOverdueAuctionOrders();

        $tab = strtolower(trim($filters['tab'] ?? 'live'));

        $query = Auction::query()
            ->excludeExpiredEnded()
            ->with([
                'product.primaryImage',
                'product.category',
                'seller.sellerProfile',
                'session',
                'leadingBidder.profile',
            ]);

        // Tab filters (use explicit ISO-8601 Asia/Ho_Chi_Minh timezone for PostgreSQL TIMESTAMPTZ safety)
        $nowIso = now(Auction::AUCTION_TIMEZONE)->toIso8601String();
        match ($tab) {
            'ending_soon' => $query->whereIn('status', [AuctionStatus::LIVE->value, AuctionStatus::ACTIVE->value])
                ->where('auction_ends_at', '>', $nowIso)
                ->orderBy('auction_ends_at', 'asc'),
            'upcoming' => $query->where('status', AuctionStatus::SCHEDULED->value)
                ->orderBy('auction_starts_at', 'asc'),
            'completed' => $query->whereIn('status', Auction::ENDED_STATUSES)
                ->orderByRaw('COALESCE(closed_at, auction_ends_at) DESC')
                ->orderByDesc('id'),
            default => $query->whereIn('status', [AuctionStatus::LIVE->value, AuctionStatus::ACTIVE->value])
                ->where('auction_ends_at', '>', $nowIso)
                ->orderBy('auction_ends_at', 'asc'),
        };

        // Filter by category_id
        if (!empty($filters['category_id'])) {
            $catId = (int) $filters['category_id'];
            $query->whereHas('product', function ($q) use ($catId) {
                $q->where('category_id', $catId);
            });
        }

        // Filter by session_id
        if (!empty($filters['session_id'])) {
            $query->where('session_id', (int) $filters['session_id']);
        }

        // Filter by search query
        if (!empty($filters['q'])) {
            $keyword = trim($filters['q']);
            $query->where(function ($sub) use ($keyword) {
                $sub->where('auction_code', 'ilike', "%{$keyword}%")
                    ->orWhereHas('product', function ($prodQuery) use ($keyword) {
                        $prodQuery->where('title', 'ilike', "%{$keyword}%");
                    });
            });
        }

        return $query->paginate($perPage);
    }

    /**
     * List user's personal auction activities (M-AC-02): participating, watchlist, won.
     */
    public function listMyAuctions(User $user, string $tab = 'participating', int $perPage = 12): LengthAwarePaginator
    {
        $this->syncExpiredLiveAuctions();
        $this->syncOverdueAuctionOrders();

        $tab = strtolower(trim($tab));

        if ($tab === 'watchlist') {
            return Auction::query()
                ->excludeExpiredEnded()
                ->whereHas('watches', function ($q) use ($user) {
                    $q->where('user_id', $user->id);
                })
                ->with([
                    'product.primaryImage',
                    'product.category',
                    'seller.sellerProfile',
                    'session',
                    'leadingBidder.profile',
                ])
                ->orderBy('auction_ends_at', 'asc')
                ->paginate($perPage);
        }

        if ($tab === 'won') {
            return Auction::query()
                ->excludeExpiredEnded()
                ->where('winner_id', $user->id)
                ->with([
                    'product.primaryImage',
                    'product.category',
                    'seller.sellerProfile',
                    'session',
                    'order.payments',
                ])
                ->orderByRaw('COALESCE(closed_at, auction_ends_at) DESC')
                ->paginate($perPage);
        }

        // Default: participating
        $paginator = Auction::query()
            ->excludeExpiredEnded()
            ->whereHas('bids', function ($q) use ($user) {
                $q->where('bidder_id', $user->id);
            })
            ->with([
                'product.primaryImage',
                'product.category',
                'seller.sellerProfile',
                'session',
                'leadingBidder.profile',
            ])
            ->orderBy('auction_ends_at', 'asc')
            ->paginate($perPage);

        // Decorate with user's highest bid and leading status
        $paginator->getCollection()->transform(function (Auction $auction) use ($user) {
            $myHighestBid = AuctionBid::where('auction_id', $auction->id)
                ->where('bidder_id', $user->id)
                ->max('bid_amount');

            $isLeading = ((int) $auction->leading_bidder_id === (int) $user->id);

            $auction->my_highest_bid = $myHighestBid;
            $auction->my_bid_status = $isLeading ? 'LEADING' : 'OUTBID';

            return $auction;
        });

        return $paginator;
    }

    /**
     * Get comprehensive room detail for an auction (M-AC-03).
     * Strictly hides secret reserve_price if viewer is buyer and reserve not yet met.
     */
    public function getAuctionRoomDetail(int $auctionId, ?User $viewer = null): array
    {
        $rawAuction = Auction::select(['id', 'status', 'auction_ends_at', 'winner_id'])->findOrFail($auctionId);
        $rawStatus = $rawAuction->status instanceof AuctionStatus
            ? $rawAuction->status->value
            : (string) $rawAuction->status;

        $now = now(Auction::AUCTION_TIMEZONE);
        $rawEndsAt = $rawAuction->auction_ends_at;

        $isActiveAndExpired = (
            in_array($rawStatus, [AuctionStatus::LIVE->value, AuctionStatus::ACTIVE->value], true)
            && $rawEndsAt !== null
            && $now->gte($rawEndsAt)
        );
        $needsOrderRecovery = (
            $rawStatus === AuctionStatus::ENDED->value
            && $rawAuction->winner_id !== null
            && ! Order::where('auction_id', $rawAuction->id)->exists()
        );

        if ($isActiveAndExpired || $needsOrderRecovery) {
            $this->lifecycleService->finalizeIfExpired($rawAuction->id, $viewer);
        }

        // Lazily cancel & penalize if the winning order is past its payment deadline
        try {
            $this->orderExpirationService->expireOverdueOrderForAuction($rawAuction->id);
        } catch (\Throwable $e) {
            Log::error('Failed to lazily expire overdue auction order while loading room detail.', [
                'auction_id' => $rawAuction->id,
                'error' => $e->getMessage(),
            ]);
        }

        /** @var Auction $auction */
        $auction = Auction::with([
            'product.images',
            'product.category',
            'product.brand',
            'seller.profile',
            'seller.sellerProfile',
            'session',
            'leadingBidder.profile',
            'winner.profile',
            'order.payments',
        ])->findOrFail($auctionId);

        $isOwner = ($viewer !== null && (int) $viewer->id === (int) $auction->seller_id);
        $isStaff = ($viewer !== null && $viewer->isInternalStaff());
        $isWatching = ($viewer !== null && AuctionWatch::where('auction_id', $auction->id)->where('user_id', $viewer->id)->exists());
        $isLeading = ($viewer !== null && (int) $viewer->id === (int) $auction->leading_bidder_id);

        if ($viewer !== null && $auction->winner_id !== null && (int) $viewer->id === (int) $auction->winner_id) {
            $userParticipation = 'WINNER';
        } elseif ($viewer !== null && AuctionBid::where('auction_id', $auction->id)->where('bidder_id', $viewer->id)->exists()) {
            $userParticipation = 'LOSER';
        } else {
            $userParticipation = 'SPECTATOR';
        }

        $auction->setAttribute('user_participation', $userParticipation);

        $reservePriceMet = ($auction->reserve_price === null || (float) $auction->current_highest_bid >= (float) $auction->reserve_price);
        $minimumNextBid = $auction->minimumNextBidAmount();

        // Privacy: Only seller or internal staff see the secret reserve_price before it is met
        $revealReservePrice = $isOwner || $isStaff || $reservePriceMet;

        $recentBids = AuctionBid::where('auction_id', $auction->id)
            ->with('bidder.profile')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        return [
            'auction' => $auction,
            'server_time' => now(Auction::AUCTION_TIMEZONE)->toIso8601String(),
            'user_participation' => $userParticipation,
            'minimum_next_bid' => (float) $minimumNextBid,
            'has_reserve_price' => $auction->reserve_price !== null,
            'reserve_price_met' => $reservePriceMet,
            'reserve_price' => $revealReservePrice ? (float) $auction->reserve_price : null,
            'is_owner' => $isOwner,
            'is_watching' => $isWatching,
            'is_leading' => $isLeading,
            'recent_bids' => $recentBids,
        ];
    }

    /**
     * List all bids of an auction with pagination.
     */
    public function listAuctionBids(int $auctionId, int $perPage = 20): LengthAwarePaginator
    {
        return AuctionBid::where('auction_id', $auctionId)
            ->with('bidder.profile')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Toggle watch / unwatch an auction (M-AC-01 / Watchlist).
     */
    public function toggleWatch(User $user, int $auctionId): array
    {
        return DB::transaction(function () use ($user, $auctionId) {
            $watch = AuctionWatch::where('auction_id', $auctionId)
                ->where('user_id', $user->id)
                ->first();

            $isWatching = false;
            if ($watch) {
                $watch->delete();
            } else {
                AuctionWatch::create([
                    'auction_id' => $auctionId,
                    'user_id' => $user->id,
                ]);
                $isWatching = true;
            }

            $watchCount = AuctionWatch::where('auction_id', $auctionId)->count();
            Auction::where('id', $auctionId)->update(['watch_count' => $watchCount]);

            return [
                'is_watching' => $isWatching,
                'watch_count' => $watchCount,
            ];
        });
    }

    /**
     * Trigger idempotent closing when any LIVE auction has reached auction_ends_at.
     */
    protected function syncExpiredLiveAuctions(): void
    {
        $nowIso = now(Auction::AUCTION_TIMEZONE)->toIso8601String();
        $hasExpired = Auction::whereIn('status', [AuctionStatus::LIVE->value, AuctionStatus::ACTIVE->value])
            ->where('auction_ends_at', '<=', $nowIso)
            ->exists();

        if ($hasExpired) {
            $this->lifecycleService->closeExpiredLiveAuctions();
        }
    }

    /**
     * Trigger idempotent expiration when any AUCTION order has passed payment_expires_at.
     */
    protected function syncOverdueAuctionOrders(): void
    {
        $nowIso = now(Auction::AUCTION_TIMEZONE)->toIso8601String();
        $hasOverdue = Order::where('order_source', 'AUCTION')
            ->where('order_status', OrderStatus::PENDING_PAYMENT->value)
            ->where('payment_status', PaymentStatus::UNPAID->value)
            ->where('payment_expires_at', '<=', $nowIso)
            ->exists();

        if ($hasOverdue) {
            $this->orderExpirationService->expireOverdueUnpaidOrders();
        }
    }
}
