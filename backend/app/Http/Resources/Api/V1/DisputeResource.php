<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\DisputeStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DisputeResource extends JsonResource
{
    private const TIMEZONE = 'Asia/Ho_Chi_Minh';

    public function toArray(Request $request): array
    {
        $resolvedVideoUrl = DisputeEvidenceResource::normalizeMediaUrl($this->resolveVideoUrl(), $request);
        $resolvedCounterVideoUrl = DisputeEvidenceResource::normalizeMediaUrl($this->seller_counter_video_url, $request);
        $statusValue = $this->status instanceof DisputeStatus
            ? $this->status->value
            : strtoupper((string) $this->status);

        $user = $request->user();
        $isBuyer = $user !== null && (int) $user->id === (int) $this->buyer_id;
        $isSeller = $user !== null && (int) $user->id === (int) $this->seller_id;
        $isParticipant = $isBuyer || $isSeller;

        $openEvidenceStatuses = [
            DisputeStatus::OPEN->value,
            DisputeStatus::UNDER_REVIEW->value,
            DisputeStatus::NEED_MORE_INFO->value,
            DisputeStatus::NEED_MORE_EVIDENCE->value,
            DisputeStatus::SELLER_DISPUTING->value,
        ];
        $canSubmitEvidence = $isParticipant && in_array($statusValue, $openEvidenceStatuses, true);

        $requestedFrom = strtoupper(trim((string) ($this->evidence_requested_from ?? '')));
        $isNeedMoreEvidenceStatus = in_array($statusValue, [
            DisputeStatus::NEED_MORE_EVIDENCE->value,
            DisputeStatus::NEED_MORE_INFO->value,
        ], true);
        $isEvidenceRequestedForMe = $isParticipant
            && $isNeedMoreEvidenceStatus
            && (
                $requestedFrom === ''
                || $requestedFrom === 'BOTH'
                || ($requestedFrom === 'BUYER' && $isBuyer)
                || ($requestedFrom === 'SELLER' && $isSeller)
            );

        return [
            'id' => $this->id,
            'dispute_code' => $this->dispute_code,
            'order_id' => $this->order_id,
            'buyer_id' => $this->buyer_id,
            'seller_id' => $this->seller_id,
            'opened_at_order_status' => $this->opened_at_order_status,
            'reason_category' => $this->reason_category,
            'reason' => $this->reason_category,
            'buyer_description' => $this->buyer_description,
            'description' => $this->buyer_description,
            'video_url' => $resolvedVideoUrl,
            'evidence_video_url' => $resolvedVideoUrl,
            'seller_response' => $this->seller_response,
            'assigned_support_id' => $this->assigned_support_id,
            'status' => $statusValue,
            'status_label' => DisputeStatus::labelFor($statusValue),
            'evidence_requested_from' => $this->evidence_requested_from,
            'evidence_request_note' => $this->evidence_request_note,
            'can_submit_evidence' => $canSubmitEvidence,
            'is_evidence_requested_for_me' => $isEvidenceRequestedForMe,
            'admin_verdict' => $this->admin_verdict,
            'partial_refund_to_buyer' => $this->partial_refund_to_buyer !== null ? (float) $this->partial_refund_to_buyer : null,
            'seller_offer_amount' => $this->seller_offer_amount !== null ? (float) $this->seller_offer_amount : null,
            'seller_offer_note' => $this->seller_offer_note,
            'return_tracking_code' => $this->return_tracking_code,
            'return_shipped_at' => $this->return_shipped_at?->copy()->setTimezone(self::TIMEZONE)->toIso8601String(),
            'return_deadline_at' => $this->return_deadline_at?->copy()->setTimezone(self::TIMEZONE)->toIso8601String(),
            'return_delivered_at' => $this->return_delivered_at?->copy()->setTimezone(self::TIMEZONE)->toIso8601String(),
            'seller_dispute_deadline_at' => $this->seller_dispute_deadline_at?->copy()->setTimezone(self::TIMEZONE)->toIso8601String(),
            'seller_counter_reason' => $this->seller_counter_reason,
            'seller_counter_video_url' => $resolvedCounterVideoUrl,
            'resolution_note' => $this->resolution_note,
            'admin_note' => $this->resolution_note,
            'resolved_by_admin_id' => $this->resolved_by_admin_id,
            'resolved_at' => $this->resolved_at?->copy()->setTimezone(self::TIMEZONE)->toIso8601String(),
            'created_at' => $this->created_at?->copy()->setTimezone(self::TIMEZONE)->toIso8601String(),
            'updated_at' => $this->updated_at?->copy()->setTimezone(self::TIMEZONE)->toIso8601String(),
            'evidences' => DisputeEvidenceResource::collection($this->whenLoaded('evidences')),
            'order' => new OrderResource($this->whenLoaded('order')),
        ];
    }

    protected function resolveVideoUrl(): ?string
    {
        $direct = trim((string) ($this->video_url ?? ''));
        if ($direct !== '') {
            return $direct;
        }

        if ($this->relationLoaded('evidences')) {
            foreach ($this->evidences as $ev) {
                $url = trim((string) ($ev->file_url ?? ''));
                if ($url !== '' && preg_match('/\.(mp4|mov|webm|m4v)(\?|$)/i', $url)) {
                    return $url;
                }
            }
        }

        return null;
    }
}
