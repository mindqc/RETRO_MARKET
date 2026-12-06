<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $liveProductImage = null;
        if ($this->relationLoaded('product') && $this->product !== null) {
            $rawLiveImage = $this->product->primaryImage?->image_url;
            if (! is_string($rawLiveImage) || trim($rawLiveImage) === '') {
                $rawLiveImage = $this->product->relationLoaded('images')
                    ? $this->product->images->sortBy('sort_order')->first()?->image_url
                    : null;
            }
            if (is_string($rawLiveImage) && trim($rawLiveImage) !== '') {
                $liveProductImage = trim($rawLiveImage);
            }
        }

        $snapshotImage = is_string($this->primary_image_snapshot)
            ? trim($this->primary_image_snapshot)
            : '';

        $resolvedImage = $liveProductImage ?? ($snapshotImage !== '' ? $snapshotImage : null);

        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'product_code' => $this->product_code_snapshot,
            'title' => $this->product_title_snapshot,
            'condition' => $this->condition_snapshot,
            'defect_info' => $this->defect_info_snapshot,
            'primary_image_url' => $resolvedImage,
            'product_image' => $resolvedImage,
            'image_url' => $resolvedImage,
            'thumbnail_url' => $resolvedImage,
            'product' => $this->whenLoaded('product', function () use ($resolvedImage) {
                if (! $this->product) {
                    return null;
                }

                return [
                    'id' => $this->product->id,
                    'title' => $this->product->title,
                    'image_url' => $resolvedImage,
                    'primary_image_url' => $resolvedImage,
                    'thumbnail_url' => $resolvedImage,
                ];
            }),
            'unit_price' => (float) $this->unit_price_snapshot,
            'quantity' => (int) $this->quantity,
            'line_total' => (float) $this->line_total,
        ];
    }
}
