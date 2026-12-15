@php
    $resolvedAction = $action ?? url()->current();
    $resolvedResetUrl = $resetUrl ?? $resolvedAction;
    $resolvedSearchValue = array_key_exists('searchValue', get_defined_vars())
        ? (string) ($searchValue ?? '')
        : (string) request('search', '');
    $resolvedSearchPlaceholder = $searchPlaceholder ?? 'Tìm kiếm...';
    $resolvedDateFrom = $timeFilter['date_from'] ?? request('date_from', '');
    $resolvedDateTo = $timeFilter['date_to'] ?? request('date_to', '');
    $resolvedSortDir = $timeFilter['sort_dir'] ?? request('sort_dir', 'latest');
    $resolvedQuickPills = $quickPills ?? [];
    $resolvedHiddenInputs = $hiddenInputs ?? [];
    $resolvedExtraSelects = $extraSelects ?? [];
    $resolvedShowDateInputs = $showDateInputs ?? true;
    $resolvedShowSort = $showSort ?? true;
    $resolvedFilterKeys = $activeFilterKeys ?? ['search'];
    $resolvedExtraActive = $extraActive ?? false;

    $hasAnyActiveFilter = $resolvedExtraActive
        || ($resolvedDateFrom !== '')
        || ($resolvedDateTo !== '')
        || ($resolvedSortDir !== 'latest');

    if (!$hasAnyActiveFilter) {
        foreach ($resolvedFilterKeys as $filterKey) {
            if (request()->filled($filterKey)) {
                $hasAnyActiveFilter = true;
                break;
            }
        }
    }
@endphp

<div class="admin-filter-card">
    @if(!empty($resolvedQuickPills))
        <div class="quick-filter-pills" role="navigation" aria-label="Lọc nhanh">
            @foreach($resolvedQuickPills as $pill)
                <a href="{{ $pill['url'] }}"
                   class="quick-filter-pill {{ !empty($pill['active']) ? 'is-active' : '' }}">
                    <span>{{ $pill['label'] }}</span>
                    @if(array_key_exists('count', $pill) && $pill['count'] !== null)
                        <span class="quick-filter-pill-count">{{ number_format((int) $pill['count']) }}</span>
                    @endif
                </a>
            @endforeach
        </div>
    @endif

    <form method="GET" action="{{ $resolvedAction }}" class="admin-filter-bar">
        @foreach($resolvedHiddenInputs as $hiddenName => $hiddenVal)
            @if($hiddenVal !== null && $hiddenVal !== '')
                <input type="hidden" name="{{ $hiddenName }}" value="{{ $hiddenVal }}">
            @endif
        @endforeach

        <div class="admin-filter-search">
            <svg class="admin-filter-search-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
            </svg>
            <input type="text"
                   name="search"
                   value="{{ $resolvedSearchValue }}"
                   placeholder="{{ $resolvedSearchPlaceholder }}"
                   aria-label="Tìm kiếm"
                   class="admin-filter-input">
        </div>

        @foreach($resolvedExtraSelects as $select)
            <select name="{{ $select['name'] }}"
                    aria-label="{{ $select['ariaLabel'] ?? $select['placeholder'] ?? $select['name'] }}"
                    @if(!empty($select['disabled'])) disabled @endif
                    class="admin-filter-select {{ $select['class'] ?? '' }} {{ !empty($select['disabled']) ? 'bg-[#F8FAFC] text-[#64748B] cursor-not-allowed' : '' }}">
                @if(array_key_exists('placeholder', $select) && $select['placeholder'] !== null)
                    <option value="">{{ $select['placeholder'] }}</option>
                @endif
                @foreach($select['options'] ?? [] as $optionValue => $optionLabel)
                    <option value="{{ $optionValue }}" {{ (string) ($select['selected'] ?? '') === (string) $optionValue ? 'selected' : '' }}>
                        {{ $optionLabel }}
                    </option>
                @endforeach
            </select>
        @endforeach

        @if($resolvedShowDateInputs)
            <div class="admin-filter-date-group">
                <span class="admin-filter-date-label">Từ</span>
                <input type="date"
                       name="date_from"
                       value="{{ $resolvedDateFrom }}"
                       aria-label="Từ ngày"
                       title="Từ ngày"
                       class="admin-filter-date">
            </div>

            <div class="admin-filter-date-group">
                <span class="admin-filter-date-label">Đến</span>
                <input type="date"
                       name="date_to"
                       value="{{ $resolvedDateTo }}"
                       aria-label="Đến ngày"
                       title="Đến ngày"
                       class="admin-filter-date">
            </div>
        @endif

        @if($resolvedShowSort)
            <select name="sort_dir"
                    aria-label="Sắp xếp"
                    title="Sắp xếp theo thời gian"
                    class="admin-filter-select admin-filter-select-sort">
                <option value="latest" {{ $resolvedSortDir === 'latest' ? 'selected' : '' }}>Mới nhất</option>
                <option value="earliest" {{ $resolvedSortDir === 'earliest' ? 'selected' : '' }}>Cũ nhất</option>
            </select>
        @endif

        <button type="submit" class="admin-filter-btn">Lọc</button>

        @if($hasAnyActiveFilter)
            <a href="{{ $resolvedResetUrl }}" class="admin-filter-reset">Đặt lại</a>
        @endif
    </form>
</div>
