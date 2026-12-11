<?php

namespace App\Http\Controllers\Admin\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

trait HandlesTimeFilter
{
    /**
     * Resolve SQL sort direction from `sort_dir` query param (`latest` = desc, `earliest` = asc).
     */
    protected function resolveSortDirection(Request $request): string
    {
        return strtolower(trim((string) $request->input('sort_dir', 'latest'))) === 'earliest'
            ? 'asc'
            : 'desc';
    }

    /**
     * Normalize `sort_dir` query value for view/filter state.
     */
    protected function normalizedSortDir(Request $request): string
    {
        return $this->resolveSortDirection($request) === 'asc' ? 'earliest' : 'latest';
    }

    /**
     * Parse optional `date_from` and `date_to` (Y-m-d) in Asia/Ho_Chi_Minh converted to app timezone.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    protected function resolveDateRange(Request $request): array
    {
        $displayTimezone = 'Asia/Ho_Chi_Minh';
        $appTimezone = config('app.timezone', 'UTC');

        $from = null;
        $dateFrom = trim((string) $request->input('date_from', ''));
        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) === 1) {
            try {
                $from = Carbon::createFromFormat('Y-m-d', $dateFrom, $displayTimezone)
                    ->startOfDay()
                    ->timezone($appTimezone);
            } catch (\Throwable) {
                $from = null;
            }
        }

        $to = null;
        $dateTo = trim((string) $request->input('date_to', ''));
        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) === 1) {
            try {
                $to = Carbon::createFromFormat('Y-m-d', $dateTo, $displayTimezone)
                    ->endOfDay()
                    ->timezone($appTimezone);
            } catch (\Throwable) {
                $to = null;
            }
        }

        return [$from, $to];
    }

    /**
     * Apply `date_from` and `date_to` filtering onto a standard timestamp column.
     */
    protected function applyDateRangeFilter(Builder $query, Request $request, string $column = 'created_at'): void
    {
        [$from, $to] = $this->resolveDateRange($request);

        if ($from !== null) {
            $query->where($column, '>=', $from);
        }

        if ($to !== null) {
            $query->where($column, '<=', $to);
        }
    }

    /**
     * Apply `date_from` and `date_to` filtering onto a raw SQL timestamp expression (e.g. COALESCE or subquery).
     */
    protected function applyRawDateRangeFilter(Builder $query, Request $request, string $rawExpression): void
    {
        [$from, $to] = $this->resolveDateRange($request);

        if ($from !== null) {
            $query->whereRaw("({$rawExpression}) >= ?", [$from]);
        }

        if ($to !== null) {
            $query->whereRaw("({$rawExpression}) <= ?", [$to]);
        }
    }
}
