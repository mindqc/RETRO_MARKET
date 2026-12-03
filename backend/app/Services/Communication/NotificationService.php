<?php

namespace App\Services\Communication;

use App\Exceptions\RolePermissionDeniedException;
use App\Models\Auction;
use App\Models\AuctionBid;
use App\Models\Notification;
use App\Models\Order;
use App\Models\User;
use App\Services\Governance\PlatformConfigService;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    /**
     * List user notifications with category filtering and unread count.
     */
    public function listUserNotifications(User $user, ?string $category = null, int $perPage = 15): array
    {
        $query = Notification::where('user_id', $user->id)->orderBy('id', 'desc');

        if (! empty($category)) {
            $cat = strtolower(trim($category));
            $query->where(function ($q) use ($cat) {
                $q->whereRaw('LOWER(target_type) = ?', [$cat])
                    ->orWhereRaw('LOWER(type) LIKE ?', ["%{$cat}%"]);
            });
        }

        $unreadCount = Notification::where('user_id', $user->id)
            ->where('is_read', false)
            ->count();

        return [
            'paginator' => $query->paginate($perPage),
            'unread_count' => $unreadCount,
        ];
    }

    /**
     * Mark a single notification as read.
     */
    public function markAsRead(User $user, int $notificationId): Notification
    {
        $notification = Notification::findOrFail($notificationId);

        if ((int) $notification->user_id !== $user->id) {
            throw new RolePermissionDeniedException('Bạn không có quyền truy cập thông báo này.');
        }

        if (! $notification->is_read) {
            $notification->update([
                'is_read' => true,
                'read_at' => now(),
            ]);
        }

        return $notification;
    }

    /**
     * Mark all unread notifications of the user as read.
     */
    public function markAllAsRead(User $user): int
    {
        return Notification::where('user_id', $user->id)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);
    }

    /**
     * Idempotently notify all bidders who participated in an auction once it has ended (winner + losers).
     */
    public function notifyAuctionEndedParticipants(
        Auction $auction,
        ?int $winnerId = null,
        ?Order $order = null,
        ?int $paymentWindowMinutes = null
    ): void {
        try {
            $productTitle = trim((string) ($auction->product?->title ?? ''));
            if ($productTitle === '') {
                $productTitle = "#{$auction->auction_code}";
            }

            if ($paymentWindowMinutes === null) {
                try {
                    $paymentWindowMinutes = app(PlatformConfigService::class)->auctionWinnerPaymentDeadlineMinutes();
                } catch (\Throwable) {
                    $paymentWindowMinutes = 120;
                }
            }
            $paymentWindowMinutes = max(1, (int) $paymentWindowMinutes);
            $paymentWindowLabel = ($paymentWindowMinutes % 60 === 0)
                ? ((int) ($paymentWindowMinutes / 60)) . ' giờ'
                : "{$paymentWindowMinutes} phút";

            $bidderIds = AuctionBid::where('auction_id', $auction->id)
                ->distinct()
                ->pluck('bidder_id')
                ->map(static fn ($id): int => (int) $id)
                ->filter(static fn (int $id): bool => $id > 0)
                ->values()
                ->all();

            if ($winnerId !== null && $winnerId > 0 && ! in_array($winnerId, $bidderIds, true)) {
                $bidderIds[] = $winnerId;
            }

            foreach ($bidderIds as $bidderId) {
                $alreadyNotified = Notification::where('user_id', $bidderId)
                    ->where('target_type', 'auction')
                    ->where('target_id', $auction->id)
                    ->whereIn('type', ['AUCTION_WON', 'AUCTION_ENDED'])
                    ->exists();

                if ($alreadyNotified) {
                    continue;
                }

                if ($winnerId !== null && $bidderId === $winnerId) {
                    Notification::create([
                        'user_id' => $bidderId,
                        'type' => 'AUCTION_WON',
                        'title' => '🎉 Chúc mừng bạn đã thắng đấu giá!',
                        'body' => "Phiên đấu giá {$productTitle} đã khép lại. Hãy thanh toán trong {$paymentWindowLabel} để giữ món đồ này nhé!",
                        'target_type' => 'auction',
                        'target_id' => $auction->id,
                        'deep_link_route' => "/auctions/{$auction->id}",
                        'is_read' => false,
                    ]);
                } else {
                    Notification::create([
                        'user_id' => $bidderId,
                        'type' => 'AUCTION_ENDED',
                        'title' => '🔔 Phiên đấu giá đã khép lại',
                        'body' => "Phiên đấu giá {$productTitle} đã hoàn thành. Nhấn để xem kết quả chi tiết tại đây!",
                        'target_type' => 'auction',
                        'target_id' => $auction->id,
                        'deep_link_route' => "/auctions/{$auction->id}",
                        'is_read' => false,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::error('Failed to send auction completion notifications to participants.', [
                'auction_id' => $auction->id,
                'winner_id' => $winnerId,
                'order_id' => $order?->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Idempotently notify the auction seller once their auction ends (won or unsold).
     */
    public function notifyAuctionEndedSeller(Auction $auction, ?Order $order = null, ?float $winningPrice = null): void
    {
        try {
            if (! $auction->seller_id) {
                return;
            }

            if ($order !== null || ($winningPrice !== null && $winningPrice > 0.0)) {
                $targetType = $order !== null ? 'order' : 'auction';
                $targetId = $order !== null ? $order->id : $auction->id;

                $alreadyNotified = Notification::where('user_id', $auction->seller_id)
                    ->where('type', 'AUCTION_COMPLETED')
                    ->where('target_type', $targetType)
                    ->where('target_id', $targetId)
                    ->exists();

                if ($alreadyNotified) {
                    return;
                }

                $formattedPrice = number_format((float) ($winningPrice ?? $auction->current_highest_bid), 0, ',', '.');
                Notification::create([
                    'user_id' => $auction->seller_id,
                    'type' => 'AUCTION_COMPLETED',
                    'title' => 'Phiên đấu giá của bạn đã có người thắng',
                    'body' => "Phiên đấu giá #{$auction->auction_code} đã hoàn tất với mức giá {$formattedPrice}đ. Đơn hàng đang chờ người mua thanh toán.",
                    'target_type' => $targetType,
                    'target_id' => $targetId,
                    'deep_link_route' => $order !== null ? "/seller/orders/{$order->id}" : "/auctions/{$auction->id}",
                    'is_read' => false,
                ]);

                return;
            }

            $alreadyNotified = Notification::where('user_id', $auction->seller_id)
                ->where('type', 'AUCTION_ENDED_UNSOLD')
                ->where('target_type', 'auction')
                ->where('target_id', $auction->id)
                ->exists();

            if ($alreadyNotified) {
                return;
            }

            Notification::create([
                'user_id' => $auction->seller_id,
                'type' => 'AUCTION_ENDED_UNSOLD',
                'title' => 'Phiên đấu giá đã kết thúc',
                'body' => "Phiên đấu giá #{$auction->auction_code} đã kết thúc nhưng không có người thắng hợp lệ. Bạn có thể đăng lại sản phẩm này.",
                'target_type' => 'auction',
                'target_id' => $auction->id,
                'deep_link_route' => "/seller/products/{$auction->product_id}",
                'is_read' => false,
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to send auction completion notification to seller.', [
                'auction_id' => $auction->id,
                'seller_id' => $auction->seller_id,
                'order_id' => $order?->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
