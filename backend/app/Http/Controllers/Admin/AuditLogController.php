<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesTimeFilter;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    use HandlesTimeFilter;
    public const CATEGORIES = [
        'all' => 'Tất cả',
        'moderation' => 'Kiểm duyệt',
        'products' => 'Quản lý sản phẩm',
        'disputes' => 'Tranh chấp & Khiếu nại',
        'users' => 'Người dùng',
        'system' => 'Hệ thống',
    ];

    public const CATEGORY_FILTER_LABELS = [
        'all' => 'Tất cả danh mục',
        'moderation' => 'Kiểm duyệt',
        'products' => 'Quản lý sản phẩm',
        'disputes' => 'Tranh chấp & Khiếu nại',
        'users' => 'Người dùng',
        'system' => 'Hệ thống & Đăng nhập',
    ];

    /**
     * Display Audit Logs Explorer (Screen A-AD-01).
     * Strictly Read-Only: Zero mutating endpoints.
     */
    public function index(Request $request): View
    {
        if (! $request->user()?->isAdmin()) {
            abort(403, 'Chỉ Quản trị viên mới có quyền tra cứu lịch sử thao tác hệ thống.');
        }

        $activeCategory = trim((string) $request->input('category', 'all'));
        if (! array_key_exists($activeCategory, self::CATEGORIES)) {
            $activeCategory = 'all';
        }

        $query = AuditLog::query()->with(['actor:id,display_name,email,role']);

        // Filter: category
        if ($activeCategory !== 'all') {
            $this->applyCategoryFilter($query, $activeCategory);
        }

        // Filter: action
        if ($action = trim((string) $request->input('action', ''))) {
            $query->where('action', $action);
        }

        // Filter: target_type
        if ($targetType = trim((string) $request->input('target_type', ''))) {
            $query->where('target_type', $targetType);
        }

        // Filter: actor_id
        if ($actorId = $request->input('actor_id')) {
            $query->where('actor_id', $actorId);
        }

        // Filter: date range (date_from / date_to)
        $this->applyDateRangeFilter($query, $request, 'created_at');

        // Search: reason, target_id, or actor display_name/email
        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function (Builder $q) use ($search) {
                $q->where('reason', 'ilike', "%{$search}%")
                    ->orWhereRaw('CAST(target_id AS TEXT) ILIKE ?', ["%{$search}%"])
                    ->orWhereHas('actor', fn (Builder $aq) => $aq
                        ->where('display_name', 'ilike', "%{$search}%")
                        ->orWhere('email', 'ilike', "%{$search}%"));
            });
        }

        // Summary stats
        $todayVn = now('Asia/Ho_Chi_Minh')->toDateString();
        $stats = [
            'total' => AuditLog::count(),
            'today' => AuditLog::whereDate('created_at', $todayVn)->count(),
            'actors_count' => AuditLog::whereNotNull('actor_id')->distinct('actor_id')->count('actor_id'),
            'actions_count' => AuditLog::distinct('action')->count('action'),
        ];

        // Category tab counts
        $categoryCounts = [
            'all' => $stats['total'],
            'moderation' => $this->countByCategory('moderation'),
            'products' => $this->countByCategory('products'),
            'disputes' => $this->countByCategory('disputes'),
            'users' => $this->countByCategory('users'),
            'system' => $this->countByCategory('system'),
        ];

        // Available actions (scoped to active category when selected) mapped to Vietnamese labels
        $actionsQuery = AuditLog::query();
        if ($activeCategory !== 'all') {
            $this->applyCategoryFilter($actionsQuery, $activeCategory);
        }
        $availableActions = $actionsQuery
            ->distinct()
            ->pluck('action')
            ->filter()
            ->sort()
            ->values()
            ->mapWithKeys(fn (string $act) => [$act => self::translateAction($act)]);

        $sortDirection = $this->resolveSortDirection($request);
        $auditLogs = $query
            ->orderBy('created_at', $sortDirection)
            ->orderBy('id', $sortDirection)
            ->paginate(20)
            ->withQueryString();

        $auditLogs->getCollection()->transform(function (AuditLog $log) {
            $categoryKey = self::resolveCategory((string) $log->action, $log->target_type);

            $log->setAttribute('category_key', $categoryKey);
            $log->setAttribute('category_label', self::CATEGORIES[$categoryKey] ?? 'Hệ thống');
            $log->setAttribute('action_label', self::translateAction((string) $log->action));
            $log->setAttribute('target_label', self::translateTarget($log->target_type, $log->target_id, $log->new_values, $log->old_values));
            $log->setAttribute(
                'formatted_created_at',
                $log->created_at
                    ? Carbon::parse($log->created_at)->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s')
                    : '—'
            );
            $log->setAttribute('change_highlights', self::buildChangeHighlights($log->old_values, $log->new_values));
            $log->setAttribute('formatted_old_values', self::formatValuesForDisplay($log->old_values));
            $log->setAttribute('formatted_new_values', self::formatValuesForDisplay($log->new_values));

            return $log;
        });

        $sevenDaysAgoVn = now('Asia/Ho_Chi_Minh')->subDays(6)->toDateString();

        return view('admin.audit_logs.index', [
            'auditLogs' => $auditLogs,
            'stats' => $stats,
            'categories' => self::CATEGORIES,
            'categoryFilterLabels' => self::CATEGORY_FILTER_LABELS,
            'categoryCounts' => $categoryCounts,
            'activeCategory' => $activeCategory,
            'availableActions' => $availableActions,
            'todayDate' => $todayVn,
            'sevenDaysAgoDate' => $sevenDaysAgoVn,
        ]);
    }

    protected function countByCategory(string $category): int
    {
        $query = AuditLog::query();
        $this->applyCategoryFilter($query, $category);

        return $query->count();
    }

    /**
     * Apply mutually exclusive SQL filtering for each of the 5 operational categories.
     */
    protected function applyCategoryFilter(Builder $query, string $category): void
    {
        match ($category) {
            'system' => $query->where(function (Builder $q) {
                $this->whereExplicitSystem($q);
                $q->orWhere(function (Builder $fallback) {
                    $fallback->whereNot(fn (Builder $sub) => $this->whereModeration($sub))
                        ->whereNot(fn (Builder $sub) => $this->whereDisputes($sub))
                        ->whereNot(fn (Builder $sub) => $this->whereUsers($sub))
                        ->whereNot(fn (Builder $sub) => $this->whereProducts($sub));
                });
            }),
            'moderation' => $query->where(function (Builder $q) {
                $q->whereNot(fn (Builder $sub) => $this->whereExplicitSystem($sub))
                    ->where(fn (Builder $sub) => $this->whereModeration($sub));
            }),
            'disputes' => $query->where(function (Builder $q) {
                $q->whereNot(fn (Builder $sub) => $this->whereExplicitSystem($sub))
                    ->whereNot(fn (Builder $sub) => $this->whereModeration($sub))
                    ->where(fn (Builder $sub) => $this->whereDisputes($sub));
            }),
            'users' => $query->where(function (Builder $q) {
                $q->whereNot(fn (Builder $sub) => $this->whereExplicitSystem($sub))
                    ->whereNot(fn (Builder $sub) => $this->whereModeration($sub))
                    ->whereNot(fn (Builder $sub) => $this->whereDisputes($sub))
                    ->where(fn (Builder $sub) => $this->whereUsers($sub));
            }),
            'products' => $query->where(function (Builder $q) {
                $q->whereNot(fn (Builder $sub) => $this->whereExplicitSystem($sub))
                    ->whereNot(fn (Builder $sub) => $this->whereModeration($sub))
                    ->whereNot(fn (Builder $sub) => $this->whereDisputes($sub))
                    ->whereNot(fn (Builder $sub) => $this->whereUsers($sub))
                    ->where(fn (Builder $sub) => $this->whereProducts($sub));
            }),
            default => null,
        };
    }

    protected function whereExplicitSystem(Builder $query): void
    {
        $query->where(function (Builder $q) {
            $q->whereRaw("UPPER(COALESCE(action, '')) IN ('ADMIN_LOGIN', 'ADMIN_LOGOUT', 'LOGIN', 'LOGOUT', 'AUTH_LOGIN', 'AUTH_LOGOUT', 'LOGIN_FAILED', 'ADMIN_LOGIN_FAILED', 'PASSWORD_CHANGED', 'ADMIN_PASSWORD_CHANGED', 'CACHE_CLEARED', 'TIME_TRAVEL')")
                ->orWhereRaw("UPPER(COALESCE(action, '')) LIKE 'SETTING_%'")
                ->orWhereRaw("UPPER(COALESCE(action, '')) LIKE 'SETTINGS_%'")
                ->orWhereRaw("UPPER(COALESCE(action, '')) LIKE 'PLATFORM_%'")
                ->orWhereRaw("UPPER(COALESCE(action, '')) LIKE 'CONFIG_%'")
                ->orWhereRaw("UPPER(COALESCE(action, '')) LIKE 'SYSTEM_%'")
                ->orWhereRaw("UPPER(COALESCE(action, '')) LIKE 'DEV_TOOLS_%'")
                ->orWhereRaw("UPPER(COALESCE(action, '')) LIKE 'DEMO_%'")
                ->orWhereRaw("LOWER(COALESCE(target_type, '')) IN ('system', 'auth', 'settings', 'platform_settings', 'config', 'dev_tools')");
        });
    }

    protected function whereModeration(Builder $query): void
    {
        $query->where(function (Builder $q) {
            $q->whereRaw("UPPER(COALESCE(action, '')) IN ('PRODUCT_APPROVED', 'PRODUCT_REJECTED', 'APPROVE_PRODUCT', 'REJECT_PRODUCT', 'MODERATION_APPROVED', 'MODERATION_REJECTED', 'REPORT_REVIEWED', 'REPORT_RESOLVED', 'REPORT_DISMISSED', 'VIOLATION_REPORT_RESOLVED', 'VIOLATION_REPORT_DISMISSED')")
                ->orWhereRaw("UPPER(COALESCE(action, '')) LIKE '%MODERAT%'")
                ->orWhereRaw("UPPER(COALESCE(action, '')) LIKE '%REPORT%'")
                ->orWhereRaw("LOWER(COALESCE(target_type, '')) IN ('reports', 'report', 'violation_reports', 'product_moderation_logs', 'moderation')");
        });
    }

    protected function whereDisputes(Builder $query): void
    {
        $query->where(function (Builder $q) {
            $q->whereRaw("UPPER(COALESCE(action, '')) LIKE 'DISPUTE_%'")
                ->orWhereRaw("UPPER(COALESCE(action, '')) LIKE 'ESCROW_%'")
                ->orWhereRaw("UPPER(COALESCE(action, '')) LIKE '%VERDICT%'")
                ->orWhereRaw("UPPER(COALESCE(action, '')) LIKE '%REFUND%'")
                ->orWhereRaw("UPPER(COALESCE(action, '')) IN ('STAFF_REQUEST_NOTE', 'ORDER_DISPUTED')")
                ->orWhereRaw("LOWER(COALESCE(target_type, '')) IN ('disputes', 'dispute', 'escrow', 'escrow_transactions', 'orders', 'order')");
        });
    }

    protected function whereUsers(Builder $query): void
    {
        $query->where(function (Builder $q) {
            $q->whereRaw("UPPER(COALESCE(action, '')) LIKE 'USER_%'")
                ->orWhereRaw("UPPER(COALESCE(action, '')) LIKE 'SELLER_%'")
                ->orWhereRaw("UPPER(COALESCE(action, '')) LIKE '%_USER'")
                ->orWhereRaw("UPPER(COALESCE(action, '')) LIKE '%ROLE%'")
                ->orWhereRaw("LOWER(COALESCE(target_type, '')) IN ('users', 'user', 'seller_profiles', 'user_profiles')");
        });
    }

    protected function whereProducts(Builder $query): void
    {
        $query->where(function (Builder $q) {
            $q->whereRaw("UPPER(COALESCE(action, '')) LIKE 'PRODUCT_%'")
                ->orWhereRaw("UPPER(COALESCE(action, '')) LIKE 'CATEGORY_%'")
                ->orWhereRaw("UPPER(COALESCE(action, '')) LIKE 'BRAND_%'")
                ->orWhereRaw("UPPER(COALESCE(action, '')) LIKE 'AUCTION_%'")
                ->orWhereRaw("UPPER(COALESCE(action, '')) IN ('HIDE_PRODUCT', 'UNHIDE_PRODUCT', 'RESTORE_PRODUCT', 'UPDATE_PRODUCT_PROMOTION')")
                ->orWhereRaw("LOWER(COALESCE(target_type, '')) IN ('products', 'product', 'categories', 'category', 'brands', 'brand', 'auctions', 'auction')");
        });
    }

    public static function resolveCategory(string $action, ?string $targetType): string
    {
        $act = strtoupper(trim($action));
        $target = strtolower(trim((string) $targetType));

        // 1. Explicit System & Auth actions
        if (
            in_array($act, [
                'ADMIN_LOGIN',
                'ADMIN_LOGOUT',
                'LOGIN',
                'LOGOUT',
                'AUTH_LOGIN',
                'AUTH_LOGOUT',
                'LOGIN_FAILED',
                'ADMIN_LOGIN_FAILED',
                'PASSWORD_CHANGED',
                'ADMIN_PASSWORD_CHANGED',
                'CACHE_CLEARED',
                'TIME_TRAVEL',
            ], true)
            || str_starts_with($act, 'SETTING_')
            || str_starts_with($act, 'SETTINGS_')
            || str_starts_with($act, 'PLATFORM_')
            || str_starts_with($act, 'CONFIG_')
            || str_starts_with($act, 'SYSTEM_')
            || str_starts_with($act, 'DEV_TOOLS_')
            || str_starts_with($act, 'DEMO_')
            || in_array($target, ['system', 'auth', 'settings', 'platform_settings', 'config', 'dev_tools'], true)
        ) {
            return 'system';
        }

        // 2. Moderation
        if (
            in_array($act, [
                'PRODUCT_APPROVED',
                'PRODUCT_REJECTED',
                'APPROVE_PRODUCT',
                'REJECT_PRODUCT',
                'MODERATION_APPROVED',
                'MODERATION_REJECTED',
                'REPORT_REVIEWED',
                'REPORT_RESOLVED',
                'REPORT_DISMISSED',
                'VIOLATION_REPORT_RESOLVED',
                'VIOLATION_REPORT_DISMISSED',
            ], true)
            || str_contains($act, 'MODERAT')
            || str_contains($act, 'REPORT')
            || in_array($target, ['reports', 'report', 'violation_reports', 'product_moderation_logs', 'moderation'], true)
        ) {
            return 'moderation';
        }

        // 3. Disputes & Escrow
        if (
            str_starts_with($act, 'DISPUTE_')
            || str_starts_with($act, 'ESCROW_')
            || str_contains($act, 'VERDICT')
            || str_contains($act, 'REFUND')
            || in_array($act, ['STAFF_REQUEST_NOTE', 'ORDER_DISPUTED'], true)
            || in_array($target, ['disputes', 'dispute', 'escrow', 'escrow_transactions', 'orders', 'order'], true)
        ) {
            return 'disputes';
        }

        // 4. Users
        if (
            str_starts_with($act, 'USER_')
            || str_starts_with($act, 'SELLER_')
            || str_ends_with($act, '_USER')
            || str_contains($act, 'ROLE')
            || in_array($target, ['users', 'user', 'seller_profiles', 'user_profiles'], true)
        ) {
            return 'users';
        }

        // 5. Products & Catalog
        if (
            str_starts_with($act, 'PRODUCT_')
            || str_starts_with($act, 'CATEGORY_')
            || str_starts_with($act, 'BRAND_')
            || str_starts_with($act, 'AUCTION_')
            || in_array($act, ['HIDE_PRODUCT', 'UNHIDE_PRODUCT', 'RESTORE_PRODUCT', 'UPDATE_PRODUCT_PROMOTION'], true)
            || in_array($target, ['products', 'product', 'categories', 'category', 'brands', 'brand', 'auctions', 'auction'], true)
        ) {
            return 'products';
        }

        return 'system';
    }

    public static function translateAction(string $action): string
    {
        $normalized = strtoupper(trim($action));

        $exactMap = [
            // Hệ thống & Đăng nhập
            'ADMIN_LOGIN' => 'Đăng nhập quản trị',
            'LOGIN' => 'Đăng nhập quản trị',
            'AUTH_LOGIN' => 'Đăng nhập quản trị',
            'ADMIN_LOGOUT' => 'Đăng xuất quản trị',
            'LOGOUT' => 'Đăng xuất quản trị',
            'AUTH_LOGOUT' => 'Đăng xuất quản trị',
            'ADMIN_LOGIN_FAILED' => 'Đăng nhập quản trị thất bại',
            'LOGIN_FAILED' => 'Đăng nhập thất bại',
            'PASSWORD_CHANGED' => 'Đổi mật khẩu quản trị',
            'ADMIN_PASSWORD_CHANGED' => 'Đổi mật khẩu quản trị',
            'PLATFORM_SETTING_UPDATED' => 'Cập nhật cấu hình hệ thống',
            'PLATFORM_CONFIG_UPDATED' => 'Cập nhật cấu hình hệ thống',
            'SETTING_UPDATED' => 'Cập nhật cấu hình hệ thống',
            'SETTINGS_UPDATED' => 'Cập nhật cấu hình hệ thống',
            'CONFIG_UPDATED' => 'Cập nhật cấu hình hệ thống',
            'CACHE_CLEARED' => 'Xóa bộ nhớ đệm hệ thống',
            'TIME_TRAVEL' => 'Giả lập thời gian hệ thống',

            // Kiểm duyệt
            'PRODUCT_APPROVED' => 'Duyệt sản phẩm',
            'APPROVE_PRODUCT' => 'Duyệt sản phẩm',
            'MODERATION_APPROVED' => 'Duyệt sản phẩm',
            'PRODUCT_REJECTED' => 'Từ chối sản phẩm',
            'REJECT_PRODUCT' => 'Từ chối sản phẩm',
            'MODERATION_REJECTED' => 'Từ chối sản phẩm',
            'REPORT_REVIEWED' => 'Xử lý báo cáo vi phạm',
            'REPORT_RESOLVED' => 'Xử lý báo cáo vi phạm',
            'VIOLATION_REPORT_RESOLVED' => 'Xử lý báo cáo vi phạm',
            'REPORT_DISMISSED' => 'Bỏ qua báo cáo vi phạm',
            'VIOLATION_REPORT_DISMISSED' => 'Bỏ qua báo cáo vi phạm',

            // Quản lý sản phẩm
            'PRODUCT_PROMOTION_UPDATED' => 'Cập nhật ưu đãi',
            'UPDATE_PRODUCT_PROMOTION' => 'Cập nhật ưu đãi',
            'PRODUCT_DISCOUNT_UPDATED' => 'Cập nhật ưu đãi',
            'PRODUCT_FEATURED_UPDATED' => 'Cập nhật sản phẩm nổi bật',
            'PRODUCT_HIDDEN' => 'Ẩn sản phẩm',
            'HIDE_PRODUCT' => 'Ẩn sản phẩm',
            'PRODUCT_UNHIDDEN' => 'Hiện lại sản phẩm',
            'UNHIDE_PRODUCT' => 'Hiện lại sản phẩm',
            'PRODUCT_RESTORED' => 'Hiện lại sản phẩm',
            'RESTORE_PRODUCT' => 'Hiện lại sản phẩm',
            'PRODUCT_UPDATED' => 'Cập nhật sản phẩm',
            'PRODUCT_CREATED' => 'Tạo sản phẩm mới',
            'PRODUCT_DELETED' => 'Xóa sản phẩm',
            'CATEGORY_CREATED' => 'Thêm danh mục mới',
            'CATEGORY_UPDATED' => 'Cập nhật danh mục',
            'CATEGORY_DELETED' => 'Xóa danh mục',
            'BRAND_CREATED' => 'Thêm thương hiệu mới',
            'BRAND_UPDATED' => 'Cập nhật thương hiệu',
            'BRAND_DELETED' => 'Xóa thương hiệu',
            'AUCTION_APPROVED' => 'Duyệt phiên đấu giá',
            'AUCTION_CANCELLED' => 'Hủy phiên đấu giá',
            'AUCTION_CLOSED' => 'Đóng phiên đấu giá',
            'AUCTION_ENDED' => 'Kết thúc phiên đấu giá',

            // Tranh chấp & Khiếu nại
            'DISPUTE_REQUEST_MORE_INFO' => 'Yêu cầu bổ sung bằng chứng',
            'DISPUTE_REQUEST_INFO' => 'Yêu cầu bổ sung bằng chứng',
            'STAFF_REQUEST_NOTE' => 'Yêu cầu bổ sung bằng chứng',
            'DISPUTE_RESOLVED' => 'Phán quyết khiếu nại',
            'DISPUTE_VERDICT' => 'Phán quyết khiếu nại',
            'DISPUTE_APPROVE_BUYER_REFUND' => 'Phán quyết hoàn tiền người mua',
            'DISPUTE_BUYER_REFUND_VERDICT' => 'Phán quyết hoàn tiền người mua',
            'DISPUTE_REFUND_BUYER' => 'Phán quyết hoàn tiền người mua',
            'DISPUTE_RELEASE_TO_SELLER' => 'Phán quyết giải ngân người bán',
            'DISPUTE_SELLER_RELEASE_VERDICT' => 'Phán quyết giải ngân người bán',
            'DISPUTE_PARTIAL_REFUND' => 'Phán quyết hoàn tiền một phần',
            'DISPUTE_PARTIAL_REFUND_VERDICT' => 'Phán quyết hoàn tiền một phần',
            'DISPUTE_ASSIGNED' => 'Phân công xử lý khiếu nại',
            'DISPUTE_ESCALATED' => 'Chuyển cấp xử lý khiếu nại',
            'ESCROW_RELEASED' => 'Giải ngân tiền tạm giữ',
            'ESCROW_REFUNDED' => 'Hoàn tiền tạm giữ',
            'ESCROW_FROZEN' => 'Đóng băng tiền tạm giữ',
            'ESCROW_HELD' => 'Tạm giữ tiền đơn hàng',

            // Người dùng
            'USER_SUSPENDED' => 'Khóa tài khoản',
            'SUSPEND_USER' => 'Khóa tài khoản',
            'USER_LOCKED' => 'Khóa tài khoản',
            'LOCK_USER' => 'Khóa tài khoản',
            'USER_BANNED' => 'Khóa tài khoản',
            'USER_ACTIVATED' => 'Mở khóa tài khoản',
            'ACTIVATE_USER' => 'Mở khóa tài khoản',
            'USER_UNLOCKED' => 'Mở khóa tài khoản',
            'UNLOCK_USER' => 'Mở khóa tài khoản',
            'USER_UNSUSPENDED' => 'Mở khóa tài khoản',
            'USER_STATUS_UPDATED' => 'Cập nhật trạng thái tài khoản',
            'UPDATE_USER_STATUS' => 'Cập nhật trạng thái tài khoản',
            'USER_ROLE_UPDATED' => 'Đổi vai trò tài khoản',
            'UPDATE_USER_ROLE' => 'Đổi vai trò tài khoản',
            'CHANGE_USER_ROLE' => 'Đổi vai trò tài khoản',
            'USER_UPDATED' => 'Cập nhật thông tin tài khoản',
            'SELLER_VERIFIED' => 'Xác thực tài khoản người bán',
        ];

        if (isset($exactMap[$normalized])) {
            return $exactMap[$normalized];
        }

        // Dynamic Vietnamese fallback so raw English codes never display
        return match (true) {
            str_contains($normalized, 'LOGIN') => 'Đăng nhập quản trị',
            str_contains($normalized, 'LOGOUT') => 'Đăng xuất quản trị',
            str_contains($normalized, 'PARTIAL_REFUND') => 'Phán quyết hoàn tiền một phần',
            str_contains($normalized, 'BUYER_REFUND') => 'Phán quyết hoàn tiền người mua',
            str_contains($normalized, 'RELEASE_TO_SELLER') || str_contains($normalized, 'SELLER_RELEASE') => 'Phán quyết giải ngân người bán',
            str_contains($normalized, 'VERDICT') => 'Phán quyết khiếu nại',
            str_contains($normalized, 'REQUEST_INFO') || str_contains($normalized, 'REQUEST_MORE_INFO') => 'Yêu cầu bổ sung bằng chứng',
            str_contains($normalized, 'DISPUTE') => 'Xử lý khiếu nại',
            str_contains($normalized, 'ESCROW') => 'Xử lý tiền tạm giữ',
            str_contains($normalized, 'UNHIDE') || str_contains($normalized, 'RESTORE') => 'Hiện lại sản phẩm',
            str_contains($normalized, 'HIDE') || str_contains($normalized, 'HIDDEN') => 'Ẩn sản phẩm',
            str_contains($normalized, 'PROMOTION') || str_contains($normalized, 'DISCOUNT') => 'Cập nhật ưu đãi',
            str_contains($normalized, 'APPROV') => 'Duyệt sản phẩm',
            str_contains($normalized, 'REJECT') => 'Từ chối sản phẩm',
            str_contains($normalized, 'REPORT') => 'Xử lý báo cáo vi phạm',
            str_contains($normalized, 'ROLE') => 'Đổi vai trò tài khoản',
            str_contains($normalized, 'SUSPEND') || str_contains($normalized, 'LOCK') || str_contains($normalized, 'BAN') => 'Khóa tài khoản',
            str_contains($normalized, 'ACTIVATE') || str_contains($normalized, 'UNLOCK') => 'Mở khóa tài khoản',
            str_contains($normalized, 'CATEGORY') => 'Cập nhật danh mục',
            str_contains($normalized, 'BRAND') => 'Cập nhật thương hiệu',
            str_contains($normalized, 'AUCTION') => 'Quản lý phiên đấu giá',
            str_contains($normalized, 'SETTING') || str_contains($normalized, 'CONFIG') => 'Cập nhật cấu hình hệ thống',
            str_contains($normalized, 'DEV_TOOLS') || str_contains($normalized, 'DEMO') => 'Thao tác công cụ vận hành',
            default => 'Thao tác hệ thống',
        };
    }

    public static function translateTarget(
        ?string $targetType,
        ?int $targetId,
        ?array $newValues = null,
        ?array $oldValues = null
    ): string {
        $normalized = strtolower(trim((string) $targetType));

        $typeLabel = match ($normalized) {
            'products', 'product' => 'Sản phẩm',
            'users', 'user' => 'Người dùng',
            'seller_profiles', 'user_profiles' => 'Hồ sơ người dùng',
            'disputes', 'dispute' => 'Khiếu nại',
            'orders', 'order' => 'Đơn hàng',
            'escrow', 'escrow_transactions' => 'Tiền tạm giữ',
            'categories', 'category' => 'Danh mục',
            'brands', 'brand' => 'Thương hiệu',
            'auctions', 'auction' => 'Phiên đấu giá',
            'reports', 'report', 'violation_reports' => 'Báo cáo vi phạm',
            'product_moderation_logs', 'moderation' => 'Hồ sơ kiểm duyệt',
            'settings', 'platform_settings', 'config' => 'Cấu hình hệ thống',
            'auth', 'system', '' => 'Hệ thống',
            default => 'Hệ thống',
        };

        $code = $newValues['product_code']
            ?? $newValues['dispute_code']
            ?? $newValues['order_code']
            ?? $oldValues['product_code']
            ?? $oldValues['dispute_code']
            ?? $oldValues['order_code']
            ?? null;

        if (is_string($code) && trim($code) !== '') {
            return "{$typeLabel} {$code}";
        }

        $displayName = $newValues['display_name'] ?? $oldValues['display_name'] ?? null;
        if (is_string($displayName) && trim($displayName) !== '') {
            return "{$typeLabel}: {$displayName}";
        }

        if ($targetId) {
            return "{$typeLabel} #{$targetId}";
        }

        return $typeLabel;
    }

    /**
     * Build concise Vietnamese highlights comparing old and new values.
     *
     * @return array<int, string>
     */
    public static function buildChangeHighlights(?array $oldValues, ?array $newValues): array
    {
        if (empty($oldValues) && empty($newValues)) {
            return [];
        }

        $old = is_array($oldValues) ? $oldValues : [];
        $new = is_array($newValues) ? $newValues : [];

        $priorityFields = [
            'status',
            'role',
            'discount_percent',
            'is_featured',
            'verdict',
            'partial_refund_to_buyer',
            'verification_level',
        ];

        $highlights = [];

        foreach ($priorityFields as $field) {
            $hasOld = array_key_exists($field, $old);
            $hasNew = array_key_exists($field, $new);

            if (! $hasOld && ! $hasNew) {
                continue;
            }

            $label = self::translateFieldName($field);
            $oldFormatted = $hasOld ? self::translateFieldValue($field, $old[$field]) : null;
            $newFormatted = $hasNew ? self::translateFieldValue($field, $new[$field]) : null;

            if ($hasOld && $hasNew && $oldFormatted !== $newFormatted) {
                $highlights[] = "{$label}: {$oldFormatted} → {$newFormatted}";
            } elseif ($hasNew && $newFormatted !== null && $newFormatted !== '') {
                $highlights[] = "{$label}: {$newFormatted}";
            }
        }

        return array_slice($highlights, 0, 3);
    }

    /**
     * Translate array payload keys and values into natural Vietnamese for the detail modal.
     *
     * @return array<string, string>|null
     */
    public static function formatValuesForDisplay(?array $values): ?array
    {
        if (empty($values)) {
            return null;
        }

        $formatted = [];
        foreach ($values as $key => $val) {
            $label = self::translateFieldName((string) $key);
            $formatted[$label] = self::translateFieldValue((string) $key, $val);
        }

        return $formatted;
    }

    protected static function translateFieldName(string $field): string
    {
        return match (strtolower($field)) {
            'status' => 'Trạng thái',
            'role' => 'Vai trò',
            'discount_percent' => 'Mức giảm giá',
            'is_featured' => 'Sản phẩm nổi bật',
            'verification_level' => 'Mức độ xác thực',
            'product_code' => 'Mã sản phẩm',
            'title' => 'Tên sản phẩm',
            'listing_type' => 'Hình thức bán',
            'rejection_reason' => 'Lý do từ chối',
            'dispute_code' => 'Mã khiếu nại',
            'verdict' => 'Phán quyết',
            'partial_refund_to_buyer' => 'Tiền hoàn một phần',
            'resolution_note' => 'Ghi chú xử lý',
            'message_note' => 'Nội dung yêu cầu',
            'display_name' => 'Tên hiển thị',
            'email' => 'Email',
            'value' => 'Giá trị',
            'key' => 'Cấu hình',
            default => ucfirst(str_replace('_', ' ', $field)),
        };
    }

    protected static function translateFieldValue(string $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'Không có';
        }

        if (is_bool($value)) {
            return $value ? 'Bật' : 'Tắt';
        }

        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE) ?: '—';
        }

        $str = (string) $value;
        $upper = strtoupper($str);
        $lowerField = strtolower($field);

        if ($lowerField === 'discount_percent' && is_numeric($value)) {
            return ((int) $value) . '%';
        }

        if ($lowerField === 'partial_refund_to_buyer' && is_numeric($value)) {
            return number_format((float) $value, 0, ',', '.') . ' đ';
        }

        return match ($upper) {
            'PENDING_REVIEW' => 'Chờ kiểm duyệt',
            'APPROVED' => 'Đang hiển thị',
            'REJECTED' => 'Bị từ chối',
            'HIDDEN' => 'Đã ẩn',
            'SOLD' => 'Đã bán',
            'DRAFT' => 'Bản nháp',
            'ACTIVE' => 'Đang hoạt động',
            'SUSPENDED' => 'Đã khóa',
            'FIXED_PRICE' => 'Mua ngay',
            'AUCTION' => 'Đấu giá',
            'MODERATOR_REVIEWED' => 'Kiểm duyệt tiêu chuẩn',
            'EXPERT_VERIFIED' => 'Chuyên gia thẩm định',
            'UNVERIFIED' => 'Chưa xác thực',
            'OPEN' => 'Đang mở',
            'NEED_MORE_INFO' => 'Cần bổ sung bằng chứng',
            'RESOLVED' => 'Đã giải quyết',
            'APPROVE_BUYER_REFUND' => 'Hoàn tiền cho người mua',
            'RELEASE_TO_SELLER' => 'Giải ngân cho người bán',
            'PARTIAL_REFUND' => 'Hoàn tiền một phần',
            'ADMIN' => 'Quản trị viên',
            'MODERATOR' => 'Kiểm duyệt viên',
            'SUPPORT' => 'Nhân viên hỗ trợ',
            'REGISTERED_USER' => 'Người dùng',
            default => $str,
        };
    }
}

