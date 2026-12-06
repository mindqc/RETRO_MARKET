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
        $createdOrders = $result['orders'] ?? [$result['order']];
        $createdPayments = $result['payments'] ?? ($payment !== null ? [$payment] : []);
        $sharedTxnRef = $result['vnp_txn_ref'] ?? ($payment?->payment_reference);
        $paymentMethod = strtoupper((string) ($result['payment_method'] ?? ($result['order']->payment_method ?? 'VIETQR')));
        $isCod = ($paymentMethod === 'COD');
        $paymentUrl = null;

        if (! $isCod && ! empty($createdPayments)) {
            $ordersById = [];
            foreach ($createdOrders as $createdOrder) {
                $ordersById[(int) $createdOrder->id] = $createdOrder;
            }
            foreach ($createdPayments as $batchPayment) {
                if (isset($ordersById[(int) $batchPayment->order_id])) {
                    $batchPayment->setRelation('order', $ordersById[(int) $batchPayment->order_id]);
                }
            }

            $paymentUrl = $this->vnPayService->createBatchPaymentUrl(
                $createdPayments,
                $request->ip(),
                is_string($sharedTxnRef) ? $sharedTxnRef : null
            );

            foreach ($createdPayments as $batchPayment) {
                $batchPayment->generatedPaymentUrl = $paymentUrl;
            }
            if ($payment !== null) {
                $payment->generatedPaymentUrl = $paymentUrl;
            }
        }

        $isIdempotentReplay = (bool) ($result['idempotent_replay'] ?? false);
        $subtotalSum = 0.0;
        $shippingFeeSum = 0.0;
        $discountAmountSum = 0.0;
        $totalAmountSum = 0.0;
        $appliedVoucherCode = null;
        foreach ($createdOrders as $createdOrder) {
            $subtotalSum = round($subtotalSum + (float) $createdOrder->item_subtotal, 2);
            $shippingFeeSum = round($shippingFeeSum + (float) $createdOrder->shipping_fee, 2);
            $discountAmountSum = round($discountAmountSum + (float) ($createdOrder->discount_amount ?? 0.0), 2);
            $totalAmountSum = round($totalAmountSum + (float) $createdOrder->total_amount, 2);
            if ($appliedVoucherCode === null && ! empty($createdOrder->voucher_code)) {
                $appliedVoucherCode = $createdOrder->voucher_code;
            }
        }

        $primaryOrder = $result['order'];
        $responseData = [
            'order' => new OrderResource($primaryOrder),
            'payment' => $payment ? new PaymentResource($payment) : null,
            'payment_url' => $paymentUrl,
            'vnp_txn_ref' => $sharedTxnRef,
            'order_ids' => array_values(array_map(static fn ($o): int => (int) $o->id, $createdOrders)),
            'payment_method' => $paymentMethod,
            'shipping_method' => $primaryOrder->shipping_method ?? 'FAST',
            'voucher_code' => $appliedVoucherCode ?? $primaryOrder->voucher_code,
            'subtotal' => $subtotalSum,
            'shipping_fee' => $shippingFeeSum,
            'discount_amount' => $discountAmountSum,
            'total_amount' => $totalAmountSum,
            'note' => $primaryOrder->note,
            'orders' => OrderResource::collection($createdOrders),
            'idempotent_replay' => $isIdempotentReplay,
        ];

        if ($isIdempotentReplay) {
            return ApiResponse::success(
                $responseData,
                'Đơn hàng đã được tạo trước đó với cùng mã yêu cầu (Idempotency-Key).'
            );
        }

        $message = $isCod
            ? 'Đặt hàng COD thành công. Đơn hàng đã được chuyển sang trạng thái chuẩn bị hàng.'
            : 'Đặt hàng thành công. Vui lòng thanh toán qua mã QR hoặc cổng VNPay.';

        return ApiResponse::created($responseData, $message);
    }
}
