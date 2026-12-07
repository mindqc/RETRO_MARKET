@extends('layouts.admin')

@section('title', 'Tổng quan')
@section('header_title', 'Tổng quan')

@section('content')
@php
    $roleLabel = match($user->role?->value) {
        'admin' => 'Quản trị viên',
        'moderator' => 'Kiểm duyệt viên',
        'support' => 'Nhân viên hỗ trợ',
        default => 'Nhân viên',
    };
@endphp

<div class="space-y-8">
    <!-- Welcome Card -->
    <div class="bg-white rounded-xl p-6 border border-[#E2E8F0] flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <h3 class="text-2xl font-bold text-[#0F172A]">
                Xin chào, {{ $user->display_name }}
            </h3>
            <p class="text-sm text-[#64748B] mt-1">
                {{ $roleLabel }} &middot; Quản lý hoạt động hàng ngày trên izithrift
            </p>
        </div>
    </div>

    <!-- Role-Scoped Operational Metrics Grid -->
    <div>
        <h4 class="text-base font-bold text-[#0F172A] mb-4">Chỉ số hoạt động</h4>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            @if ($user->role->value === 'admin')
                <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-[#64748B]">Tổng giá trị đơn hoàn tất</span>
                        <span class="p-2 bg-emerald-50 text-[#148F68] rounded-lg">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                        </span>
                    </div>
                    <div class="mt-3">
                        <span class="text-2xl font-bold tabular-nums text-[#0F172A]">
                            {{ number_format($metrics['total_gmv'] ?? 0, 0, ',', '.') }}
                        </span>
                        <span class="text-xs text-[#64748B] ml-1">đ</span>
                    </div>
                </div>

                <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-[#64748B]">Tiền đang tạm giữ</span>
                        <span class="p-2 bg-amber-50 text-amber-600 rounded-lg">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                            </svg>
                        </span>
                    </div>
                    <div class="mt-3">
                        <span class="text-2xl font-bold tabular-nums text-[#0F172A]">
                            {{ number_format($metrics['active_escrow_amount'] ?? 0, 0, ',', '.') }}
                        </span>
                        <span class="text-xs text-[#64748B] ml-1">đ</span>
                    </div>
                </div>

                <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-[#64748B]">Tài khoản hoạt động</span>
                        <span class="p-2 bg-blue-50 text-blue-600 rounded-lg">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                            </svg>
                        </span>
                    </div>
                    <div class="mt-3">
                        <span class="text-2xl font-bold tabular-nums text-[#0F172A]">
                            {{ number_format($metrics['active_users'] ?? 0, 0, ',', '.') }}
                        </span>
                        <span class="text-xs text-[#64748B] ml-1">/ {{ number_format($metrics['total_users'] ?? 0, 0, ',', '.') }}</span>
                    </div>
                </div>

                <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-[#64748B]">Sản phẩm chờ duyệt</span>
                        <span class="p-2 bg-rose-50 text-rose-600 rounded-lg">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                            </svg>
                        </span>
                    </div>
                    <div class="mt-3">
                        <span class="text-2xl font-bold tabular-nums text-rose-600">
                            {{ number_format($metrics['pending_moderation_count'] ?? 0, 0, ',', '.') }}
                        </span>
                    </div>
                </div>
            @elseif ($user->role->value === 'moderator')
                <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-[#64748B]">Sản phẩm chờ duyệt</span>
                        <span class="p-2 bg-rose-50 text-rose-600 rounded-lg">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                            </svg>
                        </span>
                    </div>
                    <div class="mt-3">
                        <span class="text-2xl font-bold tabular-nums text-rose-600">
                            {{ number_format($metrics['pending_moderation_count'] ?? 0, 0, ',', '.') }}
                        </span>
                    </div>
                </div>

                <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-[#64748B]">Báo cáo vi phạm chờ xử lý</span>
                        <span class="p-2 bg-amber-50 text-amber-600 rounded-lg">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                            </svg>
                        </span>
                    </div>
                    <div class="mt-3">
                        <span class="text-2xl font-bold tabular-nums text-amber-600">
                            {{ number_format($metrics['open_reports_count'] ?? 0, 0, ',', '.') }}
                        </span>
                    </div>
                </div>

                <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-[#64748B]">Đấu giá đang diễn ra</span>
                        <span class="p-2 bg-emerald-50 text-[#148F68] rounded-lg">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                            </svg>
                        </span>
                    </div>
                    <div class="mt-3">
                        <span class="text-2xl font-bold tabular-nums text-[#148F68]">
                            {{ number_format($metrics['active_auctions_count'] ?? 0, 0, ',', '.') }}
                        </span>
                    </div>
                </div>

                <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-[#64748B]">Tổng sản phẩm</span>
                        <span class="p-2 bg-slate-100 text-[#64748B] rounded-lg">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                            </svg>
                        </span>
                    </div>
                    <div class="mt-3">
                        <span class="text-2xl font-bold tabular-nums text-[#0F172A]">
                            {{ number_format($metrics['total_products'] ?? 0, 0, ',', '.') }}
                        </span>
                    </div>
                </div>
            @elseif ($user->role->value === 'support')
                <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-[#64748B]">Khiếu nại cần xử lý</span>
                        <span class="p-2 bg-rose-50 text-rose-600 rounded-lg">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 6l3 1m0 0l-3 9a5.002 5.002 0 006.001 0M6 7l3 9M6 7l6-2m6 2l3-1m-3 1l-3 9a5.002 5.002 0 006.001 0M18 7l3 9m-3-9l-6-2m0-2v2m0 16V5m0 16H9m3 0h3"/>
                            </svg>
                        </span>
                    </div>
                    <div class="mt-3">
                        <span class="text-2xl font-bold tabular-nums text-rose-600">
                            {{ number_format($metrics['pending_disputes_count'] ?? 0, 0, ',', '.') }}
                        </span>
                    </div>
                </div>

                <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-[#64748B]">Báo cáo vi phạm chờ xử lý</span>
                        <span class="p-2 bg-amber-50 text-amber-600 rounded-lg">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                            </svg>
                        </span>
                    </div>
                    <div class="mt-3">
                        <span class="text-2xl font-bold tabular-nums text-amber-600">
                            {{ number_format($metrics['open_reports_count'] ?? 0, 0, ',', '.') }}
                        </span>
                    </div>
                </div>

                <div class="bg-white rounded-xl p-5 border border-[#E2E8F0]">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-[#64748B]">Đơn hàng đang xử lý</span>
                        <span class="p-2 bg-blue-50 text-blue-600 rounded-lg">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/>
                            </svg>
                        </span>
                    </div>
                    <div class="mt-3">
                        <span class="text-2xl font-bold tabular-nums text-blue-600">
                            {{ number_format($metrics['processing_orders_count'] ?? 0, 0, ',', '.') }}
                        </span>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <!-- Recent Activity Table -->
    <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
        <div class="px-6 py-4 border-b border-[#E2E8F0] flex items-center justify-between">
            <h4 class="text-base font-bold text-[#0F172A]">Hoạt động gần đây</h4>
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
                        <th class="py-3.5 px-6">Địa chỉ IP</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0]">
                    @forelse ($recentActivities as $log)
                        @php
                            $actorRoleText = match(strtolower((string) $log->actor_role)) {
                                'admin' => 'Quản trị viên',
                                'moderator' => 'Kiểm duyệt viên',
                                'support' => 'Nhân viên hỗ trợ',
                                'registered_user' => 'Người dùng',
                                default => $log->actor_role,
                            };
                        @endphp
                        <tr class="hover:bg-[#F8FAFC] transition-colors">
                            <td class="py-4 px-6 font-mono text-xs text-[#64748B] tabular-nums">
                                {{ $log->created_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s') ?? '---' }}
                            </td>
                            <td class="py-4 px-6 font-medium text-[#0F172A]">
                                {{ $log->actor?->display_name ?? 'Hệ thống' }}
                            </td>
                            <td class="py-4 px-6 text-xs text-[#64748B]">
                                {{ $actorRoleText }}
                            </td>
                            <td class="py-4 px-6 font-mono text-xs font-medium text-[#148F68]">
                                {{ $log->action }}
                            </td>
                            <td class="py-4 px-6 text-xs text-[#0F172A]">
                                {{ $log->target_type }} #{{ $log->target_id }}
                            </td>
                            <td class="py-4 px-6 font-mono text-xs text-[#64748B]">
                                {{ $log->ip_address ?? '127.0.0.1' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-10 px-6 text-center text-sm text-[#64748B]">
                                Chưa có hoạt động nào được ghi nhận.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
