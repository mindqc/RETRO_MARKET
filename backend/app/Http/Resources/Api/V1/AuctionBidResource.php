<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuctionBidResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $bidder = $this->bidder;
        $rawName = $bidder?->full_name;
        if ($rawName === null || trim((string) $rawName) === '') {
            $rawName = $bidder?->display_name ?? $bidder?->name ?? '';
        }
        $bidderName = trim((string) $rawName);
        if ($bidderName === '') {
            $bidderName = 'Người tham gia';
        }

        return [
            'id' => $this->id,
            'auction_id' => $this->auction_id,
            'bidder_id' => $this->bidder_id,
            'bidder_name' => $bidderName,
            'bid_amount' => (float) $this->bid_amount,
            'previous_highest_bid' => (float) $this->previous_highest_bid,
            'triggered_anti_sniping' => (bool) $this->triggered_anti_sniping,
            'created_at' => $this->created_at?->toIso8601String(),
            'bidder' => [
                'id' => $bidder?->id,
                'display_name' => $bidderName,
                'full_name' => $bidderName,
                'name' => $bidderName,
                'avatar_url' => $bidder?->profile?->avatar_url,
            ],
        ];
    }
}
