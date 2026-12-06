<?php

namespace App\Services\Escrow;

use App\Enums\PaymentStatus;
use App\Exceptions\EscrowLedgerIntegrityException;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Carbon;

class VnPayService
{
    public const TIMEZONE = 'Asia/Ho_Chi_Minh';

    public const DEFAULT_EXPIRE_MINUTES = 15;

    public function __construct(
        protected MockQrPaymentService $paymentService
    ) {}

    /**
     * Build a signed VNPay v2.1.0 payment URL for a PENDING payment session.
     * Returns null when the payment is not PENDING or required VNPay env settings are missing.
     */
    public function createPaymentUrl(Payment $payment, ?string $ipAddress = null): ?string
    {
        $status = $payment->status instanceof PaymentStatus
            ? $payment->status->value
            : (string) $payment->status;

        if ($status !== PaymentStatus::PENDING->value) {
            return null;
        }

        $vnpUrl = trim((string) config('services.vnpay.url', ''));
        $tmnCode = trim((string) config('services.vnpay.tmn_code', ''));
        $hashSecret = trim((string) config('services.vnpay.hash_secret', ''));
        $returnUrl = trim((string) config('services.vnpay.return_url', ''));

        if ($vnpUrl === '' || $tmnCode === '' || $hashSecret === '' || $returnUrl === '') {
            return null;
        }

        $orderCode = $payment->relationLoaded('order') && $payment->order
            ? $payment->order->order_code
            : (string) ($payment->order()->value('order_code') ?? $payment->order_id);

        $vnpIpAddr = ($ipAddress && filter_var($ipAddress, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4))
            ? $ipAddress
            : '127.0.0.1';

        $vnpAmount = (int) round(((float) $payment->amount) * 100);
        $now = Carbon::now(self::TIMEZONE);
        $vnpCreateDate = $now->format('YmdHis');

        $rawExpiresAt = $payment->expires_at
            ?? ($payment->relationLoaded('order') ? $payment->order?->payment_expires_at : null);
        $expireCarbon = $rawExpiresAt !== null
            ? Carbon::parse($rawExpiresAt)->setTimezone(self::TIMEZONE)
            : $now->copy()->addMinutes(self::DEFAULT_EXPIRE_MINUTES);
        if ($expireCarbon->lte($now)) {
            $expireCarbon = $now->copy()->addMinutes(self::DEFAULT_EXPIRE_MINUTES);
        }
        $vnpExpireDate = $expireCarbon->format('YmdHis');

        $inputData = [
            'vnp_Version' => '2.1.0',
            'vnp_Command' => 'pay',
            'vnp_TmnCode' => $tmnCode,
            'vnp_Amount' => $vnpAmount,
            'vnp_CurrCode' => 'VND',
            'vnp_TxnRef' => (string) $payment->payment_reference,
            'vnp_OrderInfo' => "Thanh toan don hang {$orderCode}",
            'vnp_OrderType' => 'other',
            'vnp_Locale' => 'vn',
            'vnp_ReturnUrl' => $returnUrl,
            'vnp_IpAddr' => $vnpIpAddr,
            'vnp_CreateDate' => $vnpCreateDate,
            'vnp_ExpireDate' => $vnpExpireDate,
        ];

        ksort($inputData);

        $hashData = '';
        $query = '';
        $i = 0;

        foreach ($inputData as $key => $value) {
            $encodedPair = urlencode((string) $key) . '=' . urlencode((string) $value);
            if ($i === 1) {
                $hashData .= '&' . $encodedPair;
            } else {
                $hashData .= $encodedPair;
                $i = 1;
            }
            $query .= $encodedPair . '&';
        }

        $vnpSecureHash = hash_hmac('sha512', $hashData, $hashSecret);

        return $vnpUrl . '?' . $query . 'vnp_SecureHash=' . $vnpSecureHash;
    }

    /**
     * Verify VNPay v2.1.0 HMAC-SHA512 signature using constant-time comparison.
     */
    public function verifySignature(array $queryParams): bool
    {
        $hashSecret = trim((string) config('services.vnpay.hash_secret', ''));
        if ($hashSecret === '') {
            return false;
        }

        $inputData = [];
        foreach ($queryParams as $key => $value) {
            if (is_string($key) && str_starts_with($key, 'vnp_') && is_scalar($value)) {
                $inputData[$key] = (string) $value;
            }
        }

        $receivedHash = $inputData['vnp_SecureHash'] ?? '';
        unset($inputData['vnp_SecureHash'], $inputData['vnp_SecureHashType']);

        if ($receivedHash === '' || $inputData === []) {
            return false;
        }

        ksort($inputData);

        $hashData = '';
        $i = 0;
        foreach ($inputData as $key => $value) {
            $encodedPair = urlencode($key) . '=' . urlencode($value);
            if ($i === 1) {
                $hashData .= '&' . $encodedPair;
            } else {
                $hashData .= $encodedPair;
                $i = 1;
            }
        }

        $expectedHash = hash_hmac('sha512', $hashData, $hashSecret);

        return hash_equals(strtolower($expectedHash), strtolower($receivedHash));
    }

    /**
     * Resolve Payment by vnp_TxnRef (matches payment_reference first, then falls back to order_code).
     */
    protected function findPaymentByTxnRef(string $txnRef): ?Payment
    {
        if ($txnRef === '') {
            return null;
        }

        $payment = Payment::with('order')->where('payment_reference', $txnRef)->first();
        if ($payment) {
            return $payment;
        }

        $order = Order::where('order_code', $txnRef)->first();
        if (! $order) {
            return null;
        }

        $fallbackPayment = Payment::where('order_id', $order->id)->latest('id')->first();
        if ($fallbackPayment) {
            $fallbackPayment->setRelation('order', $order);
        }

        return $fallbackPayment;
    }

    /**
     * Process VNPay IPN callback (GET /api/v1/payments/vnpay/ipn).
     * Returns VNPay-compliant JSON payload with RspCode and Message.
     */
    public function handleIpn(array $queryParams): array
    {
        if (! $this->verifySignature($queryParams)) {
            return [
                'RspCode' => '97',
                'Message' => 'Invalid signature',
            ];
        }

        $txnRef = (string) ($queryParams['vnp_TxnRef'] ?? '');
        $responseCode = (string) ($queryParams['vnp_ResponseCode'] ?? '');
        $transactionStatus = isset($queryParams['vnp_TransactionStatus'])
            ? (string) $queryParams['vnp_TransactionStatus']
            : '00';
        $vnpAmount = isset($queryParams['vnp_Amount']) && is_numeric($queryParams['vnp_Amount'])
            ? (int) $queryParams['vnp_Amount']
            : null;

        $payment = $this->findPaymentByTxnRef($txnRef);
        if (! $payment) {
            return [
                'RspCode' => '01',
                'Message' => 'Order not found',
            ];
        }

        $expectedAmount = (int) round(((float) $payment->amount) * 100);
        if ($vnpAmount === null || $vnpAmount !== $expectedAmount) {
            return [
                'RspCode' => '04',
                'Message' => 'Invalid amount',
            ];
        }

        if ($responseCode === '00' && $transactionStatus === '00') {
            try {
                $this->paymentService->completePaymentByGateway($payment->id, 'VNPay');

                return [
                    'RspCode' => '00',
                    'Message' => 'Confirm Success',
                ];
            } catch (InvalidStateTransitionException) {
                return [
                    'RspCode' => '02',
                    'Message' => 'Order already confirmed or invalid status',
                ];
            } catch (EscrowLedgerIntegrityException) {
                return [
                    'RspCode' => '99',
                    'Message' => 'Internal error',
                ];
            }
        }

        $this->paymentService->markPaymentFailedByGateway(
            $payment->id,
            "VNPay thanh toán thất bại (Mã phản hồi: {$responseCode})."
        );

        return [
            'RspCode' => '00',
            'Message' => 'Confirm Success',
        ];
    }

    /**
     * Process VNPay browser Return URL callback (GET /api/v1/payments/vnpay/return).
     * Verifies signature, updates Payment & Order idempotently when vnp_ResponseCode === '00',
     * and returns structured result data for frontend redirect.
     */
    public function handleReturn(array $queryParams): array
    {
        $responseCode = (string) ($queryParams['vnp_ResponseCode'] ?? '');

        if (! $this->verifySignature($queryParams)) {
            return [
                'success' => false,
                'title' => 'Xác thực thanh toán thất bại',
                'message' => 'Chữ ký VNPay không hợp lệ. Vui lòng kiểm tra lại đơn hàng trong ứng dụng.',
                'order_id' => null,
                'order_code' => null,
                'amount' => null,
                'response_code' => '97',
            ];
        }

        $txnRef = (string) ($queryParams['vnp_TxnRef'] ?? '');
        $transactionStatus = isset($queryParams['vnp_TransactionStatus'])
            ? (string) $queryParams['vnp_TransactionStatus']
            : '00';
        $vnpAmount = isset($queryParams['vnp_Amount']) && is_numeric($queryParams['vnp_Amount'])
            ? (int) $queryParams['vnp_Amount']
            : null;

        $payment = $this->findPaymentByTxnRef($txnRef);
        if (! $payment) {
            return [
                'success' => false,
                'title' => 'Không tìm thấy giao dịch',
                'message' => 'Không tìm thấy thông tin phiên thanh toán tương ứng. Bạn có thể đóng tab này để quay lại ứng dụng.',
                'order_id' => null,
                'order_code' => null,
                'amount' => null,
                'response_code' => $responseCode !== '' ? $responseCode : '01',
            ];
        }

        $orderId = $payment->order_id ? (int) $payment->order_id : null;
        $orderCode = $payment->order?->order_code;

        $expectedAmount = (int) round(((float) $payment->amount) * 100);
        if ($vnpAmount === null || $vnpAmount !== $expectedAmount) {
            return [
                'success' => false,
                'title' => 'Số tiền không khớp',
                'message' => 'Số tiền giao dịch không khớp với đơn hàng. Vui lòng quay lại ứng dụng để kiểm tra.',
                'order_id' => $orderId,
                'order_code' => $orderCode,
                'amount' => (float) $payment->amount,
                'response_code' => '04',
            ];
        }

        if ($responseCode === '00' && $transactionStatus === '00') {
            try {
                $result = $this->paymentService->completePaymentByGateway($payment->id, 'VNPay');

                return [
                    'success' => true,
                    'title' => 'Thanh toán thành công',
                    'message' => 'Thanh toán thành công! Bạn có thể đóng tab này để quay lại ứng dụng.',
                    'order_id' => (int) $result['order']->id,
                    'order_code' => $result['order']->order_code,
                    'amount' => (float) $payment->amount,
                    'response_code' => '00',
                ];
            } catch (InvalidStateTransitionException|EscrowLedgerIntegrityException) {
                return [
                    'success' => false,
                    'title' => 'Không thể cập nhật đơn hàng',
                    'message' => 'Trạng thái đơn hàng hiện không hợp lệ để xác nhận thanh toán. Bạn có thể đóng tab này để quay lại ứng dụng.',
                    'order_id' => $orderId,
                    'order_code' => $orderCode,
                    'amount' => (float) $payment->amount,
                    'response_code' => '02',
                ];
            }
        }

        $this->paymentService->markPaymentFailedByGateway(
            $payment->id,
            "VNPay thanh toán thất bại hoặc bị hủy (Mã phản hồi: {$responseCode})."
        );

        return [
            'success' => false,
            'title' => 'Thanh toán chưa hoàn tất',
            'message' => 'Giao dịch thanh toán chưa hoàn tất hoặc đã bị hủy. Bạn có thể đóng tab này để quay lại ứng dụng.',
            'order_id' => $orderId,
            'order_code' => $orderCode,
            'amount' => (float) $payment->amount,
            'response_code' => $responseCode !== '' ? $responseCode : '99',
        ];
    }

    /**
     * Build a safe browser redirect URL pointing strictly to the server-configured FRONTEND_URL
     * with sanitized VNPay result query parameters.
     */
    public function buildFrontendRedirectUrl(array $returnResult): string
    {
        $configuredUrl = trim((string) config('services.vnpay.frontend_url', 'http://localhost:3000'));
        $parsed = parse_url($configuredUrl);
        $scheme = isset($parsed['scheme']) ? strtolower((string) $parsed['scheme']) : '';
        $host = isset($parsed['host']) ? (string) $parsed['host'] : '';

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            $configuredUrl = 'http://localhost:3000';
            $parsed = parse_url($configuredUrl);
        }

        $hasPath = isset($parsed['path']) && $parsed['path'] !== '';
        $hasQuery = isset($parsed['query']) && $parsed['query'] !== '';

        $base = $configuredUrl;
        if (! $hasPath && ! $hasQuery) {
            $base = rtrim($base, '/') . '/';
        }

        $params = [
            'vnpay_status' => ! empty($returnResult['success']) ? 'success' : 'failed',
        ];

        if (! empty($returnResult['order_id'])) {
            $params['order_id'] = (int) $returnResult['order_id'];
        }
        if (! empty($returnResult['order_code'])) {
            $params['order_code'] = (string) $returnResult['order_code'];
        }
        if (! empty($returnResult['response_code'])) {
            $cleanCode = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $returnResult['response_code']);
            if ($cleanCode !== '') {
                $params['response_code'] = $cleanCode;
            }
        }

        $separator = $hasQuery ? '&' : '?';

        return $base . $separator . http_build_query($params);
    }
}
