<?php

namespace App\Services\Escrow;

use App\Enums\PaymentStatus;
use App\Exceptions\EscrowLedgerIntegrityException;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Payment;
use Illuminate\Support\Carbon;

class VnPayService
{
    public function __construct(
        protected MockQrPaymentService $paymentService
    ) {}

    /**
     * Build a signed VNPay Sandbox v2.1.0 payment URL for a PENDING payment session.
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
        $vnpCreateDate = Carbon::now('Asia/Ho_Chi_Minh')->format('YmdHis');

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
        ];

        ksort($inputData);

        $hashdata = '';
        $query = '';
        $i = 0;

        foreach ($inputData as $key => $value) {
            $encodedPair = urlencode((string) $key) . '=' . urlencode((string) $value);
            if ($i === 1) {
                $hashdata .= '&' . $encodedPair;
            } else {
                $hashdata .= $encodedPair;
                $i = 1;
            }
            $query .= $encodedPair . '&';
        }

        $vnpSecureHash = hash_hmac('sha512', $hashdata, $hashSecret);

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

        $hashdata = '';
        $i = 0;
        foreach ($inputData as $key => $value) {
            $encodedPair = urlencode($key) . '=' . urlencode($value);
            if ($i === 1) {
                $hashdata .= '&' . $encodedPair;
            } else {
                $hashdata .= $encodedPair;
                $i = 1;
            }
        }

        $expectedHash = hash_hmac('sha512', $hashdata, $hashSecret);

        return hash_equals(strtolower($expectedHash), strtolower($receivedHash));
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

        if ($txnRef === '') {
            return [
                'RspCode' => '01',
                'Message' => 'Order not found',
            ];
        }

        $payment = Payment::where('payment_reference', $txnRef)->first();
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
     * Also updates Payment & Order idempotently when vnp_ResponseCode === '00' as a local demo fallback.
     */
    public function handleReturn(array $queryParams): array
    {
        if (! $this->verifySignature($queryParams)) {
            return [
                'success' => false,
                'title' => 'Xác thực thanh toán thất bại',
                'message' => 'Chữ ký VNPay không hợp lệ. Vui lòng kiểm tra lại đơn hàng trong ứng dụng.',
                'order_code' => null,
                'amount' => null,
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

        $payment = $txnRef !== ''
            ? Payment::with('order')->where('payment_reference', $txnRef)->first()
            : null;

        if (! $payment) {
            return [
                'success' => false,
                'title' => 'Không tìm thấy giao dịch',
                'message' => 'Không tìm thấy thông tin phiên thanh toán tương ứng. Bạn có thể đóng tab này để quay lại ứng dụng.',
                'order_code' => null,
                'amount' => null,
            ];
        }

        $expectedAmount = (int) round(((float) $payment->amount) * 100);
        if ($vnpAmount === null || $vnpAmount !== $expectedAmount) {
            return [
                'success' => false,
                'title' => 'Số tiền không khớp',
                'message' => 'Số tiền giao dịch không khớp với đơn hàng. Vui lòng quay lại ứng dụng để kiểm tra.',
                'order_code' => $payment->order?->order_code,
                'amount' => (float) $payment->amount,
            ];
        }

        if ($responseCode === '00' && $transactionStatus === '00') {
            try {
                $result = $this->paymentService->completePaymentByGateway($payment->id, 'VNPay');

                return [
                    'success' => true,
                    'title' => 'Thanh toán thành công',
                    'message' => 'Thanh toán thành công! Bạn có thể đóng tab này để quay lại ứng dụng.',
                    'order_code' => $result['order']->order_code,
                    'amount' => (float) $payment->amount,
                ];
            } catch (InvalidStateTransitionException|EscrowLedgerIntegrityException) {
                return [
                    'success' => false,
                    'title' => 'Không thể cập nhật đơn hàng',
                    'message' => 'Trạng thái đơn hàng hiện không hợp lệ để xác nhận thanh toán. Bạn có thể đóng tab này để quay lại ứng dụng.',
                    'order_code' => $payment->order?->order_code,
                    'amount' => (float) $payment->amount,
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
            'order_code' => $payment->order?->order_code,
            'amount' => (float) $payment->amount,
        ];
    }
}
