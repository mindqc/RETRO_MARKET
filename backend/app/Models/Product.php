<?php

namespace App\Models;

use App\Enums\ProductCondition;
use App\Enums\ProductStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Product extends Model
{
    use HasFactory;

    protected $table = 'products';

    protected $fillable = [
        'product_code',
        'seller_id',
        'category_id',
        'brand_id',
        'title',
        'slug',
        'description',
        'condition',
        'condition_percent',
        'color',
        'defect_info',
        'listing_type',
        'price',
        'total_quantity',
        'available_quantity',
        'verification_level',
        'status',
        'rejection_reason',
        'favorite_count',
        'approved_at',
        'approved_by',
        'discount_percent',
        'is_featured',
        'label_image_url',
        'verification_image_url',
        'authenticity_committed',
    ];

    protected function casts(): array
    {
        return [
            'condition' => ProductCondition::class,
            'condition_percent' => 'integer',
            'status' => ProductStatus::class,
            'price' => 'decimal:2',
            'total_quantity' => 'integer',
            'available_quantity' => 'integer',
            'favorite_count' => 'integer',
            'approved_at' => 'datetime',
            'discount_percent' => 'integer',
            'is_featured' => 'boolean',
            'authenticity_committed' => 'boolean',
        ];
    }

    // Public Media URL Normalization (routes local storage uploads through /api/v1/media/..., keeps external URLs intact)
    public static function toPublicMediaUrl(?string $rawUrl): ?string
    {
        if ($rawUrl === null) {
            return null;
        }

        $trimmed = trim($rawUrl);
        if ($trimmed === '') {
            return null;
        }

        if (str_starts_with($trimmed, 'data:') || str_starts_with($trimmed, '/api/v1/media/')) {
            return $trimmed;
        }

        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            $parsed = parse_url($trimmed);
            $host = strtolower((string) ($parsed['host'] ?? ''));
            $path = (string) ($parsed['path'] ?? '');
            $appHost = strtolower((string) (parse_url((string) config('app.url', ''), PHP_URL_HOST) ?? ''));
            $isLocalHost = in_array($host, ['localhost', '127.0.0.1', '0.0.0.0'], true)
                || ($appHost !== '' && $host === $appHost);

            if ($isLocalHost && str_starts_with($path, '/api/v1/media/')) {
                return $path;
            }

            if ($isLocalHost && str_starts_with($path, '/storage/')) {
                $relative = ltrim(substr($path, strlen('/storage/')), '/');

                return $relative !== '' ? '/api/v1/media/' . $relative : $trimmed;
            }

            return $trimmed;
        }

        if (str_starts_with($trimmed, '/storage/')) {
            $relative = ltrim(substr($trimmed, strlen('/storage/')), '/');

            return $relative !== '' ? '/api/v1/media/' . $relative : null;
        }

        if (str_starts_with($trimmed, 'storage/')) {
            $relative = ltrim(substr($trimmed, strlen('storage/')), '/');

            return $relative !== '' ? '/api/v1/media/' . $relative : null;
        }

        if (str_starts_with($trimmed, '/') || str_starts_with($trimmed, 'assets/')) {
            return $trimmed;
        }

        return '/api/v1/media/' . ltrim($trimmed, '/');
    }

    public function getLabelImageUrlAttribute(?string $value): ?string
    {
        return self::toPublicMediaUrl($value);
    }

    public function getVerificationImageUrlAttribute(?string $value): ?string
    {
        return self::toPublicMediaUrl($value);
    }

    // Inventory Accessors & Atomic Stock Helpers
    public function getStockQuantityAttribute(): int
    {
        if (array_key_exists('stock_quantity', $this->attributes) && $this->attributes['stock_quantity'] !== null) {
            return (int) $this->attributes['stock_quantity'];
        }

        return (int) ($this->attributes['available_quantity'] ?? 0);
    }

    public function getIsSoldOutAttribute(): bool
    {
        $status = $this->status instanceof ProductStatus
            ? $this->status->value
            : (string) $this->status;

        $availableQty = (int) ($this->attributes['available_quantity'] ?? 0);
        $stockQty = $this->stock_quantity;
        $columnSoldOut = array_key_exists('is_sold_out', $this->attributes)
            && (bool) $this->attributes['is_sold_out'];

        return $columnSoldOut
            || in_array($status, ['SOLD', 'SOLD_OUT'], true)
            || $availableQty <= 0
            || $stockQty <= 0;
    }

    /**
     * Check that both available_quantity and stock_quantity can fulfill the requested quantity.
     */
    public function hasSufficientStock(int $quantity): bool
    {
        if ($quantity <= 0) {
            return false;
        }

        $availableQty = (int) ($this->attributes['available_quantity'] ?? 0);
        $stockQty = $this->stock_quantity;

        return $availableQty >= $quantity && $stockQty >= $quantity;
    }

    /**
     * Synchronously decrement available_quantity (and stock_quantity column if present)
     * inside an active DB::transaction with lockForUpdate(), and mark sold out when depleted.
     */
    public function decrementStock(int $quantity): void
    {
        if ($quantity <= 0) {
            return;
        }

        $newAvailable = max(0, (int) ($this->attributes['available_quantity'] ?? 0) - $quantity);
        $this->available_quantity = $newAvailable;

        $effectiveRemaining = $newAvailable;
        if (array_key_exists('stock_quantity', $this->attributes)) {
            $newStock = max(0, (int) $this->attributes['stock_quantity'] - $quantity);
            $this->attributes['stock_quantity'] = $newStock;
            $effectiveRemaining = min($newAvailable, $newStock);
        }

        if ($effectiveRemaining <= 0) {
            $this->status = ProductStatus::SOLD;
            if (array_key_exists('is_sold_out', $this->attributes)) {
                $this->attributes['is_sold_out'] = true;
            }
        }

        $this->save();
    }

    /**
     * Synchronously restore available_quantity (and stock_quantity column if present)
     * when a FIXED_PRICE order is cancelled or expires, reopening SOLD status when stock > 0.
     */
    public function restoreStock(int $quantity): void
    {
        if ($quantity <= 0) {
            return;
        }

        $maxQty = max((int) $this->total_quantity, (int) ($this->attributes['available_quantity'] ?? 0));
        $newAvailable = min($maxQty, (int) ($this->attributes['available_quantity'] ?? 0) + $quantity);
        $this->available_quantity = $newAvailable;

        if (array_key_exists('stock_quantity', $this->attributes)) {
            $this->attributes['stock_quantity'] = min(
                $maxQty,
                (int) $this->attributes['stock_quantity'] + $quantity
            );
        }

        $status = $this->status instanceof ProductStatus
            ? $this->status->value
            : (string) $this->status;

        if (in_array($status, ['SOLD', 'SOLD_OUT'], true) && $newAvailable > 0) {
            $this->status = ProductStatus::APPROVED;
            if (array_key_exists('is_sold_out', $this->attributes)) {
                $this->attributes['is_sold_out'] = false;
            }
        }

        $this->save();
    }

    // Query Scopes
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', ProductStatus::APPROVED);
    }

    public function scopeFixedPrice(Builder $query): Builder
    {
        return $query->where('listing_type', 'FIXED_PRICE');
    }

    public function scopeAuction(Builder $query): Builder
    {
        return $query->where('listing_type', 'AUCTION');
    }

    // Relationships
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class, 'product_id');
    }

    public function primaryImage(): HasOne
    {
        return $this->hasOne(ProductImage::class, 'product_id')->where('is_primary', true);
    }

    public function moderationLogs(): HasMany
    {
        return $this->hasMany(ProductModerationLog::class, 'product_id');
    }

    public function isLockedAuctionListing(): bool
    {
        $status = $this->status instanceof ProductStatus
            ? $this->status->value
            : (string) $this->status;

        return strtoupper((string) $this->listing_type) === 'AUCTION'
            && strtoupper($status) !== ProductStatus::DRAFT->value;
    }

    public function auctions(): HasMany
    {
        return $this->hasMany(Auction::class, 'product_id');
    }

    public function activeAuction(): HasOne
    {
        return $this->hasOne(Auction::class, 'product_id')->whereIn('status', ['SCHEDULED', 'LIVE', 'ACTIVE']);
    }

    public function latestAuction(): HasOne
    {
        return $this->hasOne(Auction::class, 'product_id')->latestOfMany('id');
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class, 'product_id');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'product_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'product_id');
    }
}
