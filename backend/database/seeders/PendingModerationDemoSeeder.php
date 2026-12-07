<?php

namespace Database\Seeders;

use App\Enums\ProductCondition;
use App\Enums\ProductStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PendingModerationDemoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $seller = User::query()->orderBy('id')->first();
        $category = Category::query()->orderBy('id')->first();
        $brand = Brand::query()->orderBy('id')->first();

        if (! $seller || ! $category || ! $brand) {
            $this->command?->warn('Thiếu dữ liệu User, Category hoặc Brand trong cơ sở dữ liệu.');

            return;
        }

        $productsData = [
            // 3 sản phẩm Mua ngay
            [
                'code' => 'PRD-2026-9001',
                'title' => 'Áo Khoác Denim Vintage Nhật Bản',
                'slug' => 'ao-khoac-denim-vintage-nhat-ban',
                'desc' => 'Áo khoác denim vintage xuất Nhật chất vải cotton dày dặn, đường may chắc chắn, phom cổ điển dễ phối đồ hằng ngày.',
                'condition' => ProductCondition::GOOD,
                'defect' => 'Bạc màu nhẹ tự nhiên ở phần cổ tay và viền túi.',
                'type' => 'FIXED_PRICE',
                'price' => 450000.00,
                'qty' => 1,
                'image' => 'https://images.pexels.com/photos/36079341/pexels-photo-36079341.jpeg?auto=compress&cs=tinysrgb&w=800',
            ],
            [
                'code' => 'PRD-2026-9002',
                'title' => 'Máy Ảnh Film Canon AE-1 Kèm Lens 50mm',
                'slug' => 'may-anh-film-canon-ae-1-kem-lens-50mm',
                'desc' => 'Bộ máy ảnh film cơ huyền thoại Canon AE-1 kèm ống kính 50mm, đo sáng chuẩn, màn trập nảy êm, phù hợp người mới chơi và sưu tầm.',
                'condition' => ProductCondition::LIKE_NEW,
                'defect' => 'Trầy nhẹ đáy máy do đặt bàn, kính ngắm và ống kính trong sạch.',
                'type' => 'FIXED_PRICE',
                'price' => 2850000.00,
                'qty' => 1,
                'image' => 'https://images.pexels.com/photos/102108/pexels-photo-102108.jpeg?auto=compress&cs=tinysrgb&w=800',
            ],
            [
                'code' => 'PRD-2026-9003',
                'title' => 'Túi Đeo Chéo Da Thật Retro Nâu Bò',
                'slug' => 'tui-deo-cheo-da-that-retro-nau-bo',
                'desc' => 'Túi đeo chéo làm từ da bò thật thuộc thảo mộc, khóa đồng cổ điển, dây đeo tùy chỉnh độ dài, ngăn chứa gọn gàng tiện lợi.',
                'condition' => ProductCondition::GOOD,
                'defect' => 'Mặt da lên màu đậm nhẹ ở góc đáy theo thời gian sử dụng.',
                'type' => 'FIXED_PRICE',
                'price' => 590000.00,
                'qty' => 1,
                'image' => 'https://images.pexels.com/photos/29464416/pexels-photo-29464416.jpeg?auto=compress&cs=tinysrgb&w=800',
            ],

            // 3 sản phẩm Đấu giá
            [
                'code' => 'PRD-2026-9004',
                'auction_code' => 'AUC-2026-9004',
                'title' => 'Đồng Hồ Cơ Seiko 5 Automatic 1980s',
                'slug' => 'dong-ho-co-seiko-5-automatic-1980s',
                'desc' => 'Đồng hồ cơ tự động Seiko 5 sản xuất thập niên 1980s, lịch thứ ngày hoạt động tốt, mặt số cổ điển giữ độ sắc nét cao.',
                'condition' => ProductCondition::GOOD,
                'defect' => 'Vỏ thép có vài vết xước mảnh nhẹ, bộ máy cơ đã kiểm tra chạy ổn định.',
                'type' => 'AUCTION',
                'price' => 900000.00,
                'bid_step' => 50000.00,
                'qty' => 1,
                'image' => 'https://images.pexels.com/photos/29325644/pexels-photo-29325644.jpeg?auto=compress&cs=tinysrgb&w=800',
            ],
            [
                'code' => 'PRD-2026-9005',
                'auction_code' => 'AUC-2026-9005',
                'title' => 'Giày Boots Da Lộn Vintage Size 41',
                'slug' => 'giay-boots-da-lon-vintage-size-41',
                'desc' => 'Đôi boots cổ lửng da lộn phong cách vintage size 41, đường khâu đế chắc chắn, lót trong êm chân, phù hợp phối đồ thu đông.',
                'condition' => ProductCondition::FAIR,
                'defect' => 'Bề mặt da lộn hơi xù nhẹ ở mũi giày, đế cao su còn bám tốt.',
                'type' => 'AUCTION',
                'price' => 600000.00,
                'bid_step' => 50000.00,
                'qty' => 1,
                'image' => 'https://images.unsplash.com/photo-1608256246200-53e635b5b65f?w=800',
            ],
            [
                'code' => 'PRD-2026-9006',
                'auction_code' => 'AUC-2026-9006',
                'title' => 'Máy Nghe Nhạc Cassette Sony Walkman Cổ',
                'slug' => 'may-nghe-nhac-cassette-sony-walkman-co',
                'desc' => 'Máy nghe nhạc băng cassette Sony Walkman cổ điển nguyên bản, âm thanh analog mộc mạc, phím bấm cơ học nảy tốt, thích hợp sưu tầm.',
                'condition' => ProductCondition::LIKE_NEW,
                'defect' => 'Xước nhẹ mặt lưng nhựa, đầu từ sạch và dây curoa mới thay hoạt động êm.',
                'type' => 'AUCTION',
                'price' => 1200000.00,
                'bid_step' => 50000.00,
                'qty' => 1,
                'image' => 'https://images.pexels.com/photos/17941536/pexels-photo-17941536.jpeg?auto=compress&cs=tinysrgb&w=800',
            ],
        ];

        $hasAuctionsTable = Schema::hasTable('auctions');
        $auctionColumns = $hasAuctionsTable ? Schema::getColumnListing('auctions') : [];
        $pendingAuctionStatus = $this->resolvePendingAuctionStatus();
        $sessionId = Schema::hasTable('auction_sessions')
            ? DB::table('auction_sessions')->orderBy('id')->value('id')
            : null;

        foreach ($productsData as $pd) {
            $product = Product::firstOrCreate(
                ['product_code' => $pd['code']],
                [
                    'seller_id' => $seller->id,
                    'category_id' => $category->id,
                    'brand_id' => $brand->id,
                    'title' => $pd['title'],
                    'slug' => $pd['slug'],
                    'description' => $pd['desc'],
                    'condition' => $pd['condition'],
                    'defect_info' => $pd['defect'],
                    'listing_type' => $pd['type'],
                    'price' => $pd['price'],
                    'total_quantity' => $pd['qty'],
                    'available_quantity' => $pd['qty'],
                    'verification_level' => 'UNVERIFIED',
                    'status' => ProductStatus::PENDING_REVIEW,
                    'rejection_reason' => null,
                    'favorite_count' => 0,
                    'approved_at' => null,
                    'approved_by' => null,
                ]
            );

            ProductImage::firstOrCreate(
                [
                    'product_id' => $product->id,
                    'sort_order' => 1,
                ],
                [
                    'image_url' => $pd['image'],
                    'image_type' => 'GALLERY',
                    'is_primary' => true,
                    'file_size_bytes' => 1024000,
                ]
            );

            if ($pd['type'] === 'AUCTION' && $hasAuctionsTable) {
                if (in_array('session_id', $auctionColumns, true) && $sessionId === null) {
                    $this->command?->warn('Thiếu dữ liệu phiên đấu giá trong bảng auction_sessions.');

                    continue;
                }

                $startsAt = now('Asia/Ho_Chi_Minh')->addHour();
                $endsAt = now('Asia/Ho_Chi_Minh')->addDays(3);

                $candidateAuctionData = [
                    'session_id' => $sessionId,
                    'seller_id' => $seller->id,
                    'auction_code' => $pd['auction_code'],
                    'code' => $pd['auction_code'],
                    'starting_price' => $pd['price'],
                    'start_price' => $pd['price'],
                    'initial_price' => $pd['price'],
                    'current_price' => $pd['price'],
                    'current_bid' => $pd['price'],
                    'bid_increment' => $pd['bid_step'],
                    'min_bid_increment' => $pd['bid_step'],
                    'step_price' => $pd['bid_step'],
                    'bid_step' => $pd['bid_step'],
                    'total_bids' => 0,
                    'bid_count' => 0,
                    'bids_count' => 0,
                    'starts_at' => $startsAt,
                    'start_time' => $startsAt,
                    'auction_starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'end_time' => $endsAt,
                    'auction_ends_at' => $endsAt,
                    'original_ends_at' => $endsAt,
                    'duration_hours' => 72,
                    'duration_minutes' => 4320,
                    'anti_sniping_window_seconds' => 120,
                    'anti_sniping_extension_seconds' => 120,
                    'extension_count' => 0,
                    'status' => $pendingAuctionStatus,
                ];

                $auctionData = array_intersect_key(
                    $candidateAuctionData,
                    array_flip($auctionColumns)
                );

                if (class_exists(\App\Models\Auction::class)) {
                    \App\Models\Auction::unguarded(function () use ($product, $auctionData): void {
                        \App\Models\Auction::firstOrCreate(
                            ['product_id' => $product->id],
                            $auctionData
                        );
                    });
                } elseif (! DB::table('auctions')->where('product_id', $product->id)->exists()) {
                    $now = now();
                    if (in_array('created_at', $auctionColumns, true)) {
                        $auctionData['created_at'] = $now;
                    }
                    if (in_array('updated_at', $auctionColumns, true)) {
                        $auctionData['updated_at'] = $now;
                    }

                    DB::table('auctions')->insert(array_merge(
                        ['product_id' => $product->id],
                        $auctionData
                    ));
                }
            }
        }
    }

    private function resolvePendingAuctionStatus(): string
    {
        if (enum_exists(\App\Enums\AuctionStatus::class) && is_subclass_of(\App\Enums\AuctionStatus::class, \BackedEnum::class)) {
            $caseMap = [];
            foreach (\App\Enums\AuctionStatus::cases() as $case) {
                $caseMap[strtoupper((string) $case->value)] = (string) $case->value;
            }

            foreach (['PENDING_REVIEW', 'PENDING', 'PENDING_APPROVAL', 'SCHEDULED', 'DRAFT'] as $candidate) {
                if (isset($caseMap[$candidate])) {
                    return $caseMap[$candidate];
                }
            }
        }

        return 'PENDING_REVIEW';
    }
}
