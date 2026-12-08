@extends('layouts.admin')

@section('title', 'Tranh chấp & Khiếu nại')
@section('header_title', 'Tranh chấp & Khiếu nại')

@section('content')
@php
    $currentUser = auth('web')->user();
    $roleVal = $currentUser?->role instanceof \BackedEnum
        ? strtolower((string) $currentUser->role->value)
        : strtolower((string) ($currentUser?->role ?? ''));
    $isAdminView = isset($isAdmin) ? (bool) $isAdmin : (($currentUser?->isAdmin() ?? false) || $roleVal === 'admin');
    $assignableStaff = collect($staffMembers ?? []);
@endphp

<div class="space-y-6">
    <!-- Breadcrumb & Header -->
    <div>
        <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
            <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A]">Tổng quan</a>
            <span>&rsaquo;</span>
            <span class="text-[#0F172A] font-medium">Tranh chấp &amp; Khiếu nại</span>
        </nav>
        <h1 class="text-2xl font-bold text-[#0F172A]">Tranh chấp &amp; Khiếu nại</h1>
        @if(!$isAdminView)
            <p class="text-xs text-[#64748B] mt-1">
                Hiển thị các hồ sơ khiếu nại đang được phân công cho bạn phụ trách.
            </p>
        @endif
    </div>

    <!-- Metrics Cards -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Tổng khiếu nại</span>
            <p class="text-2xl font-bold tabular-nums text-[#0F172A] mt-1.5">{{ number_format($stats['total']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Đang mở</span>
            <p class="text-2xl font-bold tabular-nums text-rose-600 mt-1.5">{{ number_format($stats['open']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Chờ bổ sung chứng cứ</span>
            <p class="text-2xl font-bold tabular-nums text-amber-600 mt-1.5">{{ number_format($stats['need_more_info']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Đã giải quyết</span>
            <p class="text-2xl font-bold tabular-nums text-[#148F68] mt-1.5">{{ number_format($stats['resolved']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] col-span-2 md:col-span-1">
            <span class="text-xs font-medium text-[#64748B]">Tiền đang tạm khóa</span>
            <p class="text-lg font-bold font-mono tabular-nums text-[#0F172A] mt-1.5">{{ number_format($stats['frozen_amount']) }} đ</p>
        </div>
    </div>

    <!-- Filter & Search Toolbar -->
    <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
        <form method="GET" action="{{ route('admin.disputes.index') }}" class="flex flex-col md:flex-row gap-3">
            <div class="flex-1 relative">
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Tìm theo mã khiếu nại, mã đơn hàng, người mua hoặc người bán..."
                       class="w-full pl-9 pr-3 py-2.5 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                <svg class="w-4 h-4 absolute left-3 top-3 text-[#64748B]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <select name="status" class="py-2.5 px-3 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                    <option value="">Tất cả trạng thái</option>
                    @foreach(\App\Enums\DisputeStatus::cases() as $st)
                        @if($st->value !== 'NONE')
                            <option value="{{ $st->value }}" {{ request('status') === $st->value ? 'selected' : '' }}>
                                {{ $st->label() }}
                            </option>
                        @endif
                    @endforeach
                </select>

                <select name="reason_category" class="py-2.5 px-3 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                    <option value="">Tất cả lý do</option>
                    <option value="ITEM_NOT_AS_DESCRIBED" {{ request('reason_category') === 'ITEM_NOT_AS_DESCRIBED' ? 'selected' : '' }}>Hàng không đúng mô tả</option>
                    <option value="DEFECT_NOT_DISCLOSED" {{ request('reason_category') === 'DEFECT_NOT_DISCLOSED' ? 'selected' : '' }}>Có lỗi chưa khai báo</option>
                    <option value="COUNTERFEIT_SUSPECTED" {{ request('reason_category') === 'COUNTERFEIT_SUSPECTED' ? 'selected' : '' }}>Nghi vấn hàng giả</option>
                    <option value="PARCEL_EMPTY_OR_WRONG" {{ request('reason_category') === 'PARCEL_EMPTY_OR_WRONG' ? 'selected' : '' }}>Giao sai hoặc thiếu hàng</option>
                    <option value="OTHER" {{ request('reason_category') === 'OTHER' ? 'selected' : '' }}>Lý do khác</option>
                </select>

                @if($isAdminView)
                    <select name="assigned_support_id" class="py-2.5 px-3 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                        <option value="">Tất cả người phụ trách</option>
                        <option value="unassigned" {{ request('assigned_support_id') === 'unassigned' ? 'selected' : '' }}>Chưa phân công</option>
                        @foreach($assignableStaff as $staff)
                            <option value="{{ $staff->id }}" {{ (string) request('assigned_support_id') === (string) $staff->id ? 'selected' : '' }}>
                                {{ $staff->display_name ?? $staff->email }}
                            </option>
                        @endforeach
                    </select>
                @endif

                <button type="submit" class="px-4 py-2.5 text-sm font-semibold bg-[#148F68] text-white rounded-lg hover:bg-[#0F7655] transition-colors cursor-pointer">
                    Lọc
                </button>
                @if(request()->hasAny($isAdminView ? ['search', 'status', 'reason_category', 'assigned_support_id'] : ['search', 'status', 'reason_category']))
                    <a href="{{ route('admin.disputes.index') }}" class="px-3.5 py-2.5 text-sm font-medium border border-[#E2E8F0] rounded-lg text-[#64748B] hover:bg-[#F8FAFC] hover:text-[#0F172A]">
                        Xóa lọc
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Disputes Table -->
    <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs font-semibold text-[#64748B]">
                        <th class="py-3.5 px-5">Mã khiếu nại</th>
                        <th class="py-3.5 px-5">Đơn hàng</th>
                        <th class="py-3.5 px-5">Người khiếu nại</th>
                        <th class="py-3.5 px-5">Người bán</th>
                        <th class="py-3.5 px-5">Lý do</th>
                        @if($isAdminView)
                            <th class="py-3.5 px-5">Người phụ trách</th>
                        @endif
                        <th class="py-3.5 px-5 text-right">Tiền tạm khóa</th>
                        <th class="py-3.5 px-5 text-center">Trạng thái</th>
                        <th class="py-3.5 px-5 text-right">Thao tác</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0]">
                    @forelse($disputes as $dispute)
                        @php
                            $st = $dispute->status instanceof \App\Enums\DisputeStatus ? $dispute->status : \App\Enums\DisputeStatus::tryFrom($dispute->status);
                            $isResolvedRow = ($st === \App\Enums\DisputeStatus::RESOLVED);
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
                            $assignedStaffRow = $dispute->assignedSupport ?? $dispute->resolvedByAdmin;
                            $currentAssigneeId = $dispute->assigned_support_id
                                ?? $dispute->assigned_to
                                ?? $dispute->assigned_admin_id
                                ?? $assignedStaffRow?->id;
                        @endphp
                        <tr class="hover:bg-[#F8FAFC] transition-colors">
                            <td class="py-4 px-5">
                                <a href="{{ route('admin.disputes.show', $dispute->id) }}" class="font-mono text-xs font-bold text-[#148F68] hover:underline">
                                    {{ $dispute->dispute_code }}
                                </a>
                                <div class="text-xs text-[#64748B] mt-0.5 tabular-nums">
                                    {{ $dispute->created_at->format('d/m/Y H:i') }}
                                </div>
                            </td>
                            <td class="py-4 px-5 font-mono text-xs">
                                @if($dispute->order)
                                    <a href="{{ route('admin.orders.show', $dispute->order_id) }}" class="font-semibold text-[#148F68] hover:underline">
                                        #{{ $dispute->order->order_code }}
                                    </a>
                                @else
                                    #{{ $dispute->order_id }}
                                @endif
                            </td>
                            <td class="py-4 px-5 text-xs">
                                <p class="font-medium text-[#0F172A]">{{ $dispute->buyer->display_name ?? $dispute->buyer->full_name ?? 'Chưa rõ' }}</p>
                                <p class="text-[#64748B] mt-0.5">{{ $dispute->buyer->email ?? '' }}</p>
                            </td>
                            <td class="py-4 px-5 text-xs">
                                <p class="font-medium text-[#0F172A]">{{ $dispute->seller->display_name ?? $dispute->seller->full_name ?? 'Chưa rõ' }}</p>
                                <p class="text-[#64748B] mt-0.5">{{ $dispute->seller->email ?? '' }}</p>
                            </td>
                            <td class="py-4 px-5 text-xs">
                                <span class="font-semibold text-[#0F172A]">{{ $reasonLabel }}</span>
                                <p class="text-[#64748B] truncate max-w-[200px] mt-0.5" title="{{ $dispute->buyer_description }}">
                                    {{ $dispute->buyer_description }}
                                </p>
                            </td>
                            @if($isAdminView)
                                <td class="py-4 px-5 text-xs whitespace-nowrap">
                                    @if(!$isResolvedRow && $assignableStaff->isNotEmpty())
                                        <form method="POST" action="{{ route('admin.disputes.assign', $dispute->id) }}" class="flex items-center gap-1.5">
                                            @csrf
                                            <select
                                                name="assigned_support_id"
                                                onchange="this.form.submit()"
                                                class="py-1.5 px-2.5 text-xs font-medium border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68] max-w-[165px]"
                                                title="Chọn đổi người phụ trách"
                                            >
                                                <option value="" disabled {{ $currentAssigneeId ? '' : 'selected' }}>Chưa phân công</option>
                                                @foreach($assignableStaff as $staff)
                                                    <option value="{{ $staff->id }}" {{ (string) $currentAssigneeId === (string) $staff->id ? 'selected' : '' }}>
                                                        {{ $staff->display_name ?? $staff->email }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </form>
                                    @else
                                        <span class="font-semibold text-[#0F172A]">
                                            {{ $assignedStaffRow?->display_name ?? $assignedStaffRow?->full_name ?? 'Chưa phân công' }}
                                        </span>
                                    @endif
                                </td>
                            @endif
                            <td class="py-4 px-5 text-right font-mono font-bold text-rose-600 tabular-nums text-xs whitespace-nowrap">
                                {{ number_format((float) ($dispute->order?->item_subtotal ?? 0)) }} đ
                            </td>
                            <td class="py-4 px-5 text-center text-xs font-semibold {{ $statusColor }}">
                                {{ $st?->label() ?? $dispute->status }}
                            </td>
                            <td class="py-4 px-5 text-right whitespace-nowrap">
                                <a href="{{ route('admin.disputes.show', $dispute->id) }}"
                                   class="inline-flex items-center px-3 py-1.5 text-xs font-semibold rounded-lg bg-white text-[#0F172A] hover:bg-[#F8FAFC] border border-[#E2E8F0] hover:border-[#CBD5E1] transition-colors">
                                    Xem chi tiết
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $isAdminView ? 9 : 8 }}" class="py-10 text-center text-sm text-[#64748B]">
                                {{ $isAdminView ? 'Không tìm thấy hồ sơ khiếu nại nào.' : 'Hiện chưa có hồ sơ khiếu nại nào được phân công cho bạn.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($disputes->hasPages())
            <div class="p-4 border-t border-[#E2E8F0] bg-white">
                {{ $disputes->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
