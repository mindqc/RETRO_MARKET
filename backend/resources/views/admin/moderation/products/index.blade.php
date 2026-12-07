@extends('layouts.admin')

@section('title', 'Kiểm duyệt sản phẩm')
@section('header_title', 'Kiểm duyệt sản phẩm')

@section('content')
@php
    $currentTab = $activeTab ?? 'all';
    $isHistoryTab = $currentTab === 'history';
    $pendingTabQuery = collect($filters ?? [])
        ->except(['tab', 'listing_type', 'month', 'sale_type', 'result'])
        ->filter(fn ($value) => $value !== null && $value !== '')
        ->all();
    $historyTabQuery = collect($filters ?? [])
        ->only(['search'])
        ->filter(fn ($value) => $value !== null && $value !== '')
        ->all();
@endphp
<div class="space-y-6">
    <!-- Tiêu đề trang -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A]">Tổng quan</a>
                <span>&rsaquo;</span>
                <span class="text-[#0F172A] font-medium">Kiểm duyệt sản phẩm</span>
            </nav>
            <h1 class="text-2xl font-bold text-[#0F172A]">Kiểm duyệt sản phẩm</h1>
        </div>
        @if ($isHistoryTab)
            <div class="text-sm font-semibold text-[#148F68] tabular-nums">
                {{ $products->total() }} lượt kiểm duyệt
            </div>
        @else
            <div class="text-sm font-semibold text-rose-600 tabular-nums">
                {{ $products->total() }} bài đăng đang chờ
            </div>
        @endif
    </div>

    <!-- Tab phân loại kiểm duyệt -->
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('admin.moderation.products.index', $pendingTabQuery) }}"
           class="inline-flex items-center px-4 py-2 text-sm font-semibold rounded-lg border transition-colors {{ $currentTab === 'all' ? 'bg-[#148F68] border-[#148F68] text-white' : 'bg-white border-[#E2E8F0] text-[#475569] hover:bg-[#F8FAFC] hover:text-[#0F172A]' }}">
            Tất cả
        </a>
        <a href="{{ route('admin.moderation.products.index', array_merge($pendingTabQuery, ['tab' => 'buy_now'])) }}"
           class="inline-flex items-center px-4 py-2 text-sm font-semibold rounded-lg border transition-colors {{ $currentTab === 'buy_now' ? 'bg-[#148F68] border-[#148F68] text-white' : 'bg-white border-[#E2E8F0] text-[#475569] hover:bg-[#F8FAFC] hover:text-[#0F172A]' }}">
            Kiểm duyệt Mua ngay ({{ $buyNowCount ?? 0 }})
        </a>
        <a href="{{ route('admin.moderation.products.index', array_merge($pendingTabQuery, ['tab' => 'auction'])) }}"
           class="inline-flex items-center px-4 py-2 text-sm font-semibold rounded-lg border transition-colors {{ $currentTab === 'auction' ? 'bg-[#148F68] border-[#148F68] text-white' : 'bg-white border-[#E2E8F0] text-[#475569] hover:bg-[#F8FAFC] hover:text-[#0F172A]' }}">
            Kiểm duyệt Đấu giá ({{ $auctionCount ?? 0 }})
        </a>
        <a href="{{ route('admin.moderation.products.index', array_merge($historyTabQuery, ['tab' => 'history'])) }}"
           class="inline-flex items-center px-4 py-2 text-sm font-semibold rounded-lg border transition-colors {{ $isHistoryTab ? 'bg-[#148F68] border-[#148F68] text-white' : 'bg-white border-[#E2E8F0] text-[#475569] hover:bg-[#F8FAFC] hover:text-[#0F172A]' }}">
            Lịch sử kiểm duyệt ({{ $historyCount ?? 0 }})
        </a>
    </div>

    @if ($isHistoryTab)
        <!-- Thanh lọc lịch sử kiểm duyệt -->
        <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
            <form method="GET" action="{{ route('admin.moderation.products.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-4">
                <input type="hidden" name="tab" value="history">

                <div class="lg:col-span-2">
                    <label for="search" class="block text-xs font-medium text-[#64748B] mb-1">Tìm kiếm</label>
                    <input type="text"
                           name="search"
                           id="search"
                           value="{{ $filters['search'] ?? '' }}"
                           placeholder="Mã sản phẩm hoặc tên sản phẩm..."
                           class="w-full px-3 py-2 text-sm rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                </div>

                <div>
                    <label for="month" class="block text-xs font-medium text-[#64748B] mb-1">Tháng</label>
                    <input type="month"
                           name="month"
                           id="month"
                           value="{{ $filters['month'] ?? '' }}"
                           class="w-full px-3 py-2 text-sm rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                </div>

                <div>
                    <label for="sale_type" class="block text-xs font-medium text-[#64748B] mb-1">Loại hình</label>
                    <select name="sale_type"
                            id="sale_type"
                            class="w-full px-3 py-2 text-sm rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                        <option value="">Tất cả</option>
                        <option value="buy_now" {{ in_array($filters['sale_type'] ?? '', ['buy_now', 'FIXED_PRICE'], true) ? 'selected' : '' }}>Mua ngay</option>
                        <option value="auction" {{ in_array($filters['sale_type'] ?? '', ['auction', 'AUCTION'], true) ? 'selected' : '' }}>Đấu giá</option>
                    </select>
                </div>

                <div>
                    <label for="result" class="block text-xs font-medium text-[#64748B] mb-1">Kết quả</label>
                    <select name="result"
                            id="result"
                            class="w-full px-3 py-2 text-sm rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                        <option value="">Tất cả</option>
                        <option value="APPROVED" {{ strtoupper($filters['result'] ?? '') === 'APPROVED' ? 'selected' : '' }}>Đã duyệt</option>
                        <option value="REJECTED" {{ strtoupper($filters['result'] ?? '') === 'REJECTED' ? 'selected' : '' }}>Từ chối</option>
                    </select>
                </div>

                <div class="flex items-end gap-2">
                    <button type="submit" class="flex-1 py-2 px-4 bg-[#148F68] hover:bg-[#0F7655] text-white text-sm font-semibold rounded-lg transition-colors cursor-pointer">
                        Lọc
                    </button>
                    <a href="{{ route('admin.moderation.products.index', ['tab' => 'history']) }}" class="py-2 px-3 border border-[#E2E8F0] bg-white hover:bg-[#F8FAFC] text-sm font-medium rounded-lg text-[#64748B] hover:text-[#0F172A] transition-colors">
                        Đặt lại
                    </a>
                </div>
            </form>
        </div>

        <!-- Bảng lịch sử kiểm duyệt -->
        <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs text-[#64748B] font-semibold">
                            <th class="py-3.5 px-5 whitespace-nowrap">Ngày giờ duyệt</th>
                            <th class="py-3.5 px-5">Sản phẩm</th>
                            <th class="py-3.5 px-5 whitespace-nowrap">Loại hình</th>
                            <th class="py-3.5 px-5 whitespace-nowrap">Kết quả</th>
                            <th class="py-3.5 px-5 whitespace-nowrap">Người duyệt</th>
                            <th class="py-3.5 px-5">Ghi chú / Lý do</th>
                            <th class="py-3.5 px-5 text-right whitespace-nowrap">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E2E8F0]">
                        @forelse ($products as $product)
                            @php
                                $thumb = $product->images->first()?->image_url;
                                $isRejected = ($product->moderation_result ?? null) === 'REJECTED'
                                    || ($product->status?->value ?? $product->status) === 'REJECTED';
                            @endphp
                            <tr class="hover:bg-[#F8FAFC] transition-colors align-middle">
                                <td class="py-4 px-5 text-[#475569] font-mono text-xs tabular-nums whitespace-nowrap">
                                    {{ $product->moderated_at?->format('d/m/Y H:i') ?? '—' }}
                                </td>
                                <td class="py-4 px-5">
                                    <div class="flex items-center gap-3 min-w-[220px]">
                                        <div class="w-12 h-12 rounded-lg overflow-hidden border border-[#E2E8F0] shrink-0 bg-[#F8FAFC] flex items-center justify-center">
                                            @if ($thumb)
                                                <img src="{{ $thumb }}" alt="{{ $product->title }}" class="w-full h-full object-cover">
                                            @else
                                                <span class="text-[10px] text-[#94A3B8]">Trống</span>
                                            @endif
                                        </div>
                                        <div class="min-w-0">
                                            <div class="font-semibold text-xs text-[#0F172A] line-clamp-1">
                                                {{ $product->title }}
                                            </div>
                                            <div class="font-mono text-xs text-[#64748B] mt-0.5">
                                                {{ $product->product_code }}
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-4 px-5 text-xs font-medium text-[#0F172A] whitespace-nowrap">
                                    {{ $product->listing_type === 'AUCTION' ? 'Đấu giá' : 'Mua ngay' }}
                                </td>
                                <td class="py-4 px-5 whitespace-nowrap">
                                    @if ($isRejected)
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-rose-50 text-rose-700 border border-rose-200">
                                            Từ chối
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-[#0F7655] border border-emerald-200">
                                            Đã duyệt
                                        </span>
                                    @endif
                                </td>
                                <td class="py-4 px-5 text-xs font-medium text-[#0F172A] whitespace-nowrap">
                                    {{ $product->moderator_name ?? 'Hệ thống' }}
                                </td>
                                <td class="py-4 px-5 text-xs text-[#475569] max-w-xs">
                                    <div class="line-clamp-2" title="{{ $product->moderation_note ?? '' }}">
                                        {{ $product->moderation_note ?: 'Không có ghi chú' }}
                                    </div>
                                </td>
                                <td class="py-4 px-5 text-right whitespace-nowrap">
                                    <a href="{{ route('admin.moderation.products.show', $product->id) }}"
                                       class="inline-flex items-center px-3.5 py-1.5 rounded-lg border border-[#E2E8F0] bg-white hover:bg-[#F8FAFC] text-[#0F172A] text-xs font-semibold transition-colors">
                                        Xem chi tiết
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-12 px-5 text-center text-sm text-[#64748B]">
                                    Chưa có lịch sử kiểm duyệt nào phù hợp.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($products->hasPages())
                <div class="p-4 border-t border-[#E2E8F0] bg-white">
                    {{ $products->links() }}
                </div>
            @endif
        </div>
    @else
        <!-- Thanh lọc danh sách chờ duyệt -->
        <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
            <form method="GET" action="{{ route('admin.moderation.products.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-4">
                @if ($currentTab !== 'all')
                    <input type="hidden" name="tab" value="{{ $currentTab }}">
                @endif
                <div class="lg:col-span-2">
                    <label for="search" class="block text-xs font-medium text-[#64748B] mb-1">Tìm kiếm</label>
                    <input type="text"
                           name="search"
                           id="search"
                           value="{{ $filters['search'] ?? '' }}"
                           placeholder="Mã sản phẩm hoặc tên sản phẩm..."
                           class="w-full px-3 py-2 text-sm rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                </div>

                <div>
                    <label for="listing_type" class="block text-xs font-medium text-[#64748B] mb-1">Hình thức bán</label>
                    <select name="listing_type"
                            id="listing_type"
                            {{ $currentTab !== 'all' ? 'disabled' : '' }}
                            class="w-full px-3 py-2 text-sm rounded-lg border border-[#E2E8F0] {{ $currentTab !== 'all' ? 'bg-[#F8FAFC] text-[#64748B] cursor-not-allowed' : 'bg-white text-[#0F172A]' }} focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                        <option value="">Tất cả</option>
                        <option value="FIXED_PRICE" {{ ($currentTab === 'buy_now' || ($currentTab === 'all' && ($filters['listing_type'] ?? '') === 'FIXED_PRICE')) ? 'selected' : '' }}>Mua ngay</option>
                        <option value="AUCTION" {{ ($currentTab === 'auction' || ($currentTab === 'all' && ($filters['listing_type'] ?? '') === 'AUCTION')) ? 'selected' : '' }}>Đấu giá</option>
                    </select>
                </div>

                <div>
                    <label for="condition" class="block text-xs font-medium text-[#64748B] mb-1">Độ mới</label>
                    <select name="condition" id="condition" class="w-full px-3 py-2 text-sm rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                        <option value="">Tất cả</option>
                        @foreach ($conditions as $cond)
                            <option value="{{ $cond->value }}" {{ ($filters['condition'] ?? '') === $cond->value ? 'selected' : '' }}>
                                {{ $cond->label() }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="category_id" class="block text-xs font-medium text-[#64748B] mb-1">Danh mục</label>
                    <select name="category_id" id="category_id" class="w-full px-3 py-2 text-sm rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                        <option value="">Tất cả</option>
                        @foreach ($categories as $cat)
                            <option value="{{ $cat->id }}" {{ ($filters['category_id'] ?? '') == $cat->id ? 'selected' : '' }}>
                                {{ $cat->name }}
                            </option>
                            @foreach ($cat->children as $sub)
                                <option value="{{ $sub->id }}" {{ ($filters['category_id'] ?? '') == $sub->id ? 'selected' : '' }}>
                                    &nbsp;&nbsp;— {{ $sub->name }}
                                </option>
                            @endforeach
                        @endforeach
                    </select>
                </div>

                <div class="flex items-end gap-2">
                    <button type="submit" class="flex-1 py-2 px-4 bg-[#148F68] hover:bg-[#0F7655] text-white text-sm font-semibold rounded-lg transition-colors cursor-pointer">
                        Lọc
                    </button>
                    <a href="{{ route('admin.moderation.products.index') }}" class="py-2 px-3 border border-[#E2E8F0] bg-white hover:bg-[#F8FAFC] text-sm font-medium rounded-lg text-[#64748B] hover:text-[#0F172A] transition-colors">
                        Đặt lại
                    </a>
                </div>
            </form>
        </div>

        <!-- Bảng sản phẩm chờ kiểm duyệt -->
        <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs text-[#64748B] font-semibold">
                            <th class="py-3.5 px-5">Sản phẩm</th>
                            <th class="py-3.5 px-5">Người bán</th>
                            <th class="py-3.5 px-5">Danh mục &amp; Thương hiệu</th>
                            <th class="py-3.5 px-5">Tình trạng</th>
                            <th class="py-3.5 px-5">Hình thức &amp; Giá</th>
                            <th class="py-3.5 px-5">Thời gian gửi</th>
                            <th class="py-3.5 px-5 text-right">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E2E8F0]">
                        @forelse ($products as $product)
                            @php
                                $thumb = $product->images->first()?->image_url;
                            @endphp
                            <tr class="hover:bg-[#F8FAFC] transition-colors">
                                <td class="py-4 px-5">
                                    <div class="flex items-center gap-3">
                                        <div class="w-12 h-12 rounded-lg overflow-hidden border border-[#E2E8F0] shrink-0 bg-[#F8FAFC] flex items-center justify-center">
                                            @if ($thumb)
                                                <img src="{{ $thumb }}" alt="{{ $product->title }}" class="w-full h-full object-cover">
                                            @else
                                                <span class="text-[10px] text-[#94A3B8]">Trống</span>
                                            @endif
                                        </div>
                                        <div class="min-w-0">
                                            <div class="font-semibold text-xs text-[#0F172A] line-clamp-1">
                                                {{ $product->title }}
                                            </div>
                                            <div class="font-mono text-xs text-[#64748B] mt-0.5">
                                                {{ $product->product_code }}
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-4 px-5 text-xs">
                                    <div class="font-medium text-[#0F172A]">{{ $product->seller?->display_name ?? 'Chưa rõ' }}</div>
                                    <div class="text-[#64748B] mt-0.5">{{ $product->seller?->email }}</div>
                                </td>
                                <td class="py-4 px-5 text-xs">
                                    <div class="font-medium text-[#0F172A]">{{ $product->category?->name ?? 'Chưa phân loại' }}</div>
                                    <div class="text-[#64748B] mt-0.5">{{ $product->brand?->name ?? 'Không thương hiệu' }}</div>
                                </td>
                                <td class="py-4 px-5 text-xs">
                                    <div class="font-medium text-[#0F172A]">
                                        {{ $product->condition?->label() ?? 'Không rõ' }}
                                    </div>
                                    @if ($product->defect_info)
                                        <div class="text-xs text-amber-700 mt-0.5 line-clamp-1" title="{{ $product->defect_info }}">
                                            Lỗi: {{ $product->defect_info }}
                                        </div>
                                    @endif
                                </td>
                                <td class="py-4 px-5 text-xs whitespace-nowrap">
                                    <div class="font-mono font-bold tabular-nums text-[#0F172A]">
                                        {{ number_format($product->price, 0, ',', '.') }} đ
                                    </div>
                                    <div class="text-[#64748B] mt-0.5">
                                        {{ $product->listing_type === 'AUCTION' ? 'Đấu giá' : 'Mua ngay' }}
                                    </div>
                                </td>
                                <td class="py-4 px-5 text-[#64748B] font-mono text-xs tabular-nums whitespace-nowrap">
                                    {{ $product->created_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}
                                </td>
                                <td class="py-4 px-5 text-right whitespace-nowrap">
                                    <a href="{{ route('admin.moderation.products.show', $product->id) }}"
                                       class="inline-flex items-center px-3.5 py-1.5 rounded-lg bg-[#148F68] hover:bg-[#0F7655] text-white text-xs font-semibold transition-colors">
                                        Kiểm duyệt
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-12 px-5 text-center text-sm text-[#64748B]">
                                    Hiện không có sản phẩm nào đang chờ kiểm duyệt.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($products->hasPages())
                <div class="p-4 border-t border-[#E2E8F0] bg-white">
                    {{ $products->links() }}
                </div>
            @endif
        </div>
    @endif
</div>
@endsection
