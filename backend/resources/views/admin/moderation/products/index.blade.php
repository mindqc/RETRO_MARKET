@extends('layouts.admin')

@section('title', 'Chờ kiểm duyệt')
@section('header_title', 'Chờ kiểm duyệt')

@section('content')
<div class="space-y-6">
    <!-- Header Summary -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A]">Tổng quan</a>
                <span>&rsaquo;</span>
                <span class="text-[#0F172A] font-medium">Chờ kiểm duyệt</span>
            </nav>
            <h1 class="text-2xl font-bold text-[#0F172A]">Sản phẩm chờ kiểm duyệt</h1>
        </div>
        <div class="text-sm font-semibold text-rose-600 tabular-nums">
            {{ $products->total() }} bài đăng đang chờ
        </div>
    </div>

    <!-- Tab phân loại kiểm duyệt -->
    @php
        $baseTabQuery = collect($filters ?? [])->except(['tab', 'listing_type'])->filter(fn ($value) => $value !== null && $value !== '')->all();
    @endphp
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('admin.moderation.products.index', $baseTabQuery) }}"
           class="inline-flex items-center px-4 py-2 text-sm font-semibold rounded-lg border transition-colors {{ ($activeTab ?? 'all') === 'all' ? 'bg-[#148F68] border-[#148F68] text-white' : 'bg-white border-[#E2E8F0] text-[#475569] hover:bg-[#F8FAFC] hover:text-[#0F172A]' }}">
            Tất cả
        </a>
        <a href="{{ route('admin.moderation.products.index', array_merge($baseTabQuery, ['tab' => 'buy_now'])) }}"
           class="inline-flex items-center px-4 py-2 text-sm font-semibold rounded-lg border transition-colors {{ ($activeTab ?? 'all') === 'buy_now' ? 'bg-[#148F68] border-[#148F68] text-white' : 'bg-white border-[#E2E8F0] text-[#475569] hover:bg-[#F8FAFC] hover:text-[#0F172A]' }}">
            Kiểm duyệt Mua ngay ({{ $buyNowCount ?? 0 }})
        </a>
        <a href="{{ route('admin.moderation.products.index', array_merge($baseTabQuery, ['tab' => 'auction'])) }}"
           class="inline-flex items-center px-4 py-2 text-sm font-semibold rounded-lg border transition-colors {{ ($activeTab ?? 'all') === 'auction' ? 'bg-[#148F68] border-[#148F68] text-white' : 'bg-white border-[#E2E8F0] text-[#475569] hover:bg-[#F8FAFC] hover:text-[#0F172A]' }}">
            Kiểm duyệt Đấu giá ({{ $auctionCount ?? 0 }})
        </a>
    </div>

    <!-- Filter & Search Toolbar -->
    <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
        <form method="GET" action="{{ route('admin.moderation.products.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-4">
            @if (($activeTab ?? 'all') !== 'all')
                <input type="hidden" name="tab" value="{{ $activeTab }}">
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
                        {{ ($activeTab ?? 'all') !== 'all' ? 'disabled' : '' }}
                        class="w-full px-3 py-2 text-sm rounded-lg border border-[#E2E8F0] {{ ($activeTab ?? 'all') !== 'all' ? 'bg-[#F8FAFC] text-[#64748B] cursor-not-allowed' : 'bg-white text-[#0F172A]' }} focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                    <option value="">Tất cả</option>
                    <option value="FIXED_PRICE" {{ (($activeTab ?? 'all') === 'buy_now' || (($activeTab ?? 'all') === 'all' && ($filters['listing_type'] ?? '') === 'FIXED_PRICE')) ? 'selected' : '' }}>Giá cố định</option>
                    <option value="AUCTION" {{ (($activeTab ?? 'all') === 'auction' || (($activeTab ?? 'all') === 'all' && ($filters['listing_type'] ?? '') === 'AUCTION')) ? 'selected' : '' }}>Đấu giá</option>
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

    <!-- Product Queue Table -->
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
                                        @if($thumb)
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
                                    {{ $product->listing_type === 'AUCTION' ? 'Đấu giá' : 'Giá cố định' }}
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
</div>
@endsection
