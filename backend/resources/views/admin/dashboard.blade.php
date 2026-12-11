@extends('layouts.admin')

@section('title', 'Tổng quan')
@section('header_title', 'Tổng quan')

@section('content')
@php
    $roleRaw = $user->role instanceof \BackedEnum
        ? strtolower((string) $user->role->value)
        : strtolower((string) ($user->role ?? ''));
    $roleLabel = match ($roleRaw) {
        'admin' => 'Quản trị viên',
        'moderator' => 'Kiểm duyệt viên',
        'support' => 'Nhân viên hỗ trợ',
        default => 'Nhân viên',
    };
    $roleBadgeClass = $isAdmin
        ? 'bg-emerald-50 text-[#148F68] border-emerald-200'
        : 'bg-amber-50 text-amber-700 border-amber-200';
@endphp

<div class="space-y-6">
    <!-- Header Bar: Welcome, Role Label & Date Range Filter -->
    <div class="bg-white rounded-xl p-6 border border-[#E2E8F0] flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2.5">
                <h3 class="text-2xl font-bold text-[#0F172A]">
                    Xin chào, {{ $user->display_name }}
                </h3>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-semibold border {{ $roleBadgeClass }}">
                    {{ $roleLabel }}
                </span>
            </div>
            <p class="text-sm text-[#64748B] mt-1">
                Tổng quan vận hành sàn izithrift &middot; Kỳ thống kê: <span class="font-semibold text-[#0F172A]">{{ $rangeLabel }}</span>
            </p>
        </div>

        <div class="inline-flex items-center p-1 bg-[#F8FAFC] border border-[#E2E8F0] rounded-lg self-start md:self-auto">
            @foreach ([
                '7d' => '7 ngày',
                '30d' => '30 ngày',
                'all' => 'Tất cả',
            ] as $rangeKey => $rangeText)
                @php $isActiveRange = ($range === $rangeKey); @endphp
                <a href="{{ route('admin.dashboard', ['range' => $rangeKey]) }}"
                   class="px-3.5 py-1.5 text-xs font-semibold rounded-md transition-colors {{ $isActiveRange ? 'bg-[#148F68] text-white shadow-xs' : 'text-[#64748B] hover:text-[#0F172A] hover:bg-white' }}">
                    {{ $rangeText }}
                </a>
            @endforeach
        </div>
    </div>

    <!-- Row 1: Action Queue — Immediate Tasks (Both Admin & Moderator) -->
    <div>
        <div class="flex items-center justify-between mb-3">
            <h4 class="text-sm font-bold text-[#0F172A] uppercase tracking-wide">Việc cần xử lý ngay</h4>
            <span class="text-xs text-[#64748B]">Dữ liệu thời gian thực</span>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <a href="{{ route('admin.moderation.products.index') }}"
               class="group bg-white rounded-xl p-5 border border-[#E2E8F0] hover:border-rose-300 hover:shadow-sm transition-all flex items-center justify-between gap-4">
                <div>
                    <span class="text-xs font-semibold text-[#64748B]">Sản phẩm chờ duyệt</span>
                    <div class="mt-2 flex items-baseline gap-2">
                        <span class="text-3xl font-bold tabular-nums {{ ($actionQueue['pending_products'] ?? 0) > 0 ? 'text-rose-600' : 'text-[#0F172A]' }}">
                            {{ number_format($actionQueue['pending_products'] ?? 0, 0, ',', '.') }}
                        </span>
                        <span class="text-xs text-[#64748B]">bài đăng</span>
                    </div>
                    <span class="inline-flex items-center gap-1 text-xs font-semibold text-[#148F68] mt-2 group-hover:underline">
                        Mở hàng đợi duyệt &rarr;
                    </span>
                </div>
                <span class="w-12 h-12 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
                    </svg>
                </span>
            </a>

            <a href="{{ route('admin.disputes.index', ['status' => 'PENDING']) }}"
               class="group bg-white rounded-xl p-5 border border-[#E2E8F0] hover:border-amber-300 hover:shadow-sm transition-all flex items-center justify-between gap-4">
                <div>
                    <span class="text-xs font-semibold text-[#64748B]">Khiếu nại chờ xử lý</span>
                    <div class="mt-2 flex items-baseline gap-2">
                        <span class="text-3xl font-bold tabular-nums {{ ($actionQueue['open_disputes'] ?? 0) > 0 ? 'text-amber-600' : 'text-[#0F172A]' }}">
                            {{ number_format($actionQueue['open_disputes'] ?? 0, 0, ',', '.') }}
                        </span>
                        <span class="text-xs text-[#64748B]">hồ sơ</span>
                    </div>
                    <span class="inline-flex items-center gap-1 text-xs font-semibold text-[#148F68] mt-2 group-hover:underline">
                        Xem tranh chấp &amp; khiếu nại &rarr;
                    </span>
                </div>
                <span class="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 6l3 1m0 0l-3 9a5.002 5.002 0 006.001 0M6 7l3 9M6 7l6-2m6 2l3-1m-3 1l-3 9a5.002 5.002 0 006.001 0M18 7l3 9m-3-9l-6-2m0-2v2m0 16V5m0 16H9m3 0h3"/>
                    </svg>
                </span>
            </a>

            <a href="{{ route('admin.auctions.index', ['status' => 'LIVE']) }}"
               class="group bg-white rounded-xl p-5 border border-[#E2E8F0] hover:border-emerald-300 hover:shadow-sm transition-all flex items-center justify-between gap-4">
                <div>
                    <span class="text-xs font-semibold text-[#64748B]">Đấu giá đang chạy</span>
                    <div class="mt-2 flex items-baseline gap-2">
                        <span class="text-3xl font-bold tabular-nums text-[#148F68]">
                            {{ number_format($actionQueue['live_auctions'] ?? 0, 0, ',', '.') }}
                        </span>
                        <span class="text-xs text-[#64748B]">phiên LIVE</span>
                    </div>
                    <span class="inline-flex items-center gap-1 text-xs font-semibold text-[#148F68] mt-2 group-hover:underline">
                        Giám sát phòng đấu giá &rarr;
                    </span>
                </div>
                <span class="w-12 h-12 rounded-xl bg-emerald-50 text-[#148F68] flex items-center justify-center shrink-0">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                    </svg>
                </span>
            </a>
        </div>
    </div>

    <!-- Row 2: Financial Overview (STRICTLY ADMIN ONLY) -->
    @if ($isAdmin && $financialMetrics !== null)
        <div>
            <div class="flex items-center justify-between mb-3">
                <h4 class="text-sm font-bold text-[#0F172A] uppercase tracking-wide">Tổng quan Tài chính</h4>
                <span class="text-xs text-[#64748B]">Chỉ hiển thị với Quản trị viên</span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <!-- GMV -->
                <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold text-[#64748B]">Tổng GMV</span>
                        <span class="p-2 bg-emerald-50 text-[#148F68] rounded-lg">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                        </span>
                    </div>
                    <div class="mt-3 flex items-baseline gap-1">
                        <span class="text-2xl font-bold font-mono tabular-nums text-[#0F172A]">
                            {{ number_format($financialMetrics['gmv'] ?? 0, 0, ',', '.') }}
                        </span>
                        <span class="text-xs font-semibold text-[#64748B]">đ</span>
                    </div>
                    <p class="text-[11px] text-[#64748B] mt-2">
                        Từ {{ number_format($financialMetrics['gmv_orders_count'] ?? 0, 0, ',', '.') }} đơn đã thanh toán / hoàn tất (trừ đơn hủy)
                    </p>
                </div>

                <!-- Platform Revenue -->
                <div class="bg-white rounded-xl p-5 border border-emerald-200 bg-emerald-50/20">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold text-[#0F7655]">Doanh thu sàn thu được</span>
                        <span class="p-2 bg-emerald-100 text-[#0F7655] rounded-lg">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/>
                            </svg>
                        </span>
                    </div>
                    <div class="mt-3 flex items-baseline gap-1">
                        <span class="text-2xl font-bold font-mono tabular-nums text-[#0F7655]">
                            {{ number_format($financialMetrics['platform_revenue'] ?? 0, 0, ',', '.') }}
                        </span>
                        <span class="text-xs font-semibold text-[#0F7655]">đ</span>
                    </div>
                    <p class="text-[11px] text-[#64748B] mt-2">
                        Nguồn: Phí bảo vệ người mua (buyer_protection_fee) từ {{ number_format($financialMetrics['completed_revenue_orders_count'] ?? 0, 0, ',', '.') }} đơn hoàn tất
                    </p>
                </div>

                <!-- Escrow Holding -->
                <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold text-[#64748B]">Tiền đang tạm giữ</span>
                        <span class="p-2 bg-amber-50 text-amber-600 rounded-lg">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                            </svg>
                        </span>
                    </div>
                    <div class="mt-3 flex items-baseline gap-1">
                        <span class="text-2xl font-bold font-mono tabular-nums text-[#0F172A]">
                            {{ number_format($financialMetrics['escrow_holding'] ?? 0, 0, ',', '.') }}
                        </span>
                        <span class="text-xs font-semibold text-[#64748B]">đ</span>
                    </div>
                    <p class="text-[11px] text-[#64748B] mt-2">
                        Đang tạm giữ Escrow trên {{ number_format($financialMetrics['escrow_holding_count'] ?? 0, 0, ',', '.') }} đơn hiện hành
                    </p>
                </div>

                <!-- AOV -->
                <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold text-[#64748B]">Giá trị đơn trung bình</span>
                        <span class="p-2 bg-blue-50 text-blue-600 rounded-lg">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
                            </svg>
                        </span>
                    </div>
                    <div class="mt-3 flex items-baseline gap-1">
                        <span class="text-2xl font-bold font-mono tabular-nums text-[#0F172A]">
                            {{ number_format($financialMetrics['aov'] ?? 0, 0, ',', '.') }}
                        </span>
                        <span class="text-xs font-semibold text-[#64748B]">đ</span>
                    </div>
                    <p class="text-[11px] text-[#64748B] mt-2">
                        AOV = Tổng GMV / Số đơn thành công
                    </p>
                </div>
            </div>
        </div>
    @endif

    <!-- Row 3: Order Performance, Quality, Auction & Growth (Both Roles) -->
    <div>
        <div class="flex items-center justify-between mb-3">
            <h4 class="text-sm font-bold text-[#0F172A] uppercase tracking-wide">Hiệu suất Đơn hàng &amp; Đấu giá</h4>
            <span class="text-xs text-[#64748B]">Kỳ thống kê: {{ $rangeLabel }}</span>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <!-- Total Orders + Breakdown -->
            <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-[#64748B]">Tổng số đơn hàng</span>
                    <span class="p-2 bg-slate-100 text-[#0F172A] rounded-lg">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/>
                        </svg>
                    </span>
                </div>
                <div class="mt-2.5">
                    <span class="text-2xl font-bold tabular-nums text-[#0F172A]">
                        {{ number_format($orderMetrics['total_orders'] ?? 0, 0, ',', '.') }}
                    </span>
                </div>
                <div class="mt-3 pt-2.5 border-t border-[#F1F5F9] grid grid-cols-2 gap-y-1 text-[11px]">
                    <span class="text-[#148F68] font-medium">Hoàn tất: <strong class="tabular-nums">{{ number_format($orderMetrics['completed_orders'] ?? 0) }}</strong></span>
                    <span class="text-blue-600 font-medium">Đang xử lý: <strong class="tabular-nums">{{ number_format($orderMetrics['processing_orders'] ?? 0) }}</strong></span>
                    <span class="text-[#64748B] font-medium">Đã hủy: <strong class="tabular-nums">{{ number_format($orderMetrics['cancelled_orders'] ?? 0) }}</strong></span>
                    <span class="text-rose-600 font-medium">Khiếu nại: <strong class="tabular-nums">{{ number_format($orderMetrics['disputed_orders'] ?? 0) }}</strong></span>
                </div>
            </div>

            <!-- Completion & Dispute Rate -->
            <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-[#64748B]">Tỷ lệ hoàn tất / Khiếu nại</span>
                    <span class="p-2 bg-emerald-50 text-[#148F68] rounded-lg">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </span>
                </div>
                <div class="mt-2.5 flex items-baseline gap-2">
                    <span class="text-2xl font-bold tabular-nums text-[#148F68]">
                        {{ number_format($orderMetrics['completion_rate'] ?? 0, 1) }}%
                    </span>
                    <span class="text-xs text-[#64748B]">hoàn tất</span>
                </div>
                <div class="mt-3 pt-2.5 border-t border-[#F1F5F9] flex items-center justify-between text-xs">
                    <span class="text-[#64748B]">Tỷ lệ phát sinh khiếu nại</span>
                    <span class="font-bold tabular-nums {{ ($orderMetrics['dispute_rate'] ?? 0) > 5 ? 'text-rose-600' : 'text-[#0F172A]' }}">
                        {{ number_format($orderMetrics['dispute_rate'] ?? 0, 1) }}%
                    </span>
                </div>
            </div>

            <!-- Auction Performance -->
            <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-[#64748B]">Hiệu suất Đấu giá</span>
                    <span class="p-2 bg-amber-50 text-amber-600 rounded-lg">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                        </svg>
                    </span>
                </div>
                <div class="mt-2.5 flex items-baseline gap-2">
                    <span class="text-2xl font-bold tabular-nums text-[#0F172A]">
                        {{ number_format($growthMetrics['total_auctions'] ?? 0, 0, ',', '.') }}
                    </span>
                    <span class="text-xs text-[#64748B]">phiên ({{ number_format($growthMetrics['live_auctions'] ?? 0) }} LIVE)</span>
                </div>
                <div class="mt-3 pt-2.5 border-t border-[#F1F5F9] flex items-center justify-between text-[11px] text-[#64748B]">
                    <span>Lượt bid: <strong class="text-[#0F172A] tabular-nums">{{ number_format($growthMetrics['total_bids'] ?? 0) }}</strong></span>
                    <span>Có người mua: <strong class="text-[#148F68] tabular-nums">{{ number_format($growthMetrics['auction_conversion_rate'] ?? 0, 1) }}%</strong></span>
                </div>
            </div>

            <!-- Active Users -->
            <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-[#64748B]">Tài khoản hoạt động</span>
                    <span class="p-2 bg-blue-50 text-blue-600 rounded-lg">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                    </span>
                </div>
                <div class="mt-2.5 flex items-baseline gap-1.5">
                    <span class="text-2xl font-bold tabular-nums text-[#0F172A]">
                        {{ number_format($growthMetrics['active_users'] ?? 0, 0, ',', '.') }}
                    </span>
                    <span class="text-xs text-[#64748B]">/ {{ number_format($growthMetrics['total_users'] ?? 0, 0, ',', '.') }} tài khoản</span>
                </div>
                <div class="mt-3 pt-2.5 border-t border-[#F1F5F9] flex items-center justify-between text-[11px] text-[#64748B]">
                    <span>Đăng ký mới ({{ $rangeLabel }})</span>
                    <strong class="text-[#0F172A] tabular-nums">+{{ number_format($growthMetrics['new_users_in_range'] ?? 0) }}</strong>
                </div>
            </div>
        </div>
    </div>

    <!-- Charts Section (Role-Scoped via Chart.js CDN) -->
    @if ($isAdmin && $revenueChartData !== null)
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div class="lg:col-span-2 bg-white rounded-xl border border-[#E2E8F0] p-5">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-4">
                    <div>
                        <h4 class="text-sm font-bold text-[#0F172A]">GMV, Doanh thu sàn &amp; Số lượng đơn</h4>
                        <p class="text-xs text-[#64748B] mt-0.5">Biểu đồ kết hợp theo kỳ {{ $rangeLabel }}</p>
                    </div>
                </div>
                <div class="relative h-72 w-full">
                    <canvas id="adminRevenueComboChart"></canvas>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-[#E2E8F0] p-5 flex flex-col">
                <div class="mb-4">
                    <h4 class="text-sm font-bold text-[#0F172A]">Tỷ trọng nguồn đơn hàng</h4>
                    <p class="text-xs text-[#64748B] mt-0.5">Mua ngay vs. Đấu giá ({{ $rangeLabel }})</p>
                </div>
                <div class="relative h-64 w-full flex-1">
                    <canvas id="adminOrderSourceChart"></canvas>
                </div>
            </div>
        </div>
    @elseif ($moderatorChartData !== null)
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div class="lg:col-span-2 bg-white rounded-xl border border-[#E2E8F0] p-5">
                <div class="mb-4">
                    <h4 class="text-sm font-bold text-[#0F172A]">Số lượng đơn hàng &amp; Bài duyệt theo ngày</h4>
                    <p class="text-xs text-[#64748B] mt-0.5">Theo dõi khối lượng xử lý nghiệp vụ ({{ $rangeLabel }})</p>
                </div>
                <div class="relative h-72 w-full">
                    <canvas id="staffOperationalBarChart"></canvas>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-[#E2E8F0] p-5 flex flex-col">
                <div class="mb-4">
                    <h4 class="text-sm font-bold text-[#0F172A]">Phân bổ trạng thái đơn hàng</h4>
                    <p class="text-xs text-[#64748B] mt-0.5">Tình trạng xử lý đơn ({{ $rangeLabel }})</p>
                </div>
                <div class="relative h-64 w-full flex-1">
                    <canvas id="staffOrderStatusChart"></canvas>
                </div>
            </div>
        </div>
    @endif

    <!-- Recent Activity Table -->
    <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
        <div class="px-6 py-4 border-b border-[#E2E8F0] flex items-center justify-between">
            <div>
                <h4 class="text-base font-bold text-[#0F172A]">Hoạt động gần đây</h4>
                @if (!$isAdmin)
                    <p class="text-xs text-[#64748B] mt-0.5">Chỉ hiển thị thao tác nghiệp vụ kiểm duyệt và xử lý đơn / khiếu nại</p>
                @endif
            </div>
            @if ($isAdmin)
                <a href="{{ route('admin.audit_logs.index') }}" class="text-xs font-semibold text-[#148F68] hover:underline">
                    Xem toàn bộ nhật ký &rarr;
                </a>
            @endif
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs text-[#64748B] font-semibold">
                        <th class="py-3.5 px-6">Thời gian</th>
                        <th class="py-3.5 px-6">Nhân viên</th>
                        <th class="py-3.5 px-6">Vai trò</th>
                        <th class="py-3.5 px-6">Thao tác</th>
                        <th class="py-3.5 px-6">Mục tác động</th>
                        @if ($isAdmin)
                            <th class="py-3.5 px-6">Địa chỉ IP</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0]">
                    @forelse ($recentActivities as $log)
                        @php
                            $actorRoleText = match (strtolower((string) $log->actor_role)) {
                                'admin' => 'Quản trị viên',
                                'moderator' => 'Kiểm duyệt viên',
                                'support' => 'Nhân viên hỗ trợ',
                                'registered_user' => 'Người dùng',
                                default => $log->actor_role,
                            };
                        @endphp
                        <tr class="hover:bg-[#F8FAFC] transition-colors">
                            <td class="py-4 px-6 font-mono text-xs text-[#64748B] tabular-nums whitespace-nowrap">
                                {{ $log->created_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s') ?? '---' }}
                            </td>
                            <td class="py-4 px-6 font-medium text-[#0F172A]">
                                {{ $log->actor?->display_name ?? 'Hệ thống' }}
                            </td>
                            <td class="py-4 px-6 text-xs text-[#64748B] whitespace-nowrap">
                                {{ $actorRoleText }}
                            </td>
                            <td class="py-4 px-6 font-mono text-xs font-medium text-[#148F68]">
                                {{ $log->action }}
                            </td>
                            <td class="py-4 px-6 text-xs text-[#0F172A]">
                                {{ $log->target_type }} #{{ $log->target_id }}
                            </td>
                            @if ($isAdmin)
                                <td class="py-4 px-6 font-mono text-xs text-[#64748B]">
                                    {{ $log->ip_address ?? '127.0.0.1' }}
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $isAdmin ? 6 : 5 }}" class="py-10 px-6 text-center text-sm text-[#64748B]">
                                Chưa có hoạt động nào được ghi nhận.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
@if ($isAdmin && $revenueChartData !== null)
    <script>
        (function () {
            if (typeof Chart === 'undefined') return;
            const chartData = @json($revenueChartData);
            const formatVnd = (val) => new Intl.NumberFormat('vi-VN').format(Math.round(val || 0)) + ' đ';

            const comboEl = document.getElementById('adminRevenueComboChart');
            if (comboEl) {
                new Chart(comboEl, {
                    data: {
                        labels: chartData.labels || [],
                        datasets: [
                            {
                                type: 'bar',
                                label: 'GMV (đ)',
                                data: chartData.gmv || [],
                                backgroundColor: 'rgba(20, 143, 104, 0.78)',
                                borderRadius: 5,
                                maxBarThickness: 28,
                                yAxisID: 'yMoney',
                            },
                            {
                                type: 'bar',
                                label: 'Doanh thu sàn (đ)',
                                data: chartData.platform_revenue || [],
                                backgroundColor: 'rgba(217, 119, 6, 0.85)',
                                borderRadius: 5,
                                maxBarThickness: 28,
                                yAxisID: 'yMoney',
                            },
                            {
                                type: 'line',
                                label: 'Số lượng đơn',
                                data: chartData.order_counts || [],
                                borderColor: '#0F172A',
                                backgroundColor: '#0F172A',
                                borderWidth: 2,
                                tension: 0.3,
                                pointRadius: 3,
                                yAxisID: 'yCount',
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { position: 'top', labels: { boxWidth: 12, font: { size: 11 } } },
                            tooltip: {
                                callbacks: {
                                    label: function (ctx) {
                                        if (ctx.dataset.yAxisID === 'yMoney') {
                                            return ctx.dataset.label + ': ' + formatVnd(ctx.parsed.y);
                                        }
                                        return ctx.dataset.label + ': ' + (ctx.parsed.y || 0) + ' đơn';
                                    },
                                },
                            },
                        },
                        scales: {
                            x: { grid: { display: false }, ticks: { font: { size: 11 } } },
                            yMoney: {
                                type: 'linear',
                                position: 'left',
                                beginAtZero: true,
                                grid: { color: '#F1F5F9' },
                                ticks: {
                                    font: { size: 11 },
                                    callback: (v) => new Intl.NumberFormat('vi-VN', { notation: 'compact' }).format(v) + 'đ',
                                },
                            },
                            yCount: {
                                type: 'linear',
                                position: 'right',
                                beginAtZero: true,
                                grid: { drawOnChartArea: false },
                                ticks: { precision: 0, font: { size: 11 } },
                            },
                        },
                    },
                });
            }

            const sourceEl = document.getElementById('adminOrderSourceChart');
            if (sourceEl && chartData.source_breakdown) {
                new Chart(sourceEl, {
                    type: 'doughnut',
                    data: {
                        labels: chartData.source_breakdown.labels || ['Mua ngay', 'Đấu giá'],
                        datasets: [{
                            data: chartData.source_breakdown.counts || [0, 0],
                            backgroundColor: ['#148F68', '#D97706'],
                            borderWidth: 2,
                            borderColor: '#FFFFFF',
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '62%',
                        plugins: {
                            legend: { position: 'bottom', labels: { padding: 14, boxWidth: 12, font: { size: 12 } } },
                        },
                    },
                });
            }
        })();
    </script>
@elseif ($moderatorChartData !== null)
    <script>
        (function () {
            if (typeof Chart === 'undefined') return;
            const staffData = @json($moderatorChartData);

            const opEl = document.getElementById('staffOperationalBarChart');
            if (opEl) {
                new Chart(opEl, {
                    type: 'bar',
                    data: {
                        labels: staffData.labels || [],
                        datasets: [
                            {
                                label: 'Đơn hàng mới',
                                data: staffData.order_counts || [],
                                backgroundColor: 'rgba(20, 143, 104, 0.8)',
                                borderRadius: 5,
                                maxBarThickness: 26,
                            },
                            {
                                label: 'Bài duyệt sản phẩm',
                                data: staffData.moderation_counts || [],
                                backgroundColor: 'rgba(59, 130, 246, 0.8)',
                                borderRadius: 5,
                                maxBarThickness: 26,
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { position: 'top', labels: { boxWidth: 12, font: { size: 11 } } },
                        },
                        scales: {
                            x: { grid: { display: false }, ticks: { font: { size: 11 } } },
                            y: {
                                beginAtZero: true,
                                grid: { color: '#F1F5F9' },
                                ticks: { precision: 0, font: { size: 11 } },
                            },
                        },
                    },
                });
            }

            const statusEl = document.getElementById('staffOrderStatusChart');
            if (statusEl && staffData.status_breakdown) {
                new Chart(statusEl, {
                    type: 'doughnut',
                    data: {
                        labels: staffData.status_breakdown.labels || [],
                        datasets: [{
                            data: staffData.status_breakdown.counts || [],
                            backgroundColor: ['#148F68', '#3B82F6', '#94A3B8', '#E11D48'],
                            borderWidth: 2,
                            borderColor: '#FFFFFF',
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '62%',
                        plugins: {
                            legend: { position: 'bottom', labels: { padding: 14, boxWidth: 12, font: { size: 12 } } },
                        },
                    },
                });
            }
        })();
    </script>
@endif
@endsection
