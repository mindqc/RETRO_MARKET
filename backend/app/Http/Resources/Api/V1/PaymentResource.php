<?php

namespace App\Http\Resources\Api\V1;

use App\Services\Escrow\VnPayService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $statusVal = $this->status?->value ?? (string) $this->status;
        $expiresIso = $this->expires_at?->toIso8601String();
        $remainingSeconds = ($statusVal === 'PENDING' && $this->expires_at !== null)
            ? max(0, $this->expires_at->getTimestamp() - now('Asia/Ho_Chi_Minh')->getTimestamp())
            : 0;

        return [
            'id' => $this->id,
            'payment_reference' => $this->payment_reference,
            'order_id' => $this->order_id,
            'payer_id' => $this->payer_id,
            'amount' => (float) $this->amount,
            'qr_payload' => $this->qr_payload,
            'payment_url' => $this->resource->generatedPaymentUrl
                ?? app(VnPayService::class)->createPaymentUrl($this->resource, $request->ip()),
            'status' => $statusVal,
            'failure_reason' => $this->failure_reason,
            'expires_at' => $expiresIso,
            'payment_deadline' => $expiresIso,
            'remaining_payment_seconds' => $remainingSeconds,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
