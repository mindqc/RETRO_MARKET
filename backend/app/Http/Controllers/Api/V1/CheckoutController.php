<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Order\CheckoutPreviewRequest;
use App\Http\Requests\Api\V1\Order\PlaceOrderRequest;
use App\Http\Resources\Api\V1\OrderResource;
use App\Http\Resources\Api\V1\PaymentResource;
use App\Services\Escrow\VnPayService;
use App\Services\Order\CheckoutService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class CheckoutController extends Controller
{
    public function __construct(
        protected CheckoutService $checkoutService,
        protected VnPayService $vnPayService
    ) {}

    /**
     * Preview checkout breakdown with Buyer Protection Fee (M-OR-01 / DEC-04).
     */
    public function preview(CheckoutPreviewRequest $request): JsonResponse
    {
        $breakdown = $this->checkoutService->previewCheckout(
            $request->user(),
            $request->validated()
        );

        return ApiResponse::success($breakdown, 'Xem trước bảng tính phí đặt hàng thành công.');
    }

    /**
     * Place order with pessimistic row-locking on products and Idempotency-Key support (M-OR-01 / OF-02).
     */
    public function placeOrder(PlaceOrderRequest $request): JsonResponse
    {
        $rawIdempotencyKey = $request->header('Idempotency-Key');
        $idempotencyKey = is_string($rawIdempotencyKey) ? $rawIdempotencyKey : null;

        $result = $this->checkoutService->placeOrder(
            $request->user(),
            $request->validated(),
            $idempotencyKey
        );

        $payment = $result['payment'] ?? null;
        $paymentMethod = strtoupper((string) ($result['payment_method'] ?? ($result['order']->payment_method ?? 'VIETQR')));
        $isCod = ($paymentMethod === 'COD');
        $paymentUrl = null;

        if (! $isCod && $payment !== null) {
            $payment->setRelation('order', $result['order']);
            $paymentUrl = $this->vnPayService->createPaymentUrl($payment, $request->ip());
            $payment->generatedPaymentUrl = $paymentUrl;
        }

        $isIdempotentReplay = (bool) ($result['idempotent_replay'] ?? false);
        $responseData = [
            'order' => new OrderResource($result['order']),
            'payment' => $payment ? new PaymentResource($payment) : null,
            'payment_url' => $paymentUrl,
            'payment_method' => $paymentMethod,
            'orders' => OrderResource::collection($result['orders']),
            'idempotent_replay' => $isIdempotentReplay,
        ];

        if ($isIdempotentReplay) {
            return ApiResponse::success(
                $responseData,
                'Đơn hàng đã được tạo trước đó với cùng mã yêu cầu (Idempotency-Key).'
            );
        }

        $message = $isCod
            ? 'Đặt hàng COD thành công. Đơn hàng đã được xác nhận.'
            : 'Đặt hàng thành công. Vui lòng thanh toán qua mã QR hoặc cổng VNPay.';

        return ApiResponse::created($responseData, $message);
    }
}
