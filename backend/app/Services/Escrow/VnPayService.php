<?php

namespace App\Services\Escrow;

use App\Enums\PaymentStatus;
use App\Exceptions\EscrowLedgerIntegrityException;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class VnPayService
{
    public const TIMEZONE = 'Asia/Ho_Chi_Minh';

    public const DEFAULT_EXPIRE_MINUTES = 15;

    public function __construct(
        protected MockQrPaymentService $paymentService
    ) {}

    /**
     * Build a signed VNPay v2.1.0 payment URL for a single PENDING payment session.
     * Returns null when the payment is not PENDING or required VNPay env settings are missing.
     */
    public function createPaymentUrl(Payment $payment, ?string $ipAddress = null): ?string
    {
        return $this->createBatchPaymentUrl([$payment], $ipAddress);
    }

    /**
     * Build a signed VNPay v2.1.0 payment URL for one or more PENDING payments created in a single checkout.
     * Sums total_amount across ALL orders in the batch for vnp_Amount and links vnp_TxnRef -> all order_ids.
     *
     * @param  Payment[]  $payments
     */
    public function createBatchPaymentUrl(array $payments, ?string $ipAddress = null, ?string $txnRefOverride = null): ?string
    {
        $pendingPayments = [];
        foreach ($payments as $payment) {
            if (! $payment instanceof Payment) {
                continue;
            }
            $status = $payment->status instanceof PaymentStatus
                ? $payment->status->value
                : (string) $payment->status;
            if ($status === PaymentStatus::PENDING->value) {
                $pendingPayments[] = $payment;
            }
        }

        if (empty($pendingPayments)) {
            return null;
        }

        $vnpUrl = trim((string) config('services.vnpay.url', ''));
        $tmnCode = trim((string) config('services.vnpay.tmn_code', ''));
        $hashSecret = trim((string) config('services.vnpay.hash_secret', ''));
        $returnUrl = trim((string) config('services.vnpay.return_url', ''));

        if ($vnpUrl === '' || $tmnCode === '' || $hashSecret === '' || $returnUrl === '') {
            return null;
        }

        $primaryPayment = $pendingPayments[0];
        $txnRef = ($txnRefOverride !== null && trim($txnRefOverride) !== '')
            ? trim($txnRefOverride)
            : (string) $primaryPayment->payment_reference;

        $totalAmount = 0.0;
        $orderIds = [];
        $paymentIds = [];
        $now = Carbon::now(self::TIMEZONE);
        $earliestExpireCarbon = null;

        foreach ($pendingPayments as $payment) {
            $totalAmount = round($totalAmount + (float) $payment->amount, 2);
            if ($payment->order_id) {
                $orderIds[] = (int) $payment->order_id;
            }
            if ($payment->id) {
                $paymentIds[] = (int) $payment->id;
            }

            $rawExpiresAt = $payment->expires_at
                ?? ($payment->relationLoaded('order') ? $payment->order?->payment_expires_at : null);
            if ($rawExpiresAt !== null) {
                $candidate = Carbon::parse($rawExpiresAt)->setTimezone(self::TIMEZONE);
                if ($candidate->gt($now) && ($earliestExpireCarbon === null || $candidate->lt($earliestExpireCarbon))) {
                    $earliestExpireCarbon = $candidate;
                }
            }
        }

        $orderIds = array_values(array_unique($orderIds));
        $paymentIds = array_values(array_unique($paymentIds));
        if (! empty($orderIds)) {
            $cacheExpiry = $now->copy()->addHours(24);
            Cache::put("vnpay_orders:{$txnRef}", $orderIds, $cacheExpiry);
            Cache::put("vnpay_payments:{$txnRef}", $paymentIds, $cacheExpiry);
        }

        $orderCount = count($pendingPayments);
        if ($orderCount === 1) {
            $orderCode = $primaryPayment->relationLoaded('order') && $primaryPayment->order
                ? $primaryPayment->order->order_code
                : (string) ($primaryPayment->order()->value('order_code') ?? $primaryPayment->order_id);
            $orderInfo = "Thanh toan don hang {$orderCode}";
        } else {
            $orderInfo = "Thanh toan {$orderCount} don hang izithrift {$txnRef}";
        }

        $vnpIpAddr = ($ipAddress && filter_var($ipAddress, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4))
            ? $ipAddress
            : '127.0.0.1';

        $vnpAmount = (int) round($totalAmount * 100);
        $vnpCreateDate = $now->format('YmdHis');
        $expireCarbon = $earliestExpireCarbon ?? $now->copy()->addMinutes(self::DEFAULT_EXPIRE_MINUTES);
        $vnpExpireDate = $expireCarbon->format('YmdHis');

        $inputData = [
            'vnp_Version' => '2.1.0',
            'vnp_Command' => 'pay',
            'vnp_TmnCode' => $tmnCode,
            'vnp_Amount' => $vnpAmount,
            'vnp_CurrCode' => 'VND',
            'vnp_TxnRef' => $txnRef,
            'vnp_OrderInfo' => $orderInfo,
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
     * Resolve ALL Payments linked to a vnp_TxnRef (supports multi-order batches via Cache + DB payload fallback,
     * as well as single payment_reference or order_code lookups).
     *
     * @return Payment[]
     */
    protected function findPaymentsByTxnRef(string $txnRef): array
    {
        $cleanRef = trim($txnRef);
        if ($cleanRef === '') {
            return [];
        }

        $byOrderId = [];

        // 1. Fast path: Cache mapping vnpay_payments:{txnRef} / vnpay_orders:{txnRef}
        $cachedPaymentIds = Cache::get("vnpay_payments:{$cleanRef}");
        if (is_array($cachedPaymentIds) && ! empty($cachedPaymentIds)) {
            $ids = array_values(array_unique(array_filter(array_map('intval', $cachedPaymentIds), static fn (int $id): bool => $id > 0)));
            if (! empty($ids)) {
                $loaded = Payment::with('order')
                    ->whereIn('id', $ids)
                    ->orderBy('order_id')
                    ->orderBy('id')
                    ->get();
                foreach ($loaded as $p) {
                    $byOrderId[(int) $p->order_id] = $p;
                }
            }
        }

        if (empty($byOrderId)) {
            $cachedOrderIds = Cache::get("vnpay_orders:{$cleanRef}");
            if (is_array($cachedOrderIds) && ! empty($cachedOrderIds)) {
                $orderIds = array_values(array_unique(array_filter(array_map('intval', $cachedOrderIds), static fn (int $id): bool => $id > 0)));
                if (! empty($orderIds)) {
                    $loaded = Payment::with('order')
                        ->whereIn('order_id', $orderIds)
                        ->orderBy('order_id')
                        ->orderByDesc('id')
                        ->get();
                    foreach ($loaded as $p) {
                        $oid = (int) $p->order_id;
                        if (! isset($byOrderId[$oid])) {
                            $byOrderId[$oid] = $p;
                        }
                    }
                }
            }
        }

        // 2. Durable DB fallback: payments tagged with |TXN:{txnRef} in qr_payload
        if (empty($byOrderId)) {
            $suffix = "|TXN:{$cleanRef}";
            $escapedSuffix = addcslashes($suffix, '%_\\');
            $tagged = Payment::with('order')
                ->where('qr_payload', 'like', "%{$escapedSuffix}")
                ->orderBy('order_id')
                ->orderBy('id')
                ->get();
            foreach ($tagged as $p) {
                if (str_ends_with((string) $p->qr_payload, $suffix)) {
                    $byOrderId[(int) $p->order_id] = $p;
                }
            }
        }

        // 3. Single payment_reference or order_code fallback
        if (empty($byOrderId)) {
            $single = Payment::with('order')->where('payment_reference', $cleanRef)->first();
            if ($single) {
                $byOrderId[(int) $single->order_id] = $single;
            } else {
                $order = Order::where('order_code', $cleanRef)->first();
                if ($order) {
                    $fallbackPayment = Payment::where('order_id', $order->id)->latest('id')->first();
                    if ($fallbackPayment) {
                        $fallbackPayment->setRelation('order', $order);
                        $byOrderId[(int) $order->id] = $fallbackPayment;
                    }
                }
            }
        }

        ksort($byOrderId, SORT_NUMERIC);

        return array_values($byOrderId);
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

        $payments = $this->findPaymentsByTxnRef($txnRef);
        if (empty($payments)) {
            return [
                'RspCode' => '01',
                'Message' => 'Order not found',
            ];
        }

        $expectedTotal = 0.0;
        foreach ($payments as $p) {
            $expectedTotal = round($expectedTotal + (float) $p->amount, 2);
        }
        $expectedAmount = (int) round($expectedTotal * 100);
        if ($vnpAmount === null || $vnpAmount !== $expectedAmount) {
            return [
                'RspCode' => '04',
                'Message' => 'Invalid amount',
            ];
        }

        $paymentIds = array_map(static fn (Payment $p): int => (int) $p->id, $payments);

        if ($responseCode === '00' && $transactionStatus === '00') {
            try {
                $this->paymentService->completeBatchPaymentsByGateway($paymentIds, 'VNPay');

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

        $this->paymentService->cancelBatchUnpaidOrdersByGateway(
            $paymentIds,
            'Người mua hủy thanh toán VNPay',
            "VNPay thanh toán thất bại hoặc bị hủy (Mã phản hồi: {$responseCode})."
        );

        return [
            'RspCode' => '00',
            'Message' => 'Confirm Success',
        ];
    }

    /**
     * Process VNPay browser Return URL callback (GET /api/v1/payments/vnpay/return).
     * Verifies signature, updates ALL Payment & Order records linked to vnp_TxnRef idempotently
     * when vnp_ResponseCode === '00', and returns structured result data for frontend redirect.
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
                'order_count' => 0,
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

        $payments = $this->findPaymentsByTxnRef($txnRef);
        if (empty($payments)) {
            return [
                'success' => false,
                'title' => 'Không tìm thấy giao dịch',
                'message' => 'Không tìm thấy thông tin phiên thanh toán tương ứng. Bạn có thể đóng tab này để quay lại ứng dụng.',
                'order_id' => null,
                'order_code' => null,
                'order_count' => 0,
                'amount' => null,
                'response_code' => $responseCode !== '' ? $responseCode : '01',
            ];
        }

        $orderCount = count($payments);
        $primaryPayment = $payments[0];
        $primaryOrderId = $primaryPayment->order_id ? (int) $primaryPayment->order_id : null;
        $primaryOrderCode = $primaryPayment->order?->order_code;

        $expectedTotal = 0.0;
        foreach ($payments as $p) {
            $expectedTotal = round($expectedTotal + (float) $p->amount, 2);
        }
        $expectedAmount = (int) round($expectedTotal * 100);
        if ($vnpAmount === null || $vnpAmount !== $expectedAmount) {
            return [
                'success' => false,
                'title' => 'Số tiền không khớp',
                'message' => 'Số tiền giao dịch không khớp với đơn hàng. Vui lòng quay lại ứng dụng để kiểm tra.',
                'order_id' => $orderCount === 1 ? $primaryOrderId : null,
                'order_code' => $orderCount === 1 ? $primaryOrderCode : null,
                'order_count' => $orderCount,
                'amount' => $expectedTotal,
                'response_code' => '04',
            ];
        }

        $paymentIds = array_map(static fn (Payment $p): int => (int) $p->id, $payments);

        if ($responseCode === '00' && $transactionStatus === '00') {
            try {
                $result = $this->paymentService->completeBatchPaymentsByGateway($paymentIds, 'VNPay');
                $completedOrders = $result['orders'];
                $completedCount = (int) $result['order_count'];
                $firstCompleted = $completedOrders[0] ?? null;

                return [
                    'success' => true,
                    'title' => 'Thanh toán thành công',
                    'message' => 'Thanh toán thành công! Bạn có thể đóng tab này để quay lại ứng dụng.',
                    'order_id' => $completedCount === 1 && $firstCompleted ? (int) $firstCompleted->id : null,
                    'order_code' => $completedCount === 1 && $firstCompleted ? $firstCompleted->order_code : null,
                    'order_count' => $completedCount,
                    'amount' => $expectedTotal,
                    'response_code' => '00',
                ];
            } catch (InvalidStateTransitionException|EscrowLedgerIntegrityException) {
                return [
                    'success' => false,
                    'title' => 'Không thể cập nhật đơn hàng',
                    'message' => 'Trạng thái đơn hàng hiện không hợp lệ để xác nhận thanh toán. Bạn có thể đóng tab này để quay lại ứng dụng.',
                    'order_id' => $orderCount === 1 ? $primaryOrderId : null,
                    'order_code' => $orderCount === 1 ? $primaryOrderCode : null,
                    'order_count' => $orderCount,
                    'amount' => $expectedTotal,
                    'response_code' => '02',
                ];
            }
        }

        $this->paymentService->cancelBatchUnpaidOrdersByGateway(
            $paymentIds,
            'Người mua hủy thanh toán VNPay',
            "VNPay thanh toán thất bại hoặc bị hủy (Mã phản hồi: {$responseCode})."
        );

        return [
            'success' => false,
            'title' => 'Thanh toán chưa hoàn tất',
            'message' => 'Giao dịch thanh toán chưa hoàn tất hoặc đã bị hủy. Sản phẩm đã được khôi phục về trạng thái ban đầu.',
            'order_id' => $orderCount === 1 ? $primaryOrderId : null,
            'order_code' => $orderCount === 1 ? $primaryOrderCode : null,
            'order_count' => $orderCount,
            'amount' => $expectedTotal,
            'response_code' => $responseCode !== '' ? $responseCode : '99',
        ];
    }

    /**
     * Build a safe browser redirect URL pointing strictly to the server-configured FRONTEND_URL:
     * - Single order success:  /?vnpay_status=success&order_id={id}&order_count=1
     * - Multi-order success:   /?vnpay_status=success&order_count={count}
     * - Failure:               /?vnpay_status=failed[&order_id={id}][&order_count={count}][&response_code={code}]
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

        $isSuccess = ! empty($returnResult['success']);
        $orderCount = max(0, (int) ($returnResult['order_count'] ?? (! empty($returnResult['order_id']) ? 1 : 0)));
        $orderId = ! empty($returnResult['order_id']) ? (int) $returnResult['order_id'] : null;

        if ($isSuccess) {
            if ($orderCount <= 1 && $orderId !== null && $orderId > 0) {
                $params = [
                    'vnpay_status' => 'success',
                    'order_id' => $orderId,
                    'order_count' => 1,
                ];
            } else {
                $params = [
                    'vnpay_status' => 'success',
                    'order_count' => max(1, $orderCount),
                ];
            }
        } else {
            $params = [
                'vnpay_status' => 'failed',
            ];
            if ($orderCount <= 1 && $orderId !== null && $orderId > 0) {
                $params['order_id'] = $orderId;
            }
            if ($orderCount > 0) {
                $params['order_count'] = $orderCount;
            }
            if (! empty($returnResult['response_code'])) {
                $cleanCode = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $returnResult['response_code']);
                if ($cleanCode !== '') {
                    $params['response_code'] = $cleanCode;
                }
            }
        }

        $separator = $hasQuery ? '&' : '?';

        return $base . $separator . http_build_query($params);
    }
}
