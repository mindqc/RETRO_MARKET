<?php

namespace App\Exceptions;

class IdempotencyConflictException extends DomainException
{
    public function __construct(
        string $message = 'Yêu cầu đặt hàng với mã định danh này đang được xử lý. Vui lòng đợi trong giây lát.',
        ?array $errors = null,
        ?array $latestState = null
    ) {
        parent::__construct($message, 'IDEMPOTENCY_CONFLICT', 409, $errors, $latestState);
    }
}
