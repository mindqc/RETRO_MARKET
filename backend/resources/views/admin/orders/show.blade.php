@extends('layouts.admin')

@section('title', 'Chi tiết đơn hàng #' . $order->order_code)
@section('header_title', 'Chi tiết đơn hàng #' . $order->order_code)

@section('content')
@php
    $ost = $order->order_status instanceof \App\Enums\OrderStatus ? $order->order_status : \App\Enums\OrderStatus::tryFrom($order->order_status);
    $pst = $order->payment_status instanceof \App\Enums\PaymentStatus ? $order->payment_status : \App\Enums\PaymentStatus::tryFrom($order->payment_status);
    $est = $order->escrow_status instanceof \App\Enums\EscrowStatus ? $order->escrow_status : \App\Enums\EscrowStatus::tryFrom($order->escrow_status);
    $dst = $order->dispute_status instanceof \App\Enums\DisputeStatus ? $order->dispute_status : \App\Enums\DisputeStatus::tryFrom($order->dispute_status);
@endphp

<div class="space-y-6">
    <!-- Breadcrumb & Nav -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A]">Tổng quan</a>
                <span>&rsaquo;</span>
                <a href="{{ route('admin.orders.index') }}" class="hover:text-[#0F172A]">Quản lý đơn hàng</a>
                <span>&rsaquo;</span>
                <span class="text-[#0F172A] font-medium font-mono">#{{ $order->order_code }}</span>
            </nav>
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold text-[#0F172A]">Chi tiết đơn hàng #{{ $order->order_code }}</h1>
                <span class="text-xs font-medium text-[#64748B]">
                    &middot; {{ $order->order_source === 'AUCTION' ? 'Đơn đấu giá' : 'Mua trực tiếp' }}
                </span>
            </div>
        </div>
        <div>
            <a href="{{ route('admin.orders.index') }}"
               class="inline-flex items-center px-3.5 py-2 text-xs font-semibold rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] hover:bg-[#F8FAFC] transition-colors">
                &larr; Quay lại danh sách
            </a>
        </div>
    </div>

    <!-- Order Status Summary -->
    <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
        <div class="flex items-center justify-between border-b border-[#E2E8F0] pb-3.5 mb-4">
            <h2 class="text-sm font-bold text-[#0F172A]">Trạng thái xử lý đơn hàng</h2>
            <span class="text-xs text-[#64748B] tabular-nums">
                Tạo lúc: {{ $order->created_at->format('d/m/Y H:i') }}
            </span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="p-4 rounded-lg border border-[#E2E8F0] bg-[#F8FAFC]">
                <span class="text-xs font-medium text-[#64748B]">Trạng thái đơn</span>
                <div class="text-sm font-bold text-[#0F172A] mt-1">
                    {{ $ost?->label() ?? $order->order_status }}
                </div>
            </div>

            <div class="p-4 rounded-lg border border-[#E2E8F0] bg-[#F8FAFC]">
                <span class="text-xs font-medium text-[#64748B]">Thanh toán</span>
                <div class="text-sm font-bold text-[#0F172A] mt-1">
                    {{ $pst?->label() ?? $order->payment_status }}
                </div>
            </div>

            <div class="p-4 rounded-lg border border-[#E2E8F0] bg-[#F8FAFC]">
                <span class="text-xs font-medium text-[#64748B]">Tiền tạm giữ</span>
                <div class="text-sm font-bold text-[#0F172A] mt-1">
                    {{ $est?->label() ?? $order->escrow_status }}
                </div>
            </div>

            <div class="p-4 rounded-lg border border-[#E2E8F0] bg-[#F8FAFC]">
                <span class="text-xs font-medium text-[#64748B]">Khiếu nại</span>
                <div class="text-sm font-bold {{ $dst === \App\Enums\DisputeStatus::OPEN ? 'text-rose-600' : 'text-[#0F172A]' }} mt-1">
                    {{ $dst?->label() ?? $order->dispute_status }}
                </div>
            </div>
        </div>
    </div>

    <!-- Main Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Left Column -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Order Items -->
            <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
                <div class="px-5 py-4 border-b border-[#E2E8F0] bg-[#F8FAFC]">
                    <h3 class="text-sm font-bold text-[#0F172A]">Sản phẩm trong đơn</h3>
                </div>

                <div class="divide-y divide-[#E2E8F0]">
                    @forelse($order->items as $item)
                        <div class="p-5 flex flex-col sm:flex-row gap-4 items-start hover:bg-[#F8FAFC] transition-colors">
                            <div class="w-20 h-20 rounded-lg border border-[#E2E8F0] overflow-hidden bg-[#F8FAFC] shrink-0">
                                @if($item->primary_image_snapshot)
                                    <img src="{{ $item->primary_image_snapshot }}" alt="{{ $item->product_title_snapshot }}" class="w-full h-full object-cover">
                                @else
                                    <div class="w-full h-full flex items-center justify-center text-[#94A3B8] text-xs">Không có ảnh</div>
                                @endif
                            </div>
                            <div class="flex-1 space-y-1.5">
                                <div class="flex items-center justify-between gap-3">
                                    <h4 class="text-sm font-bold text-[#0F172A]">{{ $item->product_title_snapshot }}</h4>
                                    <span class="font-mono font-bold text-sm text-[#0F172A] tabular-nums shrink-0">
                                        {{ number_format((float) $item->line_total) }} đ
                                    </span>
                                </div>
                                <div class="flex flex-wrap gap-2 text-xs text-[#64748B]">
                                    <span>Mã SP: <strong class="font-mono text-[#0F172A]">{{ $item->product_code_snapshot }}</strong></span>
                                    <span>&middot;</span>
                                    <span>Tình trạng: <strong class="text-[#0F172A]">{{ $item->condition_snapshot }}</strong></span>
                                    <span>&middot;</span>
                                    <span>Đơn giá: <strong class="font-mono text-[#0F172A] tabular-nums">{{ number_format((float) $item->unit_price_snapshot) }} đ</strong> &times; {{ $item->quantity }}</span>
                                </div>
                                @if($item->defect_info_snapshot)
                                    <div class="text-xs text-rose-800 bg-rose-50 border border-rose-200 p-2.5 rounded-lg mt-2">
                                        <strong>Mô tả khuyết điểm:</strong> {{ $item->defect_info_snapshot }}
                                    </div>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="p-6 text-center text-[#64748B] text-sm">Không có dữ liệu sản phẩm.</div>
                    @endforelse
                </div>
            </div>

            <!-- Financial Breakdown -->
            <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
                <div class="px-5 py-4 border-b border-[#E2E8F0] bg-[#F8FAFC]">
                    <h3 class="text-sm font-bold text-[#0F172A]">Chi tiết thanh toán</h3>
                </div>

                <div class="p-5 space-y-3 text-sm">
                    <div class="flex items-center justify-between py-2 border-b border-[#E2E8F0]">
                        <span class="text-[#64748B]">Tiền hàng</span>
                        <span class="font-mono font-semibold text-[#0F172A] tabular-nums">
                            {{ number_format((float) $order->item_subtotal) }} đ
                        </span>
                    </div>

                    <div class="flex items-center justify-between py-2 border-b border-[#E2E8F0]">
                        <span class="text-[#64748B]">Phí vận chuyển</span>
                        <span class="font-mono font-semibold text-[#0F172A] tabular-nums">
                            {{ number_format((float) $order->shipping_fee) }} đ
                        </span>
                    </div>

                    <div class="flex items-center justify-between py-2 border-b border-[#E2E8F0]">
                        <span class="text-[#64748B]">Phí bảo vệ người mua</span>
                        <span class="font-mono font-semibold text-[#0F172A] tabular-nums">
                            +{{ number_format((float) $order->buyer_protection_fee) }} đ
                        </span>
                    </div>

                    <div class="flex items-center justify-between py-2.5 text-base">
                        <span class="font-bold text-[#0F172A]">Tổng khách thanh toán</span>
                        <span class="font-mono font-bold text-[#148F68] tabular-nums">
                            {{ number_format((float) $order->total_amount) }} đ
                        </span>
                    </div>

                    <div class="flex items-center justify-between py-3 px-4 bg-emerald-50 rounded-lg border border-emerald-200 text-sm">
                        <span class="font-semibold text-[#0F7655]">Thực nhận người bán</span>
                        <span class="font-mono font-bold text-[#0F7655] tabular-nums">
                            {{ number_format((float) $order->seller_net_amount) }} đ
                        </span>
                    </div>
                </div>
            </div>

            <!-- Shipment Info -->
            <div class="bg-white rounded-xl border border-[#E2E8F0] p-5 space-y-4">
                <div class="flex items-center justify-between border-b border-[#E2E8F0] pb-3.5">
                    <h3 class="text-sm font-bold text-[#0F172A]">Thông tin vận chuyển</h3>
                    <span class="text-xs font-medium {{ $order->shipment ? 'text-[#148F68]' : 'text-[#64748B]' }}">
                        {{ $order->shipment ? $order->shipment->carrier_name : 'Chưa tạo vận đơn' }}
                    </span>
                </div>

                @if($order->shipment)
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
                        <div>
                            <span class="text-xs text-[#64748B]">Đơn vị vận chuyển</span>
                            <p class="font-semibold text-[#0F172A] mt-0.5">{{ $order->shipment->carrier_name }}</p>
                        </div>
                        <div>
                            <span class="text-xs text-[#64748B]">Mã vận đơn</span>
                            <p class="font-mono font-semibold text-[#148F68] mt-0.5">{{ $order->shipment->tracking_code }}</p>
                        </div>
                        <div>
                            <span class="text-xs text-[#64748B]">Trạng thái giao</span>
                            <p class="font-semibold text-[#0F172A] mt-0.5">{{ $order->shipment->status }}</p>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs pt-3 border-t border-[#E2E8F0]">
                        <div>
                            <span class="text-[#64748B]">Thời gian gửi hàng:</span>
                            <span class="font-mono font-medium text-[#0F172A] ml-1">{{ $order->shipment->shipped_at ? $order->shipment->shipped_at->format('d/m/Y H:i') : 'Chưa gửi' }}</span>
                        </div>
                        <div>
                            <span class="text-[#64748B]">Thời gian giao thành công:</span>
                            <span class="font-mono font-medium text-[#0F172A] ml-1">{{ $order->shipment->delivered_at ? $order->shipment->delivered_at->format('d/m/Y H:i') : 'Chưa giao' }}</span>
                        </div>
                    </div>
                    @if($order->shipment->shipping_note)
                        <div class="text-xs text-[#64748B] bg-[#F8FAFC] border border-[#E2E8F0] p-3 rounded-lg">
                            <strong class="text-[#0F172A]">Ghi chú giao hàng:</strong> {{ $order->shipment->shipping_note }}
                        </div>
                    @endif
                @else
                    <p class="text-sm text-[#64748B]">Người bán chưa cập nhật mã vận đơn.</p>
                @endif
            </div>

            <!-- Cancellation Info -->
            <div class="bg-white rounded-xl border border-[#E2E8F0] p-5 space-y-4">
                <h3 class="text-sm font-bold text-[#0F172A]">Thông tin hủy đơn</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                    <div>
                        <span class="text-[#64748B] block font-medium mb-1">Yêu cầu hủy từ người mua</span>
                        @if($order->cancellation_requested)
                            <span class="font-semibold text-rose-600">Đang chờ người bán duyệt hủy</span>
                            @if($order->cancellation_request_reason)
                                <p class="text-[#64748B] mt-1">Lý do: <strong class="text-[#0F172A]">{{ $order->cancellation_request_reason }}</strong></p>
                            @endif
                        @else
                            <span class="text-[#0F172A] font-medium">Không có yêu cầu</span>
                        @endif
                    </div>
                    <div>
                        <span class="text-[#64748B] block font-medium mb-1">Tình trạng hủy</span>
                        @if($order->cancelled_at)
                            <span class="font-semibold text-rose-600">Đã hủy lúc {{ $order->cancelled_at->format('d/m/Y H:i') }}</span>
                            <p class="text-[#64748B] mt-1">Bên hủy: <strong class="text-[#0F172A]">{{ $order->cancelled_by_role ?? 'Hệ thống' }}</strong></p>
                            <p class="text-[#64748B]">Lý do: <strong class="text-[#0F172A]">{{ $order->cancel_reason ?? 'Không có' }}</strong></p>
                        @else
                            <span class="font-semibold text-[#148F68]">Đơn hàng đang hoạt động bình thường</span>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Column -->
        <div class="space-y-6">
            <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] text-sm space-y-1.5">
                <span class="text-xs font-semibold text-[#64748B]">Người mua</span>
                <p class="font-bold text-[#0F172A]">{{ $order->buyer->full_name ?? 'Chưa rõ' }}</p>
                <p class="text-xs text-[#64748B]">{{ $order->buyer->email ?? '' }}</p>
                <p class="text-xs text-[#64748B]">SĐT: {{ $order->buyer->phone_number ?? 'Chưa cập nhật' }}</p>
                <p class="text-xs text-[#64748B]">Mã tài khoản: <span class="font-mono text-[#0F172A]">#{{ $order->buyer_id }}</span></p>
            </div>

            <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] text-sm space-y-1.5">
                <span class="text-xs font-semibold text-[#64748B]">Người bán</span>
                <p class="font-bold text-[#0F172A]">{{ $order->seller->full_name ?? 'Chưa rõ' }}</p>
                <p class="text-xs text-[#64748B]">{{ $order->seller->email ?? '' }}</p>
                <p class="text-xs text-[#64748B]">SĐT: {{ $order->seller->phone_number ?? 'Chưa cập nhật' }}</p>
                @if($order->seller?->sellerProfile)
                    <div class="pt-3 mt-2 border-t border-[#E2E8F0] space-y-1 text-xs">
                        <p class="font-medium text-[#0F172A]">Cửa hàng: {{ $order->seller->sellerProfile->shop_name ?? 'Chưa đặt tên' }}</p>
                        <p class="text-[#64748B]">
                            Tiền đang tạm giữ: <strong class="font-mono text-[#0F172A] tabular-nums">{{ number_format((float) $order->seller->sellerProfile->escrow_held_balance) }} đ</strong>
                        </p>
                    </div>
                @endif
            </div>

            <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] text-sm space-y-1.5">
                <span class="text-xs font-semibold text-[#64748B]">Địa chỉ nhận hàng</span>
                @php
                    $addr = $order->shipping_address_snapshot ?? [];
                @endphp
                @if(!empty($addr))
                    <p class="font-bold text-[#0F172A]">{{ $addr['recipient_name'] ?? 'Chưa rõ' }}</p>
                    <p class="text-xs text-[#64748B]">SĐT: {{ $addr['phone_number'] ?? 'Chưa rõ' }}</p>
                    <p class="text-xs text-[#0F172A] leading-relaxed">
                        {{ $addr['street_address'] ?? '' }}, {{ $addr['ward'] ?? '' }}, {{ $addr['district'] ?? '' }}, {{ $addr['city_province'] ?? '' }}
                    </p>
                @else
                    <p class="text-xs text-[#64748B]">Không có thông tin địa chỉ giao hàng.</p>
                @endif
            </div>

            <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] text-xs space-y-2.5">
                <span class="text-xs font-semibold text-[#64748B] block">Mốc thời gian</span>
                <div class="space-y-2">
                    <div class="flex justify-between">
                        <span class="text-[#64748B]">Tạo đơn</span>
                        <span class="font-mono text-[#0F172A] tabular-nums">{{ $order->created_at->format('d/m/Y H:i') }}</span>
                    </div>
                    @if($order->payment_expires_at)
                        <div class="flex justify-between">
                            <span class="text-[#64748B]">Hạn thanh toán</span>
                            <span class="font-mono text-[#0F172A] tabular-nums">{{ $order->payment_expires_at->format('d/m/Y H:i') }}</span>
                        </div>
                    @endif
                    @if($order->paid_at)
                        <div class="flex justify-between">
                            <span class="text-[#148F68] font-semibold">Đã thanh toán</span>
                            <span class="font-mono text-[#148F68] tabular-nums">{{ $order->paid_at->format('d/m/Y H:i') }}</span>
                        </div>
                    @endif
                    @if($order->shipped_at)
                        <div class="flex justify-between">
                            <span class="text-[#64748B]">Đã gửi hàng</span>
                            <span class="font-mono text-[#0F172A] tabular-nums">{{ $order->shipped_at->format('d/m/Y H:i') }}</span>
                        </div>
                    @endif
                    @if($order->delivered_at)
                        <div class="flex justify-between">
                            <span class="text-[#64748B]">Đã giao hàng</span>
                            <span class="font-mono text-[#0F172A] tabular-nums">{{ $order->delivered_at->format('d/m/Y H:i') }}</span>
                        </div>
                    @endif
                    @if($order->auto_complete_at)
                        <div class="flex justify-between">
                            <span class="text-[#64748B]">Tự động hoàn tất</span>
                            <span class="font-mono text-[#0F172A] tabular-nums">{{ $order->auto_complete_at->format('d/m/Y H:i') }}</span>
                        </div>
                    @endif
                    @if($order->completed_at)
                        <div class="flex justify-between font-bold">
                            <span class="text-[#148F68]">Hoàn tất</span>
                            <span class="font-mono text-[#148F68] tabular-nums">{{ $order->completed_at->format('d/m/Y H:i') }}</span>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
