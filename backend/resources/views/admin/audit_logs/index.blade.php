@extends('layouts.admin')

@section('title', 'Lịch sử thao tác')
@section('header_title', 'Lịch sử thao tác')

@section('content')
<div class="space-y-6">
    <!-- Đường dẫn và tiêu đề -->
    <div>
        <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
            <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A]">Tổng quan</a>
            <span>&rsaquo;</span>
            <span class="text-[#0F172A] font-medium">Lịch sử thao tác</span>
        </nav>
        <h1 class="text-2xl font-bold text-[#0F172A]">Lịch sử thao tác</h1>
        <p class="text-sm text-[#64748B] mt-1">
            Theo dõi toàn bộ hoạt động quản trị theo từng danh mục công việc, sắp xếp mới nhất lên đầu.
        </p>
    </div>

    <!-- Thẻ thống kê nhanh -->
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

    <!-- Hàng thẻ danh mục -->
    <div class="bg-white p-2 rounded-xl border border-[#E2E8F0]">
        <div class="flex flex-wrap items-center gap-1.5">
            @foreach($categories as $categoryKey => $categoryLabel)
                @php
                    $isActive = $activeCategory === $categoryKey;
                    $tabParams = array_filter([
                        'category' => $categoryKey === 'all' ? null : $categoryKey,
                        'search' => request('search'),
                        'date_from' => request('date_from'),
                        'date_to' => request('date_to'),
                        'sort_dir' => request('sort_dir'),
                    ], static fn ($value) => $value !== null && $value !== '');
                @endphp
                <a href="{{ route('admin.audit_logs.index', $tabParams) }}"
                   class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg text-xs font-semibold transition-colors whitespace-nowrap {{ $isActive ? 'bg-[#148F68] text-white' : 'text-[#475569] hover:bg-[#F8FAFC] hover:text-[#0F172A]' }}">
                    <span>{{ $categoryLabel }}</span>
                    <span class="inline-flex items-center justify-center min-w-[1.35rem] h-5 px-1.5 rounded-full text-[11px] font-mono tabular-nums {{ $isActive ? 'bg-white/20 text-white' : 'bg-[#F1F5F9] text-[#64748B]' }}">
                        {{ number_format($categoryCounts[$categoryKey] ?? 0) }}
                    </span>
                </a>
            @endforeach
        </div>
    </div>

    <!-- Thanh tìm kiếm và lọc nhanh 2 tầng -->
    @php
        $currentDateFrom = (string) ($timeFilter['date_from'] ?? request('date_from', ''));
        $currentDateTo = (string) ($timeFilter['date_to'] ?? request('date_to', ''));
        $todayStr = $todayDate ?? now('Asia/Ho_Chi_Minh')->toDateString();
        $sevenDaysAgoStr = $sevenDaysAgoDate ?? now('Asia/Ho_Chi_Minh')->subDays(6)->toDateString();

        $auditBaseParams = array_filter([
            'category' => $activeCategory !== 'all' ? $activeCategory : null,
            'search' => request('search'),
            'action' => request('action'),
            'sort_dir' => request('sort_dir'),
        ], static fn ($v) => $v !== null && $v !== '');

        $isTodayPreset = ($currentDateFrom === $todayStr && $currentDateTo === $todayStr);
        $isLast7DaysPreset = ($currentDateFrom === $sevenDaysAgoStr && $currentDateTo === $todayStr);
        $isAllTimePreset = ($currentDateFrom === '' && $currentDateTo === '');

        $auditQuickPills = [
            ['label' => 'Tất cả', 'url' => route('admin.audit_logs.index', $auditBaseParams), 'active' => $isAllTimePreset],
            ['label' => 'Hôm nay', 'url' => route('admin.audit_logs.index', array_merge($auditBaseParams, ['date_from' => $todayStr, 'date_to' => $todayStr])), 'active' => $isTodayPreset],
            ['label' => '7 ngày qua', 'url' => route('admin.audit_logs.index', array_merge($auditBaseParams, ['date_from' => $sevenDaysAgoStr, 'date_to' => $todayStr])), 'active' => $isLast7DaysPreset],
        ];
    @endphp

    @include('admin.partials.compact_filter', [
        'action' => route('admin.audit_logs.index'),
        'resetUrl' => route('admin.audit_logs.index'),
        'quickPills' => $auditQuickPills,
        'searchPlaceholder' => 'Tìm nội dung, mã đối tượng, tên nhân viên...',
        'hiddenInputs' => [
            'category' => $activeCategory !== 'all' ? $activeCategory : null,
            'target_type' => request('target_type'),
            'actor_id' => request('actor_id'),
        ],
        'extraSelects' => [
            [
                'name' => 'action',
                'placeholder' => 'Tất cả thao tác',
                'options' => $availableActions instanceof \Illuminate\Support\Collection ? $availableActions->all() : (array) $availableActions,
                'selected' => (string) request('action', ''),
            ],
        ],
        'activeFilterKeys' => ['search', 'action', 'target_type', 'actor_id'],
        'extraActive' => $activeCategory !== 'all',
    ])

    <!-- Bảng lịch sử thao tác -->
    <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs font-semibold text-[#64748B]">
                        <th class="py-3.5 px-4 whitespace-nowrap">Thời gian</th>
                        <th class="py-3.5 px-4 whitespace-nowrap">Nhân viên thực hiện</th>
                        <th class="py-3.5 px-4 whitespace-nowrap">Danh mục</th>
                        <th class="py-3.5 px-4 whitespace-nowrap">Thao tác</th>
                        <th class="py-3.5 px-4 whitespace-nowrap">Mục tác động</th>
                        <th class="py-3.5 px-4">Nội dung thay đổi</th>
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
                                default => 'Hệ thống',
                            };

                            $categoryBadgeClass = match($log->category_key) {
                                'moderation' => 'bg-emerald-50 text-[#0F7655] border-emerald-200',
                                'products' => 'bg-sky-50 text-sky-700 border-sky-200',
                                'disputes' => 'bg-amber-50 text-amber-800 border-amber-200',
                                'users' => 'bg-violet-50 text-violet-700 border-violet-200',
                                default => 'bg-slate-100 text-slate-700 border-slate-200',
                            };
                        @endphp
                        <tr class="hover:bg-[#F8FAFC] transition-colors align-top">
                            <td class="py-4 px-4 font-mono text-xs text-[#334155] tabular-nums whitespace-nowrap">
                                {{ $log->formatted_created_at }}
                            </td>
                            <td class="py-4 px-4 whitespace-nowrap">
                                <div class="font-semibold text-[#0F172A] text-xs">
                                    {{ $log->actor?->display_name ?? 'Hệ thống' }}
                                </div>
                                <div class="text-[11px] text-[#64748B] mt-0.5">{{ $actorRoleText }}</div>
                            </td>
                            <td class="py-4 px-4 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-md border text-[11px] font-semibold {{ $categoryBadgeClass }}">
                                    {{ $log->category_label }}
                                </span>
                            </td>
                            <td class="py-4 px-4 whitespace-nowrap">
                                <span class="text-xs font-semibold text-[#0F172A]">
                                    {{ $log->action_label }}
                                </span>
                            </td>
                            <td class="py-4 px-4 text-xs text-[#334155] font-medium whitespace-nowrap">
                                {{ $log->target_label }}
                            </td>
                            <td class="py-4 px-4 text-xs text-[#334155] min-w-[260px]">
                                <div class="leading-relaxed text-[#0F172A]">
                                    {{ $log->reason ?: 'Không có ghi chú thêm.' }}
                                </div>

                                @if(!empty($log->change_highlights))
                                    <div class="flex flex-wrap gap-1.5 mt-2">
                                        @foreach($log->change_highlights as $highlight)
                                            <span class="inline-flex items-center px-2 py-0.5 rounded bg-[#F8FAFC] border border-[#E2E8F0] text-[11px] text-[#475569]">
                                                {{ $highlight }}
                                            </span>
                                        @endforeach
                                    </div>
                                @endif

                                @if($log->formatted_old_values || $log->formatted_new_values)
                                    <div class="mt-2">
                                        <button type="button"
                                                onclick='openDiffModal(@json($log->action_label), @json($log->target_label), @json($log->formatted_created_at), @json($log->formatted_old_values), @json($log->formatted_new_values))'
                                                class="inline-flex items-center px-2.5 py-1 bg-white border border-[#E2E8F0] text-[#148F68] rounded-md text-[11px] font-semibold hover:bg-[#ECFDF5] hover:border-[#A7F3D0] transition-colors cursor-pointer">
                                            Xem chi tiết thay đổi
                                        </button>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-12 text-center text-sm text-[#64748B]">
                                Không có bản ghi thao tác nào phù hợp với bộ lọc hiện tại.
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

<!-- Hộp thoại xem chi tiết thay đổi -->
<div id="diffModal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-slate-900/40 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-2xl w-full border border-[#E2E8F0] shadow-xl overflow-hidden">
        <div class="p-5 border-b border-[#E2E8F0] bg-[#F8FAFC] flex items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-bold text-[#0F172A]" id="diffModalTitle">Chi tiết thay đổi</h3>
                <p class="text-xs text-[#64748B] mt-0.5" id="diffModalSubtitle"></p>
            </div>
            <button type="button" onclick="closeDiffModal()" class="text-[#64748B] hover:text-[#0F172A] cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
        </div>

        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
            <div>
                <span class="block text-xs font-semibold text-rose-700 mb-2">Trước khi thay đổi</span>
                <div id="oldValuesContainer" class="p-3.5 bg-rose-50/50 border border-rose-200 rounded-lg text-rose-950 space-y-1.5 max-h-80 overflow-y-auto"></div>
            </div>
            <div>
                <span class="block text-xs font-semibold text-[#0F7655] mb-2">Sau khi thay đổi</span>
                <div id="newValuesContainer" class="p-3.5 bg-emerald-50/50 border border-emerald-200 rounded-lg text-emerald-950 space-y-1.5 max-h-80 overflow-y-auto"></div>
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
    function renderValueList(containerId, data) {
        const container = document.getElementById(containerId);
        container.innerHTML = '';

        if (!data || Object.keys(data).length === 0) {
            const empty = document.createElement('p');
            empty.className = 'text-xs text-[#64748B] italic';
            empty.textContent = 'Không có dữ liệu trước đó.';
            container.appendChild(empty);
            return;
        }

        Object.entries(data).forEach(([label, value]) => {
            const row = document.createElement('div');
            row.className = 'flex items-start justify-between gap-3 py-1 border-b border-black/5 last:border-b-0';

            const keyEl = document.createElement('span');
            keyEl.className = 'font-medium text-[#475569] shrink-0';
            keyEl.textContent = label;

            const valEl = document.createElement('span');
            valEl.className = 'font-semibold text-[#0F172A] text-right break-words';
            valEl.textContent = String(value);

            row.appendChild(keyEl);
            row.appendChild(valEl);
            container.appendChild(row);
        });
    }

    function openDiffModal(actionLabel, targetLabel, timestamp, oldVals, newVals) {
        document.getElementById('diffModalTitle').textContent = actionLabel || 'Chi tiết thay đổi';
        document.getElementById('diffModalSubtitle').textContent = `${targetLabel || ''} • ${timestamp || ''}`;
        renderValueList('oldValuesContainer', oldVals);
        renderValueList('newValuesContainer', newVals);
        document.getElementById('diffModal').classList.remove('hidden');
    }

    function closeDiffModal() {
        document.getElementById('diffModal').classList.add('hidden');
    }

    document.getElementById('diffModal')?.addEventListener('click', function (event) {
        if (event.target === this) {
            closeDiffModal();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeDiffModal();
        }
    });
</script>
@endsection
