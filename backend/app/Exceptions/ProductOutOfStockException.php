<?php

namespace App\Exceptions;

class ProductOutOfStockException extends DomainException
{
    public function __construct(
        string $message = 'Sản phẩm đã bán hết',
        ?array $errors = null,
        ?array $latestState = null
    ) {
        parent::__construct($message, 'PRODUCT_OUT_OF_STOCK', 422, $errors, $latestState);
    }
}
