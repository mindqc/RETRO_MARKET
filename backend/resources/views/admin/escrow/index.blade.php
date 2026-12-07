@extends('layouts.admin')

@section('title', 'Quản lý tiền tạm giữ')
@section('header_title', 'Quản lý tiền tạm giữ')

@section('content')
<div class="space-y-6">
    <!-- Breadcrumb & Header -->
    <div>
        <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
            <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A]">Tổng quan</a>
            <span>&rsaquo;</span>
            <span class="text-[#0F172A] font-medium">Quản lý tiền tạm giữ</span>
        </nav>
        <h1 class="text-2xl font-bold text-[#0F172A]">Quản lý tiền tạm giữ</h1>
    </div>

    <!-- Balance Reconciliation Summary -->
    <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between border-b border-[#E2E8F0] pb-3.5 gap-2">
            <h2 class="text-sm font-bold text-[#0F172A]">Đối soát số dư tạm giữ</h2>
            @if($ledgerStats['is_zero_drift'])
                <span class="text-xs font-semibold text-[#148F68]">
                    Khớp số liệu
                </span>
            @else
                <span class="text-xs font-semibold text-rose-600 tabular-nums">
                    Chênh lệch: {{ number_format($ledgerStats['escrow_drift']) }} đ
                </span>
            @endif
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="p-4 bg-[#F8FAFC] rounded-lg border border-[#E2E8F0]">
                <span class="text-xs font-medium text-[#64748B]">Tạm giữ trên hồ sơ người bán</span>
                <p class="text-lg font-bold font-mono text-[#0F172A] mt-1 tabular-nums">
                    {{ number_format($ledgerStats['seller_escrow_held_total']) }} đ
                </p>
            </div>

            <div class="p-4 bg-[#F8FAFC] rounded-lg border border-[#E2E8F0]">
                <span class="text-xs font-medium text-[#64748B]">Tiền hàng các đơn đang giữ</span>
                <p class="text-lg font-bold font-mono text-[#0F172A] mt-1 tabular-nums">
                    {{ number_format($ledgerStats['active_orders_held_total']) }} đ
                </p>
            </div>

            <div class="p-4 bg-[#F8FAFC] rounded-lg border border-[#E2E8F0]">
                <span class="text-xs font-medium text-[#64748B]">Chênh lệch đối soát</span>
                <p class="text-lg font-bold font-mono {{ $ledgerStats['is_zero_drift'] ? 'text-[#148F68]' : 'text-rose-600' }} mt-1 tabular-nums">
                    {{ number_format($ledgerStats['escrow_drift']) }} đ
                </p>
            </div>

            <div class="p-4 bg-[#F8FAFC] rounded-lg border border-[#E2E8F0]">
                <span class="text-xs font-medium text-[#64748B]">Tổng số dư ví người bán</span>
                <p class="text-lg font-bold font-mono text-[#0F172A] mt-1 tabular-nums">
                    {{ number_format($ledgerStats['seller_wallet_total']) }} đ
                </p>
            </div>
        </div>
    </div>

    <!-- Platform Totals Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Tổng giá trị luân chuyển</span>
            <p class="text-lg font-bold font-mono text-[#0F172A] mt-1.5 tabular-nums">{{ number_format($ledgerStats['gross_volume']) }} đ</p>
            <span class="text-xs text-[#64748B] block mt-1">{{ $ledgerStats['total_escrow_tx_count'] }} giao dịch</span>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Đã giải ngân người bán</span>
            <p class="text-lg font-bold font-mono text-[#148F68] mt-1.5 tabular-nums">{{ number_format($ledgerStats['seller_released']) }} đ</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Đã hoàn tiền người mua</span>
            <p class="text-lg font-bold font-mono text-rose-600 mt-1.5 tabular-nums">{{ number_format($ledgerStats['buyer_refunded']) }} đ</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Phí bảo vệ sàn thu</span>
            <p class="text-lg font-bold font-mono text-[#0F172A] mt-1.5 tabular-nums">{{ number_format($ledgerStats['platform_fee_retained']) }} đ</p>
        </div>
    </div>

    <!-- Tabs & Filter Toolbar -->
    <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] space-y-4">
        <div class="flex flex-wrap gap-2 border-b border-[#E2E8F0] pb-3.5">
            <a href="{{ route('admin.escrow.index', ['tab' => 'escrow']) }}"
               class="px-3.5 py-2 text-xs font-semibold rounded-lg transition-colors {{ $tab === 'escrow' ? 'bg-[#148F68] text-white' : 'bg-[#F8FAFC] text-[#64748B] hover:text-[#0F172A] border border-[#E2E8F0]' }}">
                Giao dịch tạm giữ
            </a>
            <a href="{{ route('admin.escrow.index', ['tab' => 'wallet']) }}"
               class="px-3.5 py-2 text-xs font-semibold rounded-lg transition-colors {{ $tab === 'wallet' ? 'bg-[#148F68] text-white' : 'bg-[#F8FAFC] text-[#64748B] hover:text-[#0F172A] border border-[#E2E8F0]' }}">
                Biến động ví người bán
            </a>
        </div>

        <form method="GET" action="{{ route('admin.escrow.index') }}" class="flex flex-col md:flex-row gap-3">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="flex-1 relative">
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="{{ $tab === 'wallet' ? 'Tìm theo mã giao dịch ví, mã đơn hàng, tên người bán...' : 'Tìm theo mã giao dịch, mã đơn hàng, tên người mua hoặc người bán...' }}"
                       class="w-full pl-9 pr-3 py-2.5 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                <svg class="w-4 h-4 absolute left-3 top-3 text-[#64748B]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
            </div>

            @if($tab === 'escrow')
                <div class="flex items-center gap-2">
                    <select name="transaction_type" class="py-2.5 px-3 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                        <option value="">Tất cả nghiệp vụ</option>
                        <option value="HOLD" {{ request('transaction_type') === 'HOLD' ? 'selected' : '' }}>Tạm giữ tiền</option>
                        <option value="RELEASE" {{ request('transaction_type') === 'RELEASE' ? 'selected' : '' }}>Giải ngân người bán</option>
                        <option value="FULL_REFUND" {{ request('transaction_type') === 'FULL_REFUND' ? 'selected' : '' }}>Hoàn tiền toàn bộ</option>
                        <option value="PARTIAL_REFUND" {{ request('transaction_type') === 'PARTIAL_REFUND' ? 'selected' : '' }}>Hoàn một phần</option>
                    </select>
                    <button type="submit" class="px-4 py-2.5 text-sm font-semibold bg-[#148F68] text-white rounded-lg hover:bg-[#0F7655] transition-colors cursor-pointer">
                        Lọc
                    </button>
                    @if(request()->hasAny(['search', 'transaction_type']))
                        <a href="{{ route('admin.escrow.index', ['tab' => 'escrow']) }}" class="px-3.5 py-2.5 text-sm font-medium border border-[#E2E8F0] rounded-lg text-[#64748B] hover:bg-[#F8FAFC] hover:text-[#0F172A]">
                            Xóa lọc
                        </a>
                    @endif
                </div>
            @else
                <div class="flex items-center gap-2">
                    <select name="entry_type" class="py-2.5 px-3 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                        <option value="">Tất cả biến động</option>
                        <option value="CREDIT" {{ request('entry_type') === 'CREDIT' ? 'selected' : '' }}>Cộng tiền</option>
                        <option value="DEBIT" {{ request('entry_type') === 'DEBIT' ? 'selected' : '' }}>Trừ tiền</option>
                    </select>
                    <button type="submit" class="px-4 py-2.5 text-sm font-semibold bg-[#148F68] text-white rounded-lg hover:bg-[#0F7655] transition-colors cursor-pointer">
                        Lọc
                    </button>
                    @if(request()->hasAny(['search', 'entry_type']))
                        <a href="{{ route('admin.escrow.index', ['tab' => 'wallet']) }}" class="px-3.5 py-2.5 text-sm font-medium border border-[#E2E8F0] rounded-lg text-[#64748B] hover:bg-[#F8FAFC] hover:text-[#0F172A]">
                            Xóa lọc
                        </a>
                    @endif
                </div>
            @endif
        </form>
    </div>

    <!-- Data Table -->
    <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
        @if($tab === 'escrow')
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs font-semibold text-[#64748B]">
                            <th class="py-3.5 px-5">Mã giao dịch</th>
                            <th class="py-3.5 px-5">Đơn hàng</th>
                            <th class="py-3.5 px-5">Người mua / Người bán</th>
                            <th class="py-3.5 px-5 text-center">Nghiệp vụ</th>
                            <th class="py-3.5 px-5 text-right">Tổng giao dịch</th>
                            <th class="py-3.5 px-5 text-right">Giải ngân bán</th>
                            <th class="py-3.5 px-5 text-right">Hoàn tiền mua</th>
                            <th class="py-3.5 px-5 text-right">Phí sàn</th>
                            <th class="py-3.5 px-5">Thời gian</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E2E8F0]">
                        @forelse($escrowTransactions as $tx)
                            @php
                                $txLabel = match($tx->transaction_type) {
                                    'HOLD' => 'Tạm giữ',
                                    'RELEASE' => 'Giải ngân',
                                    'FULL_REFUND' => 'Hoàn toàn bộ',
                                    'PARTIAL_REFUND' => 'Hoàn một phần',
                                    default => $tx->transaction_type,
                                };
                                $txColor = match($tx->transaction_type) {
                                    'HOLD' => 'text-amber-700',
                                    'RELEASE' => 'text-[#148F68]',
                                    'FULL_REFUND' => 'text-rose-700',
                                    'PARTIAL_REFUND' => 'text-blue-700',
                                    default => 'text-[#64748B]',
                                };
                            @endphp
                            <tr class="hover:bg-[#F8FAFC] transition-colors">
                                <td class="py-4 px-5 font-mono text-xs font-semibold text-[#0F172A]">
                                    {{ $tx->transaction_code }}
                                    @if($tx->note)
                                        <div class="text-xs font-sans text-[#64748B] font-normal truncate max-w-[180px] mt-0.5" title="{{ $tx->note }}">
                                            {{ $tx->note }}
                                        </div>
                                    @endif
                                </td>
                                <td class="py-4 px-5 font-mono text-xs">
                                    @if($tx->order)
                                        <a href="{{ route('admin.orders.show', $tx->order_id) }}" class="font-semibold text-[#148F68] hover:underline">
                                            #{{ $tx->order->order_code }}
                                        </a>
                                    @else
                                        #{{ $tx->order_id }}
                                    @endif
                                </td>
                                <td class="py-4 px-5 text-xs">
                                    <p class="font-medium text-[#0F172A]">Mua: {{ $tx->buyer->full_name ?? 'Chưa rõ' }}</p>
                                    <p class="text-[#64748B] mt-0.5">Bán: {{ $tx->seller->full_name ?? 'Chưa rõ' }}</p>
                                </td>
                                <td class="py-4 px-5 text-center text-xs font-semibold {{ $txColor }}">
                                    {{ $txLabel }}
                                </td>
                                <td class="py-4 px-5 text-right font-mono text-xs font-bold text-[#0F172A] tabular-nums whitespace-nowrap">
                                    {{ number_format((float) $tx->gross_amount) }} đ
                                </td>
                                <td class="py-4 px-5 text-right font-mono text-xs text-[#148F68] tabular-nums font-semibold whitespace-nowrap">
                                    {{ (float) $tx->seller_released_amount > 0 ? number_format((float) $tx->seller_released_amount) . ' đ' : '—' }}
                                </td>
                                <td class="py-4 px-5 text-right font-mono text-xs text-rose-600 tabular-nums font-semibold whitespace-nowrap">
                                    {{ (float) $tx->buyer_refunded_amount > 0 ? number_format((float) $tx->buyer_refunded_amount) . ' đ' : '—' }}
                                </td>
                                <td class="py-4 px-5 text-right font-mono text-xs text-[#64748B] tabular-nums whitespace-nowrap">
                                    {{ (float) $tx->platform_fee_retained > 0 ? number_format((float) $tx->platform_fee_retained) . ' đ' : '—' }}
                                </td>
                                <td class="py-4 px-5 text-xs font-mono text-[#64748B] tabular-nums whitespace-nowrap">
                                    {{ $tx->created_at->format('d/m/Y H:i') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="py-10 text-center text-sm text-[#64748B]">
                                    Không tìm thấy giao dịch nào phù hợp.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($escrowTransactions->hasPages())
                <div class="p-4 border-t border-[#E2E8F0] bg-white">
                    {{ $escrowTransactions->links() }}
                </div>
            @endif
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs font-semibold text-[#64748B]">
                            <th class="py-3.5 px-5">Mã giao dịch</th>
                            <th class="py-3.5 px-5">Người bán</th>
                            <th class="py-3.5 px-5">Đơn hàng</th>
                            <th class="py-3.5 px-5 text-center">Loại biến động</th>
                            <th class="py-3.5 px-5 text-right">Số tiền</th>
                            <th class="py-3.5 px-5 text-right">Số dư trước &rarr; sau</th>
                            <th class="py-3.5 px-5">Nội dung</th>
                            <th class="py-3.5 px-5">Thời gian</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E2E8F0]">
                        @forelse($walletTransactions as $wtx)
                            <tr class="hover:bg-[#F8FAFC] transition-colors">
                                <td class="py-4 px-5 font-mono text-xs font-semibold text-[#0F172A]">
                                    {{ $wtx->wallet_tx_code }}
                                </td>
                                <td class="py-4 px-5 text-xs">
                                    <p class="font-medium text-[#0F172A]">{{ $wtx->seller->full_name ?? 'Chưa rõ' }}</p>
                                    <p class="text-[#64748B] mt-0.5">{{ $wtx->seller->email ?? '' }}</p>
                                </td>
                                <td class="py-4 px-5 font-mono text-xs">
                                    @if($wtx->order)
                                        <a href="{{ route('admin.orders.show', $wtx->order_id) }}" class="text-[#148F68] font-semibold hover:underline">
                                            #{{ $wtx->order->order_code }}
                                        </a>
                                    @else
                                        <span class="text-[#94A3B8]">—</span>
                                    @endif
                                </td>
                                <td class="py-4 px-5 text-center text-xs font-semibold">
                                    @if($wtx->entry_type === 'CREDIT')
                                        <span class="text-[#148F68]">Cộng tiền</span>
                                    @else
                                        <span class="text-rose-600">Trừ tiền</span>
                                    @endif
                                </td>
                                <td class="py-4 px-5 text-right font-mono text-xs font-bold {{ $wtx->entry_type === 'CREDIT' ? 'text-[#148F68]' : 'text-rose-600' }} tabular-nums whitespace-nowrap">
                                    {{ $wtx->entry_type === 'CREDIT' ? '+' : '-' }}{{ number_format((float) $wtx->amount) }} đ
                                </td>
                                <td class="py-4 px-5 text-right font-mono text-xs tabular-nums whitespace-nowrap">
                                    <span class="text-[#64748B]">{{ number_format((float) $wtx->balance_before) }}</span>
                                    &rarr;
                                    <strong class="text-[#0F172A]">{{ number_format((float) $wtx->balance_after) }} đ</strong>
                                </td>
                                <td class="py-4 px-5 text-xs text-[#64748B] max-w-[220px] truncate" title="{{ $wtx->description }}">
                                    {{ $wtx->description }}
                                </td>
                                <td class="py-4 px-5 text-xs font-mono text-[#64748B] tabular-nums whitespace-nowrap">
                                    {{ $wtx->created_at->format('d/m/Y H:i') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-10 text-center text-sm text-[#64748B]">
                                    Không tìm thấy biến động số dư ví nào.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($walletTransactions->hasPages())
                <div class="p-4 border-t border-[#E2E8F0] bg-white">
                    {{ $walletTransactions->links() }}
                </div>
            @endif
        @endif
    </div>
</div>
@endsection
