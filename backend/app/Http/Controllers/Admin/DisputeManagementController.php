<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DisputeStatus;
use App\Enums\EscrowStatus;
use App\Exceptions\RolePermissionDeniedException;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\User;
use App\Services\Escrow\DisputeService;
use App\Services\Governance\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DisputeManagementController extends Controller
{
    public function __construct(
        protected DisputeService $disputeService,
        protected AuditLogService $auditLogService
    ) {}

    /**
     * Determine whether the authenticated actor holds the supreme Admin role.
     */
    protected function isAdminUser(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        $roleValue = $user->role instanceof \BackedEnum
            ? strtolower((string) $user->role->value)
            : strtolower((string) $user->role);

        return $user->isAdmin() || $roleValue === 'admin';
    }

    /**
     * Determine whether the authenticated actor holds the Moderator role.
     */
    protected function isModeratorUser(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        $roleValue = $user->role instanceof \BackedEnum
            ? strtolower((string) $user->role->value)
            : strtolower((string) $user->role);

        return $user->isModerator() || $roleValue === 'moderator';
    }

    /**
     * Determine whether the authenticated actor can access & resolve disputes (Admin or Moderator).
     */
    protected function canHandleDisputes(?User $user): bool
    {
        return $this->isAdminUser($user) || $this->isModeratorUser($user);
    }

    /**
     * Resolve the staff assignee column name present on the disputes table.
     */
    protected function resolveAssigneeColumn(): string
    {
        $columns = Schema::getColumnListing((new Dispute())->getTable());
        foreach (['assigned_support_id', 'assigned_to', 'assigned_admin_id', 'admin_id'] as $candidate) {
            if (in_array($candidate, $columns, true)) {
                return $candidate;
            }
        }

        return 'assigned_support_id';
    }

    /**
     * Extract the assigned staff user ID from a Dispute model regardless of column alias.
     */
    protected function getDisputeAssigneeId(Dispute $dispute): ?int
    {
        foreach (['assigned_support_id', 'assigned_to', 'assigned_admin_id', 'admin_id'] as $column) {
            $value = $dispute->getAttribute($column);
            if ($value !== null && $value !== '') {
                return (int) $value;
            }
        }

        return null;
    }

    /**
     * Allow both Admin and Moderator full access to all disputes; restrict other support roles to assigned cases.
     */
    protected function ensureStaffCanAccessDispute(?User $actor, Dispute $dispute): void
    {
        if ($this->canHandleDisputes($actor)) {
            return;
        }

        $assignedId = $this->getDisputeAssigneeId($dispute);
        if (! $actor || $assignedId === null || $assignedId !== (int) $actor->id) {
            abort(403, 'Bạn chỉ được xem và xử lý khiếu nại được phân công.');
        }
    }

    /**
     * Load active internal staff list for Admin filtering and reassignment.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\User>
     */
    protected function loadAssignableStaffMembers()
    {
        return User::query()
            ->whereRaw('LOWER(CAST(role AS TEXT)) IN (?, ?, ?)', ['admin', 'moderator', 'support'])
            ->orderByRaw("CASE WHEN LOWER(CAST(role AS TEXT)) = 'moderator' THEN 1 WHEN LOWER(CAST(role AS TEXT)) = 'support' THEN 2 ELSE 3 END")
            ->orderBy('display_name')
            ->get(['id', 'display_name', 'email', 'role', 'status']);
    }

    /**
     * Display Dispute Management Queue (Screen A-DP-01).
     */
    public function index(Request $request): View
    {
        /** @var \App\Models\User|null $actor */
        $actor = Auth::guard('web')->user() ?? $request->user();
        $isAdmin = $this->isAdminUser($actor);
        $canViewAll = $this->canHandleDisputes($actor);
        $assigneeColumn = $this->resolveAssigneeColumn();

        $baseQuery = static function () use ($canViewAll, $assigneeColumn, $actor) {
            $q = Dispute::query();
            if (! $canViewAll) {
                $q->where($assigneeColumn, $actor?->id ?? -1);
            }

            return $q;
        };

        $query = $baseQuery()
            ->with(['order', 'buyer.profile', 'seller.sellerProfile', 'assignedSupport', 'resolvedByAdmin', 'evidences']);

        // Search: dispute_code, order_code, buyer, seller
        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('dispute_code', 'ilike', "%{$search}%")
                    ->orWhereHas('order', fn ($oq) => $oq->where('order_code', 'ilike', "%{$search}%"))
                    ->orWhereHas('buyer', fn ($bq) => $bq->where('display_name', 'ilike', "%{$search}%")->orWhere('email', 'ilike', "%{$search}%"))
                    ->orWhereHas('seller', fn ($sq) => $sq->where('display_name', 'ilike', "%{$search}%")->orWhere('email', 'ilike', "%{$search}%"));
            });
        }

        // Status Filter (supports PENDING, REFUNDED, REJECTED as well as raw OPEN, NEED_MORE_INFO, RESOLVED)
        if ($status = strtoupper(trim((string) $request->input('status', '')))) {
            if ($status === 'PENDING') {
                $query->whereIn('status', [DisputeStatus::OPEN->value, DisputeStatus::NEED_MORE_INFO->value]);
            } elseif ($status === 'REFUNDED') {
                $query->where('status', DisputeStatus::RESOLVED->value)
                    ->whereIn('admin_verdict', ['APPROVE_BUYER_REFUND', 'PARTIAL_REFUND']);
            } elseif ($status === 'REJECTED') {
                $query->where('status', DisputeStatus::RESOLVED->value)
                    ->where('admin_verdict', 'RELEASE_TO_SELLER');
            } else {
                $query->where('status', $status);
            }
        }

        // Reason Category Filter
        if ($reasonCategory = trim((string) $request->input('reason_category', ''))) {
            if (in_array(strtoupper($reasonCategory), ['DEFECT_NOT_DISCLOSED', 'DEFECT_UNDISCLOSED'], true)) {
                $query->whereIn('reason_category', ['DEFECT_NOT_DISCLOSED', 'DEFECT_UNDISCLOSED']);
            } else {
                $query->where('reason_category', $reasonCategory);
            }
        }

        // Admin-only Assigned Staff Filter
        if ($isAdmin && $request->filled('assigned_support_id')) {
            $assigneeFilter = trim((string) $request->input('assigned_support_id'));
            if ($assigneeFilter === 'unassigned') {
                $query->whereNull($assigneeColumn);
            } elseif (ctype_digit($assigneeFilter)) {
                $query->where($assigneeColumn, (int) $assigneeFilter);
            }
        }

        // Summary Statistics
        if ($canViewAll) {
            $frozenAmount = (float) Order::where('dispute_status', '!=', DisputeStatus::NONE)
                ->where('escrow_status', EscrowStatus::HELD)
                ->sum('item_subtotal');
        } else {
            $scopedOrderIds = $baseQuery()
                ->pluck('order_id')
                ->filter()
                ->unique()
                ->values()
                ->all();

            $frozenAmount = empty($scopedOrderIds)
                ? 0.0
                : (float) Order::whereIn('id', $scopedOrderIds)
                    ->where('dispute_status', '!=', DisputeStatus::NONE)
                    ->where('escrow_status', EscrowStatus::HELD)
                    ->sum('item_subtotal');
        }

        $stats = [
            'total' => $baseQuery()->count(),
            'pending' => $baseQuery()->whereIn('status', [DisputeStatus::OPEN->value, DisputeStatus::NEED_MORE_INFO->value])->count(),
            'open' => $baseQuery()->where('status', DisputeStatus::OPEN)->count(),
            'need_more_info' => $baseQuery()->where('status', DisputeStatus::NEED_MORE_INFO)->count(),
            'refunded' => $baseQuery()->where('status', DisputeStatus::RESOLVED->value)->whereIn('admin_verdict', ['APPROVE_BUYER_REFUND', 'PARTIAL_REFUND'])->count(),
            'rejected' => $baseQuery()->where('status', DisputeStatus::RESOLVED->value)->where('admin_verdict', 'RELEASE_TO_SELLER')->count(),
            'resolved' => $baseQuery()->where('status', DisputeStatus::RESOLVED)->count(),
            'frozen_amount' => $frozenAmount,
        ];

        $disputes = $query
            ->orderByRaw(
                "CASE
                    WHEN UPPER(CAST(status AS TEXT)) IN ('OPEN', 'NEED_MORE_INFO', 'PENDING', 'UNDER_REVIEW') THEN 0
                    ELSE 1
                END ASC"
            )
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();
        $staffMembers = $isAdmin ? $this->loadAssignableStaffMembers() : collect();

        return view('admin.disputes.index', compact('disputes', 'stats', 'isAdmin', 'canViewAll', 'staffMembers'));
    }

    /**
     * Display Split-Pane Evidence Workbench & Verdict Case Room (Screen A-DP-02).
     */
    public function show(Request $request, int $id): View
    {
        /** @var \App\Models\User|null $actor */
        $actor = Auth::guard('web')->user() ?? $request->user();

        $dispute = Dispute::with([
            'order.items.product.primaryImage',
            'order.items.product.images',
            'order.shipment',
            'buyer.profile',
            'seller.sellerProfile',
            'evidences.uploader',
            'assignedSupport',
            'resolvedByAdmin',
        ])->findOrFail($id);

        $this->ensureStaffCanAccessDispute($actor, $dispute);

        $order = $dispute->order;
        $firstItem = $order?->items?->first();

        $productPrice = (float) (
            $order?->item_subtotal
            ?? $firstItem?->unit_price
            ?? $firstItem?->price
            ?? $firstItem?->product?->price
            ?? 0
        );
        $protectionFee = (float) (
            $order?->buyer_protection_fee
            ?? $order?->protection_fee
            ?? $order?->platform_fee
            ?? 0
        );
        $shippingFee = (float) ($order?->shipping_fee ?? 0);
        $totalAmount = (float) ($order?->total_amount ?? ($productPrice + $protectionFee + $shippingFee));

        $orderSummary = [
            'order_code' => $order?->order_code,
            'product_name' => $firstItem?->product_title_snapshot
                ?? $firstItem?->product_name_snapshot
                ?? $firstItem?->title_snapshot
                ?? $firstItem?->product_name
                ?? $firstItem?->product?->title
                ?? 'Chưa xác định',
            'product_code' => $firstItem?->product?->product_code,
            'product_image' => $firstItem?->product_image_snapshot
                ?? $firstItem?->image_url_snapshot
                ?? $firstItem?->product?->primaryImage?->image_url
                ?? $firstItem?->product?->images?->first()?->image_url,
            'product_price' => $productPrice,
            'protection_fee' => $protectionFee,
            'shipping_fee' => $shippingFee,
            'total_amount' => $totalAmount,
            'ordered_at' => $order?->created_at
                ? Carbon::parse($order->created_at)->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i')
                : null,
        ];

        $assignedStaff = $dispute->assignedSupport ?? $dispute->resolvedByAdmin;
        if (! $assignedStaff) {
            $fallbackStaffId = $this->getDisputeAssigneeId($dispute);
            if ($fallbackStaffId) {
                $assignedStaff = User::find($fallbackStaffId);
            }
        }

        $isAdmin = $this->isAdminUser($actor);
        $canResolve = $this->canHandleDisputes($actor);
        $staffMembers = $isAdmin ? $this->loadAssignableStaffMembers() : collect();

        // Resolve primary unboxing video URL (normalized to public /storage/... path)
        $unboxingVideoUrl = trim((string) ($dispute->video_url ?? ''));
        if ($unboxingVideoUrl === '') {
            foreach ($dispute->evidences as $ev) {
                $candidate = trim((string) ($ev->file_url ?? ''));
                if ($candidate !== '' && preg_match('/\.(mp4|mov|webm|m4v)(\?|$)/i', $candidate)) {
                    $unboxingVideoUrl = $candidate;
                    break;
                }
            }
        }
        if ($unboxingVideoUrl !== '' && ! preg_match('#^(https?://|/)#i', $unboxingVideoUrl)) {
            $unboxingVideoUrl = '/storage/' . ltrim($unboxingVideoUrl, '/');
        }

        return view('admin.disputes.show', compact(
            'dispute',
            'orderSummary',
            'assignedStaff',
            'staffMembers',
            'isAdmin',
            'canResolve',
            'unboxingVideoUrl'
        ));
    }

    /**
     * Assign or reassign a staff member to handle the dispute case (Admin only).
     */
    public function assignStaff(Request $request, int $id): RedirectResponse
    {
        /** @var \App\Models\User|null $actor */
        $actor = Auth::guard('web')->user() ?? $request->user();

        if (! $this->isAdminUser($actor)) {
            abort(403, 'Chỉ Quản trị viên (Admin) mới có quyền phân công hoặc đổi người phụ trách khiếu nại.');
        }

        $dispute = Dispute::findOrFail($id);

        $validated = $request->validate([
            'assigned_support_id' => ['required', 'integer', 'exists:users,id'],
        ], [
            'assigned_support_id.required' => 'Vui lòng chọn nhân viên phụ trách.',
            'assigned_support_id.exists' => 'Nhân viên được chọn không tồn tại.',
        ]);

        $staff = User::findOrFail($validated['assigned_support_id']);
        $staffRole = $staff->role instanceof \BackedEnum
            ? strtolower((string) $staff->role->value)
            : strtolower((string) $staff->role);

        if (! in_array($staffRole, ['admin', 'moderator', 'support'], true)) {
            return redirect()->back()
                ->with('error', 'Chỉ có thể phân công khiếu nại cho tài khoản nhân viên nội bộ.');
        }

        $previousAssigneeId = $this->getDisputeAssigneeId($dispute);
        $disputeColumns = Schema::getColumnListing($dispute->getTable());

        $updates = [];
        foreach (['assigned_support_id', 'assigned_to', 'assigned_admin_id', 'admin_id'] as $column) {
            if (in_array($column, $disputeColumns, true)) {
                $updates[$column] = $staff->id;
            }
        }

        if ($updates !== []) {
            Dispute::unguarded(function () use ($dispute, $updates): void {
                $dispute->fill($updates);
                $dispute->save();
            });

            $this->auditLogService->record(
                actor: $actor,
                action: 'DISPUTE_ASSIGNED',
                targetType: 'disputes',
                targetId: $dispute->id,
                reason: "Phân công nhân viên {$staff->display_name} phụ trách khiếu nại {$dispute->dispute_code}",
                oldValues: ['assigned_support_id' => $previousAssigneeId],
                newValues: [
                    'assigned_support_id' => $staff->id,
                    'assigned_staff_name' => $staff->display_name,
                    'dispute_code' => $dispute->dispute_code,
                ],
                ipAddress: $request->ip()
            );
        }

        return redirect()->back()
            ->with('success', "Đã phân công nhân viên {$staff->display_name} phụ trách hồ sơ khiếu nại {$dispute->dispute_code}.");
    }

    /**
     * Support & Admin request additional evidence (STAFF_REQUEST_NOTE -> NEED_MORE_INFO).
     */
    public function requestInfo(Request $request, int $id): RedirectResponse
    {
        /** @var \App\Models\User|null $actor */
        $actor = Auth::guard('web')->user() ?? $request->user();

        $dispute = Dispute::findOrFail($id);
        $this->ensureStaffCanAccessDispute($actor, $dispute);

        $validated = $request->validate([
            'message_note' => 'required|string|min:5|max:1000',
        ], [
            'message_note.required' => 'Vui lòng nhập nội dung yêu cầu bổ sung bằng chứng.',
            'message_note.min' => 'Nội dung yêu cầu phải có ít nhất 5 ký tự.',
        ]);

        $previousStatus = $dispute->status instanceof \BackedEnum
            ? (string) $dispute->status->value
            : (string) $dispute->status;
        $messageNote = trim($validated['message_note']);
        $latestAuditLogIdBefore = (int) (AuditLog::max('id') ?? 0);

        try {
            $this->disputeService->submitEvidenceOrResponse(
                $actor,
                $dispute,
                ['message_note' => $messageNote]
            );

            $dispute->refresh();
            $newStatus = $dispute->status instanceof \BackedEnum
                ? (string) $dispute->status->value
                : (string) $dispute->status;

            $auditLogged = AuditLog::query()
                ->where('id', '>', $latestAuditLogIdBefore)
                ->where('target_id', $dispute->id)
                ->whereIn('target_type', ['disputes', 'dispute', Dispute::class])
                ->exists();

            if (! $auditLogged) {
                $this->auditLogService->record(
                    actor: $actor,
                    action: 'DISPUTE_REQUEST_MORE_INFO',
                    targetType: 'disputes',
                    targetId: $dispute->id,
                    reason: "Yêu cầu bổ sung bằng chứng khiếu nại {$dispute->dispute_code}: {$messageNote}",
                    oldValues: [
                        'status' => $previousStatus,
                    ],
                    newValues: [
                        'status' => $newStatus,
                        'dispute_code' => $dispute->dispute_code,
                        'message_note' => $messageNote,
                    ],
                    ipAddress: $request->ip()
                );
            }

            return redirect()->route('admin.disputes.show', $dispute->id)
                ->with('success', 'Đã gửi yêu cầu bổ sung bằng chứng (STAFF_REQUEST_NOTE) thành công.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', $e->getMessage())
                ->withInput();
        }
    }

    /**
     * Admin or Moderator executes Return/Refund verdict (Chấp nhận hoàn tiền / Từ chối khiếu nại).
     */
    public function verdict(Request $request, int $id): RedirectResponse
    {
        /** @var \App\Models\User|null $actor */
        $actor = Auth::guard('web')->user() ?? $request->user();
        $dispute = Dispute::findOrFail($id);

        $this->ensureStaffCanAccessDispute($actor, $dispute);

        if (! $this->canHandleDisputes($actor)) {
            abort(403, 'Chỉ Quản trị viên (Admin) hoặc Nhân viên kiểm duyệt (Moderator) mới có quyền xử lý khiếu nại.');
        }

        // Accept both admin_note and resolution_note inputs seamlessly
        $rawNote = trim((string) ($request->input('admin_note') ?? $request->input('resolution_note') ?? ''));
        $request->merge(['admin_note' => $rawNote]);

        $validated = $request->validate([
            'verdict' => 'required|string|in:APPROVE_BUYER_REFUND,RELEASE_TO_SELLER,PARTIAL_REFUND',
            'partial_refund_to_buyer' => 'nullable|numeric|min:1',
            'admin_note' => 'required|string|min:5|max:2000',
        ], [
            'verdict.required' => 'Vui lòng chọn quyết định xử lý khiếu nại.',
            'verdict.in' => 'Quyết định xử lý khiếu nại không hợp lệ.',
            'admin_note.required' => 'Vui lòng nhập ghi chú xử lý / kết luận của nhân viên.',
            'admin_note.min' => 'Ghi chú xử lý phải có ít nhất 5 ký tự.',
        ]);

        $previousStatus = $dispute->status instanceof \BackedEnum
            ? (string) $dispute->status->value
            : (string) $dispute->status;
        $resolutionNote = trim($validated['admin_note']);
        $latestAuditLogIdBefore = (int) (AuditLog::max('id') ?? 0);

        try {
            $partialAmount = ! empty($validated['partial_refund_to_buyer'])
                ? (float) $validated['partial_refund_to_buyer']
                : null;

            $this->disputeService->resolveDisputeByAdmin(
                $actor,
                $dispute,
                $validated['verdict'],
                $partialAmount,
                $resolutionNote
            );

            $dispute->refresh();
            $newStatus = $dispute->status instanceof \BackedEnum
                ? (string) $dispute->status->value
                : (string) $dispute->status;

            $auditLogged = AuditLog::query()
                ->where('id', '>', $latestAuditLogIdBefore)
                ->where('target_id', $dispute->id)
                ->whereIn('target_type', ['disputes', 'dispute', Dispute::class])
                ->exists();

            if (! $auditLogged) {
                $verdictLabel = match ($validated['verdict']) {
                    'APPROVE_BUYER_REFUND' => 'Chấp nhận Trả hàng / Hoàn tiền cho người mua',
                    'RELEASE_TO_SELLER' => 'Từ chối khiếu nại (Giữ nguyên đơn cho người bán)',
                    'PARTIAL_REFUND' => 'Hoàn tiền một phần',
                    default => $validated['verdict'],
                };

                $this->auditLogService->record(
                    actor: $actor,
                    action: 'DISPUTE_RESOLVED',
                    targetType: 'disputes',
                    targetId: $dispute->id,
                    reason: "Ra quyết định xử lý khiếu nại {$dispute->dispute_code} ({$verdictLabel}): {$resolutionNote}",
                    oldValues: [
                        'status' => $previousStatus,
                    ],
                    newValues: [
                        'status' => $newStatus,
                        'dispute_code' => $dispute->dispute_code,
                        'verdict' => $validated['verdict'],
                        'partial_refund_to_buyer' => $partialAmount,
                        'resolution_note' => $resolutionNote,
                    ],
                    ipAddress: $request->ip()
                );
            }

            $successMessage = match ($validated['verdict']) {
                'APPROVE_BUYER_REFUND' => 'Đã chấp nhận Trả hàng / Hoàn tiền và gửi thông báo cho hai bên.',
                'RELEASE_TO_SELLER' => 'Đã từ chối khiếu nại, giữ nguyên trạng thái hoàn tất đơn và gửi thông báo cho hai bên.',
                default => 'Đã thực thi quyết định xử lý khiếu nại thành công.',
            };

            return redirect()->route('admin.disputes.show', $dispute->id)
                ->with('success', $successMessage);
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', $e->getMessage())
                ->withInput();
        }
    }
}
