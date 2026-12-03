<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckoutOutOfStockException extends DomainException
{
    /** @var array<int, int> */
    protected array $outOfStockProductIds;

    /**
     * @param  array<int, int|string>  $outOfStockProductIds
     */
    public function __construct(
        string $message = 'Rất tiếc, sản phẩm bạn chọn vừa có người khác mua mất!',
        array $outOfStockProductIds = [],
        ?array $errors = null,
        ?array $latestState = null,
        int $httpStatus = 422
    ) {
        parent::__construct($message, 'OUT_OF_STOCK', $httpStatus, $errors, $latestState);
        $this->outOfStockProductIds = array_values(array_unique(array_map('intval', $outOfStockProductIds)));
    }

    /**
     * @return array<int, int>
     */
    public function getOutOfStockProductIds(): array
    {
        return $this->outOfStockProductIds;
    }

    /**
     * Render HTTP 422 Unprocessable Entity with explicit out_of_stock_product_ids payload.
     */
    public function render(Request $request): JsonResponse
    {
        $payload = [
            'success' => false,
            'error_code' => $this->errorCode,
            'message' => $this->getMessage(),
            'out_of_stock_product_ids' => $this->outOfStockProductIds,
            'server_time' => now()->toIso8601String(),
        ];

        if ($this->errors !== null) {
            $payload['errors'] = $this->errors;
        }

        if ($this->latestState !== null) {
            $payload['latest_state'] = $this->latestState;
        }

        return response()->json($payload, $this->httpStatus);
    }
}
