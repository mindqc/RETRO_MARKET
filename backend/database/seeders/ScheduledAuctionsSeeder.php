<?php

namespace Database\Seeders;

use App\Enums\AuctionStatus;
use App\Models\Auction;
use App\Models\AuctionBid;
use App\Models\AuctionSession;
use App\Models\AuctionWatch;
use App\Models\Product;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class ScheduledAuctionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $admin = User::where('email', 'admin@izithrift.local')->firstOrFail();
        $sellerA = User::where('email', 'gau.vintage@izithrift.local')->firstOrFail();
        $sellerB = User::where('email', 'retrolab.sg@izithrift.local')->firstOrFail();
        $sellerC = User::where('email', 'tiemnhamay@izithrift.local')->firstOrFail();
        $buyer1 = User::where('email', 'buyer.linh@izithrift.local')->firstOrFail();
        $buyer2 = User::where('email', 'buyer.kiet@izithrift.local')->firstOrFail();
        $buyer3 = User::where('email', 'buyer.ha@izithrift.local')->firstOrFail();
        $demoUser = User::where('email', '23520310@gmail.com')->firstOrFail();
        $demoUserNam = User::where('email', '23520977@gmail.com')->firstOrFail();

        $now = Carbon::now('Asia/Ho_Chi_Minh');

        // -------------------------------------------------------------------------
        // 1. AUCTION SESSIONS (3 Sessions)
        // -------------------------------------------------------------------------
        $session1 = AuctionSession::updateOrCreate(
            ['session_code' => 'SESS-2026-0001'],
            [
                'title' => 'Phiên Đấu Giá Retro Cuối Tuần - Sáng Thứ Bảy',
                'starts_at' => $now->copy()->subHours(2),
                'ends_at' => $now->copy()->addHours(48),
                'default_min_increment' => 50000.00,
                'status' => 'ACTIVE',
                'created_by' => $admin->id,
            ]
        );

        $session2 = AuctionSession::updateOrCreate(
            ['session_code' => 'SESS-2026-0002'],
            [
                'title' => 'Phiên Đêm Đồng Hồ & Máy Ảnh Cổ Điển',
                'starts_at' => $now->copy()->subHour(),
                'ends_at' => $now->copy()->addHours(48),
                'default_min_increment' => 50000.00,
                'status' => 'ACTIVE',
                'created_by' => $admin->id,
            ]
        );

        $session3 = AuctionSession::updateOrCreate(
            ['session_code' => 'SESS-2026-0003'],
            [
                'title' => 'Phiên Đặc Biệt Giáng Sinh Ấm Áp',
                'starts_at' => $now->copy()->subDays(1),
                'ends_at' => $now->copy()->subHours(2),
                'default_min_increment' => 30000.00,
                'status' => 'ACTIVE',
                'created_by' => $admin->id,
            ]
        );

        // Fetch auction products
        $prd7 = Product::where('product_code', 'PRD-2026-0007')->firstOrFail();   // Máy Ảnh Film Cơ Olympus OM-10
        $prd8 = Product::where('product_code', 'PRD-2026-0008')->firstOrFail();   // Đồng Hồ Cơ Tự Động 17 Jewels Mặt Kem Dây Da 70s
        $prd9 = Product::where('product_code', 'PRD-2026-0009')->firstOrFail();   // Túi Da Bò Coach Vintage Dinky
        $prd10 = Product::where('product_code', 'PRD-2026-0010')->firstOrFail();  // Đôi Bốt Da Dr. Martens 1460 (Completed order ref)
        $prd11 = Product::where('product_code', 'PRD-2026-0011')->firstOrFail();  // Áo Len Cardigan Dệt Sợi Cổ Điển
        $prd17 = Product::where('product_code', 'PRD-2026-0017')->firstOrFail();  // Áo Khoác Da Biker Vintage 80s
        $prd18 = Product::where('product_code', 'PRD-2026-0018')->firstOrFail();  // Máy Nghe Nhạc Sony Walkman Cassette 90s
        $prd21 = Product::where('product_code', 'PRD-2026-0021')->firstOrFail();  // Máy Ảnh Film Olympus Trip 35 (Shop Nguyễn Hữu Phương Nam)

        // -------------------------------------------------------------------------
        // 2. 6 REAL ACTIVE AUCTIONS FOR LIVE DEMO (app timezone: Asia/Ho_Chi_Minh)
        // -------------------------------------------------------------------------

        // 2.1. AUC-2026-0002 (id = 1, FAST 5-MINUTE DEMO): Đồng Hồ Cơ Tự Động 17 Jewels Mặt Kem Dây Da 70s
        // Leading bid placed by 23520310@gmail.com (Nguyễn Minh Đức) so auto-settle -> payment triggers in 5 minutes.
        $aucWatchDemo = Auction::updateOrCreate(
            ['auction_code' => 'AUC-2026-0002'],
            [
                'product_id' => $prd8->id,
                'seller_id' => $sellerB->id,
                'session_id' => $session1->id,
                'starting_price' => 600000.00,
                'min_bid_increment' => 50000.00,
                'reserve_price' => null,
                'current_highest_bid' => 650000.00,
                'leading_bidder_id' => $demoUser->id,
                'winner_id' => null,
                'bid_count' => 1,
                'watch_count' => 2,
                'auction_starts_at' => $now->copy()->subMinutes(5),
                'auction_ends_at' => (clone $now)->addMinutes(5),
                'extended_count' => 0,
                'closed_at' => null,
                'status' => AuctionStatus::ACTIVE,
            ]
        );

        AuctionBid::firstOrCreate(
            ['auction_id' => $aucWatchDemo->id, 'bidder_id' => $demoUser->id, 'bid_amount' => 650000.00],
            ['previous_highest_bid' => 600000.00, 'triggered_anti_sniping' => false, 'created_at' => $now->copy()->subMinutes(1)]
        );
        AuctionWatch::firstOrCreate(['auction_id' => $aucWatchDemo->id, 'user_id' => $demoUser->id]);
        AuctionWatch::firstOrCreate(['auction_id' => $aucWatchDemo->id, 'user_id' => $buyer2->id]);

        // 2.2. AUC-2026-0001 (id = 2): Máy Ảnh Film Cơ Olympus OM-10 (+15 minutes)
        $aucOlympus = Auction::updateOrCreate(
            ['auction_code' => 'AUC-2026-0001'],
            [
                'product_id' => $prd7->id,
                'seller_id' => $sellerB->id,
                'session_id' => $session1->id,
                'starting_price' => 800000.00,
                'min_bid_increment' => 50000.00,
                'reserve_price' => 900000.00,
                'current_highest_bid' => 950000.00,
                'leading_bidder_id' => $buyer1->id,
                'winner_id' => null,
                'bid_count' => 3,
                'watch_count' => 2,
                'auction_starts_at' => $now->copy()->subMinutes(5),
                'auction_ends_at' => (clone $now)->addMinutes(15),
                'extended_count' => 0,
                'closed_at' => null,
                'status' => AuctionStatus::ACTIVE,
            ]
        );

        AuctionBid::firstOrCreate(
            ['auction_id' => $aucOlympus->id, 'bidder_id' => $buyer2->id, 'bid_amount' => 800000.00],
            ['previous_highest_bid' => 0.00, 'triggered_anti_sniping' => false, 'created_at' => $now->copy()->subMinutes(4)]
        );
        AuctionBid::firstOrCreate(
            ['auction_id' => $aucOlympus->id, 'bidder_id' => $buyer3->id, 'bid_amount' => 850000.00],
            ['previous_highest_bid' => 800000.00, 'triggered_anti_sniping' => false, 'created_at' => $now->copy()->subMinutes(3)]
        );
        AuctionBid::firstOrCreate(
            ['auction_id' => $aucOlympus->id, 'bidder_id' => $buyer1->id, 'bid_amount' => 950000.00],
            ['previous_highest_bid' => 850000.00, 'triggered_anti_sniping' => false, 'created_at' => $now->copy()->subMinutes(1)]
        );
        AuctionWatch::firstOrCreate(['auction_id' => $aucOlympus->id, 'user_id' => $buyer1->id]);
        AuctionWatch::firstOrCreate(['auction_id' => $aucOlympus->id, 'user_id' => $buyer2->id]);

        // 2.3. AUC-2026-0003 (id = 3): Túi Da Bò Coach Vintage Dinky Crossbody (+30 minutes)
        $aucCoach = Auction::updateOrCreate(
            ['auction_code' => 'AUC-2026-0003'],
            [
                'product_id' => $prd9->id,
                'seller_id' => $sellerA->id,
                'session_id' => $session2->id,
                'starting_price' => 900000.00,
                'min_bid_increment' => 50000.00,
                'reserve_price' => 950000.00,
                'current_highest_bid' => 950000.00,
                'leading_bidder_id' => $buyer1->id,
                'winner_id' => null,
                'bid_count' => 1,
                'watch_count' => 2,
                'auction_starts_at' => $now->copy()->subMinutes(5),
                'auction_ends_at' => (clone $now)->addMinutes(30),
                'extended_count' => 0,
                'closed_at' => null,
                'status' => AuctionStatus::ACTIVE,
            ]
        );

        AuctionBid::firstOrCreate(
            ['auction_id' => $aucCoach->id, 'bidder_id' => $buyer1->id, 'bid_amount' => 950000.00],
            ['previous_highest_bid' => 900000.00, 'triggered_anti_sniping' => false, 'created_at' => $now->copy()->subMinutes(3)]
        );
        AuctionWatch::firstOrCreate(['auction_id' => $aucCoach->id, 'user_id' => $buyer1->id]);
        AuctionWatch::firstOrCreate(['auction_id' => $aucCoach->id, 'user_id' => $buyer3->id]);

        // 2.4. AUC-2026-0007 (id = 4): Áo Khoác Da Biker Vintage 80s Da Bò Nguyên Miếng Patina (+45 minutes)
        $aucBiker = Auction::updateOrCreate(
            ['auction_code' => 'AUC-2026-0007'],
            [
                'product_id' => $prd17->id,
                'seller_id' => $sellerA->id,
                'session_id' => $session2->id,
                'starting_price' => 1200000.00,
                'min_bid_increment' => 50000.00,
                'reserve_price' => 1300000.00,
                'current_highest_bid' => 1350000.00,
                'leading_bidder_id' => $buyer2->id,
                'winner_id' => null,
                'bid_count' => 2,
                'watch_count' => 3,
                'auction_starts_at' => $now->copy()->subMinutes(5),
                'auction_ends_at' => (clone $now)->addMinutes(45),
                'extended_count' => 0,
                'closed_at' => null,
                'status' => AuctionStatus::ACTIVE,
            ]
        );

        AuctionBid::firstOrCreate(
            ['auction_id' => $aucBiker->id, 'bidder_id' => $buyer3->id, 'bid_amount' => 1250000.00],
            ['previous_highest_bid' => 1200000.00, 'triggered_anti_sniping' => false, 'created_at' => $now->copy()->subMinutes(4)]
        );
        AuctionBid::firstOrCreate(
            ['auction_id' => $aucBiker->id, 'bidder_id' => $buyer2->id, 'bid_amount' => 1350000.00],
            ['previous_highest_bid' => 1250000.00, 'triggered_anti_sniping' => false, 'created_at' => $now->copy()->subMinutes(2)]
        );
        AuctionWatch::firstOrCreate(['auction_id' => $aucBiker->id, 'user_id' => $buyer2->id]);
        AuctionWatch::firstOrCreate(['auction_id' => $aucBiker->id, 'user_id' => $buyer3->id]);
        AuctionWatch::firstOrCreate(['auction_id' => $aucBiker->id, 'user_id' => $demoUser->id]);

        // 2.5. AUC-2026-0008 (id = 5): Máy Nghe Nhạc Sony Walkman Cassette WM-EX Cổ Điển 90s (+1 hour)
        $aucWalkman = Auction::updateOrCreate(
            ['auction_code' => 'AUC-2026-0008'],
            [
                'product_id' => $prd18->id,
                'seller_id' => $sellerB->id,
                'session_id' => $session2->id,
                'starting_price' => 750000.00,
                'min_bid_increment' => 50000.00,
                'reserve_price' => 800000.00,
                'current_highest_bid' => 850000.00,
                'leading_bidder_id' => $buyer3->id,
                'winner_id' => null,
                'bid_count' => 2,
                'watch_count' => 2,
                'auction_starts_at' => $now->copy()->subMinutes(5),
                'auction_ends_at' => (clone $now)->addHours(1),
                'extended_count' => 0,
                'closed_at' => null,
                'status' => AuctionStatus::ACTIVE,
            ]
        );

        AuctionBid::firstOrCreate(
            ['auction_id' => $aucWalkman->id, 'bidder_id' => $buyer1->id, 'bid_amount' => 800000.00],
            ['previous_highest_bid' => 750000.00, 'triggered_anti_sniping' => false, 'created_at' => $now->copy()->subMinutes(3)]
        );
        AuctionBid::firstOrCreate(
            ['auction_id' => $aucWalkman->id, 'bidder_id' => $buyer3->id, 'bid_amount' => 850000.00],
            ['previous_highest_bid' => 800000.00, 'triggered_anti_sniping' => false, 'created_at' => $now->copy()->subMinutes(2)]
        );
        AuctionWatch::firstOrCreate(['auction_id' => $aucWalkman->id, 'user_id' => $buyer1->id]);
        AuctionWatch::firstOrCreate(['auction_id' => $aucWalkman->id, 'user_id' => $buyer3->id]);

        // 2.6. AUC-2026-0009 (id = 6): Áo Len Cardigan Dệt Sợi Cổ Điển Họa Tiết Mùa Đông (+2 hours)
        $aucCardigan = Auction::updateOrCreate(
            ['auction_code' => 'AUC-2026-0009'],
            [
                'product_id' => $prd11->id,
                'seller_id' => $sellerC->id,
                'session_id' => $session1->id,
                'starting_price' => 450000.00,
                'min_bid_increment' => 30000.00,
                'reserve_price' => null,
                'current_highest_bid' => 510000.00,
                'leading_bidder_id' => $buyer1->id,
                'winner_id' => null,
                'bid_count' => 2,
                'watch_count' => 2,
                'auction_starts_at' => $now->copy()->subMinutes(5),
                'auction_ends_at' => (clone $now)->addHours(2),
                'extended_count' => 0,
                'closed_at' => null,
                'status' => AuctionStatus::ACTIVE,
            ]
        );

        AuctionBid::firstOrCreate(
            ['auction_id' => $aucCardigan->id, 'bidder_id' => $buyer2->id, 'bid_amount' => 480000.00],
            ['previous_highest_bid' => 450000.00, 'triggered_anti_sniping' => false, 'created_at' => $now->copy()->subMinutes(3)]
        );
        AuctionBid::firstOrCreate(
            ['auction_id' => $aucCardigan->id, 'bidder_id' => $buyer1->id, 'bid_amount' => 510000.00],
            ['previous_highest_bid' => 480000.00, 'triggered_anti_sniping' => false, 'created_at' => $now->copy()->subMinutes(1)]
        );
        AuctionWatch::firstOrCreate(['auction_id' => $aucCardigan->id, 'user_id' => $buyer1->id]);
        AuctionWatch::firstOrCreate(['auction_id' => $aucCardigan->id, 'user_id' => $buyer2->id]);

        // -------------------------------------------------------------------------
        // 3. HISTORICAL AUCTIONS (Preserved for OrdersPaymentsAndEscrowSeeder links)
        // -------------------------------------------------------------------------

        // AUC-2026-0004: COMPLETED - Won by Buyer 1 at 1,000,000đ (maps to ORD-2026-0002)
        $auc4 = Auction::updateOrCreate(
            ['auction_code' => 'AUC-2026-0004'],
            [
                'product_id' => $prd10->id,
                'seller_id' => $sellerA->id,
                'session_id' => $session3->id,
                'starting_price' => 700000.00,
                'min_bid_increment' => 50000.00,
                'reserve_price' => 850000.00,
                'current_highest_bid' => 1000000.00,
                'leading_bidder_id' => $buyer1->id,
                'winner_id' => $buyer1->id,
                'bid_count' => 3,
                'watch_count' => 2,
                'auction_starts_at' => $now->copy()->subDays(1),
                'auction_ends_at' => $now->copy()->subHours(5),
                'closed_at' => $now->copy()->subHours(5),
                'extended_count' => 0,
                'status' => AuctionStatus::COMPLETED,
            ]
        );

        AuctionBid::firstOrCreate(
            ['auction_id' => $auc4->id, 'bidder_id' => $buyer2->id, 'bid_amount' => 700000.00],
            ['previous_highest_bid' => 0.00, 'triggered_anti_sniping' => false, 'created_at' => $now->copy()->subHours(10)]
        );
        AuctionBid::firstOrCreate(
            ['auction_id' => $auc4->id, 'bidder_id' => $buyer3->id, 'bid_amount' => 850000.00],
            ['previous_highest_bid' => 700000.00, 'triggered_anti_sniping' => false, 'created_at' => $now->copy()->subHours(8)]
        );
        AuctionBid::firstOrCreate(
            ['auction_id' => $auc4->id, 'bidder_id' => $buyer1->id, 'bid_amount' => 1000000.00],
            ['previous_highest_bid' => 850000.00, 'triggered_anti_sniping' => false, 'created_at' => $now->copy()->subHours(6)]
        );

        AuctionWatch::firstOrCreate(['auction_id' => $auc4->id, 'user_id' => $buyer1->id]);
        AuctionWatch::firstOrCreate(['auction_id' => $auc4->id, 'user_id' => $buyer3->id]);

        // AUC-2026-0005: ENDED_UNSOLD - Historical unsold auction
        Auction::updateOrCreate(
            ['auction_code' => 'AUC-2026-0005'],
            [
                'product_id' => $prd11->id,
                'seller_id' => $sellerC->id,
                'session_id' => $session3->id,
                'starting_price' => 300000.00,
                'min_bid_increment' => 30000.00,
                'reserve_price' => 400000.00,
                'current_highest_bid' => 0.00,
                'leading_bidder_id' => null,
                'winner_id' => null,
                'bid_count' => 0,
                'watch_count' => 0,
                'auction_starts_at' => $now->copy()->subDays(2),
                'auction_ends_at' => $now->copy()->subDays(1),
                'closed_at' => $now->copy()->subDays(1),
                'extended_count' => 0,
                'status' => AuctionStatus::ENDED_UNSOLD,
            ]
        );

        // AUC-2026-0006: WINNER_DEFAULTED - Winner Buyer 3 defaulted (maps to ORD-2026-0008)
        $auc6 = Auction::updateOrCreate(
            ['auction_code' => 'AUC-2026-0006'],
            [
                'product_id' => $prd8->id,
                'seller_id' => $sellerB->id,
                'session_id' => $session3->id,
                'starting_price' => 400000.00,
                'min_bid_increment' => 50000.00,
                'reserve_price' => 500000.00,
                'current_highest_bid' => 500000.00,
                'leading_bidder_id' => $buyer3->id,
                'winner_id' => $buyer3->id,
                'bid_count' => 1,
                'watch_count' => 1,
                'auction_starts_at' => $now->copy()->subDays(2),
                'auction_ends_at' => $now->copy()->subHours(2),
                'closed_at' => $now->copy()->subHours(2),
                'extended_count' => 0,
                'status' => AuctionStatus::WINNER_DEFAULTED,
            ]
        );

        AuctionBid::firstOrCreate(
            ['auction_id' => $auc6->id, 'bidder_id' => $buyer3->id, 'bid_amount' => 500000.00],
            ['previous_highest_bid' => 0.00, 'triggered_anti_sniping' => false, 'created_at' => $now->copy()->subDays(1)]
        );

        AuctionWatch::firstOrCreate(['auction_id' => $auc6->id, 'user_id' => $buyer3->id]);

        // AUC-2026-0010: ACTIVE (5-MINUTE DEMO) - Owned by 23520977@gmail.com (Nguyễn Hữu Phương Nam)
        $aucDemoNam = Auction::withTrashed()->updateOrCreate(
            ['auction_code' => 'AUC-2026-0010'],
            [
                'product_id' => $prd21->id,
                'seller_id' => $demoUserNam->id,
                'session_id' => $session1->id,
                'starting_price' => 850000.00,
                'min_bid_increment' => 50000.00,
                'reserve_price' => null,
                'current_highest_bid' => 850000.00,
                'leading_bidder_id' => null,
                'winner_id' => null,
                'bid_count' => 0,
                'watch_count' => 2,
                'auction_starts_at' => $now->copy(),
                'auction_ends_at' => $now->copy()->addMinutes(5),
                'closed_at' => null,
                'extended_count' => 0,
                'status' => AuctionStatus::ACTIVE,
                'deleted_at' => null,
            ]
        );

        AuctionWatch::firstOrCreate(['auction_id' => $aucDemoNam->id, 'user_id' => $buyer1->id]);
        AuctionWatch::firstOrCreate(['auction_id' => $aucDemoNam->id, 'user_id' => $buyer2->id]);
    }
}
