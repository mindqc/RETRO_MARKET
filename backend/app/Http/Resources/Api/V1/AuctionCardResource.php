<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\AuctionStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuctionCardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $isOwner = ($viewer !== null && (int) $viewer->id === (int) $this->seller_id);
        $isWinner = ($viewer !== null && $this->winner_id !== null && (int) $viewer->id === (int) $this->winner_id);
        $isStaff = ($viewer !== null && $viewer->isInternalStaff());
        $canViewOrder = $isOwner || $isWinner || $isStaff;

        $statusVal = $this->status instanceof AuctionStatus ? $this->status->value : (string) $this->status;
        $orderLoaded = ($canViewOrder && $this->relationLoaded('order')) ? $this->order : null;
        $winnerOrderStatus = $orderLoaded
            ? ($orderLoaded->order_status?->value ?? (string) $orderLoaded->order_status)
            : null;
        $appTz = (string) config('app.timezone', 'Asia/Ho_Chi_Minh');
        $paymentDeadline = $orderLoaded?->payment_expires_at?->copy()->setTimezone($appTz)->toIso8601String();
        $remainingPaymentSeconds = ($orderLoaded && $winnerOrderStatus === 'PENDING_PAYMENT' && $orderLoaded->payment_expires_at !== null)
            ? max(0, $orderLoaded->payment_expires_at->getTimestamp() - now()->getTimestamp())
            : 0;

        return [
            'id' => $this->id,
            'auction_code' => $this->auction_code,
            'product_id' => $this->product_id,
            'seller_id' => $this->seller_id,
            'session_id' => $this->session_id,
            'starting_price' => (float) $this->starting_price,
            'min_bid_increment' => (float) $this->min_bid_increment,
            'current_highest_bid' => (float) $this->current_highest_bid,
            'final_price' => in_array($statusVal, ['ENDED', 'COMPLETED', 'WINNER_DEFAULTED'], true)
                ? (float) $this->current_highest_bid
                : null,
            'bid_count' => (int) $this->bid_count,
            'watch_count' => (int) $this->watch_count,
            'status' => $statusVal,
            'auction_starts_at' => $this->auction_starts_at?->copy()->setTimezone($appTz)->toIso8601String(),
            'auction_ends_at' => $this->auction_ends_at?->copy()->setTimezone($appTz)->toIso8601String(),
            'extended_count' => (int) $this->extended_count,
            'product' => [
                'id' => $this->product?->id,
                'title' => $this->product?->title,
                'slug' => $this->product?->slug,
                'primary_image_url' => $this->product?->primaryImage?->image_url,
                'category_name' => $this->product?->category?->name,
                'condition' => $this->product?->condition instanceof \BackedEnum ? $this->product->condition->value : (string) $this->product?->condition,
            ],
            'seller' => [
                'id' => $this->seller?->id,
                'display_name' => $this->seller?->display_name,
                'shop_slug' => $this->seller?->sellerProfile?->shop_slug,
                'trust_score' => (float) ($this->seller?->sellerProfile?->trust_score ?? 100.00),
            ],
            'leading_bidder' => $this->leadingBidder ? (function () {
                $name = trim((string) (($this->leadingBidder->full_name ?: $this->leadingBidder->display_name) ?: $this->leadingBidder->name));

                return [
                    'id' => $this->leadingBidder->id,
                    'display_name' => $name,
                    'full_name' => $name,
                    'name' => $name,
                ];
            })() : null,
            'winner_id' => $this->winner_id,
            'winner_order_id' => $this->whenLoaded('order', fn () => $orderLoaded?->id),
            'winner_order_status' => $this->whenLoaded('order', fn () => $winnerOrderStatus),
            'payment_deadline' => $this->whenLoaded('order', fn () => $paymentDeadline),
            'remaining_payment_seconds' => $this->whenLoaded('order', fn () => $remainingPaymentSeconds),
            'my_highest_bid' => isset($this->my_highest_bid) ? (float) $this->my_highest_bid : null,
            'my_bid_status' => $this->my_bid_status ?? null,
        ];
    }
}
