<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $statusValue = $this->status?->value ?? (string) $this->status;
        $availableQty = (int) $this->available_quantity;
        $stockQty = (int) $this->stock_quantity;

        $auction = null;
        if ($this->relationLoaded('activeAuction') && $this->activeAuction) {
            $auction = $this->activeAuction;
        } elseif ($this->relationLoaded('latestAuction') && $this->latestAuction) {
            $auction = $this->latestAuction;
        }

        $auctionStatus = $auction ? ($auction->status?->value ?? (string) $auction->status) : null;
        $isAuction = strtoupper((string) $this->listing_type) === 'AUCTION' || $auction !== null;

        $auctionPayload = $auction ? [
            'id' => $auction->id,
            'auction_code' => $auction->auction_code,
            'starting_price' => (float) $auction->starting_price,
            'current_highest_bid' => (float) ($auction->current_highest_bid ?? $auction->starting_price),
            'bid_count' => (int) $auction->bid_count,
            'auction_starts_at' => $auction->auction_starts_at?->toIso8601String(),
            'auction_ends_at' => $auction->auction_ends_at?->toIso8601String(),
            'status' => $auctionStatus,
            'launch_mode' => strtoupper((string) ($auction->launch_mode ?? 'IMMEDIATE')),
            'duration_minutes' => (int) ($auction->duration_minutes ?? 15),
        ] : null;

        return [
            'id' => $this->id,
            'product_code' => $this->product_code,
            'title' => $this->title,
            'slug' => $this->slug,
            'listing_type' => $this->listing_type,
            'is_auction' => $isAuction,
            'auction_id' => $auction?->id,
            'auction_status' => $auctionStatus,
            'auction' => $auctionPayload,
            'active_auction' => $auctionPayload,
            'condition' => $this->condition?->value ?? (string) $this->condition,
            'condition_percent' => $this->condition_percent !== null ? (int) $this->condition_percent : null,
            'color' => $this->color,
            'price' => (float) $this->price,
            'total_quantity' => (int) $this->total_quantity,
            'available_quantity' => $availableQty,
            'stock_quantity' => $stockQty,
            'favorite_count' => (int) $this->favorite_count,
            'status' => $statusValue,
            'is_sold_out' => (bool) $this->is_sold_out,
            'is_favorited' => (bool) ($this->is_favorited ?? false),
            'is_owner' => (bool) ($this->is_owner ?? false),
            'primary_image' => $this->primaryImage ? [
                'id' => $this->primaryImage->id,
                'image_url' => $this->primaryImage->image_url,
                'thumbnail_url' => $this->primaryImage->thumbnail_url,
            ] : null,
            'seller' => $this->whenLoaded('seller', function () {
                return [
                    'id' => $this->seller->id,
                    'display_name' => $this->seller->display_name,
                    'avatar_url' => $this->seller->profile?->avatar_url,
                    'shop_slug' => $this->seller->sellerProfile?->shop_slug,
                    'trust_score' => (float) ($this->seller->sellerProfile?->trust_score ?? 100.0),
                ];
            }),
            'category' => $this->whenLoaded('category', function () {
                return [
                    'id' => $this->category->id,
                    'name' => $this->category->name,
                    'slug' => $this->category->slug,
                ];
            }),
            'brand' => $this->whenLoaded('brand', function () {
                return $this->brand ? [
                    'id' => $this->brand->id,
                    'name' => $this->brand->name,
                    'slug' => $this->brand->slug,
                ] : null;
            }),
            'approved_at' => $this->approved_at?->toIso8601String(),
        ];
    }
}
