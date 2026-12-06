<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'type' => $this->type,
            'title' => $this->title,
            'body' => $this->body,
            'target_type' => $this->target_type,
            'target_id' => $this->target_id,
            'deep_link_route' => $this->deep_link_route,
            'data' => $this->resolveDataPayload(),
            'is_read' => (bool) $this->is_read,
            'read_at' => $this->read_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * Return stored notification metadata or derive structured order metadata
     * (order_id, order_code, status, role) for seller/buyer order notifications.
     */
    protected function resolveDataPayload(): ?array
    {
        $raw = is_array($this->data) ? $this->data : [];

        $type = strtoupper(trim((string) ($this->type ?? '')));
        $targetType = strtolower(trim((string) ($this->target_type ?? '')));
        $deepLink = trim((string) ($this->deep_link_route ?? ''));

        $isSellerOrderNotification = $type === 'SELLER_NEW_ORDER'
            || str_starts_with($deepLink, '/seller/orders/');
        $isBuyerOrderNotification = str_starts_with($deepLink, '/buyer/orders/');
        $isOrderTarget = in_array($targetType, ['order', 'orders'], true)
            || $isSellerOrderNotification
            || $isBuyerOrderNotification;

        if (! $isOrderTarget) {
            return ! empty($raw) ? $raw : null;
        }

        if (! isset($raw['order_id']) && $this->target_id !== null) {
            $raw['order_id'] = (int) $this->target_id;
        }

        if (! isset($raw['order_code'])) {
            $body = (string) ($this->body ?? '');
            if (preg_match('/#?(ORD-[A-Z0-9-]+)/i', $body, $matches) === 1) {
                $raw['order_code'] = strtoupper($matches[1]);
            } elseif (! empty($raw['order_id'])) {
                $orderCode = Order::where('id', (int) $raw['order_id'])->value('order_code');
                if (is_string($orderCode) && $orderCode !== '') {
                    $raw['order_code'] = $orderCode;
                }
            }
        }

        if (! isset($raw['status'])) {
            if (in_array($type, ['SELLER_NEW_ORDER', 'ORDER_PAID', 'ORDER_PREPARING'], true)) {
                $raw['status'] = 'PREPARING';
            } elseif (in_array($type, ['ORDER_SHIPPING', 'ORDER_OUT_FOR_DELIVERY'], true)) {
                $raw['status'] = 'SHIPPING';
            } elseif ($type === 'ORDER_DELIVERED') {
                $raw['status'] = 'DELIVERED';
            } elseif (in_array($type, ['ORDER_CANCELLED', 'ORDER_CANCEL_APPROVED'], true)) {
                $raw['status'] = 'CANCELLED';
            }
        }

        if (! isset($raw['role'])) {
            if ($isSellerOrderNotification) {
                $raw['role'] = 'seller';
            } elseif ($isBuyerOrderNotification) {
                $raw['role'] = 'buyer';
            }
        }

        return ! empty($raw) ? $raw : null;
    }
}
