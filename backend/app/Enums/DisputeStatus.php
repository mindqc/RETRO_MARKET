<?php

namespace App\Enums;

enum DisputeStatus: string
{
    case NONE = 'NONE';
    case OPEN = 'OPEN';
    case UNDER_REVIEW = 'UNDER_REVIEW';
    case NEED_MORE_INFO = 'NEED_MORE_INFO';
    case NEED_MORE_EVIDENCE = 'NEED_MORE_EVIDENCE';
    case INSTANT_REFUNDED = 'INSTANT_REFUNDED';
    case RETURN_APPROVED = 'RETURN_APPROVED';
    case PARTIAL_OFFERED = 'PARTIAL_OFFERED';
    case WAITING_FOR_RETURN = 'WAITING_FOR_RETURN';
    case RETURNING = 'RETURNING';
    case RETURN_DELIVERED = 'RETURN_DELIVERED';
    case SELLER_DISPUTING = 'SELLER_DISPUTING';
    case REFUNDED = 'REFUNDED';
    case COMPENSATED = 'COMPENSATED';
    case REJECTED = 'REJECTED';
    case CANCELLED = 'CANCELLED';
    case CLOSED = 'CLOSED';
    case RESOLVED = 'RESOLVED';

    public function label(): string
    {
        return match ($this) {
            self::NONE => 'Không có khiếu nại',
            self::OPEN => 'Mới mở khiếu nại',
            self::UNDER_REVIEW => 'Đang xem xét',
            self::NEED_MORE_INFO => 'Chờ bổ sung bằng chứng',
            self::NEED_MORE_EVIDENCE => 'Chờ bổ sung bằng chứng',
            self::INSTANT_REFUNDED => 'Đã hoàn tiền ngay (Không trả hàng)',
            self::RETURN_APPROVED => 'Đã duyệt trả hàng (Chờ Shop phản hồi)',
            self::PARTIAL_OFFERED => 'Shop đề xuất hoàn một phần',
            self::WAITING_FOR_RETURN => 'Chờ người mua gửi hàng hoàn',
            self::RETURNING => 'Đang gửi trả hàng về Shop',
            self::RETURN_DELIVERED => 'Shop đã nhận hàng hoàn',
            self::SELLER_DISPUTING => 'Shop khiếu nại ngược',
            self::REFUNDED => 'Đã hoàn tiền cho người mua',
            self::COMPENSATED => 'Đã đền bù cho Shop',
            self::REJECTED => 'Đã từ chối khiếu nại',
            self::CANCELLED => 'Đã hủy khiếu nại',
            self::CLOSED => 'Đã đóng khiếu nại',
            self::RESOLVED => 'Đã phân xử xong',
        };
    }

    public static function labelFor(?string $status): string
    {
        if ($status === null || trim($status) === '') {
            return 'Không xác định';
        }

        $case = self::tryFrom(strtoupper(trim($status)));

        return $case ? $case->label() : $status;
    }

    /**
     * Statuses where Admin/Moderator can execute Stage 1 review decisions.
     *
     * @return string[]
     */
    public static function initialReviewValues(): array
    {
        return [
            self::OPEN->value,
            self::UNDER_REVIEW->value,
            self::NEED_MORE_INFO->value,
            self::NEED_MORE_EVIDENCE->value,
        ];
    }

    /**
     * All non-terminal / in-progress dispute statuses.
     *
     * @return string[]
     */
    public static function activeValues(): array
    {
        return [
            self::OPEN->value,
            self::UNDER_REVIEW->value,
            self::NEED_MORE_INFO->value,
            self::NEED_MORE_EVIDENCE->value,
            self::INSTANT_REFUNDED->value,
            self::RETURN_APPROVED->value,
            self::PARTIAL_OFFERED->value,
            self::WAITING_FOR_RETURN->value,
            self::RETURNING->value,
            self::RETURN_DELIVERED->value,
            self::SELLER_DISPUTING->value,
        ];
    }

    /**
     * All finalized / closed dispute statuses.
     *
     * @return string[]
     */
    public static function terminalValues(): array
    {
        return [
            self::REFUNDED->value,
            self::COMPENSATED->value,
            self::REJECTED->value,
            self::CANCELLED->value,
            self::CLOSED->value,
            self::RESOLVED->value,
        ];
    }

    public function isTerminal(): bool
    {
        return in_array($this->value, self::terminalValues(), true);
    }

    public function isInitialReview(): bool
    {
        return in_array($this->value, self::initialReviewValues(), true);
    }
}
