<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\RolePermissionDeniedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Order\OpenDisputeRequest;
use App\Http\Requests\Api\V1\Order\SubmitDisputeEvidenceRequest;
use App\Http\Resources\Api\V1\DisputeEvidenceResource;
use App\Http\Resources\Api\V1\DisputeResource;
use App\Models\Dispute;
use App\Models\Order;
use App\Services\Escrow\DisputeService;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DisputeController extends Controller
{
    public function __construct(
        protected DisputeService $disputeService
    ) {}

    /**
     * List disputes for the authenticated user or all for internal staff.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $perPage = (int) $request->input('per_page', 15);
        $status = $request->input('status');

        $query = Dispute::with(['order', 'buyer.profile', 'seller.sellerProfile', 'evidences.uploader']);

        if (!$user->isInternalStaff()) {
            $query->where(function ($sub) use ($user) {
                $sub->where('buyer_id', $user->id)
                    ->orWhere('seller_id', $user->id);
            });
        }

        if (!empty($status)) {
            $query->where('status', strtoupper($status));
        }

        $paginator = $query->orderByDesc('created_at')->paginate($perPage);

        return ApiResponse::paginated(
            $paginator,
            DisputeResource::collection($paginator->items()),
            'Lấy danh sách khiếu nại thành công.'
        );
    }

    /**
     * Show detailed dispute information.
     *
     * @throws RolePermissionDeniedException
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $dispute = Dispute::with([
            'order',
            'buyer.profile',
            'seller.sellerProfile',
            'evidences' => fn ($q) => $q->orderBy('created_at')->orderBy('id')->with('uploader'),
        ])->findOrFail($id);
        $user = $request->user();

        if ($user->id !== $dispute->buyer_id && $user->id !== $dispute->seller_id && !$user->isInternalStaff()) {
            throw new RolePermissionDeniedException('Bạn không có quyền xem thông tin phiên khiếu nại này.');
        }

        return ApiResponse::success(
            new DisputeResource($dispute),
            'Lấy thông tin chi tiết khiếu nại thành công.'
        );
    }

    /**
     * Buyer opens a dispute on an order (POST /api/v1/orders/{id}/disputes).
     */
    public function store(OpenDisputeRequest $request, int $id): JsonResponse
    {
        $order = Order::with('shipment')->findOrFail($id);

        if ($order->buyer_id !== $request->user()->id) {
            throw new RolePermissionDeniedException('Bạn không có quyền mở khiếu nại cho đơn hàng này.');
        }

        if ($order->created_at !== null) {
            $deadlineAt = Carbon::parse($order->created_at)
                ->copy()
                ->setTimezone('Asia/Ho_Chi_Minh')
                ->addDays(15);

            if (now('Asia/Ho_Chi_Minh')->greaterThan($deadlineAt)) {
                return ApiResponse::error(
                    'Đơn hàng đã quá thời hạn 15 ngày kể từ ngày mua nên không còn được yêu cầu Trả hàng / Hoàn tiền.',
                    422
                );
            }
        }

        $videoFile = $request->file('video') ?? $request->file('evidence_video');

        $uploadedFiles = $request->file('files', []);
        if (! is_array($uploadedFiles)) {
            $uploadedFiles = $uploadedFiles ? [$uploadedFiles] : [];
        }

        $uploadedImages = $request->file('images', []);
        if (! is_array($uploadedImages)) {
            $uploadedImages = $uploadedImages ? [$uploadedImages] : [];
        }

        $allExtraFiles = array_values(array_filter(array_merge($uploadedFiles, $uploadedImages)));

        $dispute = $this->disputeService->openDispute(
            $request->user(),
            $order,
            $request->validated(),
            $allExtraFiles,
            $videoFile
        );

        return ApiResponse::created(
            new DisputeResource($dispute),
            'Gửi yêu cầu Trả hàng / Hoàn tiền thành công. Yêu cầu khiếu nại của bạn đang được xử lý.'
        );
    }

    /**
     * Collect uploaded evidence files from flexible multipart fields (file, video, files[], images[]).
     *
     * @return array{0: ?\Illuminate\Http\UploadedFile, 1: array<int, \Illuminate\Http\UploadedFile>}
     */
    protected function extractUploadedEvidenceFiles(Request $request): array
    {
        $primaryFile = $request->file('file') ?? $request->file('video');

        $extraFiles = [];
        if ($request->file('file') && $request->file('video')) {
            $extraFiles[] = $request->file('video');
        }

        foreach (['files', 'images'] as $field) {
            $batch = $request->file($field, []);
            if (! is_array($batch)) {
                $batch = $batch ? [$batch] : [];
            }
            foreach ($batch as $item) {
                if ($item) {
                    $extraFiles[] = $item;
                }
            }
        }

        return [$primaryFile, array_values(array_filter($extraFiles))];
    }

    /**
     * Submit additional counter-evidence or response note on a dispute (POST /api/v1/disputes/{id}/evidences).
     */
    public function storeEvidence(SubmitDisputeEvidenceRequest $request, int $id): JsonResponse
    {
        $dispute = Dispute::findOrFail($id);
        [$primaryFile, $extraFiles] = $this->extractUploadedEvidenceFiles($request);

        $evidence = $this->disputeService->submitEvidenceOrResponse(
            $request->user(),
            $dispute,
            $request->validated(),
            $primaryFile,
            $extraFiles
        );

        return ApiResponse::created(
            new DisputeEvidenceResource($evidence),
            'Nộp bằng chứng hoặc phản hồi cho phiên khiếu nại thành công.'
        );
    }

    /**
     * Buyer or Seller submits additional evidence and returns full updated dispute (POST /api/v1/disputes/{id}/evidence).
     */
    public function submitEvidence(SubmitDisputeEvidenceRequest $request, int $id): JsonResponse
    {
        $dispute = Dispute::findOrFail($id);
        [$primaryFile, $extraFiles] = $this->extractUploadedEvidenceFiles($request);

        $this->disputeService->submitEvidenceOrResponse(
            $request->user(),
            $dispute,
            $request->validated(),
            $primaryFile,
            $extraFiles
        );

        $updatedDispute = $dispute->fresh([
            'order',
            'buyer.profile',
            'seller.sellerProfile',
            'evidences' => fn ($q) => $q->orderBy('created_at')->orderBy('id')->with('uploader'),
        ]);

        return ApiResponse::created(
            new DisputeResource($updatedDispute),
            'Đã nộp bằng chứng bổ sung thành công.'
        );
    }

    /**
     * Stage 2 (Seller): Respond to RETURN_APPROVED dispute (POST /api/v1/disputes/{id}/seller-response).
     */
    public function sellerResponse(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'string', 'in:ACCEPT_RETURN,PROPOSE_PARTIAL,ACCEPT_FULL_REFUND'],
            'offer_amount' => ['nullable', 'numeric', 'min:1'],
            'note' => ['nullable', 'string', 'max:2000'],
        ], [
            'action.required' => 'Vui lòng chọn phương án phản hồi.',
            'action.in' => 'Phương án phản hồi phải là ACCEPT_RETURN, PROPOSE_PARTIAL hoặc ACCEPT_FULL_REFUND.',
            'offer_amount.numeric' => 'Số tiền đề xuất hoàn một phần không hợp lệ.',
            'offer_amount.min' => 'Số tiền đề xuất hoàn một phần phải lớn hơn 0.',
        ]);

        $dispute = Dispute::findOrFail($id);
        $updated = $this->disputeService->sellerRespondReturnApproved(
            seller: $request->user(),
            dispute: $dispute,
            action: (string) $validated['action'],
            offerAmount: isset($validated['offer_amount']) ? (float) $validated['offer_amount'] : null,
            note: isset($validated['note']) ? (string) $validated['note'] : null
        );

        $message = match ($validated['action']) {
            'ACCEPT_RETURN' => 'Đã xác nhận đồng ý nhận hàng hoàn. Đang chờ người mua gửi trả hàng.',
            'PROPOSE_PARTIAL' => 'Đã gửi đề xuất hoàn tiền một phần cho người mua xem xét.',
            'ACCEPT_FULL_REFUND' => 'Đã đồng ý hoàn toàn bộ tiền không cần trả hàng.',
            default => 'Đã cập nhật phản hồi của người bán thành công.',
        };

        return ApiResponse::success(new DisputeResource($updated), $message);
    }

    /**
     * Stage 2 (Buyer): Accept or decline Seller's partial refund offer (POST /api/v1/disputes/{id}/buyer-offer-response).
     */
    public function buyerOfferResponse(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'accept' => ['required', 'boolean'],
        ], [
            'accept.required' => 'Vui lòng chọn đồng ý hoặc từ chối đề xuất hoàn tiền một phần.',
            'accept.boolean' => 'Giá trị phản hồi không hợp lệ.',
        ]);

        $dispute = Dispute::findOrFail($id);
        $accept = (bool) $validated['accept'];
        $updated = $this->disputeService->buyerRespondPartialOffer(
            buyer: $request->user(),
            dispute: $dispute,
            accept: $accept
        );

        $message = $accept
            ? 'Đã chấp nhận hoàn tiền một phần. Tiền hoàn đang được xử lý cho bạn.'
            : 'Đã từ chối đề xuất hoàn tiền một phần. Vui lòng gửi trả hàng trong thời hạn quy định.';

        return ApiResponse::success(new DisputeResource($updated), $message);
    }

    /**
     * Stage 3 (Buyer): Mark return parcel as shipped (POST /api/v1/disputes/{id}/buyer-return-shipped).
     */
    public function buyerReturnShipped(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'return_tracking_code' => ['nullable', 'string', 'max:100'],
        ]);

        $dispute = Dispute::findOrFail($id);
        $updated = $this->disputeService->buyerMarkReturnShipped(
            buyer: $request->user(),
            dispute: $dispute,
            trackingCode: isset($validated['return_tracking_code']) ? (string) $validated['return_tracking_code'] : null
        );

        return ApiResponse::success(
            new DisputeResource($updated),
            'Đã xác nhận gửi hàng hoàn thành công và thông báo cho người bán.'
        );
    }

    /**
     * Stage 3 (Seller): Confirm received returned item or file counter-dispute (POST /api/v1/disputes/{id}/seller-confirm-return).
     */
    public function sellerConfirmReturn(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'string', 'in:CONFIRM_OK,COUNTER_DISPUTE'],
            'reason' => ['nullable', 'string', 'max:2000'],
            'video' => ['nullable', 'file', 'mimes:mp4,mov,webm,m4v', 'max:51200'],
            'evidence_video' => ['nullable', 'file', 'mimes:mp4,mov,webm,m4v', 'max:51200'],
            'video_url' => ['nullable', 'string', 'max:500'],
        ], [
            'action.required' => 'Vui lòng chọn xác nhận nhận hàng hoàn hoặc gửi khiếu nại ngược.',
            'action.in' => 'Hành động phải là CONFIRM_OK hoặc COUNTER_DISPUTE.',
            'video.mimes' => 'Video khui hàng hoàn phải có định dạng MP4, MOV, WEBM hoặc M4V.',
            'video.max' => 'Dung lượng video tối đa 50MB.',
        ]);

        $dispute = Dispute::findOrFail($id);
        $videoFile = $request->file('video') ?? $request->file('evidence_video');

        $updated = $this->disputeService->sellerConfirmReturn(
            seller: $request->user(),
            dispute: $dispute,
            action: (string) $validated['action'],
            reason: isset($validated['reason']) ? (string) $validated['reason'] : null,
            videoFile: $videoFile,
            videoUrl: isset($validated['video_url']) ? (string) $validated['video_url'] : null
        );

        $message = $validated['action'] === 'CONFIRM_OK'
            ? 'Đã xác nhận nhận hàng hoàn nguyên vẹn và hoàn tiền cho người mua.'
            : 'Đã gửi khiếu nại ngược kèm video khui hàng hoàn để sàn xem xét.';

        return ApiResponse::success(new DisputeResource($updated), $message);
    }

    /**
     * Stage 3/4 (Seller): File counter-dispute within 2 days after INSTANT_REFUNDED (POST /api/v1/disputes/{id}/seller-counter-dispute).
     */
    public function sellerCounterDispute(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'video' => ['nullable', 'file', 'mimes:mp4,mov,webm,m4v', 'max:51200'],
            'evidence_video' => ['nullable', 'file', 'mimes:mp4,mov,webm,m4v', 'max:51200'],
            'video_url' => ['nullable', 'string', 'max:500'],
        ], [
            'reason.required' => 'Vui lòng nhập lý do khiếu nại ngược.',
            'reason.min' => 'Lý do khiếu nại ngược phải có ít nhất 5 ký tự.',
            'video.mimes' => 'Video đóng gói / bằng chứng phải có định dạng MP4, MOV, WEBM hoặc M4V.',
            'video.max' => 'Dung lượng video tối đa 50MB.',
        ]);

        $dispute = Dispute::findOrFail($id);
        $videoFile = $request->file('video') ?? $request->file('evidence_video');

        $updated = $this->disputeService->sellerSubmitCounterDispute(
            seller: $request->user(),
            dispute: $dispute,
            reason: (string) $validated['reason'],
            videoFile: $videoFile,
            videoUrl: isset($validated['video_url']) ? (string) $validated['video_url'] : null
        );

        return ApiResponse::success(
            new DisputeResource($updated),
            'Đã gửi khiếu nại ngược kèm video bằng chứng cho bộ phận quản trị xem xét.'
        );
    }

    /**
     * Supreme Administrator executes financial verdict on a dispute (POST /api/v1/admin/disputes/{id}/resolve).
     */
    public function resolve(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'verdict' => ['required', 'string', 'in:INSTANT_REFUND,APPROVE_RETURN,REJECT_DISPUTE,APPROVE_BUYER_REFUND,RELEASE_TO_SELLER,PARTIAL_REFUND'],
            'partial_refund_to_buyer' => ['nullable', 'numeric', 'min:0.01'],
            'resolution_note' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $dispute = Dispute::findOrFail($id);
        $resolvedDispute = $this->disputeService->adminExecuteDecision(
            $request->user(),
            $dispute,
            (string) $request->input('verdict'),
            (string) $request->input('resolution_note'),
            $request->filled('partial_refund_to_buyer') ? (float) $request->input('partial_refund_to_buyer') : null
        );

        return ApiResponse::success(
            new DisputeResource($resolvedDispute),
            'Đã phân xử khiếu nại và thực thi bút toán tài chính thành công.'
        );
    }
}
