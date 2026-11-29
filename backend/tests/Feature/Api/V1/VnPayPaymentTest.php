<?php

namespace Tests\Feature\Api\V1;

use App\Enums\EscrowStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Category;
use App\Models\EscrowTransaction;
use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use App\Models\UserAddress;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class VnPayPaymentTest extends TestCase
{
    private function configureVnPaySandbox(): void
    {
        Config::set('services.vnpay.url', 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html');
        Config::set('services.vnpay.tmn_code', 'DEMO_TMN_01');
        Config::set('services.vnpay.hash_secret', 'TEST_VNPAY_SECRET_KEY_123456');
        Config::set('services.vnpay.return_url', 'http://localhost:8000/api/v1/payments/vnpay/return');
    }

    private function signVnPayParams(array $params, string $secret): array
    {
        ksort($params);
        $hashdata = '';
        $i = 0;
        foreach ($params as $key => $value) {
            $pair = urlencode((string) $key) . '=' . urlencode((string) $value);
            if ($i === 1) {
                $hashdata .= '&' . $pair;
            } else {
                $hashdata .= $pair;
                $i = 1;
            }
        }
        $params['vnp_SecureHash'] = hash_hmac('sha512', $hashdata, $secret);

        return $params;
    }

    public function test_place_order_generates_valid_vnpay_payment_url_and_ipn_confirms_idempotently(): void
    {
        $this->configureVnPaySandbox();

        $buyer = User::where('email', 'buyer.linh@izithrift.local')->firstOrFail();
        $seller = User::where('email', 'gau.vintage@izithrift.local')->firstOrFail();
        $category = Category::firstOrFail();
        $address = UserAddress::where('user_id', $buyer->id)->firstOrFail();

        $sellerProfile = SellerProfile::where('user_id', $seller->id)->firstOrFail();
        $initialEscrowHeld = (float) $sellerProfile->escrow_held_balance;

        $product = null;
        $order = null;

        try {
            $product = Product::create([
                'product_code' => 'PRD-VNP-' . time(),
                'seller_id' => $seller->id,
                'category_id' => $category->id,
                'title' => 'Áo Khoác Vintage VNPay Test',
                'slug' => 'ao-khoac-vintage-vnpay-' . time(),
                'description' => 'Sản phẩm test cổng thanh toán VNPay Sandbox',
                'condition' => 'LIKE_NEW',
                'defect_info' => 'Không lỗi',
                'listing_type' => 'FIXED_PRICE',
                'price' => 250000,
                'total_quantity' => 3,
                'available_quantity' => 3,
                'status' => 'APPROVED',
            ]);

            $token = $buyer->createToken('vnpay_test')->plainTextToken;

            // 1. Place Order -> returns signed VNPay payment_url
            $placeRes = $this->withHeader('Authorization', "Bearer {$token}")
                ->postJson('/api/v1/orders', [
                    'source' => 'BUY_NOW',
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'address_id' => $address->id,
                ]);

            $placeRes->assertStatus(201);
            $paymentUrl = $placeRes->json('data.payment_url');
            $this->assertNotEmpty($paymentUrl);
            $this->assertEquals($paymentUrl, $placeRes->json('data.payment.payment_url'));
            $this->assertStringStartsWith('https://sandbox.vnpayment.vn/paymentv2/vpcpay.html?', $paymentUrl);

            $parsedUrl = parse_url($paymentUrl);
            parse_str($parsedUrl['query'] ?? '', $queryParams);

            $order = Order::findOrFail($placeRes->json('data.order.id'));
            $payment = Payment::findOrFail($placeRes->json('data.payment.id'));

            $this->assertEquals('2.1.0', $queryParams['vnp_Version'] ?? null);
            $this->assertEquals('pay', $queryParams['vnp_Command'] ?? null);
            $this->assertEquals('DEMO_TMN_01', $queryParams['vnp_TmnCode'] ?? null);
            $this->assertEquals((string) ((int) round(((float) $payment->amount) * 100)), $queryParams['vnp_Amount'] ?? null);
            $this->assertEquals('VND', $queryParams['vnp_CurrCode'] ?? null);
            $this->assertEquals($payment->payment_reference, $queryParams['vnp_TxnRef'] ?? null);
            $this->assertEquals('other', $queryParams['vnp_OrderType'] ?? null);
            $this->assertEquals('vn', $queryParams['vnp_Locale'] ?? null);
            $this->assertEquals('http://localhost:8000/api/v1/payments/vnpay/return', $queryParams['vnp_ReturnUrl'] ?? null);
            $this->assertNotEmpty($queryParams['vnp_SecureHash'] ?? null);

            // 2. Public IPN with tampered hash -> RspCode 97
            $badIpn = $this->getJson('/api/v1/payments/vnpay/ipn?' . http_build_query([
                'vnp_TmnCode' => 'DEMO_TMN_01',
                'vnp_Amount' => (int) round(((float) $payment->amount) * 100),
                'vnp_TxnRef' => $payment->payment_reference,
                'vnp_ResponseCode' => '00',
                'vnp_TransactionStatus' => '00',
                'vnp_SecureHash' => 'invalid_signature',
            ]));
            $badIpn->assertStatus(200)->assertExactJson([
                'RspCode' => '97',
                'Message' => 'Invalid signature',
            ]);

            // 3. Public IPN with valid HMAC-SHA512 signature -> PAID + Escrow HELD
            $validCallbackParams = $this->signVnPayParams([
                'vnp_TmnCode' => 'DEMO_TMN_01',
                'vnp_Amount' => (int) round(((float) $payment->amount) * 100),
                'vnp_BankCode' => 'NCB',
                'vnp_OrderInfo' => "Thanh toan don hang {$order->order_code}",
                'vnp_PayDate' => '20261129150000',
                'vnp_ResponseCode' => '00',
                'vnp_TransactionNo' => '14290001',
                'vnp_TransactionStatus' => '00',
                'vnp_TxnRef' => $payment->payment_reference,
            ], 'TEST_VNPAY_SECRET_KEY_123456');

            $ipnRes = $this->getJson('/api/v1/payments/vnpay/ipn?' . http_build_query($validCallbackParams));
            $ipnRes->assertStatus(200)->assertExactJson([
                'RspCode' => '00',
                'Message' => 'Confirm Success',
            ]);

            $payment->refresh();
            $order->refresh();
            $sellerProfile->refresh();

            $this->assertEquals(PaymentStatus::PAID, $payment->status);
            $this->assertEquals(OrderStatus::PAID, $order->order_status);
            $this->assertEquals(PaymentStatus::PAID, $order->payment_status);
            $this->assertEquals(EscrowStatus::HELD, $order->escrow_status);
            $this->assertEquals(1, EscrowTransaction::where('order_id', $order->id)->count());
            $this->assertEquals(
                round($initialEscrowHeld + (float) $order->item_subtotal, 2),
                round((float) $sellerProfile->escrow_held_balance, 2)
            );

            // 4. Replay IPN -> still returns 00 Confirm Success and does NOT duplicate Escrow
            $ipnReplayRes = $this->getJson('/api/v1/payments/vnpay/ipn?' . http_build_query($validCallbackParams));
            $ipnReplayRes->assertStatus(200)->assertExactJson([
                'RspCode' => '00',
                'Message' => 'Confirm Success',
            ]);
            $this->assertEquals(1, EscrowTransaction::where('order_id', $order->id)->count());

            // 5. Public Return URL -> renders Vietnamese success HTML
            $returnRes = $this->get('/api/v1/payments/vnpay/return?' . http_build_query($validCallbackParams));
            $returnRes->assertStatus(200);
            $returnRes->assertSee('Thanh toán thành công! Bạn có thể đóng tab này để quay lại ứng dụng.');
        } finally {
            if ($order) {
                EscrowTransaction::where('order_id', $order->id)->delete();
                Notification::where('target_type', 'orders')->where('target_id', $order->id)->delete();
                Payment::where('order_id', $order->id)->delete();
                OrderItem::where('order_id', $order->id)->delete();
                $order->delete();
                $sellerProfile->escrow_held_balance = $initialEscrowHeld;
                $sellerProfile->save();
            }
            if ($product) {
                $product->delete();
            }
            $buyer->tokens()->where('name', 'vnpay_test')->delete();
        }
    }
}
