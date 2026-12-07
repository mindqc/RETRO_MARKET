@extends('layouts.admin')

@section('title', 'Giao dịch thanh toán')
@section('header_title', 'Giao dịch thanh toán')

@section('content')
<div class="space-y-6">
    <!-- Breadcrumb & Header -->
    <div>
        <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
            <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A]">Tổng quan</a>
            <span>&rsaquo;</span>
            <span class="text-[#0F172A] font-medium">Giao dịch thanh toán</span>
        </nav>
        <h1 class="text-2xl font-bold text-[#0F172A]">Giao dịch thanh toán</h1>
    </div>

    <!-- Summary Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Tổng số phiên QR</span>
            <p class="text-2xl font-bold tabular-nums text-[#0F172A] mt-1.5">{{ number_format($stats['total']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Đã thanh toán</span>
            <p class="text-xl font-bold font-mono tabular-nums text-[#148F68] mt-1.5">{{ number_format((float) $stats['paid_amount']) }} đ</p>
            <span class="text-xs text-[#64748B] block mt-0.5">{{ $stats['paid_count'] }} giao dịch</span>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Đang chờ thanh toán</span>
            <p class="text-2xl font-bold tabular-nums text-amber-600 mt-1.5">{{ number_format($stats['pending_count']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Đã hết hạn</span>
            <p class="text-2xl font-bold tabular-nums text-rose-600 mt-1.5">{{ number_format($stats['expired_count']) }}</p>
        </div>
    </div>

    <!-- Filter & Search Toolbar -->
    <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
        <form method="GET" action="{{ route('admin.payments.index') }}" class="flex flex-col md:flex-row gap-3">
            <div class="flex-1 relative">
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Tìm theo mã thanh toán, mã đơn hàng, tên hoặc email người nộp..."
                       class="w-full pl-9 pr-3 py-2.5 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                <svg class="w-4 h-4 absolute left-3 top-3 text-[#64748B]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
            </div>
            <div class="flex items-center gap-2">
                <select name="status" class="py-2.5 px-3 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                    <option value="">Tất cả trạng thái</option>
                    @foreach(\App\Enums\PaymentStatus::cases() as $st)
                        <option value="{{ $st->value }}" {{ request('status') === $st->value ? 'selected' : '' }}>
                            {{ $st->label() }}
                        </option>
                    @endforeach
                </select>
                <button type="submit" class="px-4 py-2.5 text-sm font-semibold bg-[#148F68] text-white rounded-lg hover:bg-[#0F7655] transition-colors cursor-pointer">
                    Lọc
                </button>
                @if(request()->hasAny(['search', 'status']))
                    <a href="{{ route('admin.payments.index') }}" class="px-3.5 py-2.5 text-sm font-medium border border-[#E2E8F0] rounded-lg text-[#64748B] hover:bg-[#F8FAFC] hover:text-[#0F172A]">
                        Xóa lọc
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Payments Table -->
    <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs font-semibold text-[#64748B]">
                        <th class="py-3.5 px-5">Mã giao dịch</th>
                        <th class="py-3.5 px-5">Đơn hàng</th>
                        <th class="py-3.5 px-5">Người thanh toán</th>
                        <th class="py-3.5 px-5 text-right">Số tiền</th>
                        <th class="py-3.5 px-5">Nội dung chuyển khoản</th>
                        <th class="py-3.5 px-5 text-center">Trạng thái</th>
                        <th class="py-3.5 px-5">Thời hạn &amp; Xác nhận</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0]">
                    @forelse($payments as $payment)
                        @php
                            $st = $payment->status instanceof \App\Enums\PaymentStatus ? $payment->status : \App\Enums\PaymentStatus::tryFrom($payment->status);
                            $statusColor = match($st) {
                                \App\Enums\PaymentStatus::PAID => 'text-[#148F68]',
                                \App\Enums\PaymentStatus::PENDING => 'text-amber-700',
                                \App\Enums\PaymentStatus::EXPIRED, \App\Enums\PaymentStatus::FAILED, \App\Enums\PaymentStatus::REFUNDED => 'text-rose-600',
                                default => 'text-[#64748B]',
                            };
                        @endphp
                        <tr class="hover:bg-[#F8FAFC] transition-colors">
                            <td class="py-4 px-5">
                                <div class="font-mono text-xs font-bold text-[#0F172A]">{{ $payment->payment_reference }}</div>
                                <div class="text-xs text-[#64748B] mt-0.5 tabular-nums">
                                    {{ $payment->created_at->format('d/m/Y H:i') }}
                                </div>
                            </td>

                            <td class="py-4 px-5 font-mono text-xs">
                                @if($payment->order)
                                    <a href="{{ route('admin.orders.show', $payment->order_id) }}" class="font-semibold text-[#148F68] hover:underline">
                                        #{{ $payment->order->order_code }}
                                    </a>
                                    <div class="text-xs text-[#64748B] font-sans mt-0.5">
                                        {{ $payment->order->order_status->label() }}
                                    </div>
                                @else
                                    <span class="text-[#64748B]">Đơn #{{ $payment->order_id }}</span>
                                @endif
                            </td>

                            <td class="py-4 px-5 text-xs">
                                <p class="font-medium text-[#0F172A]">{{ $payment->payer->full_name ?? 'Chưa rõ' }}</p>
                                <p class="text-[#64748B] mt-0.5">{{ $payment->payer->email ?? '' }}</p>
                            </td>

                            <td class="py-4 px-5 text-right font-mono font-bold text-sm text-[#0F172A] tabular-nums whitespace-nowrap">
                                {{ number_format((float) $payment->amount) }} đ
                            </td>

                            <td class="py-4 px-5 font-mono text-xs text-[#0F172A] max-w-[220px] truncate" title="{{ $payment->qr_payload }}">
                                {{ $payment->qr_payload ? Str::limit($payment->qr_payload, 35) : 'IZITHRIFT ' . ($payment->order?->order_code ?? '') }}
                            </td>

                            <td class="py-4 px-5 text-center">
                                <span class="text-xs font-semibold {{ $statusColor }}">
                                    {{ $st?->label() ?? $payment->status }}
                                </span>
                                @if($payment->failure_reason)
                                    <div class="text-xs text-rose-600 mt-0.5 max-w-[140px] truncate mx-auto" title="{{ $payment->failure_reason }}">
                                        {{ $payment->failure_reason }}
                                    </div>
                                @endif
                            </td>

                            <td class="py-4 px-5 text-xs">
                                @if($payment->paid_at)
                                    <div class="text-[#148F68] font-medium">
                                        Đã nhận: <span class="font-mono tabular-nums">{{ $payment->paid_at->format('d/m/Y H:i') }}</span>
                                    </div>
                                @elseif($payment->expires_at)
                                    <div>
                                        <span class="text-[#64748B]">Hết hạn:</span>
                                        <span class="font-mono tabular-nums {{ $payment->expires_at->isPast() ? 'text-rose-600 font-semibold' : 'text-[#0F172A]' }}">
                                            {{ $payment->expires_at->format('d/m/Y H:i') }}
                                        </span>
                                        @if($payment->expires_at->isPast() && $payment->status === \App\Enums\PaymentStatus::PENDING)
                                            <span class="text-xs text-rose-600 block font-medium mt-0.5">Đã quá hạn</span>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-[#94A3B8]">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-10 text-center text-sm text-[#64748B]">
                                Không tìm thấy giao dịch thanh toán nào phù hợp.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($payments->hasPages())
            <div class="p-4 border-t border-[#E2E8F0] bg-white">
                {{ $payments->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
