<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SellerBankAccount extends Model
{
    use HasFactory;

    protected $table = 'seller_bank_accounts';

    protected $fillable = [
        'user_id',
        'bank_code',
        'bank_name',
        'account_number',
        'account_holder',
        'is_default',
    ];

    protected $appends = [
        'masked_account_number',
        'last4',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    public function getLast4Attribute(): string
    {
        $digits = preg_replace('/\D+/', '', (string) ($this->account_number ?? '')) ?: '';
        if ($digits === '') {
            $raw = trim((string) ($this->account_number ?? ''));

            return strlen($raw) <= 4 ? $raw : substr($raw, -4);
        }

        return strlen($digits) <= 4 ? $digits : substr($digits, -4);
    }

    public function getMaskedAccountNumberAttribute(): string
    {
        return '•••• ' . $this->last4;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function walletTransactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class, 'bank_account_id');
    }
}
