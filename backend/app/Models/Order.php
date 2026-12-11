<?php

namespace App\Models;

use App\Enums\DisputeStatus;
use App\Enums\EscrowStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use HasFactory;

    protected $table = 'orders';

    protected $fillable = [
        'order_code',
        'buyer_id',
        'seller_id',
        'order_source',
        'payment_method',
        'shipping_method',
        'auction_id',
        'item_subtotal',
        'shipping_fee',
        'voucher_code',
        'discount_amount',
        'protection_fee_rate_applied',
        'protection_fixed_fee_applied',
        'buyer_protection_fee',
        'total_amount',
        'seller_net_amount',
        'shipping_address_snapshot',
        'note',
        'order_status',
        'tracking_step',
        'tracking_events',
        'payment_status',
        'escrow_status',
        'dispute_status',
        'cancellation_requested',
        'cancellation_request_reason',
        'cancelled_by_role',
        'cancel_reason',
        'payment_expires_at',
        'paid_at',
        'preparing_at',
        'shipped_at',
        'delivered_at',
        'auto_complete_at',
        'escrow_frozen_at',
        'completed_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'order_status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'escrow_status' => EscrowStatus::class,
            'dispute_status' => DisputeStatus::class,
            'item_subtotal' => 'decimal:2',
            'shipping_fee' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'protection_fee_rate_applied' => 'decimal:4',
            'protection_fixed_fee_applied' => 'decimal:2',
            'buyer_protection_fee' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'seller_net_amount' => 'decimal:2',
            'shipping_address_snapshot' => 'array',
            'tracking_step' => 'integer',
            'tracking_events' => 'array',
            'cancellation_requested' => 'boolean',
            'payment_expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'preparing_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'auto_complete_at' => 'datetime',
            'escrow_frozen_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function fromDateTime($value)
    {
        if (empty($value)) {
            return $value;
        }

        $tz = config('app.timezone') ?: 'Asia/Ho_Chi_Minh';

        return Carbon::instance($this->asDateTime($value))
            ->setTimezone($tz)
            ->toIso8601String();
    }

    protected function serializeDate(DateTimeInterface $date): string
    {
        $tz = config('app.timezone') ?: 'Asia/Ho_Chi_Minh';

        return Carbon::instance($date)
            ->setTimezone($tz)
            ->toIso8601String();
    }

    /**
     * Deadline for Return / Refund dispute requests: 15 days from order creation.
     */
    public function disputeDeadlineAt(): ?Carbon
    {
        if ($this->created_at === null) {
            return null;
        }

        $tz = config('app.timezone') ?: 'Asia/Ho_Chi_Minh';

        return Carbon::instance($this->created_at)
            ->copy()
            ->setTimezone($tz)
            ->addDays(15);
    }

    /**
     * Determine whether the 15-day Return / Refund window from order creation has expired.
     */
    public function isDisputeWindowExpired(): bool
    {
        $deadline = $this->disputeDeadlineAt();
        if ($deadline === null) {
            return false;
        }

        $tz = config('app.timezone') ?: 'Asia/Ho_Chi_Minh';

        return now($tz)->greaterThan($deadline);
    }

    /**
     * True only when order is COMPLETED, has no existing dispute, and now <= created_at + 15 days.
     */
    public function canOpenDispute(): bool
    {
        $orderStatus = $this->order_status instanceof OrderStatus
            ? $this->order_status->value
            : (string) $this->order_status;

        if ($orderStatus !== OrderStatus::COMPLETED->value) {
            return false;
        }

        $disputeStatus = $this->dispute_status instanceof DisputeStatus
            ? $this->dispute_status->value
            : (string) $this->dispute_status;

        if ($disputeStatus !== '' && $disputeStatus !== DisputeStatus::NONE->value) {
            return false;
        }

        $hasDisputeRecord = $this->relationLoaded('dispute')
            ? $this->dispute !== null
            : $this->dispute()->exists();

        if ($hasDisputeRecord) {
            return false;
        }

        $deadline = $this->disputeDeadlineAt();
        if ($deadline === null) {
            return false;
        }

        $tz = config('app.timezone') ?: 'Asia/Ho_Chi_Minh';

        return now($tz)->lessThanOrEqualTo($deadline);
    }

    // Relationships
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function auction(): BelongsTo
    {
        return $this->belongsTo(Auction::class, 'auction_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }

    public function shipment(): HasOne
    {
        return $this->hasOne(Shipment::class, 'order_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'order_id');
    }

    public function paidPayment(): HasOne
    {
        return $this->hasOne(Payment::class, 'order_id')->where('status', 'PAID');
    }

    public function escrowTransactions(): HasMany
    {
        return $this->hasMany(EscrowTransaction::class, 'order_id');
    }

    public function walletTransaction(): HasOne
    {
        return $this->hasOne(WalletTransaction::class, 'order_id');
    }

    public function dispute(): HasOne
    {
        return $this->hasOne(Dispute::class, 'order_id');
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class, 'order_id');
    }
}
