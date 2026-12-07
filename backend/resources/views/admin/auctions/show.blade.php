@extends('layouts.admin')

@section('title', 'Chi tiết phiên đấu giá #' . $auction->auction_code)
@section('header_title', 'Chi tiết phiên đấu giá #' . $auction->auction_code)

@section('content')
@php
    use App\Support\AdminPermission;
    $user = auth('web')->user();
    $st = $auction->status instanceof \App\Enums\AuctionStatus ? $auction->status : \App\Enums\AuctionStatus::tryFrom($auction->status);
    $canCancel = AdminPermission::can($user, 'auctions.cancel') && in_array($st, [\App\Enums\AuctionStatus::SCHEDULED, \App\Enums\AuctionStatus::LIVE], true);
    $statusColor = match($st) {
        \App\Enums\AuctionStatus::LIVE => 'text-[#148F68]',
        \App\Enums\AuctionStatus::SCHEDULED => 'text-blue-600',
        \App\Enums\AuctionStatus::ENDED, \App\Enums\AuctionStatus::COMPLETED => 'text-[#0F172A]',
        \App\Enums\AuctionStatus::WINNER_DEFAULTED => 'text-amber-700',
        \App\Enums\AuctionStatus::CANCELLED => 'text-rose-600',
        default => 'text-[#64748B]',
    };
@endphp

<div class="space-y-6">
    <!-- Breadcrumb & Nav -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A]">Tổng quan</a>
                <span>&rsaquo;</span>
                <a href="{{ route('admin.auctions.index') }}" class="hover:text-[#0F172A]">Quản lý đấu giá</a>
                <span>&rsaquo;</span>
                <span class="text-[#0F172A] font-medium font-mono">#{{ $auction->auction_code }}</span>
            </nav>
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold text-[#0F172A]">Phiên đấu giá #{{ $auction->auction_code }}</h1>
                <span class="text-sm font-semibold {{ $statusColor }}">
                    &middot; {{ $st?->label() ?? $auction->status }}
                </span>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('admin.auctions.index') }}"
               class="px-3.5 py-2 text-xs font-semibold rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] hover:bg-[#F8FAFC] transition-colors">
                &larr; Quay lại danh sách
            </a>
            @if($canCancel)
                <button type="button" onclick="document.getElementById('cancel-modal').classList.remove('hidden')"
                        class="px-3.5 py-2 text-xs font-semibold rounded-lg bg-rose-600 text-white hover:bg-rose-700 transition-colors cursor-pointer">
                    Hủy phiên đấu giá
                </button>
            @endif
        </div>
    </div>

    <!-- Main Auction Detail Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Left Column -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Product Card -->
            <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] flex flex-col sm:flex-row gap-5">
                @php
                    $primaryImg = $auction->product?->primaryImage?->image_url;
                @endphp
                <div class="w-28 h-28 rounded-lg border border-[#E2E8F0] overflow-hidden bg-[#F8FAFC] shrink-0">
                    @if($primaryImg)
                        <img src="{{ $primaryImg }}" alt="{{ $auction->product->title ?? '' }}" class="w-full h-full object-cover">
                    @else
                        <div class="w-full h-full flex items-center justify-center text-[#94A3B8] text-xs">Không có ảnh</div>
                    @endif
                </div>
                <div class="flex-1 space-y-2">
                    <div class="flex items-center justify-between text-xs text-[#64748B]">
                        <span>{{ $auction->product->category->name ?? 'Chưa phân loại' }}</span>
                        <span class="font-mono">Mã SP #{{ $auction->product_id }}</span>
                    </div>
                    <h3 class="text-base font-bold text-[#0F172A]">
                        {{ $auction->product->title ?? 'Sản phẩm không xác định' }}
                    </h3>
                    <p class="text-xs text-[#64748B] line-clamp-2">
                        {{ $auction->product->description ?? 'Không có mô tả sản phẩm.' }}
                    </p>
                    <div class="pt-1 flex flex-wrap items-center gap-4 text-xs text-[#64748B]">
                        <span>Tình trạng: <strong class="text-[#0F172A]">{{ $auction->product->condition?->label() ?? $auction->product->condition ?? 'Chưa rõ' }}</strong></span>
                        <span>Người bán: <strong class="text-[#0F172A]">{{ $auction->seller->full_name ?? 'Chưa rõ' }}</strong></span>
                        <span>Phiên: <strong class="text-[#0F172A]">{{ $auction->session->title ?? 'Phiên tự do' }}</strong></span>
                    </div>
                </div>
            </div>

            <!-- Pricing Summary -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 bg-white p-5 rounded-xl border border-[#E2E8F0]">
                <div>
                    <span class="text-xs text-[#64748B]">Giá khởi điểm</span>
                    <p class="text-sm font-mono font-bold text-[#0F172A] tabular-nums mt-1">
                        {{ number_format((float) $auction->starting_price) }} đ
                    </p>
                </div>
                <div>
                    <span class="text-xs text-[#64748B]">Bước giá tối thiểu</span>
                    <p class="text-sm font-mono font-bold text-[#0F172A] tabular-nums mt-1">
                        +{{ number_format((float) $auction->min_bid_increment) }} đ
                    </p>
                </div>
                <div>
                    <span class="text-xs text-[#64748B]">Giá sàn</span>
                    <p class="text-sm font-mono font-bold text-[#0F172A] tabular-nums mt-1">
                        @if((float) $auction->reserve_price > 0)
                            {{ number_format((float) $auction->reserve_price) }} đ
                            @if((float) $auction->current_highest_bid >= (float) $auction->reserve_price)
                                <span class="text-xs text-[#148F68] block font-sans font-medium mt-0.5">Đã đạt giá sàn</span>
                            @else
                                <span class="text-xs text-rose-600 block font-sans font-medium mt-0.5">Chưa đạt giá sàn</span>
                            @endif
                        @else
                            Không đặt
                        @endif
                    </p>
                </div>
                <div>
                    <span class="text-xs text-[#64748B]">Giá cao nhất hiện tại</span>
                    <p class="text-base font-mono font-bold text-[#148F68] tabular-nums mt-1">
                        {{ (float) $auction->current_highest_bid > 0 ? number_format((float) $auction->current_highest_bid) . ' đ' : 'Chưa có' }}
                    </p>
                </div>
            </div>

            <!-- Extension & Winner Info -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-bold text-[#0F172A]">Gia hạn tự động cuối phiên</span>
                        <span class="text-xs font-semibold {{ $auction->extended_count > 0 ? 'text-amber-700' : 'text-[#64748B]' }}">
                            {{ $auction->extended_count > 0 ? 'Đã gia hạn ' . $auction->extended_count . ' lần' : 'Chưa phát sinh' }}
                        </span>
                    </div>
                    <p class="text-xs text-[#64748B] leading-relaxed">
                        Khi có lượt trả giá sát giờ kết thúc, phiên sẽ tự động cộng thêm thời gian để đảm bảo công bằng.
                    </p>
                    <div class="text-xs text-[#64748B] pt-1 space-y-1">
                        <p>Tổng thời gian gia hạn: <strong class="text-[#0F172A]">+{{ $auction->extended_count * 2 }} phút</strong></p>
                        @if($auction->last_extended_at)
                            <p>Lần gia hạn gần nhất: <span class="font-mono text-[#0F172A]">{{ $auction->last_extended_at->format('d/m/Y H:i:s') }}</span></p>
                        @endif
                    </div>
                </div>

                <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] space-y-2">
                    <span class="text-sm font-bold text-[#0F172A] block">Người thắng &amp; Thanh toán</span>
                    @if($auction->winner)
                        <div class="text-xs text-[#64748B] space-y-1.5 pt-1">
                            <p>Người thắng: <strong class="text-[#0F172A]">{{ $auction->winner->full_name }}</strong> &middot; {{ $auction->winner->email }}</p>
                            @if($auction->order)
                                <p>Đơn hàng:
                                    <a href="{{ route('admin.orders.show', $auction->order->id) }}" class="text-[#148F68] font-mono font-semibold hover:underline">
                                        #{{ $auction->order->order_code }}
                                    </a>
                                    &middot; {{ $auction->order->order_status->label() }}
                                </p>
                            @endif
                            @if($st === \App\Enums\AuctionStatus::WINNER_DEFAULTED)
                                <p class="text-rose-600 font-medium">
                                    Người thắng đã quá hạn thanh toán.
                                </p>
                            @endif
                        </div>
                    @else
                        <p class="text-xs text-[#64748B] pt-1">Chưa có người thắng phiên này.</p>
                    @endif
                </div>
            </div>

            @if($st === \App\Enums\AuctionStatus::CANCELLED)
                <div class="bg-rose-50 p-5 rounded-xl border border-rose-200 text-xs text-rose-900 space-y-1.5">
                    <div class="font-bold text-sm">Thông tin hủy phiên đấu giá</div>
                    <p>Thời điểm hủy: <span class="font-mono">{{ $auction->closed_at ? $auction->closed_at->format('d/m/Y H:i:s') : '—' }}</span></p>
                    <p>Lý do: <strong>{{ $auction->cancel_reason ?? 'Không có lý do.' }}</strong></p>
                </div>
            @endif
        </div>

        <!-- Right Column -->
        <div class="space-y-6">
            <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] space-y-4">
                <div class="border-b border-[#E2E8F0] pb-3.5 space-y-2">
                    <span class="text-xs font-semibold text-[#64748B] block">Tóm tắt phiên</span>
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-[#64748B]">Tổng lượt trả giá</span>
                        <span class="font-bold font-mono text-[#148F68] tabular-nums">{{ $auction->bid_count }}</span>
                    </div>
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-[#64748B]">Người dẫn đầu</span>
                        <span class="font-semibold text-[#0F172A]">{{ $auction->leadingBidder->full_name ?? 'Chưa có' }}</span>
                    </div>
                </div>

                <div class="space-y-2.5 text-xs">
                    <div>
                        <span class="text-[#64748B] block">Thời gian bắt đầu</span>
                        <span class="font-mono font-medium text-[#0F172A] tabular-nums">{{ $auction->auction_starts_at ? $auction->auction_starts_at->format('d/m/Y H:i:s') : '—' }}</span>
                    </div>
                    <div>
                        <span class="text-[#64748B] block">Thời gian kết thúc</span>
                        <span class="font-mono font-medium text-[#0F172A] tabular-nums">{{ $auction->auction_ends_at ? $auction->auction_ends_at->format('d/m/Y H:i:s') : '—' }}</span>
                    </div>
                    @if($auction->closed_at)
                        <div>
                            <span class="text-[#64748B] block">Thời điểm đóng phiên</span>
                            <span class="font-mono font-medium text-[#0F172A] tabular-nums">{{ $auction->closed_at->format('d/m/Y H:i:s') }}</span>
                        </div>
                    @endif
                </div>

                <div class="border-t border-[#E2E8F0] pt-3.5 text-xs space-y-1">
                    <span class="font-semibold text-[#64748B] block">Người bán</span>
                    <p class="font-bold text-sm text-[#0F172A]">{{ $auction->seller->full_name ?? 'Chưa rõ' }}</p>
                    <p class="text-[#64748B]">{{ $auction->seller->email ?? '' }}</p>
                    <p class="text-[#64748B]">SĐT: {{ $auction->seller->phone_number ?? 'Chưa cập nhật' }}</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Bid History Table -->
    <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
        <div class="px-5 py-4 border-b border-[#E2E8F0] flex items-center justify-between bg-[#F8FAFC]">
            <h3 class="text-sm font-bold text-[#0F172A]">Lịch sử trả giá</h3>
            <span class="text-xs text-[#64748B]">{{ $bids->count() }} lượt</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs font-semibold text-[#64748B]">
                        <th class="py-3.5 px-5">Mã lượt</th>
                        <th class="py-3.5 px-5">Thời gian</th>
                        <th class="py-3.5 px-5">Người trả giá</th>
                        <th class="py-3.5 px-5 text-right">Mức giá đặt</th>
                        <th class="py-3.5 px-5 text-right">Giá trước đó</th>
                        <th class="py-3.5 px-5 text-center">Gia hạn cuối giờ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0]">
                    @forelse($bids as $index => $bid)
                        <tr class="hover:bg-[#F8FAFC] transition-colors {{ $loop->first ? 'bg-emerald-50/40' : '' }}">
                            <td class="py-4 px-5 font-mono text-xs text-[#64748B]">
                                #{{ $bid->id }}
                                @if($loop->first)
                                    <span class="ml-1.5 text-xs font-sans font-semibold text-[#148F68]">&middot; Cao nhất</span>
                                @endif
                            </td>
                            <td class="py-4 px-5 font-mono text-xs text-[#0F172A] tabular-nums">
                                {{ $bid->created_at->format('d/m/Y H:i:s') }}
                            </td>
                            <td class="py-4 px-5 text-xs">
                                <span class="font-medium text-[#0F172A]">{{ $bid->bidder->full_name ?? 'Chưa rõ' }}</span>
                                <span class="text-[#64748B] block mt-0.5">{{ $bid->bidder->email ?? '' }}</span>
                            </td>
                            <td class="py-4 px-5 text-right font-mono font-bold text-[#0F172A] text-xs tabular-nums">
                                {{ number_format((float) $bid->bid_amount) }} đ
                            </td>
                            <td class="py-4 px-5 text-right font-mono text-xs text-[#64748B] tabular-nums">
                                {{ (float) $bid->previous_highest_bid > 0 ? number_format((float) $bid->previous_highest_bid) . ' đ' : 'Giá khởi điểm' }}
                            </td>
                            <td class="py-4 px-5 text-center text-xs">
                                @if($bid->triggered_anti_sniping)
                                    <span class="font-semibold text-amber-700">Có, cộng 2 phút</span>
                                @else
                                    <span class="text-[#94A3B8]">Không</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-10 text-center text-sm text-[#64748B]">
                                Phiên đấu giá này chưa có lượt trả giá nào.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Cancel Auction Modal -->
@if($canCancel)
<div id="cancel-modal" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 hidden">
    <div class="bg-white rounded-xl shadow-xl max-w-md w-full border border-[#E2E8F0] overflow-hidden">
        <form method="POST" action="{{ route('admin.auctions.cancel', $auction->id) }}">
            @csrf
            <div class="px-6 py-4 border-b border-[#E2E8F0] bg-[#F8FAFC] flex items-center justify-between">
                <h3 class="font-bold text-base text-[#0F172A]">Hủy phiên đấu giá #{{ $auction->auction_code }}</h3>
                <button type="button" onclick="document.getElementById('cancel-modal').classList.add('hidden')" class="text-[#64748B] hover:text-[#0F172A] text-xl cursor-pointer">&times;</button>
            </div>
            <div class="p-6 space-y-4 text-sm">
                <p class="text-xs text-[#64748B] leading-relaxed">
                    Thao tác này sẽ đóng phiên đấu giá hiện tại và đưa sản phẩm về trạng thái đã duyệt để người bán xử lý lại.
                </p>
                <div>
                    <label class="block text-xs font-semibold text-[#0F172A] mb-1.5">Lý do hủy phiên <span class="text-rose-600">*</span></label>
                    <textarea name="reason" rows="3" required placeholder="Nhập lý do hủy phiên đấu giá..."
                              class="w-full p-3 border border-[#E2E8F0] rounded-lg text-sm text-[#0F172A] focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500 focus:outline-hidden"></textarea>
                </div>
            </div>
            <div class="px-6 py-4 bg-[#F8FAFC] border-t border-[#E2E8F0] flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('cancel-modal').classList.add('hidden')"
                        class="px-4 py-2 text-xs font-semibold rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] hover:bg-[#F8FAFC] cursor-pointer">
                    Đóng
                </button>
                <button type="submit"
                        class="px-4 py-2 text-xs font-semibold rounded-lg bg-rose-600 text-white hover:bg-rose-700 cursor-pointer">
                    Xác nhận hủy
                </button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection
