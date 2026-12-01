<?php

namespace Tests\Feature\Api\V1;

use App\Enums\AuctionStatus;
use App\Enums\OrderStatus;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Auction;
use App\Models\AuctionSession;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use App\Models\UserAddress;
use App\Models\UserProfile;
use App\Services\Order\OrderExpirationService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CheckoutConcurrencyAndIdempotencyTest extends TestCase
{
    /** @var array<int, int> */
    protected array $createdUserIds = [];

    /** @var array<int, int> */
    protected array $createdProductIds = [];

    /** @var array<int, int> */
    protected array $createdOrderIds = [];

    /** @var array<int, int> */
    protected array $createdAuctionIds = [];

    /** @var array<int, int> */
    protected array $createdSessionIds = [];

    protected function tearDown(): void
    {
        $this->cleanUpTestData();
        parent::tearDown();
    }

    protected function cleanUpTestData(): void
    {
        if (! empty($this->createdOrderIds)) {
            $orderIds = array_values(array_unique($this->createdOrderIds));
            DB::table('notifications')
                ->where('target_type', 'orders')
                ->whereIn('target_id', $orderIds)
                ->delete();
            DB::table('escrow_transactions')->whereIn('order_id', $orderIds)->delete();
            DB::table('payments')->whereIn('order_id', $orderIds)->delete();
            DB::table('order_items')->whereIn('order_id', $orderIds)->delete();
            DB::table('orders')->whereIn('id', $orderIds)->delete();
            $this->createdOrderIds = [];
        }

        if (! empty($this->createdAuctionIds)) {
            $auctionIds = array_values(array_unique($this->createdAuctionIds));
            DB::table('auction_watches')->whereIn('auction_id', $auctionIds)->delete();
            DB::table('auction_bids')->whereIn('auction_id', $auctionIds)->delete();
            DB::table('auctions')->whereIn('id', $auctionIds)->delete();
            $this->createdAuctionIds = [];
        }

        if (! empty($this->createdSessionIds)) {
            DB::table('auction_sessions')->whereIn('id', array_values(array_unique($this->createdSessionIds)))->delete();
            $this->createdSessionIds = [];
        }

        if (! empty($this->createdProductIds)) {
            $productIds = array_values(array_unique($this->createdProductIds));
            DB::table('cart_items')->whereIn('product_id', $productIds)->delete();
            DB::table('product_images')->whereIn('product_id', $productIds)->delete();
            DB::table('products')->whereIn('id', $productIds)->delete();
            $this->createdProductIds = [];
        }

        if (! empty($this->createdUserIds)) {
            $userIds = array_values(array_unique($this->createdUserIds));
            $cartIds = DB::table('carts')->whereIn('user_id', $userIds)->pluck('id')->all();
            if (! empty($cartIds)) {
                DB::table('cart_items')->whereIn('cart_id', $cartIds)->delete();
                DB::table('carts')->whereIn('id', $cartIds)->delete();
            }
            DB::table('personal_access_tokens')->whereIn('tokenable_id', $userIds)->delete();
            DB::table('notifications')->whereIn('user_id', $userIds)->delete();
            DB::table('user_addresses')->whereIn('user_id', $userIds)->delete();
            DB::table('seller_profiles')->whereIn('user_id', $userIds)->delete();
            DB::table('user_profiles')->whereIn('user_id', $userIds)->delete();
            DB::table('users')->whereIn('id', $userIds)->delete();
            $this->createdUserIds = [];
        }
    }

    protected function createIsolatedUser(string $prefix): User
    {
        $unique = $prefix . '_' . bin2hex(random_bytes(5));
        $user = User::create([
            'display_name' => 'User ' . $unique,
            'email' => $unique . '@izithrift.test',
            'password_hash' => Hash::make('Retro@2026'),
            'role' => UserRole::REGISTERED_USER,
            'status' => UserStatus::ACTIVE,
        ]);

        UserProfile::create([
            'user_id' => $user->id,
            'seasonal_decor_enabled' => true,
        ]);

        SellerProfile::create([
            'user_id' => $user->id,
            'shop_slug' => 'shop-' . $unique,
            'trust_score' => 100.00,
            'wallet_balance' => 0.00,
            'escrow_held_balance' => 0.00,
            'completed_orders_count' => 0,
            'dispute_lost_count' => 0,
            'auction_default_count' => 0,
        ]);

        UserAddress::create([
            'user_id' => $user->id,
            'recipient_name' => 'Recipient ' . $unique,
            'recipient_phone' => '0901234567',
            'province_city' => 'TP Hồ Chí Minh',
            'district_ward' => 'Quận 1, Bến Nghé',
            'street_address' => '123 Lê Lợi',
            'is_default' => true,
        ]);

        $this->createdUserIds[] = $user->id;

        return $user;
    }

    protected function createFixedPriceProduct(
        User $seller,
        string $title,
        int $stockQuantity = 1,
        float $price = 250000.00
    ): Product {
        $unique = 'chk_' . bin2hex(random_bytes(5));
        $category = Category::first() ?? Category::create([
            'name' => 'Đồ Vintage Test',
            'slug' => 'do-vintage-test-' . bin2hex(random_bytes(3)),
        ]);

        $product = Product::create([
            'product_code' => 'PRD-' . strtoupper(substr($unique, 0, 14)),
            'seller_id' => $seller->id,
            'category_id' => $category->id,
            'title' => $title,
            'slug' => 'slug-' . $unique,
            'description' => 'Mô tả sản phẩm kiểm thử đặt hàng đồng thời.',
            'condition' => 'LIKE_NEW',
            'defect_info' => 'Không có lỗi đáng kể',
            'listing_type' => 'FIXED_PRICE',
            'price' => $price,
            'total_quantity' => max(1, $stockQuantity),
            'available_quantity' => max(0, $stockQuantity),
            'status' => $stockQuantity > 0 ? ProductStatus::APPROVED : ProductStatus::SOLD,
        ]);

        $this->createdProductIds[] = $product->id;

        return $product;
    }

    /**
     * 1. Two buyers attempt to purchase the same product with stock_quantity = 1:
     *    - Buyer 1 succeeds (HTTP 201) and receives a PENDING_PAYMENT order.
     *    - Buyer 2 is rejected with HTTP 409 Conflict (OUT_OF_STOCK + out_of_stock_product_ids).
     *    - Product available_quantity stops strictly at 0 (never negative) and status becomes SOLD.
     */
    public function test_two_buyers_purchasing_single_stock_product_blocks_second_with_409_out_of_stock_and_stock_stops_at_zero(): void
    {
        $seller = $this->createIsolatedUser('seller_race');
        $buyer1 = $this->createIsolatedUser('buyer1_race');
        $buyer2 = $this->createIsolatedUser('buyer2_race');

        $productTitle = 'Áo Khoác Denim Vintage 1990 Độc Bản';
        $product = $this->createFixedPriceProduct($seller, $productTitle, 1, 320000.00);

        $token1 = $buyer1->createToken('buyer1_checkout')->plainTextToken;
        $token2 = $buyer2->createToken('buyer2_checkout')->plainTextToken;

        // Buyer 1 places order first -> succeeds (201)
        $res1 = $this->withHeader('Authorization', "Bearer {$token1}")
            ->postJson('/api/v1/orders', [
                'source' => 'BUY_NOW',
                'product_id' => $product->id,
                'quantity' => 1,
            ]);

        $res1->assertStatus(201);
        $order1Id = (int) $res1->json('data.order.id');
        $this->assertGreaterThan(0, $order1Id);
        $this->createdOrderIds[] = $order1Id;

        $product->refresh();
        $this->assertSame(0, (int) $product->available_quantity);
        $this->assertEquals(ProductStatus::SOLD, $product->status);

        // Buyer 2 attempts to purchase the same product -> blocked with 409 OUT_OF_STOCK
        auth()->forgetGuards();
        $res2 = $this->withHeader('Authorization', "Bearer {$token2}")
            ->postJson('/api/v1/orders', [
                'source' => 'BUY_NOW',
                'product_id' => $product->id,
                'quantity' => 1,
            ]);

        $res2->assertStatus(409);
        $res2->assertJson([
            'error_code' => 'OUT_OF_STOCK',
            'message' => "Rất tiếc, sản phẩm {$productTitle} vừa có người khác mua mất!",
            'out_of_stock_product_ids' => [$product->id],
        ]);

        // Verify database integrity: stock stops strictly at 0 (never negative) and only 1 order exists
        $product->refresh();
        $this->assertSame(0, (int) $product->available_quantity);
        $this->assertGreaterThanOrEqual(0, (int) $product->available_quantity);
        $this->assertEquals(ProductStatus::SOLD, $product->status);

        $orderCountForProduct = OrderItem::where('product_id', $product->id)->count();
        $this->assertSame(1, $orderCountForProduct);
    }

    /**
     * 2. Multi-product cart checkout acquires sorted ascending product row locks
     *    and rolls back ALL stock deductions if any item is out of stock.
     */
    public function test_checkout_locks_products_in_ascending_id_order_and_rolls_back_all_when_any_item_out_of_stock(): void
    {
        $seller = $this->createIsolatedUser('seller_cart_lock');
        $buyer1 = $this->createIsolatedUser('buyer1_cart_lock');
        $buyer2 = $this->createIsolatedUser('buyer2_cart_lock');

        $productA = $this->createFixedPriceProduct($seller, 'Máy Ảnh Film Cổ Điển A', 3, 450000.00);
        $productB = $this->createFixedPriceProduct($seller, 'Đồng Hồ Cơ Vintage B', 1, 550000.00);

        // Buyer 1 puts both items into cart (inserting higher ID first to test ORDER BY id ASC)
        $cart = Cart::firstOrCreate(['user_id' => $buyer1->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $productB->id,
            'seller_id' => $seller->id,
            'quantity' => 1,
            'is_selected' => true,
        ]);
        CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $productA->id,
            'seller_id' => $seller->id,
            'quantity' => 1,
            'is_selected' => true,
        ]);

        // Buyer 2 buys the last unit of productB before Buyer 1 checks out
        $token2 = $buyer2->createToken('buyer2_grab')->plainTextToken;
        $grabRes = $this->withHeader('Authorization', "Bearer {$token2}")
            ->postJson('/api/v1/orders', [
                'source' => 'BUY_NOW',
                'product_id' => $productB->id,
                'quantity' => 1,
            ]);
        $grabRes->assertStatus(201);
        $this->createdOrderIds[] = (int) $grabRes->json('data.order.id');

        // Buyer 1 checks out cart containing productA (in stock) + productB (now out of stock)
        auth()->forgetGuards();
        $token1 = $buyer1->createToken('buyer1_cart_checkout')->plainTextToken;

        DB::flushQueryLog();
        DB::enableQueryLog();

        $checkoutRes = $this->withHeader('Authorization', "Bearer {$token1}")
            ->postJson('/api/v1/orders', [
                'source' => 'CART',
            ]);

        $queryLog = DB::getQueryLog();
        DB::disableQueryLog();

        $checkoutRes->assertStatus(409);
        $checkoutRes->assertJson([
            'error_code' => 'OUT_OF_STOCK',
            'message' => "Rất tiếc, sản phẩm {$productB->title} vừa có người khác mua mất!",
            'out_of_stock_product_ids' => [$productB->id],
        ]);

        // Verify pessimistic lock query sorted products by id ASC
        $foundSortedLockQuery = false;
        foreach ($queryLog as $entry) {
            $sql = strtolower($entry['query']);
            if (
                str_contains($sql, 'products')
                && str_contains($sql, 'order by "id" asc')
                && str_contains($sql, 'for update')
            ) {
                $foundSortedLockQuery = true;
                break;
            }
        }
        $this->assertTrue($foundSortedLockQuery, 'Checkout must lock products using ORDER BY id ASC FOR UPDATE.');

        // Verify full rollback: productA stock untouched (still 3), buyer1 has 0 orders
        $productA->refresh();
        $productB->refresh();
        $this->assertSame(3, (int) $productA->available_quantity);
        $this->assertSame(0, (int) $productB->available_quantity);
        $this->assertSame(0, Order::where('buyer_id', $buyer1->id)->count());
    }

    /**
     * 3. Product locked by an active auction cannot be purchased via fixed-price checkout (409 OUT_OF_STOCK).
     */
    public function test_checkout_blocks_product_locked_by_active_auction_with_409_out_of_stock(): void
    {
        $seller = $this->createIsolatedUser('seller_auc_lock');
        $buyer = $this->createIsolatedUser('buyer_auc_lock');

        $product = $this->createFixedPriceProduct($seller, 'Đĩa Than Nhạc Trịnh Hiếm', 1, 400000.00);

        $session = AuctionSession::first();
        if (! $session) {
            $session = AuctionSession::create([
                'session_code' => 'SES-TEST-' . strtoupper(bin2hex(random_bytes(4))),
                'title' => 'Phiên Đấu Giá Kiểm Thử',
                'starts_at' => now()->subHour(),
                'ends_at' => now()->addHours(2),
                'default_min_increment' => 20000.00,
                'status' => 'ACTIVE',
            ]);
            $this->createdSessionIds[] = $session->id;
        }

        $auction = Auction::create([
            'auction_code' => 'AUC-LOCK-' . strtoupper(bin2hex(random_bytes(4))),
            'product_id' => $product->id,
            'seller_id' => $seller->id,
            'session_id' => $session->id,
            'starting_price' => 400000.00,
            'min_bid_increment' => 20000.00,
            'current_highest_bid' => 0.00,
            'bid_count' => 0,
            'watch_count' => 0,
            'auction_starts_at' => now()->subMinutes(10),
            'auction_ends_at' => now()->addMinutes(50),
            'status' => AuctionStatus::LIVE,
        ]);
        $this->createdAuctionIds[] = $auction->id;

        $token = $buyer->createToken('buyer_auc_checkout')->plainTextToken;
        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/orders', [
                'source' => 'BUY_NOW',
                'product_id' => $product->id,
                'quantity' => 1,
            ]);

        $response->assertStatus(409);
        $response->assertJsonPath('error_code', 'OUT_OF_STOCK');
        $response->assertJsonPath('out_of_stock_product_ids', [$product->id]);
        $this->assertSame(1, (int) $product->fresh()->available_quantity);
        $this->assertSame(0, Order::where('buyer_id', $buyer->id)->count());
    }

    /**
     * 4. Idempotency-Key returns the same order without duplicate creation or double stock deduction,
     *    and remains strictly isolated per user_id.
     */
    public function test_idempotency_key_deduplicates_order_creation_and_isolates_by_user(): void
    {
        Cache::flush();

        $seller = $this->createIsolatedUser('seller_idem');
        $buyer1 = $this->createIsolatedUser('buyer1_idem');
        $buyer2 = $this->createIsolatedUser('buyer2_idem');

        $product = $this->createFixedPriceProduct($seller, 'Túi Da Vintage Thủ Công', 3, 350000.00);
        $idempotencyKey = 'order-idem-' . bin2hex(random_bytes(8));

        $token1 = $buyer1->createToken('buyer1_idem')->plainTextToken;

        // First request with Idempotency-Key -> creates order (201) and deducts 1 stock (3 -> 2)
        $res1 = $this->withHeaders([
            'Authorization' => "Bearer {$token1}",
            'Idempotency-Key' => $idempotencyKey,
        ])->postJson('/api/v1/orders', [
            'source' => 'BUY_NOW',
            'product_id' => $product->id,
            'quantity' => 1,
        ]);

        $res1->assertStatus(201);
        $res1->assertJsonPath('data.idempotent_replay', false);
        $order1Id = (int) $res1->json('data.order.id');
        $this->createdOrderIds[] = $order1Id;

        $this->assertSame(2, (int) $product->fresh()->available_quantity);
        $this->assertSame(1, Order::where('buyer_id', $buyer1->id)->count());

        // Second request from SAME buyer with SAME Idempotency-Key -> replays exact order without deducting stock again
        $res2 = $this->withHeaders([
            'Authorization' => "Bearer {$token1}",
            'Idempotency-Key' => $idempotencyKey,
        ])->postJson('/api/v1/orders', [
            'source' => 'BUY_NOW',
            'product_id' => $product->id,
            'quantity' => 1,
        ]);

        $res2->assertStatus(200);
        $res2->assertJsonPath('data.idempotent_replay', true);
        $this->assertSame($order1Id, (int) $res2->json('data.order.id'));
        $this->assertSame(2, (int) $product->fresh()->available_quantity);
        $this->assertSame(1, Order::where('buyer_id', $buyer1->id)->count());

        // Request from DIFFERENT buyer with SAME Idempotency-Key -> must create separate order (user-scoped isolation)
        auth()->forgetGuards();
        $token2 = $buyer2->createToken('buyer2_idem')->plainTextToken;
        $res3 = $this->withHeaders([
            'Authorization' => "Bearer {$token2}",
            'Idempotency-Key' => $idempotencyKey,
        ])->postJson('/api/v1/orders', [
            'source' => 'BUY_NOW',
            'product_id' => $product->id,
            'quantity' => 1,
        ]);

        $res3->assertStatus(201);
        $res3->assertJsonPath('data.idempotent_replay', false);
        $order2Id = (int) $res3->json('data.order.id');
        $this->createdOrderIds[] = $order2Id;

        $this->assertNotSame($order1Id, $order2Id);
        $this->assertSame(1, (int) $product->fresh()->available_quantity);
        $this->assertSame(1, Order::where('buyer_id', $buyer2->id)->count());
    }

    /**
     * 5. Cancelling an order repeatedly or running overdue auto-cancellation on an already-cancelled
     *    order restores product stock strictly once (prevents double stock restoration).
     */
    public function test_cancelling_and_expiring_order_restores_stock_strictly_once(): void
    {
        $seller = $this->createIsolatedUser('seller_cancel_once');
        $buyer = $this->createIsolatedUser('buyer_cancel_once');

        $product = $this->createFixedPriceProduct($seller, 'Kính Mát Vintage Gọng Đồi Mồi', 2, 280000.00);
        $token = $buyer->createToken('buyer_cancel_once')->plainTextToken;

        // Place order for 1 unit (stock 2 -> 1)
        $orderRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/orders', [
                'source' => 'BUY_NOW',
                'product_id' => $product->id,
                'quantity' => 1,
            ]);
        $orderRes->assertStatus(201);
        $orderId = (int) $orderRes->json('data.order.id');
        $this->createdOrderIds[] = $orderId;

        $this->assertSame(1, (int) $product->fresh()->available_quantity);

        // First cancel succeeds and restores stock once (1 -> 2)
        $cancelRes1 = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/v1/orders/{$orderId}/cancel", [
                'reason' => 'Tôi đặt nhầm sản phẩm',
            ]);
        $cancelRes1->assertStatus(200);
        $this->assertEquals(OrderStatus::CANCELLED, Order::findOrFail($orderId)->order_status);
        $this->assertSame(2, (int) $product->fresh()->available_quantity);

        // Second cancel attempt is blocked with 409 and must NOT add stock again
        $cancelRes2 = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/v1/orders/{$orderId}/cancel", [
                'reason' => 'Thử hủy trùng lần 2',
            ]);
        $cancelRes2->assertStatus(409);
        $this->assertSame(2, (int) $product->fresh()->available_quantity);

        // Running overdue expiration on the already-cancelled order must also be a no-op
        Order::where('id', $orderId)->update(['payment_expires_at' => now()->subMinutes(10)]);
        app(OrderExpirationService::class)->expireOrderIfOverdue($orderId);
        $this->assertSame(2, (int) $product->fresh()->available_quantity);
    }
}
