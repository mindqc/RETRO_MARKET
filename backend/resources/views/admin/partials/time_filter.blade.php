@php
    $dateFromVal = $timeFilter['date_from'] ?? request('date_from', '');
    $dateToVal = $timeFilter['date_to'] ?? request('date_to', '');
    $sortDirVal = $timeFilter['sort_dir'] ?? request('sort_dir', 'latest');
    $resetTarget = $resetUrl ?? url()->current();
    $extraKeys = $activeFilterKeys ?? ['search'];
    $hasExtraActive = $extraActive ?? false;

    $hasAnyFilter = $hasExtraActive
        || ($dateFromVal !== '')
        || ($dateToVal !== '')
        || ($sortDirVal !== 'latest');

    if (!$hasAnyFilter) {
        foreach ($extraKeys as $key) {
            if (request()->filled($key)) {
                $hasAnyFilter = true;
                break;
            }
        }
    }
@endphp

<div class="admin-filter-bar pt-2 border-t border-[#F1F5F9]">
    <div class="admin-filter-date-group">
        <span class="admin-filter-date-label">Từ</span>
        <input type="date"
               name="date_from"
               value="{{ $dateFromVal }}"
               aria-label="Từ ngày"
               class="admin-filter-date">
    </div>

    <div class="admin-filter-date-group">
        <span class="admin-filter-date-label">Đến</span>
        <input type="date"
               name="date_to"
               value="{{ $dateToVal }}"
               aria-label="Đến ngày"
               class="admin-filter-date">
    </div>

    <select name="sort_dir"
            aria-label="Sắp xếp"
            class="admin-filter-select admin-filter-select-sort">
        <option value="latest" {{ $sortDirVal === 'latest' ? 'selected' : '' }}>Mới nhất</option>
        <option value="earliest" {{ $sortDirVal === 'earliest' ? 'selected' : '' }}>Cũ nhất</option>
    </select>

    <button type="submit" class="admin-filter-btn">Lọc</button>

    @if($hasAnyFilter)
        <a href="{{ $resetTarget }}" class="admin-filter-reset">Đặt lại</a>
    @endif
</div>
