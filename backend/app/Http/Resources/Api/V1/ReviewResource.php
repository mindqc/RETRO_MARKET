<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'product_id' => $this->product_id,
            'rating' => (int) $this->rating,
            'comment' => $this->comment,
            'created_at' => $this->created_at?->copy()->setTimezone('Asia/Ho_Chi_Minh')->toIso8601String(),
            'reviewer' => $this->whenLoaded('reviewer', function () {
                return [
                    'id' => $this->reviewer->id,
                    'display_name' => $this->reviewer->display_name,
                    'avatar_url' => $this->reviewer->profile?->avatar_url,
                ];
            }),
            'seller_rating_summary' => $this->whenLoaded('seller', function () {
                return [
                    'seller_id' => $this->seller->id,
                    'average_rating' => (float) ($this->seller->sellerProfile?->average_rating ?? 0.0),
                    'review_count' => (int) ($this->seller->sellerProfile?->review_count ?? 0),
                    'trust_score' => (float) ($this->seller->sellerProfile?->trust_score ?? 100.0),
                ];
            }),
            'product' => $this->whenLoaded('product', function () {
                return [
                    'id' => $this->product->id,
                    'title' => $this->product->title,
                    'primary_image_url' => $this->product->primaryImage?->image_url,
                ];
            }),
        ];
    }
}
