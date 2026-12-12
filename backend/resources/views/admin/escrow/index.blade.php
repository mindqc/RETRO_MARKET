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
            <span class="text-xs text-[#64748B] block mt-1">
                {{ number_format($ledgerStats['total_escrow_orders_count'] ?? 0) }} đơn hàng &bull; {{ number_format($ledgerStats['total_escrow_tx_count']) }} giao dịch
            </span>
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

        <form method="GET" action="{{ route('admin.escrow.index') }}" class="space-y-3">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="flex flex-col md:flex-row gap-3">
                <div class="flex-1 relative">
                    <input type="text" name="search" value="{{ request('search') }}"
                           placeholder="{{ $tab === 'wallet' ? 'Tìm theo mã giao dịch ví, mã đơn hàng, tên người bán...' : 'Tìm theo mã giao dịch, mã đơn hàng, tên người mua hoặc người bán...' }}"
                           class="w-full pl-9 pr-3 py-2.5 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                    <svg class="w-4 h-4 absolute left-3 top-3 text-[#64748B]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </div>

                @if($tab === 'escrow')
                    <div class="w-full md:w-52">
                        <select name="transaction_type" class="w-full py-2.5 px-3 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                            <option value="">Tất cả nghiệp vụ</option>
                            <option value="HOLD" {{ request('transaction_type') === 'HOLD' ? 'selected' : '' }}>Tạm giữ tiền</option>
                            <option value="RELEASE" {{ request('transaction_type') === 'RELEASE' ? 'selected' : '' }}>Giải ngân người bán</option>
                            <option value="FULL_REFUND" {{ request('transaction_type') === 'FULL_REFUND' ? 'selected' : '' }}>Hoàn tiền toàn bộ</option>
                            <option value="PARTIAL_REFUND" {{ request('transaction_type') === 'PARTIAL_REFUND' ? 'selected' : '' }}>Hoàn một phần</option>
                        </select>
                    </div>
                @else
                    <div class="w-full md:w-52">
                        <select name="entry_type" class="w-full py-2.5 px-3 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                            <option value="">Tất cả biến động</option>
                            <option value="CREDIT" {{ request('entry_type') === 'CREDIT' ? 'selected' : '' }}>Cộng tiền</option>
                            <option value="DEBIT" {{ request('entry_type') === 'DEBIT' ? 'selected' : '' }}>Trừ tiền</option>
                        </select>
                    </div>
                @endif
            </div>

            @include('admin.partials.time_filter', [
                'resetUrl' => route('admin.escrow.index', ['tab' => $tab]),
                'activeFilterKeys' => $tab === 'wallet'
                    ? ['search', 'entry_type']
                    : ['search', 'transaction_type'],
            ])
        </form>
    </div>

    <style>
        .escrow-order-row {
            cursor: pointer;
            transition: background-color 0.15s ease;
        }
        .escrow-order-row:hover {
            background-color: #F8FAFC;
        }
        .escrow-order-row.is-expanded {
            background-color: #F8FAFC;
        }
        .escrow-expand-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 28px;
            height: 28px;
            border-radius: 6px;
            border: 1px solid #E2E8F0;
            background-color: #FFFFFF;
            color: #475569;
            font-size: 13px;
            line-height: 1;
            cursor: pointer;
            transition: transform 0.2s ease, background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }
        .escrow-expand-btn:hover {
            background-color: #F1F5F9;
            border-color: #CBD5E1;
            color: #0F172A;
        }
        .escrow-expand-icon {
            display: inline-block;
            transition: transform 0.2s ease;
        }
        .escrow-order-row.is-expanded .escrow-expand-btn {
            background-color: #ECFDF5;
            border-color: #A7F3D0;
            color: #047857;
        }
        .escrow-order-row.is-expanded .escrow-expand-icon {
            transform: rotate(180deg);
        }
        .escrow-status-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            white-space: nowrap;
            padding: 4px 10px;
            border-radius: 9999px;
            font-size: 11.5px;
            font-weight: 600;
            line-height: 1.25;
            border: 1px solid transparent;
        }
        .escrow-status-hold {
            background-color: #FFFBEB;
            color: #B45309;
            border-color: #FDE68A;
        }
        .escrow-status-release {
            background-color: #ECFDF5;
            color: #047857;
            border-color: #A7F3D0;
        }
        .escrow-status-partial {
            background-color: #EFF6FF;
            color: #1D4ED8;
            border-color: #BFDBFE;
        }
        .escrow-status-refund {
            background-color: #FFF1F2;
            color: #BE123C;
            border-color: #FECDD3;
        }
        .escrow-status-debit {
            background-color: #FFF7ED;
            color: #C2410C;
            border-color: #FED7AA;
        }
        .escrow-timeline-wrap {
            padding: 16px 24px 18px 24px;
            background-color: #F8FAFC;
        }
        .escrow-timeline-list {
            position: relative;
            margin-top: 12px;
            padding-left: 20px;
        }
        .escrow-timeline-list::before {
            content: '';
            position: absolute;
            left: 5px;
            top: 8px;
            bottom: 8px;
            width: 2px;
            background-color: #CBD5E1;
        }
        .escrow-timeline-item {
            position: relative;
            padding: 10px 14px;
            margin-bottom: 10px;
            background-color: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 10px;
        }
        .escrow-timeline-item:last-child {
            margin-bottom: 0;
        }
        .escrow-timeline-dot {
            position: absolute;
            left: -20px;
            top: 16px;
            width: 12px;
            height: 12px;
            border-radius: 9999px;
            border: 2px solid #FFFFFF;
            box-shadow: 0 0 0 1px #CBD5E1;
        }
    </style>

    <!-- Data Table -->
    <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
        @if($tab === 'escrow')
            <div class="overflow-x-auto">
                <table class="w-full min-w-[1160px] text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs font-semibold text-[#64748B]">
                            <th class="py-3.5 pl-5 pr-4">Đơn hàng</th>
                            <th class="py-3.5 px-4">Người mua / Người bán</th>
                            <th class="py-3.5 px-4 text-center whitespace-nowrap">Trạng thái</th>
                            <th class="py-3.5 px-4 text-right whitespace-nowrap">Tổng giao dịch</th>
                            <th class="py-3.5 px-4 text-right whitespace-nowrap">Giải ngân bán</th>
                            <th class="py-3.5 px-4 text-right whitespace-nowrap">Phí vận chuyển</th>
                            <th class="py-3.5 px-4 text-right whitespace-nowrap">Hoàn tiền mua</th>
                            <th class="py-3.5 px-4 text-right whitespace-nowrap">Phí sàn</th>
                            <th class="py-3.5 px-4 whitespace-nowrap">Cập nhật lúc</th>
                            <th class="py-3.5 pl-2 pr-5 text-right whitespace-nowrap">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E2E8F0]">
                        @forelse($escrowOrders as $order)
                            @php
                                $summary = $order->escrow_summary ?? [];
                                $statusCode = strtoupper((string) ($summary['status'] ?? 'HOLD'));
                                [$statusLabel, $statusBadgeClass] = match($statusCode) {
                                    'HOLD' => ['Tạm giữ', 'escrow-status-hold'],
                                    'RELEASE' => ['Giải ngân', 'escrow-status-release'],
                                    'PARTIAL_REFUND' => ['Hoàn một phần', 'escrow-status-partial'],
                                    'FULL_REFUND', 'REFUND' => ['Hoàn toàn bộ', 'escrow-status-refund'],
                                    default => [$statusCode, 'escrow-status-hold'],
                                };

                                $buyerName = $order->buyer?->display_name ?? $order->buyer?->full_name ?? 'Chưa rõ';
                                $sellerName = $order->seller?->display_name ?? $order->seller?->full_name ?? 'Chưa rõ';
                                $grossAmount = (float) ($summary['gross_amount'] ?? 0);
                                $sellerReleased = (float) ($summary['seller_released_amount'] ?? 0);
                                $shippingFee = (float) ($summary['shipping_fee'] ?? $order->shipping_fee ?? 0);
                                $buyerRefunded = (float) ($summary['buyer_refunded_amount'] ?? 0);
                                $platformFee = (float) ($summary['platform_fee_retained'] ?? 0);
                                $updatedAt = $summary['updated_at'] ?? $order->updated_at;
                                $latestTxCode = $summary['latest_tx_code'] ?? null;
                                $timelineEvents = $summary['timeline'] ?? [];
                                $eventsCount = count($timelineEvents);
                            @endphp
                            <tr class="escrow-order-row" data-escrow-order-id="{{ $order->id }}" onclick="toggleEscrowDetail({{ $order->id }}, event)">
                                <td class="py-4 pl-5 pr-4 text-xs whitespace-nowrap">
                                    <a href="{{ route('admin.orders.show', $order->id) }}"
                                       onclick="event.stopPropagation()"
                                       class="font-mono font-bold text-[#148F68] hover:underline">
                                        #{{ $order->order_code }}
                                    </a>
                                    @if($latestTxCode)
                                        <div class="font-mono text-[11px] text-[#64748B] mt-0.5 flex items-center gap-1.5">
                                            <span>{{ $latestTxCode }}</span>
                                            @if($eventsCount > 1)
                                                <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-[#F1F5F9] text-[#475569] font-sans text-[10px] font-semibold">
                                                    {{ $eventsCount }} mốc
                                                </span>
                                            @endif
                                        </div>
                                    @endif
                                </td>
                                <td class="py-4 px-4 text-xs">
                                    <p class="font-medium text-[#0F172A]">Mua: {{ $buyerName }}</p>
                                    <p class="text-[#64748B] mt-0.5">Bán: {{ $sellerName }}</p>
                                </td>
                                <td class="py-4 px-4 text-center whitespace-nowrap">
                                    <span class="escrow-status-badge {{ $statusBadgeClass }}">
                                        {{ $statusLabel }}
                                    </span>
                                </td>
                                <td class="py-4 px-4 text-right font-mono text-xs font-bold text-[#0F172A] tabular-nums whitespace-nowrap">
                                    {{ number_format($grossAmount) }} đ
                                </td>
                                <td class="py-4 px-4 text-right font-mono text-xs text-[#148F68] tabular-nums font-semibold whitespace-nowrap">
                                    {{ $sellerReleased > 0 ? number_format($sellerReleased) . ' đ' : '—' }}
                                </td>
                                <td class="py-4 px-4 text-right font-mono text-xs text-[#334155] tabular-nums font-semibold whitespace-nowrap">
                                    {{ $shippingFee > 0 ? number_format($shippingFee) . ' đ' : '0 đ' }}
                                </td>
                                <td class="py-4 px-4 text-right font-mono text-xs text-rose-600 tabular-nums font-semibold whitespace-nowrap">
                                    {{ $buyerRefunded > 0 ? number_format($buyerRefunded) . ' đ' : '—' }}
                                </td>
                                <td class="py-4 px-4 text-right font-mono text-xs text-[#64748B] tabular-nums whitespace-nowrap">
                                    {{ $platformFee > 0 ? number_format($platformFee) . ' đ' : '—' }}
                                </td>
                                <td class="py-4 px-4 text-xs font-mono text-[#64748B] tabular-nums whitespace-nowrap">
                                    {{ $updatedAt ? \Illuminate\Support\Carbon::parse($updatedAt)->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') : '—' }}
                                </td>
                                <td class="py-4 pl-2 pr-5 text-right whitespace-nowrap">
                                    @php
                                        $authUser = auth()->user();
                                        $authRole = $authUser?->role instanceof \BackedEnum
                                            ? strtoupper((string) $authUser->role->value)
                                            : strtoupper((string) ($authUser?->role ?? ''));
                                        $isAdminUser = $authRole === 'ADMIN';
                                        $canApproveRelease = $isAdminUser && !empty($summary['can_manual_release']);
                                        $releaseAmount = (float) ($summary['release_amount'] ?? ($order->seller_net_amount > 0 ? $order->seller_net_amount : $order->item_subtotal));
                                    @endphp
                                    <div class="inline-flex items-center justify-end gap-2">
                                        @if($canApproveRelease)
                                            <button
                                                type="button"
                                                onclick="openEscrowReleaseModal(this, event)"
                                                data-action-url="{{ route('admin.escrow.release', $order->id) }}"
                                                data-order-code="#{{ $order->order_code }}"
                                                data-seller-name="{{ $sellerName }}"
                                                data-release-amount="{{ number_format($releaseAmount) }} đ"
                                                style="background-color: #0F6E50; color: #FFFFFF;"
                                                onmouseover="this.style.backgroundColor='#0B533C'"
                                                onmouseout="this.style.backgroundColor='#0F6E50'"
                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] font-semibold transition-colors cursor-pointer whitespace-nowrap border-0"
                                                title="Admin chủ động giải ngân tiền hàng cho người bán"
                                            >
                                                Giải ngân
                                            </button>
                                        @endif
                                        <button
                                            type="button"
                                            class="escrow-expand-btn"
                                            id="escrow-toggle-btn-{{ $order->id }}"
                                            aria-expanded="false"
                                            aria-controls="escrow-detail-{{ $order->id }}"
                                            title="Xem lịch sử dòng tiền"
                                            onclick="toggleEscrowDetail({{ $order->id }}, event, true)"
                                        >
                                            <span class="escrow-expand-icon">&#9662;</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Expandable Cashflow Timeline Row -->
                            <tr id="escrow-detail-{{ $order->id }}" class="escrow-detail-row" style="display: none;">
                                <td colspan="10" class="p-0">
                                    <div class="escrow-timeline-wrap">
                                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-2 border-b border-[#E2E8F0]">
                                            <div class="flex items-center gap-2">
                                                <span class="text-xs font-bold text-[#0F172A]">
                                                    Lịch sử dòng tiền đơn hàng #{{ $order->order_code }}
                                                </span>
                                                <span class="text-[11px] text-[#64748B]">
                                                    ({{ $eventsCount }} sự kiện, từ cũ đến mới)
                                                </span>
                                            </div>
                                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-[#475569] font-mono tabular-nums">
                                                <span>Tiền hàng: <strong class="text-[#0F172A]">{{ number_format((float) ($order->item_subtotal ?? 0)) }} đ</strong></span>
                                                <span>Phí ship: <strong class="text-[#334155]">{{ number_format($shippingFee) }} đ</strong></span>
                                                <span>Phí bảo vệ: <strong class="text-[#0F172A]">{{ number_format((float) ($order->buyer_protection_fee ?? 0)) }} đ</strong></span>
                                                @if((float) ($order->discount_amount ?? 0) > 0)
                                                    <span>Giảm giá: <strong class="text-[#148F68]">-{{ number_format((float) $order->discount_amount) }} đ</strong></span>
                                                @endif
                                            </div>
                                        </div>

                                        <div class="escrow-timeline-list">
                                            @foreach($timelineEvents as $ev)
                                                @php
                                                    $evType = strtoupper((string) ($ev['type'] ?? 'HOLD'));
                                                    [$evLabel, $evBadgeClass, $evDotColor] = match($evType) {
                                                        'HOLD' => ['Giữ tiền', 'escrow-status-hold', '#D97706'],
                                                        'RELEASE' => ['Giải ngân cho người bán', 'escrow-status-release', '#148F68'],
                                                        'PARTIAL_REFUND' => ['Hoàn một phần cho người mua', 'escrow-status-partial', '#2563EB'],
                                                        'FULL_REFUND', 'REFUND' => ['Hoàn tiền cho người mua', 'escrow-status-refund', '#E11D48'],
                                                        'WALLET_DEBIT' => ['Cấn trừ ví người bán', 'escrow-status-debit', '#EA580C'],
                                                        default => [$evType, 'escrow-status-hold', '#64748B'],
                                                    };
                                                    $evTime = !empty($ev['created_at'])
                                                        ? \Illuminate\Support\Carbon::parse($ev['created_at'])->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i')
                                                        : '—';
                                                @endphp
                                                <div class="escrow-timeline-item">
                                                    <span class="escrow-timeline-dot" style="background-color: {{ $evDotColor }};"></span>
                                                    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-2">
                                                        <div class="space-y-1 min-w-0">
                                                            <div class="flex flex-wrap items-center gap-2">
                                                                <span class="font-mono text-xs text-[#64748B] tabular-nums">{{ $evTime }}</span>
                                                                <span class="escrow-status-badge {{ $evBadgeClass }}">{{ $evLabel }}</span>
                                                                <span class="font-mono text-xs font-semibold text-[#0F172A]">{{ $ev['code'] ?? '—' }}</span>
                                                            </div>
                                                            @if(!empty($ev['note']))
                                                                <p class="text-xs text-[#475569]">
                                                                    {{ $ev['note'] }}
                                                                </p>
                                                            @endif
                                                        </div>

                                                        <div class="flex flex-wrap items-center lg:justify-end gap-2 font-mono text-xs tabular-nums shrink-0">
                                                            @if($evType === 'HOLD')
                                                                <span class="px-2.5 py-1 rounded-md bg-amber-50 border border-amber-200 text-amber-800 font-bold">
                                                                    Tạm giữ: {{ number_format((float) ($ev['gross_amount'] ?? 0)) }} đ
                                                                </span>
                                                            @elseif($evType === 'RELEASE')
                                                                <span class="px-2.5 py-1 rounded-md bg-emerald-50 border border-emerald-200 text-[#047857] font-bold">
                                                                    Tiền bán: {{ number_format((float) ($ev['seller_released_amount'] ?? 0)) }} đ
                                                                </span>
                                                                <span class="px-2.5 py-1 rounded-md bg-slate-100 border border-slate-200 text-[#334155] font-semibold">
                                                                    Phí vận chuyển: {{ number_format((float) ($ev['shipping_fee'] ?? $shippingFee)) }} đ
                                                                </span>
                                                                <span class="px-2.5 py-1 rounded-md bg-slate-50 border border-slate-200 text-[#475569] font-semibold">
                                                                    Phí sàn: {{ number_format((float) ($ev['platform_fee_retained'] ?? 0)) }} đ
                                                                </span>
                                                            @elseif($evType === 'PARTIAL_REFUND')
                                                                <span class="px-2.5 py-1 rounded-md bg-rose-50 border border-rose-200 text-rose-700 font-bold">
                                                                    Hoàn mua: {{ number_format((float) ($ev['buyer_refunded_amount'] ?? 0)) }} đ
                                                                </span>
                                                                @if((float) ($ev['seller_released_amount'] ?? 0) > 0)
                                                                    <span class="px-2.5 py-1 rounded-md bg-emerald-50 border border-emerald-200 text-[#047857] font-semibold">
                                                                        Tiền bán: {{ number_format((float) $ev['seller_released_amount']) }} đ
                                                                    </span>
                                                                @endif
                                                                @if((float) ($ev['platform_fee_retained'] ?? 0) > 0)
                                                                    <span class="px-2.5 py-1 rounded-md bg-slate-50 border border-slate-200 text-[#475569] font-semibold">
                                                                        Phí sàn: {{ number_format((float) $ev['platform_fee_retained']) }} đ
                                                                    </span>
                                                                @endif
                                                            @elseif(in_array($evType, ['FULL_REFUND', 'REFUND'], true))
                                                                <span class="px-2.5 py-1 rounded-md bg-rose-50 border border-rose-200 text-rose-700 font-bold">
                                                                    Hoàn mua: {{ number_format((float) ($ev['buyer_refunded_amount'] ?? 0)) }} đ
                                                                </span>
                                                            @elseif($evType === 'WALLET_DEBIT')
                                                                <span class="px-2.5 py-1 rounded-md bg-orange-50 border border-orange-200 text-orange-700 font-bold">
                                                                    Cấn trừ ví: -{{ number_format((float) ($ev['amount'] ?? 0)) }} đ
                                                                </span>
                                                                <span class="text-[11px] text-[#64748B]">
                                                                    ({{ number_format((float) ($ev['balance_before'] ?? 0)) }} &rarr; {{ number_format((float) ($ev['balance_after'] ?? 0)) }} đ)
                                                                </span>
                                                            @else
                                                                <span class="px-2.5 py-1 rounded-md bg-slate-50 border border-slate-200 text-[#0F172A] font-bold">
                                                                    {{ number_format((float) ($ev['gross_amount'] ?? 0)) }} đ
                                                                </span>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="py-10 text-center text-sm text-[#64748B]">
                                    Không tìm thấy đơn hàng giao dịch tạm giữ nào phù hợp.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($escrowOrders->hasPages())
                <div class="p-4 border-t border-[#E2E8F0] bg-white">
                    {{ $escrowOrders->links() }}
                </div>
            @endif

            @php
                $modalAuthUser = auth()->user();
                $modalAuthRole = $modalAuthUser?->role instanceof \BackedEnum
                    ? strtoupper((string) $modalAuthUser->role->value)
                    : strtoupper((string) ($modalAuthUser?->role ?? ''));
            @endphp
            @if($modalAuthRole === 'ADMIN')
                <!-- Modal xác nhận mã PIN giải ngân Escrow -->
                <div
                    id="escrow-release-pin-modal"
                    style="display: none; position: fixed; inset: 0; z-index: 60; background-color: rgba(15, 23, 42, 0.55); align-items: center; justify-content: center; padding: 16px;"
                    onclick="if (event.target === this) closeEscrowReleaseModal();"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="escrow-release-modal-title"
                >
                    <div class="bg-white rounded-2xl border border-[#E2E8F0] shadow-xl w-full max-w-md overflow-hidden" onclick="event.stopPropagation()">
                        <div class="px-6 py-4 border-b border-[#E2E8F0] flex items-center justify-between gap-3 bg-[#F8FAFC]">
                            <div class="flex items-center gap-2.5">
                                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-[#ECFDF5] text-[#0F6E50] border border-[#A7F3D0]">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                    </svg>
                                </span>
                                <h3 id="escrow-release-modal-title" class="text-sm font-bold text-[#0F172A]">
                                    Xác nhận giải ngân Escrow
                                </h3>
                            </div>
                            <button
                                type="button"
                                onclick="closeEscrowReleaseModal()"
                                class="text-[#64748B] hover:text-[#0F172A] p-1 rounded-lg cursor-pointer"
                                aria-label="Đóng hộp thoại"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>

                        <form id="escrow-release-pin-form" method="POST" action="">
                            @csrf
                            <div class="p-6 space-y-4">
                                <div class="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] p-4 space-y-2.5 text-xs">
                                    <div class="flex items-center justify-between gap-3">
                                        <span class="text-[#64748B]">Mã đơn hàng</span>
                                        <span id="escrow-modal-order-code" class="font-mono font-bold text-[#0F172A]">—</span>
                                    </div>
                                    <div class="flex items-center justify-between gap-3">
                                        <span class="text-[#64748B]">Người bán nhận tiền</span>
                                        <span id="escrow-modal-seller-name" class="font-semibold text-[#0F172A] text-right">—</span>
                                    </div>
                                    <div class="flex items-center justify-between gap-3 pt-2 border-t border-[#E2E8F0]">
                                        <span class="text-[#64748B] font-medium">Số tiền thực nhận</span>
                                        <span id="escrow-modal-release-amount" class="font-mono text-sm font-bold text-[#0F6E50] tabular-nums">—</span>
                                    </div>
                                </div>

                                <div>
                                    <label for="escrow-release-pin-input" class="block text-xs font-semibold text-[#0F172A] mb-1.5">
                                        Mã PIN bảo mật Quản trị viên (6 số)
                                    </label>
                                    <input
                                        type="password"
                                        id="escrow-release-pin-input"
                                        name="pin"
                                        inputmode="numeric"
                                        maxlength="6"
                                        autocomplete="off"
                                        required
                                        placeholder="Nhập mã PIN 6 số"
                                        class="w-full px-3.5 py-2.5 text-center font-mono text-base tracking-[0.35em] border border-[#CBD5E1] rounded-xl bg-white text-[#0F172A] placeholder:tracking-normal placeholder:font-sans placeholder:text-xs placeholder:text-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#0F6E50]/25 focus:border-[#0F6E50]"
                                    >
                                    <p class="text-[11px] text-[#64748B] mt-1.5">
                                        Tiền hàng sẽ được chuyển ngay vào số dư ví khả dụng của người bán và ghi nhận vào lịch sử sổ cái.
                                    </p>
                                </div>
                            </div>

                            <div class="px-6 py-4 bg-[#F8FAFC] border-t border-[#E2E8F0] flex items-center justify-end gap-2.5">
                                <button
                                    type="button"
                                    onclick="closeEscrowReleaseModal()"
                                    class="px-4 py-2 rounded-lg text-xs font-semibold text-[#475569] bg-white border border-[#CBD5E1] hover:bg-[#F1F5F9] transition-colors cursor-pointer"
                                >
                                    Hủy
                                </button>
                                <button
                                    type="submit"
                                    style="background-color: #0F6E50; color: #FFFFFF;"
                                    onmouseover="this.style.backgroundColor='#0B533C'"
                                    onmouseout="this.style.backgroundColor='#0F6E50'"
                                    class="px-4 py-2 rounded-lg text-xs font-semibold transition-colors cursor-pointer border-0"
                                >
                                    Xác nhận giải ngân
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif

            <script>
                function toggleEscrowDetail(orderId, event, fromButton) {
                    if (!fromButton && event && event.target && event.target.closest('a, button')) {
                        return;
                    }
                    if (fromButton && event) {
                        event.stopPropagation();
                    }

                    var detailRow = document.getElementById('escrow-detail-' + orderId);
                    var mainRow = document.querySelector('tr.escrow-order-row[data-escrow-order-id="' + orderId + '"]');
                    var toggleBtn = document.getElementById('escrow-toggle-btn-' + orderId);

                    if (!detailRow || !mainRow) {
                        return;
                    }

                    var isCurrentlyHidden = detailRow.style.display === 'none' || detailRow.style.display === '';
                    if (isCurrentlyHidden) {
                        detailRow.style.display = 'table-row';
                        mainRow.classList.add('is-expanded');
                        if (toggleBtn) {
                            toggleBtn.setAttribute('aria-expanded', 'true');
                        }
                    } else {
                        detailRow.style.display = 'none';
                        mainRow.classList.remove('is-expanded');
                        if (toggleBtn) {
                            toggleBtn.setAttribute('aria-expanded', 'false');
                        }
                    }
                }

                function openEscrowReleaseModal(button, event) {
                    if (event) {
                        event.stopPropagation();
                    }
                    var modal = document.getElementById('escrow-release-pin-modal');
                    var form = document.getElementById('escrow-release-pin-form');
                    var pinInput = document.getElementById('escrow-release-pin-input');
                    if (!modal || !form || !button) {
                        return;
                    }

                    form.action = button.dataset.actionUrl || '';
                    var orderEl = document.getElementById('escrow-modal-order-code');
                    var sellerEl = document.getElementById('escrow-modal-seller-name');
                    var amountEl = document.getElementById('escrow-modal-release-amount');
                    if (orderEl) orderEl.textContent = button.dataset.orderCode || '—';
                    if (sellerEl) sellerEl.textContent = button.dataset.sellerName || '—';
                    if (amountEl) amountEl.textContent = button.dataset.releaseAmount || '—';

                    if (pinInput) {
                        pinInput.value = '';
                    }
                    modal.style.display = 'flex';
                    if (pinInput) {
                        setTimeout(function () { pinInput.focus(); }, 30);
                    }
                }

                function closeEscrowReleaseModal() {
                    var modal = document.getElementById('escrow-release-pin-modal');
                    var pinInput = document.getElementById('escrow-release-pin-input');
                    if (pinInput) {
                        pinInput.value = '';
                    }
                    if (modal) {
                        modal.style.display = 'none';
                    }
                }

                document.addEventListener('keydown', function (event) {
                    if (event.key === 'Escape') {
                        closeEscrowReleaseModal();
                    }
                });
            </script>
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
                                <td class="py-4 px-5 text-center text-xs font-semibold whitespace-nowrap">
                                    @php
                                        $wtxType = strtoupper((string) $wtx->entry_type);
                                    @endphp
                                    @if($wtxType === 'CREDIT')
                                        <span class="text-[#148F68]">Cộng tiền</span>
                                    @elseif(in_array($wtxType, ['DISPUTE_CLAWBACK', 'REFUND_DEDUCTION'], true))
                                        <span class="text-rose-600">Khấu trừ khiếu nại</span>
                                    @elseif($wtxType === 'WITHDRAWAL')
                                        <span class="text-amber-700">Rút tiền</span>
                                    @else
                                        <span class="text-rose-600">Trừ tiền</span>
                                    @endif
                                </td>
                                <td class="py-4 px-5 text-right font-mono text-xs font-bold {{ $wtxType === 'CREDIT' ? 'text-[#148F68]' : 'text-rose-600' }} tabular-nums whitespace-nowrap">
                                    {{ $wtxType === 'CREDIT' ? '+' : '-' }}{{ number_format(abs((float) $wtx->amount)) }} đ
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
