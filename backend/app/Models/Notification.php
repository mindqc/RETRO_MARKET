<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class Notification extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'notifications';

    protected static ?bool $hasDataColumn = null;

    protected $fillable = [
        'user_id',
        'type',
        'title',
        'body',
        'target_type',
        'target_id',
        'deep_link_route',
        'data',
        'is_read',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'is_read' => 'boolean',
            'read_at' => 'datetime',
            'target_id' => 'integer',
            'data' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(static function (self $notification): void {
            if (! self::hasDataColumn() && array_key_exists('data', $notification->getAttributes())) {
                $notification->offsetUnset('data');
            }
        });
    }

    public static function hasDataColumn(): bool
    {
        if (self::$hasDataColumn === null) {
            try {
                self::$hasDataColumn = Schema::hasColumn((new self())->getTable(), 'data');
            } catch (\Throwable) {
                self::$hasDataColumn = false;
            }
        }

        return self::$hasDataColumn;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
