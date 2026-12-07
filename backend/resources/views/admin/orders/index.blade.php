@extends('layouts.admin')

@section('title', 'Quản lý đơn hàng')
@section('header_title', 'Quản lý đơn hàng')

@section('content')
<div class="space-y-6">
    <!-- Breadcrumb & Header -->
    <div>
        <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
            <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A]">Tổng quan</a>
            <span>&rsaquo;</span>
            <span class="text-[#0F172A] font-medium">Quản lý đơn hàng</span>
        </nav>
        <h1 class="text-2xl font-bold text-[#0F172A]">Quản lý đơn hàng</h1>
    </div>

    <!-- Metrics Cards -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Tổng đơn hàng</span>
            <p class="text-2xl font-bold tabular-nums text-[#0F172A] mt-1.5">{{ number_format($stats['total']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Đang tạm giữ tiền</span>
            <p class="text-2xl font-bold tabular-nums text-amber-600 mt-1.5">{{ number_format($stats['escrow_held']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Đang khiếu nại</span>
            <p class="text-2xl font-bold tabular-nums text-rose-600 mt-1.5">{{ number_format($stats['dispute_open']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Đã hoàn tất</span>
            <p class="text-2xl font-bold tabular-nums text-[#148F68] mt-1.5">{{ number_format($stats['completed']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] col-span-2 md:col-span-1">
            <span class="text-xs font-medium text-[#64748B]">Tổng giá trị đơn</span>
            <p class="text-lg font-bold font-mono tabular-nums text-[#0F172A] mt-1.5">{{ number_format((float) $stats['gross_volume']) }} đ</p>
        </div>
    </div>

    <!-- Filter & Search Toolbar -->
    <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
        <form method="GET" action="{{ route('admin.orders.index') }}" class="space-y-4">
            <div class="relative">
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Tìm theo mã đơn hàng, tên hoặc email người mua, người bán..."
                       class="w-full pl-9 pr-3 py-2.5 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                <svg class="w-4 h-4 absolute left-3 top-3 text-[#64748B]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-5 gap-3">
                <div>
                    <label class="block text-xs font-medium text-[#64748B] mb-1">Trạng thái đơn</label>
                    <select name="order_status" class="w-full py-2 px-3 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                        <option value="">Tất cả</option>
                        @foreach(\App\Enums\OrderStatus::cases() as $st)
                            <option value="{{ $st->value }}" {{ request('order_status') === $st->value ? 'selected' : '' }}>
                                {{ $st->label() }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-[#64748B] mb-1">Thanh toán</label>
                    <select name="payment_status" class="w-full py-2 px-3 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                        <option value="">Tất cả</option>
                        @foreach(\App\Enums\PaymentStatus::cases() as $st)
                            <option value="{{ $st->value }}" {{ request('payment_status') === $st->value ? 'selected' : '' }}>
                                {{ $st->label() }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-[#64748B] mb-1">Tiền tạm giữ</label>
                    <select name="escrow_status" class="w-full py-2 px-3 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                        <option value="">Tất cả</option>
                        @foreach(\App\Enums\EscrowStatus::cases() as $st)
                            <option value="{{ $st->value }}" {{ request('escrow_status') === $st->value ? 'selected' : '' }}>
                                {{ $st->label() }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-[#64748B] mb-1">Khiếu nại</label>
                    <select name="dispute_status" class="w-full py-2 px-3 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                        <option value="">Tất cả</option>
                        @foreach(\App\Enums\DisputeStatus::cases() as $st)
                            <option value="{{ $st->value }}" {{ request('dispute_status') === $st->value ? 'selected' : '' }}>
                                {{ $st->label() }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="flex items-end gap-2">
                    <button type="submit" class="flex-1 py-2 px-4 text-sm font-semibold bg-[#148F68] text-white rounded-lg hover:bg-[#0F7655] transition-colors cursor-pointer">
                        Lọc
                    </button>
                    @if(request()->hasAny(['search', 'order_status', 'payment_status', 'escrow_status', 'dispute_status', 'order_source']))
                        <a href="{{ route('admin.orders.index') }}" class="py-2 px-3 text-sm font-medium border border-[#E2E8F0] rounded-lg text-[#64748B] hover:bg-[#F8FAFC] hover:text-[#0F172A]">
                            Xóa lọc
                        </a>
                    @endif
                </div>
            </div>
        </form>
    </div>

    <!-- Orders Table -->
    <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs font-semibold text-[#64748B]">
                        <th class="py-3.5 px-5">Mã đơn &amp; Nguồn</th>
                        <th class="py-3.5 px-5">Người mua &amp; Người bán</th>
                        <th class="py-3.5 px-5 text-right">Giá trị đơn</th>
                        <th class="py-3.5 px-4 text-center">Trạng thái đơn</th>
                        <th class="py-3.5 px-4 text-center">Thanh toán</th>
                        <th class="py-3.5 px-4 text-center">Tiền tạm giữ</th>
                        <th class="py-3.5 px-4 text-center">Khiếu nại</th>
                        <th class="py-3.5 px-5 text-right">Thao tác</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0]">
                    @forelse($orders as $order)
                        @php
                            $ost = $order->order_status instanceof \App\Enums\OrderStatus ? $order->order_status : \App\Enums\OrderStatus::tryFrom($order->order_status);
                            $pst = $order->payment_status instanceof \App\Enums\PaymentStatus ? $order->payment_status : \App\Enums\PaymentStatus::tryFrom($order->payment_status);
                            $est = $order->escrow_status instanceof \App\Enums\EscrowStatus ? $order->escrow_status : \App\Enums\EscrowStatus::tryFrom($order->escrow_status);
                            $dst = $order->dispute_status instanceof \App\Enums\DisputeStatus ? $order->dispute_status : \App\Enums\DisputeStatus::tryFrom($order->dispute_status);

                            $orderColor = match($ost) {
                                \App\Enums\OrderStatus::COMPLETED, \App\Enums\OrderStatus::DELIVERED, \App\Enums\OrderStatus::SHIPPED => 'text-[#148F68]',
                                \App\Enums\OrderStatus::PAID, \App\Enums\OrderStatus::PREPARING => 'text-blue-700',
                                \App\Enums\OrderStatus::CANCELLED, \App\Enums\OrderStatus::REFUNDED => 'text-rose-600',
                                default => 'text-[#64748B]',
                            };
                            $payColor = match($pst) {
                                \App\Enums\PaymentStatus::PAID => 'text-[#148F68]',
                                \App\Enums\PaymentStatus::EXPIRED, \App\Enums\PaymentStatus::REFUNDED => 'text-rose-600',
                                default => 'text-amber-700',
                            };
                            $escColor = match($est) {
                                \App\Enums\EscrowStatus::RELEASED => 'text-[#148F68]',
                                \App\Enums\EscrowStatus::HELD => 'text-amber-700',
                                \App\Enums\EscrowStatus::REFUNDED, \App\Enums\EscrowStatus::PARTIALLY_REFUNDED => 'text-rose-600',
                                default => 'text-[#64748B]',
                            };
                            $dispColor = match($dst) {
                                \App\Enums\DisputeStatus::OPEN => 'text-rose-600',
                                \App\Enums\DisputeStatus::NEED_MORE_INFO => 'text-amber-700',
                                \App\Enums\DisputeStatus::RESOLVED => 'text-[#148F68]',
                                default => 'text-[#64748B]',
                            };
                        @endphp
                        <tr class="hover:bg-[#F8FAFC] transition-colors">
                            <td class="py-4 px-5">
                                <a href="{{ route('admin.orders.show', $order->id) }}" class="font-mono text-xs font-bold text-[#148F68] hover:underline">
                                    #{{ $order->order_code }}
                                </a>
                                <div class="text-xs text-[#64748B] mt-0.5">
                                    {{ $order->order_source === 'AUCTION' ? 'Đấu giá' : 'Mua ngay' }} &middot; {{ $order->created_at->format('d/m/Y H:i') }}
                                </div>
                            </td>

                            <td class="py-4 px-5 text-xs">
                                <div>
                                    <span class="text-[#64748B]">Mua:</span>
                                    <strong class="text-[#0F172A]">{{ $order->buyer->full_name ?? 'Chưa rõ' }}</strong>
                                </div>
                                <div class="mt-1">
                                    <span class="text-[#64748B]">Bán:</span>
                                    <strong class="text-[#0F172A]">{{ $order->seller->full_name ?? 'Chưa rõ' }}</strong>
                                </div>
                            </td>

                            <td class="py-4 px-5 text-right whitespace-nowrap">
                                <div class="font-mono font-bold text-[#0F172A] text-xs tabular-nums">
                                    {{ number_format((float) $order->total_amount) }} đ
                                </div>
                                <div class="text-xs text-[#64748B] font-mono tabular-nums mt-0.5">
                                    Hàng: {{ number_format((float) $order->item_subtotal) }} đ
                                </div>
                                <div class="text-xs text-[#64748B] font-mono tabular-nums">
                                    Phí bảo vệ: {{ number_format((float) $order->buyer_protection_fee) }} đ
                                </div>
                            </td>

                            <td class="py-4 px-4 text-center text-xs font-semibold {{ $orderColor }}">
                                {{ $ost?->label() ?? $order->order_status }}
                            </td>

                            <td class="py-4 px-4 text-center text-xs font-semibold {{ $payColor }}">
                                {{ $pst?->label() ?? $order->payment_status }}
                            </td>

                            <td class="py-4 px-4 text-center text-xs font-semibold {{ $escColor }}">
                                {{ $est?->label() ?? $order->escrow_status }}
                            </td>

                            <td class="py-4 px-4 text-center text-xs font-semibold {{ $dispColor }}">
                                {{ $dst?->label() ?? $order->dispute_status }}
                            </td>

                            <td class="py-4 px-5 text-right whitespace-nowrap">
                                <a href="{{ route('admin.orders.show', $order->id) }}"
                                   class="inline-flex items-center px-3 py-1.5 text-xs font-semibold rounded-lg bg-white text-[#0F172A] hover:bg-[#F8FAFC] border border-[#E2E8F0] hover:border-[#CBD5E1] transition-colors">
                                    Xem chi tiết
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-10 text-center text-sm text-[#64748B]">
                                Không tìm thấy đơn hàng nào phù hợp với bộ lọc.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($orders->hasPages())
            <div class="p-4 border-t border-[#E2E8F0] bg-white">
                {{ $orders->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
