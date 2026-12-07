@extends('layouts.admin')

@section('title', 'Quản lý đấu giá')
@section('header_title', 'Quản lý đấu giá')

@section('content')
<div class="space-y-6">
    <!-- Breadcrumb & Header -->
    <div>
        <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
            <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A]">Tổng quan</a>
            <span>&rsaquo;</span>
            <span class="text-[#0F172A] font-medium">Quản lý đấu giá</span>
        </nav>
        <h1 class="text-2xl font-bold text-[#0F172A]">Quản lý đấu giá</h1>
    </div>

    <!-- Metrics Cards -->
    <div class="grid grid-cols-2 md:grid-cols-6 gap-4">
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Tổng số phiên</span>
            <p class="text-2xl font-bold tabular-nums text-[#0F172A] mt-1.5">{{ number_format($stats['total']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Đang diễn ra</span>
            <p class="text-2xl font-bold tabular-nums text-[#148F68] mt-1.5">{{ number_format($stats['live']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Sắp mở</span>
            <p class="text-2xl font-bold tabular-nums text-blue-600 mt-1.5">{{ number_format($stats['scheduled']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Đã hoàn tất</span>
            <p class="text-2xl font-bold tabular-nums text-[#0F172A] mt-1.5">{{ number_format($stats['completed']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Quá hạn thanh toán</span>
            <p class="text-2xl font-bold tabular-nums text-amber-600 mt-1.5">{{ number_format($stats['defaulted']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Đã hủy</span>
            <p class="text-2xl font-bold tabular-nums text-rose-600 mt-1.5">{{ number_format($stats['cancelled']) }}</p>
        </div>
    </div>

    <!-- Filter & Search Toolbar -->
    <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] space-y-4">
        <div class="flex flex-wrap gap-2 border-b border-[#E2E8F0] pb-3.5">
            <a href="{{ route('admin.auctions.index', ['tab' => 'all']) }}"
               class="px-3.5 py-2 text-xs font-semibold rounded-lg transition-colors {{ $tab === 'all' ? 'bg-[#148F68] text-white' : 'bg-[#F8FAFC] text-[#64748B] hover:text-[#0F172A] border border-[#E2E8F0]' }}">
                Tất cả phiên
            </a>
            <a href="{{ route('admin.auctions.index', ['tab' => 'live']) }}"
               class="px-3.5 py-2 text-xs font-semibold rounded-lg transition-colors {{ $tab === 'live' ? 'bg-[#148F68] text-white' : 'bg-[#F8FAFC] text-[#64748B] hover:text-[#0F172A] border border-[#E2E8F0]' }}">
                Đang mở &amp; Sắp mở
            </a>
            <a href="{{ route('admin.auctions.index', ['tab' => 'history']) }}"
               class="px-3.5 py-2 text-xs font-semibold rounded-lg transition-colors {{ $tab === 'history' ? 'bg-[#148F68] text-white' : 'bg-[#F8FAFC] text-[#64748B] hover:text-[#0F172A] border border-[#E2E8F0]' }}">
                Lịch sử đã đóng
            </a>
            <a href="{{ route('admin.auctions.index', ['tab' => 'defaulted']) }}"
               class="px-3.5 py-2 text-xs font-semibold rounded-lg transition-colors {{ $tab === 'defaulted' ? 'bg-[#148F68] text-white' : 'bg-[#F8FAFC] text-[#64748B] hover:text-[#0F172A] border border-[#E2E8F0]' }}">
                Người thắng bỏ cọc
            </a>
        </div>

        <form method="GET" action="{{ route('admin.auctions.index') }}" class="flex flex-col md:flex-row gap-3">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="flex-1 relative">
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Tìm theo mã phiên, tên sản phẩm, tên người bán..."
                       class="w-full pl-9 pr-3 py-2.5 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                <svg class="w-4 h-4 absolute left-3 top-3 text-[#64748B]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
            </div>
            <div class="flex items-center gap-2">
                <select name="status" class="py-2.5 px-3 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                    <option value="">Tất cả trạng thái</option>
                    @foreach(\App\Enums\AuctionStatus::cases() as $st)
                        <option value="{{ $st->value }}" {{ request('status') === $st->value ? 'selected' : '' }}>
                            {{ $st->label() }}
                        </option>
                    @endforeach
                </select>
                <button type="submit" class="px-4 py-2.5 text-sm font-semibold bg-[#148F68] text-white rounded-lg hover:bg-[#0F7655] transition-colors cursor-pointer">
                    Lọc
                </button>
                @if(request()->hasAny(['search', 'status']))
                    <a href="{{ route('admin.auctions.index', ['tab' => $tab]) }}" class="px-3.5 py-2.5 text-sm font-medium border border-[#E2E8F0] rounded-lg text-[#64748B] hover:bg-[#F8FAFC] hover:text-[#0F172A]">
                        Xóa lọc
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Auctions Table -->
    <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs font-semibold text-[#64748B]">
                        <th class="py-3.5 px-5">Mã phiên</th>
                        <th class="py-3.5 px-5">Sản phẩm</th>
                        <th class="py-3.5 px-5">Người bán</th>
                        <th class="py-3.5 px-5 text-right">Khởi điểm / Cao nhất</th>
                        <th class="py-3.5 px-5 text-center">Lượt trả giá</th>
                        <th class="py-3.5 px-5">Thời gian</th>
                        <th class="py-3.5 px-5 text-center">Trạng thái</th>
                        <th class="py-3.5 px-5 text-right">Thao tác</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0]">
                    @forelse($auctions as $auction)
                        @php
                            $primaryImg = $auction->product?->primaryImage?->image_url;
                            $st = $auction->status instanceof \App\Enums\AuctionStatus ? $auction->status : \App\Enums\AuctionStatus::tryFrom($auction->status);
                            $statusColor = match($st) {
                                \App\Enums\AuctionStatus::LIVE => 'text-[#148F68]',
                                \App\Enums\AuctionStatus::SCHEDULED => 'text-blue-600',
                                \App\Enums\AuctionStatus::ENDED, \App\Enums\AuctionStatus::COMPLETED => 'text-[#0F172A]',
                                \App\Enums\AuctionStatus::WINNER_DEFAULTED => 'text-amber-700',
                                \App\Enums\AuctionStatus::CANCELLED => 'text-rose-600',
                                default => 'text-[#64748B]',
                            };
                        @endphp
                        <tr class="hover:bg-[#F8FAFC] transition-colors">
                            <td class="py-4 px-5 font-mono text-xs font-semibold text-[#0F172A]">
                                <a href="{{ route('admin.auctions.show', $auction->id) }}" class="text-[#148F68] hover:underline">
                                    #{{ $auction->auction_code }}
                                </a>
                                @if($auction->session)
                                    <div class="text-xs font-sans text-[#64748B] font-normal mt-0.5">
                                        {{ $auction->session->title }}
                                    </div>
                                @endif
                            </td>

                            <td class="py-4 px-5">
                                <div class="flex items-center gap-3">
                                    <div class="w-11 h-11 rounded-lg border border-[#E2E8F0] overflow-hidden bg-[#F8FAFC] shrink-0">
                                        @if($primaryImg)
                                            <img src="{{ $primaryImg }}" alt="{{ $auction->product->title ?? '' }}" class="w-full h-full object-cover">
                                        @else
                                            <div class="w-full h-full flex items-center justify-center text-[#94A3B8] text-[10px]">Trống</div>
                                        @endif
                                    </div>
                                    <div class="min-w-0">
                                        <p class="font-medium text-xs text-[#0F172A] truncate max-w-[200px]" title="{{ $auction->product->title ?? '' }}">
                                            {{ $auction->product->title ?? 'Sản phẩm không xác định' }}
                                        </p>
                                        <p class="text-xs text-[#64748B] font-mono mt-0.5">
                                            {{ $auction->product->product_code ?? '—' }}
                                        </p>
                                    </div>
                                </div>
                            </td>

                            <td class="py-4 px-5 text-xs">
                                <p class="font-medium text-[#0F172A]">{{ $auction->seller->full_name ?? 'Chưa rõ' }}</p>
                                <p class="text-[#64748B] mt-0.5">{{ $auction->seller->email ?? '' }}</p>
                            </td>

                            <td class="py-4 px-5 text-right whitespace-nowrap">
                                <div class="font-mono text-[#64748B] text-xs tabular-nums">
                                    KĐ: {{ number_format((float) $auction->starting_price) }} đ
                                </div>
                                <div class="font-mono font-bold text-[#0F172A] text-xs tabular-nums mt-0.5">
                                    {{ (float) $auction->current_highest_bid > 0 ? number_format((float) $auction->current_highest_bid) . ' đ' : 'Chưa có lượt' }}
                                </div>
                                @if((float) $auction->reserve_price > 0)
                                    <div class="text-xs text-[#64748B] font-mono tabular-nums">
                                        Giá sàn: {{ number_format((float) $auction->reserve_price) }} đ
                                    </div>
                                @endif
                            </td>

                            <td class="py-4 px-5 text-center text-xs">
                                <span class="font-semibold text-[#148F68] tabular-nums">{{ $auction->bid_count }} lượt</span>
                                <div class="text-[#64748B] mt-0.5 tabular-nums">
                                    {{ $auction->watch_count }} theo dõi
                                </div>
                            </td>

                            <td class="py-4 px-5 text-xs text-[#64748B] whitespace-nowrap">
                                <div>Bắt đầu: <span class="font-mono text-[#0F172A] tabular-nums">{{ $auction->auction_starts_at ? $auction->auction_starts_at->format('d/m/Y H:i') : '—' }}</span></div>
                                <div class="mt-0.5">Kết thúc: <span class="font-mono text-[#0F172A] tabular-nums">{{ $auction->auction_ends_at ? $auction->auction_ends_at->format('d/m/Y H:i') : '—' }}</span></div>
                                @if($auction->extended_count > 0)
                                    <div class="text-xs text-amber-700 font-medium mt-0.5">
                                        Đã gia hạn {{ $auction->extended_count }} lần
                                    </div>
                                @endif
                            </td>

                            <td class="py-4 px-5 text-center text-xs font-semibold {{ $statusColor }}">
                                {{ $st?->label() ?? $auction->status }}
                            </td>

                            <td class="py-4 px-5 text-right whitespace-nowrap">
                                <a href="{{ route('admin.auctions.show', $auction->id) }}"
                                   class="inline-flex items-center px-3 py-1.5 text-xs font-semibold rounded-lg bg-white text-[#0F172A] hover:bg-[#F8FAFC] border border-[#E2E8F0] hover:border-[#CBD5E1] transition-colors">
                                    Xem chi tiết
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-10 text-center text-sm text-[#64748B]">
                                Không tìm thấy phiên đấu giá nào phù hợp.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($auctions->hasPages())
            <div class="p-4 border-t border-[#E2E8F0] bg-white">
                {{ $auctions->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
