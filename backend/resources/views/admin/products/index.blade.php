@extends('layouts.admin')

@section('title', 'Quản lý sản phẩm')
@section('header_title', 'Quản lý sản phẩm')

@section('content')
<div class="space-y-6">
    <!-- Tiêu đề trang -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A]">Tổng quan</a>
                <span>&rsaquo;</span>
                <span class="text-[#0F172A] font-medium">Quản lý sản phẩm</span>
            </nav>
            <h1 class="text-2xl font-bold text-[#0F172A]">Quản lý sản phẩm</h1>
        </div>
        <div class="text-sm font-semibold text-[#64748B] tabular-nums">
            Hiển thị {{ $products->total() }} sản phẩm trên ứng dụng
        </div>
    </div>

    <!-- 4 thẻ thống kê nhanh -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
            <div class="text-xs font-medium text-[#64748B]">Đang bán trên app</div>
            <div class="mt-2 text-2xl font-bold text-[#148F68] tabular-nums">
                {{ number_format($stats['selling'] ?? 0, 0, ',', '.') }}
            </div>
        </div>

        <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
            <div class="text-xs font-medium text-[#64748B]">Đang hưởng ưu đãi</div>
            <div class="mt-2 text-2xl font-bold text-orange-600 tabular-nums">
                {{ number_format($stats['discounted'] ?? 0, 0, ',', '.') }}
            </div>
        </div>

        <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
            <div class="text-xs font-medium text-[#64748B]">Đang tạm ẩn</div>
            <div class="mt-2 text-2xl font-bold text-amber-700 tabular-nums">
                {{ number_format($stats['hidden'] ?? 0, 0, ',', '.') }}
            </div>
        </div>

        <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
            <div class="text-xs font-medium text-[#64748B]">Đã bán</div>
            <div class="mt-2 text-2xl font-bold text-blue-600 tabular-nums">
                {{ number_format($stats['sold'] ?? 0, 0, ',', '.') }}
            </div>
        </div>
    </div>

    <!-- Thanh bộ lọc -->
    <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
        <form method="GET" action="{{ route('admin.products.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-4">
            <div class="lg:col-span-4">
                <label for="search" class="block text-xs font-medium text-[#64748B] mb-1">Tìm kiếm</label>
                <input type="text"
                       name="search"
                       id="search"
                       value="{{ $filters['search'] ?? '' }}"
                       placeholder="Mã sản phẩm hoặc tên sản phẩm..."
                       class="w-full px-3 py-2 text-sm rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
            </div>

            <div class="lg:col-span-4">
                <label for="seller_id" class="block text-xs font-medium text-[#64748B] mb-1">Người bán</label>
                <select name="seller_id"
                        id="seller_id"
                        class="w-full px-3 py-2 text-sm rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                    <option value="">Tất cả người bán</option>
                    @foreach ($sellers ?? [] as $seller)
                        <option value="{{ $seller->id }}" {{ (string) ($filters['seller_id'] ?? '') === (string) $seller->id ? 'selected' : '' }}>
                            {{ $seller->display_name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-4">
                <label for="category_id" class="block text-xs font-medium text-[#64748B] mb-1">Danh mục</label>
                <select name="category_id"
                        id="category_id"
                        class="w-full px-3 py-2 text-sm rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                    <option value="">Tất cả danh mục</option>
                    @foreach ($categories as $cat)
                        <option value="{{ $cat->id }}" {{ (string) ($filters['category_id'] ?? '') === (string) $cat->id ? 'selected' : '' }}>
                            {{ $cat->name }}
                        </option>
                        @foreach ($cat->children as $sub)
                            <option value="{{ $sub->id }}" {{ (string) ($filters['category_id'] ?? '') === (string) $sub->id ? 'selected' : '' }}>
                                &nbsp;&nbsp;— {{ $sub->name }}
                            </option>
                        @endforeach
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-4">
                <label for="discount" class="block text-xs font-medium text-[#64748B] mb-1">Ưu đãi</label>
                <select name="discount"
                        id="discount"
                        class="w-full px-3 py-2 text-sm rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                    <option value="all" {{ ($filters['discount'] ?? 'all') === 'all' ? 'selected' : '' }}>Tất cả</option>
                    <option value="has_discount" {{ ($filters['discount'] ?? '') === 'has_discount' ? 'selected' : '' }}>Đang giảm giá</option>
                    <option value="no_discount" {{ ($filters['discount'] ?? '') === 'no_discount' ? 'selected' : '' }}>Chưa giảm giá</option>
                </select>
            </div>

            <div class="lg:col-span-4">
                <label for="status" class="block text-xs font-medium text-[#64748B] mb-1">Trạng thái</label>
                <select name="status"
                        id="status"
                        class="w-full px-3 py-2 text-sm rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                    <option value="">Tất cả</option>
                    <option value="APPROVED" {{ in_array(strtoupper($filters['status'] ?? ''), ['APPROVED', 'ACTIVE', 'AVAILABLE'], true) ? 'selected' : '' }}>Đang bán</option>
                    <option value="HIDDEN" {{ strtoupper($filters['status'] ?? '') === 'HIDDEN' ? 'selected' : '' }}>Đang ẩn</option>
                    <option value="SOLD" {{ strtoupper($filters['status'] ?? '') === 'SOLD' ? 'selected' : '' }}>Đã bán</option>
                </select>
            </div>

            <div class="lg:col-span-4 flex items-end gap-2">
                <button type="submit" class="flex-1 py-2 px-4 bg-[#148F68] hover:bg-[#0F7655] text-white text-sm font-semibold rounded-lg transition-colors cursor-pointer">
                    Lọc
                </button>
                <a href="{{ route('admin.products.index') }}" class="py-2 px-4 border border-[#E2E8F0] bg-white hover:bg-[#F8FAFC] text-sm font-medium rounded-lg text-[#64748B] hover:text-[#0F172A] transition-colors whitespace-nowrap">
                    Đặt lại
                </a>
            </div>
        </form>
    </div>

    <!-- Bảng danh sách sản phẩm -->
    <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs text-[#64748B] font-semibold">
                        <th class="py-3.5 px-5 whitespace-nowrap">Sản phẩm</th>
                        <th class="py-3.5 px-5 whitespace-nowrap">Người bán</th>
                        <th class="py-3.5 px-5 whitespace-nowrap">Trạng thái</th>
                        <th class="py-3.5 px-5 whitespace-nowrap">Giá &amp; Ưu đãi</th>
                        <th class="py-3.5 px-5 whitespace-nowrap">Số lượng</th>
                        <th class="py-3.5 px-5 text-right whitespace-nowrap">Thao tác</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0]">
                    @forelse ($products as $product)
                        @php
                            $thumb = $product->images->first()?->image_url;
                            $statusValue = $product->status?->value ?? (string) $product->status;
                            $discountPercent = (int) ($product->discount_percent ?? 0);
                            $isFeatured = (bool) ($product->is_featured ?? false);
                            $discountedPrice = $discountPercent > 0
                                ? round(((float) $product->price) * (100 - $discountPercent) / 100)
                                : (float) $product->price;

                            [$statusLabel, $statusBadgeClass] = match ($statusValue) {
                                'APPROVED' => ['Đang bán', 'bg-emerald-50 text-[#0F7655] border-emerald-200'],
                                'HIDDEN' => ['Đang ẩn', 'bg-amber-50 text-amber-700 border-amber-200'],
                                'SOLD' => ['Đã bán', 'bg-blue-50 text-blue-700 border-blue-200'],
                                default => [$product->status?->label() ?? 'Khác', 'bg-slate-50 text-[#475569] border-[#E2E8F0]'],
                            };
                        @endphp
                        <tr class="hover:bg-[#F8FAFC] transition-colors align-middle">
                            <td class="py-4 px-5">
                                <div class="flex items-center gap-3 min-w-[240px]">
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
                                        <div class="font-mono text-xs text-[#64748B] mt-0.5 whitespace-nowrap">
                                            {{ $product->product_code }} &middot; {{ $product->category?->name ?? 'Chưa phân loại' }}
                                        </div>
                                    </div>
                                </div>
                            </td>

                            <td class="py-4 px-5 text-xs whitespace-nowrap">
                                <div class="font-medium text-[#0F172A]">{{ $product->seller?->display_name ?? 'Chưa rõ' }}</div>
                                <div class="text-[#64748B] mt-0.5">{{ $product->seller?->email }}</div>
                            </td>

                            <td class="py-4 px-5 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold border {{ $statusBadgeClass }}">
                                    {{ $statusLabel }}
                                </span>
                            </td>

                            <td class="py-4 px-5 text-xs whitespace-nowrap">
                                @if ($discountPercent > 0)
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-mono font-bold tabular-nums text-[#0F172A]">
                                            {{ number_format($discountedPrice, 0, ',', '.') }} đ
                                        </span>
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[11px] font-bold bg-orange-50 text-orange-700 border border-orange-200">
                                            -{{ $discountPercent }}%
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-2 mt-0.5">
                                        <span class="font-mono text-[11px] tabular-nums text-[#94A3B8] line-through">
                                            {{ number_format($product->price, 0, ',', '.') }} đ
                                        </span>
                                        @if ($isFeatured)
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[11px] font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                                                Nổi bật
                                            </span>
                                        @endif
                                    </div>
                                @else
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-mono font-bold tabular-nums text-[#0F172A]">
                                            {{ number_format($product->price, 0, ',', '.') }} đ
                                        </span>
                                        @if ($isFeatured)
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[11px] font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                                                Nổi bật
                                            </span>
                                        @endif
                                    </div>
                                    <div class="text-[#64748B] mt-0.5">
                                        {{ $product->listing_type === 'AUCTION' ? 'Đấu giá' : 'Mua ngay' }}
                                    </div>
                                @endif
                            </td>

                            <td class="py-4 px-5 font-mono text-xs tabular-nums text-[#0F172A] whitespace-nowrap">
                                {{ $product->available_quantity }} / {{ $product->total_quantity }}
                            </td>

                            <td class="py-4 px-5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <button type="button"
                                            class="open-promotion-modal inline-flex items-center px-3 py-1.5 rounded-lg bg-orange-50 hover:bg-orange-100 text-orange-700 border border-orange-200 text-xs font-semibold transition-colors cursor-pointer"
                                            data-action="{{ route('admin.products.promotion', $product->id) }}"
                                            data-title="{{ $product->title }}"
                                            data-discount="{{ $discountPercent }}"
                                            data-featured="{{ $isFeatured ? '1' : '0' }}">
                                        Ưu đãi
                                    </button>

                                    @if ($product->status === \App\Enums\ProductStatus::APPROVED)
                                        <form method="POST" action="{{ route('admin.products.hide', $product->id) }}" class="inline">
                                            @csrf
                                            <input type="hidden" name="reason" value="Tạm ẩn sản phẩm khỏi ứng dụng theo quyết định quản trị.">
                                            <button type="submit" class="inline-flex items-center px-3 py-1.5 rounded-lg bg-white hover:bg-amber-50 text-amber-700 border border-amber-300 text-xs font-semibold transition-colors cursor-pointer">
                                                Ẩn
                                            </button>
                                        </form>
                                    @elseif ($product->status === \App\Enums\ProductStatus::HIDDEN)
                                        <form method="POST" action="{{ route('admin.products.unhide', $product->id) }}" class="inline">
                                            @csrf
                                            <input type="hidden" name="reason" value="Mở bán lại sản phẩm trên ứng dụng.">
                                            <button type="submit" class="inline-flex items-center px-3 py-1.5 rounded-lg bg-[#148F68] hover:bg-[#0F7655] text-white text-xs font-semibold transition-colors cursor-pointer">
                                                Hiện
                                            </button>
                                        </form>
                                    @else
                                        <button type="button" disabled class="inline-flex items-center px-3 py-1.5 rounded-lg bg-[#F8FAFC] text-[#94A3B8] border border-[#E2E8F0] text-xs font-semibold cursor-not-allowed">
                                            Ẩn
                                        </button>
                                    @endif

                                    <a href="{{ route('admin.products.show', $product->id) }}"
                                       class="inline-flex items-center px-3 py-1.5 rounded-lg border border-[#E2E8F0] bg-white hover:bg-[#F8FAFC] text-[#0F172A] text-xs font-semibold transition-colors">
                                        Chi tiết
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-12 px-5 text-center text-sm text-[#64748B]">
                                Không tìm thấy sản phẩm nào phù hợp với bộ lọc.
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

<!-- Modal cập nhật ưu đãi sản phẩm -->
<div id="promotion-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/40 p-4">
    <div class="bg-white rounded-xl border border-[#E2E8F0] shadow-xl w-full max-w-md overflow-hidden">
        <div class="flex items-center justify-between px-5 py-4 border-b border-[#E2E8F0]">
            <h3 class="text-base font-bold text-[#0F172A]">Thiết lập ưu đãi sản phẩm</h3>
            <button type="button" id="close-promotion-modal" class="text-[#64748B] hover:text-[#0F172A] text-lg leading-none cursor-pointer">&times;</button>
        </div>

        <form id="promotion-modal-form" method="POST" action="" class="p-5 space-y-4">
            @csrf
            <div>
                <div class="text-xs font-medium text-[#64748B] mb-1">Sản phẩm</div>
                <div id="promotion-modal-title" class="text-sm font-semibold text-[#0F172A] line-clamp-2"></div>
            </div>

            <div>
                <label for="promotion-discount-percent" class="block text-xs font-medium text-[#0F172A] mb-1.5">Mức giảm giá</label>
                <select name="discount_percent"
                        id="promotion-discount-percent"
                        class="w-full px-3 py-2 text-sm rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                    <option value="0">0% - Không giảm giá</option>
                    <option value="5">5%</option>
                    <option value="10">10%</option>
                    <option value="15">15%</option>
                    <option value="20">20%</option>
                    <option value="30">30%</option>
                </select>
            </div>

            <label class="flex items-center gap-2.5 p-3 rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] cursor-pointer select-none">
                <input type="checkbox"
                       name="is_featured"
                       id="promotion-is-featured"
                       value="1"
                       class="h-4 w-4 rounded border-[#CBD5E1] text-[#148F68] focus:ring-[#148F68]">
                <span class="text-sm font-medium text-[#0F172A]">Ghim nổi bật trên ứng dụng</span>
            </label>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-[#E2E8F0]">
                <button type="button" id="cancel-promotion-modal" class="px-4 py-2 rounded-lg border border-[#E2E8F0] bg-white hover:bg-[#F8FAFC] text-sm font-medium text-[#475569] cursor-pointer">
                    Hủy
                </button>
                <button type="submit" class="px-4 py-2 rounded-lg bg-[#148F68] hover:bg-[#0F7655] text-white text-sm font-semibold transition-colors cursor-pointer">
                    Lưu
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    (function () {
        const modal = document.getElementById('promotion-modal');
        const form = document.getElementById('promotion-modal-form');
        const titleEl = document.getElementById('promotion-modal-title');
        const discountSelect = document.getElementById('promotion-discount-percent');
        const featuredCheckbox = document.getElementById('promotion-is-featured');
        const closeBtn = document.getElementById('close-promotion-modal');
        const cancelBtn = document.getElementById('cancel-promotion-modal');

        if (!modal || !form || !titleEl || !discountSelect || !featuredCheckbox) {
            return;
        }

        const openModal = (button) => {
            form.action = button.dataset.action || '';
            titleEl.textContent = button.dataset.title || '';

            const discountVal = String(button.dataset.discount || '0');
            const hasOption = Array.from(discountSelect.options).some((opt) => opt.value === discountVal);
            discountSelect.value = hasOption ? discountVal : '0';
            featuredCheckbox.checked = button.dataset.featured === '1';

            modal.classList.remove('hidden');
            modal.classList.add('flex');
        };

        const closeModal = () => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        };

        document.querySelectorAll('.open-promotion-modal').forEach((button) => {
            button.addEventListener('click', () => openModal(button));
        });

        closeBtn?.addEventListener('click', closeModal);
        cancelBtn?.addEventListener('click', closeModal);

        modal.addEventListener('click', (event) => {
            if (event.target === modal) {
                closeModal();
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
                closeModal();
            }
        });
    })();
</script>
@endsection
