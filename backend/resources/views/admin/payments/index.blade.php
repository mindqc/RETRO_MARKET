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

    <!-- Compact 2-Tier Filter Toolbar -->
    @php
        $activePaymentStatus = strtoupper(trim((string) request('status', '')));
        $paymentBaseParams = array_filter([
            'search' => request('search'),
            'date_from' => request('date_from'),
            'date_to' => request('date_to'),
            'sort_dir' => request('sort_dir'),
        ], static fn ($v) => $v !== null && $v !== '');

        $paymentQuickPills = [
            ['label' => 'Tất cả', 'url' => route('admin.payments.index', $paymentBaseParams), 'active' => $activePaymentStatus === ''],
            ['label' => 'Thành công', 'url' => route('admin.payments.index', array_merge($paymentBaseParams, ['status' => 'PAID'])), 'active' => $activePaymentStatus === 'PAID'],
            ['label' => 'Chờ thanh toán', 'url' => route('admin.payments.index', array_merge($paymentBaseParams, ['status' => 'PENDING'])), 'active' => in_array($activePaymentStatus, ['PENDING', 'UNPAID'], true)],
            ['label' => 'Thất bại / Hết hạn', 'url' => route('admin.payments.index', array_merge($paymentBaseParams, ['status' => 'FAILED_EXPIRED'])), 'active' => in_array($activePaymentStatus, ['FAILED_EXPIRED', 'FAILED', 'EXPIRED'], true)],
            ['label' => 'Hoàn tiền', 'url' => route('admin.payments.index', array_merge($paymentBaseParams, ['status' => 'REFUNDED'])), 'active' => in_array($activePaymentStatus, ['REFUNDED', 'REFUND_PENDING'], true)],
        ];
    @endphp

    @include('admin.partials.compact_filter', [
        'action' => route('admin.payments.index'),
        'resetUrl' => route('admin.payments.index'),
        'quickPills' => $paymentQuickPills,
        'searchPlaceholder' => 'Tìm mã thanh toán, mã đơn hàng, tên / email người nộp...',
        'hiddenInputs' => [
            'status' => $activePaymentStatus,
        ],
        'activeFilterKeys' => ['search', 'status'],
    ])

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
