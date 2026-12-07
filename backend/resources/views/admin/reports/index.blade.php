@extends('layouts.admin')

@section('title', 'Báo cáo vi phạm')
@section('header_title', 'Báo cáo vi phạm')

@section('content')
<div class="space-y-6">
    <!-- Breadcrumb & Header -->
    <div>
        <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
            <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A]">Tổng quan</a>
            <span>&rsaquo;</span>
            <span class="text-[#0F172A] font-medium">Báo cáo vi phạm</span>
        </nav>
        <h1 class="text-2xl font-bold text-[#0F172A]">Báo cáo vi phạm</h1>
    </div>

    <!-- Metrics Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Tổng báo cáo</span>
            <p class="text-2xl font-bold tabular-nums text-[#0F172A] mt-1.5">{{ number_format($stats['total']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Đang chờ xử lý</span>
            <p class="text-2xl font-bold tabular-nums text-rose-600 mt-1.5">{{ number_format($stats['pending']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Đã xử phạt</span>
            <p class="text-2xl font-bold tabular-nums text-[#148F68] mt-1.5">{{ number_format($stats['resolved']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Đã bác bỏ</span>
            <p class="text-2xl font-bold tabular-nums text-[#64748B] mt-1.5">{{ number_format($stats['dismissed']) }}</p>
        </div>
    </div>

    <!-- Filter & Search Toolbar -->
    <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
        <form method="GET" action="{{ route('admin.moderation.reports.index') }}" class="flex flex-col md:flex-row gap-3">
            <div class="flex-1 relative">
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Tìm theo mã báo cáo, mô tả, người báo cáo..."
                       class="w-full pl-9 pr-4 py-2.5 border border-[#E2E8F0] rounded-lg text-sm text-[#0F172A] placeholder-[#94A3B8] bg-white focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                <svg class="w-4 h-4 text-[#64748B] absolute left-3 top-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                </svg>
            </div>

            <div class="w-full md:w-44">
                <select name="status" class="w-full py-2.5 px-3 border border-[#E2E8F0] rounded-lg text-sm text-[#0F172A] bg-white focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                    <option value="">Tất cả trạng thái</option>
                    <option value="PENDING" {{ request('status') === 'PENDING' ? 'selected' : '' }}>Chờ xử lý</option>
                    <option value="RESOLVED_ACTION_TAKEN" {{ request('status') === 'RESOLVED_ACTION_TAKEN' ? 'selected' : '' }}>Đã xử phạt</option>
                    <option value="DISMISSED" {{ request('status') === 'DISMISSED' ? 'selected' : '' }}>Đã bác bỏ</option>
                </select>
            </div>

            <div class="w-full md:w-44">
                <select name="target_type" class="w-full py-2.5 px-3 border border-[#E2E8F0] rounded-lg text-sm text-[#0F172A] bg-white focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                    <option value="">Tất cả mục bị báo cáo</option>
                    <option value="PRODUCT" {{ request('target_type') === 'PRODUCT' ? 'selected' : '' }}>Sản phẩm</option>
                    <option value="USER" {{ request('target_type') === 'USER' ? 'selected' : '' }}>Người dùng</option>
                    <option value="CONVERSATION" {{ request('target_type') === 'CONVERSATION' ? 'selected' : '' }}>Tin nhắn</option>
                </select>
            </div>

            <div class="w-full md:w-44">
                <select name="reason_category" class="w-full py-2.5 px-3 border border-[#E2E8F0] rounded-lg text-sm text-[#0F172A] bg-white focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                    <option value="">Tất cả lý do</option>
                    <option value="PROHIBITED_ITEM" {{ request('reason_category') === 'PROHIBITED_ITEM' ? 'selected' : '' }}>Hàng cấm</option>
                    <option value="COUNTERFEIT" {{ request('reason_category') === 'COUNTERFEIT' ? 'selected' : '' }}>Hàng giả</option>
                    <option value="SCAM" {{ request('reason_category') === 'SCAM' ? 'selected' : '' }}>Lừa đảo</option>
                    <option value="HARASSMENT" {{ request('reason_category') === 'HARASSMENT' ? 'selected' : '' }}>Quấy rối</option>
                    <option value="OFF_PLATFORM_TRANSACTION" {{ request('reason_category') === 'OFF_PLATFORM_TRANSACTION' ? 'selected' : '' }}>Giao dịch ngoài sàn</option>
                    <option value="OTHER" {{ request('reason_category') === 'OTHER' ? 'selected' : '' }}>Khác</option>
                </select>
            </div>

            <div class="flex gap-2">
                <button type="submit" class="px-4 py-2.5 bg-[#148F68] text-white rounded-lg text-sm font-semibold hover:bg-[#0F7655] transition-colors cursor-pointer">
                    Lọc
                </button>
                @if(request()->anyFilled(['search', 'status', 'target_type', 'reason_category']))
                    <a href="{{ route('admin.moderation.reports.index') }}" class="px-3.5 py-2.5 bg-white border border-[#E2E8F0] text-[#64748B] rounded-lg text-sm font-medium hover:bg-[#F8FAFC] hover:text-[#0F172A] transition-colors flex items-center justify-center">
                        Xóa lọc
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Reports Table -->
    <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs font-semibold text-[#64748B]">
                        <th class="py-3.5 px-5">Mã</th>
                        <th class="py-3.5 px-5">Người báo cáo</th>
                        <th class="py-3.5 px-5">Mục bị báo cáo</th>
                        <th class="py-3.5 px-5">Lý do &amp; Nội dung</th>
                        <th class="py-3.5 px-5">Trạng thái</th>
                        <th class="py-3.5 px-5">Người xử lý &amp; Ghi chú</th>
                        <th class="py-3.5 px-5 text-right">Thao tác</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0]">
                    @forelse($reports as $report)
                        @php
                            $targetLabel = match($report->target_type) {
                                'PRODUCT' => 'Sản phẩm',
                                'USER' => 'Người dùng',
                                'CONVERSATION' => 'Tin nhắn',
                                default => $report->target_type,
                            };
                            $reasonLabel = match($report->reason_category) {
                                'PROHIBITED_ITEM' => 'Hàng cấm',
                                'COUNTERFEIT' => 'Hàng giả',
                                'SCAM' => 'Lừa đảo',
                                'HARASSMENT' => 'Quấy rối',
                                'OFF_PLATFORM_TRANSACTION' => 'Giao dịch ngoài sàn',
                                'OTHER' => 'Khác',
                                default => $report->reason_category,
                            };
                        @endphp
                        <tr class="hover:bg-[#F8FAFC] transition-colors">
                            <td class="py-4 px-5 font-mono text-xs font-medium text-[#0F172A] tabular-nums">#{{ $report->id }}</td>
                            <td class="py-4 px-5 text-xs">
                                <div class="font-medium text-[#0F172A]">{{ $report->reporter?->full_name ?? 'Chưa rõ' }}</div>
                                <div class="text-[#64748B] mt-0.5">{{ $report->reporter?->email }}</div>
                            </td>
                            <td class="py-4 px-5 text-xs">
                                <div class="font-semibold text-[#0F172A]">
                                    {{ $targetLabel }} <span class="font-mono text-[#64748B] font-normal">#{{ $report->target_id }}</span>
                                </div>
                                @if($report->target_type === 'PRODUCT')
                                    <div class="mt-1">
                                        <a href="{{ route('admin.moderation.products.show', $report->target_id) }}" target="_blank" class="text-xs text-[#148F68] font-medium hover:underline">
                                            Xem sản phẩm &rsaquo;
                                        </a>
                                    </div>
                                @endif
                            </td>
                            <td class="py-4 px-5 max-w-xs text-xs">
                                <div class="font-semibold text-[#0F172A]">{{ $reasonLabel }}</div>
                                <p class="text-[#64748B] line-clamp-2 mt-0.5" title="{{ $report->description }}">{{ $report->description }}</p>
                                <span class="text-[#94A3B8] mt-1 block tabular-nums">{{ $report->created_at->format('d/m/Y H:i') }}</span>
                            </td>
                            <td class="py-4 px-5 text-xs font-semibold">
                                @if($report->status === 'PENDING')
                                    <span class="text-rose-600">Chờ xử lý</span>
                                @elseif($report->status === 'RESOLVED_ACTION_TAKEN')
                                    <span class="text-[#148F68]">Đã xử phạt</span>
                                @elseif($report->status === 'DISMISSED')
                                    <span class="text-[#64748B]">Đã bác bỏ</span>
                                @endif
                            </td>
                            <td class="py-4 px-5 max-w-xs text-xs">
                                @if($report->handled_by)
                                    <div class="font-medium text-[#0F172A]">{{ $report->handler?->full_name ?? 'Nhân viên #' . $report->handled_by }}</div>
                                    <div class="text-[#64748B] tabular-nums">{{ $report->handled_at?->format('d/m/Y H:i') }}</div>
                                    @if($report->resolution_note)
                                        <p class="text-[#64748B] mt-1 line-clamp-2" title="{{ $report->resolution_note }}">{{ $report->resolution_note }}</p>
                                    @endif
                                @else
                                    <span class="text-[#94A3B8]">Chưa xử lý</span>
                                @endif
                            </td>
                            <td class="py-4 px-5 text-right whitespace-nowrap">
                                @if($report->status === 'PENDING')
                                    <button type="button"
                                            onclick="openResolveModal('{{ $report->id }}', '{{ $targetLabel }}', '{{ $report->target_id }}', '{{ addslashes($reasonLabel) }}')"
                                            class="inline-flex items-center px-3 py-1.5 bg-[#148F68] text-white rounded-lg text-xs font-semibold hover:bg-[#0F7655] transition-colors cursor-pointer">
                                        Xử lý
                                    </button>
                                @else
                                    <span class="text-xs text-[#94A3B8]">Đã đóng</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-10 text-center text-sm text-[#64748B]">
                                Không có báo cáo vi phạm nào phù hợp.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($reports->hasPages())
            <div class="p-4 border-t border-[#E2E8F0] bg-white">
                {{ $reports->links() }}
            </div>
        @endif
    </div>
</div>

<!-- Resolve Report Modal -->
<div id="resolveModal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-slate-900/40 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-lg w-full border border-[#E2E8F0] shadow-xl overflow-hidden">
        <form id="resolveForm" method="POST" action="">
            @csrf
            <div class="p-5 border-b border-[#E2E8F0] bg-[#F8FAFC] flex items-center justify-between">
                <div>
                    <h3 class="text-base font-bold text-[#0F172A]">Xử lý báo cáo vi phạm</h3>
                    <p class="text-xs text-[#64748B] mt-0.5" id="modalReportInfo">Báo cáo #</p>
                </div>
                <button type="button" onclick="closeResolveModal()" class="text-[#64748B] hover:text-[#0F172A] cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>

            <div class="p-5 space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-[#0F172A] mb-2">Hướng xử lý <span class="text-rose-600">*</span></label>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="flex items-center gap-2 p-3 border border-[#E2E8F0] rounded-lg cursor-pointer hover:bg-[#F8FAFC]">
                            <input type="radio" name="status" value="RESOLVED_ACTION_TAKEN" checked class="text-[#148F68] focus:ring-[#148F68]">
                            <span class="text-xs font-semibold text-[#148F68]">Xác nhận &amp; Xử phạt</span>
                        </label>
                        <label class="flex items-center gap-2 p-3 border border-[#E2E8F0] rounded-lg cursor-pointer hover:bg-[#F8FAFC]">
                            <input type="radio" name="status" value="DISMISSED" class="text-[#148F68] focus:ring-[#148F68]">
                            <span class="text-xs font-semibold text-[#64748B]">Bác bỏ báo cáo</span>
                        </label>
                    </div>
                </div>

                <div>
                    <label for="resolution_note" class="block text-xs font-semibold text-[#0F172A] mb-1.5">
                        Ghi chú xử lý <span class="text-rose-600">*</span>
                    </label>
                    <textarea id="resolution_note" name="resolution_note" rows="4" required minlength="5" maxlength="1000"
                              placeholder="Nhập lý do bác bỏ hoặc biện pháp xử lý đã áp dụng..."
                              class="w-full p-3 border border-[#E2E8F0] rounded-lg text-sm text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]"></textarea>
                </div>
            </div>

            <div class="p-4 bg-[#F8FAFC] border-t border-[#E2E8F0] flex justify-end gap-2">
                <button type="button" onclick="closeResolveModal()" class="px-4 py-2 border border-[#E2E8F0] bg-white text-[#0F172A] rounded-lg text-xs font-semibold hover:bg-[#F8FAFC] transition-colors cursor-pointer">
                    Hủy
                </button>
                <button type="submit" class="px-4 py-2 bg-[#148F68] text-white rounded-lg text-xs font-semibold hover:bg-[#0F7655] transition-colors cursor-pointer">
                    Xác nhận
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function openResolveModal(reportId, targetLabel, targetId, reasonLabel) {
        const modal = document.getElementById('resolveModal');
        const form = document.getElementById('resolveForm');
        const info = document.getElementById('modalReportInfo');

        form.action = `/admin/moderation/reports/${reportId}/resolve`;
        info.textContent = `Báo cáo #${reportId} · ${targetLabel} #${targetId} · ${reasonLabel}`;

        modal.classList.remove('hidden');
    }

    function closeResolveModal() {
        const modal = document.getElementById('resolveModal');
        modal.classList.add('hidden');
    }
</script>
@endsection
