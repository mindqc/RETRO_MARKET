@extends('layouts.admin')

@section('title', 'Chi tiết khiếu nại ' . $dispute->dispute_code)
@section('header_title', 'Chi tiết khiếu nại ' . $dispute->dispute_code)

@section('content')
@php
    $currentUser = auth('web')->user();
    $isAdmin = isset($isAdmin) ? (bool) $isAdmin : ($currentUser && $currentUser->isAdmin());
    $canResolveCase = isset($canResolve)
        ? (bool) $canResolve
        : ($currentUser && ($currentUser->isAdmin() || $currentUser->isModerator()));

    $statusVal = $dispute->statusValue();
    $isTerminal = $dispute->isTerminal();
    $isInitialReview = $dispute->isInitialReview();
    $isSellerDisputing = $dispute->isSellerDisputing();
    $verdictCode = strtoupper((string) ($dispute->admin_verdict ?? ''));

    if ($statusVal === 'RESOLVED' && in_array($verdictCode, ['APPROVE_BUYER_REFUND', 'PARTIAL_REFUND'], true)) {
        $statusLabel = 'Đã hoàn tiền';
        $statusColor = 'text-[#148F68]';
    } elseif ($statusVal === 'RESOLVED' && $verdictCode === 'RELEASE_TO_SELLER') {
        $statusLabel = 'Đã từ chối khiếu nại';
        $statusColor = 'text-[#475569]';
    } else {
        $statusLabel = \App\Enums\DisputeStatus::labelFor($statusVal);
        $statusColor = match ($statusVal) {
            'OPEN', 'SELLER_DISPUTING' => 'text-rose-600',
            'NEED_MORE_INFO', 'NEED_MORE_EVIDENCE', 'PARTIAL_OFFERED', 'WAITING_FOR_RETURN' => 'text-amber-700',
            'UNDER_REVIEW', 'RETURN_APPROVED', 'RETURNING', 'RETURN_DELIVERED' => 'text-blue-700',
            'INSTANT_REFUNDED', 'REFUNDED', 'COMPENSATED' => 'text-[#148F68]',
            'REJECTED', 'CANCELLED', 'CLOSED', 'RESOLVED' => 'text-[#475569]',
            default => 'text-[#64748B]',
        };
    }

    $reasonLabel = match($dispute->reason_category) {
        'ITEM_NOT_AS_DESCRIBED' => 'Hàng không đúng mô tả',
        'DAMAGED_DEFECTIVE' => 'Sản phẩm bị lỗi / hư hỏng',
        'MISSING_WRONG_SIZE' => 'Thiếu hàng / sai kích cỡ',
        'COUNTERFEIT_FAKE' => 'Nghi vấn hàng giả / nhái',
        'DAMAGED_IN_TRANSIT' => 'Hư hỏng trong quá trình vận chuyển',
        'ITEM_NOT_RECEIVED' => 'Chưa nhận được hàng',
        'DEFECT_NOT_DISCLOSED' => 'Có lỗi chưa khai báo',
        'COUNTERFEIT_SUSPECTED' => 'Nghi vấn hàng giả',
        'PARCEL_EMPTY_OR_WRONG' => 'Giao sai hoặc thiếu hàng',
        'OTHER' => 'Lý do khác',
        default => $dispute->reason_category,
    };

    $firstItem = $dispute->order?->items?->first();
    $productName = $orderSummary['product_name']
        ?? $firstItem?->product_title_snapshot
        ?? $firstItem?->product?->title
        ?? 'Chưa xác định';
    $productImage = $firstItem?->primary_image_snapshot
        ?? $orderSummary['product_image']
        ?? $firstItem?->product?->primaryImage?->image_url
        ?? null;
    if (is_string($productImage) && $productImage !== '' && !preg_match('#^(https?://|/)#i', $productImage)) {
        $productImage = '/storage/' . ltrim($productImage, '/');
    }

    $rawCondition = $firstItem?->condition_snapshot ?? $firstItem?->product?->condition?->value ?? '';
    $conditionLabel = match(strtoupper((string) $rawCondition)) {
        'BRAND_NEW', 'NEW' => 'Mới nguyên',
        'LIKE_NEW' => 'Như mới',
        'GOOD' => 'Còn tốt',
        'FAIR' => 'Khá',
        'VINTAGE_WORN' => 'Nhuốm màu cổ điển',
        default => $firstItem?->product?->condition?->label() ?? ($rawCondition ?: 'Chưa rõ'),
    };

    $productPrice = (float) ($orderSummary['product_price'] ?? $dispute->order?->item_subtotal ?? 0);
    $protectionFee = (float) ($orderSummary['protection_fee'] ?? $dispute->order?->buyer_protection_fee ?? 0);
    $totalAmount = (float) ($orderSummary['total_amount'] ?? $dispute->order?->total_amount ?? 0);
    $orderedAt = $orderSummary['ordered_at']
        ?? ($dispute->order?->created_at ? $dispute->order->created_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') : '—');

    $resolvedAssignedStaff = $assignedStaff ?? $dispute->assignedSupport ?? $dispute->resolvedByAdmin;
    $assignedStaffName = $resolvedAssignedStaff?->display_name
        ?? $resolvedAssignedStaff?->full_name
        ?? 'Chưa phân công';

    $shipmentRawStatus = $dispute->order?->shipment?->status;
    $shipmentStatusValue = $shipmentRawStatus instanceof \BackedEnum ? (string) $shipmentRawStatus->value : (string) $shipmentRawStatus;
    $shipmentStatusLabel = match(strtoupper($shipmentStatusValue)) {
        'PENDING' => 'Chờ lấy hàng',
        'PREPARING', 'PACKING' => 'Đang chuẩn bị hàng',
        'PICKED_UP' => 'Đã lấy hàng',
        'IN_TRANSIT', 'SHIPPING' => 'Đang giao hàng',
        'DELIVERED' => 'Đã giao hàng',
        'FAILED', 'RETURNED' => 'Hoàn trả hàng',
        'CANCELLED' => 'Đã hủy',
        default => $shipmentStatusValue ?: 'Chưa cập nhật',
    };

    $availableStaff = collect($staffMembers ?? []);

    $resolvedVideoUrl = trim((string) ($unboxingVideoUrl ?? $dispute->video_url ?? ''));
    if ($resolvedVideoUrl !== '' && preg_match('#^(javascript|data|vbscript):#i', $resolvedVideoUrl)) {
        $resolvedVideoUrl = '';
    } elseif ($resolvedVideoUrl !== '' && !preg_match('#^(https?://|/)#i', $resolvedVideoUrl)) {
        $resolvedVideoUrl = '/storage/' . ltrim($resolvedVideoUrl, '/');
    }

    $resolvedCounterVideoUrl = trim((string) ($sellerCounterVideoUrl ?? $dispute->seller_counter_video_url ?? ''));
    if ($resolvedCounterVideoUrl !== '' && preg_match('#^(javascript|data|vbscript):#i', $resolvedCounterVideoUrl)) {
        $resolvedCounterVideoUrl = '';
    } elseif ($resolvedCounterVideoUrl !== '' && !preg_match('#^(https?://|/)#i', $resolvedCounterVideoUrl)) {
        $resolvedCounterVideoUrl = '/storage/' . ltrim($resolvedCounterVideoUrl, '/');
    }

    $evidenceTargetLabel = match (strtoupper((string) ($dispute->evidence_requested_from ?? ''))) {
        'BUYER' => 'Người mua',
        'SELLER' => 'Người bán',
        'BOTH' => 'Cả Người mua và Người bán',
        default => null,
    };

    $hasWorkflowMeta = $evidenceTargetLabel !== null
        || $dispute->seller_offer_amount !== null
        || filled($dispute->return_tracking_code)
        || $dispute->return_deadline_at !== null
        || $dispute->return_shipped_at !== null
        || $dispute->return_delivered_at !== null
        || $dispute->seller_dispute_deadline_at !== null;
@endphp

<div class="space-y-6">
    <!-- Điều hướng & trạng thái -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A]">Tổng quan</a>
                <span>&rsaquo;</span>
                <a href="{{ route('admin.disputes.index') }}" class="hover:text-[#0F172A]">Tranh chấp &amp; Khiếu nại</a>
                <span>&rsaquo;</span>
                <span class="text-[#0F172A] font-medium font-mono">{{ $dispute->dispute_code }}</span>
            </nav>
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold text-[#0F172A]">Hồ sơ khiếu nại {{ $dispute->dispute_code }}</h1>
                <span class="text-sm font-semibold {{ $statusColor }}">
                    &middot; {{ $statusLabel }}
                </span>
            </div>
        </div>
        <div>
            <a href="{{ route('admin.disputes.index') }}"
               class="inline-flex items-center px-3.5 py-2 text-xs font-semibold rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] hover:bg-[#F8FAFC] transition-colors">
                &larr; Quay lại danh sách
            </a>
        </div>
    </div>

    <!-- Thông báo trạng thái dòng tiền / khiếu nại ngược -->
    @if($isSellerDisputing)
        <div class="bg-amber-50 border border-amber-300 rounded-xl p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-start gap-3">
                <span class="w-9 h-9 rounded-lg bg-amber-600 text-white flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/>
                    </svg>
                </span>
                <div>
                    <p class="text-sm font-bold text-[#0F172A]">
                        Người bán đã gửi Khiếu nại ngược — Cần Admin ra phán quyết cuối cùng
                    </p>
                    <p class="text-xs text-[#64748B] mt-0.5">
                        Giá trị hàng hóa: <span class="font-mono font-semibold text-[#0F172A] tabular-nums">{{ number_format($productPrice, 0, ',', '.') }} đ</span> &middot; Vui lòng kiểm tra video bằng chứng của Shop bên dưới để quyết định đền bù cho Shop hay giữ nguyên hoàn tiền cho Người mua.
                    </p>
                </div>
            </div>
        </div>
    @elseif(!$isTerminal)
        <div class="bg-rose-50 border border-rose-200 rounded-xl p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-start gap-3">
                <span class="w-9 h-9 rounded-lg bg-rose-600 text-white flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                    </svg>
                </span>
                <div>
                    <p class="text-sm font-bold text-[#0F172A]">
                        Giá trị hàng hóa liên quan: <span class="font-mono text-rose-700 tabular-nums">{{ number_format($productPrice, 0, ',', '.') }} đ</span>
                    </p>
                    <p class="text-xs text-[#64748B] mt-0.5">
                        Tổng đơn thanh toán: <span class="font-mono tabular-nums">{{ number_format($totalAmount, 0, ',', '.') }} đ</span> &middot; Trạng thái hiện tại: <strong class="{{ $statusColor }}">{{ $statusLabel }}</strong>.
                    </p>
                </div>
            </div>
        </div>
    @endif

    <!-- Bố cục 2 cột -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Cột trái: Đơn hàng liên quan & Hồ sơ -->
        <div class="space-y-6">
            <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] text-sm space-y-4">
                <div class="flex items-center justify-between border-b border-[#E2E8F0] pb-3">
                    <span class="text-xs font-semibold text-[#64748B]">Đơn hàng liên quan &amp; Hồ sơ</span>
                    @if($dispute->order)
                        <a href="{{ route('admin.orders.show', $dispute->order_id) }}" class="font-mono text-xs font-bold text-[#148F68] hover:underline">
                            #{{ $dispute->order->order_code }}
                        </a>
                    @endif
                </div>

                <!-- Sản phẩm liên quan -->
                <div class="flex items-center gap-3 p-3 rounded-lg bg-[#F8FAFC] border border-[#E2E8F0]">
                    <div class="w-14 h-14 rounded-lg border border-[#E2E8F0] overflow-hidden bg-white shrink-0">
                        @if($productImage)
                            <img src="{{ $productImage }}" alt="{{ $productName }}" class="w-full h-full object-cover">
                        @else
                            <div class="w-full h-full flex items-center justify-center text-[10px] text-[#94A3B8]">Trống</div>
                        @endif
                    </div>
                    <div class="min-w-0">
                        <span class="text-[11px] text-[#64748B] block">Tên sản phẩm</span>
                        <p class="font-semibold text-xs text-[#0F172A] leading-snug line-clamp-2">{{ $productName }}</p>
                        <p class="text-xs text-[#64748B] mt-0.5">Tình trạng: <span class="font-medium text-[#0F172A]">{{ $conditionLabel }}</span></p>
                    </div>
                </div>

                <!-- Thông tin tài chính & ngày mua -->
                <div class="space-y-2 text-xs pt-1">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[#64748B]">Ngày mua</span>
                        <span class="font-mono font-medium text-[#0F172A] tabular-nums">{{ $orderedAt }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[#64748B]">Giá sản phẩm</span>
                        <span class="font-mono font-semibold text-[#0F172A] tabular-nums">{{ number_format($productPrice, 0, ',', '.') }} đ</span>
                    </div>
                    @if($protectionFee > 0)
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[#64748B]">Phí bảo vệ người mua</span>
                            <span class="font-mono font-medium text-[#0F172A] tabular-nums">{{ number_format($protectionFee, 0, ',', '.') }} đ</span>
                        </div>
                    @endif
                    <div class="flex items-center justify-between gap-2 pt-2 border-t border-[#E2E8F0]">
                        <span class="font-semibold text-[#0F172A]">Tổng thanh toán</span>
                        <span class="font-mono font-bold text-sm text-[#148F68] tabular-nums">{{ number_format($totalAmount, 0, ',', '.') }} đ</span>
                    </div>
                </div>

                <!-- Nhân viên phụ trách xử lý -->
                <div class="pt-3 border-t border-[#E2E8F0] space-y-2">
                    <span class="text-xs text-[#64748B] block">Nhân viên phụ trách xử lý</span>
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-semibold text-xs text-[#0F172A]">{{ $assignedStaffName }}</span>
                        @if($resolvedAssignedStaff?->email)
                            <span class="text-[11px] text-[#64748B] truncate">{{ $resolvedAssignedStaff->email }}</span>
                        @endif
                    </div>

                    @if($isAdmin && !$isTerminal && $availableStaff->isNotEmpty())
                        <form method="POST" action="{{ route('admin.disputes.assign', $dispute->id) }}" class="pt-1 flex items-center gap-2">
                            @csrf
                            <select
                                name="assigned_support_id"
                                required
                                class="flex-1 min-w-0 py-1.5 px-2.5 text-xs rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]"
                            >
                                <option value="" disabled {{ $resolvedAssignedStaff ? '' : 'selected' }}>Chọn người phụ trách...</option>
                                @foreach($availableStaff as $staff)
                                    <option value="{{ $staff->id }}" {{ (string) ($resolvedAssignedStaff?->id ?? '') === (string) $staff->id ? 'selected' : '' }}>
                                        {{ $staff->display_name ?? $staff->email }}
                                    </option>
                                @endforeach
                            </select>
                            <button
                                type="submit"
                                class="shrink-0 px-3 py-1.5 text-xs font-semibold rounded-lg bg-[#148F68] text-white hover:bg-[#0F7655] transition-colors cursor-pointer"
                                style="background-color: #148F68; color: #ffffff; border: none; border-radius: 8px; font-weight: 600; cursor: pointer;"
                            >
                                Đổi
                            </button>
                        </form>
                    @endif
                </div>

                <div class="pt-3 border-t border-[#E2E8F0]">
                    <span class="text-xs text-[#64748B]">Lý do khiếu nại</span>
                    <p class="font-semibold text-xs text-[#0F172A] mt-0.5">{{ $reasonLabel }}</p>
                </div>

                <div>
                    <span class="text-xs text-[#64748B]">Nội dung người mua trình bày</span>
                    <p class="text-xs text-[#0F172A] bg-[#F8FAFC] p-3 rounded-lg mt-1.5 border border-[#E2E8F0] leading-relaxed">
                        {{ $dispute->buyer_description ?? $dispute->description }}
                    </p>
                </div>
            </div>

            <!-- Thông tin quy trình Trả hàng / Hoàn tiền (nếu có phát sinh mốc thời hạn / đề xuất / mã hoàn) -->
            @if($hasWorkflowMeta)
                <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] text-xs space-y-3">
                    <span class="font-semibold text-[#0F172A] text-sm block border-b border-[#E2E8F0] pb-2">
                        Tiến trình Trả hàng &amp; Hoàn tiền
                    </span>

                    @if($evidenceTargetLabel)
                        <div class="p-3 rounded-lg bg-amber-50 border border-amber-200 space-y-1">
                            <p class="font-semibold text-amber-800">Đang yêu cầu bổ sung chứng cứ từ: {{ $evidenceTargetLabel }}</p>
                            @if(filled($dispute->evidence_request_note))
                                <p class="text-[#0F172A] whitespace-pre-line">{{ $dispute->evidence_request_note }}</p>
                            @endif
                        </div>
                    @endif

                    @if($dispute->seller_offer_amount !== null)
                        <div class="p-3 rounded-lg bg-blue-50 border border-blue-200 space-y-1">
                            <p class="font-semibold text-blue-800">
                                Shop đề xuất hoàn một phần: <span class="font-mono">{{ number_format((float) $dispute->seller_offer_amount, 0, ',', '.') }} đ</span>
                            </p>
                            @if(filled($dispute->seller_offer_note))
                                <p class="text-[#0F172A] whitespace-pre-line">{{ $dispute->seller_offer_note }}</p>
                            @endif
                        </div>
                    @endif

                    @if(filled($dispute->return_tracking_code))
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[#64748B]">Mã vận đơn hàng hoàn</span>
                            <span class="font-mono font-bold text-[#148F68]">{{ $dispute->return_tracking_code }}</span>
                        </div>
                    @endif

                    @if($dispute->return_deadline_at)
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[#64748B]">Hạn gửi hàng hoàn (6 ngày)</span>
                            <span class="font-mono font-semibold text-[#0F172A] tabular-nums">
                                {{ $dispute->return_deadline_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}
                            </span>
                        </div>
                    @endif

                    @if($dispute->return_shipped_at)
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[#64748B]">Người mua gửi trả lúc</span>
                            <span class="font-mono font-medium text-[#0F172A] tabular-nums">
                                {{ $dispute->return_shipped_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}
                            </span>
                        </div>
                    @endif

                    @if($dispute->return_delivered_at)
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[#64748B]">Hàng hoàn tới Shop lúc</span>
                            <span class="font-mono font-medium text-[#0F172A] tabular-nums">
                                {{ $dispute->return_delivered_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}
                            </span>
                        </div>
                    @endif

                    @if($dispute->seller_dispute_deadline_at)
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[#64748B]">Hạn Shop khiếu nại ngược (2 ngày)</span>
                            <span class="font-mono font-semibold text-amber-700 tabular-nums">
                                {{ $dispute->seller_dispute_deadline_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}
                            </span>
                        </div>
                    @endif
                </div>
            @endif

            <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] text-xs space-y-4">
                <div>
                    <span class="font-semibold text-[#64748B] block mb-1">Người khiếu nại</span>
                    <p class="font-bold text-sm text-[#0F172A]">{{ $dispute->buyer?->display_name ?? $dispute->buyer?->full_name ?? 'Chưa rõ' }}</p>
                    <p class="text-[#64748B] mt-0.5">{{ $dispute->buyer?->email ?? '' }}</p>
                    <p class="text-[#64748B]">SĐT: {{ $dispute->buyer?->phone_number ?? $dispute->buyer?->phone ?? 'Chưa cập nhật' }}</p>
                </div>
                <div class="pt-3.5 border-t border-[#E2E8F0]">
                    <span class="font-semibold text-[#64748B] block mb-1">Người bán</span>
                    <p class="font-bold text-sm text-[#0F172A]">{{ $dispute->seller?->display_name ?? $dispute->seller?->full_name ?? 'Chưa rõ' }}</p>
                    <p class="text-[#64748B] mt-0.5">{{ $dispute->seller?->email ?? '' }}</p>
                    <p class="text-[#64748B]">SĐT: {{ $dispute->seller?->phone_number ?? $dispute->seller?->phone ?? 'Chưa cập nhật' }}</p>
                    @if($dispute->seller?->sellerProfile)
                        <p class="text-[#64748B] mt-1.5">
                            Tiền đang tạm giữ: <strong class="font-mono text-[#0F172A] tabular-nums">{{ number_format((float) $dispute->seller->sellerProfile->escrow_held_balance, 0, ',', '.') }} đ</strong>
                        </p>
                    @endif
                </div>
            </div>

            @if($dispute->order?->shipment)
                <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] text-xs space-y-1.5">
                    <span class="font-semibold text-[#64748B] block">Vận đơn giao hàng</span>
                    <p class="font-bold text-sm text-[#0F172A]">{{ $dispute->order->shipment->carrier_name }}</p>
                    <p class="font-mono text-[#148F68] font-semibold">{{ $dispute->order->shipment->tracking_code }}</p>
                    <p class="text-[#64748B]">
                        Trạng thái: <span class="font-semibold text-[#0F172A]">{{ $shipmentStatusLabel }}</span>
                    </p>
                </div>
            @endif
        </div>

        <!-- Cột phải: Video mở hàng + Hồ sơ Khiếu nại ngược của Shop + Bằng chứng & Trao đổi + Quyết định xử lý -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Hồ sơ Khiếu nại ngược từ Người bán (hiển thị nổi bật khi SELLER_DISPUTING hoặc có video/lý do phản hồi ngược) -->
            @if($isSellerDisputing || filled($dispute->seller_counter_reason) || $resolvedCounterVideoUrl !== '')
                <div class="bg-white rounded-xl border-2 {{ $isSellerDisputing ? 'border-amber-400' : 'border-[#E2E8F0]' }} overflow-hidden">
                    <div class="px-5 py-4 border-b border-[#E2E8F0] {{ $isSellerDisputing ? 'bg-amber-50' : 'bg-[#F8FAFC]' }} flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <h3 class="text-sm font-bold text-[#0F172A]">Hồ sơ Khiếu nại ngược từ Người bán</h3>
                            @if($isSellerDisputing)
                                <span class="inline-flex items-center px-2 py-0.5 rounded bg-amber-100 border border-amber-300 text-[11px] font-semibold text-amber-800">
                                    Chờ Admin phán quyết cuối
                                </span>
                            @endif
                        </div>
                        @if($resolvedCounterVideoUrl !== '')
                            <a href="{{ $resolvedCounterVideoUrl }}"
                               target="_blank"
                               rel="noopener noreferrer"
                               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-[#E2E8F0] bg-white hover:bg-[#F8FAFC] hover:border-[#148F68] text-xs font-semibold text-[#0F172A] hover:text-[#148F68] transition-colors">
                                Mở video ở tab mới
                            </a>
                        @endif
                    </div>
                    <div class="p-5 space-y-4">
                        @if(filled($dispute->seller_counter_reason))
                            <div>
                                <span class="text-xs font-semibold text-[#64748B] block mb-1">Lý do khiếu nại ngược của Shop</span>
                                <p class="text-xs text-[#0F172A] bg-[#F8FAFC] p-3.5 rounded-lg border border-[#E2E8F0] leading-relaxed whitespace-pre-line">
                                    {{ $dispute->seller_counter_reason }}
                                </p>
                            </div>
                        @endif

                        @if($resolvedCounterVideoUrl !== '')
                            <div>
                                <span class="text-xs font-semibold text-[#64748B] block mb-1.5">Video bằng chứng của Shop (đóng gói / khui hàng hoàn)</span>
                                <video controls
                                       preload="metadata"
                                       playsinline
                                       class="w-full max-h-[440px] rounded-lg bg-black border border-[#E2E8F0]">
                                    <source src="{{ $resolvedCounterVideoUrl }}">
                                    Trình duyệt của bạn không hỗ trợ phát video trực tiếp. Vui lòng nhấn "Mở video ở tab mới" để xem.
                                </video>
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            <!-- Khối xem Video mở hàng của Người mua (HTML5 Video Player) -->
            <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
                <div class="px-5 py-4 border-b border-[#E2E8F0] bg-[#F8FAFC] flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <h3 class="text-sm font-bold text-[#0F172A]">Video mở hàng (Unbox) của Người mua</h3>
                        @if($resolvedVideoUrl !== '')
                            <span class="inline-flex items-center px-2 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-[11px] font-semibold text-[#148F68]">
                                Có video bằng chứng
                            </span>
                        @endif
                    </div>
                    @if($resolvedVideoUrl !== '')
                        <a href="{{ $resolvedVideoUrl }}"
                           target="_blank"
                           rel="noopener noreferrer"
                           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-[#E2E8F0] bg-white hover:bg-[#F8FAFC] hover:border-[#148F68] text-xs font-semibold text-[#0F172A] hover:text-[#148F68] transition-colors">
                            Mở video ở tab mới
                        </a>
                    @endif
                </div>
                <div class="p-5">
                    @if($resolvedVideoUrl !== '')
                        <video controls
                               preload="metadata"
                               playsinline
                               class="w-full max-h-[440px] rounded-lg bg-black border border-[#E2E8F0]">
                            <source src="{{ $resolvedVideoUrl }}">
                            Trình duyệt của bạn không hỗ trợ phát video trực tiếp. Vui lòng nhấn "Mở video ở tab mới" để xem.
                        </video>
                    @else
                        <div class="rounded-lg border border-dashed border-[#CBD5E1] bg-[#F8FAFC] p-6 text-center text-xs text-[#64748B]">
                            Người mua chưa đính kèm video mở hàng cho khiếu nại này.
                        </div>
                    @endif
                </div>
            </div>

            <!-- Card duy nhất: Bằng chứng & Trao đổi + Yêu cầu bổ sung chứng cứ -->
            <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
                <div class="px-5 py-4 border-b border-[#E2E8F0] bg-[#F8FAFC] flex items-center justify-between">
                    <h3 class="text-sm font-bold text-[#0F172A]">Bằng chứng hình ảnh &amp; Lịch sử trao đổi</h3>
                    <span class="text-xs text-[#64748B]">{{ $dispute->evidences->count() }} mục</span>
                </div>

                <!-- Phần trên: Danh sách trao đổi & bằng chứng -->
                <div class="p-5 space-y-4">
                    @forelse($dispute->evidences as $evidence)
                        @php
                            $cardBg = match($evidence->evidence_type) {
                                'STAFF_REQUEST_NOTE' => 'bg-blue-50/50 border-blue-200',
                                'SELLER_RETURN_COUNTER', 'SELLER_COUNTER_PROOF' => 'bg-amber-50/60 border-amber-200',
                                default => 'bg-[#F8FAFC] border-[#E2E8F0]',
                            };

                            $roleLabel = match($evidence->evidence_type) {
                                'BUYER_PROOF', 'BUYER_EVIDENCE' => 'Người mua',
                                'BUYER_ADDITIONAL_EVIDENCE' => 'Người mua bổ sung chứng cứ',
                                'BUYER_RETURN_SHIPPED' => 'Người mua gửi hàng hoàn',
                                'SELLER_ADDITIONAL_EVIDENCE' => 'Người bán bổ sung chứng cứ',
                                'SELLER_PARTIAL_OFFER' => 'Người bán đề xuất hoàn một phần',
                                'SELLER_COUNTER_PROOF', 'SELLER_RESPONSE' => 'Người bán phản hồi',
                                'SELLER_RETURN_COUNTER' => 'Shop khiếu nại ngược hàng hoàn',
                                'STAFF_REQUEST_NOTE' => 'Nhân viên hỗ trợ / Admin',
                                default => match(strtoupper((string) ($evidence->uploader_role ?? ''))) {
                                    'BUYER' => 'Người mua',
                                    'SELLER' => 'Người bán phản hồi',
                                    'ADMIN', 'MODERATOR', 'SUPPORT', 'STAFF' => 'Nhân viên hỗ trợ / Admin',
                                    default => 'Bên liên quan',
                                },
                            };

                            $evidenceUrl = trim((string) ($evidence->file_url ?? $evidence->image_url ?? $evidence->media_url ?? ''));
                            if ($evidenceUrl !== '' && preg_match('#^(javascript|data|vbscript):#i', $evidenceUrl)) {
                                $evidenceUrl = '';
                            } elseif ($evidenceUrl !== '' && !preg_match('#^(https?://|/)#i', $evidenceUrl)) {
                                $evidenceUrl = '/storage/' . ltrim($evidenceUrl, '/');
                            }
                            $isVideoEvidence = $evidenceUrl !== '' && preg_match('/\.(mp4|mov|webm|m4v)(\?|$)/i', $evidenceUrl);
                            $uploaderName = $evidence->uploader?->display_name ?? $evidence->uploader?->full_name ?? 'Chưa rõ';
                        @endphp

                        <div class="p-4 rounded-lg border {{ $cardBg }} text-xs space-y-3">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="font-bold text-[#0F172A]">{{ $roleLabel }}</span>
                                    <span class="text-[#64748B]">&middot; {{ $uploaderName }}</span>
                                </div>
                                <span class="font-mono text-[#64748B] tabular-nums">
                                    {{ $evidence->created_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}
                                </span>
                            </div>

                            @if(filled($evidence->message_note))
                                <p class="text-[#0F172A] leading-relaxed whitespace-pre-line">
                                    {{ $evidence->message_note }}
                                </p>
                            @endif

                            @if($evidenceUrl !== '')
                                @if($isVideoEvidence)
                                    <div class="pt-1 space-y-2">
                                        <video controls
                                               preload="metadata"
                                               playsinline
                                               class="w-full max-w-lg max-h-64 rounded-lg bg-black border border-[#E2E8F0]">
                                            <source src="{{ $evidenceUrl }}">
                                            Trình duyệt không hỗ trợ phát video.
                                        </video>
                                        <div>
                                            <a href="{{ $evidenceUrl }}"
                                               download
                                               target="_blank"
                                               rel="noopener noreferrer"
                                               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-[#E2E8F0] bg-white hover:bg-[#F8FAFC] hover:border-[#148F68] text-xs font-semibold text-[#0F172A] hover:text-[#148F68] transition-colors">
                                                Tải video xuống
                                            </a>
                                        </div>
                                    </div>
                                @else
                                    <div class="pt-1 flex flex-col sm:flex-row sm:items-end gap-3">
                                        <button type="button"
                                                class="open-evidence-lightbox group relative block w-44 h-32 rounded-lg overflow-hidden border border-[#E2E8F0] bg-white shrink-0 cursor-zoom-in focus:outline-hidden focus:ring-2 focus:ring-[#148F68]"
                                                data-image="{{ $evidenceUrl }}"
                                                data-caption="{{ $roleLabel }} - {{ $uploaderName }}">
                                            <img src="{{ $evidenceUrl }}"
                                                 alt="Ảnh bằng chứng {{ $roleLabel }}"
                                                 class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-200">
                                            <span class="absolute bottom-1.5 right-1.5 px-2 py-0.5 rounded bg-slate-900/70 text-white text-[10px] font-medium">
                                                Xem ảnh lớn
                                            </span>
                                        </button>

                                        <div class="flex items-center gap-2">
                                            <a href="{{ $evidenceUrl }}"
                                               download
                                               target="_blank"
                                               rel="noopener noreferrer"
                                               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-[#E2E8F0] bg-white hover:bg-[#F8FAFC] hover:border-[#148F68] text-xs font-semibold text-[#0F172A] hover:text-[#148F68] transition-colors">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                                                </svg>
                                                Tải ảnh xuống
                                            </a>
                                        </div>
                                    </div>
                                @endif
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-[#64748B] py-6 text-center">Chưa có ảnh bằng chứng hoặc trao đổi bổ sung.</p>
                    @endforelse
                </div>

                <!-- Phần dưới: Khung yêu cầu bổ sung chứng cứ (chọn Người mua / Người bán / Cả hai + gửi thông báo thật) -->
                @if(!$isTerminal)
                    <div class="border-t border-[#E2E8F0] bg-[#F8FAFC]/60 p-5 space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-1">
                            <h4 class="text-sm font-bold text-[#0F172A]">Yêu cầu bổ sung chứng cứ</h4>
                            <span class="text-[11px] text-[#64748B]">Gửi thông báo trực tiếp tới app của bên được chọn</span>
                        </div>

                        <form method="POST" action="{{ route('admin.disputes.request_info', $dispute->id) }}" class="space-y-3">
                            @csrf
                            <div>
                                <label class="block text-xs font-semibold text-[#0F172A] mb-1.5">
                                    Đối tượng cần bổ sung chứng cứ <span class="text-rose-600">*</span>
                                </label>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                    @php
                                        $oldTarget = strtoupper((string) old('evidence_requested_from', 'BUYER'));
                                    @endphp
                                    <label class="flex items-center gap-2 px-3 py-2 rounded-lg border border-[#E2E8F0] bg-white text-xs font-medium text-[#0F172A] cursor-pointer hover:border-[#148F68]">
                                        <input type="radio" name="evidence_requested_from" value="BUYER" {{ $oldTarget === 'BUYER' ? 'checked' : '' }} class="text-[#148F68] focus:ring-[#148F68]">
                                        <span>Người mua</span>
                                    </label>
                                    <label class="flex items-center gap-2 px-3 py-2 rounded-lg border border-[#E2E8F0] bg-white text-xs font-medium text-[#0F172A] cursor-pointer hover:border-[#148F68]">
                                        <input type="radio" name="evidence_requested_from" value="SELLER" {{ $oldTarget === 'SELLER' ? 'checked' : '' }} class="text-[#148F68] focus:ring-[#148F68]">
                                        <span>Người bán</span>
                                    </label>
                                    <label class="flex items-center gap-2 px-3 py-2 rounded-lg border border-[#E2E8F0] bg-white text-xs font-medium text-[#0F172A] cursor-pointer hover:border-[#148F68]">
                                        <input type="radio" name="evidence_requested_from" value="BOTH" {{ $oldTarget === 'BOTH' ? 'checked' : '' }} class="text-[#148F68] focus:ring-[#148F68]">
                                        <span>Cả hai</span>
                                    </label>
                                </div>
                                @error('evidence_requested_from')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <textarea name="message_note"
                                          rows="3"
                                          required
                                          minlength="5"
                                          placeholder="Nhập nội dung cụ thể yêu cầu cung cấp thêm ảnh chụp rõ tem/mác, video mở hàng hoặc video đóng gói..."
                                          class="w-full p-3 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">{{ old('message_note') }}</textarea>
                                @error('message_note')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="flex justify-end">
                                <button type="submit"
                                        class="px-4 py-2 text-xs font-semibold rounded-lg bg-amber-600 text-white hover:bg-amber-700 transition-colors cursor-pointer"
                                        style="background-color: #d97706; color: #ffffff; border: none; padding: 9px 18px; border-radius: 8px; font-weight: 600; cursor: pointer;">
                                    Gửi yêu cầu bổ sung chứng cứ
                                </button>
                            </div>
                        </form>
                    </div>
                @endif
            </div>

            <!-- Khối xử lý khiếu nại theo giai đoạn 4 bước Shopee -->
            @if($isInitialReview)
                @if($canResolveCase)
                    <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
                        <div class="px-5 py-4 border-b border-[#E2E8F0] bg-[#F8FAFC] flex items-center justify-between gap-2">
                            <h3 class="font-bold text-sm text-[#0F172A]">Quyết định xử lý khiếu nại (Giai đoạn 1 &rarr; 2)</h3>
                            <span class="text-xs font-medium text-[#64748B]">Admin &amp; Moderator</span>
                        </div>

                        <form method="POST" action="{{ route('admin.disputes.verdict', $dispute->id) }}" class="p-5 space-y-4 text-sm">
                            @csrf

                            <div>
                                <label for="admin_note" class="block text-xs font-semibold text-[#0F172A] mb-1.5">
                                    Ghi chú xử lý / Kết luận của nhân viên <span class="text-rose-600">*</span>
                                </label>
                                <textarea name="admin_note"
                                          id="admin_note"
                                          rows="4"
                                          required
                                          minlength="5"
                                          placeholder="Ghi rõ căn cứ xác minh qua video mở hàng / ảnh bằng chứng để thông báo cho người mua và người bán..."
                                          class="w-full p-3 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">{{ old('admin_note') }}</textarea>
                                @error('admin_note')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-1">
                                <button type="submit"
                                        name="verdict"
                                        value="INSTANT_REFUND"
                                        onclick="return confirm('Xác nhận HOÀN TIỀN NGAY (Không trả hàng) cho người mua? Hệ thống sẽ thực thi hoàn tiền ngay (trừ Escrow hoặc cấn trừ ví người bán) và mở thời hạn 2 ngày cho Shop khiếu nại ngược.');"
                                        class="px-4 py-3 text-xs font-bold rounded-lg bg-[#148F68] text-white hover:bg-[#0F7655] transition-colors cursor-pointer text-center"
                                        style="background-color: #148F68; color: #ffffff; border: none; padding: 12px 16px; border-radius: 8px; font-weight: 700; cursor: pointer;">
                                    Hoàn tiền ngay<br>
                                    <span class="font-normal opacity-90 text-[11px]">(Không trả hàng)</span>
                                </button>
                                <button type="submit"
                                        name="verdict"
                                        value="APPROVE_RETURN"
                                        onclick="return confirm('Xác nhận DUYỆT TRẢ HÀNG & HOÀN TIỀN? Hệ thống sẽ đặt hạn gửi trả 6 ngày và gửi thông báo để Người bán chọn phương án xử lý.');"
                                        class="px-4 py-3 text-xs font-bold rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors cursor-pointer text-center"
                                        style="background-color: #2563eb; color: #ffffff; border: none; padding: 12px 16px; border-radius: 8px; font-weight: 700; cursor: pointer;">
                                    Duyệt Trả hàng &amp; Hoàn tiền<br>
                                    <span class="font-normal opacity-90 text-[11px]">(Chuyển Shop chọn phương án)</span>
                                </button>
                                <button type="submit"
                                        name="verdict"
                                        value="REJECT_DISPUTE"
                                        onclick="return confirm('Xác nhận TỪ CHỐI khiếu nại? Đơn hàng sẽ được mở khóa tạm giữ và thông báo kết quả cho hai bên.');"
                                        class="px-4 py-3 text-xs font-bold rounded-lg bg-rose-600 text-white hover:bg-rose-700 transition-colors cursor-pointer text-center"
                                        style="background-color: #e11d48; color: #ffffff; border: none; padding: 12px 16px; border-radius: 8px; font-weight: 700; cursor: pointer;">
                                    Từ chối khiếu nại<br>
                                    <span class="font-normal opacity-90 text-[11px]">(Giữ nguyên đơn cho Shop)</span>
                                </button>
                            </div>
                        </form>
                    </div>
                @else
                    <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] text-xs text-[#64748B] space-y-1">
                        <strong class="text-[#0F172A] block text-sm">Quyền hạn xử lý</strong>
                        <p>
                            Tài khoản hiện tại chỉ có quyền xem bằng chứng và gửi yêu cầu bổ sung chứng cứ.
                        </p>
                    </div>
                @endif
            @elseif($isSellerDisputing)
                @if($canResolveCase)
                    <div class="bg-white rounded-xl border-2 border-amber-300 overflow-hidden">
                        <div class="px-5 py-4 border-b border-amber-200 bg-amber-50 flex items-center justify-between gap-2">
                            <h3 class="font-bold text-sm text-[#0F172A]">Phán quyết cuối cùng cho Khiếu nại ngược (Giai đoạn 4)</h3>
                            <span class="text-xs font-semibold text-amber-800">Admin &amp; Moderator</span>
                        </div>

                        <form method="POST" action="{{ route('admin.disputes.counter_verdict', $dispute->id) }}" class="p-5 space-y-4 text-sm">
                            @csrf

                            <div>
                                <label for="counter_admin_note" class="block text-xs font-semibold text-[#0F172A] mb-1.5">
                                    Ghi chú phán quyết cuối cùng <span class="text-rose-600">*</span>
                                </label>
                                <textarea name="admin_note"
                                          id="counter_admin_note"
                                          rows="4"
                                          required
                                          minlength="5"
                                          placeholder="Nêu rõ kết quả đối chiếu video của Người mua và video đóng gói / khui hàng hoàn của Shop..."
                                          class="w-full p-3 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500">{{ old('admin_note') }}</textarea>
                                @error('admin_note')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="pt-1 flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                                <button type="submit"
                                        name="verdict"
                                        value="COMPENSATE_SELLER"
                                        onclick="return confirm('Xác nhận CHẤP NHẬN ĐỀN BÙ CHO SHOP? Hệ thống sẽ ghi có tiền đền bù vào ví khả dụng của Người bán và chuyển hồ sơ sang Đã đền bù cho Shop.');"
                                        class="flex-1 px-5 py-3 text-xs font-bold rounded-lg bg-[#148F68] text-white hover:bg-[#0F7655] transition-colors cursor-pointer text-center"
                                        style="background-color: #148F68; color: #ffffff; border: none; padding: 12px 20px; border-radius: 8px; font-weight: 700; cursor: pointer;">
                                    Chấp nhận đền bù cho Shop
                                </button>
                                <button type="submit"
                                        name="verdict"
                                        value="KEEP_BUYER_REFUND"
                                        onclick="return confirm('Xác nhận GIỮ NGUYÊN HOÀN TIỀN CHO NGƯỜI MUA? Hồ sơ khiếu nại sẽ được đóng lại (CLOSED) và gửi thông báo cho hai bên.');"
                                        class="flex-1 px-5 py-3 text-xs font-bold rounded-lg bg-rose-600 text-white hover:bg-rose-700 transition-colors cursor-pointer text-center"
                                        style="background-color: #e11d48; color: #ffffff; border: none; padding: 12px 20px; border-radius: 8px; font-weight: 700; cursor: pointer;">
                                    Giữ nguyên hoàn tiền cho Người mua
                                </button>
                            </div>
                        </form>
                    </div>
                @endif
            @elseif(!$isTerminal)
                @php
                    $waitingDescription = match ($statusVal) {
                        'RETURN_APPROVED' => 'Đã duyệt Trả hàng & Hoàn tiền. Hệ thống đang chờ Người bán chọn phương án (Đồng ý nhận hàng hoàn / Đề xuất hoàn tiền một phần / Hoàn toàn bộ không cần trả hàng).',
                        'PARTIAL_OFFERED' => 'Người bán đã đề xuất hoàn tiền một phần. Đang chờ Người mua chấp nhận hoặc từ chối trên ứng dụng.',
                        'WAITING_FOR_RETURN' => 'Đang chờ Người mua gửi trả hàng trong thời hạn 6 ngày. Nếu quá hạn chưa gửi, hệ thống sẽ tự động hủy yêu cầu trả hàng.',
                        'RETURNING' => 'Người mua đã gửi hàng hoàn về cho Shop. Đang chờ Người bán xác nhận nhận hàng hoặc gửi khiếu nại ngược kèm video khui hàng.',
                        'RETURN_DELIVERED' => 'Kiện hàng hoàn đã tới tay Người bán. Đang chờ Người bán kiểm tra và xác nhận trên ứng dụng.',
                        'INSTANT_REFUNDED' => 'Đã hoàn tiền ngay (không trả hàng) cho Người mua. Người bán có quyền gửi khiếu nại ngược kèm video đóng gói trong vòng 2 ngày kể từ thời điểm hoàn tiền.',
                        default => 'Hồ sơ đang trong quá trình xử lý giữa Người mua và Người bán.',
                    };
                @endphp
                <div class="bg-blue-50 border border-blue-200 rounded-xl p-5 text-xs space-y-2">
                    <div class="flex items-center justify-between">
                        <h3 class="font-bold text-sm text-blue-900">Đang chờ thao tác từ Người mua / Người bán</h3>
                        <span class="font-semibold text-blue-700">{{ $statusLabel }}</span>
                    </div>
                    <p class="text-[#0F172A] leading-relaxed">{{ $waitingDescription }}</p>
                    @if(filled($dispute->resolution_note))
                        <div class="pt-2 border-t border-blue-200">
                            <span class="text-[#64748B] block mb-1">Ghi chú quyết định gần nhất</span>
                            <p class="text-[#0F172A] bg-white p-3 rounded-lg border border-blue-200 whitespace-pre-line">{{ $dispute->resolution_note }}</p>
                        </div>
                    @endif
                </div>
            @else
                @php
                    $isPositiveOutcome = in_array($statusVal, ['REFUNDED', 'COMPENSATED', 'INSTANT_REFUNDED'], true)
                        || in_array($verdictCode, ['APPROVE_BUYER_REFUND', 'PARTIAL_REFUND', 'INSTANT_REFUND', 'COMPENSATE_SELLER', 'SELLER_ACCEPTED_FULL_REFUND', 'BUYER_ACCEPTED_PARTIAL', 'SELLER_CONFIRMED_RETURN'], true);
                    $boxTheme = $isPositiveOutcome
                        ? 'bg-emerald-50 border-emerald-200'
                        : 'bg-slate-50 border-[#CBD5E1]';
                    $dividerTheme = $isPositiveOutcome ? 'border-emerald-200' : 'border-[#CBD5E1]';
                    $titleTheme = $isPositiveOutcome ? 'text-[#0F7655]' : 'text-[#0F172A]';
                    $verdictLabel = match($verdictCode) {
                        'INSTANT_REFUND' => 'Đã hoàn tiền ngay (Không trả hàng)',
                        'APPROVE_RETURN' => 'Đã duyệt Trả hàng & Hoàn tiền',
                        'REJECT_DISPUTE' => 'Đã từ chối khiếu nại',
                        'COMPENSATE_SELLER' => 'Chấp nhận đền bù cho Shop',
                        'KEEP_BUYER_REFUND' => 'Giữ nguyên hoàn tiền cho Người mua',
                        'SELLER_ACCEPTED_FULL_REFUND' => 'Người bán đồng ý hoàn tiền toàn bộ (Không trả hàng)',
                        'BUYER_ACCEPTED_PARTIAL' => 'Hai bên thỏa thuận hoàn tiền một phần',
                        'SELLER_CONFIRMED_RETURN' => 'Người bán xác nhận nhận đủ hàng hoàn & Hoàn tiền',
                        'RETURN_EXPIRED_AUTO_CANCEL' => 'Tự động hủy do quá hạn 6 ngày không gửi hàng hoàn',
                        'APPROVE_BUYER_REFUND' => 'Đã chấp nhận Trả hàng / Hoàn tiền cho người mua',
                        'RELEASE_TO_SELLER' => 'Đã từ chối khiếu nại (Giữ nguyên đơn cho người bán)',
                        'PARTIAL_REFUND' => 'Hoàn tiền một phần cho người mua',
                        default => $statusLabel,
                    };
                @endphp
                <div class="{{ $boxTheme }} rounded-xl border p-5 text-xs space-y-3">
                    <div class="flex items-center justify-between border-b {{ $dividerTheme }} pb-3">
                        <h3 class="font-bold text-sm {{ $titleTheme }}">Khiếu nại đã hoàn tất ({{ $statusLabel }})</h3>
                        <span class="font-mono text-[#64748B] tabular-nums">
                            {{ $dispute->resolved_at ? $dispute->resolved_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') : '—' }}
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <span class="text-[#64748B] block">Kết quả xử lý</span>
                            <p class="font-bold {{ $titleTheme }} text-sm mt-0.5">{{ $verdictLabel }}</p>
                            @if($dispute->partial_refund_to_buyer !== null && (float) $dispute->partial_refund_to_buyer > 0)
                                <p class="text-xs text-[#0F172A] font-mono tabular-nums mt-0.5">
                                    Hoàn người mua: {{ number_format((float) $dispute->partial_refund_to_buyer, 0, ',', '.') }} đ
                                </p>
                            @endif
                        </div>
                        <div>
                            <span class="text-[#64748B] block">Nhân viên xử lý</span>
                            <p class="font-bold text-[#0F172A] mt-0.5">{{ $dispute->resolvedByAdmin?->display_name ?? $dispute->resolvedByAdmin?->full_name ?? 'Hệ thống / Hai bên xác nhận' }}</p>
                            <p class="text-[#64748B]">{{ $dispute->resolvedByAdmin?->email ?? '' }}</p>
                        </div>
                    </div>

                    <div class="pt-3 border-t {{ $dividerTheme }}">
                        <span class="text-[#64748B] block mb-1.5">Ghi chú xử lý / Kết luận</span>
                        <p class="text-[#0F172A] bg-white p-3.5 rounded-lg border {{ $dividerTheme }} leading-relaxed whitespace-pre-line">
                            {{ $dispute->resolution_note ?? 'Không có ghi chú.' }}
                        </p>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>

<!-- Hộp xem ảnh bằng chứng phóng to -->
<div id="evidence-lightbox" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/75 p-4">
    <div class="relative max-w-4xl w-full bg-white rounded-xl overflow-hidden shadow-2xl border border-[#E2E8F0]">
        <div class="px-5 py-3 border-b border-[#E2E8F0] flex items-center justify-between bg-white">
            <span id="evidence-lightbox-caption" class="text-xs font-semibold text-[#0F172A]">Ảnh bằng chứng</span>
            <div class="flex items-center gap-2">
                <a id="evidence-lightbox-download"
                   href="#"
                   download
                   target="_blank"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-[#E2E8F0] bg-white hover:bg-[#F8FAFC] text-xs font-semibold text-[#0F172A]">
                    Tải ảnh xuống
                </a>
                <button type="button"
                        id="close-evidence-lightbox"
                        class="w-8 h-8 inline-flex items-center justify-center rounded-lg text-[#64748B] hover:text-[#0F172A] hover:bg-[#F8FAFC] text-lg leading-none cursor-pointer">
                    &times;
                </button>
            </div>
        </div>
        <div class="p-4 bg-[#F8FAFC] flex items-center justify-center max-h-[80vh]">
            <img id="evidence-lightbox-img" src="" alt="Ảnh bằng chứng phóng to" class="max-h-[72vh] max-w-full object-contain rounded-lg">
        </div>
    </div>
</div>

<script>
    (function () {
        const lightbox = document.getElementById('evidence-lightbox');
        const lightboxImg = document.getElementById('evidence-lightbox-img');
        const lightboxCaption = document.getElementById('evidence-lightbox-caption');
        const lightboxDownload = document.getElementById('evidence-lightbox-download');
        const closeBtn = document.getElementById('close-evidence-lightbox');

        if (!lightbox || !lightboxImg || !lightboxCaption || !lightboxDownload) {
            return;
        }

        const closeLightbox = () => {
            lightbox.classList.add('hidden');
            lightbox.classList.remove('flex');
            lightboxImg.src = '';
        };

        document.querySelectorAll('.open-evidence-lightbox').forEach((trigger) => {
            trigger.addEventListener('click', () => {
                const imgUrl = trigger.dataset.image || '';
                if (!imgUrl) {
                    return;
                }
                lightboxImg.src = imgUrl;
                lightboxCaption.textContent = trigger.dataset.caption || 'Ảnh bằng chứng';
                lightboxDownload.href = imgUrl;
                lightbox.classList.remove('hidden');
                lightbox.classList.add('flex');
            });
        });

        closeBtn?.addEventListener('click', closeLightbox);

        lightbox.addEventListener('click', (event) => {
            if (event.target === lightbox) {
                closeLightbox();
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !lightbox.classList.contains('hidden')) {
                closeLightbox();
            }
        });
    })();
</script>
@endsection
