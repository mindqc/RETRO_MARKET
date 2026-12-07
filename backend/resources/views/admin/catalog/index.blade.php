@extends('layouts.admin')

@section('title', 'Danh mục & Thương hiệu')
@section('header_title', 'Danh mục & Thương hiệu')

@section('content')
<div class="space-y-6" x-data="{ activeTab: 'categories', showCatModal: false, showBrandModal: false, editCat: null, editBrand: null }">
    <!-- Header Summary & Tab Switcher -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A]">Tổng quan</a>
                <span>&rsaquo;</span>
                <span class="text-[#0F172A] font-medium">Danh mục &amp; Thương hiệu</span>
            </nav>
            <h1 class="text-2xl font-bold text-[#0F172A]">Danh mục &amp; Thương hiệu</h1>
        </div>

        <div class="flex items-center gap-1 bg-white p-1 rounded-xl border border-[#E2E8F0]">
            <button type="button"
                    @click="activeTab = 'categories'"
                    :class="activeTab === 'categories' ? 'bg-[#148F68] text-white font-semibold' : 'text-[#64748B] hover:text-[#0F172A]'"
                    class="px-4 py-2 rounded-lg text-xs transition-colors cursor-pointer">
                Danh mục &middot; {{ $categories->count() }}
            </button>
            <button type="button"
                    @click="activeTab = 'brands'"
                    :class="activeTab === 'brands' ? 'bg-[#148F68] text-white font-semibold' : 'text-[#64748B] hover:text-[#0F172A]'"
                    class="px-4 py-2 rounded-lg text-xs transition-colors cursor-pointer">
                Thương hiệu &middot; {{ $brands->count() }}
            </button>
        </div>
    </div>

    <!-- TAB 1: CATEGORIES -->
    <div x-show="activeTab === 'categories'" class="space-y-5">
        <div class="flex items-center justify-between">
            <h4 class="text-base font-bold text-[#0F172A]">Danh sách danh mục</h4>
            @if (auth('web')->user()?->isAdmin())
                <button type="button"
                        @click="editCat = null; showCatModal = true"
                        class="inline-flex items-center px-4 py-2 rounded-lg bg-[#148F68] hover:bg-[#0F7655] text-white text-xs font-semibold transition-colors cursor-pointer">
                    <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                    </svg>
                    Thêm danh mục
                </button>
            @endif
        </div>

        <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
            <div class="divide-y divide-[#E2E8F0]">
                @forelse ($categories as $cat)
                    <div class="p-5 hover:bg-[#F8FAFC] transition-colors">
                        <div class="flex items-center justify-between gap-4">
                            <div class="flex items-center gap-3.5">
                                <span class="w-9 h-9 rounded-lg bg-[#F8FAFC] text-[#64748B] flex items-center justify-center font-semibold text-xs font-mono border border-[#E2E8F0]">
                                    #{{ $cat->id }}
                                </span>
                                <div>
                                    <div class="font-bold text-sm text-[#0F172A] flex items-center gap-2">
                                        <span>{{ $cat->name }}</span>
                                        <span class="font-mono text-xs text-[#64748B] font-normal">/{{ $cat->slug }}</span>
                                        @if (!$cat->is_active)
                                            <span class="text-xs text-[#64748B] font-medium">&middot; Đang ẩn</span>
                                        @endif
                                    </div>
                                    <div class="text-xs text-[#64748B] mt-0.5">
                                        {{ $cat->products_count }} sản phẩm &middot; Thứ tự: {{ $cat->sort_order }}
                                    </div>
                                </div>
                            </div>

                            @if (auth('web')->user()?->isAdmin())
                                <div class="flex items-center gap-2">
                                    <form method="POST" action="{{ route('admin.catalog.categories.toggle', $cat->id) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-[#E2E8F0] bg-white text-[#0F172A] hover:bg-[#F8FAFC] cursor-pointer">
                                            {{ $cat->is_active ? 'Ẩn' : 'Hiện' }}
                                        </button>
                                    </form>

                                    <form method="POST" action="{{ route('admin.catalog.categories.destroy', $cat->id) }}" class="inline" onsubmit="return confirm('Bạn có chắc chắn muốn xóa danh mục này?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-rose-200 bg-white text-rose-600 hover:bg-rose-50 cursor-pointer">
                                            Xóa
                                        </button>
                                    </form>
                                </div>
                            @endif
                        </div>

                        @if ($cat->children->isNotEmpty())
                            <div class="mt-3.5 ml-12 space-y-2">
                                @foreach ($cat->children as $sub)
                                    <div class="flex items-center justify-between py-2.5 px-3.5 rounded-lg bg-[#F8FAFC] border border-[#E2E8F0]">
                                        <div class="flex items-center gap-2 text-xs">
                                            <span class="font-semibold text-[#0F172A]">{{ $sub->name }}</span>
                                            <span class="font-mono text-[#64748B]">/{{ $sub->slug }}</span>
                                            <span class="text-[#64748B]">&middot; {{ $sub->products_count }} sản phẩm</span>
                                            @if (!$sub->is_active)
                                                <span class="text-[#94A3B8]">&middot; Đang ẩn</span>
                                            @endif
                                        </div>

                                        @if (auth('web')->user()?->isAdmin())
                                            <div class="flex items-center gap-3 text-xs">
                                                <form method="POST" action="{{ route('admin.catalog.categories.toggle', $sub->id) }}" class="inline">
                                                    @csrf
                                                    <button type="submit" class="text-[#64748B] hover:text-[#0F172A] font-medium cursor-pointer">
                                                        {{ $sub->is_active ? 'Ẩn' : 'Hiện' }}
                                                    </button>
                                                </form>
                                                <form method="POST" action="{{ route('admin.catalog.categories.destroy', $sub->id) }}" class="inline" onsubmit="return confirm('Xác nhận xóa danh mục con này?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="text-rose-600 hover:text-rose-700 font-medium cursor-pointer">
                                                        Xóa
                                                    </button>
                                                </form>
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="p-10 text-center text-[#64748B] text-sm">
                        Chưa có danh mục nào.
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- TAB 2: BRANDS -->
    <div x-show="activeTab === 'brands'" style="display: none;" class="space-y-5">
        <div class="flex items-center justify-between">
            <h4 class="text-base font-bold text-[#0F172A]">Danh sách thương hiệu</h4>
            @if (auth('web')->user()?->isAdmin())
                <button type="button"
                        @click="editBrand = null; showBrandModal = true"
                        class="inline-flex items-center px-4 py-2 rounded-lg bg-[#148F68] hover:bg-[#0F7655] text-white text-xs font-semibold transition-colors cursor-pointer">
                    <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                    </svg>
                    Thêm thương hiệu
                </button>
            @endif
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            @forelse ($brands as $brand)
                <div class="bg-white rounded-xl p-5 border border-[#E2E8F0] flex flex-col justify-between space-y-3">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-bold text-sm text-[#0F172A]">{{ $brand->name }}</div>
                            <div class="font-mono text-xs text-[#64748B] mt-0.5">/{{ $brand->slug }}</div>
                        </div>
                        <span class="font-mono text-xs text-[#64748B] font-semibold tabular-nums shrink-0">
                            {{ $brand->products_count }} SP
                        </span>
                    </div>

                    @if ($brand->description)
                        <p class="text-xs text-[#64748B] line-clamp-2">{{ $brand->description }}</p>
                    @endif

                    <div class="pt-3 border-t border-[#E2E8F0] flex items-center justify-between text-xs">
                        <span class="font-semibold {{ $brand->is_active ? 'text-[#148F68]' : 'text-[#64748B]' }}">
                            {{ $brand->is_active ? 'Đang hiển thị' : 'Tạm ẩn' }}
                        </span>

                        @if (auth('web')->user()?->isAdmin())
                            <div class="flex items-center gap-3">
                                <form method="POST" action="{{ route('admin.catalog.brands.toggle', $brand->id) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="text-[#64748B] hover:text-[#0F172A] font-medium cursor-pointer">
                                        {{ $brand->is_active ? 'Ẩn' : 'Hiện' }}
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('admin.catalog.brands.destroy', $brand->id) }}" class="inline" onsubmit="return confirm('Xóa thương hiệu này?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-rose-600 hover:text-rose-700 font-medium cursor-pointer">
                                        Xóa
                                    </button>
                                </form>
                            </div>
                        @endif
                    </div>
                </div>
            @empty
                <div class="col-span-full p-10 text-center text-[#64748B] text-sm bg-white rounded-xl border border-[#E2E8F0]">
                    Chưa có thương hiệu nào.
                </div>
            @endforelse
        </div>
    </div>

    <!-- MODAL: ADD CATEGORY -->
    <div x-show="showCatModal" style="display: none;" class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/40 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl max-w-lg w-full p-6 shadow-xl border border-[#E2E8F0] space-y-5" @click.outside="showCatModal = false">
            <div class="flex items-center justify-between">
                <h4 class="text-lg font-bold text-[#0F172A]">Thêm danh mục mới</h4>
                <button type="button" @click="showCatModal = false" class="text-[#64748B] hover:text-[#0F172A] text-xl cursor-pointer">&times;</button>
            </div>

            <form method="POST" action="{{ route('admin.catalog.categories.store') }}" class="space-y-4 text-sm">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-[#0F172A] mb-1">Tên danh mục <span class="text-rose-600">*</span></label>
                    <input type="text" name="name" required placeholder="Áo khoác, Đồng hồ cổ..." class="w-full px-3 py-2 rounded-lg border border-[#E2E8F0] text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-[#0F172A] mb-1">Đường dẫn tĩnh</label>
                    <input type="text" name="slug" placeholder="Để trống để tự động tạo" class="w-full px-3 py-2 rounded-lg border border-[#E2E8F0] text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-[#0F172A] mb-1">Danh mục cha</label>
                    <select name="parent_id" class="w-full px-3 py-2 rounded-lg border border-[#E2E8F0] text-[#0F172A] bg-white focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                        <option value="">Không chọn — Tạo danh mục gốc</option>
                        @foreach ($rootCategories as $rcat)
                            <option value="{{ $rcat->id }}">{{ $rcat->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-[#0F172A] mb-1">Thứ tự hiển thị</label>
                        <input type="number" name="sort_order" value="0" min="0" class="w-full px-3 py-2 rounded-lg border border-[#E2E8F0] text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[#0F172A] mb-1">Trạng thái</label>
                        <select name="is_active" class="w-full px-3 py-2 rounded-lg border border-[#E2E8F0] text-[#0F172A] bg-white focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                            <option value="1">Hiển thị</option>
                            <option value="0">Tạm ẩn</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-[#0F172A] mb-1">Mô tả</label>
                    <textarea name="description" rows="2" placeholder="Mô tả ngắn cho danh mục..." class="w-full px-3 py-2 rounded-lg border border-[#E2E8F0] text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]"></textarea>
                </div>

                <div class="flex items-center justify-end gap-2 pt-3 border-t border-[#E2E8F0]">
                    <button type="button" @click="showCatModal = false" class="px-4 py-2 border border-[#E2E8F0] bg-white text-[#0F172A] rounded-lg text-xs font-semibold hover:bg-[#F8FAFC] cursor-pointer">
                        Hủy
                    </button>
                    <button type="submit" class="px-4 py-2 bg-[#148F68] hover:bg-[#0F7655] text-white rounded-lg text-xs font-semibold cursor-pointer">
                        Lưu
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: ADD BRAND -->
    <div x-show="showBrandModal" style="display: none;" class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/40 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl max-w-lg w-full p-6 shadow-xl border border-[#E2E8F0] space-y-5" @click.outside="showBrandModal = false">
            <div class="flex items-center justify-between">
                <h4 class="text-lg font-bold text-[#0F172A]">Thêm thương hiệu mới</h4>
                <button type="button" @click="showBrandModal = false" class="text-[#64748B] hover:text-[#0F172A] text-xl cursor-pointer">&times;</button>
            </div>

            <form method="POST" action="{{ route('admin.catalog.brands.store') }}" class="space-y-4 text-sm">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-[#0F172A] mb-1">Tên thương hiệu <span class="text-rose-600">*</span></label>
                    <input type="text" name="name" required placeholder="Levi's, Burberry, Omega..." class="w-full px-3 py-2 rounded-lg border border-[#E2E8F0] text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-[#0F172A] mb-1">Đường dẫn tĩnh</label>
                    <input type="text" name="slug" placeholder="Để trống để tự động tạo" class="w-full px-3 py-2 rounded-lg border border-[#E2E8F0] text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-[#0F172A] mb-1">Xuất xứ</label>
                    <input type="text" name="origin_country" placeholder="Hoa Kỳ, Nhật Bản, Ý..." class="w-full px-3 py-2 rounded-lg border border-[#E2E8F0] text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-[#0F172A] mb-1">Mô tả</label>
                    <textarea name="description" rows="2" placeholder="Thông tin giới thiệu thương hiệu..." class="w-full px-3 py-2 rounded-lg border border-[#E2E8F0] text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]"></textarea>
                </div>

                <div class="flex items-center justify-end gap-2 pt-3 border-t border-[#E2E8F0]">
                    <button type="button" @click="showBrandModal = false" class="px-4 py-2 border border-[#E2E8F0] bg-white text-[#0F172A] rounded-lg text-xs font-semibold hover:bg-[#F8FAFC] cursor-pointer">
                        Hủy
                    </button>
                    <button type="submit" class="px-4 py-2 bg-[#148F68] hover:bg-[#0F7655] text-white rounded-lg text-xs font-semibold cursor-pointer">
                        Lưu
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
