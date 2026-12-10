@extends('layouts.admin')

@section('title', 'Kiểm duyệt sản phẩm ' . $product->product_code)
@section('header_title', 'Kiểm duyệt sản phẩm')

@section('content')
@php
    $appHost = parse_url((string) config('app.url', ''), PHP_URL_HOST);

    $formatPublicUrl = static function (?string $url) use ($appHost): ?string {
        if (!is_string($url) || trim($url) === '') {
            return null;
        }

        $trimmed = trim($url);

        if (str_starts_with($trimmed, 'data:')) {
            return $trimmed;
        }

        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            $parsed = parse_url($trimmed);
            $host = strtolower((string) ($parsed['host'] ?? ''));
            $path = (string) ($parsed['path'] ?? '');
            $isLocalHost = in_array($host, ['localhost', '127.0.0.1', '0.0.0.0'], true)
                || ($appHost && strtolower($appHost) === $host);

            if ($isLocalHost && str_starts_with($path, '/storage/')) {
                return $path;
            }

            return $trimmed;
        }

        if (str_starts_with($trimmed, '/storage/')) {
            return $trimmed;
        }

        if (str_starts_with($trimmed, '/')) {
            return $trimmed;
        }

        if (str_starts_with($trimmed, 'storage/')) {
            return '/' . ltrim($trimmed, '/');
        }

        return '/storage/' . ltrim($trimmed, '/');
    };

    $isDefectImage = static function ($img): bool {
        $type = strtoupper((string) ($img->image_type ?? $img->type ?? $img->role ?? ''));
        return in_array($type, ['DEFECT_CLOSEUP', 'DEFECT', 'DEFECT_IMAGE', 'DEFECT_PHOTO'], true);
    };

    $allSortedImages = $product->images
        ->sortBy(static fn ($img) => [($img->is_primary ? 0 : 1), (int) ($img->sort_order ?? 0), (int) $img->id])
        ->values();

    $nonDefectImages = $allSortedImages
        ->reject($isDefectImage)
        ->values();

    $galleryImages = $nonDefectImages->isNotEmpty() ? $nonDefectImages : $allSortedImages;

    $resolvedDefectCollection = isset($defectImages) && $defectImages instanceof \Illuminate\Support\Collection
        ? $defectImages
        : $allSortedImages->filter($isDefectImage)->values();

    $defectImageUrls = $resolvedDefectCollection
        ->map(static fn ($img) => $formatPublicUrl($img->image_url ?? null))
        ->filter()
        ->unique()
        ->values();

    if ($defectImageUrls->isEmpty() && !empty($product->defect_image_urls) && is_array($product->defect_image_urls)) {
        $defectImageUrls = collect($product->defect_image_urls)
            ->map(static fn ($url) => $formatPublicUrl(is_string($url) ? $url : null))
            ->filter()
            ->unique()
            ->values();
    }

    $primaryImage = $galleryImages->first();
    $primaryImageUrl = $primaryImage ? $formatPublicUrl($primaryImage->image_url) : null;

    $conditionValue = strtoupper((string) ($product->condition instanceof \BackedEnum ? $product->condition->value : $product->condition));
    $conditionMetaMap = [
        'NEW_WITH_TAGS' => ['label' => 'Mới còn tag', 'default_percent' => 100, 'desc' => 'Mới nguyên tem mác, chưa qua sử dụng'],
        'LIKE_NEW'      => ['label' => 'Như mới', 'default_percent' => 95, 'desc' => 'Rất ít sử dụng, gần như không có dấu vết'],
        'GOOD'          => ['label' => 'Tốt', 'default_percent' => 85, 'desc' => 'Có dấu hiệu sử dụng nhẹ'],
        'FAIR'          => ['label' => 'Khá', 'default_percent' => 70, 'desc' => 'Có dấu hiệu sử dụng rõ rệt, vẫn dùng tốt'],
        'VINTAGE_WORN'  => ['label' => 'Dấu ấn vintage', 'default_percent' => 60, 'desc' => 'Phai màu hoặc sờn tự nhiên theo thời gian'],
    ];
    $conditionMeta = $conditionMetaMap[$conditionValue] ?? [
        'label' => $product->condition?->label() ?? $conditionValue,
        'default_percent' => null,
        'desc' => null,
    ];
    $conditionPercent = $product->condition_percent !== null
        ? (int) $product->condition_percent
        : $conditionMeta['default_percent'];

    $conditionDisplayText = $conditionMeta['label']
        . ($conditionPercent !== null ? " ({$conditionPercent}%)" : '')
        . (!empty($conditionMeta['desc']) ? " — {$conditionMeta['desc']}" : '');

    $isAuctionListing = strtoupper((string) $product->listing_type) === 'AUCTION';
    $displayQuantity = $isAuctionListing
        ? 1
        : max(1, (int) ($product->available_quantity ?? $product->total_quantity ?? 1));
    $displayColor = is_string($product->color) && trim($product->color) !== ''
        ? trim($product->color)
        : null;

    $resolveVerificationImage = static function (array $attributeKeys, array $imageTypes) use ($product, $formatPublicUrl): ?string {
        foreach ($attributeKeys as $key) {
            $value = data_get($product, $key);
            if (is_string($value) && trim($value) !== '') {
                return $formatPublicUrl($value);
            }
        }

        if ($product->relationLoaded('images') || isset($product->images)) {
            $matched = collect($product->images)->first(static function ($img) use ($imageTypes) {
                $type = strtoupper((string) ($img->image_type ?? $img->type ?? $img->role ?? $img->category ?? ''));
                return $type !== '' && in_array($type, $imageTypes, true);
            });

            if ($matched && !empty($matched->image_url)) {
                return $formatPublicUrl($matched->image_url);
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

    $criteriaList = $moderationCriteria ?? [
        'real_photos' => 'Ảnh thật, rõ nét, không dùng ảnh mạng.',
        'authenticity_proof_photos' => 'Ảnh tem mác và ảnh định danh (giấy tên shop + ngày đăng) rõ ràng, khớp với sản phẩm.',
        'matched_details' => 'Mô tả, phân loại và độ mới (%) khớp với ảnh.',
        'authentic_item' => 'Không phải hàng giả, hàng nhái hoặc hàng cấm.',
        ($isAuctionListing ? 'auction_terms' : 'reasonable_price') => $isAuctionListing
            ? 'Giá khởi điểm, bước giá và thời gian phiên đấu giá hợp lý.'
            : 'Giá bán niêm yết hợp lý.',
    ];
    $oldCriteriaEval = old('criteria_eval', []);
@endphp

<style>
    .moderation-page-container {
        padding-bottom: 48px;
    }

    .moderation-decision-card {
        padding-bottom: 48px !important;
    }

    .moderation-criterion-row {
        background-color: #ffffff !important;
        border: 1px solid #e5e7eb !important;
        border-radius: 12px;
    }

    .moderation-choice-group {
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    .moderation-choice-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
        padding: 7px 13px;
        border-radius: 8px;
        border: 1px solid #d1d5db;
        background-color: #ffffff;
        color: #4b5563;
        font-size: 12px;
        font-weight: 600;
        line-height: 1.25;
        cursor: pointer;
        user-select: none;
        transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
    }

    .moderation-choice-btn svg {
        width: 14px;
        height: 14px;
        stroke: currentColor;
        flex-shrink: 0;
    }

    .moderation-choice-btn:hover {
        background-color: #f9fafb;
        border-color: #9ca3af;
    }

    .moderation-choice-btn.is-selected-yes,
    .moderation-choice-btn.is-selected-yes:hover {
        background-color: #16a34a !important;
        border-color: #15803d !important;
        color: #ffffff !important;
        font-weight: 700 !important;
    }

    .moderation-choice-btn.is-selected-no,
    .moderation-choice-btn.is-selected-no:hover {
        background-color: #dc2626 !important;
        border-color: #b91c1c !important;
        color: #ffffff !important;
        font-weight: 700 !important;
    }

    .moderation-choice-btn:focus {
        outline: none;
    }

    .moderation-choice-btn:focus-visible {
        box-shadow: 0 0 0 2px rgba(15, 23, 42, 0.18);
    }

    .moderation-text-yes {
        color: #16a34a;
    }

    .moderation-text-no {
        color: #dc2626;
    }

    .moderation-defect-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(84px, 1fr));
        gap: 10px;
    }

    .moderation-defect-thumb {
        position: relative;
        display: block;
        width: 100%;
        aspect-ratio: 1 / 1;
        border-radius: 10px;
        overflow: hidden;
        border: 1px solid #cbd5e1;
        background-color: #ffffff;
        padding: 0;
        cursor: zoom-in;
        transition: border-color 0.15s ease, transform 0.15s ease;
    }

    .moderation-defect-thumb:hover {
        border-color: #148f68;
        transform: translateY(-1px);
    }

    .moderation-defect-thumb img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }

    .moderation-decision-btn {
        width: 100%;
        padding: 11px 16px;
        border-radius: 10px;
        border: 1px solid transparent;
        font-size: 13px;
        font-weight: 700;
        line-height: 1.3;
        color: #ffffff;
        opacity: 1;
        cursor: pointer;
        transition: background-color 0.15s ease, opacity 0.15s ease, filter 0.15s ease;
    }

    .moderation-decision-btn-reject {
        background-color: #dc2626 !important;
        border-color: #b91c1c !important;
        color: #ffffff !important;
    }

    .moderation-decision-btn-reject:hover:not(:disabled) {
        background-color: #b91c1c !important;
    }

    .moderation-decision-btn-approve {
        background-color: #16a34a !important;
        border-color: #15803d !important;
        color: #ffffff !important;
    }

    .moderation-decision-btn-approve:hover:not(:disabled) {
        background-color: #15803d !important;
    }

    .moderation-decision-btn:disabled,
    .moderation-decision-btn.btn-disabled {
        opacity: 0.35 !important;
        filter: grayscale(40%) !important;
        cursor: not-allowed !important;
        pointer-events: none !important;
    }
</style>

<div class="moderation-page-container space-y-6">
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
                    <span class="text-xs text-[#64748B]">{{ $galleryImages->count() }} ảnh</span>
                </div>

                <div class="rounded-lg overflow-hidden border border-[#E2E8F0] bg-[#F8FAFC] aspect-square flex items-center justify-center">
                    @if ($primaryImageUrl)
                        <button type="button"
                                data-zoom-image="{{ $primaryImageUrl }}"
                                data-zoom-title="Ảnh sản phẩm (Ảnh bìa)"
                                class="verification-zoom-trigger group relative block w-full h-full cursor-zoom-in focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/30">
                            <img src="{{ $primaryImageUrl }}"
                                 alt="{{ $product->title }}"
                                 class="w-full h-full object-cover transition-transform duration-200 group-hover:scale-105">
                            <span class="absolute inset-x-0 bottom-0 bg-slate-900/55 text-white text-xs font-medium py-1.5 px-3 flex items-center justify-center gap-1.5 opacity-0 group-hover:opacity-100 transition-opacity">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M11 19a8 8 0 100-16 8 8 0 000 16zm0-11v6m-3-3h6"/>
                                </svg>
                                Bấm để phóng to
                            </span>
                        </button>
                    @else
                        <div class="text-center p-6 text-[#94A3B8] text-xs">Không có hình ảnh</div>
                    @endif
                </div>

                @if ($galleryImages->count() > 1)
                    <div class="grid grid-cols-4 gap-2.5 mt-3">
                        @foreach ($galleryImages as $idx => $img)
                            @php $thumbUrl = $formatPublicUrl($img->image_url); @endphp
                            @if ($thumbUrl)
                                <button type="button"
                                        data-zoom-image="{{ $thumbUrl }}"
                                        data-zoom-title="Ảnh sản phẩm #{{ $idx + 1 }}"
                                        class="verification-zoom-trigger block rounded-lg overflow-hidden border border-[#E2E8F0] hover:border-[#148F68] transition-colors aspect-square bg-[#F8FAFC] cursor-zoom-in focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/30">
                                    <img src="{{ $thumbUrl }}" alt="Ảnh sản phẩm #{{ $idx + 1 }}" class="w-full h-full object-cover">
                                </button>
                            @endif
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
                            {{ $isAuctionListing ? 'Đấu giá' : 'Giá cố định' }}
                        </span>
                    </div>
                </div>

                <!-- Condition, Quantity & Color Summary -->
                <div class="space-y-2.5">
                    <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 p-3.5 rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] text-xs">
                        <span class="text-[#64748B] font-medium">Tình trạng công bố:</span>
                        <span class="font-bold text-[#0F172A]">{{ $conditionDisplayText }}</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 text-xs">
                        <div class="flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-lg border border-[#E2E8F0] bg-[#F8FAFC]">
                            <span class="text-[#64748B] font-medium">Số lượng:</span>
                            <span class="font-bold text-[#0F172A] font-mono tabular-nums">
                                {{ $displayQuantity }}
                                @if ($isAuctionListing)
                                    <span class="font-sans font-normal text-[#64748B]">(Đấu giá)</span>
                                @endif
                            </span>
                        </div>

                        @if ($displayColor)
                            <div class="flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-lg border border-[#E2E8F0] bg-[#F8FAFC]">
                                <span class="text-[#64748B] font-medium">Màu sắc:</span>
                                <span class="font-bold text-[#0F172A]">{{ $displayColor }}</span>
                            </div>
                        @endif
                    </div>
                </div>

                <!-- Defect Disclosure -->
                <div class="rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] p-4 space-y-3">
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

                    @if ($defectImageUrls->isNotEmpty())
                        <div class="pt-1 space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-semibold text-[#0F172A]">
                                    Ảnh chi tiết khuyết điểm ({{ $defectImageUrls->count() }} ảnh)
                                </span>
                                <span class="text-[11px] font-medium text-[#148F68]">Bấm ảnh để phóng to</span>
                            </div>
                            <div class="moderation-defect-grid">
                                @foreach ($defectImageUrls as $defectIdx => $defectUrl)
                                    <button type="button"
                                            data-zoom-image="{{ $defectUrl }}"
                                            data-zoom-title="Ảnh khuyết điểm #{{ $defectIdx + 1 }}"
                                            class="verification-zoom-trigger moderation-defect-thumb">
                                        <img src="{{ $defectUrl }}"
                                             alt="Ảnh khuyết điểm #{{ $defectIdx + 1 }}">
                                    </button>
                                @endforeach
                            </div>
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
                                    <div class="text-[#0F172A] mt-1 whitespace-pre-line">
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

            <!-- Unified Action Desk (Single Panel) -->
            <div class="moderation-decision-card bg-white rounded-xl p-6 border border-[#E2E8F0] space-y-5">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-[#E2E8F0]">
                    <div>
                        <h4 class="text-base font-bold text-[#0F172A]">Quyết định kiểm duyệt</h4>
                        <p class="text-xs text-[#64748B] mt-0.5">
                            Đánh giá từng tiêu chuẩn bắt buộc bằng <strong class="moderation-text-no">Không (Không đạt)</strong> hoặc <strong class="moderation-text-yes">Có (Đạt)</strong>.
                        </p>
                    </div>
                    <span id="criteria-progress-badge" class="inline-flex items-center px-2.5 py-1 rounded-full bg-[#F8FAFC] border border-[#E2E8F0] text-xs font-semibold text-[#475569] self-start sm:self-center tabular-nums">
                        0/{{ count($criteriaList) }} tiêu chuẩn
                    </span>
                </div>

                @if ($errors->any())
                    <div class="p-3.5 rounded-lg bg-rose-50 border border-rose-200 text-xs text-rose-700 space-y-1">
                        @foreach ($errors->all() as $errorMessage)
                            <div class="font-medium">&bull; {{ $errorMessage }}</div>
                        @endforeach
                    </div>
                @endif

                <form id="moderation-decision-form"
                      method="POST"
                      action="{{ route('admin.moderation.products.approve', $product->id) }}"
                      data-approve-action="{{ route('admin.moderation.products.approve', $product->id) }}"
                      data-reject-action="{{ route('admin.moderation.products.reject', $product->id) }}"
                      class="space-y-5">
                    @csrf

                    <!-- 5 Mandatory Criteria with Không (left) / Có (right) buttons + hidden inputs -->
                    <div class="space-y-2.5">
                        @foreach ($criteriaList as $criterionKey => $criterionLabel)
                            @php
                                $savedVal = in_array($oldCriteriaEval[$criterionKey] ?? null, ['yes', 'no'], true)
                                    ? $oldCriteriaEval[$criterionKey]
                                    : '';
                            @endphp
                            <div class="moderation-criterion-row flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5"
                                 data-criterion-key="{{ $criterionKey }}"
                                 data-criterion-label="{{ $criterionLabel }}">
                                <input type="hidden"
                                       name="criteria_eval[{{ $criterionKey }}]"
                                       value="{{ $savedVal }}"
                                       class="moderation-criterion-input">

                                <div class="flex items-start gap-2.5 text-xs text-[#0F172A] leading-relaxed">
                                    <span class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-white border border-[#CBD5E1] text-[11px] font-bold text-[#475569] shrink-0 mt-0.5">
                                        {{ $loop->iteration }}
                                    </span>
                                    <span class="font-medium">{{ $criterionLabel }}</span>
                                </div>

                                <div class="moderation-choice-group shrink-0 self-end sm:self-center">
                                    <button type="button"
                                            data-choice-value="no"
                                            aria-pressed="{{ $savedVal === 'no' ? 'true' : 'false' }}"
                                            class="moderation-choice-btn {{ $savedVal === 'no' ? 'is-selected-no' : '' }}">
                                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.6" d="M6 18L18 6M6 6l12 12"/>
                                        </svg>
                                        <span>Không</span>
                                    </button>

                                    <button type="button"
                                            data-choice-value="yes"
                                            aria-pressed="{{ $savedVal === 'yes' ? 'true' : 'false' }}"
                                            class="moderation-choice-btn {{ $savedVal === 'yes' ? 'is-selected-yes' : '' }}">
                                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.6" d="M5 13l4 4L19 7"/>
                                        </svg>
                                        <span>Có</span>
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <!-- Hidden criteria_checked[] mirror container synced automatically when all criteria pass -->
                    <div id="criteria-checked-mirror" class="hidden"></div>

                    <!-- Dynamic Status Line -->
                    <div id="decision-status-banner" class="flex items-center gap-2 px-3.5 py-2.5 rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] text-xs text-[#64748B] font-medium">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span id="decision-status-text">Vui lòng đánh giá đầy đủ tất cả tiêu chuẩn để mở khóa quyết định.</span>
                    </div>

                    <!-- Approve Extra Fields (visible ONLY when all 5 criteria are Có) -->
                    <div id="approve-extra-fields" class="hidden p-4 rounded-xl border border-emerald-200 bg-emerald-50/40 space-y-3.5">
                        <div class="font-bold text-xs text-[#0F7655]">Thiết lập duyệt đăng bán</div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <div>
                                <label for="verification_level" class="block text-xs font-medium text-[#0F172A] mb-1">Mức độ xác thực</label>
                                <select name="verification_level"
                                        id="verification_level"
                                        disabled
                                        class="w-full px-3 py-2 text-xs rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                                    <option value="MODERATOR_REVIEWED" @selected(old('verification_level', 'MODERATOR_REVIEWED') === 'MODERATOR_REVIEWED')>Kiểm duyệt tiêu chuẩn</option>
                                    <option value="EXPERT_VERIFIED" @selected(old('verification_level') === 'EXPERT_VERIFIED')>Chuyên gia thẩm định</option>
                                </select>
                            </div>
                            <div>
                                <label for="approve_reason" class="block text-xs font-medium text-[#0F172A] mb-1">Ghi chú duyệt</label>
                                <input type="text"
                                       name="reason"
                                       id="approve_reason"
                                       disabled
                                       value="{{ old('verification_level') ? old('reason') : '' }}"
                                       placeholder="Đạt yêu cầu hiển thị..."
                                       class="w-full px-3 py-2 text-xs rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                            </div>
                        </div>
                    </div>

                    <!-- Reject Extra Fields (visible ONLY when all 5 evaluated and >= 1 is Không) -->
                    <div id="reject-extra-fields" class="hidden p-4 rounded-xl border border-rose-200 bg-rose-50/40 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <label for="reject_reason" class="block text-xs font-bold text-rose-700">
                                Lý do từ chối <span class="text-rose-600">*</span>
                            </label>
                            <button type="button"
                                    id="regenerate-reject-reason-btn"
                                    class="text-[11px] font-semibold text-rose-700 hover:text-rose-800 underline cursor-pointer">
                                Điền lại gợi ý từ tiêu chuẩn Không đạt
                            </button>
                        </div>
                        <textarea name="reason"
                                  id="reject_reason"
                                  rows="4"
                                  disabled
                                  placeholder="Ghi rõ lý do để người bán chỉnh sửa lại thông tin..."
                                  class="w-full px-3 py-2 text-xs rounded-lg border border-rose-200 bg-white text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500 leading-relaxed">{{ old('verification_level') ? '' : old('reason') }}</textarea>
                        <p class="text-[11px] text-[#64748B]">
                            Hệ thống tự động điền các tiêu chuẩn đánh dấu "Không" để bạn chỉnh sửa nhanh và gửi phản hồi rõ ràng cho người bán.
                        </p>
                    </div>

                    <!-- Decision Action Buttons: Từ chối (trái) / Duyệt đăng bán (phải) -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                        <button type="submit"
                                id="reject-submit-btn"
                                formaction="{{ route('admin.moderation.products.reject', $product->id) }}"
                                disabled
                                class="moderation-decision-btn moderation-decision-btn-reject btn-disabled">
                            Từ chối bài đăng
                        </button>

                        <button type="submit"
                                id="approve-submit-btn"
                                formaction="{{ route('admin.moderation.products.approve', $product->id) }}"
                                disabled
                                class="moderation-decision-btn moderation-decision-btn-approve btn-disabled">
                            Duyệt đăng bán
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Hộp thoại phóng to ảnh -->
<div id="verification-image-modal"
     class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/75 p-4"
     role="dialog"
     aria-modal="true"
     aria-labelledby="verification-modal-title">
    <div class="bg-white rounded-2xl border border-[#E2E8F0] shadow-2xl max-w-4xl w-full max-h-[90vh] flex flex-col overflow-hidden">
        <div class="flex items-center justify-between gap-3 px-5 py-3.5 border-b border-[#E2E8F0] bg-white">
            <h5 id="verification-modal-title" class="text-sm font-bold text-[#0F172A]">Ảnh sản phẩm</h5>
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
                 alt="Ảnh phóng to"
                 class="max-h-[75vh] max-w-full object-contain rounded-lg transition-transform duration-200 origin-center">
        </div>
    </div>
</div>

<script>
    (function () {
        const form = document.getElementById('moderation-decision-form');
        const rows = Array.from(document.querySelectorAll('.moderation-criterion-row'));
        const approveBtn = document.getElementById('approve-submit-btn');
        const rejectBtn = document.getElementById('reject-submit-btn');
        const approveFields = document.getElementById('approve-extra-fields');
        const rejectFields = document.getElementById('reject-extra-fields');
        const verificationSelect = document.getElementById('verification_level');
        const approveReasonInput = document.getElementById('approve_reason');
        const rejectReasonTextarea = document.getElementById('reject_reason');
        const regenerateBtn = document.getElementById('regenerate-reject-reason-btn');
        const progressBadge = document.getElementById('criteria-progress-badge');
        const statusBanner = document.getElementById('decision-status-banner');
        const statusText = document.getElementById('decision-status-text');
        const mirrorContainer = document.getElementById('criteria-checked-mirror');

        if (form && rows.length > 0 && approveBtn && rejectBtn) {
            let lastAutoSuggestedReason = '';
            let userEditedRejectReason = rejectReasonTextarea && rejectReasonTextarea.value.trim().length > 0;

            const buildSuggestedRejectReason = (failedLabels) => {
                if (failedLabels.length === 0) return '';
                const lines = failedLabels.map((label) => `- ${label}`);
                return `Bài đăng chưa đạt các tiêu chuẩn kiểm duyệt sau:\n${lines.join('\n')}`;
            };

            const syncCriteriaMirror = (passedKeys) => {
                if (!mirrorContainer) return;
                mirrorContainer.innerHTML = '';
                passedKeys.forEach((key) => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'criteria_checked[]';
                    input.value = key;
                    mirrorContainer.appendChild(input);
                });
            };

            const applyChoiceButtonStyles = (row, value) => {
                const buttons = row.querySelectorAll('.moderation-choice-btn');
                buttons.forEach((btn) => {
                    const choice = btn.getAttribute('data-choice-value');
                    const isYesSelected = value === 'yes' && choice === 'yes';
                    const isNoSelected = value === 'no' && choice === 'no';
                    btn.classList.toggle('is-selected-yes', isYesSelected);
                    btn.classList.toggle('is-selected-no', isNoSelected);
                    btn.setAttribute('aria-pressed', (isYesSelected || isNoSelected) ? 'true' : 'false');
                });
            };

            const updateDecisionState = () => {
                const total = rows.length;
                let answeredCount = 0;
                const passedKeys = [];
                const failedLabels = [];

                rows.forEach((row) => {
                    const key = row.getAttribute('data-criterion-key') || '';
                    const label = row.getAttribute('data-criterion-label') || '';
                    const hiddenInput = row.querySelector('.moderation-criterion-input');
                    const value = hiddenInput ? hiddenInput.value : '';

                    applyChoiceButtonStyles(row, value);

                    if (value === 'yes') {
                        answeredCount++;
                        passedKeys.push(key);
                    } else if (value === 'no') {
                        answeredCount++;
                        failedLabels.push(label);
                    }
                });

                if (progressBadge) {
                    progressBadge.textContent = `${answeredCount}/${total} tiêu chuẩn`;
                }

                syncCriteriaMirror(passedKeys);

                const allAnswered = answeredCount === total;
                const allPassed = allAnswered && failedLabels.length === 0;
                const hasFailed = allAnswered && failedLabels.length > 0;

                // Reset banner color classes
                if (statusBanner) {
                    statusBanner.classList.remove(
                        'border-[#E2E8F0]', 'bg-[#F8FAFC]', 'text-[#64748B]',
                        'border-emerald-200', 'bg-emerald-50', 'text-[#0F7655]',
                        'border-rose-200', 'bg-rose-50', 'text-rose-700'
                    );
                }

                const setDecisionButtonState = (btn, isEnabled) => {
                    btn.disabled = !isEnabled;
                    btn.classList.toggle('btn-disabled', !isEnabled);
                };

                if (!allAnswered) {
                    // State 1: Incomplete -> lock both Reject & Approve
                    setDecisionButtonState(rejectBtn, false);
                    setDecisionButtonState(approveBtn, false);

                    if (approveFields) approveFields.classList.add('hidden');
                    if (rejectFields) rejectFields.classList.add('hidden');
                    if (verificationSelect) verificationSelect.disabled = true;
                    if (approveReasonInput) approveReasonInput.disabled = true;
                    if (rejectReasonTextarea) {
                        rejectReasonTextarea.disabled = true;
                        rejectReasonTextarea.required = false;
                    }

                    if (statusBanner && statusText) {
                        statusBanner.classList.add('border-[#E2E8F0]', 'bg-[#F8FAFC]', 'text-[#64748B]');
                        statusText.textContent = 'Vui lòng đánh giá đầy đủ tất cả tiêu chuẩn để mở khóa quyết định.';
                    }
                } else if (allPassed) {
                    // State 2: All 5 are Có -> enable Approve (right), lock Reject (left)
                    setDecisionButtonState(rejectBtn, false);
                    setDecisionButtonState(approveBtn, true);
                    form.action = form.getAttribute('data-approve-action') || form.action;

                    if (approveFields) approveFields.classList.remove('hidden');
                    if (rejectFields) rejectFields.classList.add('hidden');
                    if (verificationSelect) verificationSelect.disabled = false;
                    if (approveReasonInput) approveReasonInput.disabled = false;
                    if (rejectReasonTextarea) {
                        rejectReasonTextarea.disabled = true;
                        rejectReasonTextarea.required = false;
                    }

                    if (statusBanner && statusText) {
                        statusBanner.classList.add('border-emerald-200', 'bg-emerald-50', 'text-[#0F7655]');
                        statusText.textContent = `Đã đạt đủ ${total}/${total} tiêu chuẩn bắt buộc. Bạn có thể bấm "Duyệt đăng bán".`;
                    }
                } else if (hasFailed) {
                    // State 3: All 5 evaluated & >= 1 is Không -> enable Reject (left), lock Approve (right)
                    setDecisionButtonState(rejectBtn, true);
                    setDecisionButtonState(approveBtn, false);
                    form.action = form.getAttribute('data-reject-action') || form.action;

                    if (approveFields) approveFields.classList.add('hidden');
                    if (rejectFields) rejectFields.classList.remove('hidden');
                    if (verificationSelect) verificationSelect.disabled = true;
                    if (approveReasonInput) approveReasonInput.disabled = true;
                    if (rejectReasonTextarea) {
                        rejectReasonTextarea.disabled = false;
                        rejectReasonTextarea.required = true;

                        const suggestion = buildSuggestedRejectReason(failedLabels);
                        const currentVal = rejectReasonTextarea.value.trim();
                        if (!userEditedRejectReason || currentVal === '' || currentVal === lastAutoSuggestedReason.trim()) {
                            rejectReasonTextarea.value = suggestion;
                            lastAutoSuggestedReason = suggestion;
                            userEditedRejectReason = false;
                        }
                    }

                    if (statusBanner && statusText) {
                        statusBanner.classList.add('border-rose-200', 'bg-rose-50', 'text-rose-700');
                        statusText.textContent = `Có ${failedLabels.length}/${total} tiêu chuẩn không đạt. Vui lòng kiểm tra lý do và bấm "Từ chối bài đăng".`;
                    }
                }
            };

            if (rejectReasonTextarea) {
                rejectReasonTextarea.addEventListener('input', () => {
                    const trimmed = rejectReasonTextarea.value.trim();
                    userEditedRejectReason = trimmed !== '' && trimmed !== lastAutoSuggestedReason.trim();
                });
            }

            if (regenerateBtn && rejectReasonTextarea) {
                regenerateBtn.addEventListener('click', () => {
                    const failedLabels = [];
                    rows.forEach((row) => {
                        const hiddenInput = row.querySelector('.moderation-criterion-input');
                        if (hiddenInput && hiddenInput.value === 'no') {
                            failedLabels.push(row.getAttribute('data-criterion-label') || '');
                        }
                    });
                    const suggestion = buildSuggestedRejectReason(failedLabels);
                    rejectReasonTextarea.value = suggestion;
                    lastAutoSuggestedReason = suggestion;
                    userEditedRejectReason = false;
                });
            }

            rows.forEach((row) => {
                const hiddenInput = row.querySelector('.moderation-criterion-input');
                row.querySelectorAll('.moderation-choice-btn').forEach((btn) => {
                    btn.addEventListener('click', (event) => {
                        event.preventDefault();
                        if (!hiddenInput) return;
                        hiddenInput.value = btn.getAttribute('data-choice-value') || '';
                        updateDecisionState();
                    });
                });
            });

            approveBtn.addEventListener('click', () => {
                form.action = form.getAttribute('data-approve-action') || form.action;
            });

            rejectBtn.addEventListener('click', () => {
                form.action = form.getAttribute('data-reject-action') || form.action;
            });

            updateDecisionState();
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
                modalTitle.textContent = title || 'Ảnh sản phẩm';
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
