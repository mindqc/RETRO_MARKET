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
    public function __construct(
        protected EscrowReleaseService $escrowReleaseService,
        protected AuditLogService $auditLogService
    ) {}

    /**
     * Buyer opens a formal dispute on an order (DEC-03 / OF-08 / BR-DP-01).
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

            if ($lockedOrder->buyer_id !== $buyer->id) {
                throw new RolePermissionDeniedException('Bạn không có quyền mở khiếu nại cho đơn hàng này.');
            }

            if ($lockedOrder->created_at !== null) {
                $deadlineAt = Carbon::parse($lockedOrder->created_at)
                    ->copy()
                    ->setTimezone('Asia/Ho_Chi_Minh')
                    ->addDays(15);

                if (now('Asia/Ho_Chi_Minh')->greaterThan($deadlineAt)) {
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
                $videoExt = strtolower($videoFile->getClientOriginalExtension());
                if (! in_array($videoExt, ['mp4', 'mov', 'webm', 'm4v'], true)) {
                    $videoExt = 'mp4';
                }
                $videoFileName = 'unbox_' . Str::random(12) . '.' . $videoExt;
                $videoPath = $videoFile->storeAs("disputes/{$dispute->id}", $videoFileName, 'public');
                $storedVideoUrl = Storage::url($videoPath);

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
                        $ext = strtolower($file->getClientOriginalExtension());
                        $safeExt = $ext !== '' ? $ext : ($file->guessExtension() ?: 'jpg');
                        $fileName = 'proof_' . Str::random(12) . '.' . $safeExt;
                        $path = $file->storeAs("disputes/{$dispute->id}", $fileName, 'public');
                        $fileUrl = Storage::url($path);

                        if ($storedVideoUrl === null && in_array($safeExt, ['mp4', 'mov', 'webm', 'm4v'], true)) {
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
                    $cleanUrl = trim((string) $url);
                    if ($cleanUrl === '') {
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
            if ($escrowStatus === 'HELD') {
                $orderUpdates['escrow_frozen_at'] = now();
            }
            $lockedOrder->update($orderUpdates);

            // Send notification to Seller
            Notification::create([
                'user_id' => $lockedOrder->seller_id,
                'type' => 'DISPUTE_OPENED',
                'title' => 'Đơn hàng có yêu cầu Trả hàng / Hoàn tiền mới',
                'body' => "Người mua đã gửi yêu cầu trả hàng / khiếu nại cho đơn hàng #{$lockedOrder->order_code}. Vui lòng kiểm tra và phản hồi.",
                'target_type' => 'disputes',
                'target_id' => $dispute->id,
                'deep_link_route' => "/seller/disputes/{$dispute->id}",
                'is_read' => false,
            ]);

            return $dispute->fresh(['order', 'buyer.profile', 'seller.sellerProfile', 'evidences']);
        });
    }

    /**
     * Submit additional counter-evidence or response note from Buyer, Seller, or Support (SF-11 / PERM-CM-08).
     *
     * @throws RolePermissionDeniedException
     * @throws InvalidStateTransitionException
     */
    public function submitEvidenceOrResponse(
        User $actor,
        Dispute $dispute,
        array $data,
        ?UploadedFile $file = null
    ): DisputeEvidence {
        return DB::transaction(function () use ($actor, $dispute, $data, $file) {
            /** @var Dispute $lockedDispute */
            $lockedDispute = Dispute::where('id', $dispute->id)->lockForUpdate()->firstOrFail();

            $isBuyer = ($actor->id === $lockedDispute->buyer_id);
            $isSeller = ($actor->id === $lockedDispute->seller_id);
            $isSupport = $actor->isSupport();
            $isAdmin = $actor->isAdmin();

            if (!$isBuyer && !$isSeller && !$isSupport && !$isAdmin) {
                throw new RolePermissionDeniedException('Bạn không có quyền tham gia vào phiên khiếu nại này.');
            }

            $currentStatus = $lockedDispute->status instanceof DisputeStatus
                ? $lockedDispute->status->value
                : (string) $lockedDispute->status;

            if ($currentStatus === 'RESOLVED') {
                throw new InvalidStateTransitionException('Khiếu nại này đã được phân xử xong (RESOLVED), không thể nộp thêm bằng chứng.');
            }

            $uploaderRole = 'BUYER';
            $evidenceType = 'BUYER_PROOF';
            $messageNote = trim($data['message_note'] ?? $data['description'] ?? '');

            if ($isSeller) {
                $uploaderRole = 'SELLER';
                $evidenceType = 'SELLER_COUNTER_PROOF';
                $lockedDispute->seller_response = $messageNote;
                // If it was waiting for info, return to OPEN
                if ($currentStatus === 'NEED_MORE_INFO') {
                    $lockedDispute->status = DisputeStatus::OPEN;
                }
                $lockedDispute->save();
            } elseif ($isSupport || $isAdmin) {
                $uploaderRole = $isAdmin ? 'ADMIN' : 'SUPPORT';
                $evidenceType = 'STAFF_REQUEST_NOTE';
                $lockedDispute->status = DisputeStatus::NEED_MORE_INFO;
                $lockedDispute->assigned_support_id = $actor->id;
                $lockedDispute->save();
            } else { // Buyer
                $uploaderRole = 'BUYER';
                $evidenceType = 'BUYER_PROOF';
                if ($currentStatus === 'NEED_MORE_INFO') {
                    $lockedDispute->status = DisputeStatus::OPEN;
                    $lockedDispute->save();
                }
            }

            $fileUrl = null;
            if ($file) {
                $path = $file->store("disputes/{$lockedDispute->id}", 'public');
                $fileUrl = Storage::url($path);
            } elseif (!empty($data['file_url'])) {
                $fileUrl = trim($data['file_url']);
            }

            return DisputeEvidence::create([
                'dispute_id' => $lockedDispute->id,
                'uploader_id' => $actor->id,
                'uploader_role' => $uploaderRole,
                'evidence_type' => $evidenceType,
                'file_url' => $fileUrl,
                'message_note' => $messageNote ?: 'Bổ sung tài liệu chứng minh cho phiên khiếu nại.',
            ]);
        });
    }

    /**
     * Supreme Administrator executes financial verdict on a dispute (PERM-CM-09 / DEC-07 / BR-FN-06).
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
        // Allow both Admin and Moderator to resolve Return/Refund disputes
        if (! $admin->isAdmin() && ! $admin->isModerator()) {
            throw new RolePermissionDeniedException('Chỉ Quản trị viên (Admin) hoặc Nhân viên kiểm duyệt (Moderator) mới có thẩm quyền xử lý khiếu nại.');
        }

        $validVerdicts = ['APPROVE_BUYER_REFUND', 'RELEASE_TO_SELLER', 'PARTIAL_REFUND'];
        if (! in_array($verdict, $validVerdicts, true)) {
            throw ValidationException::withMessages([
                'verdict' => 'Quyết định xử lý không hợp lệ. Phải là một trong: ' . implode(', ', $validVerdicts),
            ]);
        }

        return DB::transaction(function () use ($admin, $dispute, $verdict, $partialRefundToBuyer, $resolutionNote) {
            /** @var Dispute $lockedDispute */
            $lockedDispute = Dispute::where('id', $dispute->id)->lockForUpdate()->firstOrFail();

            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $lockedDispute->order_id)->lockForUpdate()->firstOrFail();

            /** @var SellerProfile|null $sellerProfile */
            $sellerProfile = SellerProfile::where('user_id', $lockedOrder->seller_id)->lockForUpdate()->first();

            $disputeStatus = $lockedDispute->status instanceof DisputeStatus
                ? $lockedDispute->status->value
                : (string) $lockedDispute->status;

            $escrowStatus = $lockedOrder->escrow_status instanceof EscrowStatus
                ? $lockedOrder->escrow_status->value
                : (string) $lockedOrder->escrow_status;

            if ($disputeStatus === 'RESOLVED') {
                throw new InvalidStateTransitionException('Khiếu nại này đã được giải quyết trước đó.');
            }

            $cleanNote = trim($resolutionNote);
            $paidPayment = Payment::where('order_id', $lockedOrder->id)
                ->where('status', PaymentStatus::PAID)
                ->first();

            $actorRoleTag = $admin->isAdmin() ? 'ADMIN' : 'MODERATOR';

            if (! $sellerProfile) {
                SellerProfile::firstOrCreate(['user_id' => $lockedOrder->seller_id]);
                $sellerProfile = SellerProfile::where('user_id', $lockedOrder->seller_id)->lockForUpdate()->first();
            }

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

            // 1. Quyết định 1: APPROVE_BUYER_REFUND (Chấp nhận Trả hàng / Hoàn tiền 100%)
            if ($verdict === 'APPROVE_BUYER_REFUND') {
                $escrowRefundNote = $isAlreadyReleased
                    ? ('Hoàn tiền khiếu nại sau giải ngân cho người mua' . ($cleanNote !== '' ? " — {$cleanNote}" : ''))
                    : ($cleanNote ?: 'Chấp nhận Trả hàng / Hoàn tiền 100% cho người mua theo kết luận khiếu nại.');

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
                    'triggered_by_user_id' => $admin->id,
                    'note' => $escrowRefundNote,
                ]);

                if ($sellerProfile) {
                    $profileUpdates = [
                        'dispute_lost_count' => (int) $sellerProfile->dispute_lost_count + 1,
                    ];

                    if ($isAlreadyReleased) {
                        // Post-release Clawback: deduct directly from seller's available wallet balance (negative balance allowed)
                        $clawbackAmount = $orderSellerProceeds;
                        $balanceBefore = $this->escrowReleaseService->calculateSellerAvailableBalance((int) $lockedOrder->seller_id);
                        $balanceAfter = round($balanceBefore - $clawbackAmount, 2);

                        WalletTransaction::create([
                            'wallet_tx_code' => 'WTX-' . date('Y') . '-' . strtoupper(Str::random(8)),
                            'seller_id' => $lockedOrder->seller_id,
                            'order_id' => $lockedOrder->id,
                            'escrow_transaction_id' => $escrowRefundTx->id,
                            'entry_type' => 'DISPUTE_CLAWBACK',
                            'status' => 'COMPLETED',
                            'amount' => -$clawbackAmount,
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
                }

                $lockedOrder->update([
                    'order_status' => OrderStatus::REFUNDED,
                    'payment_status' => PaymentStatus::REFUNDED,
                    'escrow_status' => EscrowStatus::REFUNDED,
                    'dispute_status' => DisputeStatus::RESOLVED,
                    'escrow_frozen_at' => null,
                    'cancelled_by_role' => $actorRoleTag,
                    'cancel_reason' => $cleanNote,
                    'cancelled_at' => $lockedOrder->cancelled_at ?? now(),
                ]);
            }

            // 2. Quyết định 2: RELEASE_TO_SELLER (Từ chối khiếu nại — giữ nguyên đơn hoàn tất cho người bán)
            if ($verdict === 'RELEASE_TO_SELLER') {
                if ($escrowStatus === EscrowStatus::HELD->value && ! $isAlreadyReleased) {
                    $lockedOrder->update([
                        'escrow_frozen_at' => null,
                        'dispute_status' => DisputeStatus::RESOLVED,
                    ]);

                    $this->escrowReleaseService->releaseOrderEscrowToSeller(
                        $lockedOrder,
                        $admin,
                        $cleanNote ?: 'Từ chối khiếu nại và giải ngân tiền cho người bán.',
                        true
                    );
                } else {
                    // Order was already COMPLETED (escrow already RELEASED or COD) — keep completed for seller
                    $lockedOrder->update([
                        'order_status' => OrderStatus::COMPLETED,
                        'escrow_frozen_at' => null,
                        'dispute_status' => DisputeStatus::RESOLVED,
                        'completed_at' => $lockedOrder->completed_at ?? now(),
                    ]);
                }
            }

            // 3. Quyết định 3: PARTIAL_REFUND (Hoàn tiền một phần — hỗ trợ cả đang giữ Escrow lẫn sau khi đã giải ngân)
            if ($verdict === 'PARTIAL_REFUND') {
                if (! $sellerProfile || (! $isAlreadyReleased && $escrowStatus !== EscrowStatus::HELD->value)) {
                    throw new InvalidStateTransitionException('Hoàn tiền một phần chỉ áp dụng khi tiền Escrow đang tạm giữ (HELD) hoặc đã giải ngân cho người bán.');
                }

                $itemSubtotal = (float) $lockedOrder->item_subtotal;
                if ($partialRefundToBuyer === null || $partialRefundToBuyer <= 0 || $partialRefundToBuyer >= $itemSubtotal) {
                    throw ValidationException::withMessages([
                        'partial_refund_to_buyer' => 'Số tiền hoàn một phần phải lớn hơn 0 và nhỏ hơn tổng tiền hàng ' . number_format($itemSubtotal, 0, ',', '.') . 'đ.',
                    ]);
                }

                $refundAmount = round((float) $partialRefundToBuyer, 2);

                if ($isAlreadyReleased) {
                    // Post-release Partial Refund: record ESC-REF-... & clawback refundAmount from seller wallet (negative balance allowed)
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
                        'triggered_by_user_id' => $admin->id,
                        'note' => 'Hoàn tiền khiếu nại sau giải ngân cho người mua' . ($cleanNote !== '' ? " — {$cleanNote}" : ''),
                    ]);

                    $balanceBefore = $this->escrowReleaseService->calculateSellerAvailableBalance((int) $lockedOrder->seller_id);
                    $balanceAfter = round($balanceBefore - $refundAmount, 2);

                    WalletTransaction::create([
                        'wallet_tx_code' => 'WTX-' . date('Y') . '-' . strtoupper(Str::random(8)),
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
                        'dispute_status' => DisputeStatus::RESOLVED,
                        'escrow_frozen_at' => null,
                        'completed_at' => $lockedOrder->completed_at ?? now(),
                    ]);
                } else {
                    // In-Escrow Partial Refund: split held funds directly from Escrow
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
                        'triggered_by_user_id' => $admin->id,
                        'note' => $cleanNote ?: 'Phân xử hoàn tiền một phần.',
                    ]);

                    $balanceBefore = $this->escrowReleaseService->calculateSellerAvailableBalance((int) $lockedOrder->seller_id);
                    $balanceAfter = round($balanceBefore + $sellerReleased, 2);

                    WalletTransaction::create([
                        'wallet_tx_code' => 'WTX-' . date('Y') . '-' . strtoupper(Str::random(8)),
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
                        'escrow_held_balance' => max(0.00, round((float) $sellerProfile->escrow_held_balance - (float) $lockedOrder->item_subtotal, 2)),
                        'completed_orders_count' => (int) $sellerProfile->completed_orders_count + 1,
                    ]);

                    $lockedOrder->update([
                        'order_status' => OrderStatus::COMPLETED,
                        'escrow_status' => EscrowStatus::PARTIALLY_REFUNDED,
                        'dispute_status' => DisputeStatus::RESOLVED,
                        'escrow_frozen_at' => null,
                        'completed_at' => $lockedOrder->completed_at ?? now(),
                    ]);
                }
            }

            // Update Dispute record
            $lockedDispute->update([
                'status' => DisputeStatus::RESOLVED,
                'admin_verdict' => $verdict,
                'partial_refund_to_buyer' => $verdict === 'PARTIAL_REFUND' ? $partialRefundToBuyer : null,
                'resolution_note' => $cleanNote,
                'resolved_by_admin_id' => $admin->id,
                'resolved_at' => now(),
            ]);

            // Immutable Audit Log
            $this->auditLogService->record(
                $admin,
                'DISPUTE_RESOLVED',
                'disputes',
                $lockedDispute->id,
                $cleanNote,
                ['status' => $disputeStatus],
                [
                    'status' => 'RESOLVED',
                    'verdict' => $verdict,
                    'partial_refund_to_buyer' => $partialRefundToBuyer,
                ]
            );

            // Build human-friendly Vietnamese notifications for Buyer & Seller
            [$buyerTitle, $buyerBody, $sellerTitle, $sellerBody] = match ($verdict) {
                'APPROVE_BUYER_REFUND' => [
                    'Yêu cầu Trả hàng / Hoàn tiền đã được chấp nhận',
                    "Yêu cầu Trả hàng / Hoàn tiền cho đơn hàng #{$lockedOrder->order_code} đã được chấp nhận hoàn tiền. Kết luận: {$cleanNote}",
                    'Khiếu nại đơn hàng đã được chấp nhận hoàn tiền',
                    "Khiếu nại đơn hàng #{$lockedOrder->order_code} đã được chấp nhận hoàn tiền cho người mua. Kết luận: {$cleanNote}",
                ],
                'RELEASE_TO_SELLER' => [
                    'Yêu cầu Trả hàng / Hoàn tiền đã bị từ chối',
                    "Yêu cầu khiếu nại cho đơn hàng #{$lockedOrder->order_code} đã bị từ chối và đơn hàng giữ nguyên trạng thái hoàn tất. Kết luận: {$cleanNote}",
                    'Khiếu nại đơn hàng đã bị từ chối',
                    "Khiếu nại của người mua cho đơn hàng #{$lockedOrder->order_code} đã bị từ chối. Đơn hàng được giữ nguyên trạng thái hoàn tất cho shop. Kết luận: {$cleanNote}",
                ],
                default => [
                    'Khiếu nại đã có kết quả xử lý',
                    "Khiếu nại đơn hàng #{$lockedOrder->order_code} đã được giải quyết (hoàn một phần). Kết luận: {$cleanNote}",
                    'Khiếu nại đã có kết quả xử lý',
                    "Khiếu nại đơn hàng #{$lockedOrder->order_code} đã được giải quyết (hoàn một phần). Kết luận: {$cleanNote}",
                ],
            };

            Notification::create([
                'user_id' => $lockedOrder->buyer_id,
                'type' => 'DISPUTE_RESOLVED',
                'title' => $buyerTitle,
                'body' => $buyerBody,
                'target_type' => 'disputes',
                'target_id' => $lockedDispute->id,
                'deep_link_route' => "/buyer/orders/{$lockedOrder->id}",
                'is_read' => false,
            ]);

            Notification::create([
                'user_id' => $lockedOrder->seller_id,
                'type' => 'DISPUTE_RESOLVED',
                'title' => $sellerTitle,
                'body' => $sellerBody,
                'target_type' => 'disputes',
                'target_id' => $lockedDispute->id,
                'deep_link_route' => "/seller/orders/{$lockedOrder->id}",
                'is_read' => false,
            ]);

            return $lockedDispute->fresh(['order', 'buyer.profile', 'seller.sellerProfile', 'evidences', 'resolvedByAdmin']);
        });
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
     * Pick the active MODERATOR/SUPPORT staff member with the fewest open disputes
     * (tie-breaking by smallest user ID).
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
            ->whereNotIn('status', [
                DisputeStatus::RESOLVED->value,
                'CLOSED',
                'CANCELLED',
                'REJECTED',
            ])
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
