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

            <!-- Hồ sơ xác thực hàng thật (áp dụng cho cả Mua ngay & Đấu giá) -->
            @php
                $formatVerificationUrl = static function (?string $url): ?string {
                    if (!is_string($url) || trim($url) === '') {
                        return null;
                    }

                    $trimmed = trim($url);
                    if (
                        str_starts_with($trimmed, 'http://')
                        || str_starts_with($trimmed, 'https://')
                        || str_starts_with($trimmed, '/')
                        || str_starts_with($trimmed, 'data:')
                    ) {
                        return $trimmed;
                    }

                    return str_starts_with($trimmed, 'storage/')
                        ? asset($trimmed)
                        : asset('storage/' . ltrim($trimmed, '/'));
                };

                $resolveVerificationImage = static function (array $attributeKeys, array $imageTypes) use ($product, $formatVerificationUrl): ?string {
                    foreach ($attributeKeys as $key) {
                        $value = data_get($product, $key);
                        if (is_string($value) && trim($value) !== '') {
                            return $formatVerificationUrl($value);
                        }
                    }

                    if ($product->relationLoaded('images') || isset($product->images)) {
                        $matched = collect($product->images)->first(static function ($img) use ($imageTypes) {
                            $type = strtoupper((string) ($img->image_type ?? $img->type ?? $img->role ?? $img->category ?? ''));
                            return $type !== '' && in_array($type, $imageTypes, true);
                        });

                        if ($matched && !empty($matched->image_url)) {
                            return $formatVerificationUrl($matched->image_url);
                        }
                    }

                    return null;
                };

                $tagImageUrl = $resolveVerificationImage(
                    [
                        'tag_image_url',
                        'label_image_url',
                        'authenticity_tag_image_url',
                        'brand_tag_image_url',
                        'tag_photo_url',
                        'label_photo_url',
                        'authenticity_label_image_url',
                        'authenticity_proof.tag_image_url',
                        'authenticity_proof.label_image_url',
                    ],
                    ['TAG', 'LABEL', 'BRAND_TAG', 'AUTHENTICITY_TAG', 'TAG_LABEL', 'PRODUCT_TAG']
                );

                $identityImageUrl = $resolveVerificationImage(
                    [
                        'identity_image_url',
                        'verification_image_url',
                        'authenticity_identity_image_url',
                        'seller_identity_image_url',
                        'proof_image_url',
                        'handwritten_note_image_url',
                        'identity_photo_url',
                        'verification_photo_url',
                        'authenticity_proof.identity_image_url',
                        'authenticity_proof.verification_image_url',
                    ],
                    ['IDENTITY', 'VERIFICATION', 'SELLER_IDENTITY', 'AUTHENTICITY_IDENTITY', 'PROOF', 'HANDWRITTEN_NOTE', 'SHOP_NOTE']
                );

                $authenticityCommittedRaw = $product->is_authentic_committed
                    ?? $product->authenticity_committed
                    ?? $product->authenticity_declared
                    ?? $product->authentic_committed
                    ?? $product->seller_authenticity_committed
                    ?? $product->authenticity_commitment;

                $hasSellerCommittedAuthentic = $authenticityCommittedRaw === null ? true : (bool) $authenticityCommittedRaw;
            @endphp

            <div class="bg-white rounded-xl p-6 border-2 border-[#A7F3D0] shadow-xs space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3.5 border-b border-[#E2E8F0]">
                    <div class="flex items-start gap-3">
                        <div class="w-9 h-9 rounded-lg bg-[#ECFDF5] border border-[#A7F3D0] text-[#148F68] flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                            </svg>
                        </div>
                        <div>
                            <h4 class="text-base font-bold text-[#0F172A]">Hồ sơ xác thực hàng thật</h4>
                            <p class="text-xs text-[#64748B] mt-0.5">
                                Áp dụng cho cả sản phẩm Mua ngay và Đấu giá. Bấm vào từng ảnh để phóng to và đối chiếu chi tiết.
                            </p>
                        </div>
                    </div>

                    @if ($hasSellerCommittedAuthentic)
                        <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-[#ECFDF5] border border-[#A7F3D0] text-[#0F7655] text-xs font-semibold shrink-0 self-start sm:self-center">
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7"/>
                            </svg>
                            Người bán đã cam kết hàng thật
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-amber-50 border border-amber-200 text-amber-800 text-xs font-semibold shrink-0 self-start sm:self-center">
                            Chưa có xác nhận cam kết hàng thật
                        </span>
                    @endif
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <!-- Ảnh tem / mác -->
                    <div class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-[#0F172A]">Ảnh tem / mác</span>
                            @if ($tagImageUrl)
                                <span class="text-[11px] font-medium text-[#148F68]">Bấm để phóng to</span>
                            @endif
                        </div>

                        @if ($tagImageUrl)
                            <button type="button"
                                    data-zoom-image="{{ $tagImageUrl }}"
                                    data-zoom-title="Ảnh tem / mác"
                                    class="verification-zoom-trigger group relative block w-full aspect-[4/3] rounded-lg overflow-hidden border border-[#E2E8F0] bg-white cursor-zoom-in focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/30">
                                <img src="{{ $tagImageUrl }}"
                                     alt="Ảnh tem / mác"
                                     class="w-full h-full object-cover transition-transform duration-200 group-hover:scale-105">
                                <span class="absolute inset-x-0 bottom-0 bg-slate-900/55 text-white text-[11px] font-medium py-1.5 px-2.5 flex items-center justify-center gap-1.5 opacity-0 group-hover:opacity-100 transition-opacity">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M11 19a8 8 0 100-16 8 8 0 000 16zm0-11v6m-3-3h6"/>
                                    </svg>
                                    Phóng to ảnh
                                </span>
                            </button>
                        @else
                            <div class="aspect-[4/3] rounded-lg border border-dashed border-[#CBD5E1] bg-white flex flex-col items-center justify-center text-center p-4">
                                <svg class="w-7 h-7 text-[#94A3B8] mb-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                </svg>
                                <span class="text-xs font-medium text-[#64748B]">Chưa có ảnh tem / mác</span>
                                <span class="text-[11px] text-[#94A3B8] mt-0.5">Cần yêu cầu người bán bổ sung trước khi duyệt</span>
                            </div>
                        @endif
                    </div>

                    <!-- Ảnh định danh (kèm giấy tên shop & ngày) -->
                    <div class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-[#0F172A]">Ảnh định danh (kèm giấy tên shop &amp; ngày)</span>
                            @if ($identityImageUrl)
                                <span class="text-[11px] font-medium text-[#148F68] shrink-0">Bấm để phóng to</span>
                            @endif
                        </div>

                        @if ($identityImageUrl)
                            <button type="button"
                                    data-zoom-image="{{ $identityImageUrl }}"
                                    data-zoom-title="Ảnh định danh (kèm giấy tên shop & ngày)"
                                    class="verification-zoom-trigger group relative block w-full aspect-[4/3] rounded-lg overflow-hidden border border-[#E2E8F0] bg-white cursor-zoom-in focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/30">
                                <img src="{{ $identityImageUrl }}"
                                     alt="Ảnh định danh kèm giấy tên shop và ngày"
                                     class="w-full h-full object-cover transition-transform duration-200 group-hover:scale-105">
                                <span class="absolute inset-x-0 bottom-0 bg-slate-900/55 text-white text-[11px] font-medium py-1.5 px-2.5 flex items-center justify-center gap-1.5 opacity-0 group-hover:opacity-100 transition-opacity">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M11 19a8 8 0 100-16 8 8 0 000 16zm0-11v6m-3-3h6"/>
                                    </svg>
                                    Phóng to ảnh
                                </span>
                            </button>
                        @else
                            <div class="aspect-[4/3] rounded-lg border border-dashed border-[#CBD5E1] bg-white flex flex-col items-center justify-center text-center p-4">
                                <svg class="w-7 h-7 text-[#94A3B8] mb-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                                <span class="text-xs font-medium text-[#64748B]">Chưa có ảnh định danh</span>
                                <span class="text-[11px] text-[#94A3B8] mt-0.5">Cần đối chiếu giấy viết tay tên shop và ngày đăng</span>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-x-5 gap-y-1.5 px-3.5 py-2.5 rounded-lg bg-[#F8FAFC] border border-[#E2E8F0] text-xs text-[#64748B]">
                    <span>
                        Tên shop cần khớp:
                        <strong class="text-[#0F172A]">{{ $product->seller?->display_name ?? 'Chưa cập nhật' }}</strong>
                    </span>
                    <span>
                        Ngày đăng bài:
                        <strong class="text-[#0F172A] font-mono tabular-nums">{{ $product->created_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y') ?? 'Chưa cập nhật' }}</strong>
                    </span>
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
                                'authenticity_proof_photos' => 'Ảnh tem mác và ảnh định danh (giấy tên shop + ngày đăng) rõ ràng, khớp với sản phẩm.',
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

<!-- Hộp thoại phóng to ảnh xác thực -->
<div id="verification-image-modal"
     class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/75 p-4"
     role="dialog"
     aria-modal="true"
     aria-labelledby="verification-modal-title">
    <div class="bg-white rounded-2xl border border-[#E2E8F0] shadow-2xl max-w-4xl w-full max-h-[90vh] flex flex-col overflow-hidden">
        <div class="flex items-center justify-between gap-3 px-5 py-3.5 border-b border-[#E2E8F0] bg-white">
            <h5 id="verification-modal-title" class="text-sm font-bold text-[#0F172A]">Ảnh xác thực</h5>
            <div class="flex items-center gap-2">
                <button type="button"
                        id="verification-modal-zoom-toggle"
                        class="px-3 py-1.5 rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] hover:bg-[#F1F5F9] text-xs font-semibold text-[#0F172A] transition-colors cursor-pointer">
                    Phóng to hơn
                </button>
                <button type="button"
                        id="verification-modal-close"
                        class="px-3 py-1.5 rounded-lg border border-[#E2E8F0] bg-white hover:bg-[#F8FAFC] text-xs font-semibold text-[#64748B] hover:text-[#0F172A] transition-colors cursor-pointer">
                    Đóng
                </button>
            </div>
        </div>
        <div id="verification-modal-stage" class="flex-1 overflow-auto bg-[#F8FAFC] p-4 flex items-center justify-center">
            <img id="verification-modal-img"
                 src=""
                 alt="Ảnh xác thực phóng to"
                 class="max-h-[75vh] max-w-full object-contain rounded-lg transition-transform duration-200 origin-center">
        </div>
    </div>
</div>

<script>
    (function () {
        const form = document.getElementById('approve-product-form');
        const submitBtn = document.getElementById('approve-submit-btn');
        if (form && submitBtn) {
            const checkboxes = Array.from(form.querySelectorAll('.moderation-criterion-checkbox'));

            const updateSubmitState = () => {
                const allChecked = checkboxes.length > 0 && checkboxes.every((checkbox) => checkbox.checked);
                submitBtn.disabled = !allChecked;
            };

            checkboxes.forEach((checkbox) => {
                checkbox.addEventListener('change', updateSubmitState);
            });

            updateSubmitState();
        }

        const modal = document.getElementById('verification-image-modal');
        const modalImg = document.getElementById('verification-modal-img');
        const modalTitle = document.getElementById('verification-modal-title');
        const closeBtn = document.getElementById('verification-modal-close');
        const zoomToggleBtn = document.getElementById('verification-modal-zoom-toggle');
        const triggers = Array.from(document.querySelectorAll('.verification-zoom-trigger'));

        if (modal && modalImg && modalTitle && closeBtn && zoomToggleBtn) {
            let isZoomedIn = false;

            const applyZoomState = () => {
                if (isZoomedIn) {
                    modalImg.classList.remove('max-h-[75vh]', 'max-w-full');
                    modalImg.classList.add('w-[150%]', 'max-w-none');
                    zoomToggleBtn.textContent = 'Thu vừa khung';
                } else {
                    modalImg.classList.remove('w-[150%]', 'max-w-none');
                    modalImg.classList.add('max-h-[75vh]', 'max-w-full');
                    zoomToggleBtn.textContent = 'Phóng to hơn';
                }
            };

            const openModal = (src, title) => {
                modalImg.src = src;
                modalTitle.textContent = title || 'Ảnh xác thực';
                isZoomedIn = false;
                applyZoomState();
                modal.classList.remove('hidden');
                modal.classList.add('flex');
                document.body.classList.add('overflow-hidden');
            };

            const closeModal = () => {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
                modalImg.src = '';
                document.body.classList.remove('overflow-hidden');
            };

            triggers.forEach((trigger) => {
                trigger.addEventListener('click', () => {
                    const src = trigger.getAttribute('data-zoom-image');
                    const title = trigger.getAttribute('data-zoom-title');
                    if (src) {
                        openModal(src, title);
                    }
                });
            });

            zoomToggleBtn.addEventListener('click', () => {
                isZoomedIn = !isZoomedIn;
                applyZoomState();
            });

            closeBtn.addEventListener('click', closeModal);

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
        }
    })();
</script>
@endsection
