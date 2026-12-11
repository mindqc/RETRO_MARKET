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

    <style>
        .auction-table-wrap {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
        .auction-table {
            width: 100%;
            min-width: 1035px;
            border-collapse: collapse;
        }
        .auction-table th,
        .auction-table td {
            vertical-align: middle;
        }
        .auction-col-product {
            min-width: 280px;
            max-width: 360px;
        }
        .auction-col-seller {
            min-width: 160px;
            max-width: 210px;
        }
        .auction-col-price {
            min-width: 170px;
            white-space: nowrap;
        }
        .auction-col-time {
            min-width: 165px;
            white-space: nowrap;
        }
        .auction-col-status {
            min-width: 150px;
            white-space: nowrap;
        }
        .auction-col-action {
            min-width: 110px;
            white-space: nowrap;
            text-align: right;
        }
        .auction-product-title {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            line-height: 1.35;
        }
        .auction-meta-line {
            display: flex;
            align-items: center;
            gap: 6px;
            min-width: 0;
            margin-top: 4px;
        }
        .auction-code-link {
            white-space: nowrap;
            flex-shrink: 0;
            font-weight: 700;
            color: #148F68;
        }
        .auction-session-name {
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            color: #64748B;
        }
        .auction-status-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            white-space: nowrap;
            padding: 4px 10px;
            border-radius: 9999px;
            font-size: 12px;
            font-weight: 600;
            line-height: 1.25;
            border: 1px solid transparent;
        }
        .auction-status-live {
            background-color: #ECFDF5;
            color: #047857;
            border-color: #A7F3D0;
        }
        .auction-status-scheduled {
            background-color: #EFF6FF;
            color: #1D4ED8;
            border-color: #BFDBFE;
        }
        .auction-status-won {
            background-color: #F0FDFA;
            color: #0F766E;
            border-color: #99F6E4;
        }
        .auction-status-unsold {
            background-color: #F1F5F9;
            color: #475569;
            border-color: #CBD5E1;
        }
        .auction-status-defaulted {
            background-color: #FFF7ED;
            color: #C2410C;
            border-color: #FED7AA;
        }
        .auction-status-cancelled {
            background-color: #FFF1F2;
            color: #BE123C;
            border-color: #FECDD3;
        }
    </style>

    <!-- Auctions Table -->
    <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
        <div class="auction-table-wrap">
            <table class="auction-table text-left text-sm">
                <thead>
                    <tr class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs font-semibold text-[#64748B]">
                        <th class="py-3.5 px-5 auction-col-product">Sản phẩm &amp; Mã phiên</th>
                        <th class="py-3.5 px-4 auction-col-seller">Người bán</th>
                        <th class="py-3.5 px-4 auction-col-price">Giá &amp; Tương tác</th>
                        <th class="py-3.5 px-4 auction-col-time">Thời gian</th>
                        <th class="py-3.5 px-4 text-center auction-col-status">Trạng thái</th>
                        <th class="py-3.5 px-5 auction-col-action">Thao tác</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0]">
                    @forelse($auctions as $auction)
                        @php
                            $primaryImg = $auction->product?->primaryImage?->image_url;
                            $st = $auction->status instanceof \App\Enums\AuctionStatus
                                ? $auction->status
                                : \App\Enums\AuctionStatus::tryFrom((string) $auction->status);

                            [$statusLabel, $statusPillClass] = match($st) {
                                \App\Enums\AuctionStatus::LIVE, \App\Enums\AuctionStatus::ACTIVE => ['Đang diễn ra', 'auction-status-live'],
                                \App\Enums\AuctionStatus::SCHEDULED => ['Sắp mở', 'auction-status-scheduled'],
                                \App\Enums\AuctionStatus::ENDED, \App\Enums\AuctionStatus::COMPLETED => ['Có người thắng', 'auction-status-won'],
                                \App\Enums\AuctionStatus::UNSOLD, \App\Enums\AuctionStatus::ENDED_UNSOLD => ['Không người mua', 'auction-status-unsold'],
                                \App\Enums\AuctionStatus::WINNER_DEFAULTED => ['Quá hạn TT', 'auction-status-defaulted'],
                                \App\Enums\AuctionStatus::CANCELLED => ['Đã hủy', 'auction-status-cancelled'],
                                default => [$st?->label() ?? (string) $auction->status, 'auction-status-unsold'],
                            };

                            $sellerName = $auction->seller?->display_name ?? $auction->seller?->full_name ?? 'Chưa rõ';
                            $sellerEmail = $auction->seller?->email ?? '';
                            $startsAtText = $auction->auction_starts_at
                                ? $auction->auction_starts_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i')
                                : '—';
                            $endsAtText = $auction->auction_ends_at
                                ? $auction->auction_ends_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i')
                                : '—';
                        @endphp
                        <tr class="hover:bg-[#F8FAFC] transition-colors">
                            <td class="py-4 px-5 auction-col-product">
                                <div class="flex items-start gap-3 min-w-0">
                                    <div class="w-12 h-12 rounded-lg border border-[#E2E8F0] overflow-hidden bg-[#F8FAFC] shrink-0">
                                        @if($primaryImg)
                                            <img src="{{ $primaryImg }}" alt="{{ $auction->product->title ?? '' }}" class="w-full h-full object-cover">
                                        @else
                                            <div class="w-full h-full flex items-center justify-center text-[#94A3B8] text-[10px]">Trống</div>
                                        @endif
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <p class="auction-product-title font-semibold text-xs text-[#0F172A]" title="{{ $auction->product->title ?? '' }}">
                                            {{ $auction->product->title ?? 'Sản phẩm không xác định' }}
                                        </p>
                                        <div class="auction-meta-line text-xs">
                                            <a href="{{ route('admin.auctions.show', $auction->id) }}" class="auction-code-link font-mono hover:underline">
                                                #{{ $auction->auction_code }}
                                            </a>
                                            @if($auction->session && $auction->session->title)
                                                <span class="text-[#CBD5E1] shrink-0">&bull;</span>
                                                <span class="auction-session-name" title="{{ $auction->session->title }}">
                                                    {{ $auction->session->title }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </td>

                            <td class="py-4 px-4 auction-col-seller text-xs">
                                <p class="font-medium text-[#0F172A] truncate" title="{{ $sellerName }}">
                                    {{ $sellerName }}
                                </p>
                                @if($sellerEmail)
                                    <p class="text-[#64748B] mt-0.5 truncate" title="{{ $sellerEmail }}">
                                        {{ $sellerEmail }}
                                    </p>
                                @endif
                            </td>

                            <td class="py-4 px-4 auction-col-price text-xs">
                                <div class="font-mono font-bold text-[#0F172A] tabular-nums">
                                    {{ (float) $auction->current_highest_bid > 0 ? number_format((float) $auction->current_highest_bid) . ' đ' : 'Chưa có lượt trả' }}
                                </div>
                                <div class="font-mono text-[#64748B] tabular-nums mt-0.5">
                                    KĐ: {{ number_format((float) $auction->starting_price) }} đ
                                </div>
                                <div class="text-[#64748B] tabular-nums mt-1">
                                    <span class="font-semibold text-[#148F68]">{{ (int) $auction->bid_count }} lượt trả</span>
                                    <span class="text-[#CBD5E1] mx-1">&bull;</span>
                                    <span>{{ (int) $auction->watch_count }} theo dõi</span>
                                </div>
                            </td>

                            <td class="py-4 px-4 auction-col-time text-xs text-[#64748B]">
                                <div>
                                    BĐ: <span class="font-mono text-[#0F172A] tabular-nums">{{ $startsAtText }}</span>
                                </div>
                                <div class="mt-1">
                                    KT: <span class="font-mono text-[#0F172A] tabular-nums">{{ $endsAtText }}</span>
                                </div>
                                @if($auction->extended_count > 0)
                                    <div class="text-[11px] text-amber-700 font-medium mt-1">
                                        Gia hạn {{ $auction->extended_count }} lần
                                    </div>
                                @endif
                            </td>

                            <td class="py-4 px-4 text-center auction-col-status">
                                <span class="auction-status-pill {{ $statusPillClass }}">
                                    {{ $statusLabel }}
                                </span>
                            </td>

                            <td class="py-4 px-5 auction-col-action">
                                <a href="{{ route('admin.auctions.show', $auction->id) }}"
                                   class="inline-flex items-center px-3 py-1.5 text-xs font-semibold rounded-lg bg-white text-[#0F172A] hover:bg-[#F8FAFC] border border-[#E2E8F0] hover:border-[#CBD5E1] transition-colors whitespace-nowrap">
                                    Xem chi tiết
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-10 text-center text-sm text-[#64748B]">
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
