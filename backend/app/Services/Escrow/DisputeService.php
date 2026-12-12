<?php

namespace App\Services\Escrow;

use App\Enums\DisputeStatus;
use App\Enums\EscrowStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Exceptions\RolePermissionDeniedException;
use App\Models\Dispute;
use App\Models\DisputeEvidence;
use App\Models\EscrowTransaction;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Payment;
use App\Models\SellerProfile;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Governance\AuditLogService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DisputeService
{
    public const TIMEZONE = 'Asia/Ho_Chi_Minh';

    public const RETURN_DEADLINE_DAYS = 6;

    public const SELLER_COUNTER_DISPUTE_DAYS = 2;

    public function __construct(
        protected EscrowReleaseService $escrowReleaseService,
        protected AuditLogService $auditLogService
    ) {}

    /**
     * Buyer opens a formal dispute on an order (Stage 1).
     * Automatically freezes auto-release of Escrow (BR-DP-02).
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     */
    public function openDispute(
        User $buyer,
        Order $order,
        array $data,
        array $uploadedFiles = [],
        ?UploadedFile $videoFile = null
    ): Dispute {
        return DB::transaction(function () use ($buyer, $order, $data, $uploadedFiles, $videoFile) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::with('shipment')->where('id', $order->id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedOrder->buyer_id !== (int) $buyer->id) {
                throw new RolePermissionDeniedException('Bạn không có quyền mở khiếu nại cho đơn hàng này.');
            }

            if ($lockedOrder->created_at !== null) {
                $deadlineAt = Carbon::parse($lockedOrder->created_at)
                    ->copy()
                    ->setTimezone(self::TIMEZONE)
                    ->addDays(15);

                if (now(self::TIMEZONE)->greaterThan($deadlineAt)) {
                    throw ValidationException::withMessages([
                        'order_id' => 'Đơn hàng đã quá thời hạn 15 ngày kể từ ngày mua nên không còn được yêu cầu Trả hàng / Hoàn tiền.',
                    ]);
                }
            }

            $orderStatus = $lockedOrder->order_status instanceof OrderStatus
                ? $lockedOrder->order_status->value
                : (string) $lockedOrder->order_status;

            $escrowStatus = $lockedOrder->escrow_status instanceof EscrowStatus
                ? $lockedOrder->escrow_status->value
                : (string) $lockedOrder->escrow_status;

            $disputeStatus = $lockedOrder->dispute_status instanceof DisputeStatus
                ? $lockedOrder->dispute_status->value
                : (string) $lockedOrder->dispute_status;

            if ($disputeStatus !== 'NONE' || Dispute::where('order_id', $lockedOrder->id)->exists()) {
                throw new InvalidStateTransitionException('Đơn hàng này đã có yêu cầu trả hàng / khiếu nại trước đó.');
            }

            if (! in_array($orderStatus, ['COMPLETED', 'DELIVERED', 'SHIPPED', 'SHIPPING'], true)) {
                throw new InvalidStateTransitionException('Chỉ có thể gửi yêu cầu Trả hàng / Hoàn tiền cho đơn hàng đã giao hoặc đã hoàn thành.');
            }

            $disputeCode = 'DSP-' . date('Y') . '-' . strtoupper(Str::random(6));
            $assigneeColumn = $this->resolveDisputeAssigneeColumn();
            $assignedStaffId = $this->resolveLeastLoadedStaffId($assigneeColumn);

            $dispute = Dispute::create([
                'dispute_code' => $disputeCode,
                'order_id' => $lockedOrder->id,
                'buyer_id' => $buyer->id,
                'seller_id' => $lockedOrder->seller_id,
                'opened_at_order_status' => $orderStatus,
                'reason_category' => trim((string) ($data['reason_category'] ?? 'ITEM_NOT_AS_DESCRIBED')),
                'buyer_description' => trim((string) ($data['description'] ?? '')),
                'status' => DisputeStatus::OPEN,
            ]);

            if ($assigneeColumn !== null && $assignedStaffId !== null) {
                $dispute->{$assigneeColumn} = $assignedStaffId;
                $dispute->save();
            }

            $hasFiles = false;
            $storedVideoUrl = null;
            $descriptionNote = trim((string) ($data['description'] ?? ''));

            // Store primary unboxing video on disk public (storage/app/public/disputes/{id}/...)
            if ($videoFile instanceof UploadedFile) {
                $storedVideoUrl = $this->storeDisputeUploadedFile($dispute->id, $videoFile, 'unbox', true);

                DisputeEvidence::create([
                    'dispute_id' => $dispute->id,
                    'uploader_id' => $buyer->id,
                    'uploader_role' => 'BUYER',
                    'evidence_type' => 'BUYER_PROOF',
                    'file_url' => $storedVideoUrl,
                    'message_note' => 'Video mở hàng (unbox) đính kèm khiếu nại.',
                ]);
                $hasFiles = true;
            }

            // Store optional defect images or additional evidence files
            if (! empty($uploadedFiles)) {
                foreach ($uploadedFiles as $file) {
                    if ($file instanceof UploadedFile) {
                        $fileUrl = $this->storeDisputeUploadedFile($dispute->id, $file, 'proof', false);

                        if ($storedVideoUrl === null && $this->isVideoUrl($fileUrl)) {
                            $storedVideoUrl = $fileUrl;
                        }

                        DisputeEvidence::create([
                            'dispute_id' => $dispute->id,
                            'uploader_id' => $buyer->id,
                            'uploader_role' => 'BUYER',
                            'evidence_type' => 'BUYER_PROOF',
                            'file_url' => $fileUrl,
                            'message_note' => $descriptionNote,
                        ]);
                        $hasFiles = true;
                    }
                }
            }

            if (! empty($data['file_urls']) && is_array($data['file_urls'])) {
                foreach ($data['file_urls'] as $url) {
                    $cleanUrl = $this->sanitizeMediaUrl((string) $url);
                    if ($cleanUrl === null) {
                        continue;
                    }
                    DisputeEvidence::create([
                        'dispute_id' => $dispute->id,
                        'uploader_id' => $buyer->id,
                        'uploader_role' => 'BUYER',
                        'evidence_type' => 'BUYER_PROOF',
                        'file_url' => $cleanUrl,
                        'message_note' => $descriptionNote,
                    ]);
                    $hasFiles = true;
                }
            }

            if ($storedVideoUrl !== null && Schema::hasColumn('disputes', 'video_url')) {
                $dispute->video_url = $storedVideoUrl;
                $dispute->save();
            }

            if (! $hasFiles) {
                DisputeEvidence::create([
                    'dispute_id' => $dispute->id,
                    'uploader_id' => $buyer->id,
                    'uploader_role' => 'BUYER',
                    'evidence_type' => 'BUYER_PROOF',
                    'file_url' => null,
                    'message_note' => $descriptionNote,
                ]);
            }

            // Update order dispute status & freeze escrow if still HELD
            $orderUpdates = [
                'dispute_status' => DisputeStatus::OPEN,
            ];
            if ($escrowStatus === EscrowStatus::HELD->value) {
                $orderUpdates['escrow_frozen_at'] = now(self::TIMEZONE);
            }
            $lockedOrder->update($orderUpdates);

            // Send notification to Seller
            $this->notifyUser(
                userId: (int) $lockedOrder->seller_id,
                type: 'DISPUTE_OPENED',
                title: 'Đơn hàng có yêu cầu Trả hàng / Hoàn tiền mới',
                body: "Người mua đã gửi yêu cầu trả hàng / khiếu nại cho đơn hàng #{$lockedOrder->order_code}. Vui lòng kiểm tra và theo dõi hồ sơ.",
                dispute: $dispute,
                deepLinkRoute: "/disputes/{$dispute->id}",
                roleContext: 'SELLER',
                sentiment: 'WARNING'
            );

            return $dispute->fresh(['order', 'buyer.profile', 'seller.sellerProfile', 'evidences']);
        });
    }

    /**
     * Admin / Staff requests additional evidence from BUYER, SELLER, or BOTH.
     * Transitions dispute status to NEED_MORE_EVIDENCE and sends real Notification records immediately.
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     * @throws ValidationException
     */
    public function requestMoreEvidence(
        User $staff,
        Dispute $dispute,
        string $requestedFrom,
        string $note
    ): Dispute {
        if (! $staff->isInternalStaff()) {
            throw new RolePermissionDeniedException('Chỉ nhân viên hỗ trợ, kiểm duyệt hoặc quản trị viên mới có thể yêu cầu bổ sung bằng chứng.');
        }

        $target = strtoupper(trim($requestedFrom));
        if (! in_array($target, ['BUYER', 'SELLER', 'BOTH'], true)) {
            throw ValidationException::withMessages([
                'evidence_requested_from' => 'Đối tượng cần bổ sung bằng chứng phải là BUYER, SELLER hoặc BOTH.',
            ]);
        }

        $cleanNote = trim($note);
        if (mb_strlen($cleanNote) < 5) {
            throw ValidationException::withMessages([
                'message_note' => 'Nội dung yêu cầu bổ sung bằng chứng phải có ít nhất 5 ký tự.',
            ]);
        }

        return DB::transaction(function () use ($staff, $dispute, $target, $cleanNote): Dispute {
            /** @var Dispute $lockedDispute */
            $lockedDispute = Dispute::with('order')->where('id', $dispute->id)->lockForUpdate()->firstOrFail();
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $lockedDispute->order_id)->lockForUpdate()->firstOrFail();

            $currentStatus = $lockedDispute->statusValue();
            if (in_array($currentStatus, DisputeStatus::terminalValues(), true)) {
                throw new InvalidStateTransitionException('Khiếu nại đã kết thúc, không thể gửi yêu cầu bổ sung bằng chứng.');
            }

            $uploaderRole = $staff->isAdmin()
                ? 'ADMIN'
                : ($staff->isModerator() ? 'MODERATOR' : 'SUPPORT');

            $lockedDispute->update([
                'status' => DisputeStatus::NEED_MORE_EVIDENCE,
                'evidence_requested_from' => $target,
                'evidence_request_note' => $cleanNote,
                'assigned_support_id' => $lockedDispute->assigned_support_id ?? $staff->id,
            ]);

            $lockedOrder->update([
                'dispute_status' => DisputeStatus::NEED_MORE_EVIDENCE,
            ]);

            $targetLabel = match ($target) {
                'BUYER' => 'Người mua',
                'SELLER' => 'Người bán',
                default => 'Người mua & Người bán',
            };

            DisputeEvidence::create([
                'dispute_id' => $lockedDispute->id,
                'uploader_id' => $staff->id,
                'uploader_role' => $uploaderRole,
                'evidence_type' => 'STAFF_REQUEST_NOTE',
                'file_url' => null,
                'message_note' => "[Yêu cầu bổ sung chứng cứ từ {$targetLabel}] {$cleanNote}",
            ]);

            $notifTitle = "Yêu cầu bổ sung bằng chứng cho khiếu nại #{$lockedDispute->dispute_code}";
            $notifBody = "Nhân viên izithrift yêu cầu bổ sung bằng chứng cho đơn hàng #{$lockedOrder->order_code}: {$cleanNote}";
            $extraData = [
                'requested_from' => $target,
                'evidence_request_note' => $cleanNote,
            ];

            if (in_array($target, ['BUYER', 'BOTH'], true)) {
                $this->notifyUser(
                    userId: (int) $lockedDispute->buyer_id,
                    type: 'DISPUTE_EVIDENCE_REQUESTED',
                    title: $notifTitle,
                    body: $notifBody,
                    dispute: $lockedDispute,
                    deepLinkRoute: "/disputes/{$lockedDispute->id}",
                    extraData: $extraData,
                    roleContext: 'BUYER',
                    sentiment: 'WARNING'
                );
            }

            if (in_array($target, ['SELLER', 'BOTH'], true)) {
                $this->notifyUser(
                    userId: (int) $lockedDispute->seller_id,
                    type: 'DISPUTE_EVIDENCE_REQUESTED',
                    title: $notifTitle,
                    body: $notifBody,
                    dispute: $lockedDispute,
                    deepLinkRoute: "/disputes/{$lockedDispute->id}",
                    extraData: $extraData,
                    roleContext: 'SELLER',
                    sentiment: 'WARNING'
                );
            }

            $this->auditLogService->record(
                actor: $staff,
                action: 'DISPUTE_REQUEST_MORE_EVIDENCE',
                targetType: 'disputes',
                targetId: $lockedDispute->id,
                reason: "Yêu cầu {$targetLabel} bổ sung chứng cứ cho khiếu nại {$lockedDispute->dispute_code}: {$cleanNote}",
                oldValues: ['status' => $currentStatus],
                newValues: [
                    'status' => DisputeStatus::NEED_MORE_EVIDENCE->value,
                    'evidence_requested_from' => $target,
                    'evidence_request_note' => $cleanNote,
                ]
            );

            return $lockedDispute->fresh(['order', 'buyer.profile', 'seller.sellerProfile', 'evidences.uploader']);
        });
    }

    /**
     * Buyer or Seller submits additional image/video evidence + explanation note.
     * Automatically transitions dispute back to UNDER_REVIEW and logs to dispute_evidences.
     *
     * @param  UploadedFile[]  $extraFiles
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     */
    public function submitEvidenceOrResponse(
        User $actor,
        Dispute $dispute,
        array $data,
        ?UploadedFile $file = null,
        array $extraFiles = []
    ): DisputeEvidence {
        return DB::transaction(function () use ($actor, $dispute, $data, $file, $extraFiles): DisputeEvidence {
            /** @var Dispute $lockedDispute */
            $lockedDispute = Dispute::where('id', $dispute->id)->lockForUpdate()->firstOrFail();
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $lockedDispute->order_id)->lockForUpdate()->firstOrFail();

            $isBuyer = ((int) $actor->id === (int) $lockedDispute->buyer_id);
            $isSeller = ((int) $actor->id === (int) $lockedDispute->seller_id);
            $isStaff = $actor->isInternalStaff();

            if (! $isBuyer && ! $isSeller && ! $isStaff) {
                throw new RolePermissionDeniedException('Bạn không có quyền tham gia vào phiên khiếu nại này.');
            }

            $currentStatus = $lockedDispute->statusValue();
            if (in_array($currentStatus, DisputeStatus::terminalValues(), true)) {
                throw new InvalidStateTransitionException('Khiếu nại này đã kết thúc, không thể nộp thêm bằng chứng.');
            }

            $messageNote = trim((string) ($data['message_note'] ?? $data['note'] ?? $data['description'] ?? ''));

            if ($isStaff && ! $isBuyer && ! $isSeller) {
                $target = strtoupper(trim((string) ($data['evidence_requested_from'] ?? 'BOTH')));
                if (! in_array($target, ['BUYER', 'SELLER', 'BOTH'], true)) {
                    $target = 'BOTH';
                }
                $this->requestMoreEvidence($actor, $lockedDispute, $target, $messageNote ?: 'Yêu cầu bổ sung bằng chứng.');

                return DisputeEvidence::where('dispute_id', $lockedDispute->id)->latest('id')->firstOrFail();
            }

            $uploaderRole = $isSeller ? 'SELLER' : 'BUYER';
            $evidenceType = $isSeller ? 'SELLER_ADDITIONAL_EVIDENCE' : 'BUYER_ADDITIONAL_EVIDENCE';

            $filesToStore = [];
            if ($file instanceof UploadedFile) {
                $filesToStore[] = $file;
            }
            foreach ($extraFiles as $extra) {
                if ($extra instanceof UploadedFile) {
                    $filesToStore[] = $extra;
                }
            }

            $createdEvidences = [];
            foreach ($filesToStore as $idx => $uploaded) {
                $url = $this->storeDisputeUploadedFile($lockedDispute->id, $uploaded, 'evidence', false);
                $createdEvidences[] = DisputeEvidence::create([
                    'dispute_id' => $lockedDispute->id,
                    'uploader_id' => $actor->id,
                    'uploader_role' => $uploaderRole,
                    'evidence_type' => $evidenceType,
                    'file_url' => $url,
                    'message_note' => $idx === 0
                        ? ($messageNote !== '' ? $messageNote : 'Bổ sung tài liệu bằng chứng cho khiếu nại.')
                        : null,
                ]);
            }

            $rawUrls = [];
            if (! empty($data['file_url'])) {
                $rawUrls[] = (string) $data['file_url'];
            }
            if (! empty($data['file_urls']) && is_array($data['file_urls'])) {
                foreach ($data['file_urls'] as $u) {
                    $rawUrls[] = (string) $u;
                }
            }
            foreach ($rawUrls as $rawUrl) {
                $safeUrl = $this->sanitizeMediaUrl($rawUrl);
                if ($safeUrl !== null) {
                    $createdEvidences[] = DisputeEvidence::create([
                        'dispute_id' => $lockedDispute->id,
                        'uploader_id' => $actor->id,
                        'uploader_role' => $uploaderRole,
                        'evidence_type' => $evidenceType,
                        'file_url' => $safeUrl,
                        'message_note' => empty($createdEvidences)
                            ? ($messageNote !== '' ? $messageNote : 'Bổ sung tài liệu bằng chứng cho khiếu nại.')
                            : null,
                    ]);
                }
            }

            if (empty($createdEvidences)) {
                $createdEvidences[] = DisputeEvidence::create([
                    'dispute_id' => $lockedDispute->id,
                    'uploader_id' => $actor->id,
                    'uploader_role' => $uploaderRole,
                    'evidence_type' => $evidenceType,
                    'file_url' => null,
                    'message_note' => $messageNote !== '' ? $messageNote : 'Bổ sung giải trình cho phiên khiếu nại.',
                ]);
            }

            $disputeUpdates = [];
            if ($isSeller && $messageNote !== '') {
                $disputeUpdates['seller_response'] = $messageNote;
            }

            // Transition dispute status cleanly while allowing unlimited evidence submissions:
            // - If Admin requested evidence from BOTH sides, keep NEED_MORE_EVIDENCE for the other side
            //   until both have responded (or Admin updates the request again).
            // - If Admin requested from the submitting party (or single side / OPEN), move to UNDER_REVIEW.
            if (in_array($currentStatus, [DisputeStatus::NEED_MORE_EVIDENCE->value, DisputeStatus::NEED_MORE_INFO->value], true)) {
                $requestedFrom = strtoupper(trim((string) ($lockedDispute->evidence_requested_from ?? '')));
                if ($requestedFrom === 'BOTH') {
                    $disputeUpdates['evidence_requested_from'] = $isSeller ? 'BUYER' : 'SELLER';
                } elseif (
                    $requestedFrom === ''
                    || ($requestedFrom === 'BUYER' && $isBuyer)
                    || ($requestedFrom === 'SELLER' && $isSeller)
                ) {
                    $disputeUpdates['status'] = DisputeStatus::UNDER_REVIEW;
                    $lockedOrder->update(['dispute_status' => DisputeStatus::UNDER_REVIEW]);
                }
            } elseif ($currentStatus === DisputeStatus::OPEN->value) {
                $disputeUpdates['status'] = DisputeStatus::UNDER_REVIEW;
                $lockedOrder->update(['dispute_status' => DisputeStatus::UNDER_REVIEW]);
            }

            if (! empty($disputeUpdates)) {
                $lockedDispute->update($disputeUpdates);
            }

            $actorLabel = $isSeller ? 'Người bán' : 'Người mua';
            $this->notifyAssignedOrAdmins(
                dispute: $lockedDispute,
                type: 'DISPUTE_EVIDENCE_SUBMITTED',
                title: "{$actorLabel} đã bổ sung bằng chứng khiếu nại #{$lockedDispute->dispute_code}",
                body: "{$actorLabel} vừa nộp thêm bằng chứng cho đơn hàng #{$lockedOrder->order_code}. Hồ sơ đã chuyển sang Đang xem xét."
            );

            return $createdEvidences[0]->load('uploader');
        });
    }

    /**
     * Stage 1 -> Stage 2: Admin / Moderator executes initial dispute decision.
     * Supported decisions:
     * - INSTANT_REFUND: Refund immediately without return -> INSTANT_REFUNDED (+ 2-day seller counter-dispute window)
     * - APPROVE_RETURN: Approve Return & Refund -> RETURN_APPROVED (+ 6-day return deadline, awaiting seller response)
     * - REJECT_DISPUTE: Reject buyer claim -> REJECTED
     * Also supports legacy verdicts: APPROVE_BUYER_REFUND, RELEASE_TO_SELLER, PARTIAL_REFUND.
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     * @throws ValidationException
     */
    public function adminExecuteDecision(
        User $admin,
        Dispute $dispute,
        string $decision,
        string $resolutionNote,
        ?float $partialRefundToBuyer = null
    ): Dispute {
        if (! $admin->isAdmin() && ! $admin->isModerator()) {
            throw new RolePermissionDeniedException('Chỉ Quản trị viên (Admin) hoặc Nhân viên kiểm duyệt (Moderator) mới có thẩm quyền xử lý khiếu nại.');
        }

        $normalized = strtoupper(trim($decision));

        // Legacy API compatibility mapping
        if (in_array($normalized, ['APPROVE_BUYER_REFUND', 'RELEASE_TO_SELLER', 'PARTIAL_REFUND'], true)) {
            return $this->resolveDisputeByAdmin($admin, $dispute, $normalized, $partialRefundToBuyer, $resolutionNote);
        }

        if (! in_array($normalized, ['INSTANT_REFUND', 'APPROVE_RETURN', 'REJECT_DISPUTE'], true)) {
            throw ValidationException::withMessages([
                'verdict' => 'Quyết định xử lý không hợp lệ.',
            ]);
        }

        $cleanNote = trim($resolutionNote);
        if (mb_strlen($cleanNote) < 5) {
            throw ValidationException::withMessages([
                'admin_note' => 'Vui lòng nhập ghi chú xử lý tối thiểu 5 ký tự.',
            ]);
        }

        return DB::transaction(function () use ($admin, $dispute, $normalized, $cleanNote): Dispute {
            /** @var Dispute $lockedDispute */
            $lockedDispute = Dispute::where('id', $dispute->id)->lockForUpdate()->firstOrFail();
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $lockedDispute->order_id)->lockForUpdate()->firstOrFail();
            $sellerProfile = $this->lockOrCreateSellerProfile((int) $lockedOrder->seller_id);

            $currentStatus = $lockedDispute->statusValue();
            if (! in_array($currentStatus, DisputeStatus::initialReviewValues(), true)) {
                throw new InvalidStateTransitionException(
                    "Không thể thực hiện quyết định ban đầu khi khiếu nại đang ở trạng thái {$lockedDispute->statusLabel()}."
                );
            }

            $now = now(self::TIMEZONE);

            if ($normalized === 'INSTANT_REFUND') {
                // Refund buyer immediately (handling both in-escrow & post-release seller wallet clawback)
                $this->executeRefundToBuyer(
                    lockedOrder: $lockedOrder,
                    sellerProfile: $sellerProfile,
                    actor: $admin,
                    partialAmount: null,
                    note: "Hoàn tiền ngay (không cần trả hàng): {$cleanNote}",
                    disputeStatusAfter: DisputeStatus::INSTANT_REFUNDED
                );

                $sellerDeadline = $now->copy()->addDays(self::SELLER_COUNTER_DISPUTE_DAYS);

                $lockedDispute->update([
                    'status' => DisputeStatus::INSTANT_REFUNDED,
                    'admin_verdict' => 'INSTANT_REFUND',
                    'resolution_note' => $cleanNote,
                    'seller_dispute_deadline_at' => $sellerDeadline,
                    'resolved_by_admin_id' => $admin->id,
                    'resolved_at' => $now,
                ]);

                $this->recordEvidenceLog(
                    $lockedDispute,
                    $admin,
                    'STAFF_REQUEST_NOTE',
                    "[Admin quyết định Hoàn tiền ngay (Không trả hàng)] {$cleanNote}"
                );

                $this->notifyUser(
                    userId: (int) $lockedOrder->buyer_id,
                    type: 'DISPUTE_INSTANT_REFUNDED',
                    title: "Khiếu nại #{$lockedDispute->dispute_code} đã được hoàn tiền ngay",
                    body: "Đơn hàng #{$lockedOrder->order_code} đã được duyệt hoàn tiền ngay mà không cần trả hàng. Kết luận: {$cleanNote}",
                    dispute: $lockedDispute,
                    deepLinkRoute: "/disputes/{$lockedDispute->id}",
                    roleContext: 'BUYER',
                    sentiment: 'POSITIVE'
                );

                $this->notifyUser(
                    userId: (int) $lockedOrder->seller_id,
                    type: 'DISPUTE_INSTANT_REFUNDED',
                    title: "Đơn #{$lockedOrder->order_code} đã hoàn tiền ngay cho người mua",
                    body: "Khiếu nại #{$lockedDispute->dispute_code} đã được duyệt hoàn tiền ngay cho người mua. Nếu có bằng chứng đóng gói hợp lệ, shop có thể gửi khiếu nại ngược trước {$sellerDeadline->format('d/m/Y H:i')}. Kết luận: {$cleanNote}",
                    dispute: $lockedDispute,
                    deepLinkRoute: "/disputes/{$lockedDispute->id}",
                    extraData: ['seller_dispute_deadline_at' => $sellerDeadline->toIso8601String()],
                    roleContext: 'SELLER',
                    sentiment: 'NEGATIVE'
                );
            } elseif ($normalized === 'APPROVE_RETURN') {
                // Approve Return & Refund -> funds stay held/frozen until return completes or seller accepts partial/full
                $returnDeadline = $now->copy()->addDays(self::RETURN_DEADLINE_DAYS);

                $lockedDispute->update([
                    'status' => DisputeStatus::RETURN_APPROVED,
                    'admin_verdict' => 'RETURN_APPROVED',
                    'resolution_note' => $cleanNote,
                    'return_deadline_at' => $returnDeadline,
                    'assigned_support_id' => $lockedDispute->assigned_support_id ?? $admin->id,
                ]);

                $lockedOrder->update([
                    'dispute_status' => DisputeStatus::RETURN_APPROVED,
                ]);

                $this->recordEvidenceLog(
                    $lockedDispute,
                    $admin,
                    'STAFF_REQUEST_NOTE',
                    "[Admin duyệt Trả hàng & Hoàn tiền — Hạn trả hàng {$returnDeadline->format('d/m/Y H:i')}] {$cleanNote}"
                );

                $this->notifyUser(
                    userId: (int) $lockedOrder->seller_id,
                    type: 'DISPUTE_RETURN_APPROVED',
                    title: "Yêu cầu trả hàng đơn #{$lockedOrder->order_code} đã được duyệt",
                    body: "Admin đã duyệt yêu cầu Trả hàng & Hoàn tiền cho khiếu nại #{$lockedDispute->dispute_code}. Vui lòng chọn phương án: Đồng ý nhận hàng hoàn, Đề xuất hoàn một phần hoặc Hoàn tiền ngay. Ghi chú: {$cleanNote}",
                    dispute: $lockedDispute,
                    deepLinkRoute: "/disputes/{$lockedDispute->id}",
                    extraData: ['return_deadline_at' => $returnDeadline->toIso8601String()],
                    roleContext: 'SELLER',
                    sentiment: 'WARNING'
                );

                $this->notifyUser(
                    userId: (int) $lockedOrder->buyer_id,
                    type: 'DISPUTE_RETURN_APPROVED',
                    title: "Yêu cầu Trả hàng & Hoàn tiền #{$lockedDispute->dispute_code} đã được duyệt",
                    body: "Admin đã duyệt yêu cầu trả hàng cho đơn #{$lockedOrder->order_code}. Đang chờ người bán chọn phương án xử lý. Ghi chú: {$cleanNote}",
                    dispute: $lockedDispute,
                    deepLinkRoute: "/disputes/{$lockedDispute->id}",
                    extraData: ['return_deadline_at' => $returnDeadline->toIso8601String()],
                    roleContext: 'BUYER',
                    sentiment: 'POSITIVE'
                );
            } else {
                // REJECT_DISPUTE
                $lockedDispute->update([
                    'status' => DisputeStatus::REJECTED,
                    'admin_verdict' => 'REJECT_DISPUTE',
                    'resolution_note' => $cleanNote,
                    'resolved_by_admin_id' => $admin->id,
                    'resolved_at' => $now,
                ]);

                $orderUpdates = [
                    'dispute_status' => DisputeStatus::REJECTED,
                    'escrow_frozen_at' => null,
                ];
                $currentOrderStatus = $lockedOrder->order_status instanceof OrderStatus
                    ? $lockedOrder->order_status->value
                    : (string) $lockedOrder->order_status;
                if ($currentOrderStatus === OrderStatus::DELIVERED->value) {
                    $orderUpdates['order_status'] = OrderStatus::COMPLETED;
                    $orderUpdates['completed_at'] = $lockedOrder->completed_at ?? $now;
                }
                $lockedOrder->update($orderUpdates);

                $this->recordEvidenceLog(
                    $lockedDispute,
                    $admin,
                    'STAFF_REQUEST_NOTE',
                    "[Admin từ chối khiếu nại] {$cleanNote}"
                );

                $this->notifyUser(
                    userId: (int) $lockedOrder->buyer_id,
                    type: 'DISPUTE_REJECTED',
                    title: "Khiếu nại #{$lockedDispute->dispute_code} đã bị từ chối",
                    body: "Yêu cầu Trả hàng / Hoàn tiền cho đơn #{$lockedOrder->order_code} không được chấp nhận. Lý do: {$cleanNote}",
                    dispute: $lockedDispute,
                    deepLinkRoute: "/disputes/{$lockedDispute->id}",
                    roleContext: 'BUYER',
                    sentiment: 'NEGATIVE'
                );

                $this->notifyUser(
                    userId: (int) $lockedOrder->seller_id,
                    type: 'DISPUTE_REJECTED',
                    title: "Đơn #{$lockedOrder->order_code} được bảo vệ — Khiếu nại bị từ chối",
                    body: "Admin đã từ chối khiếu nại #{$lockedDispute->dispute_code} của người mua. Đơn hàng giữ nguyên cho shop. Ghi chú: {$cleanNote}",
                    dispute: $lockedDispute,
                    deepLinkRoute: "/disputes/{$lockedDispute->id}",
                    roleContext: 'SELLER',
                    sentiment: 'POSITIVE'
                );
            }

            $this->auditLogService->record(
                actor: $admin,
                action: 'DISPUTE_DECISION_' . $normalized,
                targetType: 'disputes',
                targetId: $lockedDispute->id,
                reason: "Admin xử lý khiếu nại {$lockedDispute->dispute_code} ({$normalized}): {$cleanNote}",
                oldValues: ['status' => $currentStatus],
                newValues: [
                    'status' => $lockedDispute->statusValue(),
                    'admin_verdict' => $lockedDispute->admin_verdict,
                    'resolution_note' => $cleanNote,
                ]
            );

            return $lockedDispute->fresh(['order', 'buyer.profile', 'seller.sellerProfile', 'evidences.uploader', 'resolvedByAdmin']);
        });
    }

    /**
     * Stage 4: Admin / Moderator resolves Seller Counter-Dispute (SELLER_DISPUTING).
     * - COMPENSATE_SELLER -> COMPENSATED (credits compensation back into seller wallet via DISPUTE_COMPENSATION)
     * - KEEP_BUYER_REFUND -> CLOSED (ensures buyer refund is finalized if not already refunded)
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     * @throws ValidationException
     */
    public function adminResolveSellerCounterDispute(
        User $admin,
        Dispute $dispute,
        string $decision,
        string $resolutionNote
    ): Dispute {
        if (! $admin->isAdmin() && ! $admin->isModerator()) {
            throw new RolePermissionDeniedException('Chỉ Quản trị viên (Admin) hoặc Nhân viên kiểm duyệt (Moderator) mới có thẩm quyền phán quyết khiếu nại ngược.');
        }

        $normalized = strtoupper(trim($decision));
        if (! in_array($normalized, ['COMPENSATE_SELLER', 'KEEP_BUYER_REFUND'], true)) {
            throw ValidationException::withMessages([
                'verdict' => 'Quyết định phán quyết không hợp lệ. Chọn COMPENSATE_SELLER hoặc KEEP_BUYER_REFUND.',
            ]);
        }

        $cleanNote = trim($resolutionNote);
        if (mb_strlen($cleanNote) < 5) {
            throw ValidationException::withMessages([
                'admin_note' => 'Vui lòng nhập ghi chú phán quyết tối thiểu 5 ký tự.',
            ]);
        }

        return DB::transaction(function () use ($admin, $dispute, $normalized, $cleanNote): Dispute {
            /** @var Dispute $lockedDispute */
            $lockedDispute = Dispute::where('id', $dispute->id)->lockForUpdate()->firstOrFail();
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $lockedDispute->order_id)->lockForUpdate()->firstOrFail();
            $sellerProfile = $this->lockOrCreateSellerProfile((int) $lockedOrder->seller_id);

            $currentStatus = $lockedDispute->statusValue();
            if ($currentStatus !== DisputeStatus::SELLER_DISPUTING->value) {
                throw new InvalidStateTransitionException('Chỉ có thể phán quyết khiếu nại ngược khi hồ sơ đang ở trạng thái Shop khiếu nại ngược (SELLER_DISPUTING).');
            }

            $now = now(self::TIMEZONE);
            $compensationAmount = round(
                (float) ((float) $lockedOrder->seller_net_amount > 0
                    ? $lockedOrder->seller_net_amount
                    : $lockedOrder->item_subtotal),
                2
            );

            if ($normalized === 'COMPENSATE_SELLER') {
                $alreadyCompensated = WalletTransaction::query()
                    ->where('order_id', $lockedOrder->id)
                    ->where('entry_type', 'DISPUTE_COMPENSATION')
                    ->exists();

                if (! $alreadyCompensated && $compensationAmount > 0) {
                    $balanceBefore = $this->escrowReleaseService->calculateSellerAvailableBalance((int) $lockedOrder->seller_id);
                    $balanceAfter = round($balanceBefore + $compensationAmount, 2);

                    WalletTransaction::create([
                        'wallet_tx_code' => 'WCP-' . $now->format('Y') . '-' . strtoupper(Str::random(8)),
                        'seller_id' => $lockedOrder->seller_id,
                        'order_id' => $lockedOrder->id,
                        'escrow_transaction_id' => null,
                        'entry_type' => 'DISPUTE_COMPENSATION',
                        'status' => 'COMPLETED',
                        'amount' => $compensationAmount,
                        'balance_before' => $balanceBefore,
                        'balance_after' => $balanceAfter,
                        'description' => "Đền bù khiếu nại ngược đơn #{$lockedOrder->order_code}",
                    ]);

                    $profileUpdates = [
                        'wallet_balance' => $balanceAfter,
                    ];

                    $escrowStatus = $lockedOrder->escrow_status instanceof EscrowStatus
                        ? $lockedOrder->escrow_status->value
                        : (string) $lockedOrder->escrow_status;
                    if ($escrowStatus === EscrowStatus::HELD->value) {
                        $profileUpdates['escrow_held_balance'] = max(
                            0.00,
                            round((float) $sellerProfile->escrow_held_balance - $compensationAmount, 2)
                        );
                    }
                    if ((int) $sellerProfile->dispute_lost_count > 0) {
                        $profileUpdates['dispute_lost_count'] = (int) $sellerProfile->dispute_lost_count - 1;
                    }
                    $sellerProfile->update($profileUpdates);
                }

                $orderUpdates = [
                    'dispute_status' => DisputeStatus::COMPENSATED,
                    'escrow_frozen_at' => null,
                ];
                $escrowStatus = $lockedOrder->escrow_status instanceof EscrowStatus
                    ? $lockedOrder->escrow_status->value
                    : (string) $lockedOrder->escrow_status;
                if ($escrowStatus === EscrowStatus::HELD->value) {
                    $orderUpdates['escrow_status'] = EscrowStatus::RELEASED;
                    $orderUpdates['order_status'] = OrderStatus::COMPLETED;
                    $orderUpdates['completed_at'] = $lockedOrder->completed_at ?? $now;
                }
                $lockedOrder->update($orderUpdates);

                $lockedDispute->update([
                    'status' => DisputeStatus::COMPENSATED,
                    'admin_verdict' => 'COMPENSATE_SELLER',
                    'resolution_note' => $cleanNote,
                    'resolved_by_admin_id' => $admin->id,
                    'resolved_at' => $now,
                ]);

                $this->recordEvidenceLog(
                    $lockedDispute,
                    $admin,
                    'STAFF_REQUEST_NOTE',
                    "[Phán quyết cuối: Chấp nhận đền bù cho Shop " . number_format($compensationAmount, 0, ',', '.') . "đ] {$cleanNote}"
                );

                $formattedAmt = number_format($compensationAmount, 0, ',', '.');
                $this->notifyUser(
                    userId: (int) $lockedOrder->seller_id,
                    type: 'DISPUTE_COMPENSATED',
                    title: "Khiếu nại ngược #{$lockedDispute->dispute_code} được chấp nhận đền bù",
                    body: "Admin đã chấp nhận đền bù {$formattedAmt}đ vào ví khả dụng cho đơn hàng #{$lockedOrder->order_code}. Kết luận: {$cleanNote}",
                    dispute: $lockedDispute,
                    deepLinkRoute: "/disputes/{$lockedDispute->id}",
                    roleContext: 'SELLER',
                    sentiment: 'POSITIVE'
                );

                $this->notifyUser(
                    userId: (int) $lockedOrder->buyer_id,
                    type: 'DISPUTE_CLOSED',
                    title: "Hồ sơ khiếu nại #{$lockedDispute->dispute_code} đã có phán quyết cuối",
                    body: "Khiếu nại ngược của shop cho đơn #{$lockedOrder->order_code} đã được sàn xem xét và đền bù cho shop. Kết luận: {$cleanNote}",
                    dispute: $lockedDispute,
                    deepLinkRoute: "/disputes/{$lockedDispute->id}",
                    roleContext: 'BUYER',
                    sentiment: 'WARNING'
                );
            } else {
                // KEEP_BUYER_REFUND -> ensure buyer refund executed if not yet refunded (e.g. came from RETURNING)
                $this->executeRefundToBuyer(
                    lockedOrder: $lockedOrder,
                    sellerProfile: $sellerProfile,
                    actor: $admin,
                    partialAmount: null,
                    note: "Giữ nguyên hoàn tiền cho người mua sau khi xem xét khiếu nại ngược: {$cleanNote}",
                    disputeStatusAfter: DisputeStatus::CLOSED
                );

                $lockedDispute->update([
                    'status' => DisputeStatus::CLOSED,
                    'admin_verdict' => 'KEEP_BUYER_REFUND',
                    'resolution_note' => $cleanNote,
                    'resolved_by_admin_id' => $admin->id,
                    'resolved_at' => $now,
                ]);

                $this->recordEvidenceLog(
                    $lockedDispute,
                    $admin,
                    'STAFF_REQUEST_NOTE',
                    "[Phán quyết cuối: Giữ nguyên hoàn tiền cho Người mua] {$cleanNote}"
                );

                $this->notifyUser(
                    userId: (int) $lockedOrder->seller_id,
                    type: 'DISPUTE_CLOSED',
                    title: "Khiếu nại ngược #{$lockedDispute->dispute_code} không được chấp nhận",
                    body: "Admin giữ nguyên quyết định hoàn tiền cho người mua với đơn #{$lockedOrder->order_code}. Kết luận: {$cleanNote}",
                    dispute: $lockedDispute,
                    deepLinkRoute: "/disputes/{$lockedDispute->id}",
                    roleContext: 'SELLER',
                    sentiment: 'NEGATIVE'
                );

                $this->notifyUser(
                    userId: (int) $lockedOrder->buyer_id,
                    type: 'DISPUTE_REFUNDED',
                    title: "Giữ nguyên quyết định hoàn tiền cho khiếu nại #{$lockedDispute->dispute_code}",
                    body: "Admin đã hoàn tất xem xét và giữ nguyên hoàn tiền cho đơn hàng #{$lockedOrder->order_code}. Kết luận: {$cleanNote}",
                    dispute: $lockedDispute,
                    deepLinkRoute: "/disputes/{$lockedDispute->id}",
                    roleContext: 'BUYER',
                    sentiment: 'POSITIVE'
                );
            }

            $this->auditLogService->record(
                actor: $admin,
                action: 'DISPUTE_COUNTER_VERDICT_' . $normalized,
                targetType: 'disputes',
                targetId: $lockedDispute->id,
                reason: "Phán quyết khiếu nại ngược {$lockedDispute->dispute_code} ({$normalized}): {$cleanNote}",
                oldValues: ['status' => $currentStatus],
                newValues: [
                    'status' => $lockedDispute->statusValue(),
                    'admin_verdict' => $lockedDispute->admin_verdict,
                    'resolution_note' => $cleanNote,
                ]
            );

            return $lockedDispute->fresh(['order', 'buyer.profile', 'seller.sellerProfile', 'evidences.uploader', 'resolvedByAdmin']);
        });
    }

    /**
     * Stage 2 (Seller): Respond to RETURN_APPROVED dispute.
     * - ACCEPT_RETURN -> WAITING_FOR_RETURN
     * - PROPOSE_PARTIAL (offer_amount, note) -> PARTIAL_OFFERED
     * - ACCEPT_FULL_REFUND -> REFUNDED (immediate full refund, no return needed)
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     * @throws ValidationException
     */
    public function sellerRespondReturnApproved(
        User $seller,
        Dispute $dispute,
        string $action,
        ?float $offerAmount = null,
        ?string $note = null
    ): Dispute {
        $normalized = strtoupper(trim($action));
        if (! in_array($normalized, ['ACCEPT_RETURN', 'PROPOSE_PARTIAL', 'ACCEPT_FULL_REFUND'], true)) {
            throw ValidationException::withMessages([
                'action' => 'Hành động không hợp lệ. Phải là ACCEPT_RETURN, PROPOSE_PARTIAL hoặc ACCEPT_FULL_REFUND.',
            ]);
        }

        return DB::transaction(function () use ($seller, $dispute, $normalized, $offerAmount, $note): Dispute {
            /** @var Dispute $lockedDispute */
            $lockedDispute = Dispute::where('id', $dispute->id)->lockForUpdate()->firstOrFail();
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $lockedDispute->order_id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedDispute->seller_id !== (int) $seller->id) {
                throw new RolePermissionDeniedException('Chỉ người bán của đơn hàng này mới có thể phản hồi yêu cầu trả hàng.');
            }

            if ($lockedDispute->statusValue() !== DisputeStatus::RETURN_APPROVED->value) {
                throw new InvalidStateTransitionException('Chỉ có thể chọn phương án phản hồi khi khiếu nại đang ở trạng thái Đã duyệt trả hàng (RETURN_APPROVED).');
            }

            $now = now(self::TIMEZONE);
            $cleanNote = trim((string) ($note ?? ''));
            $itemSubtotal = (float) $lockedOrder->item_subtotal;

            if ($normalized === 'ACCEPT_RETURN') {
                $returnDeadline = $lockedDispute->return_deadline_at ?? $now->copy()->addDays(self::RETURN_DEADLINE_DAYS);

                $lockedDispute->update([
                    'status' => DisputeStatus::WAITING_FOR_RETURN,
                    'return_deadline_at' => $returnDeadline,
                    'seller_response' => $cleanNote !== '' ? $cleanNote : $lockedDispute->seller_response,
                ]);
                $lockedOrder->update(['dispute_status' => DisputeStatus::WAITING_FOR_RETURN]);

                $this->recordEvidenceLog(
                    $lockedDispute,
                    $seller,
                    'SELLER_COUNTER_PROOF',
                    'Người bán đồng ý nhận lại hàng hoàn.' . ($cleanNote !== '' ? " Ghi chú: {$cleanNote}" : '')
                );

                $this->notifyUser(
                    userId: (int) $lockedOrder->buyer_id,
                    type: 'DISPUTE_WAITING_FOR_RETURN',
                    title: "Shop đã đồng ý nhận hàng hoàn đơn #{$lockedOrder->order_code}",
                    body: "Vui lòng đóng gói và gửi trả hàng trước {$returnDeadline->copy()->setTimezone(self::TIMEZONE)->format('d/m/Y H:i')} để được hoàn tiền.",
                    dispute: $lockedDispute,
                    deepLinkRoute: "/disputes/{$lockedDispute->id}",
                    extraData: ['return_deadline_at' => $returnDeadline->toIso8601String()],
                    roleContext: 'BUYER',
                    sentiment: 'WARNING'
                );
            } elseif ($normalized === 'PROPOSE_PARTIAL') {
                if ($offerAmount === null || $offerAmount <= 0 || $offerAmount >= $itemSubtotal) {
                    throw ValidationException::withMessages([
                        'offer_amount' => 'Số tiền đề xuất hoàn một phần phải lớn hơn 0 và nhỏ hơn tiền hàng ' . number_format($itemSubtotal, 0, ',', '.') . 'đ.',
                    ]);
                }

                $roundedOffer = round($offerAmount, 2);

                $lockedDispute->update([
                    'status' => DisputeStatus::PARTIAL_OFFERED,
                    'seller_offer_amount' => $roundedOffer,
                    'seller_offer_note' => $cleanNote !== '' ? $cleanNote : null,
                    'seller_response' => $cleanNote !== '' ? $cleanNote : $lockedDispute->seller_response,
                ]);
                $lockedOrder->update(['dispute_status' => DisputeStatus::PARTIAL_OFFERED]);

                $formattedOffer = number_format($roundedOffer, 0, ',', '.');
                $this->recordEvidenceLog(
                    $lockedDispute,
                    $seller,
                    'SELLER_OFFER',
                    "Người bán đề xuất hoàn một phần {$formattedOffer}đ (không cần trả hàng)." . ($cleanNote !== '' ? " Lời nhắn: {$cleanNote}" : '')
                );

                $this->notifyUser(
                    userId: (int) $lockedOrder->buyer_id,
                    type: 'DISPUTE_PARTIAL_OFFERED',
                    title: "Shop đề xuất hoàn {$formattedOffer}đ cho đơn #{$lockedOrder->order_code}",
                    body: "Người bán đề xuất hoàn một phần {$formattedOffer}đ (bạn giữ lại sản phẩm)." . ($cleanNote !== '' ? " Lời nhắn: {$cleanNote}." : '') . ' Vui lòng bấm Đồng ý hoặc Từ chối để tiếp tục trả hàng.',
                    dispute: $lockedDispute,
                    deepLinkRoute: "/disputes/{$lockedDispute->id}",
                    extraData: [
                        'seller_offer_amount' => $roundedOffer,
                        'seller_offer_note' => $cleanNote !== '' ? $cleanNote : null,
                    ],
                    roleContext: 'BUYER',
                    sentiment: 'WARNING'
                );
            } else {
                // ACCEPT_FULL_REFUND -> refund immediately without return
                $sellerProfile = $this->lockOrCreateSellerProfile((int) $lockedOrder->seller_id);
                $refundNote = $cleanNote !== ''
                    ? "Người bán đồng ý hoàn tiền 100% không cần trả hàng: {$cleanNote}"
                    : 'Người bán đồng ý hoàn tiền 100% không cần trả hàng.';

                $this->executeRefundToBuyer(
                    lockedOrder: $lockedOrder,
                    sellerProfile: $sellerProfile,
                    actor: $seller,
                    partialAmount: null,
                    note: $refundNote,
                    disputeStatusAfter: DisputeStatus::REFUNDED
                );

                $lockedDispute->update([
                    'status' => DisputeStatus::REFUNDED,
                    'admin_verdict' => 'SELLER_ACCEPTED_FULL_REFUND',
                    'resolution_note' => $refundNote,
                    'seller_response' => $cleanNote !== '' ? $cleanNote : $lockedDispute->seller_response,
                    'resolved_at' => $now,
                ]);

                $this->recordEvidenceLog($lockedDispute, $seller, 'SELLER_COUNTER_PROOF', $refundNote);

                $this->notifyUser(
                    userId: (int) $lockedOrder->buyer_id,
                    type: 'DISPUTE_REFUNDED',
                    title: "Shop đồng ý hoàn tiền ngay cho đơn #{$lockedOrder->order_code}",
                    body: "Người bán đã chấp nhận hoàn tiền 100% cho khiếu nại #{$lockedDispute->dispute_code} mà không cần bạn gửi trả hàng.",
                    dispute: $lockedDispute,
                    deepLinkRoute: "/disputes/{$lockedDispute->id}",
                    roleContext: 'BUYER',
                    sentiment: 'POSITIVE'
                );
            }

            return $lockedDispute->fresh(['order', 'buyer.profile', 'seller.sellerProfile', 'evidences.uploader']);
        });
    }

    /**
     * Stage 2 (Buyer): Respond to Seller's partial refund proposal (PARTIAL_OFFERED).
     * - accept = true -> execute partial refund & close REFUNDED
     * - accept = false -> WAITING_FOR_RETURN
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     */
    public function buyerRespondPartialOffer(User $buyer, Dispute $dispute, bool $accept): Dispute
    {
        return DB::transaction(function () use ($buyer, $dispute, $accept): Dispute {
            /** @var Dispute $lockedDispute */
            $lockedDispute = Dispute::where('id', $dispute->id)->lockForUpdate()->firstOrFail();
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $lockedDispute->order_id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedDispute->buyer_id !== (int) $buyer->id) {
                throw new RolePermissionDeniedException('Chỉ người mua của đơn hàng này mới có thể phản hồi đề xuất hoàn tiền một phần.');
            }

            if ($lockedDispute->statusValue() !== DisputeStatus::PARTIAL_OFFERED->value) {
                throw new InvalidStateTransitionException('Khiếu nại hiện không có đề xuất hoàn tiền một phần đang chờ phản hồi.');
            }

            $now = now(self::TIMEZONE);

            if ($accept) {
                $offerAmount = round((float) ($lockedDispute->seller_offer_amount ?? 0), 2);
                if ($offerAmount <= 0 || $offerAmount >= (float) $lockedOrder->item_subtotal) {
                    throw new InvalidStateTransitionException('Số tiền đề xuất hoàn một phần không hợp lệ.');
                }

                $sellerProfile = $this->lockOrCreateSellerProfile((int) $lockedOrder->seller_id);
                $formattedOffer = number_format($offerAmount, 0, ',', '.');
                $note = "Người mua đồng ý mức hoàn tiền một phần {$formattedOffer}đ từ người bán.";

                $this->executeRefundToBuyer(
                    lockedOrder: $lockedOrder,
                    sellerProfile: $sellerProfile,
                    actor: $buyer,
                    partialAmount: $offerAmount,
                    note: $note,
                    disputeStatusAfter: DisputeStatus::REFUNDED
                );

                $lockedDispute->update([
                    'status' => DisputeStatus::REFUNDED,
                    'partial_refund_to_buyer' => $offerAmount,
                    'admin_verdict' => 'BUYER_ACCEPTED_PARTIAL',
                    'resolution_note' => $note,
                    'resolved_at' => $now,
                ]);

                $this->recordEvidenceLog($lockedDispute, $buyer, 'BUYER_PROOF', $note);

                $this->notifyUser(
                    userId: (int) $lockedOrder->seller_id,
                    type: 'DISPUTE_REFUNDED',
                    title: "Người mua đồng ý hoàn một phần đơn #{$lockedOrder->order_code}",
                    body: "Người mua đã chấp nhận đề xuất hoàn {$formattedOffer}đ cho khiếu nại #{$lockedDispute->dispute_code}. Khiếu nại đã hoàn tất.",
                    dispute: $lockedDispute,
                    deepLinkRoute: "/disputes/{$lockedDispute->id}",
                    roleContext: 'SELLER',
                    sentiment: 'NEGATIVE'
                );
            } else {
                $returnDeadline = $lockedDispute->return_deadline_at ?? $now->copy()->addDays(self::RETURN_DEADLINE_DAYS);

                $lockedDispute->update([
                    'status' => DisputeStatus::WAITING_FOR_RETURN,
                    'return_deadline_at' => $returnDeadline,
                ]);
                $lockedOrder->update(['dispute_status' => DisputeStatus::WAITING_FOR_RETURN]);

                $this->recordEvidenceLog(
                    $lockedDispute,
                    $buyer,
                    'BUYER_PROOF',
                    'Người mua từ chối đề xuất hoàn một phần và chọn gửi trả hàng để hoàn tiền 100%.'
                );

                $this->notifyUser(
                    userId: (int) $lockedOrder->seller_id,
                    type: 'DISPUTE_WAITING_FOR_RETURN',
                    title: "Người mua từ chối hoàn một phần đơn #{$lockedOrder->order_code}",
                    body: "Người mua chọn gửi trả hàng cho khiếu nại #{$lockedDispute->dispute_code} (hạn gửi trả: {$returnDeadline->copy()->setTimezone(self::TIMEZONE)->format('d/m/Y H:i')}).",
                    dispute: $lockedDispute,
                    deepLinkRoute: "/disputes/{$lockedDispute->id}",
                    roleContext: 'SELLER',
                    sentiment: 'WARNING'
                );
            }

            return $lockedDispute->fresh(['order', 'buyer.profile', 'seller.sellerProfile', 'evidences.uploader']);
        });
    }

    /**
     * Stage 3 (Buyer): Mark return parcel as shipped (WAITING_FOR_RETURN -> RETURNING).
     * Generates a tracking code automatically if omitted.
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     */
    public function buyerMarkReturnShipped(User $buyer, Dispute $dispute, ?string $trackingCode = null): Dispute
    {
        return DB::transaction(function () use ($buyer, $dispute, $trackingCode): Dispute {
            /** @var Dispute $lockedDispute */
            $lockedDispute = Dispute::where('id', $dispute->id)->lockForUpdate()->firstOrFail();
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $lockedDispute->order_id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedDispute->buyer_id !== (int) $buyer->id) {
                throw new RolePermissionDeniedException('Chỉ người mua của đơn hàng này mới có thể xác nhận đã gửi hàng hoàn.');
            }

            if ($lockedDispute->statusValue() !== DisputeStatus::WAITING_FOR_RETURN->value) {
                throw new InvalidStateTransitionException('Chỉ có thể cập nhật gửi hàng hoàn khi khiếu nại đang ở trạng thái Chờ người mua gửi hàng hoàn (WAITING_FOR_RETURN).');
            }

            $now = now(self::TIMEZONE);
            if ($lockedDispute->return_deadline_at !== null && $now->greaterThan($lockedDispute->return_deadline_at)) {
                throw new InvalidStateTransitionException('Đã quá hạn 6 ngày gửi hàng hoàn.');
            }

            $cleanCode = trim((string) ($trackingCode ?? ''));
            if ($cleanCode === '') {
                $cleanCode = 'RET-' . $now->format('Ymd') . '-' . strtoupper(Str::random(6));
            }

            $lockedDispute->update([
                'status' => DisputeStatus::RETURNING,
                'return_tracking_code' => $cleanCode,
                'return_shipped_at' => $now,
            ]);
            $lockedOrder->update(['dispute_status' => DisputeStatus::RETURNING]);

            $this->recordEvidenceLog(
                $lockedDispute,
                $buyer,
                'RETURN_SHIPPED',
                "Người mua đã gửi trả hàng. Mã vận đơn hoàn: {$cleanCode}"
            );

            $this->notifyUser(
                userId: (int) $lockedOrder->seller_id,
                type: 'DISPUTE_RETURN_SHIPPED',
                title: "Người mua đã gửi hàng hoàn đơn #{$lockedOrder->order_code}",
                body: "Mã vận đơn hoàn: {$cleanCode}. Khi nhận được kiện hàng, vui lòng quay video khui hàng và xác nhận trên ứng dụng.",
                dispute: $lockedDispute,
                deepLinkRoute: "/disputes/{$lockedDispute->id}",
                extraData: ['return_tracking_code' => $cleanCode],
                roleContext: 'SELLER',
                sentiment: 'WARNING'
            );

            return $lockedDispute->fresh(['order', 'buyer.profile', 'seller.sellerProfile', 'evidences.uploader']);
        });
    }

    /**
     * Stage 3 (Seller): Confirm received return parcel (RETURNING or RETURN_DELIVERED).
     * - CONFIRM_OK -> REFUNDED (refunds buyer)
     * - COUNTER_DISPUTE (reason + unboxing video) -> SELLER_DISPUTING (notifies Admin/Staff)
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     * @throws ValidationException
     */
    public function sellerConfirmReturn(
        User $seller,
        Dispute $dispute,
        string $action,
        ?string $reason = null,
        ?UploadedFile $videoFile = null,
        ?string $videoUrl = null
    ): Dispute {
        $normalized = strtoupper(trim($action));
        if (! in_array($normalized, ['CONFIRM_OK', 'COUNTER_DISPUTE'], true)) {
            throw ValidationException::withMessages([
                'action' => 'Hành động không hợp lệ. Phải là CONFIRM_OK hoặc COUNTER_DISPUTE.',
            ]);
        }

        return DB::transaction(function () use ($seller, $dispute, $normalized, $reason, $videoFile, $videoUrl): Dispute {
            /** @var Dispute $lockedDispute */
            $lockedDispute = Dispute::where('id', $dispute->id)->lockForUpdate()->firstOrFail();
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $lockedDispute->order_id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedDispute->seller_id !== (int) $seller->id) {
                throw new RolePermissionDeniedException('Chỉ người bán của đơn hàng này mới có thể xác nhận hàng hoàn.');
            }

            if (! in_array($lockedDispute->statusValue(), [DisputeStatus::RETURNING->value, DisputeStatus::RETURN_DELIVERED->value], true)) {
                throw new InvalidStateTransitionException('Chỉ có thể xác nhận hàng hoàn khi đơn đang gửi trả hoặc đã giao hàng hoàn.');
            }

            $now = now(self::TIMEZONE);

            if ($normalized === 'CONFIRM_OK') {
                $sellerProfile = $this->lockOrCreateSellerProfile((int) $lockedOrder->seller_id);
                $note = 'Người bán xác nhận đã nhận lại hàng hoàn nguyên vẹn.';

                $this->executeRefundToBuyer(
                    lockedOrder: $lockedOrder,
                    sellerProfile: $sellerProfile,
                    actor: $seller,
                    partialAmount: null,
                    note: $note,
                    disputeStatusAfter: DisputeStatus::REFUNDED
                );

                $lockedDispute->update([
                    'status' => DisputeStatus::REFUNDED,
                    'return_delivered_at' => $lockedDispute->return_delivered_at ?? $now,
                    'admin_verdict' => 'SELLER_CONFIRMED_RETURN',
                    'resolution_note' => $note,
                    'resolved_at' => $now,
                ]);

                $this->recordEvidenceLog($lockedDispute, $seller, 'SELLER_COUNTER_PROOF', $note);

                $this->notifyUser(
                    userId: (int) $lockedOrder->buyer_id,
                    type: 'DISPUTE_REFUNDED',
                    title: "Đã hoàn tiền cho đơn hàng #{$lockedOrder->order_code}",
                    body: "Người bán đã xác nhận nhận đủ hàng hoàn cho khiếu nại #{$lockedDispute->dispute_code}. Tiền đã được hoàn lại cho bạn.",
                    dispute: $lockedDispute,
                    deepLinkRoute: "/disputes/{$lockedDispute->id}",
                    roleContext: 'BUYER',
                    sentiment: 'POSITIVE'
                );
            } else {
                $cleanReason = trim((string) ($reason ?? ''));
                if (mb_strlen($cleanReason) < 5) {
                    throw ValidationException::withMessages([
                        'reason' => 'Vui lòng nhập lý do khiếu nại ngược tối thiểu 5 ký tự.',
                    ]);
                }

                $storedVideoUrl = $this->resolveCounterVideoUrl($lockedDispute->id, $videoFile, $videoUrl, 'return_counter');
                if ($storedVideoUrl === null) {
                    throw ValidationException::withMessages([
                        'video' => 'Vui lòng đính kèm video khui hàng hoàn để làm bằng chứng khiếu nại ngược.',
                    ]);
                }

                $lockedDispute->update([
                    'status' => DisputeStatus::SELLER_DISPUTING,
                    'return_delivered_at' => $lockedDispute->return_delivered_at ?? $now,
                    'seller_counter_reason' => $cleanReason,
                    'seller_counter_video_url' => $storedVideoUrl,
                    'seller_response' => $cleanReason,
                ]);
                $lockedOrder->update(['dispute_status' => DisputeStatus::SELLER_DISPUTING]);

                DisputeEvidence::create([
                    'dispute_id' => $lockedDispute->id,
                    'uploader_id' => $seller->id,
                    'uploader_role' => 'SELLER',
                    'evidence_type' => 'SELLER_RETURN_COUNTER',
                    'file_url' => $storedVideoUrl,
                    'message_note' => "[Shop khiếu nại ngược khi nhận hàng hoàn] {$cleanReason}",
                ]);

                $this->notifyAssignedOrAdmins(
                    dispute: $lockedDispute,
                    type: 'DISPUTE_SELLER_COUNTER',
                    title: "Shop khiếu nại ngược hàng hoàn #{$lockedDispute->dispute_code}",
                    body: "Người bán đơn #{$lockedOrder->order_code} đã gửi video khui hàng hoàn và khiếu nại ngược: {$cleanReason}"
                );

                $this->notifyUser(
                    userId: (int) $lockedOrder->buyer_id,
                    type: 'DISPUTE_SELLER_COUNTER',
                    title: "Shop đã gửi khiếu nại ngược đơn #{$lockedOrder->order_code}",
                    body: "Người bán báo cáo vấn đề với kiện hàng hoàn cho khiếu nại #{$lockedDispute->dispute_code}. Sàn đang kiểm tra bằng chứng để ra phán quyết cuối.",
                    dispute: $lockedDispute,
                    deepLinkRoute: "/disputes/{$lockedDispute->id}",
                    roleContext: 'BUYER',
                    sentiment: 'WARNING'
                );
            }

            return $lockedDispute->fresh(['order', 'buyer.profile', 'seller.sellerProfile', 'evidences.uploader']);
        });
    }

    /**
     * Stage 3/4 (Seller): Submit counter-dispute after INSTANT_REFUNDED within 2-day deadline.
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     * @throws ValidationException
     */
    public function sellerSubmitCounterDispute(
        User $seller,
        Dispute $dispute,
        string $reason,
        ?UploadedFile $videoFile = null,
        ?string $videoUrl = null
    ): Dispute {
        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < 5) {
            throw ValidationException::withMessages([
                'reason' => 'Vui lòng nhập lý do khiếu nại ngược tối thiểu 5 ký tự.',
            ]);
        }

        return DB::transaction(function () use ($seller, $dispute, $cleanReason, $videoFile, $videoUrl): Dispute {
            /** @var Dispute $lockedDispute */
            $lockedDispute = Dispute::where('id', $dispute->id)->lockForUpdate()->firstOrFail();
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $lockedDispute->order_id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedDispute->seller_id !== (int) $seller->id) {
                throw new RolePermissionDeniedException('Chỉ người bán của đơn hàng này mới có thể gửi khiếu nại ngược.');
            }

            if ($lockedDispute->statusValue() !== DisputeStatus::INSTANT_REFUNDED->value) {
                throw new InvalidStateTransitionException('Chỉ có thể gửi khiếu nại ngược khi hồ sơ đang ở trạng thái Hoàn tiền ngay (INSTANT_REFUNDED).');
            }

            $now = now(self::TIMEZONE);
            if ($lockedDispute->seller_dispute_deadline_at !== null && $now->greaterThan($lockedDispute->seller_dispute_deadline_at)) {
                throw new InvalidStateTransitionException('Đã quá thời hạn 2 ngày kể từ khi hoàn tiền ngay nên không thể gửi khiếu nại ngược.');
            }

            $storedVideoUrl = $this->resolveCounterVideoUrl($lockedDispute->id, $videoFile, $videoUrl, 'packing_counter');
            if ($storedVideoUrl === null) {
                throw ValidationException::withMessages([
                    'video' => 'Vui lòng đính kèm video đóng gói hàng hóa để làm bằng chứng khiếu nại ngược.',
                ]);
            }

            $lockedDispute->update([
                'status' => DisputeStatus::SELLER_DISPUTING,
                'seller_counter_reason' => $cleanReason,
                'seller_counter_video_url' => $storedVideoUrl,
                'seller_response' => $cleanReason,
            ]);
            $lockedOrder->update(['dispute_status' => DisputeStatus::SELLER_DISPUTING]);

            DisputeEvidence::create([
                'dispute_id' => $lockedDispute->id,
                'uploader_id' => $seller->id,
                'uploader_role' => 'SELLER',
                'evidence_type' => 'SELLER_COUNTER_DISPUTE',
                'file_url' => $storedVideoUrl,
                'message_note' => "[Shop khiếu nại ngược sau hoàn tiền ngay] {$cleanReason}",
            ]);

            $this->notifyAssignedOrAdmins(
                dispute: $lockedDispute,
                type: 'DISPUTE_SELLER_COUNTER',
                title: "Shop khiếu nại ngược #{$lockedDispute->dispute_code} (Hoàn tiền ngay)",
                body: "Người bán đơn #{$lockedOrder->order_code} đã gửi video đóng gói và khiếu nại ngược: {$cleanReason}"
            );

            return $lockedDispute->fresh(['order', 'buyer.profile', 'seller.sellerProfile', 'evidences.uploader']);
        });
    }

    /**
     * Scheduled job helper: Auto-cancel WAITING_FOR_RETURN disputes past return_deadline_at (6 days).
     */
    public function expireOverdueReturns(): array
    {
        $now = now(self::TIMEZONE);

        $overdueIds = Dispute::query()
            ->where('status', DisputeStatus::WAITING_FOR_RETURN->value)
            ->whereNotNull('return_deadline_at')
            ->where('return_deadline_at', '<', $now)
            ->pluck('id')
            ->all();

        $cancelledIds = [];

        foreach ($overdueIds as $disputeId) {
            try {
                DB::transaction(function () use ($disputeId, $now, &$cancelledIds): void {
                    /** @var Dispute|null $lockedDispute */
                    $lockedDispute = Dispute::where('id', $disputeId)->lockForUpdate()->first();
                    if (! $lockedDispute || $lockedDispute->statusValue() !== DisputeStatus::WAITING_FOR_RETURN->value) {
                        return;
                    }
                    if ($lockedDispute->return_deadline_at === null || $now->lessThanOrEqualTo($lockedDispute->return_deadline_at)) {
                        return;
                    }

                    /** @var Order $lockedOrder */
                    $lockedOrder = Order::where('id', $lockedDispute->order_id)->lockForUpdate()->firstOrFail();

                    $reason = 'Tự động hủy khiếu nại do người mua quá hạn 6 ngày không gửi trả hàng.';

                    $lockedDispute->update([
                        'status' => DisputeStatus::CANCELLED,
                        'admin_verdict' => 'RETURN_EXPIRED_CANCELLED',
                        'resolution_note' => $reason,
                        'resolved_at' => $now,
                    ]);

                    $lockedOrder->update([
                        'dispute_status' => DisputeStatus::CANCELLED,
                        'escrow_frozen_at' => null,
                    ]);

                    DisputeEvidence::create([
                        'dispute_id' => $lockedDispute->id,
                        'uploader_id' => $lockedDispute->buyer_id,
                        'uploader_role' => 'SYSTEM',
                        'evidence_type' => 'SYSTEM_LOG',
                        'file_url' => null,
                        'message_note' => $reason,
                    ]);

                    $this->notifyUser(
                        userId: (int) $lockedOrder->buyer_id,
                        type: 'DISPUTE_RETURN_EXPIRED',
                        title: "Khiếu nại #{$lockedDispute->dispute_code} đã tự động hủy",
                        body: "Khiếu nại đơn hàng #{$lockedOrder->order_code} đã tự động hủy vì quá hạn 6 ngày chưa gửi hàng hoàn.",
                        dispute: $lockedDispute,
                        deepLinkRoute: "/disputes/{$lockedDispute->id}",
                        roleContext: 'BUYER',
                        sentiment: 'NEGATIVE'
                    );

                    $this->notifyUser(
                        userId: (int) $lockedOrder->seller_id,
                        type: 'DISPUTE_RETURN_EXPIRED',
                        title: "Đơn #{$lockedOrder->order_code} được bảo vệ — Khiếu nại đã tự động hủy",
                        body: "Người mua quá hạn 6 ngày không gửi hàng hoàn cho khiếu nại #{$lockedDispute->dispute_code}. Khiếu nại đã tự động hủy và mở khóa tạm giữ đơn hàng cho shop.",
                        dispute: $lockedDispute,
                        deepLinkRoute: "/disputes/{$lockedDispute->id}",
                        roleContext: 'SELLER',
                        sentiment: 'POSITIVE'
                    );

                    $cancelledIds[] = $lockedDispute->id;
                });
            } catch (\Throwable $e) {
                continue;
            }
        }

        return [
            'cancelled_count' => count($cancelledIds),
            'cancelled_dispute_ids' => $cancelledIds,
            'checked_at' => $now->toIso8601String(),
        ];
    }

    /**
     * Backward-compatible legacy verdict executor (APPROVE_BUYER_REFUND / RELEASE_TO_SELLER / PARTIAL_REFUND).
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     * @throws ValidationException
     */
    public function resolveDisputeByAdmin(
        User $admin,
        Dispute $dispute,
        string $verdict,
        ?float $partialRefundToBuyer = null,
        string $resolutionNote = ''
    ): Dispute {
        if (! $admin->isAdmin() && ! $admin->isModerator()) {
            throw new RolePermissionDeniedException('Chỉ Quản trị viên (Admin) hoặc Nhân viên kiểm duyệt (Moderator) mới có thẩm quyền xử lý khiếu nại.');
        }

        $validVerdicts = ['APPROVE_BUYER_REFUND', 'RELEASE_TO_SELLER', 'PARTIAL_REFUND'];
        if (! in_array($verdict, $validVerdicts, true)) {
            throw ValidationException::withMessages([
                'verdict' => 'Quyết định xử lý không hợp lệ. Phải là một trong: ' . implode(', ', $validVerdicts),
            ]);
        }

        return DB::transaction(function () use ($admin, $dispute, $verdict, $partialRefundToBuyer, $resolutionNote): Dispute {
            /** @var Dispute $lockedDispute */
            $lockedDispute = Dispute::where('id', $dispute->id)->lockForUpdate()->firstOrFail();
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $lockedDispute->order_id)->lockForUpdate()->firstOrFail();
            $sellerProfile = $this->lockOrCreateSellerProfile((int) $lockedOrder->seller_id);

            $disputeStatus = $lockedDispute->statusValue();
            if (in_array($disputeStatus, DisputeStatus::terminalValues(), true)) {
                throw new InvalidStateTransitionException('Khiếu nại này đã được giải quyết trước đó.');
            }

            $cleanNote = trim($resolutionNote);
            $now = now(self::TIMEZONE);

            if ($verdict === 'APPROVE_BUYER_REFUND') {
                $this->executeRefundToBuyer(
                    lockedOrder: $lockedOrder,
                    sellerProfile: $sellerProfile,
                    actor: $admin,
                    partialAmount: null,
                    note: $cleanNote ?: 'Chấp nhận Trả hàng / Hoàn tiền 100% cho người mua theo kết luận khiếu nại.',
                    disputeStatusAfter: DisputeStatus::REFUNDED
                );
                $nextDisputeStatus = DisputeStatus::REFUNDED;
            } elseif ($verdict === 'PARTIAL_REFUND') {
                $this->executeRefundToBuyer(
                    lockedOrder: $lockedOrder,
                    sellerProfile: $sellerProfile,
                    actor: $admin,
                    partialAmount: $partialRefundToBuyer,
                    note: $cleanNote ?: 'Phân xử hoàn tiền một phần.',
                    disputeStatusAfter: DisputeStatus::REFUNDED
                );
                $nextDisputeStatus = DisputeStatus::REFUNDED;
            } else {
                // RELEASE_TO_SELLER
                $escrowStatus = $lockedOrder->escrow_status instanceof EscrowStatus
                    ? $lockedOrder->escrow_status->value
                    : (string) $lockedOrder->escrow_status;
                $isAlreadyReleased = $this->isOrderAlreadyReleased($lockedOrder);

                if ($escrowStatus === EscrowStatus::HELD->value && ! $isAlreadyReleased) {
                    $lockedOrder->update([
                        'escrow_frozen_at' => null,
                        'dispute_status' => DisputeStatus::REJECTED,
                    ]);

                    $this->escrowReleaseService->releaseOrderEscrowToSeller(
                        $lockedOrder,
                        $admin,
                        $cleanNote ?: 'Từ chối khiếu nại và giải ngân tiền cho người bán.',
                        true
                    );
                } else {
                    $lockedOrder->update([
                        'order_status' => OrderStatus::COMPLETED,
                        'escrow_frozen_at' => null,
                        'dispute_status' => DisputeStatus::REJECTED,
                        'completed_at' => $lockedOrder->completed_at ?? $now,
                    ]);
                }
                $nextDisputeStatus = DisputeStatus::REJECTED;
            }

            $lockedDispute->update([
                'status' => $nextDisputeStatus,
                'admin_verdict' => $verdict,
                'partial_refund_to_buyer' => $verdict === 'PARTIAL_REFUND' ? $partialRefundToBuyer : null,
                'resolution_note' => $cleanNote,
                'resolved_by_admin_id' => $admin->id,
                'resolved_at' => $now,
            ]);

            $this->auditLogService->record(
                $admin,
                'DISPUTE_RESOLVED',
                'disputes',
                $lockedDispute->id,
                $cleanNote,
                ['status' => $disputeStatus],
                [
                    'status' => $nextDisputeStatus->value,
                    'verdict' => $verdict,
                    'partial_refund_to_buyer' => $partialRefundToBuyer,
                ]
            );

            [$buyerTitle, $buyerBody, $buyerSentiment, $sellerTitle, $sellerBody, $sellerSentiment] = match ($verdict) {
                'APPROVE_BUYER_REFUND' => [
                    'Yêu cầu Trả hàng / Hoàn tiền đã được chấp nhận',
                    "Yêu cầu Trả hàng / Hoàn tiền cho đơn hàng #{$lockedOrder->order_code} đã được chấp nhận hoàn tiền. Kết luận: {$cleanNote}",
                    'POSITIVE',
                    'Khiếu nại đơn hàng đã được chấp nhận hoàn tiền',
                    "Khiếu nại đơn hàng #{$lockedOrder->order_code} đã được chấp nhận hoàn tiền cho người mua. Kết luận: {$cleanNote}",
                    'NEGATIVE',
                ],
                'RELEASE_TO_SELLER' => [
                    'Yêu cầu Trả hàng / Hoàn tiền đã bị từ chối',
                    "Yêu cầu khiếu nại cho đơn hàng #{$lockedOrder->order_code} đã bị từ chối và đơn hàng giữ nguyên trạng thái hoàn tất. Kết luận: {$cleanNote}",
                    'NEGATIVE',
                    "Đơn #{$lockedOrder->order_code} được bảo vệ — Khiếu nại bị từ chối",
                    "Khiếu nại của người mua cho đơn hàng #{$lockedOrder->order_code} đã bị từ chối. Đơn hàng được giữ nguyên trạng thái hoàn tất cho shop. Kết luận: {$cleanNote}",
                    'POSITIVE',
                ],
                default => [
                    'Khiếu nại đã có kết quả xử lý',
                    "Khiếu nại đơn hàng #{$lockedOrder->order_code} đã được giải quyết (hoàn một phần). Kết luận: {$cleanNote}",
                    'POSITIVE',
                    'Khiếu nại đã có kết quả xử lý',
                    "Khiếu nại đơn hàng #{$lockedOrder->order_code} đã được giải quyết (hoàn một phần cho người mua). Kết luận: {$cleanNote}",
                    'NEGATIVE',
                ],
            };

            $this->notifyUser(
                userId: (int) $lockedOrder->buyer_id,
                type: 'DISPUTE_RESOLVED',
                title: $buyerTitle,
                body: $buyerBody,
                dispute: $lockedDispute,
                deepLinkRoute: "/disputes/{$lockedDispute->id}",
                roleContext: 'BUYER',
                sentiment: $buyerSentiment
            );
            $this->notifyUser(
                userId: (int) $lockedOrder->seller_id,
                type: 'DISPUTE_RESOLVED',
                title: $sellerTitle,
                body: $sellerBody,
                dispute: $lockedDispute,
                deepLinkRoute: "/disputes/{$lockedDispute->id}",
                roleContext: 'SELLER',
                sentiment: $sellerSentiment
            );

            return $lockedDispute->fresh(['order', 'buyer.profile', 'seller.sellerProfile', 'evidences.uploader', 'resolvedByAdmin']);
        });
    }

    /**
     * Core atomic refund engine preserving Shopee-style in-escrow & post-release seller wallet clawback (negative balance allowed).
     * Idempotent: will not create duplicate FULL_REFUND / PARTIAL_REFUND rows if order was already refunded.
     */
    protected function executeRefundToBuyer(
        Order $lockedOrder,
        SellerProfile $sellerProfile,
        ?User $actor,
        ?float $partialAmount,
        string $note,
        DisputeStatus $disputeStatusAfter
    ): void {
        $existingRefundTx = EscrowTransaction::query()
            ->where('order_id', $lockedOrder->id)
            ->whereRaw("UPPER(CAST(transaction_type AS TEXT)) IN ('FULL_REFUND', 'PARTIAL_REFUND', 'REFUND')")
            ->exists();

        if ($existingRefundTx) {
            $lockedOrder->update([
                'dispute_status' => $disputeStatusAfter,
                'escrow_frozen_at' => null,
            ]);

            return;
        }

        $escrowStatus = $lockedOrder->escrow_status instanceof EscrowStatus
            ? $lockedOrder->escrow_status->value
            : (string) $lockedOrder->escrow_status;

        $paidPayment = Payment::where('order_id', $lockedOrder->id)
            ->where('status', PaymentStatus::PAID)
            ->first();

        $creditedWalletTx = WalletTransaction::query()
            ->where('order_id', $lockedOrder->id)
            ->where('entry_type', 'CREDIT')
            ->orderByDesc('id')
            ->first();

        $isAlreadyReleased = ($escrowStatus === EscrowStatus::RELEASED->value)
            || ($creditedWalletTx !== null)
            || EscrowTransaction::query()
                ->where('order_id', $lockedOrder->id)
                ->where('transaction_type', 'RELEASE')
                ->exists();

        $orderSellerProceeds = round(
            (float) ($creditedWalletTx
                ? abs((float) $creditedWalletTx->amount)
                : ((float) $lockedOrder->seller_net_amount > 0
                    ? $lockedOrder->seller_net_amount
                    : $lockedOrder->item_subtotal)),
            2
        );

        $actorRoleTag = $actor
            ? ($actor->isAdmin() ? 'ADMIN' : ($actor->isModerator() ? 'MODERATOR' : ((int) $actor->id === (int) $lockedOrder->seller_id ? 'SELLER' : 'BUYER')))
            : 'SYSTEM';

        $now = now(self::TIMEZONE);
        $cleanNote = trim($note);

        if ($partialAmount === null) {
            // FULL REFUND
            $escrowRefundNote = $isAlreadyReleased
                ? ('Hoàn tiền khiếu nại sau giải ngân cho người mua' . ($cleanNote !== '' ? " — {$cleanNote}" : ''))
                : ($cleanNote ?: 'Hoàn tiền 100% cho người mua theo kết luận khiếu nại.');

            $escrowRefundTx = EscrowTransaction::create([
                'transaction_code' => 'ESC-REF-' . strtoupper(Str::random(10)),
                'order_id' => $lockedOrder->id,
                'payment_id' => $paidPayment?->id,
                'buyer_id' => $lockedOrder->buyer_id,
                'seller_id' => $lockedOrder->seller_id,
                'transaction_type' => 'FULL_REFUND',
                'gross_amount' => $lockedOrder->total_amount,
                'item_subtotal_amount' => $lockedOrder->item_subtotal,
                'buyer_protection_fee_amount' => $lockedOrder->buyer_protection_fee,
                'seller_released_amount' => 0.00,
                'buyer_refunded_amount' => $lockedOrder->total_amount,
                'platform_fee_retained' => 0.00,
                'triggered_by_user_id' => $actor?->id,
                'note' => $escrowRefundNote,
            ]);

            $profileUpdates = [
                'dispute_lost_count' => (int) $sellerProfile->dispute_lost_count + 1,
            ];

            if ($isAlreadyReleased) {
                $balanceBefore = $this->escrowReleaseService->calculateSellerAvailableBalance((int) $lockedOrder->seller_id);
                $balanceAfter = round($balanceBefore - $orderSellerProceeds, 2);

                WalletTransaction::create([
                    'wallet_tx_code' => 'WTX-' . $now->format('Y') . '-' . strtoupper(Str::random(8)),
                    'seller_id' => $lockedOrder->seller_id,
                    'order_id' => $lockedOrder->id,
                    'escrow_transaction_id' => $escrowRefundTx->id,
                    'entry_type' => 'DISPUTE_CLAWBACK',
                    'status' => 'COMPLETED',
                    'amount' => -$orderSellerProceeds,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $balanceAfter,
                    'description' => "Khấu trừ hoàn tiền khiếu nại đơn #{$lockedOrder->order_code}",
                ]);

                $profileUpdates['wallet_balance'] = $balanceAfter;
            } elseif ($escrowStatus === EscrowStatus::HELD->value) {
                $profileUpdates['escrow_held_balance'] = max(
                    0.00,
                    round((float) $sellerProfile->escrow_held_balance - (float) $lockedOrder->item_subtotal, 2)
                );
            }

            $sellerProfile->update($profileUpdates);

            $lockedOrder->update([
                'order_status' => OrderStatus::REFUNDED,
                'payment_status' => PaymentStatus::REFUNDED,
                'escrow_status' => EscrowStatus::REFUNDED,
                'dispute_status' => $disputeStatusAfter,
                'escrow_frozen_at' => null,
                'cancelled_by_role' => $actorRoleTag,
                'cancel_reason' => $cleanNote,
                'cancelled_at' => $lockedOrder->cancelled_at ?? $now,
            ]);

            return;
        }

        // PARTIAL REFUND
        $itemSubtotal = (float) $lockedOrder->item_subtotal;
        if ($partialAmount <= 0 || $partialAmount >= $itemSubtotal) {
            throw ValidationException::withMessages([
                'partial_refund_to_buyer' => 'Số tiền hoàn một phần phải lớn hơn 0 và nhỏ hơn tổng tiền hàng ' . number_format($itemSubtotal, 0, ',', '.') . 'đ.',
            ]);
        }

        if (! $isAlreadyReleased && $escrowStatus !== EscrowStatus::HELD->value) {
            throw new InvalidStateTransitionException('Hoàn tiền một phần chỉ áp dụng khi tiền Escrow đang tạm giữ (HELD) hoặc đã giải ngân cho người bán.');
        }

        $refundAmount = round($partialAmount, 2);

        if ($isAlreadyReleased) {
            $escrowTx = EscrowTransaction::create([
                'transaction_code' => 'ESC-REF-' . strtoupper(Str::random(10)),
                'order_id' => $lockedOrder->id,
                'payment_id' => $paidPayment?->id,
                'buyer_id' => $lockedOrder->buyer_id,
                'seller_id' => $lockedOrder->seller_id,
                'transaction_type' => 'PARTIAL_REFUND',
                'gross_amount' => $lockedOrder->total_amount,
                'item_subtotal_amount' => $lockedOrder->item_subtotal,
                'buyer_protection_fee_amount' => $lockedOrder->buyer_protection_fee,
                'seller_released_amount' => 0.00,
                'buyer_refunded_amount' => $refundAmount,
                'platform_fee_retained' => 0.00,
                'triggered_by_user_id' => $actor?->id,
                'note' => 'Hoàn tiền khiếu nại sau giải ngân cho người mua' . ($cleanNote !== '' ? " — {$cleanNote}" : ''),
            ]);

            $balanceBefore = $this->escrowReleaseService->calculateSellerAvailableBalance((int) $lockedOrder->seller_id);
            $balanceAfter = round($balanceBefore - $refundAmount, 2);

            WalletTransaction::create([
                'wallet_tx_code' => 'WTX-' . $now->format('Y') . '-' . strtoupper(Str::random(8)),
                'seller_id' => $lockedOrder->seller_id,
                'order_id' => $lockedOrder->id,
                'escrow_transaction_id' => $escrowTx->id,
                'entry_type' => 'DISPUTE_CLAWBACK',
                'status' => 'COMPLETED',
                'amount' => -$refundAmount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'description' => "Khấu trừ hoàn tiền khiếu nại đơn #{$lockedOrder->order_code}",
            ]);

            $sellerProfile->update([
                'wallet_balance' => $balanceAfter,
                'dispute_lost_count' => (int) $sellerProfile->dispute_lost_count + 1,
            ]);

            $lockedOrder->update([
                'order_status' => OrderStatus::COMPLETED,
                'escrow_status' => EscrowStatus::PARTIALLY_REFUNDED,
                'dispute_status' => $disputeStatusAfter,
                'escrow_frozen_at' => null,
                'completed_at' => $lockedOrder->completed_at ?? $now,
            ]);
        } else {
            $sellerReleased = round($itemSubtotal - $refundAmount, 2);

            $escrowTx = EscrowTransaction::create([
                'transaction_code' => 'ESC-REF-' . strtoupper(Str::random(10)),
                'order_id' => $lockedOrder->id,
                'payment_id' => $paidPayment?->id,
                'buyer_id' => $lockedOrder->buyer_id,
                'seller_id' => $lockedOrder->seller_id,
                'transaction_type' => 'PARTIAL_REFUND',
                'gross_amount' => $lockedOrder->total_amount,
                'item_subtotal_amount' => $lockedOrder->item_subtotal,
                'buyer_protection_fee_amount' => $lockedOrder->buyer_protection_fee,
                'seller_released_amount' => $sellerReleased,
                'buyer_refunded_amount' => $refundAmount,
                'platform_fee_retained' => $lockedOrder->buyer_protection_fee,
                'triggered_by_user_id' => $actor?->id,
                'note' => $cleanNote ?: 'Phân xử hoàn tiền một phần.',
            ]);

            $balanceBefore = $this->escrowReleaseService->calculateSellerAvailableBalance((int) $lockedOrder->seller_id);
            $balanceAfter = round($balanceBefore + $sellerReleased, 2);

            WalletTransaction::create([
                'wallet_tx_code' => 'WTX-' . $now->format('Y') . '-' . strtoupper(Str::random(8)),
                'seller_id' => $lockedOrder->seller_id,
                'order_id' => $lockedOrder->id,
                'escrow_transaction_id' => $escrowTx->id,
                'entry_type' => 'CREDIT',
                'status' => 'COMPLETED',
                'amount' => $sellerReleased,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'description' => 'Giải ngân phần tiền hàng sau khi hòa giải khiếu nại đơn ' . $lockedOrder->order_code,
            ]);

            $sellerProfile->update([
                'wallet_balance' => $balanceAfter,
                'escrow_held_balance' => max(0.00, round((float) $sellerProfile->escrow_held_balance - $itemSubtotal, 2)),
                'completed_orders_count' => (int) $sellerProfile->completed_orders_count + 1,
            ]);

            $lockedOrder->update([
                'order_status' => OrderStatus::COMPLETED,
                'escrow_status' => EscrowStatus::PARTIALLY_REFUNDED,
                'dispute_status' => $disputeStatusAfter,
                'escrow_frozen_at' => null,
                'completed_at' => $lockedOrder->completed_at ?? $now,
            ]);
        }
    }

    protected function lockOrCreateSellerProfile(int $sellerId): SellerProfile
    {
        $profile = SellerProfile::where('user_id', $sellerId)->lockForUpdate()->first();
        if (! $profile) {
            SellerProfile::firstOrCreate(['user_id' => $sellerId]);
            $profile = SellerProfile::where('user_id', $sellerId)->lockForUpdate()->firstOrFail();
        }

        return $profile;
    }

    protected function isOrderAlreadyReleased(Order $order): bool
    {
        $escrowStatus = $order->escrow_status instanceof EscrowStatus
            ? $order->escrow_status->value
            : (string) $order->escrow_status;

        if ($escrowStatus === EscrowStatus::RELEASED->value) {
            return true;
        }

        if (WalletTransaction::where('order_id', $order->id)->where('entry_type', 'CREDIT')->exists()) {
            return true;
        }

        return EscrowTransaction::where('order_id', $order->id)
            ->where('transaction_type', 'RELEASE')
            ->exists();
    }

    protected function storeDisputeUploadedFile(int $disputeId, UploadedFile $file, string $prefix, bool $videoOnly): string
    {
        $allowedVideo = ['mp4', 'mov', 'webm', 'm4v'];
        $allowedGeneral = ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'mp4', 'mov', 'webm', 'm4v'];

        $rawExt = strtolower((string) $file->getClientOriginalExtension());
        if ($rawExt === '') {
            $rawExt = strtolower((string) ($file->guessExtension() ?: ''));
        }

        $safeExt = $videoOnly
            ? (in_array($rawExt, $allowedVideo, true) ? $rawExt : 'mp4')
            : (in_array($rawExt, $allowedGeneral, true) ? $rawExt : 'jpg');

        $fileName = $prefix . '_' . Str::random(12) . '.' . $safeExt;
        $path = $file->storeAs("disputes/{$disputeId}", $fileName, 'public');
        $cleanPath = ltrim((string) preg_replace('#^/?(storage/)+#i', '', ltrim((string) $path, '/')), '/');

        return '/storage/' . $cleanPath;
    }

    protected function resolveCounterVideoUrl(
        int $disputeId,
        ?UploadedFile $videoFile,
        ?string $videoUrl,
        string $prefix
    ): ?string {
        if ($videoFile instanceof UploadedFile) {
            return $this->storeDisputeUploadedFile($disputeId, $videoFile, $prefix, true);
        }

        if ($videoUrl !== null && trim($videoUrl) !== '') {
            return $this->sanitizeMediaUrl($videoUrl);
        }

        return null;
    }

    protected function sanitizeMediaUrl(string $rawUrl): ?string
    {
        $clean = trim($rawUrl);
        if ($clean === '') {
            return null;
        }

        if (preg_match('#^/?(storage/)+#i', $clean)) {
            $relative = ltrim((string) preg_replace('#^/?(storage/)+#i', '', $clean), '/');

            return $relative !== '' ? '/storage/' . $relative : null;
        }

        if (preg_match('#^/?api/v1/media/#i', $clean)) {
            return '/' . ltrim($clean, '/');
        }

        if (preg_match('#^https?://#i', $clean) && filter_var($clean, FILTER_VALIDATE_URL)) {
            return preg_replace('#(/storage)+/#i', '/storage/', $clean) ?: $clean;
        }

        return null;
    }

    protected function isVideoUrl(string $url): bool
    {
        return (bool) preg_match('/\.(mp4|mov|webm|m4v)(\?|$)/i', $url);
    }

    protected function recordEvidenceLog(Dispute $dispute, User $actor, string $evidenceType, string $note): void
    {
        $role = match (true) {
            $actor->isAdmin() => 'ADMIN',
            $actor->isModerator() => 'MODERATOR',
            $actor->isSupport() => 'SUPPORT',
            (int) $actor->id === (int) $dispute->seller_id => 'SELLER',
            default => 'BUYER',
        };

        DisputeEvidence::create([
            'dispute_id' => $dispute->id,
            'uploader_id' => $actor->id,
            'uploader_role' => $role,
            'evidence_type' => $evidenceType,
            'file_url' => null,
            'message_note' => $note,
        ]);
    }

    protected function notifyUser(
        int $userId,
        string $type,
        string $title,
        string $body,
        Dispute $dispute,
        string $deepLinkRoute,
        array $extraData = [],
        ?string $roleContext = null,
        ?string $sentiment = null
    ): void {
        $resolvedRoleContext = $roleContext ?? ($extraData['role_context'] ?? null);
        if ($resolvedRoleContext === null) {
            if ($userId === (int) $dispute->buyer_id) {
                $resolvedRoleContext = 'BUYER';
            } elseif ($userId === (int) $dispute->seller_id) {
                $resolvedRoleContext = 'SELLER';
            }
        }

        $resolvedSentiment = $sentiment ?? ($extraData['sentiment'] ?? null);

        $dataPayload = array_merge([
            'order_id' => (int) $dispute->order_id,
            'dispute_id' => (int) $dispute->id,
            'dispute_code' => (string) $dispute->dispute_code,
            'status' => $dispute->statusValue(),
        ], $extraData);

        if ($resolvedRoleContext !== null && trim((string) $resolvedRoleContext) !== '') {
            $dataPayload['role_context'] = strtoupper(trim((string) $resolvedRoleContext));
        }

        if ($resolvedSentiment !== null && trim((string) $resolvedSentiment) !== '') {
            $dataPayload['sentiment'] = strtoupper(trim((string) $resolvedSentiment));
        }

        Notification::create([
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'target_type' => 'disputes',
            'target_id' => $dispute->id,
            'deep_link_route' => $deepLinkRoute,
            'data' => $dataPayload,
            'is_read' => false,
        ]);
    }

    protected function notifyAssignedOrAdmins(Dispute $dispute, string $type, string $title, string $body): void
    {
        $recipientIds = [];
        if ($dispute->assigned_support_id) {
            $recipientIds[] = (int) $dispute->assigned_support_id;
        }

        $adminIds = User::query()
            ->where('status', UserStatus::ACTIVE)
            ->whereIn('role', [UserRole::ADMIN, UserRole::MODERATOR])
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $recipientIds = array_values(array_unique(array_merge($recipientIds, $adminIds)));

        foreach ($recipientIds as $staffId) {
            $this->notifyUser(
                userId: $staffId,
                type: $type,
                title: $title,
                body: $body,
                dispute: $dispute,
                deepLinkRoute: "/admin/disputes/{$dispute->id}",
                roleContext: 'STAFF',
                sentiment: 'WARNING'
            );
        }
    }

    /**
     * Resolve the assignee foreign key column present on the disputes table.
     */
    protected function resolveDisputeAssigneeColumn(): ?string
    {
        if (! Schema::hasTable('disputes')) {
            return null;
        }

        $columns = Schema::getColumnListing('disputes');
        foreach (['assigned_support_id', 'assigned_to', 'assigned_admin_id'] as $candidate) {
            if (in_array($candidate, $columns, true)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Pick the active MODERATOR/SUPPORT staff member with the fewest active disputes.
     */
    protected function resolveLeastLoadedStaffId(?string $assigneeColumn): ?int
    {
        if ($assigneeColumn === null) {
            return null;
        }

        $staffIds = User::query()
            ->where('status', UserStatus::ACTIVE)
            ->whereIn('role', [UserRole::MODERATOR, UserRole::SUPPORT])
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if (empty($staffIds)) {
            return null;
        }

        $activeLoadMap = DB::table('disputes')
            ->selectRaw("{$assigneeColumn} as staff_id, COUNT(*) as active_count")
            ->whereIn($assigneeColumn, $staffIds)
            ->whereNotIn('status', DisputeStatus::terminalValues())
            ->groupBy($assigneeColumn)
            ->pluck('active_count', 'staff_id')
            ->all();

        $selectedStaffId = null;
        $minCount = PHP_INT_MAX;

        foreach ($staffIds as $staffId) {
            $count = (int) ($activeLoadMap[$staffId] ?? 0);
            if ($count < $minCount) {
                $minCount = $count;
                $selectedStaffId = $staffId;
            }
        }

        return $selectedStaffId;
    }
}
