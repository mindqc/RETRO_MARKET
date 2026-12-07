@extends('layouts.admin')

@section('title', 'Kiểm duyệt sản phẩm ' . $product->product_code)
@section('header_title', 'Kiểm duyệt sản phẩm')

@section('content')
<div class="space-y-6">
    <!-- Breadcrumb & Status -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-center gap-2 text-xs text-[#64748B]">
            <a href="{{ route('admin.moderation.products.index') }}" class="hover:text-[#0F172A] flex items-center font-medium">
                &larr; Quay lại danh sách chờ duyệt
            </a>
            <span>&middot;</span>
            <span class="font-mono text-[#0F172A] font-semibold">{{ $product->product_code }}</span>
        </div>

        <div class="text-xs font-semibold text-rose-600">
            Trạng thái: {{ $product->status->label() }}
        </div>
    </div>

    <!-- Split Layout -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Left Pane: Image Gallery & Seller -->
        <div class="lg:col-span-5 space-y-5">
            <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
                <div class="flex items-center justify-between mb-4">
                    <h4 class="text-sm font-bold text-[#0F172A]">Hình ảnh sản phẩm</h4>
                    <span class="text-xs text-[#64748B]">{{ $product->images->count() }} ảnh</span>
                </div>

                @php
                    $primary = $product->images->first();
                @endphp
                <div class="rounded-lg overflow-hidden border border-[#E2E8F0] bg-[#F8FAFC] aspect-square flex items-center justify-center">
                    @if ($primary)
                        <img src="{{ $primary->image_url }}" alt="{{ $product->title }}" class="w-full h-full object-cover">
                    @else
                        <div class="text-center p-6 text-[#94A3B8] text-xs">Không có hình ảnh</div>
                    @endif
                </div>

                @if ($product->images->count() > 1)
                    <div class="grid grid-cols-4 gap-2.5 mt-3">
                        @foreach ($product->images as $img)
                            <a href="{{ $img->image_url }}" target="_blank" class="block rounded-lg overflow-hidden border border-[#E2E8F0] hover:border-[#148F68] transition-colors aspect-square bg-[#F8FAFC]">
                                <img src="{{ $img->image_url }}" alt="Ảnh sản phẩm" class="w-full h-full object-cover">
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>

            <!-- Seller Info -->
            <div class="bg-white rounded-xl p-5 border border-[#E2E8F0] space-y-3">
                <h4 class="text-sm font-bold text-[#0F172A]">Thông tin người bán</h4>
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-full bg-[#148F68] text-white flex items-center justify-center font-bold text-sm">
                        {{ strtoupper(substr($product->seller?->display_name ?? 'N', 0, 1)) }}
                    </div>
                    <div>
                        <div class="font-semibold text-sm text-[#0F172A]">{{ $product->seller?->display_name }}</div>
                        <div class="text-xs text-[#64748B]">{{ $product->seller?->email }}</div>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3 pt-3 border-t border-[#E2E8F0] text-xs">
                    <div>
                        <span class="text-[#64748B] block">Điểm uy tín</span>
                        <div class="font-mono font-bold text-[#148F68] mt-0.5 tabular-nums">{{ $product->seller?->sellerProfile?->trust_score ?? 100 }} / 100</div>
                    </div>
                    <div>
                        <span class="text-[#64748B] block">Đơn hoàn tất</span>
                        <div class="font-mono font-bold text-[#0F172A] mt-0.5 tabular-nums">{{ $product->seller?->sellerProfile?->completed_orders_count ?? 0 }}</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Pane: Details & Action Desk -->
        <div class="lg:col-span-7 space-y-5">
            <div class="bg-white rounded-xl p-6 border border-[#E2E8F0] space-y-5">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <span class="text-xs text-[#64748B]">
                            {{ $product->category?->name ?? 'Chưa phân loại' }} &middot; {{ $product->brand?->name ?? 'Không thương hiệu' }}
                        </span>
                        <h2 class="text-xl font-bold text-[#0F172A] mt-1">{{ $product->title }}</h2>
                    </div>
                    <div class="text-right shrink-0">
                        <div class="text-2xl font-bold font-mono tabular-nums text-[#148F68]">
                            {{ number_format($product->price, 0, ',', '.') }} đ
                        </div>
                        <span class="text-xs text-[#64748B]">
                            {{ $product->listing_type === 'AUCTION' ? 'Đấu giá' : 'Giá cố định' }}
                        </span>
                    </div>
                </div>

                <div class="flex items-center gap-3 p-3.5 rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] text-xs">
                    <span class="text-[#64748B] font-medium">Tình trạng công bố:</span>
                    <span class="font-bold text-[#0F172A]">{{ $product->condition?->label() }}</span>
                </div>

                <!-- Defect Disclosure -->
                <div class="rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] p-4 space-y-2">
                    <span class="text-xs font-bold text-[#0F172A] block">Khai báo khuyết điểm</span>
                    @if ($product->defect_info)
                        <div class="p-3 bg-white rounded-lg border border-[#E2E8F0] text-xs text-[#0F172A] leading-relaxed">
                            {{ $product->defect_info }}
                        </div>
                    @else
                        <div class="p-3 bg-emerald-50 rounded-lg border border-emerald-200 text-xs text-[#0F7655]">
                            Người bán xác nhận sản phẩm không có khuyết điểm đáng kể.
                        </div>
                    @endif
                </div>

                <div>
                    <h5 class="text-xs font-semibold text-[#64748B] mb-1.5">Mô tả sản phẩm</h5>
                    <div class="p-3.5 bg-[#F8FAFC] rounded-lg border border-[#E2E8F0] text-xs text-[#0F172A] whitespace-pre-line leading-relaxed">
                        {{ $product->description ?: 'Không có mô tả chi tiết.' }}
                    </div>
                </div>
            </div>

            <!-- Moderation History -->
            @if ($product->moderationLogs->isNotEmpty())
                <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
                    <h4 class="text-sm font-bold text-[#0F172A] mb-3">Lịch sử kiểm duyệt</h4>
                    <div class="space-y-3">
                        @foreach ($product->moderationLogs as $log)
                            <div class="p-3.5 bg-[#F8FAFC] rounded-lg border border-[#E2E8F0] text-xs flex items-start justify-between gap-4">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span class="font-bold {{ $log->action === 'APPROVED' ? 'text-[#148F68]' : 'text-rose-600' }}">
                                            {{ $log->action === 'APPROVED' ? 'Đã duyệt' : ($log->action === 'REJECTED' ? 'Đã từ chối' : $log->action) }}
                                        </span>
                                        <span class="text-[#94A3B8]">&middot;</span>
                                        <span class="text-[#64748B]">{{ $log->moderator?->display_name ?? 'Hệ thống' }}</span>
                                    </div>
                                    <div class="text-[#0F172A] mt-1">
                                        {{ $log->reason }}
                                    </div>
                                </div>
                                <div class="text-xs font-mono text-[#64748B] shrink-0 tabular-nums">
                                    {{ $log->created_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- Action Desk -->
            <div class="bg-white rounded-xl p-6 border border-[#E2E8F0] space-y-5">
                <h4 class="text-base font-bold text-[#0F172A]">Quyết định kiểm duyệt</h4>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <!-- Approve Form -->
                    <form id="approve-product-form" method="POST" action="{{ route('admin.moderation.products.approve', $product->id) }}" class="p-4 rounded-xl border border-emerald-200 bg-emerald-50/40 space-y-3.5">
                        @csrf
                        <div class="font-bold text-sm text-[#0F7655]">Duyệt đăng bán</div>

                        <div>
                            <label for="verification_level" class="block text-xs font-medium text-[#0F172A] mb-1">Mức độ xác thực</label>
                            <select name="verification_level" id="verification_level" class="w-full px-3 py-2 text-xs rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                                <option value="MODERATOR_REVIEWED">Kiểm duyệt tiêu chuẩn</option>
                                <option value="EXPERT_VERIFIED">Chuyên gia thẩm định</option>
                            </select>
                        </div>

                        <div>
                            <label for="approve_reason" class="block text-xs font-medium text-[#0F172A] mb-1">Ghi chú duyệt</label>
                            <input type="text" name="reason" id="approve_reason" placeholder="Đạt yêu cầu hiển thị..." class="w-full px-3 py-2 text-xs rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                        </div>

                        @php
                            $moderationCriteria = [
                                'real_photos' => 'Ảnh thật, rõ nét, không dùng ảnh mạng.',
                                'matched_details' => 'Mô tả, phân loại và độ mới (%) khớp với ảnh.',
                                'authentic_item' => 'Không phải hàng giả, hàng nhái hoặc hàng cấm.',
                            ];

                            if ($product->listing_type === 'AUCTION') {
                                $moderationCriteria['reasonable_auction_pricing'] = 'Giá khởi điểm & bước giá hợp lý.';
                                $moderationCriteria['valid_auction_duration'] = 'Thời gian phiên đấu giá hợp lệ.';
                            } else {
                                $moderationCriteria['reasonable_price'] = 'Giá bán niêm yết hợp lý.';
                            }
                        @endphp

                        <div class="p-3.5 rounded-lg border border-[#E2E8F0] bg-white space-y-2.5">
                            <div class="text-xs font-bold text-[#0F172A]">
                                Tiêu chuẩn kiểm duyệt bắt buộc
                            </div>
                            <div class="space-y-2">
                                @foreach ($moderationCriteria as $criterionKey => $criterionLabel)
                                    <label class="flex items-start gap-2.5 text-xs text-[#0F172A] cursor-pointer select-none leading-snug">
                                        <input type="checkbox"
                                               name="criteria_checked[]"
                                               value="{{ $criterionKey }}"
                                               class="moderation-criterion-checkbox mt-0.5 h-4 w-4 rounded border-[#CBD5E1] text-[#148F68] focus:ring-[#148F68]">
                                        <span>{{ $criterionLabel }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @error('criteria_checked')
                                <p class="text-xs text-rose-600 font-medium">{{ $message }}</p>
                            @enderror
                        </div>

                        <button type="submit"
                                id="approve-submit-btn"
                                disabled
                                class="w-full py-2.5 px-4 bg-[#148F68] hover:bg-[#0F7655] text-white text-xs font-semibold rounded-lg transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:bg-[#148F68]">
                            Duyệt đăng bán
                        </button>
                    </form>

                    <!-- Reject Form -->
                    <form method="POST" action="{{ route('admin.moderation.products.reject', $product->id) }}" class="p-4 rounded-xl border border-rose-200 bg-rose-50/40 space-y-3.5">
                        @csrf
                        <div class="font-bold text-sm text-rose-700">Từ chối bài đăng</div>

                        <div>
                            <label for="reject_reason" class="block text-xs font-medium text-[#0F172A] mb-1">
                                Lý do từ chối <span class="text-rose-600">*</span>
                            </label>
                            <textarea name="reason"
                                      id="reject_reason"
                                      rows="3"
                                      required
                                      placeholder="Ghi rõ lý do để người bán chỉnh sửa lại thông tin..."
                                      class="w-full px-3 py-2 text-xs rounded-lg border border-rose-200 bg-white text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500"></textarea>
                        </div>

                        <button type="submit" class="w-full py-2.5 px-4 bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold rounded-lg transition-colors cursor-pointer">
                            Từ chối
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        const form = document.getElementById('approve-product-form');
        const submitBtn = document.getElementById('approve-submit-btn');
        if (!form || !submitBtn) {
            return;
        }

        const checkboxes = Array.from(form.querySelectorAll('.moderation-criterion-checkbox'));

        const updateSubmitState = () => {
            const allChecked = checkboxes.length > 0 && checkboxes.every((checkbox) => checkbox.checked);
            submitBtn.disabled = !allChecked;
        };

        checkboxes.forEach((checkbox) => {
            checkbox.addEventListener('change', updateSubmitState);
        });

        updateSubmitState();
    })();
</script>
@endsection
