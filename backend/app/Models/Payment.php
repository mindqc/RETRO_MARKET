<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    use HasFactory;

    protected $table = 'payments';

    public ?string $generatedPaymentUrl = null;

    protected $fillable = [
        'payment_reference',
        'order_id',
        'payer_id',
        'amount',
        'qr_payload',
        'status',
        'failure_reason',
        'expires_at',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'amount' => 'decimal:2',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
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

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payer_id');
    }

    public function escrowTransactions(): HasMany
    {
        return $this->hasMany(EscrowTransaction::class, 'payment_id');
    }
}
