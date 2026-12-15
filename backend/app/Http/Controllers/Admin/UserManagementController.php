<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Admin\Concerns\HandlesTimeFilter;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use App\Services\Governance\AuditLogService;
use App\Services\Governance\UserGovernanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class UserManagementController extends Controller
{
    use HandlesTimeFilter;

    public function __construct(
        protected UserGovernanceService $userGovernanceService,
        protected AuditLogService $auditLogService
    ) {}

    /**
     * Display User Management List (Screen A-US-01).
     */
    public function index(Request $request): View
    {
        // Auto-sync: suspend any active App user whose trust_score < 50
        SellerProfile::syncLowTrustSuspensions();

        $staffRoles = [UserRole::ADMIN, UserRole::MODERATOR, UserRole::SUPPORT];
        $appUsersQuery = static fn () => User::query()->whereNotIn('role', $staffRoles);

        $query = $appUsersQuery()->with(['sellerProfile']);

        // Search: display_name, email, phone
        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('display_name', 'ilike', "%{$search}%")
                    ->orWhere('email', 'ilike', "%{$search}%")
                    ->orWhere('phone', 'ilike', "%{$search}%");
            });
        }

        // Status filter
        $statusFilter = strtoupper(trim((string) $request->input('status', '')));
        if ($statusFilter === UserStatus::ACTIVE->value) {
            $query->where('status', UserStatus::ACTIVE);
        } elseif ($statusFilter === UserStatus::SUSPENDED->value) {
            $query->where('status', UserStatus::SUSPENDED);
        } elseif ($statusFilter === UserStatus::BANNED->value) {
            $query->where('status', UserStatus::BANNED);
        }

        // Filter: Date range (date_from / date_to)
        $this->applyDateRangeFilter($query, $request, 'created_at');

        // Summary Stats (App users only, excluding internal staff)
        $stats = [
            'total' => $appUsersQuery()->count(),
            'active' => $appUsersQuery()->where('status', UserStatus::ACTIVE)->count(),
            'suspended' => $appUsersQuery()->where('status', '!=', UserStatus::ACTIVE)->count(),
            'sellers' => SellerProfile::whereHas('user', static function ($q) use ($staffRoles): void {
                $q->whereNotIn('role', $staffRoles);
            })->count(),
        ];

        $sortDirection = $this->resolveSortDirection($request);
        $users = $query
            ->orderBy('created_at', $sortDirection)
            ->orderBy('id', $sortDirection)
            ->paginate(15)
            ->withQueryString();

        return view('admin.users.index', compact('users', 'stats'));
    }

    /**
     * Ensure the current authenticated actor has supreme Admin privileges.
     */
    protected function ensureAdminActor(Request $request): User
    {
        /** @var \App\Models\User|null $actor */
        $actor = Auth::guard('web')->user() ?? $request->user();
        $actorRole = $actor?->role instanceof \BackedEnum
            ? strtolower((string) $actor->role->value)
            : strtolower((string) ($actor?->role ?? ''));

        if (! $actor || ! ($actor->isAdmin() || $actorRole === 'admin')) {
            abort(403, 'Chỉ Quản trị viên (Admin) mới có quyền thực hiện thao tác này.');
        }

        return $actor;
    }

    /**
     * Display Internal Staff Management List (Admin only).
     */
    public function staffIndex(Request $request): View
    {
        $this->ensureAdminActor($request);

        $staffRoles = [UserRole::ADMIN, UserRole::MODERATOR, UserRole::SUPPORT];
        $operationalRoles = [UserRole::MODERATOR, UserRole::SUPPORT];
        $query = User::query()->whereIn('role', $staffRoles);

        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('display_name', 'ilike', "%{$search}%")
                    ->orWhere('email', 'ilike', "%{$search}%")
                    ->orWhere('phone', 'ilike', "%{$search}%");
            });
        }

        $roleFilter = strtolower(trim((string) $request->input('role', '')));
        if ($roleFilter === 'admin') {
            $query->where('role', UserRole::ADMIN);
        } elseif (in_array($roleFilter, ['operations', 'moderator', 'support'], true)) {
            $query->whereIn('role', $operationalRoles);
        }

        $statusFilter = strtoupper(trim((string) $request->input('status', '')));
        $statusMap = [
            'ACTIVE' => UserStatus::ACTIVE,
            'SUSPENDED' => UserStatus::SUSPENDED,
        ];
        if (isset($statusMap[$statusFilter])) {
            $query->where('status', $statusMap[$statusFilter]);
        }

        // Filter: Date range (date_from / date_to)
        $this->applyDateRangeFilter($query, $request, 'created_at');

        $stats = [
            'total' => User::whereIn('role', $staffRoles)->count(),
            'admins' => User::where('role', UserRole::ADMIN)->count(),
            'operations' => User::whereIn('role', $operationalRoles)->count(),
            'active' => User::whereIn('role', $staffRoles)->where('status', UserStatus::ACTIVE)->count(),
            'suspended' => User::whereIn('role', $staffRoles)->where('status', UserStatus::SUSPENDED)->count(),
        ];

        $sortDirection = $this->resolveSortDirection($request);
        $staffMembers = $query
            ->orderBy('created_at', $sortDirection)
            ->orderBy('id', $sortDirection)
            ->paginate(15)
            ->withQueryString();

        return view('admin.staff.index', compact('staffMembers', 'stats'));
    }

    /**
     * Display Internal Staff Detail Page (Admin only).
     */
    public function staffShow(Request $request, int $user): View
    {
        $this->ensureAdminActor($request);

        $staffRoles = [UserRole::ADMIN, UserRole::MODERATOR, UserRole::SUPPORT];
        $staffMember = User::whereIn('role', $staffRoles)->findOrFail($user);

        $auditLogs = AuditLog::where('target_type', 'users')
            ->where('target_id', $staffMember->id)
            ->with(['actor'])
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        return view('admin.staff.show', compact('staffMember', 'auditLogs'));
    }

    /**
     * Update an internal staff account status (Admin only).
     */
    public function updateStaffStatus(Request $request, int $user): RedirectResponse
    {
        $actor = $this->ensureAdminActor($request);

        $validated = $request->validate([
            'status' => 'required|string|in:ACTIVE,SUSPENDED',
            'reason' => 'required|string|min:5|max:1000',
        ], [
            'status.required' => 'Vui lòng chọn trạng thái tài khoản.',
            'status.in' => 'Trạng thái tài khoản không hợp lệ.',
            'reason.required' => 'Vui lòng nhập lý do (bắt buộc).',
            'reason.min' => 'Lý do phải có ít nhất 5 ký tự.',
        ]);

        $staffRoles = [UserRole::ADMIN, UserRole::MODERATOR, UserRole::SUPPORT];
        $targetUser = User::whereIn('role', $staffRoles)->findOrFail($user);
        $previousStatus = $targetUser->status instanceof \BackedEnum
            ? (string) $targetUser->status->value
            : (string) $targetUser->status;
        $reason = trim($validated['reason']);
        $latestAuditLogIdBefore = (int) (AuditLog::max('id') ?? 0);

        try {
            $this->userGovernanceService->updateAccountStatus(
                $actor,
                $targetUser,
                $validated['status'],
                $reason
            );

            $auditLogged = AuditLog::query()
                ->where('id', '>', $latestAuditLogIdBefore)
                ->where('target_id', $targetUser->id)
                ->whereIn('target_type', ['users', 'user', User::class])
                ->exists();

            if (! $auditLogged) {
                $isSuspended = $validated['status'] === 'SUSPENDED';

                $this->auditLogService->record(
                    actor: $actor,
                    action: $isSuspended ? 'USER_SUSPENDED' : 'USER_ACTIVATED',
                    targetType: 'users',
                    targetId: $targetUser->id,
                    reason: ($isSuspended ? 'Khóa tài khoản nhân viên ' : 'Mở khóa tài khoản nhân viên ') . "{$targetUser->display_name} ({$targetUser->email}): {$reason}",
                    oldValues: [
                        'status' => $previousStatus,
                    ],
                    newValues: [
                        'status' => $validated['status'],
                        'display_name' => $targetUser->display_name,
                        'email' => $targetUser->email,
                    ],
                    ipAddress: $request->ip()
                );
            }

            $actionText = ($validated['status'] === 'ACTIVE') ? 'kích hoạt lại' : 'tạm khóa';

            return redirect()->route('admin.staff.show', $targetUser->id)
                ->with('success', "Tài khoản nhân viên {$targetUser->display_name} đã được {$actionText} thành công.");
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', $e->getMessage())
                ->withInput();
        }
    }

    /**
     * Update an internal staff account role between Admin and System Operations Staff (Admin only).
     */
    public function updateStaffRole(Request $request, int $user): RedirectResponse
    {
        $actor = $this->ensureAdminActor($request);

        $validated = $request->validate([
            'role' => 'required|string|in:admin,moderator,operations,support',
            'reason' => 'required|string|min:5|max:1000',
        ], [
            'role.required' => 'Vui lòng chọn vai trò nội bộ.',
            'role.in' => 'Vai trò nội bộ không hợp lệ.',
            'reason.required' => 'Vui lòng nhập lý do thay đổi vai trò (bắt buộc).',
            'reason.min' => 'Lý do phải có ít nhất 5 ký tự.',
        ]);

        $targetRole = $validated['role'] === 'admin' ? 'admin' : 'moderator';
        $roleLabel = $targetRole === 'admin' ? 'Quản trị viên' : 'Nhân viên vận hành hệ thống';

        $staffRoles = [UserRole::ADMIN, UserRole::MODERATOR, UserRole::SUPPORT];
        $targetUser = User::whereIn('role', $staffRoles)->findOrFail($user);
        $previousRole = $targetUser->role instanceof \BackedEnum
            ? (string) $targetUser->role->value
            : (string) $targetUser->role;
        $reason = trim($validated['reason']);
        $latestAuditLogIdBefore = (int) (AuditLog::max('id') ?? 0);

        try {
            $this->userGovernanceService->updateUserRole(
                $actor,
                $targetUser,
                $targetRole,
                $reason
            );

            $auditLogged = AuditLog::query()
                ->where('id', '>', $latestAuditLogIdBefore)
                ->where('target_id', $targetUser->id)
                ->whereIn('target_type', ['users', 'user', User::class])
                ->exists();

            if (! $auditLogged) {
                $this->auditLogService->record(
                    actor: $actor,
                    action: 'USER_ROLE_UPDATED',
                    targetType: 'users',
                    targetId: $targetUser->id,
                    reason: "Đổi vai trò nhân viên {$targetUser->display_name} ({$targetUser->email}) từ {$previousRole} sang {$targetRole}: {$reason}",
                    oldValues: [
                        'role' => $previousRole,
                    ],
                    newValues: [
                        'role' => $targetRole,
                        'display_name' => $targetUser->display_name,
                        'email' => $targetUser->email,
                    ],
                    ipAddress: $request->ip()
                );
            }

            return redirect()->route('admin.staff.show', $targetUser->id)
                ->with('success', "Vai trò của {$targetUser->display_name} đã được cập nhật thành {$roleLabel}.");
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', $e->getMessage())
                ->withInput();
        }
    }

    /**
     * Display User Detail, Role & Fraud Inspector (Screen A-US-02).
     */
    public function show(int $id): View
    {
        $targetUser = User::with(['sellerProfile', 'profile'])->findOrFail($id);

        // Buyer metrics
        $buyerStats = [
            'orders_count' => Order::where('buyer_id', $id)->count(),
            'completed_orders_count' => Order::where('buyer_id', $id)->where('order_status', OrderStatus::COMPLETED)->count(),
            'total_spent' => (float) Order::where('buyer_id', $id)->where('order_status', OrderStatus::COMPLETED)->sum('total_amount'),
            'disputes_opened' => Dispute::where('buyer_id', $id)->count(),
        ];

        // Seller metrics (if seller profile exists)
        $sellerStats = null;
        if ($targetUser->sellerProfile) {
            $sp = $targetUser->sellerProfile;
            $sellerStats = [
                'shop_slug' => $sp->shop_slug,
                'trust_score' => (float) $sp->trust_score,
                'wallet_balance' => (float) $sp->wallet_balance,
                'escrow_held_balance' => (float) $sp->escrow_held_balance,
                'completed_orders_count' => (int) $sp->completed_orders_count,
                'dispute_lost_count' => (int) $sp->dispute_lost_count,
                'auction_default_count' => (int) $sp->auction_default_count,
                'total_products' => Product::where('seller_id', $id)->count(),
                'active_products' => Product::where('seller_id', $id)->where('status', 'APPROVED')->count(),
            ];
        }

        // Recent Orders
        $recentOrders = Order::where(function ($q) use ($id) {
            $q->where('buyer_id', $id)->orWhere('seller_id', $id);
        })->with(['buyer', 'seller'])->orderByDesc('id')->limit(5)->get();

        // Recent Audit Logs targeting this user
        $auditLogs = AuditLog::where('target_type', 'users')
            ->where('target_id', $id)
            ->with(['actor'])
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        return view('admin.users.show', compact('targetUser', 'buyerStats', 'sellerStats', 'recentOrders', 'auditLogs'));
    }

    /**
     * Suspend or unsuspend account (Admin only, DEC-08-02).
     */
    public function updateStatus(Request $request, int $id): RedirectResponse
    {
        /** @var \App\Models\User|null $actor */
        $actor = Auth::guard('web')->user() ?? $request->user();

        if (! $actor?->isAdmin()) {
            abort(403, 'Chỉ Quản trị viên (Admin) mới có quyền khóa/mở khóa tài khoản.');
        }

        $validated = $request->validate([
            'status' => 'required|string|in:ACTIVE,SUSPENDED',
            'reason' => 'required|string|min:5|max:1000',
        ], [
            'status.required' => 'Vui lòng chọn trạng thái tài khoản.',
            'status.in' => 'Trạng thái tài khoản không hợp lệ.',
            'reason.required' => 'Vui lòng nhập lý do (bắt buộc).',
            'reason.min' => 'Lý do phải có ít nhất 5 ký tự.',
        ]);

        $targetUser = User::findOrFail($id);
        $previousStatus = $targetUser->status instanceof \BackedEnum
            ? (string) $targetUser->status->value
            : (string) $targetUser->status;
        $reason = trim($validated['reason']);
        $latestAuditLogIdBefore = (int) (AuditLog::max('id') ?? 0);

        try {
            $this->userGovernanceService->updateAccountStatus(
                $actor,
                $targetUser,
                $validated['status'],
                $reason
            );

            $auditLogged = AuditLog::query()
                ->where('id', '>', $latestAuditLogIdBefore)
                ->where('target_id', $targetUser->id)
                ->whereIn('target_type', ['users', 'user', User::class])
                ->exists();

            if (! $auditLogged) {
                $isSuspended = $validated['status'] === 'SUSPENDED';

                $this->auditLogService->record(
                    actor: $actor,
                    action: $isSuspended ? 'USER_SUSPENDED' : 'USER_ACTIVATED',
                    targetType: 'users',
                    targetId: $targetUser->id,
                    reason: ($isSuspended ? 'Khóa tài khoản ' : 'Mở khóa tài khoản ') . "{$targetUser->display_name} ({$targetUser->email}): {$reason}",
                    oldValues: [
                        'status' => $previousStatus,
                    ],
                    newValues: [
                        'status' => $validated['status'],
                        'display_name' => $targetUser->display_name,
                        'email' => $targetUser->email,
                    ],
                    ipAddress: $request->ip()
                );
            }

            $actionText = ($validated['status'] === 'ACTIVE') ? 'kích hoạt lại' : 'khóa (tạm dừng)';

            return redirect()->route('admin.users.show', $id)
                ->with('success', "Tài khoản của {$targetUser->display_name} đã được {$actionText} thành công.");
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', $e->getMessage())
                ->withInput();
        }
    }

    /**
     * Update user role (Admin only, DEC-08-02).
     */
    public function updateRole(Request $request, int $id): RedirectResponse
    {
        /** @var \App\Models\User|null $actor */
        $actor = Auth::guard('web')->user() ?? $request->user();

        if (! $actor?->isAdmin()) {
            abort(403, 'Chỉ Quản trị viên (Admin) mới có quyền thay đổi vai trò tài khoản.');
        }

        $validated = $request->validate([
            'role' => 'required|string|in:registered_user,moderator,support,admin',
            'reason' => 'required|string|min:5|max:1000',
        ], [
            'role.required' => 'Vui lòng chọn vai trò mới.',
            'role.in' => 'Vai trò không hợp lệ.',
            'reason.required' => 'Vui lòng nhập lý do thay đổi vai trò (bắt buộc).',
            'reason.min' => 'Lý do phải có ít nhất 5 ký tự.',
        ]);

        $targetUser = User::findOrFail($id);
        $previousRole = $targetUser->role instanceof \BackedEnum
            ? (string) $targetUser->role->value
            : (string) $targetUser->role;
        $reason = trim($validated['reason']);
        $latestAuditLogIdBefore = (int) (AuditLog::max('id') ?? 0);

        try {
            $this->userGovernanceService->updateUserRole(
                $actor,
                $targetUser,
                $validated['role'],
                $reason
            );

            $auditLogged = AuditLog::query()
                ->where('id', '>', $latestAuditLogIdBefore)
                ->where('target_id', $targetUser->id)
                ->whereIn('target_type', ['users', 'user', User::class])
                ->exists();

            if (! $auditLogged) {
                $this->auditLogService->record(
                    actor: $actor,
                    action: 'USER_ROLE_UPDATED',
                    targetType: 'users',
                    targetId: $targetUser->id,
                    reason: "Đổi vai trò tài khoản {$targetUser->display_name} ({$targetUser->email}) từ {$previousRole} sang {$validated['role']}: {$reason}",
                    oldValues: [
                        'role' => $previousRole,
                    ],
                    newValues: [
                        'role' => $validated['role'],
                        'display_name' => $targetUser->display_name,
                        'email' => $targetUser->email,
                    ],
                    ipAddress: $request->ip()
                );
            }

            return redirect()->route('admin.users.show', $id)
                ->with('success', "Vai trò của {$targetUser->display_name} đã được cập nhật thành {$validated['role']}.");
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', $e->getMessage())
                ->withInput();
        }
    }
}
