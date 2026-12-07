@extends('layouts.admin')

@section('title', 'Lịch sử thao tác')
@section('header_title', 'Lịch sử thao tác')

@section('content')
<div class="space-y-6">
    <!-- Breadcrumb & Header -->
    <div>
        <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
            <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A]">Tổng quan</a>
            <span>&rsaquo;</span>
            <span class="text-[#0F172A] font-medium">Lịch sử thao tác</span>
        </nav>
        <h1 class="text-2xl font-bold text-[#0F172A]">Lịch sử thao tác</h1>
    </div>

    <!-- Metrics Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Tổng bản ghi</span>
            <p class="text-2xl font-bold tabular-nums text-[#0F172A] mt-1.5">{{ number_format($stats['total']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Phát sinh hôm nay</span>
            <p class="text-2xl font-bold tabular-nums text-[#148F68] mt-1.5">{{ number_format($stats['today']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Nhân viên tham gia</span>
            <p class="text-2xl font-bold tabular-nums text-[#0F172A] mt-1.5">{{ number_format($stats['actors_count']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Loại thao tác</span>
            <p class="text-2xl font-bold tabular-nums text-[#0F172A] mt-1.5">{{ number_format($stats['actions_count']) }}</p>
        </div>
    </div>

    <!-- Filter & Search Toolbar -->
    <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
        <form method="GET" action="{{ route('admin.audit_logs.index') }}" class="grid grid-cols-1 md:grid-cols-5 gap-3">
            <div class="relative md:col-span-2">
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Tìm theo lý do, mã mục tác động, tên nhân viên..."
                       class="w-full pl-9 pr-4 py-2.5 border border-[#E2E8F0] rounded-lg text-sm text-[#0F172A] placeholder-[#94A3B8] bg-white focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                <svg class="w-4 h-4 text-[#64748B] absolute left-3 top-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                </svg>
            </div>

            <div>
                <select name="action" class="w-full py-2.5 px-3 border border-[#E2E8F0] rounded-lg text-sm text-[#0F172A] bg-white focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                    <option value="">Tất cả thao tác</option>
                    @foreach($availableActions as $act)
                        <option value="{{ $act }}" {{ request('action') === $act ? 'selected' : '' }}>{{ $act }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <select name="target_type" class="w-full py-2.5 px-3 border border-[#E2E8F0] rounded-lg text-sm text-[#0F172A] bg-white focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                    <option value="">Tất cả mục tác động</option>
                    @foreach($availableTargetTypes as $target)
                        <option value="{{ $target }}" {{ request('target_type') === $target ? 'selected' : '' }}>{{ $target }}</option>
                    @endforeach
                </select>
            </div>

            <div class="flex gap-2">
                <button type="submit" class="px-4 py-2.5 bg-[#148F68] text-white rounded-lg text-sm font-semibold hover:bg-[#0F7655] transition-colors flex-1 cursor-pointer">
                    Lọc
                </button>
                @if(request()->anyFilled(['search', 'action', 'target_type', 'date_from', 'date_to']))
                    <a href="{{ route('admin.audit_logs.index') }}" class="px-3.5 py-2.5 bg-white border border-[#E2E8F0] text-[#64748B] rounded-lg text-sm font-medium hover:bg-[#F8FAFC] hover:text-[#0F172A] transition-colors flex items-center justify-center">
                        Xóa lọc
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Audit Logs Table -->
    <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs font-semibold text-[#64748B]">
                        <th class="py-3.5 px-5">Mã</th>
                        <th class="py-3.5 px-5">Thời gian</th>
                        <th class="py-3.5 px-5">Nhân viên</th>
                        <th class="py-3.5 px-5">Thao tác</th>
                        <th class="py-3.5 px-5">Mục tác động</th>
                        <th class="py-3.5 px-5">Lý do</th>
                        <th class="py-3.5 px-5">Địa chỉ IP</th>
                        <th class="py-3.5 px-5 text-right">Chi tiết</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0]">
                    @forelse($auditLogs as $log)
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
                            <td class="py-4 px-5 font-mono text-xs font-medium text-[#0F172A] tabular-nums">#{{ $log->id }}</td>
                            <td class="py-4 px-5 font-mono text-xs text-[#64748B] tabular-nums whitespace-nowrap">
                                {{ $log->created_at->format('d/m/Y H:i:s') }}
                            </td>
                            <td class="py-4 px-5">
                                <div class="font-medium text-[#0F172A]">{{ $log->actor?->display_name ?? 'Hệ thống' }}</div>
                                <div class="text-xs text-[#64748B] mt-0.5">{{ $actorRoleText }}</div>
                            </td>
                            <td class="py-4 px-5">
                                <span class="font-mono text-xs font-semibold text-[#148F68]">
                                    {{ $log->action }}
                                </span>
                            </td>
                            <td class="py-4 px-5 text-xs">
                                <span class="font-semibold text-[#0F172A]">{{ $log->target_type }}</span>
                                @if($log->target_id)
                                    <span class="font-mono text-[#64748B]">#{{ $log->target_id }}</span>
                                @endif
                            </td>
                            <td class="py-4 px-5 text-xs text-[#64748B] max-w-xs truncate" title="{{ $log->reason }}">
                                {{ $log->reason ?? '—' }}
                            </td>
                            <td class="py-4 px-5 font-mono text-xs text-[#64748B]">
                                {{ $log->ip_address ?? '127.0.0.1' }}
                            </td>
                            <td class="py-4 px-5 text-right whitespace-nowrap">
                                @if($log->old_values || $log->new_values)
                                    <button type="button"
                                            onclick='openDiffModal({{ $log->id }}, @json($log->old_values), @json($log->new_values))'
                                            class="inline-flex items-center px-3 py-1.5 bg-white border border-[#E2E8F0] text-[#0F172A] rounded-lg text-xs font-semibold hover:bg-[#F8FAFC] hover:border-[#CBD5E1] transition-colors cursor-pointer">
                                        Xem chi tiết
                                    </button>
                                @else
                                    <span class="text-[#94A3B8]">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-10 text-center text-sm text-[#64748B]">
                                Không có bản ghi nào phù hợp với bộ lọc.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($auditLogs->hasPages())
            <div class="p-4 border-t border-[#E2E8F0] bg-white">
                {{ $auditLogs->links() }}
            </div>
        @endif
    </div>
</div>

<!-- Detail Modal -->
<div id="diffModal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-slate-900/40 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-2xl w-full border border-[#E2E8F0] shadow-xl overflow-hidden">
        <div class="p-5 border-b border-[#E2E8F0] bg-[#F8FAFC] flex items-center justify-between">
            <h3 class="text-sm font-bold text-[#0F172A]" id="diffModalTitle">Chi tiết thay đổi</h3>
            <button type="button" onclick="closeDiffModal()" class="text-[#64748B] hover:text-[#0F172A] cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
        </div>

        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4 text-xs font-mono">
            <div>
                <span class="block text-xs font-sans font-semibold text-rose-700 mb-1.5">Dữ liệu trước thay đổi</span>
                <pre id="oldValuesPre" class="p-3 bg-rose-50/60 border border-rose-200 rounded-lg text-rose-900 overflow-x-auto max-h-80 whitespace-pre-wrap"></pre>
            </div>
            <div>
                <span class="block text-xs font-sans font-semibold text-[#148F68] mb-1.5">Dữ liệu sau thay đổi</span>
                <pre id="newValuesPre" class="p-3 bg-emerald-50/60 border border-emerald-200 rounded-lg text-emerald-900 overflow-x-auto max-h-80 whitespace-pre-wrap"></pre>
            </div>
        </div>

        <div class="p-4 bg-[#F8FAFC] border-t border-[#E2E8F0] flex justify-end">
            <button type="button" onclick="closeDiffModal()" class="px-4 py-2 bg-[#148F68] text-white rounded-lg text-xs font-semibold hover:bg-[#0F7655] transition-colors cursor-pointer">
                Đóng
            </button>
        </div>
    </div>
</div>

<script>
    function openDiffModal(logId, oldVals, newVals) {
        document.getElementById('diffModalTitle').textContent = `Chi tiết thay đổi #${logId}`;
        document.getElementById('oldValuesPre').textContent = oldVals ? JSON.stringify(oldVals, null, 2) : 'Không có dữ liệu';
        document.getElementById('newValuesPre').textContent = newVals ? JSON.stringify(newVals, null, 2) : 'Không có dữ liệu';
        document.getElementById('diffModal').classList.remove('hidden');
    }

    function closeDiffModal() {
        document.getElementById('diffModal').classList.add('hidden');
    }
</script>
@endsection
