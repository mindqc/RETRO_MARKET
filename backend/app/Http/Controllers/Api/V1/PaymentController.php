<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\OrderResource;
use App\Http\Resources\Api\V1\PaymentResource;
use App\Services\Escrow\MockQrPaymentService;
use App\Services\Escrow\VnPayService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(
        protected MockQrPaymentService $paymentService,
        protected VnPayService $vnPayService
    ) {}

    /**
     * Get payment QR / VNPay session details (M-PM-01).
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $payment = $this->paymentService->getPaymentSession($request->user(), $id);
        $paymentUrl = $this->vnPayService->createPaymentUrl($payment, $request->ip());
        $payment->generatedPaymentUrl = $paymentUrl;

        $order = $payment->order;
        $orderStatus = $order?->order_status?->value ?? ($order ? (string) $order->order_status : null);
        $deadline = $order?->payment_expires_at ?? $payment->expires_at;
        $remainingPaymentSeconds = ($orderStatus === 'PENDING_PAYMENT' && $deadline !== null)
            ? max(0, $deadline->getTimestamp() - now('Asia/Ho_Chi_Minh')->getTimestamp())
            : 0;

        return ApiResponse::success([
            'payment' => new PaymentResource($payment),
            'payment_url' => $paymentUrl,
            'order' => new OrderResource($order),
            'winner_order_id' => $order?->order_source === 'AUCTION' ? $order->id : null,
            'winner_order_status' => $order?->order_source === 'AUCTION' ? $orderStatus : null,
            'payment_deadline' => $deadline?->toIso8601String(),
            'remaining_payment_seconds' => $remainingPaymentSeconds,
        ], 'Lấy thông tin phiên thanh toán thành công.');
    }

    /**
     * Generate a signed VNPay v2.1.0 payment URL for an existing unpaid order.
     */
    public function createVnPayUrlForOrder(Request $request, int $id): JsonResponse
    {
        $payment = $this->paymentService->getOrCreatePendingPaymentForOrder($request->user(), $id);
        $paymentUrl = $this->vnPayService->createPaymentUrl($payment, $request->ip());

        if ($paymentUrl === null) {
            return ApiResponse::error('Cổng thanh toán VNPay chưa được cấu hình đầy đủ.', 503);
        }

        $payment->generatedPaymentUrl = $paymentUrl;

        return ApiResponse::success([
            'payment_url' => $paymentUrl,
            'payment' => new PaymentResource($payment),
            'order' => new OrderResource($payment->order),
        ], 'Tạo đường dẫn thanh toán VNPay thành công.');
    }

    /**
     * Simulate QR payment success with idempotent Escrow hold (M-PM-02 / BR-FN-03).
     */
    public function simulateSuccess(Request $request, int $id): JsonResponse
    {
        $result = $this->paymentService->simulateSuccess($request->user(), $id);

        return ApiResponse::success([
            'payment' => new PaymentResource($result['payment']),
            'order' => new OrderResource($result['order']),
            'idempotent_replay' => $result['idempotent_replay'],
        ], $result['idempotent_replay']
            ? 'Đơn hàng đã được thanh toán thành công trước đó (Phát lại lũy đẳng).'
            : 'Giả lập thanh toán QR thành công. Tiền đã được giữ an toàn trong Escrow.');
    }

    /**
     * Simulate QR payment failure and issue new retry session (M-PM-02).
     */
    public function simulateFailure(Request $request, int $id): JsonResponse
    {
        $reason = $request->input('reason');
        $result = $this->paymentService->simulateFailure($request->user(), $id, $reason);

        $newPayment = $result['new_payment'];
        $newPayment->setRelation('order', $result['order']);
        $paymentUrl = $this->vnPayService->createPaymentUrl($newPayment, $request->ip());
        $newPayment->generatedPaymentUrl = $paymentUrl;

        return ApiResponse::success([
            'failed_payment' => new PaymentResource($result['failed_payment']),
            'new_payment' => new PaymentResource($newPayment),
            'payment_url' => $paymentUrl,
            'order' => new OrderResource($result['order']),
        ], 'Đã ghi nhận giao dịch thanh toán thất bại. Bạn có thể quét mã QR mới để thanh toán lại.');
    }

    /**
     * Public VNPay IPN callback (GET /api/v1/payments/vnpay/ipn).
     * Verifies HMAC-SHA512 signature and confirms Payment + Order idempotently.
     */
    public function vnpayIpn(Request $request): JsonResponse
    {
        $payload = $this->vnPayService->handleIpn($request->query());

        return response()->json($payload);
    }

    /**
     * Public VNPay browser return callback (GET /api/v1/payments/vnpay/return).
     * Verifies HMAC-SHA512 signature, confirms Payment + Order idempotently when vnp_ResponseCode === '00',
     * and redirects the browser back to FRONTEND_URL with result query parameters.
     */
    public function vnpayReturn(Request $request): RedirectResponse
    {
        $returnResult = $this->vnPayService->handleReturn($request->query());
        $redirectUrl = $this->vnPayService->buildFrontendRedirectUrl($returnResult);

        return redirect()->away($redirectUrl);
    }
}
