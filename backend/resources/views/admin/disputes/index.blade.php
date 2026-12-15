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

    <!-- Compact 2-Tier Filter Toolbar -->
    @php
        $disputeBaseParams = array_filter([
            'search' => request('search'),
            'date_from' => request('date_from'),
            'date_to' => request('date_to'),
            'sort_dir' => request('sort_dir'),
            'reason_category' => request('reason_category'),
            'assigned_support_id' => $isAdminView ? request('assigned_support_id') : null,
        ], static fn ($v) => $v !== null && $v !== '');

        $disputeQuickPills = [
            ['label' => 'Tất cả', 'url' => route('admin.disputes.index', $disputeBaseParams), 'active' => $selectedStatus === ''],
            ['label' => 'Chờ xử lý', 'url' => route('admin.disputes.index', array_merge($disputeBaseParams, ['status' => 'PENDING'])), 'active' => in_array($selectedStatus, ['PENDING', 'OPEN', 'UNDER_REVIEW'], true)],
            ['label' => 'Cần bổ sung', 'url' => route('admin.disputes.index', array_merge($disputeBaseParams, ['status' => 'NEED_MORE_EVIDENCE'])), 'active' => in_array($selectedStatus, ['NEED_MORE_EVIDENCE', 'NEED_MORE_INFO'], true)],
            ['label' => 'Chờ trả hàng', 'url' => route('admin.disputes.index', array_merge($disputeBaseParams, ['status' => 'IN_RETURN'])), 'active' => in_array($selectedStatus, ['IN_RETURN', 'RETURN_APPROVED', 'PARTIAL_OFFERED', 'WAITING_FOR_RETURN', 'RETURNING', 'RETURN_DELIVERED'], true)],
            ['label' => 'Kháng nghị', 'url' => route('admin.disputes.index', array_merge($disputeBaseParams, ['status' => 'SELLER_DISPUTING'])), 'active' => $selectedStatus === 'SELLER_DISPUTING'],
            ['label' => 'Đã hoàn tiền', 'url' => route('admin.disputes.index', array_merge($disputeBaseParams, ['status' => 'REFUNDED'])), 'active' => in_array($selectedStatus, ['REFUNDED', 'INSTANT_REFUNDED'], true)],
            ['label' => 'Từ chối / Đóng', 'url' => route('admin.disputes.index', array_merge($disputeBaseParams, ['status' => 'REJECTED'])), 'active' => in_array($selectedStatus, ['REJECTED', 'CANCELLED', 'CLOSED'], true)],
        ];

        $disputeExtraSelects = [];
        if ($isAdminView && $assignableStaff->isNotEmpty()) {
            $assigneeOptions = ['unassigned' => 'Chưa phân công'];
            foreach ($assignableStaff as $staff) {
                $assigneeOptions[(string) $staff->id] = $staff->display_name ?? $staff->email;
            }
            $disputeExtraSelects[] = [
                'name' => 'assigned_support_id',
                'placeholder' => 'Phụ trách',
                'options' => $assigneeOptions,
                'selected' => (string) request('assigned_support_id', ''),
            ];
        }
    @endphp

    @include('admin.partials.compact_filter', [
        'action' => route('admin.disputes.index'),
        'resetUrl' => route('admin.disputes.index'),
        'quickPills' => $disputeQuickPills,
        'searchPlaceholder' => 'Tìm mã khiếu nại, mã đơn hàng, người mua / người bán...',
        'hiddenInputs' => [
            'status' => $selectedStatus,
            'reason_category' => request('reason_category'),
        ],
        'extraSelects' => $disputeExtraSelects,
        'activeFilterKeys' => $isAdminView
            ? ['search', 'status', 'reason_category', 'assigned_support_id']
            : ['search', 'status', 'reason_category'],
    ])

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
