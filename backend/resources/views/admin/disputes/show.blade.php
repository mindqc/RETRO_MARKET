@extends('layouts.admin')

@section('title', 'Chi tiết khiếu nại ' . $dispute->dispute_code)
@section('header_title', 'Chi tiết khiếu nại ' . $dispute->dispute_code)

@section('content')
@php
    $currentUser = auth('web')->user();
    $isAdmin = $currentUser && $currentUser->isAdmin();
    $st = $dispute->status instanceof \App\Enums\DisputeStatus ? $dispute->status : \App\Enums\DisputeStatus::tryFrom($dispute->status);
    $isResolved = ($st === \App\Enums\DisputeStatus::RESOLVED);
    $statusColor = match($st) {
        \App\Enums\DisputeStatus::OPEN => 'text-rose-600',
        \App\Enums\DisputeStatus::NEED_MORE_INFO => 'text-amber-700',
        \App\Enums\DisputeStatus::RESOLVED => 'text-[#148F68]',
        default => 'text-[#64748B]',
    };
    $reasonLabel = match($dispute->reason_category) {
        'ITEM_NOT_AS_DESCRIBED' => 'Hàng không đúng mô tả',
        'DEFECT_NOT_DISCLOSED' => 'Có lỗi chưa khai báo',
        'COUNTERFEIT_SUSPECTED' => 'Nghi vấn hàng giả',
        'PARCEL_EMPTY_OR_WRONG' => 'Giao sai hoặc thiếu hàng',
        'OTHER' => 'Lý do khác',
        default => $dispute->reason_category,
    };
@endphp

<div class="space-y-6">
    <!-- Breadcrumb & Nav -->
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
                    &middot; {{ $st?->label() ?? $dispute->status }}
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

    <!-- Frozen Funds Notice -->
    <div class="bg-rose-50 border border-rose-200 rounded-xl p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-start gap-3">
            <span class="w-9 h-9 rounded-lg bg-rose-600 text-white flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                </svg>
            </span>
            <div>
                <p class="text-sm font-bold text-[#0F172A]">
                    Tiền hàng đang tạm khóa: <span class="font-mono text-rose-700 tabular-nums">{{ number_format((float) ($dispute->order?->item_subtotal ?? 0)) }} đ</span>
                </p>
                <p class="text-xs text-[#64748B] mt-0.5">
                    Tổng đơn thanh toán: <span class="font-mono tabular-nums">{{ number_format((float) ($dispute->order?->total_amount ?? 0)) }} đ</span> &middot; Tiền sẽ không tự giải ngân cho đến khi có quyết định xử lý.
                </p>
            </div>
        </div>
    </div>

    <!-- Split Workbench -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Left Pane -->
        <div class="space-y-6">
            <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] text-sm space-y-3.5">
                <div class="flex items-center justify-between border-b border-[#E2E8F0] pb-3">
                    <span class="text-xs font-semibold text-[#64748B]">Đơn hàng liên quan</span>
                    @if($dispute->order)
                        <a href="{{ route('admin.orders.show', $dispute->order_id) }}" class="font-mono text-xs font-bold text-[#148F68] hover:underline">
                            #{{ $dispute->order->order_code }}
                        </a>
                    @endif
                </div>

                <div>
                    <span class="text-xs text-[#64748B]">Lý do khiếu nại</span>
                    <p class="font-semibold text-[#0F172A] mt-0.5">{{ $reasonLabel }}</p>
                </div>

                <div>
                    <span class="text-xs text-[#64748B]">Nội dung người mua trình bày</span>
                    <p class="text-xs text-[#0F172A] bg-[#F8FAFC] p-3 rounded-lg mt-1.5 border border-[#E2E8F0] leading-relaxed">
                        {{ $dispute->buyer_description }}
                    </p>
                </div>

                @if($dispute->order?->items?->first())
                    @php $item = $dispute->order->items->first(); @endphp
                    <div class="pt-3 border-t border-[#E2E8F0] flex items-center gap-3">
                        <div class="w-12 h-12 rounded-lg border border-[#E2E8F0] overflow-hidden bg-[#F8FAFC] shrink-0">
                            @if($item->primary_image_snapshot)
                                <img src="{{ $item->primary_image_snapshot }}" alt="{{ $item->product_title_snapshot }}" class="w-full h-full object-cover">
                            @else
                                <div class="w-full h-full flex items-center justify-center text-[10px] text-[#94A3B8]">Trống</div>
                            @endif
                        </div>
                        <div class="min-w-0">
                            <p class="font-medium text-xs text-[#0F172A] truncate">{{ $item->product_title_snapshot }}</p>
                            <p class="text-xs text-[#64748B] mt-0.5">Tình trạng: {{ $item->condition_snapshot }}</p>
                        </div>
                    </div>
                @endif
            </div>

            <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] text-xs space-y-4">
                <div>
                    <span class="font-semibold text-[#64748B] block mb-1">Người khiếu nại</span>
                    <p class="font-bold text-sm text-[#0F172A]">{{ $dispute->buyer->full_name ?? 'Chưa rõ' }}</p>
                    <p class="text-[#64748B] mt-0.5">{{ $dispute->buyer->email ?? '' }}</p>
                    <p class="text-[#64748B]">SĐT: {{ $dispute->buyer->phone_number ?? 'Chưa cập nhật' }}</p>
                </div>
                <div class="pt-3.5 border-t border-[#E2E8F0]">
                    <span class="font-semibold text-[#64748B] block mb-1">Người bán</span>
                    <p class="font-bold text-sm text-[#0F172A]">{{ $dispute->seller->full_name ?? 'Chưa rõ' }}</p>
                    <p class="text-[#64748B] mt-0.5">{{ $dispute->seller->email ?? '' }}</p>
                    <p class="text-[#64748B]">SĐT: {{ $dispute->seller->phone_number ?? 'Chưa cập nhật' }}</p>
                    @if($dispute->seller?->sellerProfile)
                        <p class="text-[#64748B] mt-1.5">
                            Tiền đang tạm giữ: <strong class="font-mono text-[#0F172A] tabular-nums">{{ number_format((float) $dispute->seller->sellerProfile->escrow_held_balance) }} đ</strong>
                        </p>
                    @endif
                </div>
            </div>

            @if($dispute->order?->shipment)
                <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] text-xs space-y-1">
                    <span class="font-semibold text-[#64748B] block">Vận đơn giao hàng</span>
                    <p class="font-bold text-sm text-[#0F172A]">{{ $dispute->order->shipment->carrier_name }}</p>
                    <p class="font-mono text-[#148F68] font-semibold">{{ $dispute->order->shipment->tracking_code }}</p>
                    <p class="text-[#64748B]">Trạng thái: {{ $dispute->order->shipment->status }}</p>
                </div>
            @endif
        </div>

        <!-- Right Pane -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Evidence Timeline -->
            <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
                <div class="px-5 py-4 border-b border-[#E2E8F0] bg-[#F8FAFC] flex items-center justify-between">
                    <h3 class="text-sm font-bold text-[#0F172A]">Bằng chứng &amp; Trao đổi</h3>
                    <span class="text-xs text-[#64748B]">{{ $dispute->evidences->count() }} mục</span>
                </div>

                <div class="p-5 space-y-4">
                    @forelse($dispute->evidences as $evidence)
                        @php
                            $cardBg = match($evidence->evidence_type) {
                                'STAFF_REQUEST_NOTE' => 'bg-blue-50/50 border-blue-200',
                                default => 'bg-[#F8FAFC] border-[#E2E8F0]',
                            };

                            $roleLabel = match($evidence->evidence_type) {
                                'BUYER_PROOF' => 'Người mua',
                                'SELLER_COUNTER_PROOF' => 'Người bán phản hồi',
                                'STAFF_REQUEST_NOTE' => 'Nhân viên hỗ trợ',
                                default => $evidence->uploader_role,
                            };
                        @endphp

                        <div class="p-4 rounded-lg border {{ $cardBg }} text-xs space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="font-bold text-[#0F172A]">{{ $roleLabel }}</span>
                                    <span class="text-[#64748B]">&middot; {{ $evidence->uploader->full_name ?? 'Chưa rõ' }}</span>
                                </div>
                                <span class="font-mono text-[#64748B] tabular-nums">
                                    {{ $evidence->created_at->format('d/m/Y H:i') }}
                                </span>
                            </div>

                            <p class="text-[#0F172A] leading-relaxed whitespace-pre-line">
                                {{ $evidence->message_note }}
                            </p>

                            @if($evidence->file_url)
                                <div class="pt-1">
                                    <a href="{{ $evidence->file_url }}" target="_blank" class="inline-flex items-center text-xs text-[#148F68] font-semibold hover:underline">
                                        Xem tệp đính kèm &rsaquo;
                                    </a>
                                </div>
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-[#64748B] py-6 text-center">Chưa có bằng chứng nào được gửi lên.</p>
                    @endforelse
                </div>
            </div>

            <!-- Action Forms -->
            @if(!$isResolved)
                <div class="bg-white rounded-xl border border-[#E2E8F0] p-5 space-y-4">
                    <h3 class="text-sm font-bold text-[#0F172A]">Yêu cầu bổ sung bằng chứng</h3>

                    <form method="POST" action="{{ route('admin.disputes.request_info', $dispute->id) }}" class="space-y-3">
                        @csrf
                        <textarea name="message_note" rows="3" required placeholder="Nhập nội dung yêu cầu người mua hoặc người bán cung cấp thêm hình ảnh, video hoặc chứng từ..."
                                  class="w-full p-3 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]"></textarea>
                        <div class="flex justify-end">
                            <button type="submit" class="px-4 py-2 text-xs font-semibold rounded-lg bg-[#148F68] text-white hover:bg-[#0F7655] transition-colors cursor-pointer">
                                Gửi yêu cầu bổ sung
                            </button>
                        </div>
                    </form>
                </div>

                @if($isAdmin)
                    <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
                        <div class="px-5 py-4 border-b border-[#E2E8F0] bg-[#F8FAFC] flex items-center justify-between">
                            <h3 class="font-bold text-sm text-[#0F172A]">Quyết định xử lý tiền tạm giữ</h3>
                            <span class="text-xs font-medium text-[#64748B]">Chỉ quản trị viên</span>
                        </div>

                        <form method="POST" action="{{ route('admin.disputes.verdict', $dispute->id) }}" class="p-5 space-y-4 text-sm">
                            @csrf
                            <div>
                                <label class="block text-xs font-semibold text-[#0F172A] mb-2">Chọn phương án xử lý <span class="text-rose-600">*</span></label>
                                <div class="space-y-2.5">
                                    <label class="flex items-start gap-3 p-3.5 rounded-lg border border-[#E2E8F0] hover:bg-[#F8FAFC] cursor-pointer">
                                        <input type="radio" name="verdict" value="APPROVE_BUYER_REFUND" class="mt-0.5 text-[#148F68] focus:ring-[#148F68]" required checked>
                                        <div>
                                            <strong class="text-xs text-rose-700 block">Hoàn tiền 100% cho người mua</strong>
                                            <span class="text-xs text-[#64748B]">
                                                Hoàn toàn bộ số tiền đơn hàng cho người mua và hủy đơn.
                                            </span>
                                        </div>
                                    </label>

                                    <label class="flex items-start gap-3 p-3.5 rounded-lg border border-[#E2E8F0] hover:bg-[#F8FAFC] cursor-pointer">
                                        <input type="radio" name="verdict" value="RELEASE_TO_SELLER" class="mt-0.5 text-[#148F68] focus:ring-[#148F68]">
                                        <div>
                                            <strong class="text-xs text-[#148F68] block">Bác bỏ khiếu nại và giải ngân cho người bán</strong>
                                            <span class="text-xs text-[#64748B]">
                                                Chuyển toàn bộ tiền hàng vào ví người bán và hoàn tất đơn.
                                            </span>
                                        </div>
                                    </label>

                                    <label class="flex items-start gap-3 p-3.5 rounded-lg border border-[#E2E8F0] hover:bg-[#F8FAFC] cursor-pointer">
                                        <input type="radio" name="verdict" value="PARTIAL_REFUND" class="mt-0.5 text-[#148F68] focus:ring-[#148F68]">
                                        <div class="flex-1">
                                            <strong class="text-xs text-[#0F172A] block">Hoàn tiền một phần cho người mua</strong>
                                            <span class="text-xs text-[#64748B] block mb-2">
                                                Hoàn một phần cho người mua, phần tiền hàng còn lại giải ngân cho người bán.
                                            </span>
                                            <div>
                                                <label class="block text-xs font-medium text-[#64748B] mb-1">Số tiền hoàn cho người mua</label>
                                                <input type="number" name="partial_refund_to_buyer" step="1000" min="1000"
                                                       placeholder="Ví dụ: 100000"
                                                       class="w-full max-w-xs p-2 border border-[#E2E8F0] rounded-lg text-sm font-mono text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                                            </div>
                                        </div>
                                    </label>
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-[#0F172A] mb-1.5">Lý do quyết định <span class="text-rose-600">*</span></label>
                                <textarea name="resolution_note" rows="3" required placeholder="Ghi rõ căn cứ xử lý để lưu lại cho hai bên..."
                                          class="w-full p-3 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]"></textarea>
                            </div>

                            <div class="flex justify-end pt-1">
                                <button type="submit" class="px-5 py-2.5 text-xs font-semibold rounded-lg bg-[#148F68] text-white hover:bg-[#0F7655] transition-colors cursor-pointer">
                                    Xác nhận quyết định
                                </button>
                            </div>
                        </form>
                    </div>
                @else
                    <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] text-xs text-[#64748B] space-y-1">
                        <strong class="text-[#0F172A] block text-sm">Quyền hạn xử lý</strong>
                        <p>
                            Bạn có thể kiểm tra bằng chứng và yêu cầu hai bên bổ sung thông tin. Quyết định hoàn tiền hoặc giải ngân do quản trị viên thực hiện.
                        </p>
                    </div>
                @endif
            @else
                <div class="bg-emerald-50 rounded-xl border border-emerald-200 p-5 text-xs space-y-3">
                    <div class="flex items-center justify-between border-b border-emerald-200 pb-3">
                        <h3 class="font-bold text-sm text-[#0F7655]">Khiếu nại đã được giải quyết</h3>
                        <span class="font-mono text-[#64748B] tabular-nums">
                            {{ $dispute->resolved_at ? $dispute->resolved_at->format('d/m/Y H:i') : '—' }}
                        </span>
                    </div>

                    @php
                        $verdictLabel = match($dispute->admin_verdict) {
                            'APPROVE_BUYER_REFUND' => 'Hoàn tiền 100% cho người mua',
                            'RELEASE_TO_SELLER' => 'Giải ngân cho người bán',
                            'PARTIAL_REFUND' => 'Hoàn tiền một phần',
                            default => $dispute->admin_verdict,
                        };
                    @endphp
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <span class="text-[#64748B] block">Quyết định xử lý</span>
                            <p class="font-bold text-[#0F7655] text-sm mt-0.5">{{ $verdictLabel }}</p>
                            @if($dispute->admin_verdict === 'PARTIAL_REFUND')
                                <p class="text-xs text-[#0F172A] font-mono tabular-nums mt-0.5">
                                    Hoàn người mua: {{ number_format((float) $dispute->partial_refund_to_buyer) }} đ
                                </p>
                            @endif
                        </div>
                        <div>
                            <span class="text-[#64748B] block">Người xử lý</span>
                            <p class="font-bold text-[#0F172A] mt-0.5">{{ $dispute->resolvedByAdmin->full_name ?? 'Quản trị viên' }}</p>
                            <p class="text-[#64748B]">{{ $dispute->resolvedByAdmin->email ?? '' }}</p>
                        </div>
                    </div>

                    <div class="pt-3 border-t border-emerald-200">
                        <span class="text-[#64748B] block mb-1.5">Ghi chú xử lý</span>
                        <p class="text-[#0F172A] bg-white p-3.5 rounded-lg border border-emerald-200 leading-relaxed">
                            {{ $dispute->resolution_note ?? 'Không có ghi chú.' }}
                        </p>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
