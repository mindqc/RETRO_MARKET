<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AuctionStatus;
use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\Auction;
use App\Models\Product;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class BannerController extends Controller
{
    /**
     * Return curated promotional and editorial banners for the Home screen (GET /api/v1/banners).
     */
    public function index(): JsonResponse
    {
        $retroLabId = User::where('email', 'retrolab.sg@izithrift.local')->value('id');
        $nhaGauId = User::where('email', 'gau.vintage@izithrift.local')->value('id');

        $featuredAuctionId = Auction::whereIn('status', [AuctionStatus::LIVE->value, 'ACTIVE'])
            ->orderBy('auction_ends_at', 'asc')
            ->value('id')
            ?? Auction::latest('id')->value('id')
            ?? 1;

        $featuredProductId = Product::where('product_code', 'PRD-2026-0001')
            ->where('status', ProductStatus::APPROVED)
            ->value('id')
            ?? Product::where('status', ProductStatus::APPROVED)
                ->where('listing_type', 'FIXED_PRICE')
                ->latest('id')
                ->value('id')
            ?? 1;

        $banners = [
            [
                'id' => 1,
                'badge_text' => 'BỘ SƯU TẬP MÙA ĐÔNG',
                'title' => 'Bộ Sưu Tập Mùa Đông izithrift — Ấm Áp Chất Vintage',
                'cta_text' => 'Khám phá ngay',
                'image_url' => 'https://images.unsplash.com/photo-1544441893-675973e31985?w=900',
                'background_color' => '#294638',
                'target_type' => 'campaign',
                'target_id' => 1,
            ],
            [
                'id' => 2,
                'badge_text' => 'HÀNG MỚI TỪ SHOP',
                'title' => 'Sài Gòn Retro Lab — Máy Ảnh Film & Đồng Hồ 90s Mới Về',
                'cta_text' => 'Ghé thăm shop',
                'image_url' => 'https://images.unsplash.com/photo-1512436991641-6745cdb1723f?w=900',
                'background_color' => '#302D2A',
                'target_type' => 'shop',
                'target_id' => (int) ($retroLabId ?? 1),
            ],
            [
                'id' => 3,
                'badge_text' => 'ƯU ĐÃI GIẢM 15%',
                'title' => 'Tiệm Đồ Si Nhà Gấu — Áo Khoác Dạ & Đồ Len Tuyển Chọn',
                'cta_text' => 'Xem cửa hàng',
                'image_url' => 'https://images.unsplash.com/photo-1523381210434-271e8be1f52b?w=900',
                'background_color' => '#873A43',
                'target_type' => 'shop',
                'target_id' => (int) ($nhaGauId ?? 1),
            ],
            [
                'id' => 4,
                'badge_text' => 'ĐẤU GIÁ CUỐI TUẦN',
                'title' => 'Sự Kiện Săn Đấu Giá Cuối Tuần — Sở Hữu Món Đồ Độc Bản',
                'cta_text' => 'Vào phòng đấu giá',
                'image_url' => 'https://images.unsplash.com/photo-1544816155-12df9643f363?w=900',
                'background_color' => '#84664C',
                'target_type' => 'auction',
                'target_id' => (int) $featuredAuctionId,
            ],
            [
                'id' => 5,
                'badge_text' => 'TUYỂN CHỌN ĐỘC BẢN',
                'title' => 'Áo Măng Tô Dạ Tweed Burberrys Archive Thập Niên 90s',
                'cta_text' => 'Xem sản phẩm',
                'image_url' => 'https://images.unsplash.com/photo-1544441893-675973e31985?w=900',
                'background_color' => '#5C4033',
                'target_type' => 'product',
                'target_id' => (int) $featuredProductId,
            ],
        ];

        return ApiResponse::success(
            $banners,
            'Lấy danh sách banner trang chủ thành công.'
        );
    }
}
