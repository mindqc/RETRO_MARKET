<?php

namespace App\Models;

use App\Enums\DisputeStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dispute extends Model
{
    use HasFactory;

    protected $table = 'disputes';

    protected $fillable = [
        'dispute_code',
        'order_id',
        'buyer_id',
        'seller_id',
        'opened_at_order_status',
        'reason_category',
        'buyer_description',
        'video_url',
        'seller_response',
        'assigned_support_id',
        'status',
        'evidence_requested_from',
        'evidence_request_note',
        'admin_verdict',
        'partial_refund_to_buyer',
        'seller_offer_amount',
        'seller_offer_note',
        'return_tracking_code',
        'return_shipped_at',
        'return_deadline_at',
        'return_delivered_at',
        'seller_dispute_deadline_at',
        'seller_counter_reason',
        'seller_counter_video_url',
        'resolution_note',
        'resolved_by_admin_id',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => DisputeStatus::class,
            'partial_refund_to_buyer' => 'decimal:2',
            'seller_offer_amount' => 'decimal:2',
            'return_shipped_at' => 'datetime',
            'return_deadline_at' => 'datetime',
            'return_delivered_at' => 'datetime',
            'seller_dispute_deadline_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function statusValue(): string
    {
        return $this->status instanceof DisputeStatus
            ? $this->status->value
            : strtoupper((string) $this->status);
    }

    public function statusLabel(): string
    {
        return DisputeStatus::labelFor($this->statusValue());
    }

    public function isTerminal(): bool
    {
        return in_array($this->statusValue(), DisputeStatus::terminalValues(), true);
    }

    public function isInitialReview(): bool
    {
        return in_array($this->statusValue(), DisputeStatus::initialReviewValues(), true);
    }

    public function isSellerDisputing(): bool
    {
        return $this->statusValue() === DisputeStatus::SELLER_DISPUTING->value;
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function assignedSupport(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_support_id');
    }

    public function resolvedByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_admin_id');
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(DisputeEvidence::class, 'dispute_id');
    }
}
