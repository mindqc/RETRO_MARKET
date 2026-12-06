<?php

namespace App\Enums;

enum OrderStatus: string
{
    case PENDING_PAYMENT = 'PENDING_PAYMENT';
    case CONFIRMED = 'CONFIRMED';
    case PAID = 'PAID';
    case PREPARING = 'PREPARING';
    case SHIPPING = 'SHIPPING';
    case SHIPPED = 'SHIPPED';
    case DELIVERED = 'DELIVERED';
    case COMPLETED = 'COMPLETED';
    case CANCELLED = 'CANCELLED';
    case REFUNDED = 'REFUNDED';
    case REFUND_PENDING = 'REFUND_PENDING';

    public function label(): string
    {
        return match ($this) {
            self::PENDING_PAYMENT => 'Chờ thanh toán',
            self::CONFIRMED => 'Đã xác nhận (COD)',
            self::PAID => 'Đã thanh toán / Chờ chuẩn bị',
            self::PREPARING => 'Chuẩn bị hàng',
            self::SHIPPING => 'Đang giao hàng',
            self::SHIPPED => 'Đang giao hàng',
            self::DELIVERED => 'Đã giao hàng thành công',
            self::COMPLETED => 'Đơn hàng hoàn tất',
            self::CANCELLED => 'Đã hủy đơn',
            self::REFUNDED => 'Đã hoàn tiền',
            self::REFUND_PENDING => 'Đang chờ hoàn tiền',
        };
    }
}
