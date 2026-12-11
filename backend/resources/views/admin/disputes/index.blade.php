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
    $canViewAllCases = isset($canViewAll) ? (bool) $canViewAll : ($isAdminView || ($currentUser?->isModerator() ?? false) || $roleVal === 'moderator');
    $assignableStaff = collect($staffMembers ?? []);
    $selectedStatus = strtoupper((string) request('status', ''));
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
        @if(!$canViewAllCases)
            <p class="text-xs text-[#64748B] mt-1">
                Hiển thị các hồ sơ khiếu nại đang được phân công cho bạn phụ trách.
            </p>
        @endif
    </div>

    <!-- Metrics Cards -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Tổng khiếu nại</span>
            <p class="text-2xl font-bold tabular-nums text-[#0F172A] mt-1.5">{{ number_format($stats['total'] ?? 0) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Chờ xử lý</span>
            <p class="text-2xl font-bold tabular-nums text-rose-600 mt-1.5">{{ number_format($stats['pending'] ?? (($stats['open'] ?? 0) + ($stats['need_more_info'] ?? 0))) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Đã hoàn tiền</span>
            <p class="text-2xl font-bold tabular-nums text-[#148F68] mt-1.5">{{ number_format($stats['refunded'] ?? 0) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Đã từ chối</span>
            <p class="text-2xl font-bold tabular-nums text-[#475569] mt-1.5">{{ number_format($stats['rejected'] ?? 0) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0] col-span-2 md:col-span-1">
            <span class="text-xs font-medium text-[#64748B]">Tiền đang tạm khóa</span>
            <p class="text-lg font-bold font-mono tabular-nums text-[#0F172A] mt-1.5">{{ number_format($stats['frozen_amount'] ?? 0) }} đ</p>
        </div>
    </div>

    <!-- Filter & Search Toolbar -->
    <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
        <form method="GET" action="{{ route('admin.disputes.index') }}" class="space-y-3">
            <div class="flex flex-col md:flex-row gap-3">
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
                        <option value="PENDING" {{ $selectedStatus === 'PENDING' ? 'selected' : '' }}>Cần Admin xử lý</option>
                        <option value="OPEN" {{ $selectedStatus === 'OPEN' ? 'selected' : '' }}>Mới mở (Chờ xử lý)</option>
                        <option value="UNDER_REVIEW" {{ $selectedStatus === 'UNDER_REVIEW' ? 'selected' : '' }}>Đang xem xét</option>
                        <option value="NEED_MORE_EVIDENCE" {{ in_array($selectedStatus, ['NEED_MORE_EVIDENCE', 'NEED_MORE_INFO'], true) ? 'selected' : '' }}>Chờ bổ sung chứng cứ</option>
                        <option value="SELLER_DISPUTING" {{ $selectedStatus === 'SELLER_DISPUTING' ? 'selected' : '' }}>Shop khiếu nại ngược</option>
                        <option value="IN_RETURN" {{ $selectedStatus === 'IN_RETURN' ? 'selected' : '' }}>Đang quy trình trả hàng</option>
                        <option value="RETURN_APPROVED" {{ $selectedStatus === 'RETURN_APPROVED' ? 'selected' : '' }}>Đã duyệt trả hàng (Chờ Shop)</option>
                        <option value="PARTIAL_OFFERED" {{ $selectedStatus === 'PARTIAL_OFFERED' ? 'selected' : '' }}>Shop đề xuất hoàn một phần</option>
                        <option value="WAITING_FOR_RETURN" {{ $selectedStatus === 'WAITING_FOR_RETURN' ? 'selected' : '' }}>Chờ gửi hàng hoàn (6 ngày)</option>
                        <option value="RETURNING" {{ $selectedStatus === 'RETURNING' ? 'selected' : '' }}>Đang gửi trả hàng</option>
                        <option value="RETURN_DELIVERED" {{ $selectedStatus === 'RETURN_DELIVERED' ? 'selected' : '' }}>Đã giao hàng hoàn cho Shop</option>
                        <option value="INSTANT_REFUNDED" {{ $selectedStatus === 'INSTANT_REFUNDED' ? 'selected' : '' }}>Hoàn tiền ngay (Không trả hàng)</option>
                        <option value="REFUNDED" {{ $selectedStatus === 'REFUNDED' ? 'selected' : '' }}>Đã hoàn tiền</option>
                        <option value="COMPENSATED" {{ $selectedStatus === 'COMPENSATED' ? 'selected' : '' }}>Đã đền bù cho Shop</option>
                        <option value="REJECTED" {{ $selectedStatus === 'REJECTED' ? 'selected' : '' }}>Đã từ chối</option>
                        <option value="CANCELLED" {{ $selectedStatus === 'CANCELLED' ? 'selected' : '' }}>Đã hủy (Quá hạn trả hàng)</option>
                        <option value="CLOSED" {{ $selectedStatus === 'CLOSED' ? 'selected' : '' }}>Đã đóng</option>
                    </select>

                    <select name="reason_category" class="py-2.5 px-3 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                        <option value="">Tất cả lý do</option>
                        <option value="ITEM_NOT_AS_DESCRIBED" {{ request('reason_category') === 'ITEM_NOT_AS_DESCRIBED' ? 'selected' : '' }}>Hàng không đúng mô tả</option>
                        <option value="DAMAGED_DEFECTIVE" {{ request('reason_category') === 'DAMAGED_DEFECTIVE' ? 'selected' : '' }}>Sản phẩm bị lỗi / hư hỏng</option>
                        <option value="MISSING_WRONG_SIZE" {{ request('reason_category') === 'MISSING_WRONG_SIZE' ? 'selected' : '' }}>Thiếu hàng / sai kích cỡ</option>
                        <option value="COUNTERFEIT_FAKE" {{ request('reason_category') === 'COUNTERFEIT_FAKE' ? 'selected' : '' }}>Nghi vấn hàng giả / nhái</option>
                        <option value="DAMAGED_IN_TRANSIT" {{ request('reason_category') === 'DAMAGED_IN_TRANSIT' ? 'selected' : '' }}>Hư hỏng trong quá trình vận chuyển</option>
                        <option value="ITEM_NOT_RECEIVED" {{ request('reason_category') === 'ITEM_NOT_RECEIVED' ? 'selected' : '' }}>Chưa nhận được hàng</option>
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
                </div>
            </div>

            @include('admin.partials.time_filter', [
                'resetUrl' => route('admin.disputes.index'),
                'activeFilterKeys' => $isAdminView
                    ? ['search', 'status', 'reason_category', 'assigned_support_id']
                    : ['search', 'status', 'reason_category'],
            ])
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
                        <th class="py-3.5 px-5 text-right">Giá trị đơn</th>
                        <th class="py-3.5 px-5 text-center">Trạng thái</th>
                        <th class="py-3.5 px-5 text-right">Thao tác</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0]">
                    @forelse($disputes as $dispute)
                        @php
                            $statusVal = $dispute->statusValue();
                            $isTerminalRow = $dispute->isTerminal();
                            $verdictRow = strtoupper((string) ($dispute->admin_verdict ?? ''));

                            if ($statusVal === 'RESOLVED' && in_array($verdictRow, ['APPROVE_BUYER_REFUND', 'PARTIAL_REFUND'], true)) {
                                $statusLabel = 'Đã hoàn tiền';
                                $statusColor = 'text-[#148F68]';
                            } elseif ($statusVal === 'RESOLVED' && $verdictRow === 'RELEASE_TO_SELLER') {
                                $statusLabel = 'Đã từ chối';
                                $statusColor = 'text-[#475569]';
                            } else {
                                $statusLabel = \App\Enums\DisputeStatus::labelFor($statusVal);
                                $statusColor = match ($statusVal) {
                                    'OPEN', 'SELLER_DISPUTING' => 'text-rose-600',
                                    'NEED_MORE_INFO', 'NEED_MORE_EVIDENCE', 'PARTIAL_OFFERED', 'WAITING_FOR_RETURN' => 'text-amber-700',
                                    'UNDER_REVIEW', 'RETURN_APPROVED', 'RETURNING', 'RETURN_DELIVERED' => 'text-blue-700',
                                    'INSTANT_REFUNDED', 'REFUNDED', 'COMPENSATED' => 'text-[#148F68]',
                                    'REJECTED', 'CANCELLED', 'CLOSED', 'RESOLVED' => 'text-[#475569]',
                                    default => 'text-[#64748B]',
                                };
                            }

                            $normalizedReason = strtoupper(trim((string) ($dispute->reason_category ?? '')));
                            $reasonLabel = match($normalizedReason) {
                                'ITEM_NOT_AS_DESCRIBED', 'NOT_AS_DESCRIBED' => 'Hàng không đúng mô tả',
                                'DAMAGED_DEFECTIVE', 'DAMAGED', 'PRODUCT_DAMAGED' => 'Sản phẩm bị lỗi / hư hỏng',
                                'MISSING_WRONG_SIZE', 'WRONG_SIZE' => 'Thiếu hàng / sai kích cỡ',
                                'COUNTERFEIT_FAKE', 'FAKE_COUNTERFEIT', 'COUNTERFEIT' => 'Nghi vấn hàng giả / nhái',
                                'DAMAGED_IN_TRANSIT', 'SHIPPING_DAMAGE' => 'Hư hỏng trong quá trình vận chuyển',
                                'ITEM_NOT_RECEIVED', 'NOT_RECEIVED' => 'Chưa nhận được hàng',
                                'DEFECT_NOT_DISCLOSED', 'DEFECT_UNDISCLOSED', 'UNDISCLOSED_DEFECT' => 'Lỗi chưa được khai báo',
                                'COUNTERFEIT_SUSPECTED' => 'Nghi vấn hàng giả',
                                'PARCEL_EMPTY_OR_WRONG', 'WRONG_ITEM', 'MISSING_ITEMS', 'EMPTY_PARCEL' => 'Giao sai hoặc thiếu hàng',
                                'RETURN_REFUND' => 'Yêu cầu trả hàng / hoàn tiền',
                                'OTHER' => 'Lý do khác',
                                '' => 'Chưa rõ lý do',
                                default => $dispute->reason_category,
                            };

                            $hasVideo = !empty(trim((string) ($dispute->video_url ?? '')))
                                || $dispute->evidences->contains(fn ($ev) => preg_match('/\.(mp4|mov|webm|m4v)(\?|$)/i', (string) ($ev->file_url ?? '')));
                            $hasCounterVideo = !empty(trim((string) ($dispute->seller_counter_video_url ?? '')));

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
                                    {{ $dispute->created_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}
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
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="font-semibold text-[#0F172A]">{{ $reasonLabel }}</span>
                                    @if($hasVideo)
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-[10px] font-semibold text-[#148F68]">
                                            Video unbox
                                        </span>
                                    @endif
                                    @if($hasCounterVideo)
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-rose-50 border border-rose-200 text-[10px] font-semibold text-rose-700">
                                            Video shop phản hồi
                                        </span>
                                    @endif
                                </div>
                                <p class="text-[#64748B] truncate max-w-[220px] mt-0.5" title="{{ $dispute->buyer_description }}">
                                    {{ $dispute->buyer_description }}
                                </p>
                            </td>
                            @if($isAdminView)
                                <td class="py-4 px-5 text-xs whitespace-nowrap">
                                    @if(!$isTerminalRow && $assignableStaff->isNotEmpty())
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
                                {{ number_format((float) ($dispute->order?->total_amount ?? $dispute->order?->item_subtotal ?? 0)) }} đ
                            </td>
                            <td class="py-4 px-5 text-center text-xs font-semibold {{ $statusColor }} whitespace-nowrap">
                                {{ $statusLabel }}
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
                                {{ $canViewAllCases ? 'Không tìm thấy hồ sơ khiếu nại nào.' : 'Hiện chưa có hồ sơ khiếu nại nào được phân công cho bạn.' }}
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
