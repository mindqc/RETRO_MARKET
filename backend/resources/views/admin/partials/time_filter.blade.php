@php
    $selectedSortDir = strtolower(trim((string) request('sort_dir', 'latest'))) === 'earliest' ? 'earliest' : 'latest';
    $dateFromValue = (string) request('date_from', '');
    $dateToValue = (string) request('date_to', '');
    $resetHref = $resetUrl ?? url()->current();
    $keysToCheck = array_values(array_unique(array_merge(
        ['date_from', 'date_to'],
        is_array($activeFilterKeys ?? null) ? $activeFilterKeys : []
    )));

    $hasActiveFilter = (bool) ($extraActive ?? false)
        || $selectedSortDir === 'earliest'
        || request()->anyFilled($keysToCheck);
@endphp

<div class="{{ $containerClass ?? 'flex flex-wrap items-end gap-3 pt-3 border-t border-[#F1F5F9]' }}">
    <div class="w-full sm:w-auto sm:min-w-[160px]">
        <label class="block text-xs font-medium text-[#64748B] mb-1">Từ ngày</label>
        <input
            type="date"
            name="date_from"
            value="{{ $dateFromValue }}"
            class="w-full px-3 py-2 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]"
        >
    </div>

    <div class="w-full sm:w-auto sm:min-w-[160px]">
        <label class="block text-xs font-medium text-[#64748B] mb-1">Đến ngày</label>
        <input
            type="date"
            name="date_to"
            value="{{ $dateToValue }}"
            class="w-full px-3 py-2 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]"
        >
    </div>

    <div class="w-full sm:w-auto sm:min-w-[190px]">
        <label class="block text-xs font-medium text-[#64748B] mb-1">Sắp xếp</label>
        <select
            name="sort_dir"
            class="w-full px-3 py-2 text-sm border border-[#E2E8F0] rounded-lg bg-white text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]"
        >
            <option value="latest" @selected($selectedSortDir !== 'earliest')>Mới nhất (Trễ nhất)</option>
            <option value="earliest" @selected($selectedSortDir === 'earliest')>Cũ nhất (Sớm nhất)</option>
        </select>
    </div>

    @if($showSubmit ?? true)
        <div class="flex items-center gap-2 sm:ml-auto">
            <button
                type="submit"
                class="px-4 py-2 text-sm font-semibold bg-[#148F68] text-white rounded-lg hover:bg-[#0F7655] transition-colors cursor-pointer whitespace-nowrap"
            >
                Lọc
            </button>
            @if($hasActiveFilter)
                <a
                    href="{{ $resetHref }}"
                    class="px-3.5 py-2 text-sm font-medium bg-white border border-[#E2E8F0] rounded-lg text-[#64748B] hover:bg-[#F8FAFC] hover:text-[#0F172A] transition-colors whitespace-nowrap"
                >
                    Xóa lọc
                </a>
            @endif
        </div>
    @endif
</div>
